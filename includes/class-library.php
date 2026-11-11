<?php
/**
 * The template library: whole funnels (every page, the checkout with its
 * order bump, the one-click offer, the thank-you page) in one look, made for
 * the builder of your choice. The pages of every template can also be used
 * one at a time when you add a step.
 *
 * Templates are files in templates/funnels (one JSON file per funnel).
 * Aluleth Funnels Pro adds more templates and more builders.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Library.
 */
final class Library {

	/**
	 * Templates, once read.
	 *
	 * @var array|null
	 */
	private static $all = null;

	/**
	 * Goals a template is made for.
	 *
	 * @return array<string, string>
	 */
	public static function goals() {
		return array(
			'course'       => __( 'Sell a course', 'aluleth-funnels' ),
			'leads'        => __( 'Lead magnet', 'aluleth-funnels' ),
			'webinar'      => __( 'Webinar or live event', 'aluleth-funnels' ),
			'product'      => __( 'Physical product', 'aluleth-funnels' ),
			'digital'      => __( 'Digital product', 'aluleth-funnels' ),
			'subscription' => __( 'Subscription or membership', 'aluleth-funnels' ),
			'coaching'     => __( 'Coaching or service', 'aluleth-funnels' ),
			'software'     => __( 'Software or app', 'aluleth-funnels' ),
			'store'        => __( 'Store checkout', 'aluleth-funnels' ),
		);
	}

	/**
	 * Looks.
	 *
	 * @return array<string, string>
	 */
	public static function looks() {
		return array(
			'clean'   => __( 'Clean', 'aluleth-funnels' ),
			'bold'    => __( 'Bold', 'aluleth-funnels' ),
			'dark'    => __( 'Dark', 'aluleth-funnels' ),
			'playful' => __( 'Playful', 'aluleth-funnels' ),
			'minimal' => __( 'Minimal', 'aluleth-funnels' ),
			'photo'   => __( 'Photo-led', 'aluleth-funnels' ),
		);
	}

	/**
	 * Builders the templates are made for: label, whether it is on this site,
	 * and how a page is made with it.
	 *
	 * @return array<string, array{label: string, active: bool, tier: string, apply: callable|null}>
	 */
	public static function builders() {
		$builders = array(
			'block'     => array(
				'label'  => __( 'Block editor', 'aluleth-funnels' ),
				'active' => true,
				'tier'   => 'free',
				'apply'  => array( __CLASS__, 'apply_block' ),
			),
			'elementor' => array(
				'label'  => __( 'Elementor', 'aluleth-funnels' ),
				'active' => did_action( 'elementor/loaded' ) > 0 || defined( 'ELEMENTOR_VERSION' ),
				'tier'   => 'free',
				'apply'  => array( __CLASS__, 'apply_elementor' ),
			),
		);
		/**
		 * Builders of the templates (Aluleth Funnels Pro adds more, such as
		 * Bricks, Divi, Breakdance and Oxygen).
		 *
		 * @param array $builders Key => label, active, tier, apply( $step_id, $tree, $look ).
		 */
		return (array) apply_filters( 'aluleth_funnels_template_builders', $builders );
	}

	/**
	 * Every template.
	 *
	 * @return array<string, array>
	 */
	public static function all() {
		if ( null !== self::$all ) {
			return self::$all;
		}
		$list = array();
		foreach ( (array) glob( ALULETH_FUNNELS_DIR . '/templates/funnels/*.json' ) as $file ) {
			$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file of the plugin.
			if ( is_array( $data ) ) {
				$list[] = $data;
			}
		}
		/**
		 * Templates (Aluleth Funnels Pro adds its own).
		 *
		 * @param array[] $list Templates as read from their files.
		 */
		$list = (array) apply_filters( 'aluleth_funnels_templates', $list );
		$all  = array();
		foreach ( $list as $raw ) {
			$tpl = self::clean( $raw );
			if ( $tpl ) {
				$all[ $tpl['id'] ] = $tpl;
			}
		}
		uasort(
			$all,
			static function ( $a, $b ) {
				return array( 'free' === $a['tier'] ? 0 : 1, $a['order'], $a['name'] ) <=> array( 'free' === $b['tier'] ? 0 : 1, $b['order'], $b['name'] );
			}
		);
		self::$all = $all;
		return $all;
	}

