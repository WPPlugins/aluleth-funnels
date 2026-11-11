<?php
/**
 * Funnels admin: menu, screens, assets and helpers.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

use Aluleth\Core\Admin as Core_Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
final class Admin {

	/**
	 * Page slug.
	 */
	const PAGE = 'aluleth-funnels';

	/**
	 * Form actions (admin-post.php?action=aluleth_funnels_…).
	 */
	const ACTIONS = array( 'create', 'rename', 'live', 'duplicate', 'delete', 'add_step', 'save_step', 'save_checkout', 'delete_step', 'settings', 'import', 'step_design', 'tracking' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 44 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_aluleth_funnels_' . $action, array( Actions::class, $action ) );
		}
		add_action( 'wp_ajax_aluleth_funnels_layout', array( Ajax::class, 'layout' ) );
		add_action( 'wp_ajax_aluleth_funnels_products', array( Ajax::class, 'products' ) );
		add_action( 'admin_notices', array( __CLASS__, 'step_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'frame' ) );
		add_action( 'admin_init', array( Orders::class, 'fill_methods' ) );
	}

	/**
	 * The template page shown in the preview frame (alone, without the admin around it).
	 *
	 * @return void
	 */
	public static function frame() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page.
		if ( isset( $_GET['page'], $_GET['view'] ) && self::PAGE === $_GET['page'] && 'frame' === $_GET['view'] ) {
			Screen_Library::frame();
		}
		// phpcs:enable
	}

	/**
	 * Capability to manage funnels (the "funnels" area of Aluleth › Settings › Access).
	 *
	 * @return string
	 */
	public static function cap() {
		return Core_Admin::cap( 'funnels' );
	}

	/**
	 * Adds the page.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( Core_Admin::MENU, __( 'Funnels', 'aluleth-funnels' ), __( 'Funnels', 'aluleth-funnels' ), self::cap(), self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Address of a screen.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Address of a funnel's canvas.
	 *
	 * @param int   $id   Funnel id.
	 * @param array $args More arguments.
	 * @return string
	 */
	public static function funnel_url( $id, array $args = array() ) {
		return self::url( array_merge( array( 'funnel' => (int) $id ), $args ) );
	}

	/**
	 * Hidden fields of a form action.
	 *
	 * @param string $action Action.
	 * @return string
	 */
	public static function fields( $action ) {
		// Without ids: a screen holds many of these forms.
		return '<input type="hidden" name="action" value="aluleth_funnels_' . esc_attr( $action ) . '"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'aluleth_funnels_' . $action ) ) . '">';
	}

	/**
	 * Prints the hidden fields of a form action.
	 *
	 * @param string $action Action.
	 * @return void
	 */
	public static function fields_e( $action ) {
		echo '<input type="hidden" name="action" value="' . esc_attr( 'aluleth_funnels_' . $action ) . '"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'aluleth_funnels_' . $action ) ) . '">';
	}

	/**
	 * Tags and attributes our screens print through wp_kses().
	 *
	 * @return array
	 */
	public static function allowed() {
		return Core_Admin::allowed_html();
	}

	/**
	 * Keeps the inline styles of our own markup as written while it goes
	 * through wp_kses() (on before printing, off right after): the styles are
	 * made by the plugin (colours, shadows of the templates), not typed by people.
	 *
	 * @param bool $on On or off.
	 * @return void
	 */
	public static function css( $on ) {
		if ( $on ) {
			add_filter( 'safecss_filter_attr_allow_css', '__return_true', 99 );
		} else {
			remove_filter( 'safecss_filter_attr_allow_css', '__return_true', 99 );
		}
	}

	/**
	 * Messages of the error codes actions send back (?error=…).
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function error_text( $code ) {
		$texts = array(
			'alfn_funnel'        => __( 'This funnel no longer exists.', 'aluleth-funnels' ),
			'alfn_step'          => __( 'This step no longer exists.', 'aluleth-funnels' ),
			'alfn_create'        => __( 'The funnel could not be made.', 'aluleth-funnels' ),
			'alfn_copy'          => __( 'The copy could not be made.', 'aluleth-funnels' ),
			'alfn_type'          => __( 'Unknown kind of step.', 'aluleth-funnels' ),
			/* translators: %d: most steps in a funnel. */
			'alfn_max'           => sprintf( __( 'A funnel can have up to %d steps.', 'aluleth-funnels' ), Funnels::MAX_STEPS ),
			'alfn_link'          => __( 'These steps can not be joined.', 'aluleth-funnels' ),
			'alfn_loop'          => __( 'This would send buyers round in a circle.', 'aluleth-funnels' ),
			'alfn_live'          => __( 'The funnel can not go live yet: see what is left to do above.', 'aluleth-funnels' ),
			'alfn_save'          => __( 'The step could not be saved (the address may be taken).', 'aluleth-funnels' ),
			'alfn_pages'         => __( 'You need the right to publish, edit or delete pages for this.', 'aluleth-funnels' ),
			'alfn_pick'          => __( 'Tick at least one funnel.', 'aluleth-funnels' ),
			'alfn_bump'          => __( 'Saved, but the order bump stays off until you choose a product that is for sale.', 'aluleth-funnels' ),
			'alfn_offer_max'     => __( 'This funnel already has the most one-click offers a funnel can have.', 'aluleth-funnels' ),
			'alfn_offer_product' => __( 'Saved, but choose a product that is sold once (not a subscription) for the offer.', 'aluleth-funnels' ),
			'alfn_template'      => __( 'This template does not exist.', 'aluleth-funnels' ),
			'alfn_builder'       => __( 'This page builder is not active on your site.', 'aluleth-funnels' ),
			'alfn_pro'           => __( 'This template comes with Aluleth Funnels Pro.', 'aluleth-funnels' ),
			'alfn_tracking_id'   => __( 'Saved, but some ids were not kept: check their form (Meta: digits; Analytics 4: G-…; Google Ads: AW-…/label; TikTok: letters and digits).', 'aluleth-funnels' ),
		);
		/**
		 * Messages of error codes (Aluleth Funnels Pro adds its own).
		 *
		 * @param array<string, string> $texts Code => message.
		 */
		$texts = (array) apply_filters( 'aluleth_funnels_error_texts', $texts );
		return isset( $texts[ $code ] ) ? (string) $texts[ $code ] : __( 'Something went wrong. Please try again.', 'aluleth-funnels' );
	}

	/**
	 * Where a step page is edited (block editor or Elementor).
	 *
	 * @param int $step_id Step id.
	 * @return string
	 */
	public static function edit_url( $step_id ) {
		$builder = (string) get_post_meta( (int) $step_id, '_aluleth_step_builder', true );
		if ( 'elementor' === $builder && isset( Funnels::builders()['elementor'] ) ) {
			$url = admin_url( 'post.php?post=' . (int) $step_id . '&action=elementor' );
		} else {
			$url = admin_url( 'post.php?post=' . (int) $step_id . '&action=edit' );
		}
		/**
		 * Where a step page is edited (Aluleth Funnels Pro opens its builders).
		 *
		 * @param string $url     Address.
		 * @param int    $step_id Step id.
		 * @param string $builder Builder the page was made with ('' for the block editor).
		 */
		return (string) apply_filters( 'aluleth_funnels_edit_url', $url, (int) $step_id, $builder );
	}

	/**
	 * Styles and scripts of the screens.
	 *
	 * @param string $hook Screen.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		$url = plugins_url( 'assets/', ALULETH_FUNNELS_FILE );
		wp_enqueue_style( 'aluleth-funnels-admin', $url . 'admin.css', array( 'aluleth-core-admin' ), ALULETH_FUNNELS_VERSION );
		wp_enqueue_script( 'aluleth-funnels-canvas', $url . 'canvas.js', array(), ALULETH_FUNNELS_VERSION, true );
		wp_localize_script(
			'aluleth-funnels-canvas',
			'alfnCanvas',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'aluleth_funnels_ajax' ),
				'text'  => array(
					'saved'     => __( 'Saved', 'aluleth-funnels' ),
					'notSaved'  => __( 'Could not save. Please reload the page.', 'aluleth-funnels' ),
					'searching' => __( 'Searching…', 'aluleth-funnels' ),
					'none'      => __( 'No product found.', 'aluleth-funnels' ),
					'add'       => __( 'Add', 'aluleth-funnels' ),
					'remove'    => __( 'Remove', 'aluleth-funnels' ),
					'qty'       => __( 'Quantity', 'aluleth-funnels' ),
					'moved'     => __( 'Step moved.', 'aluleth-funnels' ),
					'tidied'    => __( 'Steps put in a row.', 'aluleth-funnels' ),
					'undone'    => __( 'Last move undone.', 'aluleth-funnels' ),
					'adding'    => __( 'Adding the step…', 'aluleth-funnels' ),
					'close'     => __( 'Close the step settings', 'aluleth-funnels' ),
					'confirm'   => __( 'Delete this? It can not be undone.', 'aluleth-funnels' ),
					/* translators: %d: number of products. */
					'found'     => __( 'Products found: %d', 'aluleth-funnels' ),
				),
			)
		);
	}

	/**
	 * The Funnels page.
	 *
	 * @return void
	 */
	public static function page() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage funnels.', 'aluleth-funnels' ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screens.
		$funnel = isset( $_GET['funnel'] ) ? absint( $_GET['funnel'] ) : 0;
		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$step   = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 0;
		// phpcs:enable
		echo '<div class="wrap al-wrap alfn">';
		self::notice();
		// Notices of WordPress and other plugins go here, above the screen.
		echo '<hr class="wp-header-end">';
		if ( 'checkout' === $view && $step ) {
			Screen_Checkout::render( $step );
		} elseif ( '' !== $view && has_action( 'aluleth_funnels_screen_' . $view ) ) {
			/**
			 * A screen of Aluleth Funnels Pro (?view=…).
			 *
			 * @param int $step Step id in the address (0: none).
			 */
			do_action( 'aluleth_funnels_screen_' . $view, $step );
		} elseif ( $funnel ) {
			Screen_Canvas::render( $funnel );
		} elseif ( 'new' === $view ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of a tab.
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
			if ( 'import' === $tab ) {
				Screen_Import::render();
			} elseif ( 'ai' === $tab ) {
				Screen_Import::ai();
			} else {
				Screen_Library::render();
			}
		} elseif ( 'template' === $view ) {
			Screen_Library::preview();
		} elseif ( 'designs' === $view && $step ) {
			Screen_Library::designs( $step );
		} elseif ( 'settings' === $view ) {
			Screen_Settings::render();
		} else {
			Screen_List::render();
		}
		echo '</div>';
	}

	/**
	 * Message after an action (?done=… or ?error=…).
	 *
	 * @return void
	 */
	private static function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- messages only.
		$done  = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable
		$texts = array(
			'created'  => __( 'Funnel made. Add the products to its checkout, edit the pages, then turn it on.', 'aluleth-funnels' ),
			'saved'    => __( 'Saved.', 'aluleth-funnels' ),
			'live'     => __( 'The funnel is live.', 'aluleth-funnels' ),
			'off'      => __( 'The funnel is off: visitors no longer see its pages.', 'aluleth-funnels' ),
			'copied'   => __( 'Copy made (as a draft).', 'aluleth-funnels' ),
			'deleted'  => __( 'Deleted.', 'aluleth-funnels' ),
			'step'     => __( 'Step added.', 'aluleth-funnels' ),
			'settings' => __( 'Settings saved.', 'aluleth-funnels' ),
			'tracking' => __( 'Tracking of this funnel saved.', 'aluleth-funnels' ),
			'imported' => __( 'Funnel made from the template. Choose the products of the checkout and the offer, write your texts, then turn it on.', 'aluleth-funnels' ),
			'designed' => __( 'The page has its new design.', 'aluleth-funnels' ),
		);
		/**
		 * Messages after actions (Aluleth Funnels Pro adds its own).
		 *
		 * @param array<string, string> $texts Code => message.
		 */
		$texts = (array) apply_filters( 'aluleth_funnels_done_texts', $texts );
		if ( isset( $texts[ $done ] ) ) {
			echo '<div class="alfn-flash" role="status">' . esc_html( $texts[ $done ] ) . '</div>';
		}
		if ( '' !== $error ) {
			echo '<div class="alfn-flash alfn-flash--error" role="alert">' . esc_html( self::error_text( $error ) ) . '</div>';
		}
	}

	/**
	 * In the block editor, a funnel step offers a way back to its funnel.
	 *
	 * @return void
	 */
	public static function step_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Types::STEP !== $screen->post_type || 'post' !== $screen->base ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
		$step = Funnels::step( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 );
		if ( ! $step || ! current_user_can( self::cap() ) ) {
			return;
		}
		/* translators: %s: funnel name. */
		echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( 'This page is a step of the funnel “%s”.', 'aluleth-funnels' ), get_the_title( $step['funnel'] ) ) ) . ' <a href="' . esc_url( self::funnel_url( $step['funnel'], array( 'step' => Funnels::base_id( $step ) ) ) ) . '">' . esc_html__( 'Back to the funnel', 'aluleth-funnels' ) . '</a></p></div>';
	}

	/**
	 * Period chosen on a screen (7, 30 or 365 days).
	 *
	 * @return string
	 */
	public static function period() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of a view.
		$period = isset( $_GET['period'] ) ? absint( $_GET['period'] ) : 30;
		return (string) ( in_array( $period, array( 7, 30, 365 ), true ) ? $period : 30 );
	}

	/**
	 * Period picker (a GET form, nothing saved).
	 *
	 * @param array $keep Other query arguments to keep.
	 * @return void
	 */
	public static function period_form( array $keep = array() ) {
		$period = self::period();
		echo '<form method="get" class="alfn-period"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		foreach ( $keep as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		echo '<label>' . esc_html__( 'Period', 'aluleth-funnels' ) . ' <select name="period">';
		foreach ( array(
			'7'   => __( 'Last 7 days', 'aluleth-funnels' ),
			'30'  => __( 'Last 30 days', 'aluleth-funnels' ),
			'365' => __( 'Last 12 months', 'aluleth-funnels' ),
		) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $period, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <button type="submit" class="al-button al-button--ghost">' . esc_html__( 'Show', 'aluleth-funnels' ) . '</button></form>';
	}

	/**
	 * Percentage text.
	 *
	 * @param int $part  Part.
	 * @param int $whole Whole.
	 * @return string
	 */
	public static function pct( $part, $whole ) {
		return $whole > 0 ? number_format_i18n( 100 * $part / $whole, 1 ) . '%' : '—';
	}
}
