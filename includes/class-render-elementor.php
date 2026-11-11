<?php
/**
 * A template page in Elementor's own elements (containers, heading, text,
 * button, icon list, toggle, shortcode for our parts), with the colours,
 * fonts and sizes set in each element's settings.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Render_Elementor.
 */
final class Render_Elementor {

	/**
	 * Look being drawn.
	 *
	 * @var array
	 */
	private static $look = array();

	/**
	 * A page as Elementor data.
	 *
	 * @param array[] $tree Sections (Design::tree).
	 * @param array   $look Look.
	 * @return array[]
	 */
	public static function page( array $tree, array $look ) {
		self::$look = $look;
		$out        = array();
		foreach ( $tree as $node ) {
			$el = self::node( $node, 1120 );
			if ( $el ) {
				$out[] = $el;
			}
		}
		return $out;
	}

	/**
	 * Element id.
	 *
	 * @return string
	 */
	private static function id() {
		return substr( md5( wp_generate_uuid4() ), 0, 7 );
	}

	/**
	 * Size setting.
	 *
	 * @param float  $size Size.
	 * @param string $unit Unit.
	 * @return array
	 */
	private static function size( $size, $unit = 'px' ) {
		return array(
			'unit'  => $unit,
			'size'  => $size,
			'sizes' => array(),
		);
	}

	/**
	 * Box setting (padding, border width, corners).
	 *
	 * @param int|int[] $v Same value, or top, right, bottom, left.
	 * @return array
	 */
	private static function sides( $v ) {
		$v = is_array( $v ) ? $v : array( $v, $v, $v, $v );
		return array(
			'unit'     => 'px',
			'top'      => (string) $v[0],
			'right'    => (string) $v[1],
			'bottom'   => (string) $v[2],
			'left'     => (string) $v[3],
			'isLinked' => 1 === count( array_unique( $v ) ),
		);
	}

	/**
	 * Font name for Elementor ('' for the theme's).
	 *
	 * @param string $which head or body.
	 * @return string
	 */
	private static function font( $which ) {
		$slug  = 'head' === $which ? self::$look['head'] : self::$look['body'];
		$fonts = Look::fonts();
		return isset( $fonts[ $slug ] ) ? $fonts[ $slug ]['name'] : '';
	}

	/**
	 * Typography settings.
	 *
	 * @param string $which  head or body.
	 * @param int[]  $size   Desktop, phone.
	 * @param int    $weight Weight (0: none).
	 * @param float  $lh     Line height (0: none).
	 * @param float  $track  Letter spacing in em (0: none).
	 * @param string $prefix Setting prefix.
	 * @return array
	 */
	private static function typo( $which, array $size, $weight = 0, $lh = 0, $track = 0, $prefix = 'typography' ) {
		$out  = array( $prefix . '_typography' => 'custom' );
		$font = self::font( $which );
		if ( '' !== $font ) {
			$out[ $prefix . '_font_family' ] = $font;
		}
		$out[ $prefix . '_font_size' ]        = self::size( (int) $size[0] );
		$out[ $prefix . '_font_size_tablet' ] = self::size( (int) round( ( $size[0] + ( isset( $size[1] ) ? $size[1] : $size[0] ) ) / 2 ) );
		$out[ $prefix . '_font_size_mobile' ] = self::size( (int) ( isset( $size[1] ) ? $size[1] : $size[0] ) );
		if ( $weight ) {
			$out[ $prefix . '_font_weight' ] = (string) (int) $weight;
		}
		if ( $lh ) {
			$out[ $prefix . '_line_height' ] = self::size( (float) $lh, 'em' );
		}
		if ( $track ) {
			$out[ $prefix . '_letter_spacing' ] = self::size( (float) $track, 'em' );
		}
		return $out;
	}

	/**
	 * Container.
	 *
	 * @param array $settings Settings.
	 * @param array $kids     Elements.
	 * @param bool  $inner    Inside another container.
	 * @return array
	 */
	private static function container( array $settings, array $kids, $inner = true ) {
		return array(
			'id'       => self::id(),
			'elType'   => 'container',
			'isInner'  => $inner,
			'settings' => $settings,
			'elements' => array_values( array_filter( $kids ) ),
		);
	}

