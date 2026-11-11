<?php
/**
 * Aluleth Funnels tables.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
final class Installer {

	/**
	 * Database version of the Funnels tables.
	 */
	const DB_VERSION = '0.7.0';

	/**
	 * Table name with the site prefix.
	 *
	 * @param string $name stats or orders.
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'aluleth_funnel_' . $name;
	}

	/**
	 * Every table of the plugin.
	 *
	 * @return string[]
	 */
	public static function tables() {
		return array( self::table( 'stats' ), self::table( 'orders' ) );
	}

	/**
	 * Creates or updates the tables.
	 *
	 * - aluleth_funnel_stats: one row per step and day (visits, people who went on, revenue in cents).
	 * - aluleth_funnel_orders: orders placed through a funnel checkout (store, order, total, refunded part,
	 *   the order bumps' part (0.2.0), each bump shown and what it added as JSON key => cents (0: shown, not taken) (0.7.0), paid or not;
	 *   paid_day is the site's day, the same day the step's numbers use; ab_step: the version of the step
	 *   under A/B test the buyer saw (0.8.0); payment method id and name as the store recorded them, each
	 *   one-click offer's answer as JSON step id => answer, and the visit (Aluleth Funnels Pro) the order
	 *   came from (0.9.0); the buyer's consent at payment, 1 statistics + 2 marketing (0.10.0)).
	 *
	 * Funnels and steps themselves are posts (aluleth_funnel, aluleth_step): see Types.
	 *
	 * @return void
	 */
	public static function install() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$stats   = self::table( 'stats' );
		$orders  = self::table( 'orders' );
		dbDelta(
			"CREATE TABLE {$stats} (
  step_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  funnel_id bigint(20) unsigned NOT NULL DEFAULT 0,
  visits int(10) unsigned NOT NULL DEFAULT 0,
  conversions int(10) unsigned NOT NULL DEFAULT 0,
  revenue bigint(20) NOT NULL DEFAULT 0,
  skipped int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (step_id,day),
  KEY funnel_day (funnel_id,day)
) $charset;"
		);
		dbDelta(
			"CREATE TABLE {$orders} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  funnel_id bigint(20) unsigned NOT NULL,
  step_id bigint(20) unsigned NOT NULL,
  store varchar(20) NOT NULL,
  order_id bigint(20) unsigned NOT NULL,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  contact_id bigint(20) unsigned NOT NULL DEFAULT 0,
  total bigint(20) NOT NULL DEFAULT 0,
  refunded bigint(20) NOT NULL DEFAULT 0,
  bump bigint(20) NOT NULL DEFAULT 0,
  bumps text NULL,
  ab_step bigint(20) unsigned NOT NULL DEFAULT 0,
  method varchar(40) NOT NULL DEFAULT '',
  method_title varchar(100) NOT NULL DEFAULT '',
  offers text NULL,
  visit_id bigint(20) unsigned NOT NULL DEFAULT 0,
  consent tinyint(3) unsigned NOT NULL DEFAULT 0,
  currency varchar(3) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'pending',
  created_at datetime NOT NULL,
  paid_at datetime DEFAULT NULL,
  paid_day date DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY store_order (store,order_id),
  KEY funnel_created (funnel_id,created_at),
  KEY funnel_paid (funnel_id,paid_day),
  KEY store_parent (store,parent_id),
  KEY visit (visit_id)
) $charset;"
		);
		// 0.1.1: the site's day of orders paid before.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, paid_at FROM %i WHERE paid_at IS NOT NULL AND paid_day IS NULL LIMIT 5000', $orders ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $rows as $row ) {
			$wpdb->update( $orders, array( 'paid_day' => get_date_from_gmt( (string) $row->paid_at, 'Y-m-d' ) ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		// 0.9.0: the payment method of orders placed before is read from the store, a few at a time (see Orders::fill_methods()).
		$before = (string) get_option( 'aluleth_funnels_db_version', '' );
		if ( '' !== $before && version_compare( $before, '0.6.0', '<' ) ) {
			update_option( 'aluleth_funnels_fill_methods', 1, false );
		}
		update_option( 'aluleth_funnels_db_version', self::DB_VERSION, true );
	}
}
