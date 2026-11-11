<?php
/**
 * Funnels and steps are posts: a funnel (aluleth_funnel, private) holds the
 * canvas; each step (aluleth_step) is a real page that any builder can edit,
 * served at /<base>/<step-slug>/.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Types.
 */
final class Types {

	/**
	 * Funnel post type.
	 */
	const FUNNEL = 'aluleth_funnel';

	/**
	 * Step post type.
	 */
	const STEP = 'aluleth_step';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );
		add_filter( 'option_elementor_cpt_support', array( __CLASS__, 'elementor' ) );
		add_filter( 'default_option_elementor_cpt_support', array( __CLASS__, 'elementor' ) );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'no_sitemap' ) );
		add_action( 'update_option_aluleth_funnels_base', array( __CLASS__, 'base_changed' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'no_lists' ) );
		add_action( 'wp', array( __CLASS__, 'no_lists_status' ) );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'rest_guard' ), 10, 3 );
		add_filter( 'rest_post_search_query', array( __CLASS__, 'no_search' ) );
	}

	/**
	 * The REST search leaves steps out for people who can not edit pages.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public static function no_search( $args ) {
		if ( ! current_user_can( 'edit_pages' ) && isset( $args['post_type'] ) ) {
			$types             = array_diff( (array) $args['post_type'], array( self::STEP ) );
			$args['post_type'] = $types ? array_values( $types ) : array( 'post' );
		}
		return $args;
	}

	/**
	 * Whether the current person may see steps beyond the pages of live funnels.
	 *
	 * @return bool
	 */
	private static function insider() {
		return is_user_logged_in() && ( current_user_can( 'edit_pages' ) || current_user_can( Admin::cap() ) );
	}

	/**
	 * Steps are only shown one by one at their address: no list, feed or
	 * search of them for visitors (step pages of draft funnels are private anyway).
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function no_lists( $query ) {
		if ( is_admin() || ! $query->is_main_query() || self::insider() ) {
			return;
		}
		$types = (array) $query->get( 'post_type' );
		if ( in_array( self::STEP, $types, true ) && ( ! $query->is_singular() || $query->is_feed() ) ) {
			$query->set( 'post__in', array( 0 ) );
			$query->set( 'aluleth_closed', 1 );
		}
	}

	/**
	 * A closed list answers "not found".
	 *
	 * @return void
	 */
	public static function no_lists_status() {
		global $wp_query;
		if ( $wp_query instanceof \WP_Query && $wp_query->get( 'aluleth_closed' ) ) {
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * The REST API gives steps only to people who can edit pages (the block editor needs it).
	 *
	 * @param mixed            $response Response so far.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function rest_guard( $response, $handler, $request ) {
		$route = (string) $request->get_route();
		if ( 0 === strpos( $route, '/wp/v2/' . self::STEP ) && ! current_user_can( 'edit_pages' ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'aluleth-funnels' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return $response;
	}

	/**
	 * Address base of the steps (default "go").
	 *
	 * @return string
	 */
	public static function base() {
		$base = sanitize_title( (string) get_option( 'aluleth_funnels_base', 'go' ) );
		return '' !== $base ? $base : 'go';
	}

	/**
	 * Registers both post types.
	 *
	 * @return void
	 */
	public static function register() {
		register_post_type(
			self::FUNNEL,
			array(
				'label'           => __( 'Funnels', 'aluleth-funnels' ),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'rewrite'         => false,
				'query_var'       => false,
				'supports'        => array( 'title' ),
				'capability_type' => 'page',
				'map_meta_cap'    => true,
			)
		);
		register_post_type(
			self::STEP,
			array(
				'labels'              => array(
					'name'          => __( 'Funnel steps', 'aluleth-funnels' ),
					'singular_name' => __( 'Funnel step', 'aluleth-funnels' ),
					'edit_item'     => __( 'Edit the funnel step', 'aluleth-funnels' ),
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_nav_menus'   => false,
				'show_in_admin_bar'   => false,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'hierarchical'        => false,
				'rewrite'             => array(
					'slug'       => self::base(),
					'with_front' => false,
					'feeds'      => false,
					'pages'      => false,
				),
				'supports'            => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'revisions' ),
				'capability_type'     => 'page',
				'map_meta_cap'        => true,
			)
		);
		register_post_meta(
			self::STEP,
			'_aluleth_step_layout',
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => static function ( $allowed, $meta_key, $post_id ) {
					return current_user_can( 'edit_post', (int) $post_id );
				},
			)
		);
	}

	/**
	 * Steps can be edited with Elementor.
	 *
	 * @param mixed $types Post types Elementor edits.
	 * @return array
	 */
	public static function elementor( $types ) {
		$types   = is_array( $types ) ? $types : array( 'post', 'page' );
		$types[] = self::STEP;
		return array_values( array_unique( $types ) );
	}

	/**
	 * Funnel steps stay out of the sitemap (they are reached through ads and emails).
	 *
	 * @param array $types Post types.
	 * @return array
	 */
	public static function no_sitemap( $types ) {
		unset( $types[ self::STEP ] );
		return $types;
	}

	/**
	 * A new address base takes effect at once.
	 *
	 * @return void
	 */
	public static function base_changed() {
		self::register();
		flush_rewrite_rules( false );
	}
}
