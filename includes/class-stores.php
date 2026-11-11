<?php
/**
 * The stores a funnel can sell from: WooCommerce (Store_Woo), FluentCart
 * (Store_Fluent) and Aluleth Commerce (Store_Commerce). Each funnel sells from one store.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Stores.
 */
final class Stores {

	/**
	 * Store keys and their classes.
	 *
	 * @return array<string, string>
	 */
	public static function all() {
		return array(
			'woocommerce' => Store_Woo::class,
			'fluentcart'  => Store_Fluent::class,
			Store_Commerce::KEY => Store_Commerce::class,
		);
	}

	/**
	 * Class of a store (WooCommerce when unknown).
	 *
	 * @param string $key Store key.
	 * @return string
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : Store_Woo::class;
	}

	/**
	 * Keys of the active stores.
	 *
	 * @return string[]
	 */
	public static function active() {
		$out = array();
		foreach ( self::all() as $key => $class ) {
			if ( $class::active() ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Hooks of the active stores.
	 *
	 * @return void
	 */
	public static function hooks() {
		foreach ( self::all() as $class ) {
			$class::hooks();
		}
	}

	/**
	 * Formats an amount in cents for a store.
	 *
	 * @param string $key   Store key.
	 * @param int    $cents Amount.
	 * @return string
	 */
	public static function money( $key, $cents ) {
		$class = self::get( $key );
		return $class::active() ? $class::money( (int) $cents ) : number_format_i18n( $cents / 100, 2 );
	}
}
