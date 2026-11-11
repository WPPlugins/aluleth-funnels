<?php
/**
 * Escaping of the store markup we place in step pages (the WooCommerce or FluentCart
 * checkout, and the store's own thank-you output). That markup is a form, so the post
 * allowlist is widened with form elements and their attributes; scripts and event
 * handlers are still removed.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Allowlists.
 */
final class Kses {

	/**
	 * Cached allowlist.
	 *
	 * @var array|null
	 */
	private static $store = null;

	/**
	 * Escape store markup.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function store( $html ) {
		return wp_kses( (string) $html, self::store_tags() );
	}

	/**
	 * Tags and attributes of a store checkout.
	 *
	 * @return array
	 */
	public static function store_tags() {
		if ( null !== self::$store ) {
			return self::$store;
		}
		$common = array(
			'id'               => true,
			'class'            => true,
			'style'            => true,
			'title'            => true,
			'role'             => true,
			'hidden'           => true,
			'lang'             => true,
			'dir'              => true,
			'translate'        => true,
			'tabindex'         => true,
			'aria-*'           => true,
			'data-*'           => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-describedby' => true,
			'aria-hidden'      => true,
			'aria-live'        => true,
			'aria-required'    => true,
			'aria-invalid'     => true,
			'aria-expanded'    => true,
			'aria-controls'    => true,
		);
		$field  = array_merge(
			$common,
			array(
				'name'           => true,
				'value'          => true,
				'type'           => true,
				'placeholder'    => true,
				'autocomplete'   => true,
				'required'       => true,
				'disabled'       => true,
				'readonly'       => true,
				'checked'        => true,
				'selected'       => true,
				'multiple'       => true,
				'size'           => true,
				'min'            => true,
				'max'            => true,
				'step'           => true,
				'maxlength'      => true,
				'minlength'      => true,
				'pattern'        => true,
				'inputmode'      => true,
				'autocapitalize' => true,
				'autocorrect'    => true,
				'spellcheck'     => true,
				'form'           => true,
				'for'            => true,
				'rows'           => true,
				'cols'           => true,
				'label'          => true,
				'list'           => true,
				'accept'         => true,
				'formnovalidate' => true,
			)
		);
		$tags   = wp_kses_allowed_html( 'post' );
		foreach ( array( 'input', 'select', 'option', 'optgroup', 'textarea', 'label', 'fieldset', 'legend', 'button', 'datalist', 'output', 'progress', 'meter' ) as $t ) {
			$tags[ $t ] = array_merge( isset( $tags[ $t ] ) ? $tags[ $t ] : array(), $field );
		}
		$tags['form']     = array_merge(
			$common,
			array(
				'action'         => true,
				'method'         => true,
				'name'           => true,
				'enctype'        => true,
				'novalidate'     => true,
				'autocomplete'   => true,
				'target'         => true,
				'accept-charset' => true,
			)
		);
		$tags['noscript'] = $common;
		$tags['template'] = $common;
		// WooCommerce order attribution: a custom element holding hidden inputs.
		$tags['wc-order-attribution-inputs'] = $common;
		$tags['iframe']                      = array_merge(
			$common,
			array(
				'src'               => true,
				'name'              => true,
				'width'             => true,
				'height'            => true,
				'frameborder'       => true,
				'allow'             => true,
				'allowtransparency' => true,
				'scrolling'         => true,
				'loading'           => true,
				'sandbox'           => true,
			)
		);
		$svg                                 = array_merge(
			$common,
			array(
				'xmlns'                       => true,
				'viewbox'                     => true,
				'width'                       => true,
				'height'                      => true,
				'fill'                        => true,
				'stroke'                      => true,
				'stroke-width'                => true,
				'stroke-linecap'              => true,
				'stroke-linejoin'             => true,
				'focusable'                   => true,
				'd'                           => true,
				'cx'                          => true,
				'cy'                          => true,
				'r'                           => true,
				'x'                           => true,
				'y'                           => true,
				'x1'                          => true,
				'y1'                          => true,
				'x2'                          => true,
				'y2'                          => true,
				'points'                      => true,
				'transform'                   => true,
				'fill-rule'                   => true,
				'clip-rule'                   => true,
				'href'                        => true,
				'xlink:href'                  => true,
				'rx'                          => true,
				'ry'                          => true,
				'opacity'                     => true,
				'fill-opacity'                => true,
				'stroke-opacity'              => true,
				'stroke-miterlimit'           => true,
				'stroke-dasharray'            => true,
				'stroke-dashoffset'           => true,
				'filter'                      => true,
				'clip-path'                   => true,
				'mask'                        => true,
				'preserveaspectratio'         => true,
				'offset'                      => true,
				'stop-color'                  => true,
				'stop-opacity'                => true,
				'gradientunits'               => true,
				'gradienttransform'           => true,
				'fx'                          => true,
				'fy'                          => true,
				'filterunits'                 => true,
				'color-interpolation-filters' => true,
				'flood-opacity'               => true,
				'flood-color'                 => true,
				'result'                      => true,
				'in'                          => true,
				'in2'                         => true,
				'type'                        => true,
				'values'                      => true,
				'dx'                          => true,
				'dy'                          => true,
				'stddeviation'                => true,
				'mode'                        => true,
				'operator'                    => true,
				'k1'                          => true,
				'k2'                          => true,
				'k3'                          => true,
				'k4'                          => true,
				'patternunits'                => true,
				'maskunits'                   => true,
				'clippathunits'               => true,
				'text-anchor'                 => true,
				'font-size'                   => true,
				'font-weight'                 => true,
			)
		);
		foreach ( array( 'svg', 'g', 'path', 'circle', 'rect', 'line', 'polyline', 'polygon', 'ellipse', 'use', 'defs', 'symbol', 'title', 'desc', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'pattern', 'filter', 'feflood', 'fecolormatrix', 'feoffset', 'fegaussianblur', 'feblend', 'fecomposite', 'femerge', 'femergenode', 'fedropshadow', 'text', 'tspan', 'image' ) as $t ) {
			$tags[ $t ] = array_merge( isset( $tags[ $t ] ) ? $tags[ $t ] : array(), $svg );
		}
		foreach ( array( 'div', 'span', 'p', 'a', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'img', 'strong', 'em', 'small', 'h2', 'h3', 'h4', 'section', 'aside', 'header', 'footer', 'abbr', 'dl', 'dt', 'dd', 'bdi', 'del', 'ins' ) as $t ) {
			$tags[ $t ] = array_merge( isset( $tags[ $t ] ) ? $tags[ $t ] : array(), $common );
		}
		/**
		 * Tags and attributes kept in the store checkout markup of a step page.
		 *
		 * @param array $tags Allowlist for wp_kses().
		 */
		self::$store = (array) apply_filters( 'aluleth_funnels_store_kses', $tags );
		return self::$store;
	}
}
