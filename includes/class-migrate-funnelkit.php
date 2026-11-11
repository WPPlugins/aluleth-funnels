<?php
/**
 * Import source: FunnelKit Funnel Builder (funnels in its `bwf_funnels`
 * table with a JSON list of steps; each step is a post of its own type;
 * order bumps and one-click offers come from FunnelKit's Pro add-ons).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Migrate_Funnelkit.
 */
final class Migrate_Funnelkit {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return 'FunnelKit';
	}

	/**
	 * Whether the plugin is on.
	 *
	 * @return bool
	 */
	public static function active() {
		return defined( 'WFFN_VERSION' ) || class_exists( 'WFFN_Core' );
	}

	/**
	 * Its funnels table, or '' when there is none.
	 *
	 * @return string
	 */
	private static function table() {
		global $wpdb;
		$table = $wpdb->prefix . 'bwf_funnels';
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ? $table : ''; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A funnel row, or null.
	 *
	 * @param int $id Funnel id.
	 * @return object|null
	 */
	private static function row( $id ) {
		global $wpdb;
		$table = self::table();
		return '' === $table ? null : $wpdb->get_row( $wpdb->prepare( 'SELECT id, title, steps FROM %i WHERE id = %d', $table, (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Steps of a funnel row: type, id, substeps.
	 *
	 * @param object $row Row.
	 * @return array[]
	 */
	private static function list_steps( $row ) {
		$steps = json_decode( (string) $row->steps, true );
		$out   = array();
		foreach ( is_array( $steps ) ? $steps : array() as $step ) {
			if ( is_array( $step ) && ! empty( $step['type'] ) && isset( $step['id'] ) ) {
				$out[] = $step;
			}
		}
		return $out;
	}

	/**
	 * Funnels on this site.
	 *
	 * @return array[]
	 */
	public static function found() {
		global $wpdb;
		$table = self::table();
		if ( '' === $table ) {
			return array();
		}
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, steps FROM %i ORDER BY id DESC LIMIT 200', $table ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$steps = self::list_steps( $row );
			if ( ! $steps ) {
				continue;
			}
			$out[] = array(
				'id'     => (int) $row->id,
				'title'  => (string) $row->title,
				'steps'  => count( $steps ),
				'status' => '',
			);
		}
		return $out;
	}

	/**
	 * A post's meta as an array (FunnelKit keeps some as objects).
	 *
	 * @param int    $post Post id.
	 * @param string $key  Meta key.
	 * @return array
	 */
	private static function meta( $post, $key ) {
		$value = get_post_meta( (int) $post, $key, true );
		return is_object( $value ) || is_array( $value ) ? json_decode( (string) wp_json_encode( $value ), true ) : array();
	}

	/**
	 * Product lines from FunnelKit's product lists (keyed by a unique id).
	 *
	 * @param array $list  Products.
	 * @param array $notes Notes (filled).
	 * @param bool  $warn  Say that a discount on a line is not kept.
	 * @return array{lines: array, first: array}
	 */
	private static function lines( array $list, array &$notes, $warn ) {
		$lines = array();
		$first = array();
		foreach ( $list as $item ) {
			if ( ! is_array( $item ) || empty( $item['id'] ) ) {
				continue;
			}
			$lines[] = array(
				'id'  => (int) $item['id'],
				'qty' => isset( $item['quantity'] ) ? (int) $item['quantity'] : 1,
			);
			if ( ! $first ) {
				$first = $item;
			}
			if ( $warn && ! empty( $item['discount_amount'] ) ) {
				$notes[] = __( 'A discount set on a product line is not kept: use a coupon on the checkout instead.', 'aluleth-funnels' );
			}
		}
		return array(
			'lines' => Migrate::products( $lines, $notes ),
			'first' => $first,
		);
	}

	/**
	 * A funnel as a neutral funnel.
	 *
	 * @param int $id Funnel id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$row = self::row( $id );
		if ( ! $row ) {
			return null;
		}
		$types = array(
			'landing'     => 'sales',
			'optin'       => 'optin',
			'optin_ty'    => 'sales',
			'wc_checkout' => 'checkout',
			'wc_thankyou' => 'thankyou',
		);
		$notes = array();
		$steps = array();
		foreach ( self::list_steps( $row ) as $item ) {
			$type = (string) $item['type'];
			$sid  = (int) $item['id'];
			if ( 'wc_upsells' === $type ) {
				$offers = isset( $item['substeps']['offer'] ) ? (array) $item['substeps']['offer'] : array();
				foreach ( array_values( $offers ) as $n => $oid ) {
					$steps[] = self::offer( (int) $oid, $n );
				}
				if ( ! $offers ) {
					$notes[] = __( 'An upsell group without offers was left out.', 'aluleth-funnels' );
				}
				continue;
			}
			if ( ! isset( $types[ $type ] ) || ! get_post( $sid ) ) {
				if ( $sid ) {
					/* translators: %s: kind of step in FunnelKit. */
					$notes[] = sprintf( __( 'A “%s” step can’t be made here: left out.', 'aluleth-funnels' ), $type );
				}
				continue;
			}
			$snote = array();
			$step  = array(
				'ref'      => $sid,
				'type'     => $types[ $type ],
				'title'    => (string) get_the_title( $sid ),
				'page'     => Migrate::page( $sid, $snote ),
				'layout'   => Migrate::layout_of( $sid ),
				'products' => array(),
				'coupon'   => '',
				'bumps'    => array(),
				'offer'    => array(),
				'next'     => 0,
				'no'       => 0,
				'notes'    => array(),
			);
			if ( 'wc_checkout' === $type ) {
				$lines            = self::lines( self::meta( $sid, '_wfacp_selected_products' ), $snote, true );
				$step['products'] = $lines['lines'];
				$page             = self::meta( $sid, '_wfacp_page_settings' );
				if ( ! empty( $page['coupons'] ) && ! empty( $page['enable_coupon'] ) && 'false' !== $page['enable_coupon'] ) {
					$step['coupon'] = sanitize_text_field( (string) $page['coupons'] );
				}
				foreach ( isset( $item['substeps']['wc_order_bump'] ) ? (array) $item['substeps']['wc_order_bump'] : array() as $bid ) {
					$bump = self::bump( (int) $bid, $snote );
					if ( $bump ) {
						$step['bumps'][] = $bump;
					}
				}
			}
			$step['notes'] = $snote;
			$steps[]       = $step;
		}
		if ( ! $steps ) {
			return null;
		}
		// FunnelKit goes from one step to the next in its list.
		$count = count( $steps );
		foreach ( $steps as $i => $step ) {
			$steps[ $i ]['next'] = $i + 1 < $count ? $steps[ $i + 1 ]['ref'] : 0;
		}
		if ( Upsell::routes_on() ) {
			foreach ( $steps as $step ) {
				if ( in_array( $step['type'], array( 'upsell', 'downsell' ), true ) ) {
					$notes[] = __( 'One-click offers follow their order (yes or no → the next one): check their paths on the canvas.', 'aluleth-funnels' );
					break;
				}
			}
		}
		global $wpdb;
		$global = (int) get_option( '_bwf_global_funnel', 0 ) === (int) $id;
		if ( ! $global ) {
			$meta = $wpdb->prefix . 'bwf_funnelmeta';
			if ( $meta === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $meta ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$global = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE bwf_funnel_id = %d AND meta_key = %s', $meta, (int) $id, '_is_global' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		return array(
			'id'    => (int) $id,
			'title' => (string) $row->title,
			'store' => $global,
			'steps' => $steps,
			'notes' => $notes,
		);
	}

	/**
	 * A one-click offer (FunnelKit Pro: `wfocu_offer`, settings in `_wfocu_setting`).
	 *
	 * @param int $oid Offer id.
	 * @param int $n   Place in the upsell group (0: the first offer).
	 * @return array
	 */
	private static function offer( $oid, $n ) {
		$snote = array();
		$set   = self::meta( $oid, '_wfocu_setting' );
		$list  = isset( $set['products'] ) && is_array( $set['products'] ) ? $set['products'] : array();
		$lines = self::lines( $list, $snote, false );
		if ( ! $lines['lines'] ) {
			$snote[] = __( 'The product of this offer could not be read (FunnelKit Pro data): choose it on the canvas.', 'aluleth-funnels' );
		}
		$first = $lines['first'];
		return array(
			'ref'      => $oid,
			'type'     => $n ? 'downsell' : 'upsell',
			'title'    => (string) get_the_title( $oid ),
			'page'     => Migrate::page( $oid, $snote ),
			'layout'   => Migrate::layout_of( $oid ),
			'products' => $lines['lines'],
			'coupon'   => '',
			'bumps'    => array(),
			'offer'    => Migrate::price_change( isset( $first['discount_type'] ) ? $first['discount_type'] : '', isset( $first['discount_amount'] ) ? $first['discount_amount'] : 0 ),
			'next'     => 0,
			'no'       => 0,
			'notes'    => $snote,
		);
	}

	/**
	 * An order bump (FunnelKit Pro: `wfob_bump`).
	 *
	 * @param int   $bid   Bump id.
	 * @param array $notes Notes (filled).
	 * @return array|null
	 */
	private static function bump( $bid, array &$notes ) {
		$post = get_post( $bid );
		if ( ! $post ) {
			return null;
		}
		$lines = self::lines( self::meta( $bid, '_wfob_selected_products' ), $notes, false );
		if ( ! $lines['lines'] ) {
			/* translators: %s: order bump name. */
			$notes[] = sprintf( __( 'The order bump “%s” could not be read (FunnelKit Pro data): add it again on the checkout.', 'aluleth-funnels' ), $post->post_title );
			return null;
		}
		$first  = $lines['first'];
		$change = Migrate::price_change( isset( $first['discount_type'] ) ? $first['discount_type'] : '', isset( $first['discount_amount'] ) ? $first['discount_amount'] : 0 );
		return array(
			'on'       => 'publish' === $post->post_status,
			'product'  => $lines['lines'][0]['id'],
			'mode'     => $change['mode'],
			'value'    => $change['value'],
			'headline' => '',
			'text'     => '',
			'place'    => 'pay',
		);
	}
}
