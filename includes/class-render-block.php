<?php
/**
 * A template page in the block editor's own blocks (groups, columns,
 * headings, paragraphs, buttons, lists, details, our blocks), with the
 * colours and sizes set on each block so they can be changed in the editor.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Render_Block.
 */
final class Render_Block {

	/**
	 * Look being drawn.
	 *
	 * @var array
	 */
	private static $look = array();

	/**
	 * A page as block markup.
	 *
	 * @param array[] $tree Sections (Design::tree).
	 * @param array   $look Look.
	 * @return string
	 */
	public static function page( array $tree, array $look ) {
		self::$look = $look;
		$blocks     = array();
		foreach ( $tree as $node ) {
			$block = self::node( $node );
			if ( $block ) {
				$blocks[] = $block;
			}
		}
		return serialize_blocks( $blocks );
	}

	/**
	 * A block.
	 *
	 * @param string  $name   Block name.
	 * @param array   $attrs  Attributes.
	 * @param string  $open   Opening HTML (or the whole HTML without inner blocks).
	 * @param array[] $inner  Inner blocks.
	 * @param string  $close  Closing HTML.
	 * @return array
	 */
	private static function block( $name, array $attrs, $open, array $inner = array(), $close = '' ) {
		$inner   = array_values( array_filter( $inner ) );
		$content = array( $open );
		foreach ( $inner as $i => $unused ) {
			if ( $i > 0 ) {
				$content[] = '';
			}
			$content[] = null;
		}
		$content[] = $close;
		return array(
			'blockName'    => $name,
			'attrs'        => $attrs,
			'innerBlocks'  => $inner,
			'innerHTML'    => $open . $close,
			'innerContent' => $inner ? $content : array( $open . $close ),
		);
	}

	/**
	 * Class and style attributes.
	 *
	 * @param string[] $classes Classes.
	 * @param array    $styles  Property => value.
	 * @return string
	 */
	private static function attrs( array $classes, array $styles ) {
		$out     = '';
		$classes = array_values( array_filter( $classes ) );
		if ( $classes ) {
			$out .= ' class="' . esc_attr( implode( ' ', $classes ) ) . '"';
		}
		$css = '';
		foreach ( $styles as $prop => $value ) {
			if ( '' !== (string) $value ) {
				$css .= $prop . ':' . $value . ';';
			}
		}
		if ( '' !== $css ) {
			$out .= ' style="' . esc_attr( rtrim( $css, ';' ) ) . '"';
		}
		return $out;
	}

	/**
	 * Classes of a stack: children one under the other with a fixed gap
	 * (set by our styles, so the theme's margins do not change the page).
	 *
	 * @param int $gap Gap in px.
	 * @return string
	 */
	private static function stack( $gap ) {
		$steps = array( 0, 4, 6, 8, 12, 14, 16, 18, 20, 24, 28, 32, 36, 40, 48, 56 );
		$near  = 0;
		foreach ( $steps as $step ) {
			if ( abs( $step - (int) $gap ) < abs( $near - (int) $gap ) ) {
				$near = $step;
			}
		}
		return 'alfn-stack alfn-g-' . $near;
	}

	/**
	 * Font slug of the block editor ('' for the theme's font).
	 *
	 * @param string $which head or body.
	 * @return string
	 */
	private static function font( $which ) {
		$slug = 'head' === $which ? self::$look['head'] : self::$look['body'];
		return isset( Look::fonts()[ $slug ] ) ? 'alfn-' . $slug : '';
	}

	/**
	 * One node.
	 *
	 * @param array $n Node.
	 * @return array|null
	 */
	private static function node( array $n ) {
		$method = 'n_' . ( isset( $n['t'] ) ? $n['t'] : '' );
		return method_exists( __CLASS__, $method ) ? self::$method( $n ) : null;
	}

	/**
	 * Children.
	 *
	 * @param array $kids Nodes.
	 * @return array[]
	 */
	private static function kids( array $kids ) {
		$out = array();
		foreach ( $kids as $kid ) {
			$block = is_array( $kid ) ? self::node( $kid ) : null;
			if ( $block ) {
				$out[] = $block;
			}
		}
		return $out;
	}

