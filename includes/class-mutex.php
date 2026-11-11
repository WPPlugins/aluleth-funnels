<?php
/**
 * A lock shared by every PHP process of the site: one row of the options
 * table, inserted with INSERT IGNORE (the unique option name makes it atomic,
 * also with a persistent object cache). A lock left by a process that stopped
 * is taken over once it is stale; only the stale value read is removed, so two
 * processes can never both take it over.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Mutex.
 */
final class Mutex {

	/**
	 * Takes a lock.
	 *
	 * @param string $name  Lock name (an option name, at most 191 characters).
	 * @param int    $stale Seconds after which a lock left behind is taken over.
	 * @return string Token to give back to release(), '' when another process holds it.
	 */
	public static function take( $name, $stale = 120 ) {
		global $wpdb;
		$token = wp_generate_password( 12, false ) . '|' . time();
		for ( $try = 0; $try < 2; $try++ ) {
			$got = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $got ) {
				return $token;
			}
			$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$at   = (int) substr( strrchr( $held, '|' ), 1 );
			if ( '' !== $held && $at > time() - $stale ) {
				return '';
			}
			// Stale (or gone meanwhile): remove exactly the value read, then try once more.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return '';
	}

	/**
	 * Takes a lock, waiting a little when another process holds it (short
	 * operations).
	 *
	 * @param string $name    Lock name.
	 * @param int    $stale   Seconds after which a lock left behind is taken over.
	 * @param float  $seconds Longest wait.
	 * @return string Token, '' when the lock could not be taken in time.
	 */
	public static function wait( $name, $stale = 60, $seconds = 10.0 ) {
		$until = microtime( true ) + $seconds;
		do {
			$token = self::take( $name, $stale );
			if ( '' !== $token ) {
				return $token;
			}
			usleep( 100000 );
		} while ( microtime( true ) < $until );
		return '';
	}

	/**
	 * Gives a lock back.
	 *
	 * @param string $name  Lock name.
	 * @param string $token Token of take().
	 * @return void
	 */
	public static function release( $name, $token ) {
		global $wpdb;
		if ( '' !== $token ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
