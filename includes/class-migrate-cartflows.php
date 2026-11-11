<?php
/**
 * Import source: CartFlows (flows and steps are posts; the order of the steps
 * is the flow's `wcf-steps` list; order bumps and offers come from CartFlows Pro).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Migrate_Cartflows.
 */
final class Migrate_Cartflows {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return 'CartFlows';
	}

	/**
	 * Whether the plugin is on.
	 *
	 * @return bool
	 */
	public static function active() {
		return defined( 'CARTFLOWS_VER' ) || class_exists( 'Cartflows_Loader' );
	}

	/**
	 * Flows on this site: id, title, steps, status.
	 *
	 * @return array[]
	 */
	public static function found() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'        => 'cartflows_flow',
				'post_status'      => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'posts_per_page'   => 200,
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		) as $flow ) {
			$out[] = array(
				'id'     => (int) $flow->ID,
				'title'  => (string) $flow->post_title,
				'steps'  => count( self::list_steps( (int) $flow->ID ) ),
				'status' => (string) $flow->post_status,
			);
		}
		return $out;
	}

	/**
	 * The flow's steps in order: id, type.
	 *
	 * @param int $flow Flow id.
	 * @return array[]
	 */
	private static function list_steps( $flow ) {
		$raw = get_post_meta( $flow, 'wcf-steps', true );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			$id   = is_array( $row ) && isset( $row['id'] ) ? (int) $row['id'] : 0;
			$post = $id ? get_post( $id ) : null;
			if ( ! $post || 'cartflows_step' !== $post->post_type || 'trash' === $post->post_status ) {
				continue;
			}
			$type  = (string) get_post_meta( $id, 'wcf-step-type', true );
			$out[] = array(
				'id'   => $id,
				'type' => '' !== $type ? $type : ( isset( $row['type'] ) ? (string) $row['type'] : 'landing' ),
				'row'  => $row,
			);
		}
		return $out;
	}

	/**
	 * A flow as a neutral funnel.
	 *
	 * @param int $id Flow id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$flow = get_post( (int) $id );
		if ( ! $flow || 'cartflows_flow' !== $flow->post_type ) {
			return null;
		}
		$list    = self::list_steps( (int) $id );
		$instant = 'yes' === get_post_meta( (int) $id, 'instant-layout-style', true );
		$types   = array(
			'landing'  => 'sales',
			'optin'    => 'optin',
			'checkout' => 'checkout',
			'upsell'   => 'upsell',
			'downsell' => 'downsell',
			'thankyou' => 'thankyou',
		);
		$notes   = array();
		$steps   = array();
		$kept    = array();
		$off     = array();
		foreach ( $list as $row ) {
			if ( 'yes' === get_post_meta( $row['id'], 'wcf-disable-step', true ) ) {
				/* translators: %s: step name. */
				$notes[]           = sprintf( __( '“%s” was switched off in CartFlows: not imported.', 'aluleth-funnels' ), get_the_title( $row['id'] ) );
				$off[ $row['id'] ] = true;
				continue;
			}
			$kept[] = $row;
		}
		// A switched-off step leads on to the next step that is on (as CartFlows does).
		$alias = array();
		$after = 0;
		foreach ( array_reverse( $list ) as $row ) {
			if ( isset( $off[ $row['id'] ] ) ) {
				$alias[ $row['id'] ] = $after;
			} else {
				$after = (int) $row['id'];
			}
		}
		$in = wp_list_pluck( $list, 'id' );
		$to = static function ( $id ) use ( $alias, $in ) {
			if ( ! in_array( (int) $id, array_map( 'intval', $in ), true ) ) {
				return 0; // Not a step of this flow (trashed, deleted or elsewhere).
			}
			return isset( $alias[ $id ] ) ? (int) $alias[ $id ] : (int) $id;
		};
		foreach ( $kept as $i => $row ) {
			$sid   = (int) $row['id'];
			$type  = isset( $types[ $row['type'] ] ) ? $types[ $row['type'] ] : 'skip';
			$snote = array();
			$step  = array(
				'ref'      => $sid,
				'type'     => $type,
				'title'    => (string) get_the_title( $sid ),
				'page'     => Migrate::page( $sid, $snote ),
				'layout'   => Migrate::layout_of( $sid ),
				'products' => array(),
				'coupon'   => '',
				'bumps'    => array(),
				'offer'    => array(),
				'next'     => isset( $kept[ $i + 1 ] ) ? (int) $kept[ $i + 1 ]['id'] : 0,
				'no'       => 0,
				'notes'    => array(),
			);
			if ( $instant && in_array( $type, array( 'checkout', 'thankyou' ), true ) ) {
				$step['page'] = 0;
				$snote[]      = __( 'CartFlows drew this page with its “instant” layout (no page to copy): it gets our starter page.', 'aluleth-funnels' );
			}
			if ( 'checkout' === $type ) {
				$lines = array();
				foreach ( (array) get_post_meta( $sid, 'wcf-checkout-products', true ) as $line ) {
					if ( ! is_array( $line ) || ( isset( $line['add_to_cart'] ) && 'no' === $line['add_to_cart'] ) ) {
						continue;
					}
					$lines[] = array(
						'id'  => isset( $line['product'] ) ? (int) $line['product'] : 0,
						'qty' => isset( $line['quantity'] ) ? (int) $line['quantity'] : 1,
					);
					if ( ! empty( $line['discount_type'] ) && ! empty( $line['discount_value'] ) && 'coupon' !== $line['discount_type'] ) {
						$snote[] = __( 'A discount set on a product line is not kept: use a coupon on the checkout instead.', 'aluleth-funnels' );
					}
				}
				$step['products'] = Migrate::products( $lines, $snote );
				$step['bumps']    = self::bumps( $sid, $snote );
			}
			if ( in_array( $type, array( 'upsell', 'downsell' ), true ) ) {
				$product = get_post_meta( $sid, 'wcf-offer-product', true );
				$product = is_array( $product ) ? reset( $product ) : $product;
				$qty     = (int) get_post_meta( $sid, 'wcf-offer-quantity', true );
				if ( $product ) {
					$step['products'] = Migrate::products(
						array(
							array(
								'id'  => (int) $product,
								'qty' => $qty ? $qty : 1,
							),
						),
						$snote
					);
				} else {
					$snote[] = __( 'No product found for this offer: choose it on the canvas.', 'aluleth-funnels' );
				}
				$step['offer'] = Migrate::price_change( (string) get_post_meta( $sid, 'wcf-offer-discount', true ), get_post_meta( $sid, 'wcf-offer-discount-value', true ) );
				$yes           = (int) get_post_meta( $sid, 'wcf-yes-next-step', true );
				$no            = (int) get_post_meta( $sid, 'wcf-no-next-step', true );
				$yes           = $yes ? $yes : ( isset( $row['row']['offer_yes_step_id'] ) ? (int) $row['row']['offer_yes_step_id'] : 0 );
				$no            = $no ? $no : ( isset( $row['row']['offer_no_step_id'] ) ? (int) $row['row']['offer_no_step_id'] : 0 );
				if ( $yes && $to( $yes ) ) {
					$step['next'] = $to( $yes );
				}
				if ( $no && $to( $no ) !== $step['next'] ) {
					$step['no'] = $to( $no );
				}
			}
			if ( 'optin' === $type && get_post_meta( $sid, 'wcf-optin-product', true ) ) {
				$snote[] = __( 'CartFlows made a free order for each sign-up; here the opt-in adds the person to your contacts instead.', 'aluleth-funnels' );
			}
			$step['notes'] = $snote;
			$steps[]       = $step;
		}
		if ( ! $steps ) {
			return null;
		}
		return array(
			'id'    => (int) $id,
			'title' => (string) $flow->post_title,
			'store' => (int) get_option( '_cartflows_store_checkout', 0 ) === (int) $id,
			'steps' => $steps,
			'notes' => $notes,
		);
	}

	/**
	 * Order bumps of a checkout (CartFlows Pro: `wcf-order-bumps`, or the older single bump).
	 *
	 * @param int   $sid   Step id.
	 * @param array $notes Notes (filled).
	 * @return array[]
	 */
	private static function bumps( $sid, array &$notes ) {
		$out  = array();
		$list = get_post_meta( $sid, 'wcf-order-bumps', true );
		if ( ! is_array( $list ) || ! $list ) {
			$list = array();
			if ( 'yes' === get_post_meta( $sid, 'wcf-order-bump', true ) ) {
				$list[] = array(
					'status'         => 'yes',
					'product'        => get_post_meta( $sid, 'wcf-order-bump-product', true ),
					'discount_type'  => get_post_meta( $sid, 'wcf-order-bump-discount', true ),
					'discount_value' => get_post_meta( $sid, 'wcf-order-bump-discount-value', true ),
					'title'          => get_post_meta( $sid, 'wcf-order-bump-label', true ),
					'hl_text'        => get_post_meta( $sid, 'wcf-order-bump-hl-text', true ),
					'desc_text'      => get_post_meta( $sid, 'wcf-order-bump-desc', true ),
					'position'       => get_post_meta( $sid, 'wcf-order-bump-position', true ),
				);
			}
		}
		foreach ( $list as $bump ) {
			if ( ! is_array( $bump ) ) {
				continue;
			}
			$product = isset( $bump['product'] ) ? $bump['product'] : 0;
			$product = is_array( $product ) ? reset( $product ) : $product;
			$lines   = Migrate::products( array( array( 'id' => (int) $product ) ), $notes );
			if ( ! $lines ) {
				$notes[] = __( 'An order bump without a product was left out.', 'aluleth-funnels' );
				continue;
			}
			$change = Migrate::price_change( isset( $bump['discount_type'] ) ? $bump['discount_type'] : '', isset( $bump['discount_value'] ) ? $bump['discount_value'] : 0 );
			$head   = '';
			foreach ( array( 'hl_text', 'title', 'label' ) as $key ) {
				if ( '' === $head && ! empty( $bump[ $key ] ) && is_string( $bump[ $key ] ) ) {
					$head = wp_strip_all_tags( $bump[ $key ] );
				}
			}
			$out[] = array(
				'on'       => ! isset( $bump['status'] ) || in_array( $bump['status'], array( 'yes', true, 1, '1', 'true' ), true ),
				'product'  => $lines[0]['id'],
				'mode'     => $change['mode'],
				'value'    => $change['value'],
				'headline' => $head,
				'text'     => isset( $bump['desc_text'] ) ? wp_strip_all_tags( (string) $bump['desc_text'] ) : '',
				'place'    => Migrate::place( isset( $bump['position'] ) ? $bump['position'] : '' ),
			);
		}
		return $out;
	}
}