	/**
	 * Section: a full-width group.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_section( array $n ) {
		$pad   = Render_Html::fluid( $n['pad'] );
		$style = array(
			'color'   => array(
				'background' => $n['bg'],
				'text'       => $n['color'],
			),
			'spacing' => array(
				'padding'  => array(
					'top'    => $pad,
					'bottom' => $pad,
					'left'   => '16px',
					'right'  => '16px',
				),
				'blockGap' => (int) $n['gap'] . 'px',
			),
		);
		$css   = array();
		if ( ! empty( $n['border'] ) ) {
			$edge                                = isset( $n['edge'] ) && 'top' === $n['edge'] ? 'top' : 'bottom';
			$style['border']                     = array(
				$edge => array(
					'color' => $n['border'],
					'width' => '1px',
				),
			);
			$css[ 'border-' . $edge . '-color' ] = $n['border'];
			$css[ 'border-' . $edge . '-width' ] = '1px';
		}
		$css['color']            = $n['color'];
		$css['background-color'] = $n['bg'];
		$css['padding-top']      = $pad;
		$css['padding-right']    = '16px';
		$css['padding-bottom']   = $pad;
		$css['padding-left']     = '16px';
		$class                   = 'alfn-s alfn-s--' . ( isset( $n['kind'] ) ? sanitize_html_class( $n['kind'] ) : 'part' ) . ' ' . self::stack( $n['gap'] );
		$attrs                   = array(
			'className' => $class,
			'align'     => 'full',
			'style'     => $style,
			'layout'    => array(
				'type'        => 'constrained',
				'contentSize' => (int) $n['width'] . 'px',
			),
		);
		$open                    = '<div' . self::attrs( array( 'wp-block-group', $class, 'alignfull', 'has-text-color', 'has-background' ), $css ) . '>';
		return self::block( 'core/group', $attrs, $open, self::kids( self::aligned( $n['kids'], $n['align'] ) ), '</div>' );
	}

	/**
	 * Children with the alignment of their parent when they have none.
	 *
	 * @param array  $kids  Nodes.
	 * @param string $align Alignment.
	 * @return array
	 */
	private static function aligned( array $kids, $align ) {
		if ( 'center' !== $align ) {
			return $kids;
		}
		foreach ( $kids as $i => $kid ) {
			if ( is_array( $kid ) && in_array( isset( $kid['t'] ) ? $kid['t'] : '', array( 'heading', 'text', 'button', 'badge' ), true ) && ( ! isset( $kid['align'] ) || 'left' === $kid['align'] ) ) {
				$kids[ $i ]['align'] = 'center';
			}
		}
		return $kids;
	}

