<?php
/**
 * Uninstall. Nothing is deleted unless the site owner asked for it in
 * Aluleth › Settings ("Aluleth Funnels: funnels, their pages and numbers").
 * Orders stay in the store. Shared data (contacts…) is only removed when no
 * other Aluleth plugin is left.
 *
 * @package Aluleth\Funnels
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/core/uninstall.php';

/**
 * Whether the data stays because the complete Aluleth Funnels Pro, which
 * includes this plugin, is still installed (only when this plugin is deleted on
 * its own, not when Aluleth Funnels Pro deletes its included copy).
 *
 * @return bool
 */
function aluleth_funnels_uninstall_kept() {
	return 'free' !== basename( __DIR__ ) && is_readable( WP_PLUGIN_DIR . '/aluleth-funnels-pro/free/includes/class-plugin.php' );
}

/**
 * Cleans the current site.
 *
 * @return void
 */
function aluleth_funnels_uninstall_site() {
	global $wpdb;
	if ( aluleth_funnels_uninstall_kept() ) {
		// Aluleth Funnels Pro (complete copy) includes this plugin: its funnels, offers and settings keep being used.
		aluleth_core_uninstall( __DIR__ );
		return;
	}
	// Short-lived records of one-click offers (locks, saved payment answers) never stay behind.
	foreach ( array( 'alfn_offer_lock_', 'alfn_lock_', 'alfn_rl_', '_transient_alfn_fc_vault_', '_transient_timeout_alfn_fc_vault_', '_transient_alfn_oc_', '_transient_timeout_alfn_oc_', '_transient_alfn_wc_vault_', '_transient_timeout_alfn_wc_vault_', '_transient_alfn_ppcp_vaulting', '_transient_timeout_alfn_ppcp_vaulting', '_transient_alfn_migrate_', '_transient_timeout_alfn_migrate_', '_transient_alfn_setup_blank_', '_transient_timeout_alfn_setup_blank_', '_transient_alfnp_ai_', '_transient_timeout_alfnp_ai_' ) as $aluleth_funnels_prefix ) {
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $aluleth_funnels_prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	wp_unschedule_hook( 'aluleth_funnels_offer_check' );
	wp_unschedule_hook( 'aluleth_funnels_woo_offer_check' );
	delete_option( 'aluleth_funnels_fill_methods' );
	// The setup assistant's answers.
	$aluleth_funnels_setup = get_option( 'aluleth_setup' );
	if ( is_array( $aluleth_funnels_setup ) && isset( $aluleth_funnels_setup['aluleth-funnels'] ) ) {
		unset( $aluleth_funnels_setup['aluleth-funnels'] );
		update_option( 'aluleth_setup', $aluleth_funnels_setup, false );
	}
	if ( get_option( 'aluleth_funnels_delete_data' ) ) {
		foreach ( array( 'aluleth_funnel', 'aluleth_step' ) as $aluleth_funnels_type ) {
			$aluleth_funnels_ids = get_posts(
				array(
					'post_type'      => $aluleth_funnels_type,
					'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future', 'trash', 'auto-draft' ),
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
			foreach ( $aluleth_funnels_ids as $aluleth_funnels_id ) {
				wp_delete_post( (int) $aluleth_funnels_id, true );
			}
		}
		foreach ( array( 'aluleth_funnel_stats', 'aluleth_funnel_orders', 'aluleth_funnel_visits' ) as $aluleth_funnels_table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $aluleth_funnels_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		delete_option( 'aluleth_funnels_db_version' );
		delete_option( 'aluleth_funnels_pro_db' );
		delete_option( 'aluleth_funnels_pro_visits_since' );
		delete_option( 'aluleth_funnels_delete_data' );
		delete_option( 'aluleth_funnels_base' );
		delete_option( 'aluleth_funnels_skip_editors' );
		delete_option( 'aluleth_funnels_store_checkout' );
		delete_option( 'aluleth_funnels_fonts' );
		delete_option( 'aluleth_funnels_tracking' );
	}
	aluleth_core_uninstall( __DIR__ );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $aluleth_funnels_site ) {
		switch_to_blog( $aluleth_funnels_site );
		aluleth_funnels_uninstall_site();
		restore_current_blog();
	}
} else {
	aluleth_funnels_uninstall_site();
}
