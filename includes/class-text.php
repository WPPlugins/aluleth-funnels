<?php
/**
 * Text helpers that count characters, not bytes, with or without the PHP
 * mbstring extension.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Text.
 */
final class Text {

	/**
	 * The first characters of a text (UTF-8 aware).
	 *
	 * @param string $text   Text.
	 * @param int    $length Most characters kept.
	 * @return string
	 */
	public static function cut( $text, $length ) {
		$text = (string) $text;
		if ( preg_match( '/^.{0,' . max( 0, (int) $length ) . '}/su', $text, $m ) ) {
			return $m[0];
		}
		return wp_check_invalid_utf8( substr( $text, 0, (int) $length ), true ); // Not valid UTF-8: cut by bytes, then cleaned.
	}

	/**
	 * Number of characters of a text.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function length( $text ) {
		$text  = (string) $text;
		$count = preg_match_all( '/./su', $text );
		return false === $count ? strlen( $text ) : (int) $count;
	}

	/**
	 * Lower case (the letters A-Z only without mbstring).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}
}