	/**
	 * Row: columns, or a group for a single column.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_row( array $n ) {
		$cols = $n['cols'];
		if ( 1 === count( $cols ) ) {
			$col   = $cols[0];
			$stack = self::stack( $col['gap'] );
			$attrs = array(
				'className' => $stack,
				'style'     => array( 'spacing' => array( 'blockGap' => (int) $col['gap'] . 'px' ) ),
				'layout'    => ! empty( $n['max'] ) ? array(
					'type'        => 'constrained',
					'contentSize' => (int) $n['max'] . 'px',
				) : array( 'type' => 'default' ),
			);
			return self::block( 'core/group', $attrs, '<div class="wp-block-group ' . esc_attr( $stack ) . '">', self::kids( self::aligned( $col['kids'], $col['align'] ) ), '</div>' );
		}
		$valign  = 'stretch' === $n['valign'] ? '' : ( 'top' === $n['valign'] ? 'top' : 'center' );
		$mobile  = isset( $n['mobile'] ) ? $n['mobile'] : 'stack';
		$attrs   = array();
		$classes = array( 'wp-block-columns' );
		if ( '' !== $valign ) {
			$attrs['verticalAlignment'] = $valign;
			$classes[]                  = 'are-vertically-aligned-' . $valign;
		}
		if ( 'row' === $mobile ) {
			$attrs['isStackedOnMobile'] = false;
			$classes[]                  = 'is-not-stacked-on-mobile';
		}
		if ( 'stretch' === $n['valign'] ) {
			$attrs['className'] = 'alfn-equal';
			$classes[]          = 'alfn-equal';
		}
		$attrs['style'] = array(
			'spacing' => array(
				'blockGap' => array(
					'top'  => '16px',
					'left' => (int) $n['gap'] . 'px',
				),
			),
		);
		$inner          = array();
		foreach ( $cols as $col ) {
			$stack  = self::stack( $col['gap'] );
			$cattrs = array(
				'width'     => (int) $col['w'] . '%',
				'className' => $stack,
				'style'     => array( 'spacing' => array( 'blockGap' => (int) $col['gap'] . 'px' ) ),
			);
			$cclass = array( 'wp-block-column', $stack );
			if ( '' !== $valign ) {
				$cattrs   = array_merge( array( 'verticalAlignment' => $valign ), $cattrs );
				$cclass[] = 'is-vertically-aligned-' . $valign;
			}
			$inner[] = self::block( 'core/column', $cattrs, '<div' . self::attrs( $cclass, array( 'flex-basis' => (int) $col['w'] . '%' ) ) . '>', self::kids( self::aligned( $col['kids'], $col['align'] ) ), '</div>' );
		}
		$block = self::block( 'core/columns', $attrs, '<div' . self::attrs( $classes, array() ) . '>', $inner, '</div>' );
		if ( empty( $n['max'] ) ) {
			return $block;
		}
		return self::block(
			'core/group',
			array(
				'layout' => array(
					'type'        => 'constrained',
					'contentSize' => (int) $n['max'] . 'px',
				),
			),
			'<div class="wp-block-group">',
			array( $block ),
			'</div>'
		);
	}

	/**
	 * Card: a group with background, border and corners.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_box( array $n ) {
		$style   = array();
		$css     = array();
		$classes = array( 'wp-block-group', 'alfn-box', self::stack( $n['gap'] ) );
		if ( '' !== $n['border'] ) {
			$style['border']      = array(
				'color'  => $n['border'],
				'width'  => '1px',
				'radius' => (int) $n['radius'] . 'px',
			);
			$classes[]            = 'has-border-color';
			$css['border-color']  = $n['border'];
			$css['border-width']  = '1px';
			$css['border-radius'] = (int) $n['radius'] . 'px';
		} elseif ( (int) $n['radius'] > 0 && '' !== $n['bg'] ) {
			$style['border']      = array( 'radius' => (int) $n['radius'] . 'px' );
			$css['border-radius'] = (int) $n['radius'] . 'px';
		}
		if ( '' !== $n['bg'] ) {
			$style['color']          = array( 'background' => $n['bg'] );
			$classes[]               = 'has-background';
			$css['background-color'] = $n['bg'];
		}
		$pad              = (int) $n['pad'] . 'px';
		$style['spacing'] = array(
			'padding'  => array(
				'top'    => $pad,
				'bottom' => $pad,
				'left'   => $pad,
				'right'  => $pad,
			),
			'blockGap' => (int) $n['gap'] . 'px',
		);
		if ( (int) $n['pad'] > 0 ) {
			$css['padding-top']    = $pad;
			$css['padding-right']  = $pad;
			$css['padding-bottom'] = $pad;
			$css['padding-left']   = $pad;
		} else {
			unset( $style['spacing']['padding'] );
		}
		$class = 'alfn-box ' . self::stack( $n['gap'] ) . ( $n['shadow'] ? ' alfn-box--lift' : '' );
		if ( $n['shadow'] ) {
			$classes[] = 'alfn-box--lift';
		}
		$attrs = array(
			'className' => $class,
			'style'     => $style,
			'layout'    => array( 'type' => 'default' ),
		);
		return self::block( 'core/group', $attrs, '<div' . self::attrs( $classes, $css ) . '>', self::kids( self::aligned( $n['kids'], $n['align'] ) ), '</div>' );
	}

	/**
	 * Heading.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_heading( array $n ) {
		$level = max( 1, min( 6, (int) $n['level'] ) );
		$size  = Render_Html::fluid( $n['size'] );
		$attrs = array();
		$class = array( 'wp-block-heading' );
		if ( 'left' !== $n['align'] ) {
			$attrs['textAlign'] = $n['align'];
			$class[]            = 'has-text-align-' . $n['align'];
		}
		if ( 2 !== $level ) {
			$attrs['level'] = $level;
		}
		$typo = array(
			'fontSize'   => $size,
			'fontWeight' => (string) (int) $n['weight'],
			'lineHeight' => (string) $n['lh'],
		);
		$css  = array(
			'color'       => $n['color'],
			'font-size'   => $size,
			'font-weight' => (string) (int) $n['weight'],
			'line-height' => (string) $n['lh'],
		);
		if ( $n['tracking'] ) {
			$typo['letterSpacing'] = $n['tracking'] . 'em';
			$css['letter-spacing'] = $n['tracking'] . 'em';
		}
		$attrs['style'] = array(
			'color'      => array( 'text' => $n['color'] ),
			'typography' => $typo,
		);
		$class[]        = 'has-text-color';
		$font           = self::font( 'head' );
		if ( '' !== $font ) {
			$attrs['fontFamily'] = $font;
			$class[]             = 'has-' . $font . '-font-family';
		}
		return self::block( 'core/heading', $attrs, '<h' . $level . self::attrs( $class, $css ) . '>' . esc_html( $n['text'] ) . '</h' . $level . '>' );
	}

	/**
	 * Paragraph.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_text( array $n ) {
		$size  = Render_Html::fluid( $n['size'] );
		$attrs = array();
		$class = array();
		if ( 'left' !== $n['align'] ) {
			$attrs['align'] = $n['align'];
			$class[]        = 'has-text-align-' . $n['align'];
		}
		$typo = array(
			'fontSize'   => $size,
			'lineHeight' => (string) $n['lh'],
		);
		$css  = array(
			'color'       => $n['color'],
			'font-size'   => $size,
			'line-height' => (string) $n['lh'],
		);
		if ( 400 !== (int) $n['weight'] ) {
			$typo['fontWeight'] = (string) (int) $n['weight'];
			$css['font-weight'] = (string) (int) $n['weight'];
		}
		$attrs['style'] = array(
			'color'      => array( 'text' => $n['color'] ),
			'typography' => $typo,
		);
		$class[]        = 'has-text-color';
		$font           = self::font( 'body' );
		if ( '' !== $font ) {
			$attrs['fontFamily'] = $font;
			$class[]             = 'has-' . $font . '-font-family';
		}
		return self::block( 'core/paragraph', $attrs, '<p' . self::attrs( $class, $css ) . '>' . esc_html( $n['text'] ) . '</p>' );
	}

	/**
	 * Button (in a buttons block).
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_button( array $n ) {
		$lg     = isset( $n['size'] ) && 'lg' === $n['size'];
		$v      = $lg ? '17px' : '14px';
		$h      = $lg ? '32px' : '24px';
		$battrs = array(
			'className' => 'alfn-btn' . ( $lg ? ' alfn-btn--lg' : '' ) . ( $n['full'] ? ' alfn-btn--full' : '' ),
			'style'     => array(
				'color'   => array(
					'background' => $n['bg'],
					'text'       => $n['fg'],
				),
				'border'  => array( 'radius' => (int) $n['radius'] . 'px' ),
				'spacing' => array(
					'padding' => array(
						'top'    => $v,
						'bottom' => $v,
						'left'   => $h,
						'right'  => $h,
					),
				),
			),
		);
		$wrap   = array( 'wp-block-button', 'alfn-btn' );
		if ( $lg ) {
			$wrap[] = 'alfn-btn--lg';
		}
		if ( $n['full'] ) {
			// A class rather than the width setting, which changed between WordPress versions.
			$wrap[] = 'alfn-btn--full';
		}
		$link    = '<a' . self::attrs(
			array( 'wp-block-button__link', 'has-text-color', 'has-background', 'wp-element-button' ),
			array(
				'border-radius'    => (int) $n['radius'] . 'px',
				'color'            => $n['fg'],
				'background-color' => $n['bg'],
				'padding-top'      => $v,
				'padding-right'    => $h,
				'padding-bottom'   => $v,
				'padding-left'     => $h,
			)
		) . ' href="' . esc_url( $n['url'] ) . '">' . esc_html( $n['text'] ) . '</a>';
		$button  = self::block( 'core/button', $battrs, '<div' . self::attrs( $wrap, array() ) . '>' . $link . '</div>' );
		$justify = 'center' === $n['align'] ? 'center' : ( 'right' === $n['align'] ? 'right' : 'left' );
		return self::block(
			'core/buttons',
			array(
				'layout' => array(
					'type'           => 'flex',
					'justifyContent' => $justify,
				),
			),
			'<div class="wp-block-buttons">',
			array( $button ),
			'</div>'
		);
	}

	/**
	 * Small label: a paragraph in a group that keeps it as wide as its text.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_badge( array $n ) {
		$p = self::block(
			'core/paragraph',
			array(
				'className' => 'alfn-badge',
				'style'     => array(
					'color' => array(
						'background' => $n['bg'],
						'text'       => $n['fg'],
					),
				),
			),
			'<p' . self::attrs(
				array( 'alfn-badge', 'has-text-color', 'has-background' ),
				array(
					'color'            => $n['fg'],
					'background-color' => $n['bg'],
				)
			) . '>' . esc_html( $n['text'] ) . '</p>'
		);
		return self::block(
			'core/group',
			array(
				'layout' => array(
					'type'           => 'flex',
					'flexWrap'       => 'nowrap',
					'justifyContent' => 'center' === $n['align'] ? 'center' : 'left',
				),
			),
			'<div class="wp-block-group">',
			array( $p ),
			'</div>'
		);
	}

	/**
	 * Image place: a group with a colour (add a background image in the editor).
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_media( array $n ) {
		$h     = Render_Html::fluid( $n['h'] );
		$label = self::block(
			'core/paragraph',
			array(
				'align' => 'center',
				'style' => array(
					'color'      => array( 'text' => $n['fg'] ),
					'typography' => array(
						'fontSize'   => '14px',
						'fontWeight' => '700',
					),
				),
			),
			'<p' . self::attrs(
				array( 'has-text-align-center', 'has-text-color' ),
				array(
					'color'       => $n['fg'],
					'font-size'   => '14px',
					'font-weight' => '700',
				)
			) . '>' . esc_html( $n['label'] ) . '</p>'
		);
		$attrs = array(
			'className' => 'alfn-media',
			'style'     => array(
				'dimensions' => array( 'minHeight' => $h ),
				'color'      => array( 'background' => $n['bg'] ),
				'border'     => array( 'radius' => (int) $n['radius'] . 'px' ),
			),
			'layout'    => array(
				'type'              => 'flex',
				'orientation'       => 'vertical',
				'justifyContent'    => 'center',
				'verticalAlignment' => 'center',
			),
		);
		$open  = '<div' . self::attrs(
			array( 'wp-block-group', 'alfn-media', 'has-background' ),
			array(
				'border-radius'    => (int) $n['radius'] . 'px',
				'background-color' => $n['bg'],
				'min-height'       => $h,
			)
		) . '>';
		return self::block( 'core/group', $attrs, $open, array( $label ), '</div>' );
	}

	/**
	 * List (ticks or numbers).
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_list( array $n ) {
		$ordered = 'number' === $n['mark'];
		$tag     = $ordered ? 'ol' : 'ul';
		$size    = Render_Html::fluid( $n['size'] );
		$items   = array();
		foreach ( $n['items'] as $item ) {
			$items[] = self::block( 'core/list-item', array(), '<li>' . esc_html( $item ) . '</li>' );
		}
		$attrs = array();
		if ( $ordered ) {
			$attrs['ordered'] = true;
		}
		$attrs['className'] = $ordered ? 'alfn-list' : 'is-style-alfn-check alfn-list';
		$attrs['style']     = array(
			'color'      => array( 'text' => $n['color'] ),
			'typography' => array( 'fontSize' => $size ),
		);
		$class              = array( 'wp-block-list', $ordered ? '' : 'is-style-alfn-check', 'alfn-list', 'has-text-color' );
		$font               = self::font( 'body' );
		if ( '' !== $font ) {
			$attrs['fontFamily'] = $font;
			$class[]             = 'has-' . $font . '-font-family';
		}
		return self::block(
			'core/list',
			$attrs,
			'<' . $tag . self::attrs(
				$class,
				array(
					'color'     => $n['color'],
					'font-size' => $size,
				)
			) . '>',
			$items,
			'</' . $tag . '>'
		);
	}

	/**
	 * Questions: one details block each.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_faq( array $n ) {
		$inner = array();
		foreach ( $n['items'] as $item ) {
			$answer  = self::n_text(
				array(
					'text'   => $item[1],
					'size'   => array( 16, 15 ),
					'color'  => $n['muted'],
					'align'  => 'left',
					'weight' => 400,
					'lh'     => 1.6,
				)
			);
			$inner[] = self::block( 'core/details', array( 'className' => 'alfn-faq' ), '<details class="wp-block-details alfn-faq"><summary>' . esc_html( $item[0] ) . '</summary>', array( $answer ), '</details>' );
		}
		return self::block(
			'core/group',
			array(
				'className' => 'alfn-faqs',
				'style'     => array(
					'color'   => array( 'text' => $n['color'] ),
					'spacing' => array( 'blockGap' => '0' ),
				),
			),
			'<div' . self::attrs( array( 'wp-block-group', 'alfn-faqs', 'has-text-color' ), array( 'color' => $n['color'] ) ) . '>',
			$inner,
			'</div>'
		);
	}

	/**
	 * Our parts.
	 *
	 * @param array $n Node.
	 * @return array|null
	 */
	private static function n_part( array $n ) {
		$names = array(
			'optin'    => 'aluleth-funnels/optin',
			'checkout' => 'aluleth-funnels/checkout',
			'order'    => 'aluleth-funnels/order',
			'upsell'   => 'aluleth-funnels/upsell',
			'calendar' => 'aluleth-funnels/calendar',
		);
		if ( ! isset( $names[ $n['name'] ] ) ) {
			return null;
		}
		$attrs = array();
		foreach ( isset( $n['attrs'] ) && is_array( $n['attrs'] ) ? $n['attrs'] : array() as $key => $value ) {
			if ( '' !== (string) $value ) {
				$attrs[ $key ] = (string) $value;
			}
		}
		return array(
			'blockName'    => $names[ $n['name'] ],
			'attrs'        => $attrs,
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
	}
}
