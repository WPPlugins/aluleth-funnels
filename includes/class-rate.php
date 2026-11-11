<?php
/**
 * Rate limits that hold when many requests arrive at the same moment: the
 * count is one options row, raised with a single UPDATE (atomic in the
 * database), then read back.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Rate.
 */
final class Rate {

	/**
	 * Prefix of the rows.
	 */
	const PREFIX = 'alfn_rl_';

	/**
	 * Counts one more hit of a key in the current window and says whether it
	 * is still within the limit.
	 *
	 * @param string $key    What is limited (hashed: no address is stored).
	 * @param int    $limit  Hits allowed in the window.
	 * @param int    $window Window in seconds.
	 * @return bool
	 */
	public static function hit( $key, $limit, $window ) {
		global $wpdb;
		$window = max( 60, (int) $window );
		$bucket = str_pad( (string) intdiv( time(), $window ), 12, '0', STR_PAD_LEFT );
		$name   = self::PREFIX . $window . '_' . $bucket . '_' . substr( md5( (string) $key ), 0, 20 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- a counter that must be atomic.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '0', 'off')", $name ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s", $name ) );
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		// phpcs:enable
		if ( 1 === $count ) {
			self::clean( $window, $bucket );
		}
		return $count <= (int) $limit;
	}

	/**
	 * Removes the rows of past windows (when a new row starts).
	 *
	 * @param int    $window Window in seconds.
	 * @param string $bucket Current window.
	 * @return void
	 */
	private static function clean( $window, $bucket ) {
		global $wpdb;
		$like = $wpdb->esc_like( self::PREFIX . $window . '_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s", $like, self::PREFIX . $window . '_' . $bucket ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Removes every row (uninstall).
	 *
	 * @return void
	 */
	public static function forget() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