	/**
	 * Forgets the templates read (after a filter changed).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$all = null;
	}

	/**
	 * A clean template, or null.
	 *
	 * @param mixed $raw Template.
	 * @return array|null
	 */
	public static function clean( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw['id'] ) || empty( $raw['steps'] ) || ! is_array( $raw['steps'] ) ) {
			return null;
		}
		$types = Funnels::types();
		$steps = array();
		foreach ( $raw['steps'] as $step ) {
			if ( ! is_array( $step ) || ! isset( $step['type'], $types[ $step['type'] ] ) ) {
				continue;
			}
			$steps[] = array(
				'type'     => (string) $step['type'],
				'title'    => isset( $step['title'] ) ? sanitize_text_field( (string) $step['title'] ) : $types[ $step['type'] ]['label'],
				'sections' => isset( $step['sections'] ) && is_array( $step['sections'] ) ? array_values( array_filter( $step['sections'], 'is_array' ) ) : array(),
				'bump'     => isset( $step['bump'] ) && is_array( $step['bump'] ) ? $step['bump'] : array(),
				'offer'    => isset( $step['offer'] ) && is_array( $step['offer'] ) ? $step['offer'] : array(),
			);
		}
		if ( ! $steps ) {
			return null;
		}
		$palettes = Look::palettes();
		$palette  = isset( $raw['palette'] ) && isset( $palettes[ $raw['palette'] ] ) ? (string) $raw['palette'] : 'blue';
		$colors   = $palettes[ $palette ]['colors'];
		if ( isset( $raw['colors'] ) && is_array( $raw['colors'] ) ) {
			$colors = Look::clean_colors( array_merge( $colors, $raw['colors'] ) );
		}
		$fonts = Look::fonts();
		$style = isset( $raw['style'] ) && is_array( $raw['style'] ) ? $raw['style'] : array();
		return array(
			'id'       => sanitize_key( (string) $raw['id'] ),
			'name'     => sanitize_text_field( isset( $raw['name'] ) ? (string) $raw['name'] : (string) $raw['id'] ),
			'text'     => sanitize_text_field( isset( $raw['text'] ) ? (string) $raw['text'] : '' ),
			'goal'     => isset( $raw['goal'] ) && isset( self::goals()[ $raw['goal'] ] ) ? (string) $raw['goal'] : 'course',
			'look'     => isset( $raw['look'] ) && isset( self::looks()[ $raw['look'] ] ) ? (string) $raw['look'] : 'clean',
			'tier'     => isset( $raw['tier'] ) && 'pro' === $raw['tier'] ? 'pro' : 'free',
			'order'    => isset( $raw['order'] ) ? (int) $raw['order'] : 99,
			'palette'  => $palette,
			'colors'   => $colors,
			'head'     => isset( $raw['fonts']['head'] ) && isset( $fonts[ $raw['fonts']['head'] ] ) ? (string) $raw['fonts']['head'] : 'manrope',
			'body'     => isset( $raw['fonts']['body'] ) && isset( $fonts[ $raw['fonts']['body'] ] ) ? (string) $raw['fonts']['body'] : 'manrope',
			'radius'   => isset( $style['radius'] ) ? max( 0, min( 40, (int) $style['radius'] ) ) : 16,
			'button'   => isset( $style['button'] ) ? max( 0, min( 999, (int) $style['button'] ) ) : 12,
			'weight'   => isset( $style['weight'] ) ? max( 500, min( 900, (int) $style['weight'] ) ) : 800,
			'tracking' => isset( $style['tracking'] ) ? max( -0.06, min( 0.1, (float) $style['tracking'] ) ) : -0.02,
			'steps'    => $steps,
		);
	}

	/**
	 * A template, or null.
	 *
	 * @param string $id Template id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Whether a template can be used with a builder on this site.
	 *
	 * @param array  $tpl     Template.
	 * @param string $builder Builder key.
	 * @return bool
	 */
	public static function usable( array $tpl, $builder ) {
		$builders = self::builders();
		if ( ! isset( $builders[ $builder ] ) || empty( $builders[ $builder ]['apply'] ) ) {
			return false;
		}
		if ( 'free' === $tpl['tier'] && 'free' === $builders[ $builder ]['tier'] ) {
			return true;
		}
		/**
		 * Whether the Pro templates and builders can be used (Aluleth Funnels Pro, licence active).
		 *
		 * @param bool $pro False.
		 */
		return (bool) apply_filters( 'aluleth_funnels_pro_templates', false );
	}

	/**
	 * The look of a template with the colours and fonts chosen.
	 *
	 * @param array  $tpl     Template.
	 * @param string $palette '' (its own), a colour set key or 'theme'.
	 * @param string $fonts   '' (its own), 'theme' or a font slug.
	 * @return array
	 */
	public static function look( array $tpl, $palette = '', $fonts = '' ) {
		$colors   = $tpl['colors'];
		$palettes = Look::palettes();
		if ( 'theme' === $palette ) {
			$theme  = Look::theme_colors();
			$colors = $theme ? $theme : $colors;
		} elseif ( '' !== $palette && isset( $palettes[ $palette ] ) ) {
			$colors = $palettes[ $palette ]['colors'];
		}
		$head = $tpl['head'];
		$body = $tpl['body'];
		if ( 'theme' === $fonts ) {
			$head = 'theme';
			$body = 'theme';
		} elseif ( '' !== $fonts && isset( Look::fonts()[ $fonts ] ) ) {
			$head = $fonts;
			$body = $fonts;
		}
		return array(
			'colors'   => Look::clean_colors( $colors ),
			'head'     => $head,
			'body'     => $body,
			'radius'   => $tpl['radius'],
			'button'   => $tpl['button'],
			'weight'   => $tpl['weight'],
			'tracking' => $tpl['tracking'],
			'template' => $tpl['id'],
			'sections' => array(),
		);
	}

	/**
	 * Pages of every template for one kind of step (to design a step you add).
	 *
	 * @param string $type Step type.
	 * @return array[] template, index, name, step title, tier.
	 */
	public static function designs( $type ) {
		$out = array();
		foreach ( self::all() as $tpl ) {
			foreach ( $tpl['steps'] as $i => $step ) {
				if ( Funnels::kind( $step['type'] ) === Funnels::kind( $type ) ) {
					$out[] = array(
						'template' => $tpl['id'],
						'index'    => $i,
						'name'     => $tpl['name'],
						'title'    => $step['title'],
						'tier'     => $tpl['tier'],
						'look'     => $tpl['look'],
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Kinds of the sections of a page (for the small page pictures).
	 *
	 * @param array $step Template step.
	 * @return string[]
	 */
	public static function kinds_of( array $step ) {
		$kinds = array();
		foreach ( $step['sections'] as $section ) {
			if ( isset( $section['kind'] ) && in_array( $section['kind'], Design::kinds(), true ) ) {
				$kinds[] = $section['kind'] . ( isset( $section['tone'] ) ? ':' . sanitize_key( (string) $section['tone'] ) : '' );
			}
		}
		return $kinds;
	}

	/**
	 * Makes a step page with the block editor.
	 *
	 * @param int   $step_id Step id.
	 * @param array $tree    Page tree.
	 * @param array $look    Look.
	 * @return true|\WP_Error
	 */
	public static function apply_block( $step_id, array $tree, array $look ) {
		$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $kses ) {
			kses_remove_filters();
		}
		$done = wp_update_post(
			wp_slash(
				array(
					'ID'           => (int) $step_id,
					'post_content' => Render_Block::page( $tree, $look ),
				)
			),
			true
		);
		if ( $kses ) {
			kses_init_filters();
		}
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		update_post_meta( (int) $step_id, '_aluleth_step_builder', 'block' );
		foreach ( array( '_elementor_edit_mode', '_elementor_data', '_elementor_template_type', '_elementor_css', '_elementor_element_cache' ) as $key ) {
			delete_post_meta( (int) $step_id, $key );
		}
		return true;
	}

	/**
	 * Makes a step page with Elementor.
	 *
	 * @param int   $step_id Step id.
	 * @param array $tree    Page tree.
	 * @param array $look    Look.
	 * @return true|\WP_Error
	 */
	public static function apply_elementor( $step_id, array $tree, array $look ) {
		$step_id = (int) $step_id;
		update_post_meta( $step_id, '_aluleth_step_builder', 'elementor' );
		update_post_meta( $step_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $step_id, '_elementor_template_type', 'wp-page' );
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			update_post_meta( $step_id, '_elementor_version', ELEMENTOR_VERSION );
		}
		update_post_meta( $step_id, '_elementor_data', wp_slash( (string) wp_json_encode( Render_Elementor::page( $tree, $look ) ) ) );
		delete_post_meta( $step_id, '_elementor_css' );
		delete_post_meta( $step_id, '_elementor_element_cache' );
		// Without Elementor, the page still shows its parts (form, checkout…).
		$parts = '';
		foreach ( $tree as $section ) {
			$parts .= self::shortcodes_of( $section );
		}
		$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $kses ) {
			kses_remove_filters();
		}
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $step_id,
					'post_content' => $parts,
				)
			)
		);
		if ( $kses ) {
			kses_init_filters();
		}
		return true;
	}

	/**
	 * Shortcodes of the parts in a tree.
	 *
	 * @param array $node Node.
	 * @return string
	 */
	private static function shortcodes_of( array $node ) {
		$codes = array(
			'optin'    => '[aluleth_funnel_optin]',
			'checkout' => '[aluleth_funnel_checkout]',
			'order'    => '[aluleth_funnel_order]',
			'upsell'   => '[aluleth_funnel_upsell]',
		);
		if ( isset( $node['t'] ) && 'part' === $node['t'] ) {
			return isset( $codes[ $node['name'] ] ) ? $codes[ $node['name'] ] . "\n" : '';
		}
		$out = '';
		foreach ( array( 'kids', 'cols' ) as $key ) {
			foreach ( isset( $node[ $key ] ) && is_array( $node[ $key ] ) ? $node[ $key ] : array() as $kid ) {
				$out .= is_array( $kid ) ? self::shortcodes_of( $kid ) : '';
			}
		}
		return $out;
	}
}
