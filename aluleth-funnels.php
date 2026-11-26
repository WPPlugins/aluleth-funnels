<?php
/**
 * Plugin Name:       Aluleth Funnels
 * Description:       Sales funnels for WooCommerce and FluentCart on a visual canvas, with ready-made funnels: sales and opt-in pages, a checkout per funnel, order bumps, one-click upsells, thank-you pages, and the numbers of every step.
 * Version:           0.13.10
 * Requires at least: 7.0
 * Requires PHP:      7.4
 * Author:            Aluleth
 * Author URI:        https://profiles.wordpress.org/aluleth/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aluleth-funnels
 * Domain Path:       /languages
 *
 * @package Aluleth\Funnels
 */

defined( 'ABSPATH' ) || exit;

// The copy of Aluleth Funnels inside Aluleth Funnels Pro already runs in this
// request (the plugin is being activated next to it): nothing more to load.
if ( defined( 'ALULETH_FUNNELS_VERSION' ) ) {
	return;
}

define( 'ALULETH_FUNNELS_VERSION', '0.13.10' );
define( 'ALULETH_FUNNELS_FILE', __FILE__ );
define( 'ALULETH_FUNNELS_DIR', __DIR__ );
define( 'ALULETH_FUNNELS_CORE_MIN', '0.18.2' );

require_once __DIR__ . '/core/loader.php';

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Aluleth\\Funnels\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = ALULETH_FUNNELS_DIR . '/includes/class-' . strtolower( str_replace( '_', '-', $relative ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Starts the plugin once the core is loaded.
 *
 * @return void
 */
function aluleth_funnels_boot() {
	if ( ! function_exists( 'aluleth_core' ) || ! aluleth_core()->at_least( ALULETH_FUNNELS_CORE_MIN ) ) {
		add_action( 'admin_notices', 'aluleth_funnels_core_notice' );
		return;
	}
	\Aluleth\Funnels\Plugin::instance()->boot();
}
add_action( 'plugins_loaded', 'aluleth_funnels_boot', 10 );

/**
 * WooCommerce: works with its order tables (HPOS) and its Checkout block.
 *
 * @return void
 */
function aluleth_funnels_woocommerce_features() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'aluleth_funnels_woocommerce_features' );

/**
 * Notice shown when another Aluleth plugin ships an older core.
 *
 * @return void
 */
function aluleth_funnels_core_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! current_user_can( 'activate_plugins' ) || ! $screen || ! in_array( $screen->id, array( 'plugins', 'plugins-network' ), true ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>' . esc_html__( 'Aluleth Funnels needs a newer version of your other Aluleth plugins. Please update them.', 'aluleth-funnels' ) . '</p></div>';
}

/**
 * Activation: tables, then the funnel addresses.
 *
 * @return void
 */
function aluleth_funnels_activate() {
	aluleth_core_elect();
	if ( ! function_exists( 'aluleth_core' ) ) {
		return;
	}
	\Aluleth\Core\Installer::install();
	\Aluleth\Funnels\Installer::install();
	\Aluleth\Funnels\Types::register();
	flush_rewrite_rules( false );
}
register_activation_hook( __FILE__, 'aluleth_funnels_activate' );

/**
 * Deactivation: the funnel addresses stop working; nothing is deleted.
 *
 * @return void
 */
function aluleth_funnels_deactivate() {
	require_once __DIR__ . '/core/uninstall.php';
	aluleth_core_deactivate( __DIR__ );
	unregister_post_type( 'aluleth_step' );
	flush_rewrite_rules( false );
}
register_deactivation_hook( __FILE__, 'aluleth_funnels_deactivate' );
