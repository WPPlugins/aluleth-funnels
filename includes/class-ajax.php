<?php
/**
 * Background requests of the canvas: where steps sit, product search.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Ajax.
 */
final class Ajax {

	/**
	 * Checks access and nonce; returns the funnel.
	 *
	 * @return array
	 */
	private static function funnel() {
		if ( ! current_user_can( Admin::cap() ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to manage funnels.', 'aluleth-funnels' ) ), 403 );
		}
		check_ajax_referer( 'aluleth_funnels_ajax', 'nonce' );
		$funnel = Funnels::get( isset( $_POST['funnel'] ) ? absint( $_POST['funnel'] ) : 0 );
		if ( ! $funnel ) {
			wp_send_json_error( array( 'message' => __( 'This funnel no longer exists.', 'aluleth-funnels' ) ), 404 );
		}
		return $funnel;
	}

	/**
	 * Saves where the steps sit on the canvas.
	 *
	 * @return void
	 */
	public static function layout() {
		$funnel = self::funnel();
		$raw    = isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aluleth_funnels_ajax' ) && isset( $_POST['nodes'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['nodes'] ) ), true ) : null;
		$nodes  = $funnel['nodes'];
		if ( is_array( $raw ) ) {
			foreach ( $raw as $sid => $xy ) {
				if ( isset( $nodes[ (int) $sid ] ) && is_array( $xy ) ) {
					$nodes[ (int) $sid ] = array(
						'x' => max( 0, min( 4000, (int) ( isset( $xy['x'] ) ? $xy['x'] : 0 ) ) ),
						'y' => max( 0, min( 4000, (int) ( isset( $xy['y'] ) ? $xy['y'] : 0 ) ) ),
					);
				}
			}
		}
		Funnels::save( $funnel['id'], array( 'nodes' => $nodes ) );
		wp_send_json_success( array( 'nodes' => $nodes ) );
	}

	/**
	 * Products of the funnel's store matching a search.
	 *
	 * @return void
	 */
	public static function products() {
		$funnel = self::funnel();
		$store  = Stores::get( $funnel['store'] );
		if ( ! $store::active() ) {
			wp_send_json_success( array( 'items' => array() ) );
		}
		$term = isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aluleth_funnels_ajax' ) && isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
		wp_send_json_success( array( 'items' => $store::search( substr( $term, 0, 80 ) ) ) );
	}
}