	/**
	 * Widget.
	 *
	 * @param string $type     Widget type.
	 * @param array  $settings Settings.
	 * @return array
	 */
	private static function widget( $type, array $settings ) {
		return array(
			'id'         => self::id(),
			'elType'     => 'widget',
			'widgetType' => $type,
			'settings'   => $settings,
			'elements'   => array(),
		);
	}

	/**
	 * Text alignment as Elementor's heading and text widgets name it.
	 *
	 * @param string $align left, center, right.
	 * @return string
	 */
	private static function text_align( $align ) {
		return 'center' === $align ? 'center' : ( 'right' === $align ? 'end' : 'start' );
	}

	/**
	 * Flex alignment of children.
	 *
	 * @param string $align left, center, right.
	 * @return string
	 */
	private static function items( $align ) {
		return 'center' === $align ? 'center' : ( 'right' === $align ? 'flex-end' : 'stretch' );
	}

	/**
	 * One node.
	 *
	 * @param array $n     Node.
	 * @param int   $width Width available (px), for the column widths.
	 * @return array|null
	 */
	private static function node( array $n, $width ) {
		$method = 'n_' . ( isset( $n['t'] ) ? $n['t'] : '' );
		return method_exists( __CLASS__, $method ) ? self::$method( $n, $width ) : null;
	}

	/**
	 * Children.
	 *
	 * @param array  $kids  Nodes.
	 * @param int    $width Width available.
	 * @param string $align Alignment of the parent.
	 * @return array
	 */
	private static function kids( array $kids, $width, $align = 'left' ) {
		$out = array();
		foreach ( $kids as $kid ) {
			if ( ! is_array( $kid ) ) {
				continue;
			}
			if ( 'center' === $align && in_array( isset( $kid['t'] ) ? $kid['t'] : '', array( 'heading', 'text', 'button', 'badge' ), true ) && ( ! isset( $kid['align'] ) || 'left' === $kid['align'] ) ) {
				$kid['align'] = 'center';
			}
			$el = self::node( $kid, $width );
			if ( $el ) {
				$out[] = $el;
			}
		}
		return $out;
	}

