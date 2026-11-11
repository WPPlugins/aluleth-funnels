<?php
/**
 * Makes a funnel from a template (every page in the chosen builder, the
 * checkout's order bump texts, the one-click offer, the canvas), or gives one
 * step the design of a template page.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
final class Importer {

	/**
	 * Makes a funnel from a template.
	 *
	 * @param string $tpl_id Template id.
	 * @param array  $args   title, store, builder, palette, fonts.
	 * @return int|\WP_Error Funnel id.
	 */
	public static function funnel( $tpl_id, array $args ) {
		$tpl = Library::get( (string) $tpl_id );
		if ( ! $tpl ) {
			return new \WP_Error( 'alfn_template', __( 'This template does not exist.', 'aluleth-funnels' ) );
		}
		return self::funnel_from( $tpl, $args );
	}

	/**
	 * Makes a funnel from a template given as data (a library template whose
	 * texts were rewritten, for example by Aluleth Funnels Pro's AI).
	 *
	 * @param array $tpl  Clean template (Library::clean()).
	 * @param array $args title, store, builder, palette, fonts.
	 * @return int|\WP_Error Funnel id.
	 */
	public static function funnel_from( array $tpl, array $args ) {
		$builder  = isset( $args['builder'] ) ? sanitize_key( (string) $args['builder'] ) : 'block';
		$builders = Library::builders();
		if ( ! isset( $builders[ $builder ] ) || ! $builders[ $builder ]['active'] ) {
			return new \WP_Error( 'alfn_builder', __( 'This page builder is not active on your site.', 'aluleth-funnels' ) );
		}
		if ( ! Library::usable( $tpl, $builder ) ) {
			return new \WP_Error( 'alfn_pro', __( 'This template comes with Aluleth Funnels Pro.', 'aluleth-funnels' ) );
		}
		$palette = isset( $args['palette'] ) ? sanitize_key( (string) $args['palette'] ) : '';
		$fonts   = isset( $args['fonts'] ) ? sanitize_key( (string) $args['fonts'] ) : '';
		$look    = Library::look( $tpl, $palette, $fonts );
		$title   = isset( $args['title'] ) && '' !== trim( (string) $args['title'] ) ? (string) $args['title'] : $tpl['name'];
		$store   = isset( $args['store'] ) ? sanitize_key( (string) $args['store'] ) : '';
		if ( ! isset( Stores::all()[ $store ] ) ) {
			$active = Stores::active();
			$store  = $active ? $active[0] : 'woocommerce';
		}
		$funnel_id = Funnels::create( $title, $store, isset( Funnels::builders()[ $builder ] ) ? $builder : 'block' );
		if ( ! $funnel_id ) {
			return new \WP_Error( 'alfn_create', __( 'The funnel could not be made.', 'aluleth-funnels' ) );
		}
		Funnels::save( $funnel_id, array( 'builder' => $builder ) );
		$after = 0;
		$made  = array();
		foreach ( $tpl['steps'] as $tstep ) {
			$sid = Funnels::add_step( $funnel_id, $tstep['type'], $tstep['title'], $after, '' );
			if ( is_wp_error( $sid ) ) {
				continue;
			}
			$done = self::design( (int) $sid, $tstep, $look, $builder );
			if ( is_wp_error( $done ) ) {
				Funnels::delete( $funnel_id );
				return $done;
			}
			$fields = array();
			if ( 'checkout' === $tstep['type'] ) {
				$fields['bump'] = array(
					'on'       => false,
					'headline' => isset( $tstep['bump']['headline'] ) ? (string) $tstep['bump']['headline'] : '',
					'text'     => isset( $tstep['bump']['text'] ) ? (string) $tstep['bump']['text'] : '',
					'mode'     => isset( $tstep['bump']['mode'] ) ? (string) $tstep['bump']['mode'] : 'none',
					'value'    => isset( $tstep['bump']['value'] ) ? (int) $tstep['bump']['value'] : 0,
					'look'     => 'template',
				);
			}
			if ( Upsell::is_offer( Funnels::step( (int) $sid ) ) && $tstep['offer'] ) {
				$fields['offer'] = $tstep['offer'];
			}
			if ( $fields ) {
				Funnels::update_step( (int) $sid, $fields );
			}
			$after  = (int) $sid;
			$made[] = (int) $sid;
		}
		if ( ! $made ) {
			Funnels::delete( $funnel_id );
			return new \WP_Error( 'alfn_create', __( 'The funnel could not be made.', 'aluleth-funnels' ) );
		}
		$funnel = Funnels::get( $funnel_id );
		$nodes  = array();
		foreach ( $made as $i => $sid ) {
			$nodes[ $sid ] = array(
				'x' => Funnels::START_X + $i * Funnels::GAP_X,
				'y' => Funnels::START_Y,
			);
		}
		Funnels::save( $funnel_id, array( 'nodes' => $nodes + ( $funnel ? $funnel['nodes'] : array() ) ) );
		Look::use_fonts( array( $look['head'], $look['body'] ) );
		return $funnel_id;
	}

	/**
	 * Gives a step the design of a template page.
	 *
	 * @param int    $step_id  Step id.
	 * @param array  $tstep    Template step.
	 * @param array  $look     Look.
	 * @param string $builder  Builder key.
	 * @return true|\WP_Error
	 */
	public static function design( $step_id, array $tstep, array $look, $builder ) {
		$builders = Library::builders();
		if ( ! isset( $builders[ $builder ] ) || ! is_callable( $builders[ $builder ]['apply'] ) ) {
			return new \WP_Error( 'alfn_builder', __( 'This page builder is not active on your site.', 'aluleth-funnels' ) );
		}
		$tree = Design::tree( $tstep['sections'], $look );
		$done = call_user_func( $builders[ $builder ]['apply'], (int) $step_id, $tree, $look );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$saved             = $look;
		$saved['sections'] = Library::kinds_of( $tstep );
		update_post_meta( (int) $step_id, Look::META, Look::clean( $saved ) );
		update_post_meta( (int) $step_id, '_aluleth_step_layout', 'canvas' );
		/**
		 * Fires when a step page was made from a template (a builder can clear its
		 * own data when another builder made the page).
		 *
		 * @param int    $step_id Step id.
		 * @param string $builder Builder key.
		 */
		do_action( 'aluleth_funnels_step_designed', (int) $step_id, (string) $builder );
		return true;
	}

	/**
	 * Gives an existing step the design of a page of a template, in the funnel's builder.
	 *
	 * @param int    $step_id Step id.
	 * @param string $tpl_id  Template id.
	 * @param int    $index   Page of the template.
	 * @param string $palette Colour set ('' keeps the funnel's look, 'template' the template's own).
	 * @return true|\WP_Error
	 */
	public static function step( $step_id, $tpl_id, $index, $palette = '' ) {
		$step   = Funnels::step( $step_id );
		$funnel = $step ? Funnels::get( $step['funnel'] ) : null;
		$tpl    = Library::get( (string) $tpl_id );
		if ( ! $step || ! $funnel || ! $tpl || ! isset( $tpl['steps'][ (int) $index ] ) ) {
			return new \WP_Error( 'alfn_template', __( 'This template does not exist.', 'aluleth-funnels' ) );
		}
		$tstep = $tpl['steps'][ (int) $index ];
		if ( Funnels::kind( $tstep['type'] ) !== Funnels::kind( $step['type'] ) ) {
			return new \WP_Error( 'alfn_template', __( 'This page is made for another kind of step.', 'aluleth-funnels' ) );
		}
		$builders = Library::builders();
		$builder  = isset( $builders[ $funnel['builder'] ] ) ? $funnel['builder'] : 'block';
		if ( ! $builders[ $builder ]['active'] ) {
			return new \WP_Error( 'alfn_builder', __( 'This page builder is not active on your site.', 'aluleth-funnels' ) );
		}
		if ( ! Library::usable( $tpl, $builder ) ) {
			return new \WP_Error( 'alfn_pro', __( 'This template comes with Aluleth Funnels Pro.', 'aluleth-funnels' ) );
		}
		$look = Library::look( $tpl );
		$own  = self::funnel_look( $funnel );
		if ( 'template' !== $palette && $own ) {
			// Same colours and fonts as the rest of the funnel.
			$look['colors'] = $own['colors'];
			$look['head']   = $own['head'];
			$look['body']   = $own['body'];
			$look['radius'] = $own['radius'];
			$look['button'] = $own['button'];
		}
		$done = self::design( $step['id'], $tstep, $look, $builder );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		Look::use_fonts( array( $look['head'], $look['body'] ) );
		return true;
	}

	/**
	 * A step added to a funnel made from a template gets the matching page of
	 * that template (or of another one), in the funnel's colours and fonts.
	 *
	 * @param int $step_id Step id.
	 * @return bool Whether a design was given.
	 */
	public static function match( $step_id ) {
		$step   = Funnels::step( $step_id );
		$funnel = $step ? Funnels::get( $step['funnel'] ) : null;
		$own    = $funnel ? self::funnel_look( $funnel ) : null;
		if ( ! $own ) {
			return false;
		}
		$builders = Library::builders();
		$builder  = isset( $builders[ $funnel['builder'] ] ) ? $funnel['builder'] : 'block';
		if ( ! $builders[ $builder ]['active'] ) {
			return false;
		}
		$pick = null;
		foreach ( Library::designs( $step['type'] ) as $d ) {
			if ( ! Library::usable( Library::get( $d['template'] ), $builder ) ) {
				continue;
			}
			if ( $d['template'] === $own['template'] ) {
				$pick = $d;
				break;
			}
			if ( ! $pick ) {
				$pick = $d;
			}
		}
		return $pick && true === self::step( $step['id'], $pick['template'], $pick['index'] );
	}

	/**
	 * The look of a funnel's pages (the first step with one), or null.
	 *
	 * @param array $funnel Funnel.
	 * @return array|null
	 */
	public static function funnel_look( array $funnel ) {
		foreach ( Funnels::path( $funnel ) as $sid ) {
			$look = Look::of_step( (int) $sid );
			if ( $look ) {
				return $look;
			}
		}
		return null;
	}
}
