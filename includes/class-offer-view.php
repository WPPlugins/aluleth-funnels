<?php
/**
 * HTML of the options, quantities and order bump of a funnel checkout, for
 * checkouts drawn on the server (WooCommerce classic checkout, FluentCart, Aluleth Commerce).
 * The Checkout block draws the same parts in its own script (woo-blocks.js).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Offer_View.
 */
final class Offer_View {

	/**
	 * Options (pick one) and quantities.
	 *
	 * @param array $view View data (Woo_Checkout::view or Fluent_Checkout::view).
	 * @return string
	 */
	public static function options( array $view ) {
		if ( empty( $view['options'] ) ) {
			return '';
		}
		$one   = 'one' === $view['choice'];
		$html  = '<fieldset class="alfn-offer" data-alfn-offer data-step="' . esc_attr( (string) $view['step'] ) . '">';
		$html .= '<legend class="alfn-offer__title">' . esc_html( $one ? __( 'Choose your option', 'aluleth-funnels' ) : __( 'Your order', 'aluleth-funnels' ) ) . '</legend>';
		foreach ( $view['options'] as $option ) {
			$id    = 'alfn-option-' . (int) $option['id'];
			$html .= '<div class="alfn-offer__row' . ( $option['selected'] ? ' is-selected' : '' ) . '">';
			if ( $one ) {
				$html .= '<input type="radio" class="alfn-offer__pick" name="alfn_option" id="' . esc_attr( $id ) . '" value="' . esc_attr( (string) $option['id'] ) . '"' . checked( $option['selected'], true, false ) . '>';
				$html .= '<label for="' . esc_attr( $id ) . '" class="alfn-offer__name">' . esc_html( $option['label'] ) . '</label>';
			} else {
				$html .= '<span class="alfn-offer__name" id="' . esc_attr( $id ) . '">' . esc_html( $option['label'] ) . '</span>';
			}
			$html .= '<span class="alfn-offer__price">' . esc_html( $option['price'] ) . '</span>';
			if ( $view['qty'] && ( ! $one || $option['selected'] ) ) {
				$html .= '<label class="alfn-offer__qty"><span class="screen-reader-text">' . esc_html(
					/* translators: %s: product name. */
					sprintf( __( 'Quantity of %s', 'aluleth-funnels' ), $option['label'] )
				) . '</span><input type="number" min="1" max="99" step="1" inputmode="numeric" id="alfn-qty-' . esc_attr( (string) $option['id'] ) . '" name="alfn_qty[' . esc_attr( (string) $option['id'] ) . ']" value="' . esc_attr( (string) $option['qty'] ) . '" data-id="' . esc_attr( (string) $option['id'] ) . '"></label>';
			}
			$html .= '</div>';
		}
		return $html . '</fieldset>';
	}

	/**
	 * The bumps of a checkout at one place (an empty box when none shows now,
	 * so the checkout can fill it after a change).
	 *
	 * @param array  $view  View data.
	 * @param string $place Place.
	 * @return string
	 */
	public static function bumps( array $view, $place ) {
		$html = '<div class="alfn-bumps" data-alfn-bumps="' . esc_attr( (string) $place ) . '" data-step="' . esc_attr( (string) $view['step'] ) . '">';
		foreach ( isset( $view['bumps'] ) ? $view['bumps'] : array() as $bump ) {
			if ( $place === $bump['place'] ) {
				$html .= self::bump_box( $bump, (int) $view['step'] );
			}
		}
		return $html . '</div>';
	}

	/**
	 * The first order bump shown (one place, as before several bumps).
	 *
	 * @param array $view View data.
	 * @return string
	 */
	public static function bump( array $view ) {
		return empty( $view['bump'] ) ? '' : self::bump_box( $view['bump'], (int) $view['step'] );
	}

	/**
	 * One order bump.
	 *
	 * @param array $bump Bump view.
	 * @param int   $step Step id.
	 * @return string
	 */
	public static function bump_box( array $bump, $step ) {
		$key   = isset( $bump['key'] ) ? (string) $bump['key'] : 'main';
		$id    = 'alfn-bump-' . (int) $step . ( 'main' === $key ? '' : '-' . $key );
		$html  = '<div class="alfn-bump alfn-bump--' . esc_attr( $bump['look'] ) . ( $bump['taken'] ? ' is-taken' : '' ) . '" data-alfn-bump data-key="' . esc_attr( $key ) . '" data-step="' . esc_attr( (string) $step ) . '">';
		$html .= '<input type="hidden" name="' . esc_attr( 'alfn_bump_shown[' . $key . ']' ) . '" value="1">';
		if ( 'card' === $bump['look'] && '' !== $bump['image'] ) {
			$html .= '<img class="alfn-bump__image" src="' . esc_url( $bump['image'] ) . '" alt="" width="64" height="64" loading="lazy">';
		}
		$html .= '<div class="alfn-bump__body">';
		$html .= '<input type="checkbox" class="alfn-bump__tick" name="' . esc_attr( 'alfn_bump[' . $key . ']' ) . '" value="1" id="' . esc_attr( $id ) . '"' . checked( $bump['taken'], true, false ) . ( '' !== $bump['text'] ? ' aria-describedby="' . esc_attr( $id . '-text' ) . '"' : '' ) . '>';
		$html .= '<label class="alfn-bump__head" for="' . esc_attr( $id ) . '">' . esc_html( $bump['headline'] ) . '</label>';
		if ( '' !== $bump['text'] ) {
			$html .= '<p class="alfn-bump__text" id="' . esc_attr( $id . '-text' ) . '">' . esc_html( $bump['text'] ) . '</p>';
		}
		$html .= '<p class="alfn-bump__price">';
		if ( '' !== $bump['regular'] ) {
			$html .= '<del>' . esc_html( $bump['regular'] ) . '</del> ';
		}
		$html .= '<strong>' . esc_html( $bump['price'] ) . '</strong></p>';
		$html .= '<p class="alfn-bump__status" role="status" aria-live="polite"></p>';
		return $html . '</div></div>';
	}
}