	/**
	 * Section.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_section( array $n ) {
		$s = array(
			'content_width'         => 'boxed',
			'boxed_width'           => self::size( (int) $n['width'] ),
			'flex_direction'        => 'column',
			'flex_align_items'      => self::items( $n['align'] ),
			'flex_gap'              => array(
				'unit'   => 'px',
				'size'   => (int) $n['gap'],
				'column' => (string) (int) $n['gap'],
				'row'    => (string) (int) $n['gap'],
			),
			'background_background' => 'classic',
			'background_color'      => $n['bg'],
			'padding'               => self::sides( array( (int) $n['pad'][0], 16, (int) $n['pad'][0], 16 ) ),
			'padding_tablet'        => self::sides( array( (int) round( ( $n['pad'][0] + $n['pad'][1] ) / 2 ), 24, (int) round( ( $n['pad'][0] + $n['pad'][1] ) / 2 ), 24 ) ),
			'padding_mobile'        => self::sides( array( (int) $n['pad'][1], 16, (int) $n['pad'][1], 16 ) ),
			'css_classes'           => 'alfn-s alfn-s--' . ( isset( $n['kind'] ) ? sanitize_html_class( $n['kind'] ) : 'part' ),
		);
		if ( ! empty( $n['border'] ) ) {
			$top                = isset( $n['edge'] ) && 'top' === $n['edge'];
			$s['border_border'] = 'solid';
			$s['border_width']  = self::sides( $top ? array( 1, 0, 0, 0 ) : array( 0, 0, 1, 0 ) );
			$s['border_color']  = $n['border'];
		}
		return self::container( $s, self::kids( $n['kids'], (int) $n['width'], $n['align'] ), false );
	}

	/**
	 * Row of columns.
	 *
	 * @param array $n     Node.
	 * @param int   $width Width available.
	 * @return array
	 */
	private static function n_row( array $n, $width ) {
		$max    = ! empty( $n['max'] ) ? min( (int) $n['max'], $width ) : $width;
		$count  = count( $n['cols'] );
		$gap    = (int) $n['gap'];
		$valign = array(
			'center'  => 'center',
			'top'     => 'flex-start',
			'stretch' => 'stretch',
		);
		$mobile = isset( $n['mobile'] ) ? $n['mobile'] : 'stack';
		$s      = array(
			'content_width'  => ! empty( $n['max'] ) ? 'boxed' : 'full',
			'flex_direction' => 1 === $count ? 'column' : 'row',
			'flex_gap'       => array(
				'unit'   => 'px',
				'size'   => 1 === $count ? (int) $n['cols'][0]['gap'] : $gap,
				'column' => (string) ( 1 === $count ? (int) $n['cols'][0]['gap'] : $gap ),
				'row'    => (string) ( 1 === $count ? (int) $n['cols'][0]['gap'] : 16 ),
			),
			'padding'        => self::sides( 0 ),
		);
		if ( ! empty( $n['max'] ) ) {
			$s['boxed_width'] = self::size( (int) $n['max'] );
		}
		if ( 1 === $count ) {
			$col                   = $n['cols'][0];
			$s['flex_align_items'] = self::items( $col['align'] );
			return self::container( $s, self::kids( $col['kids'], $max, $col['align'] ) );
		}
		$s['flex_align_items'] = isset( $valign[ $n['valign'] ] ) ? $valign[ $n['valign'] ] : 'center';
		if ( 'stack' === $mobile ) {
			$s['flex_direction_mobile'] = 'column';
		} elseif ( 'grid' === $mobile ) {
			$s['flex_wrap_mobile'] = 'wrap';
		}
		$cols = array();
		foreach ( $n['cols'] as $col ) {
			// Elementor adds the gap to the widths: take it off so the columns fit.
			$w      = max( 5, round( (int) $col['w'] - ( $gap * ( $count - 1 ) / $count ) / max( 1, $max ) * 100, 1 ) );
			$cs     = array(
				'content_width'    => 'full',
				'width'            => self::size( $w, '%' ),
				'width_mobile'     => self::size( 'grid' === $mobile ? 46 : ( 'row' === $mobile ? $w : 100 ), '%' ),
				'flex_direction'   => 'column',
				'flex_align_items' => self::items( $col['align'] ),
				'flex_gap'         => array(
					'unit'   => 'px',
					'size'   => (int) $col['gap'],
					'column' => (string) (int) $col['gap'],
					'row'    => (string) (int) $col['gap'],
				),
				'padding'          => self::sides( 0 ),
			);
			$cols[] = self::container( $cs, self::kids( $col['kids'], (int) round( $max * $col['w'] / 100 ), $col['align'] ) );
		}
		return self::container( $s, $cols );
	}

	/**
	 * Card.
	 *
	 * @param array $n     Node.
	 * @param int   $width Width available.
	 * @return array
	 */
	private static function n_box( array $n, $width ) {
		$s = array(
			'content_width'    => 'full',
			'flex_direction'   => 'column',
			'flex_align_items' => self::items( $n['align'] ),
			'flex_gap'         => array(
				'unit'   => 'px',
				'size'   => (int) $n['gap'],
				'column' => (string) (int) $n['gap'],
				'row'    => (string) (int) $n['gap'],
			),
			'padding'          => self::sides( (int) $n['pad'] ),
			'css_classes'      => 'alfn-box',
		);
		if ( '' !== $n['bg'] ) {
			$s['background_background'] = 'classic';
			$s['background_color']      = $n['bg'];
		}
		if ( '' !== $n['border'] ) {
			$s['border_border'] = 'solid';
			$s['border_width']  = self::sides( 1 );
			$s['border_color']  = $n['border'];
		}
		if ( (int) $n['radius'] > 0 && ( '' !== $n['bg'] || '' !== $n['border'] ) ) {
			$s['border_radius'] = self::sides( (int) $n['radius'] );
		}
		if ( $n['shadow'] ) {
			$s['box_shadow_box_shadow_type'] = 'yes';
			$s['box_shadow_box_shadow']      = array(
				'horizontal' => 0,
				'vertical'   => 18,
				'blur'       => 40,
				'spread'     => 0,
				'color'      => 'rgba(14,17,22,0.14)',
			);
		}
		return self::container( $s, self::kids( $n['kids'], $width - 2 * (int) $n['pad'], $n['align'] ) );
	}

