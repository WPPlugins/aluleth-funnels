<?php
/**
 * Looks of the template funnels: colour sets, the fonts that come with the
 * plugin (loaded from the site, never from a font service), and the colours
 * our own parts (forms, checkout, order bump, offer box) take on a step page.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Look.
 */
final class Look {

	/**
	 * Step meta with the look of the step page.
	 */
	const META = '_aluleth_step_look';

	/**
	 * Option with the fonts used by imported templates.
	 */
	const FONTS_OPTION = 'aluleth_funnels_fonts';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'theme_fonts' ) );
		add_filter( 'elementor/fonts/additional_fonts', array( __CLASS__, 'elementor_fonts' ) );
		add_filter( 'elementor/fonts/groups', array( __CLASS__, 'elementor_group' ) );
		add_action( 'elementor/fonts/print_font_links/aluleth', array( __CLASS__, 'enqueue_fonts' ) );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'enqueue_fonts' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'enqueue_fonts' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'step_style' ), 20 );
	}

	/**
	 * Fonts that come with the plugin.
	 *
	 * @return array<string, array{name: string, stack: string, faces: array<int, array{0: string, 1: string, 2?: string}>}>
	 *         Slug => name, CSS stack, faces (file, weight range, stretch).
	 */
	public static function fonts() {
		return array(
			'manrope'             => array(
				'name'  => 'Manrope',
				'stack' => '"Manrope", system-ui, sans-serif',
				'faces' => array( array( 'manrope.woff2', '200 800' ) ),
			),
			'instrument-sans'     => array(
				'name'  => 'Instrument Sans',
				'stack' => '"Instrument Sans", system-ui, sans-serif',
				'faces' => array( array( 'instrument-sans.woff2', '400 700', '75% 100%' ) ),
			),
			'jost'                => array(
				'name'  => 'Jost',
				'stack' => '"Jost", system-ui, sans-serif',
				'faces' => array( array( 'jost.woff2', '100 900' ) ),
			),
			'dm-sans'             => array(
				'name'  => 'DM Sans',
				'stack' => '"DM Sans", system-ui, sans-serif',
				'faces' => array( array( 'dm-sans-400.woff2', '400' ), array( 'dm-sans-700.woff2', '700' ) ),
			),
			'outfit'              => array(
				'name'  => 'Outfit',
				'stack' => '"Outfit", system-ui, sans-serif',
				'faces' => array( array( 'outfit-400.woff', '400' ), array( 'outfit-700.woff', '700' ) ),
			),
			'bricolage-grotesque' => array(
				'name'  => 'Bricolage Grotesque',
				'stack' => '"Bricolage Grotesque", system-ui, sans-serif',
				'faces' => array( array( 'bricolage-grotesque-400.woff', '400' ), array( 'bricolage-grotesque-700.woff', '700' ) ),
			),
			'ysabeau-office'      => array(
				'name'  => 'Ysabeau Office',
				'stack' => '"Ysabeau Office", system-ui, sans-serif',
				'faces' => array( array( 'ysabeau-office.woff2', '100 900' ) ),
			),
		);
	}

	/**
	 * Colour sets a template can take instead of its own. Every set has the
	 * same roles: page, soft (second background), ink (text), muted (second
	 * text), accent and accent ink (buttons), line, dark and dark ink (bands),
	 * tint (image places, chips), card.
	 *
	 * @return array<string, array{label: string, colors: array<string, string>}>
	 */
	public static function palettes() {
		$sets = array(
			'blue'   => array(
				'label'  => __( 'Blue', 'aluleth-funnels' ),
				'colors' => array(
					'bg'        => '#FFFFFF',
					'soft'      => '#F3F6FF',
					'ink'       => '#0E1116',
					'muted'     => '#3A4150',
					'accent'    => '#2F5BEA',
					'accentInk' => '#FFFFFF',
					'line'      => '#DCE3F5',
					'dark'      => '#0E1116',
					'darkInk'   => '#FFFFFF',
					'tint'      => '#C9D6FF',
					'card'      => '#FFFFFF',
				),
			),
			'ember'  => array(
				'label'  => __( 'Ember', 'aluleth-funnels' ),
				'colors' => array(
					'bg'        => '#FFFFFF',
					'soft'      => '#FFF1E8',
					'ink'       => '#1B1F27',
					'muted'     => '#4A4440',
					'accent'    => '#C2410C',
					'accentInk' => '#FFFFFF',
					'line'      => '#F3DCCD',
					'dark'      => '#1B1F27',
					'darkInk'   => '#FFFFFF',
					'tint'      => '#FFD5BD',
					'card'      => '#FFFFFF',
				),
			),
			'plum'   => array(
				'label'  => __( 'Plum', 'aluleth-funnels' ),
				'colors' => array(
					'bg'        => '#FBEAFF',
					'soft'      => '#FFFFFF',
					'ink'       => '#24082B',
					'muted'     => '#4A2952',
					'accent'    => '#A21CAF',
					'accentInk' => '#FFFFFF',
					'line'      => '#E3C9EC',
					'dark'      => '#24082B',
					'darkInk'   => '#FFFFFF',
					'tint'      => '#F1C9FF',
					'card'      => '#FFFFFF',
				),
			),
			'night'  => array(
				'label'  => __( 'Night', 'aluleth-funnels' ),
				'colors' => array(
					'bg'        => '#12151B',
					'soft'      => '#1B1F27',
					'ink'       => '#FFFFFF',
					'muted'     => '#C9CED6',
					'accent'    => '#FFB020',
					'accentInk' => '#12151B',
					'line'      => '#2F3542',
					'dark'      => '#FFB020',
					'darkInk'   => '#12151B',
					'tint'      => '#2A303A',
					'card'      => '#1B1F27',
				),
			),
			'rose'   => array(
				'label'  => __( 'Rose', 'aluleth-funnels' ),
				'colors' => array(
					'bg'        => '#FFF0F5',
					'soft'      => '#FFFFFF',
					'ink'       => '#2A0F1B',
					'muted'     => '#6B2A44',
					'accent'    => '#C2255C',
					'accentInk' => '#FFFFFF',
					'line'      => '#F5CADB',
					'dark'      => '#2A0F1B',
					'darkInk'   => '#FFFFFF',
					'tint'      => '#FFD0E4',
					'card'      => '#FFFFFF',
				),
			),
			'ink'    => array(
				'label'  => __( 'Ink', 'aluleth-funnels' ),
				'colors' => array(
					'bg'        => '#FFFFFF',
					'soft'      => '#F4F5F7',
					'ink'       => '#0E1116',
					'muted'     => '#3A4150',
					'accent'    => '#0E1116',
					'accentInk' => '#FFFFFF',
					'line'      => '#E3E6EB',
					'dark'      => '#0E1116',
					'darkInk'   => '#FFFFFF',
					'tint'      => '#DDE1E7',
					'card'      => '#FFFFFF',
				),
			),
			'violet' => array(
				'label'  => __( 'Violet', 'aluleth-funnels' ),
				'colors' => array(
					'bg'        => '#FFFFFF',
					'soft'      => '#F1EDFF',
					'ink'       => '#14112A',
					'muted'     => '#3F3A5C',
					'accent'    => '#5B36F2',
					'accentInk' => '#FFFFFF',
					'line'      => '#DCD4FF',
					'dark'      => '#14112A',
					'darkInk'   => '#FFFFFF',
					'tint'      => '#D9D0FF',
					'card'      => '#FFFFFF',
				),
			),
			'ocean'  => array(
				'label'  => __( 'Ocean', 'aluleth-funnels' ),
				'colors' => array(
					'bg'        => '#FFFFFF',
					'soft'      => '#E6F4FF',
					'ink'       => '#0A1F33',
					'muted'     => '#33475B',
					'accent'    => '#0B63BD',
					'accentInk' => '#FFFFFF',
					'line'      => '#C7E2F8',
					'dark'      => '#0A1F33',
					'darkInk'   => '#FFFFFF',
					'tint'      => '#BFE3FF',
					'card'      => '#FFFFFF',
				),
			),
		);
		/**
		 * Colour sets of the templates (Aluleth Funnels Pro adds more).
		 *
		 * @param array $sets Key => label, colors.
		 */
		return (array) apply_filters( 'aluleth_funnels_palettes', $sets );
	}

	/**
	 * Colour roles.
	 *
	 * @return string[]
	 */
	public static function roles() {
		return array( 'bg', 'soft', 'ink', 'muted', 'accent', 'accentInk', 'line', 'dark', 'darkInk', 'tint', 'card' );
	}

	/**
	 * A clean colour set (missing or broken roles take the blue set's).
	 *
	 * @param mixed $colors Colours by role.
	 * @return array<string, string>
	 */
	public static function clean_colors( $colors ) {
		$colors = is_array( $colors ) ? $colors : array();
		$base   = self::palettes()['blue']['colors'];
		$out    = array();
		foreach ( self::roles() as $role ) {
			$hex          = isset( $colors[ $role ] ) ? sanitize_hex_color( (string) $colors[ $role ] ) : '';
			$out[ $role ] = $hex ? strtoupper( $hex ) : $base[ $role ];
		}
		return $out;
	}

	/**
	 * The site's own colours as a colour set (from the theme's palette), or null.
	 *
	 * @return array<string, string>|null
	 */
	public static function theme_colors() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return null;
		}
		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		$by_slug = array();
		foreach ( array( 'theme', 'custom', 'default' ) as $origin ) {
			foreach ( isset( $palette[ $origin ] ) && is_array( $palette[ $origin ] ) ? $palette[ $origin ] : array() as $color ) {
				if ( isset( $color['slug'], $color['color'] ) && ! isset( $by_slug[ $color['slug'] ] ) && sanitize_hex_color( $color['color'] ) ) {
					$by_slug[ $color['slug'] ] = strtoupper( $color['color'] );
				}
			}
		}
		$pick   = static function ( array $slugs ) use ( $by_slug ) {
			foreach ( $slugs as $slug ) {
				if ( isset( $by_slug[ $slug ] ) ) {
					return $by_slug[ $slug ];
				}
			}
			return '';
		};
		$accent = $pick( array( 'primary', 'accent', 'accent-1', 'vivid-cyan-blue' ) );
		$ink    = $pick( array( 'contrast', 'foreground', 'black', 'dark' ) );
		$bg     = $pick( array( 'base', 'background', 'white', 'light' ) );
		if ( '' === $accent || '' === $ink || '' === $bg ) {
			return null;
		}
		$soft = $pick( array( 'base-2', 'tertiary', 'accent-5', 'secondary' ) );
		return self::clean_colors(
			array(
				'bg'        => $bg,
				'soft'      => '' !== $soft ? $soft : self::mix( $accent, $bg, 0.06 ),
				'ink'       => $ink,
				'muted'     => self::mix( $ink, $bg, 0.78 ),
				'accent'    => $accent,
				'accentInk' => self::contrast( $accent, '#FFFFFF' ) >= 4.5 ? '#FFFFFF' : $ink,
				'line'      => self::mix( $ink, $bg, 0.14 ),
				'dark'      => $ink,
				'darkInk'   => $bg,
				'tint'      => self::mix( $accent, $bg, 0.25 ),
				'card'      => $bg,
			)
		);
	}

	/**
	 * Mix of two colours.
	 *
	 * @param string $a   First colour (#RRGGBB).
	 * @param string $b   Second colour.
	 * @param float  $how Share of the first colour (0–1).
	 * @return string
	 */
	public static function mix( $a, $b, $how ) {
		$x = self::rgb( $a );
		$y = self::rgb( $b );
		$o = '#';
		for ( $i = 0; $i < 3; $i++ ) {
			$o .= sprintf( '%02X', (int) round( $x[ $i ] * $how + $y[ $i ] * ( 1 - $how ) ) );
		}
		return $o;
	}

	/**
	 * Red, green, blue of a colour.
	 *
	 * @param string $hex Colour.
	 * @return int[]
	 */
	private static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$hex = str_pad( substr( $hex, 0, 6 ), 6, '0' );
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Contrast ratio of two colours (WCAG).
	 *
	 * @param string $a Colour.
	 * @param string $b Colour.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$l = array();
		foreach ( array( $a, $b ) as $c ) {
			$sum = 0;
			foreach ( self::rgb( $c ) as $i => $v ) {
				$v    = $v / 255;
				$v    = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
				$sum += $v * array( 0.2126, 0.7152, 0.0722 )[ $i ];
			}
			$l[] = $sum;
		}
		return ( max( $l ) + 0.05 ) / ( min( $l ) + 0.05 );
	}

	/**
	 * URL of a bundled font file.
	 *
	 * @param string $file File name.
	 * @return string
	 */
	public static function font_url( $file ) {
		return plugins_url( 'assets/fonts/' . $file, ALULETH_FUNNELS_FILE );
	}

	/**
	 * Fonts the imported templates use (only those are offered to the editors).
	 *
	 * @return string[]
	 */
	public static function used_fonts() {
		$used = get_option( self::FONTS_OPTION, array() );
		return array_values( array_intersect( is_array( $used ) ? $used : array(), array_keys( self::fonts() ) ) );
	}

	/**
	 * Remembers fonts used by an imported template.
	 *
	 * @param string[] $slugs Font slugs.
	 * @return void
	 */
	public static function use_fonts( array $slugs ) {
		$used = array_values( array_unique( array_merge( self::used_fonts(), array_intersect( $slugs, array_keys( self::fonts() ) ) ) ) );
		update_option( self::FONTS_OPTION, $used, true );
	}

	/**
	 * Block editor: the fonts of imported templates join the theme's fonts
	 * (WordPress then loads them from the plugin on the pages that use them).
	 *
	 * @param \WP_Theme_JSON_Data $theme_json Theme data.
	 * @return \WP_Theme_JSON_Data
	 */
	public static function theme_fonts( $theme_json ) {
		$used = self::used_fonts();
		if ( ! $used || ! is_object( $theme_json ) || ! method_exists( $theme_json, 'update_with' ) ) {
			return $theme_json;
		}
		$families = array();
		foreach ( $used as $slug ) {
			$font  = self::fonts()[ $slug ];
			$faces = array();
			foreach ( $font['faces'] as $face ) {
				$one = array(
					'fontFamily' => $font['name'],
					'fontStyle'  => 'normal',
					'fontWeight' => $face[1],
					'src'        => array( self::font_url( $face[0] ) ),
				);
				if ( isset( $face[2] ) ) {
					$one['fontStretch'] = $face[2];
				}
				$faces[] = $one;
			}
			$families[] = array(
				'name'       => $font['name'],
				'slug'       => 'alfn-' . $slug,
				'fontFamily' => $font['stack'],
				'fontFace'   => $faces,
			);
		}
		$data = $theme_json->get_data();
		$have = isset( $data['settings']['typography']['fontFamilies'] ) && is_array( $data['settings']['typography']['fontFamilies'] ) ? $data['settings']['typography']['fontFamilies'] : array();
		if ( isset( $have['theme'] ) && is_array( $have['theme'] ) ) {
			$have = $have['theme'];
		}
		$have = array_values( array_filter( $have, 'is_array' ) );
		foreach ( $have as $family ) {
			if ( isset( $family['slug'] ) && 0 === strpos( (string) $family['slug'], 'alfn-' ) ) {
				return $theme_json;
			}
		}
		return $theme_json->update_with(
			array(
				'version'  => 3,
				'settings' => array( 'typography' => array( 'fontFamilies' => array_merge( $have, $families ) ) ),
			)
		);
	}

	/**
	 * Elementor: our fonts load from the plugin (never from a font service).
	 *
	 * @param array $fonts Font name => type.
	 * @return array
	 */
	public static function elementor_fonts( $fonts ) {
		$fonts = is_array( $fonts ) ? $fonts : array();
		foreach ( self::fonts() as $font ) {
			$fonts[ $font['name'] ] = 'aluleth';
		}
		return $fonts;
	}

	/**
	 * Elementor: name of our group in its font list.
	 *
	 * @param array $groups Group key => label.
	 * @return array
	 */
	public static function elementor_group( $groups ) {
		$groups            = is_array( $groups ) ? $groups : array();
		$groups['aluleth'] = __( 'Aluleth Funnels (on your site)', 'aluleth-funnels' );
		return $groups;
	}

	/**
	 * The @font-face rules of our fonts.
	 *
	 * @param string[]|null $slugs Fonts (null: all).
	 * @return string CSS.
	 */
	public static function font_css( $slugs = null ) {
		$css = '';
		foreach ( self::fonts() as $slug => $font ) {
			if ( null !== $slugs && ! in_array( $slug, $slugs, true ) ) {
				continue;
			}
			foreach ( $font['faces'] as $face ) {
				$format = '.woff2' === substr( $face[0], -6 ) ? 'woff2' : 'woff';
				$css   .= '@font-face{font-family:"' . $font['name'] . '";font-style:normal;font-weight:' . $face[1] . ';' . ( isset( $face[2] ) ? 'font-stretch:' . $face[2] . ';' : '' ) . 'font-display:swap;src:url(' . esc_url_raw( self::font_url( $face[0] ) ) . ") format('" . $format . "')}";
			}
		}
		return $css;
	}

	/**
	 * Loads our fonts (Elementor asks when a page uses one).
	 *
	 * @return void
	 */
	public static function enqueue_fonts() {
		if ( wp_style_is( 'aluleth-funnels-fonts', 'enqueued' ) ) {
			return;
		}
		wp_register_style( 'aluleth-funnels-fonts', false, array(), ALULETH_FUNNELS_VERSION );
		wp_enqueue_style( 'aluleth-funnels-fonts' );
		wp_add_inline_style( 'aluleth-funnels-fonts', self::font_css() );
	}

	/**
	 * A step's look: colours, fonts, corners (or null when the step has none).
	 *
	 * @param int $step_id Step id.
	 * @return array|null
	 */
	public static function of_step( $step_id ) {
		$look = get_post_meta( (int) $step_id, self::META, true );
		return is_array( $look ) && isset( $look['colors'] ) ? self::clean( $look ) : null;
	}

	/**
	 * A clean look.
	 *
	 * @param mixed $look Look.
	 * @return array{colors: array<string, string>, head: string, body: string, radius: int, button: int, sections: string[], template: string}
	 */
	public static function clean( $look ) {
		$look  = is_array( $look ) ? $look : array();
		$fonts = self::fonts();
		return array(
			'colors'   => self::clean_colors( isset( $look['colors'] ) ? $look['colors'] : array() ),
			'head'     => isset( $look['head'] ) && ( isset( $fonts[ $look['head'] ] ) || 'theme' === $look['head'] ) ? (string) $look['head'] : 'theme',
			'body'     => isset( $look['body'] ) && ( isset( $fonts[ $look['body'] ] ) || 'theme' === $look['body'] ) ? (string) $look['body'] : 'theme',
			'radius'   => isset( $look['radius'] ) ? max( 0, min( 40, (int) $look['radius'] ) ) : 16,
			'button'   => isset( $look['button'] ) ? max( 0, min( 999, (int) $look['button'] ) ) : 12,
			'sections' => isset( $look['sections'] ) && is_array( $look['sections'] ) ? array_slice( array_map( array( __CLASS__, 'section_key' ), $look['sections'] ), 0, 24 ) : array(),
			'template' => isset( $look['template'] ) ? sanitize_key( (string) $look['template'] ) : '',
		);
	}

	/**
	 * Section kind and tone (kind:tone).
	 *
	 * @param mixed $key Key.
	 * @return string
	 */
	public static function section_key( $key ) {
		return (string) preg_replace( '/[^a-z0-9_:-]/', '', strtolower( (string) $key ) );
	}

	/**
	 * CSS stack of a font slug ('' for the theme's).
	 *
	 * @param string $slug Font slug or theme.
	 * @return string
	 */
	public static function stack( $slug ) {
		$fonts = self::fonts();
		return isset( $fonts[ $slug ] ) ? $fonts[ $slug ]['stack'] : '';
	}

	/**
	 * Step pages with a look: our parts (form, checkout, bump, offer, order)
	 * take its colours, fonts and corners.
	 *
	 * @return void
	 */
	public static function step_style() {
		$step = Front::step();
		if ( ! $step ) {
			return;
		}
		$look = self::of_step( $step['id'] );
		if ( ! $look ) {
			return;
		}
		$c    = $look['colors'];
		$vars = array(
			'--alfn-bg'         => $c['bg'],
			'--alfn-soft'       => $c['soft'],
			'--alfn-ink'        => $c['ink'],
			'--alfn-muted'      => $c['muted'],
			'--alfn-accent'     => $c['accent'],
			'--alfn-accent-ink' => $c['accentInk'],
			'--alfn-line'       => $c['line'],
			'--alfn-card'       => $c['card'],
			'--alfn-tint'       => $c['tint'],
			'--alfn-radius'     => $look['radius'] . 'px',
			'--alfn-button'     => $look['button'] . 'px',
		);
		$css  = 'body.alfn-has-look{';
		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}
		$head = self::stack( $look['head'] );
		$body = self::stack( $look['body'] );
		$css .= '--alfn-font-head:' . ( '' !== $head ? $head : 'inherit' ) . ';--alfn-font-body:' . ( '' !== $body ? $body : 'inherit' ) . '}';
		$used = array_values( array_intersect( array( $look['head'], $look['body'] ), array_keys( self::fonts() ) ) );
		if ( $used ) {
			$css = self::font_css( $used ) . $css;
		}
		wp_enqueue_style( 'aluleth-funnels' );
		wp_add_inline_style( 'aluleth-funnels', $css );
	}
}
