<?php
/**
 * Our script for the WooCommerce Checkout block (the options, quantities and
 * order bump of a funnel checkout). Loaded only when WooCommerce Blocks asks
 * for integrations, so the interface exists.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Woo_Blocks_Integration.
 */
final class Woo_Blocks_Integration implements IntegrationInterface {

	/**
	 * Name of the integration.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'aluleth-funnels';
	}

	/**
	 * Registers the script.
	 *
	 * @return void
	 */
	public function initialize() {
		wp_register_script(
			'aluleth-funnels-woo-blocks',
			plugins_url( 'assets/woo-blocks.js', ALULETH_FUNNELS_FILE ),
			array( 'wc-blocks-checkout', 'wp-element', 'wp-data', 'wp-i18n', 'wp-hooks' ),
			ALULETH_FUNNELS_VERSION,
			true
		);
		wp_set_script_translations( 'aluleth-funnels-woo-blocks', 'aluleth-funnels', ALULETH_FUNNELS_DIR . '/languages' );
	}

	/**
	 * Scripts for the front end.
	 *
	 * @return string[]
	 */
	public function get_script_handles() {
		return array( 'aluleth-funnels-woo-blocks' );
	}

	/**
	 * Scripts for the editor (none: our parts only show in funnel checkouts).
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Data for the script.
	 *
	 * @return array
	 */
	public function get_script_data() {
		return array();
	}
}