	/**
	 * Heading.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_heading( array $n ) {
		return self::widget(
			'heading',
			array_merge(
				array(
					'title'       => $n['text'],
					'header_size' => 'h' . max( 1, min( 6, (int) $n['level'] ) ),
					'align'       => self::text_align( $n['align'] ),
					'title_color' => $n['color'],
				),
				self::typo( 'head', $n['size'], (int) $n['weight'], (float) $n['lh'], (float) $n['tracking'] )
			)
		);
	}

	/**
	 * Text.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_text( array $n ) {
		return self::widget(
			'text-editor',
			array_merge(
				array(
					'editor'     => '<p>' . esc_html( $n['text'] ) . '</p>',
					'align'      => self::text_align( $n['align'] ),
					'text_color' => $n['color'],
				),
				self::typo( 'body', $n['size'], 400 !== (int) $n['weight'] ? (int) $n['weight'] : 0, (float) $n['lh'] )
			)
		);
	}

	/**
	 * Button.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_button( array $n ) {
		$lg = isset( $n['size'] ) && 'lg' === $n['size'];
		$s  = array_merge(
			array(
				'text'              => $n['text'],
				'link'              => array(
					'url'         => $n['url'],
					'is_external' => '',
					'nofollow'    => '',
				),
				'align'             => $n['full'] ? 'justify' : $n['align'],
				'size'              => $lg ? 'lg' : 'md',
				'background_color'  => $n['bg'],
				'button_text_color' => $n['fg'],
				'border_radius'     => self::sides( (int) $n['radius'] ),
				'text_padding'      => self::sides( $lg ? array( 18, 32, 18, 32 ) : array( 14, 24, 14, 24 ) ),
				'_css_classes'      => 'alfn-btn',
			),
			self::typo( 'head', $lg ? array( 17, 16 ) : array( 15, 15 ), 800 )
		);
		if ( '' !== $n['border'] ) {
			$s['border_border'] = 'solid';
			$s['border_width']  = self::sides( 1 );
			$s['border_color']  = $n['border'];
		}
		return self::widget( 'button', $s );
	}

	/**
	 * Small label.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_badge( array $n ) {
		return self::widget(
			'heading',
			array_merge(
				array(
					'title'                  => $n['text'],
					'header_size'            => 'p',
					'title_color'            => $n['fg'],
					'_element_width'         => 'auto',
					'_flex_align_self'       => 'center' === $n['align'] ? 'center' : 'flex-start',
					'_background_background' => 'classic',
					'_background_color'      => $n['bg'],
					'_border_radius'         => self::sides( 999 ),
					'_padding'               => self::sides( array( 6, 12, 6, 12 ) ),
					'_css_classes'           => 'alfn-badge',
				),
				self::typo( 'body', array( 13, 13 ), 800, 1.3 )
			)
		);
	}

	/**
	 * Image place: a container with a colour (add a background image in Elementor).
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_media( array $n ) {
		return self::container(
			array(
				'content_width'         => 'full',
				'flex_direction'        => 'column',
				'flex_justify_content'  => 'center',
				'flex_align_items'      => 'center',
				'min_height'            => self::size( (int) $n['h'][0] ),
				'min_height_mobile'     => self::size( (int) $n['h'][1] ),
				'background_background' => 'classic',
				'background_color'      => $n['bg'],
				'background_position'   => 'center center',
				'background_size'       => 'cover',
				'border_radius'         => self::sides( (int) $n['radius'] ),
				'css_classes'           => 'alfn-media',
			),
			array(
				self::widget(
					'heading',
					array_merge(
						array(
							'title'       => $n['label'],
							'header_size' => 'p',
							'align'       => 'center',
							'title_color' => $n['fg'],
						),
						self::typo( 'body', array( 14, 14 ), 700 )
					)
				),
			)
		);
	}

	/**
	 * List.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_list( array $n ) {
		if ( 'number' === $n['mark'] ) {
			$items = '';
			foreach ( $n['items'] as $item ) {
				$items .= '<li>' . esc_html( $item ) . '</li>';
			}
			return self::widget(
				'text-editor',
				array_merge(
					array(
						'editor'     => '<ol>' . $items . '</ol>',
						'text_color' => $n['color'],
					),
					self::typo( 'body', $n['size'], 0, 1.6 )
				)
			);
		}
		$list = array();
		foreach ( $n['items'] as $item ) {
			$list[] = array(
				'_id'           => self::id(),
				'text'          => $item,
				'selected_icon' => array(
					'value'   => 'fas fa-check-circle',
					'library' => 'fa-solid',
				),
			);
		}
		return self::widget(
			'icon-list',
			array_merge(
				array(
					'icon_list'     => $list,
					'space_between' => self::size( 12 ),
					'icon_color'    => $n['tick'],
					'icon_size'     => self::size( 18 ),
					'text_color'    => $n['color'],
					'text_indent'   => self::size( 10 ),
				),
				self::typo( 'body', $n['size'], 0, 1.5, 0, 'icon_typography' )
			)
		);
	}

	/**
	 * Questions.
	 *
	 * @param array $n Node.
	 * @return array
	 */
	private static function n_faq( array $n ) {
		$tabs = array();
		foreach ( $n['items'] as $item ) {
			$tabs[] = array(
				'_id'         => self::id(),
				'tab_title'   => $item[0],
				'tab_content' => '<p>' . esc_html( $item[1] ) . '</p>',
			);
		}
		return self::widget(
			'toggle',
			array_merge(
				array(
					'tabs'             => $tabs,
					'border_color'     => $n['line'],
					'title_color'      => $n['color'],
					'tab_active_color' => $n['color'],
					'content_color'    => $n['muted'],
					'title_background' => '',
					'title_padding'    => self::sides( array( 18, 4, 18, 4 ) ),
					'content_padding'  => self::sides( array( 0, 4, 18, 4 ) ),
				),
				self::typo( 'head', array( 17, 16 ), 700, 0, 0, 'title_typography' ),
				self::typo( 'body', array( 16, 15 ), 0, 1.6, 0, 'content_typography' )
			)
		);
	}

	/**
	 * Our parts, as shortcodes.
	 *
	 * @param array $n Node.
	 * @return array|null
	 */
	private static function n_part( array $n ) {
		$codes = array(
			'optin'    => 'aluleth_funnel_optin',
			'checkout' => 'aluleth_funnel_checkout',
			'order'    => 'aluleth_funnel_order',
			'upsell'   => 'aluleth_funnel_upsell',
			'calendar' => 'aluleth_funnel_calendar',
		);
		if ( ! isset( $codes[ $n['name'] ] ) ) {
			return null;
		}
		$code = '[' . $codes[ $n['name'] ];
		foreach ( isset( $n['attrs'] ) && is_array( $n['attrs'] ) ? $n['attrs'] : array() as $key => $value ) {
			if ( '' !== (string) $value ) {
				$code .= ' ' . sanitize_key( $key ) . '="' . str_replace( array( '"', '[', ']' ), array( '”', '(', ')' ), (string) $value ) . '"';
			}
		}
		return self::widget(
			'shortcode',
			array(
				'shortcode'    => $code . ']',
				'_css_classes' => 'alfn-part',
			)
		);
	}
}
