<?php
/**
 * Import source: WPFunnels (funnels and steps are posts; the flow is the
 * canvas graph in `_funnel_data`: output_1 = next or "yes", output_2 = "no").
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Migrate_Wpfunnels.
 */
final class Migrate_Wpfunnels {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return 'WPFunnels';
	}

	/**
	 * Whether the plugin is on.
	 *
	 * @return bool
	 */
	public static function active() {
		return defined( 'WPFNL_VERSION' ) || class_exists( '\WPFunnels\Wpfnl' );
	}

	/**
	 * Funnels on this site.
	 *
	 * @return array[]
	 */
	public static function found() {
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'        => 'wpfunnels',
				'post_status'      => array( 'publish', 'draft', 'private', 'pending', 'future' ),
				'posts_per_page'   => 200,
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			)
		) as $funnel ) {
			$type = (string) get_post_meta( $funnel->ID, '_wpfnl_funnel_type', true );
			if ( in_array( $type, array( 'lms' ), true ) ) {
				continue;
			}
			$out[] = array(
				'id'     => (int) $funnel->ID,
				'title'  => (string) $funnel->post_title,
				'steps'  => count( self::list_steps( (int) $funnel->ID ) ),
				'status' => (string) $funnel->post_status,
			);
		}
		return $out;
	}

	/**
	 * Steps in their list order: id, type.
	 *
	 * @param int $funnel Funnel id.
	 * @return array[]
	 */
	private static function list_steps( $funnel ) {
		$raw = get_post_meta( $funnel, '_steps_order', true );
		$raw = is_array( $raw ) && $raw ? $raw : get_post_meta( $funnel, '_steps', true );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			$id   = is_array( $row ) && isset( $row['id'] ) ? (int) $row['id'] : 0;
			$post = $id ? get_post( $id ) : null;
			if ( ! $post || 'wpfunnel_steps' !== $post->post_type || 'trash' === $post->post_status ) {
				continue;
			}
			$type  = (string) get_post_meta( $id, '_step_type', true );
			$out[] = array(
				'id'   => $id,
				'type' => '' !== $type ? $type : ( isset( $row['step_type'] ) ? (string) $row['step_type'] : 'landing' ),
			);
		}
		return $out;
	}

	/**
	 * The canvas graph: step id => [next step id, "no" step id], following conditions on their "yes" side.
	 *
	 * @param int   $funnel Funnel id.
	 * @param array $notes  Notes (filled).
	 * @return array<int, array{0: int, 1: int}>|null Null when the funnel has no graph.
	 */
	private static function graph( $funnel, array &$notes ) {
		$data = get_post_meta( $funnel, '_funnel_data', true );
		if ( is_string( $data ) ) {
			$data = json_decode( $data, true );
		}
		$nodes = is_array( $data ) && isset( $data['drawflow']['Home']['data'] ) && is_array( $data['drawflow']['Home']['data'] ) ? $data['drawflow']['Home']['data'] : null;
		if ( null === $nodes ) {
			return null;
		}
		$step_of = static function ( $node_id ) use ( $nodes ) {
			$node = isset( $nodes[ $node_id ] ) ? $nodes[ $node_id ] : null;
			return is_array( $node ) && ! empty( $node['data']['step_id'] ) ? (int) $node['data']['step_id'] : 0;
		};
		$target  = static function ( $node, $output ) {
			return isset( $node['outputs'][ $output ]['connections'][0]['node'] ) ? (string) $node['outputs'][ $output ]['connections'][0]['node'] : '';
		};
		$said    = false;
		// A node's step, walking through condition nodes on their "yes" side.
		$walk = static function ( $node_id ) use ( $nodes, $step_of, $target, &$said ) {
			$guard = 0;
			while ( '' !== $node_id && isset( $nodes[ $node_id ] ) && $guard++ < 30 ) {
				$step = $step_of( $node_id );
				if ( $step ) {
					return $step;
				}
				$said    = true;
				$node_id = $target( $nodes[ $node_id ], 'output_1' );
			}
			return 0;
		};
		$out  = array();
		foreach ( $nodes as $node_id => $node ) {
			$step = $step_of( $node_id );
			if ( ! $step || ! is_array( $node ) ) {
				continue;
			}
			$out[ $step ] = array( $walk( $target( $node, 'output_1' ) ), $walk( $target( $node, 'output_2' ) ) );
		}
		if ( $said ) {
			$notes[] = __( 'Its conditional steps are not imported: the funnel follows their “yes” side. Aluleth Funnels Pro has conditions to add back on the canvas.', 'aluleth-funnels' );
		}
		return $out;
	}

	/**
	 * Whether a page holds a WPFunnels opt-in form.
	 *
	 * @param int $page Page id.
	 * @return bool
	 */
	private static function has_optin( $page ) {
		$post = get_post( $page );
		$text = $post ? (string) $post->post_content : '';
		return false !== strpos( $text, 'wpfunnels/optin-form' ) || false !== strpos( $text, '[wpf_optin_form' ) || false !== strpos( (string) get_post_meta( $page, '_elementor_data', true ), 'wpfnl-optin-form' );
	}

	/**
	 * A funnel as a neutral funnel.
	 *
	 * @param int $id Funnel id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$funnel = get_post( (int) $id );
		if ( ! $funnel || 'wpfunnels' !== $funnel->post_type ) {
			return null;
		}
		$notes = array();
		$list  = self::list_steps( (int) $id );
		$graph = self::graph( (int) $id, $notes );
		$types = array(
			'landing'  => 'sales',
			'custom'   => 'sales',
			'checkout' => 'checkout',
			'upsell'   => 'upsell',
			'downsell' => 'downsell',
			'thankyou' => 'thankyou',
		);
		$steps = array();
		$count = count( $list );
		foreach ( $list as $i => $row ) {
			$sid   = (int) $row['id'];
			$type  = isset( $types[ $row['type'] ] ) ? $types[ $row['type'] ] : 'skip';
			$snote = array();
			if ( 'sales' === $type && self::has_optin( $sid ) ) {
				$type = 'optin';
			}
			$next = null !== $graph ? ( isset( $graph[ $sid ] ) ? $graph[ $sid ][0] : 0 ) : ( $i + 1 < $count ? (int) $list[ $i + 1 ]['id'] : 0 );
			$no   = null !== $graph && isset( $graph[ $sid ] ) ? $graph[ $sid ][1] : 0;
			$step = array(
				'ref'      => $sid,
				'type'     => $type,
				'title'    => (string) get_the_title( $sid ),
				'page'     => Migrate::page( $sid, $snote ),
				'layout'   => Migrate::layout_of( $sid ),
				'products' => array(),
				'coupon'   => '',
				'bumps'    => array(),
				'offer'    => array(),
				'next'     => $next,
				'no'       => $no && $no !== $next ? $no : 0,
				'notes'    => array(),
			);
			if ( 'checkout' === $type ) {
				$lines = array();
				foreach ( (array) get_post_meta( $sid, '_wpfnl_checkout_products', true ) as $line ) {
					if ( is_array( $line ) && ! empty( $line['id'] ) ) {
						$lines[] = array(
							'id'  => (int) $line['id'],
							'qty' => isset( $line['quantity'] ) ? (int) $line['quantity'] : 1,
						);
					}
				}
				$step['products'] = Migrate::products( $lines, $snote );
				$main             = get_post_meta( $sid, '_wpfnl_checkout_discount_main_product', true );
				if ( is_array( $main ) && ! empty( $main['discountOptions'] ) && 'original' !== $main['discountOptions'] ) {
					$snote[] = __( 'The discount on the main product is not kept: use a coupon on the checkout instead.', 'aluleth-funnels' );
				}
				$coupon = get_post_meta( $sid, '_wpfnl_checkout_auto_coupon', true );
				if ( is_string( $coupon ) && '' !== trim( $coupon ) && 'no' !== $coupon ) {
					$step['coupon'] = sanitize_text_field( $coupon );
				}
				$step['bumps'] = self::bumps( $sid, $snote );
			}
			if ( in_array( $type, array( 'upsell', 'downsell' ), true ) ) {
				$list_key = 'upsell' === $type ? '_wpfnl_upsell_products' : '_wpfnl_downsell_products';
				$raw      = get_post_meta( $sid, $list_key, true );
				$raw      = is_array( $raw ) && $raw ? $raw : ( 'downsell' === $type ? get_post_meta( $sid, '_wpfnl_downsell_product', true ) : array() );
				$lines    = array();
				foreach ( is_array( $raw ) ? $raw : array() as $line ) {
					if ( is_array( $line ) && ! empty( $line['id'] ) ) {
						$lines[] = array(
							'id'  => (int) $line['id'],
							'qty' => isset( $line['quantity'] ) ? (int) $line['quantity'] : 1,
						);
					}
				}
				$step['products'] = Migrate::products( array_slice( $lines, 0, 1 ), $snote );
				if ( ! $step['products'] ) {
					$snote[] = __( 'No product found for this offer: choose it on the canvas.', 'aluleth-funnels' );
				}
				$discount      = get_post_meta( $sid, 'upsell' === $type ? '_wpfnl_upsell_discount' : '_wpfnl_downsell_discount', true );
				$step['offer'] = is_array( $discount ) ? Migrate::price_change( isset( $discount['discountType'] ) ? $discount['discountType'] : '', isset( $discount['discountValue'] ) ? $discount['discountValue'] : 0 ) : array();
			}
			$step['notes'] = $snote;
			$steps[]       = $step;
		}
		if ( ! $steps ) {
			return null;
		}
		// The first step is the one nothing leads to (WPFunnels keeps it in `_first_step`).
		$first = (int) get_post_meta( (int) $id, '_first_step', true );
		if ( $first ) {
			$front = array();
			$rest  = array();
			foreach ( $steps as $step ) {
				if ( $step['ref'] === $first ) {
					$front[] = $step;
				} else {
					$rest[] = $step;
				}
			}
			$steps = array_merge( $front, $rest );
		}
		return array(
			'id'    => (int) $id,
			'title' => (string) $funnel->post_title,
			'store' => 'store_checkout' === get_post_meta( (int) $id, '_wpfnl_funnel_type', true ),
			'steps' => $steps,
			'notes' => $notes,
		);
	}

	/**
	 * Order bumps of a checkout (`order-bump-settings`: one entry per bump).
	 *
	 * @param int   $sid   Step id.
	 * @param array $notes Notes (filled).
	 * @return array[]
	 */
	private static function bumps( $sid, array &$notes ) {
		$list = get_post_meta( $sid, 'order-bump-settings', true );
		if ( is_array( $list ) && isset( $list['product'] ) ) {
			$list = array( $list ); // The older single-bump form.
		}
		$out = array();
		foreach ( is_array( $list ) ? $list : array() as $bump ) {
			if ( ! is_array( $bump ) || empty( $bump['product'] ) ) {
				continue;
			}
			$lines = Migrate::products( array( array( 'id' => (int) $bump['product'] ) ), $notes );
			if ( ! $lines ) {
				continue;
			}
			$change = Migrate::price_change( isset( $bump['discountOption'] ) ? $bump['discountOption'] : '', isset( $bump['discountValue'] ) ? $bump['discountValue'] : 0 );
			$out[] = array(
				'on'       => ! isset( $bump['isEnabled'] ) || ( true === $bump['isEnabled'] || 'yes' === $bump['isEnabled'] || '1' === (string) $bump['isEnabled'] || 'true' === $bump['isEnabled'] ),
				'product'  => $lines[0]['id'],
				'mode'     => $change['mode'],
				'value'    => $change['value'],
				'headline' => isset( $bump['checkBoxLabel'] ) ? wp_strip_all_tags( (string) $bump['checkBoxLabel'] ) : '',
				'text'     => isset( $bump['productDescriptionText'] ) ? wp_strip_all_tags( (string) $bump['productDescriptionText'] ) : '',
				'place'    => Migrate::place( isset( $bump['position'] ) ? $bump['position'] : '' ),
				'kind'     => ! empty( $bump['isReplace'] ) && 'no' !== $bump['isReplace'] ? 'replace' : 'add',
			);
		}
		return $out;
	}
}
