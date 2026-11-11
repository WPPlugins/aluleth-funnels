<?php
/**
 * Form actions of the Funnels screens (admin-post.php). Each one checks the
 * person's access and the form's nonce, then goes back to the screen.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Actions.
 */
final class Actions {

	/**
	 * Checks the access and nonce of an action.
	 *
	 * @param string $action Action.
	 * @return void
	 */
	private static function check( $action ) {
		if ( ! current_user_can( Admin::cap() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage funnels.', 'aluleth-funnels' ), 403 );
		}
		check_admin_referer( 'aluleth_funnels_' . $action );
		self::$action = 'aluleth_funnels_' . $action;
	}

	/**
	 * Nonce action checked by check() for this request ('' before).
	 *
	 * @var string
	 */
	private static $action = '';

	/**
	 * A posted value, unslashed and cleaned as plain text (or every value when
	 * no key is given). The nonce is checked again here, so nothing is read
	 * before it; each caller then checks its own fields again.
	 *
	 * @param string|null $key Key.
	 * @return mixed Null when absent (an empty array for every value).
	 */
	private static function posted( $key = null ) {
		if ( '' === self::$action || ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), self::$action ) ) {
			return null === $key ? array() : null;
		}
		if ( null === $key ) {
			return map_deep( wp_unslash( $_POST ), 'sanitize_textarea_field' );
		}
		return isset( $_POST[ $key ] ) ? map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_textarea_field' ) : null;
	}

	/**
	 * A posted list (an empty array when absent or not a list).
	 *
	 * @param string $key Key.
	 * @return array
	 */
	private static function posted_list( $key ) {
		$value = self::posted( $key );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Steps are pages: making, changing or deleting them also needs the page right.
	 *
	 * @param string $cap     Capability.
	 * @param int    $post_id Step id (for edit_post / delete_post).
	 * @return void
	 */
	private static function pages( $cap, $post_id = 0 ) {
		if ( ! ( $post_id ? current_user_can( $cap, (int) $post_id ) : current_user_can( $cap ) ) ) {
			$funnel = self::int( 'funnel' );
			self::go( $funnel ? Admin::funnel_url( $funnel, array( 'error' => 'alfn_pages' ) ) : Admin::url( array( 'error' => 'alfn_pages' ) ) );
		}
	}

	/**
	 * Posted integer.
	 *
	 * @param string $key Key.
	 * @return int
	 */
	private static function int( $key ) {
		$value = self::posted( $key );
		return is_scalar( $value ) ? absint( $value ) : 0;
	}

	/**
	 * Posted text.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function text( $key ) {
		$value = self::posted( $key );
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Goes back to a screen.
	 *
	 * @param string $url Address.
	 * @return void
	 */
	private static function go( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * A funnel the person may change, or the list with an error.
	 *
	 * @param int $id Funnel id.
	 * @return array
	 */
	private static function funnel( $id ) {
		$funnel = Funnels::get( $id );
		if ( ! $funnel ) {
			self::go( Admin::url( array( 'error' => 'alfn_funnel' ) ) );
		}
		return $funnel;
	}

	/**
	 * Makes a funnel from a starter.
	 *
	 * @return void
	 */
	public static function create() {
		self::check( 'create' );
		self::pages( 'publish_pages' );
		$id = Funnels::create( self::text( 'title' ), sanitize_key( self::text( 'store' ) ), sanitize_key( self::text( 'builder' ) ) );
		if ( ! $id ) {
			self::go(
				Admin::url(
					array(
						'view'  => 'new',
						'error' => 'alfn_create',
					)
				)
			);
		}
		Templates::build( $id, sanitize_key( self::text( 'goal' ) ) );
		self::go( Admin::funnel_url( $id, array( 'done' => 'created' ) ) );
	}

	/**
	 * Makes a funnel from a template.
	 *
	 * @return void
	 */
	public static function import() {
		self::check( 'import' );
		self::pages( 'publish_pages' );
		$tpl = sanitize_key( self::text( 'tpl' ) );
		$id  = Importer::funnel(
			$tpl,
			array(
				'title'   => self::text( 'title' ),
				'store'   => sanitize_key( self::text( 'store' ) ),
				'builder' => sanitize_key( self::text( 'builder' ) ),
				'palette' => sanitize_key( self::text( 'palette' ) ),
				'fonts'   => sanitize_key( self::text( 'fonts' ) ),
			)
		);
		if ( is_wp_error( $id ) ) {
			self::go(
				Admin::url(
					array(
						'view'  => 'template',
						'tpl'   => $tpl,
						'error' => $id->get_error_code(),
					)
				)
			);
		}
		self::go( Admin::funnel_url( $id, array( 'done' => 'imported' ) ) );
	}

	/**
	 * Gives a step the design of a template page.
	 *
	 * @return void
	 */
	public static function step_design() {
		self::check( 'step_design' );
		$step = Funnels::step( self::int( 'step' ) );
		if ( ! $step ) {
			self::go( Admin::url( array( 'error' => 'alfn_step' ) ) );
		}
		self::pages( 'edit_post', $step['id'] );
		$done = Importer::step( $step['id'], sanitize_key( self::text( 'tpl' ) ), self::int( 'index' ), 'template' === self::text( 'palette' ) ? 'template' : '' );
		self::go(
			Admin::funnel_url(
				$step['funnel'],
				array(
					'step' => $step['id'],
					is_wp_error( $done ) ? 'error' : 'done' => is_wp_error( $done ) ? $done->get_error_code() : 'designed',
				)
			)
		);
	}

	/**
	 * Renames a funnel.
	 *
	 * @return void
	 */
	public static function rename() {
		self::check( 'rename' );
		$funnel = self::funnel( self::int( 'funnel' ) );
		$title  = self::text( 'title' );
		if ( '' !== $title ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'         => $funnel['id'],
						'post_title' => $title,
					)
				)
			);
		}
		self::go( Admin::funnel_url( $funnel['id'], array( 'done' => 'saved' ) ) );
	}

	/**
	 * What still stops a funnel from going live ('' when nothing).
	 *
	 * @param array $funnel Funnel data.
	 * @return string
	 */
	public static function problem( array $funnel ) {
		if ( ! $funnel['nodes'] ) {
			return __( 'Add a step first.', 'aluleth-funnels' );
		}
		$store = Stores::get( $funnel['store'] );
		foreach ( array_keys( $funnel['nodes'] ) as $sid ) {
			$step = Funnels::step( $sid );
			if ( Upsell::is_offer( $step ) ) {
				$problem = Upsell::problem( $step, $funnel );
				if ( '' !== $problem ) {
					return $problem;
				}
				continue;
			}
			if ( ! $step || 'checkout' !== $step['type'] ) {
				continue;
			}
			if ( ! $store::active() ) {
				/* translators: %s: store name. */
				return sprintf( __( 'This funnel sells with %s, which is not active.', 'aluleth-funnels' ), $store::label() );
			}
			if ( ! $step['products'] && ! Checkout::is_store_step( $step ) ) {
				/* translators: %s: step name. */
				return sprintf( __( 'Choose the product of “%s” first (or make it your store checkout in Funnels › Settings).', 'aluleth-funnels' ), $step['title'] );
			}
		}
		return '';
	}

	/**
	 * Turns a funnel on or off.
	 *
	 * @return void
	 */
	public static function live() {
		self::check( 'live' );
		self::pages( 'publish_pages' );
		$funnel = self::funnel( self::int( 'funnel' ) );
		$on     = 1 === self::int( 'on' );
		if ( $on ) {
			$problem = self::problem( $funnel );
			if ( '' !== $problem ) {
				self::go( Admin::funnel_url( $funnel['id'], array( 'error' => 'alfn_live' ) ) );
			}
		}
		Funnels::set_live( $funnel['id'], $on );
		$back = 'list' === self::text( 'back' ) ? Admin::url( array( 'done' => $on ? 'live' : 'off' ) ) : Admin::funnel_url( $funnel['id'], array( 'done' => $on ? 'live' : 'off' ) );
		self::go( $back );
	}

	/**
	 * Copies a funnel.
	 *
	 * @return void
	 */
	public static function duplicate() {
		self::check( 'duplicate' );
		self::pages( 'publish_pages' );
		$funnel = self::funnel( self::int( 'funnel' ) );
		$copy   = Funnels::duplicate( $funnel['id'] );
		self::go( $copy ? Admin::funnel_url( $copy, array( 'done' => 'copied' ) ) : Admin::url( array( 'error' => 'alfn_copy' ) ) );
	}

	/**
	 * Deletes a funnel.
	 *
	 * @return void
	 */
	public static function delete() {
		self::check( 'delete' );
		$funnel = self::funnel( self::int( 'funnel' ) );
		foreach ( Funnels::step_ids( $funnel['id'] ) as $sid ) {
			self::pages( 'delete_post', $sid );
		}
		Funnels::delete( $funnel['id'] );
		self::go( Admin::url( array( 'done' => 'deleted' ) ) );
	}

	/**
	 * Adds a step after the selected one.
	 *
	 * @return void
	 */
	public static function add_step() {
		self::check( 'add_step' );
		self::pages( 'publish_pages' );
		$funnel = self::funnel( self::int( 'funnel' ) );
		$after  = self::int( 'after' );
		$type   = sanitize_key( self::text( 'type' ) );
		$id     = isset( Funnels::addable()[ $type ] ) ? Funnels::add_step( $funnel['id'], $type, '', isset( $funnel['nodes'][ $after ] ) ? $after : 0 ) : new \WP_Error( 'alfn_type', __( 'Unknown kind of step.', 'aluleth-funnels' ) );
		if ( is_wp_error( $id ) ) {
			self::go( Admin::funnel_url( $funnel['id'], array( 'error' => $id->get_error_code() ) ) );
		}
		Importer::match( (int) $id );
		// Dropped on the canvas: the step stays where it was dropped.
		$x = self::int( 'x' );
		$y = self::int( 'y' );
		if ( '' !== self::text( 'x' ) && '' !== self::text( 'y' ) ) {
			// The other steps stay where they were (adding after a step moves the next ones right).
			$nodes              = $funnel['nodes'];
			$nodes[ (int) $id ] = array(
				'x' => min( 4000, $x ),
				'y' => min( 4000, $y ),
			);
			Funnels::save( $funnel['id'], array( 'nodes' => $nodes ) );
		}
		self::go(
			Admin::funnel_url(
				$funnel['id'],
				array(
					'step' => $id,
					'done' => 'step',
				)
			)
		);
	}

	/**
	 * Saves a step's settings.
	 *
	 * @return void
	 */
	public static function save_step() {
		self::check( 'save_step' );
		$step = Funnels::step( self::int( 'step' ) );
		if ( ! $step ) {
			self::go( Admin::url( array( 'error' => 'alfn_step' ) ) );
		}
		self::pages( 'edit_post', $step['id'] );
		$funnel = self::funnel( $step['funnel'] );
		$fields = array(
			'title'  => self::text( 'title' ),
			'slug'   => self::text( 'slug' ),
			'layout' => 'theme' === self::text( 'layout' ) ? 'theme' : 'canvas',
		);
		if ( 'checkout' === $step['type'] ) {
			$store = Stores::get( $funnel['store'] );
			$ids   = array_map( 'absint', self::posted_list( 'product' ) );
			$qtys  = array_map( 'absint', self::posted_list( 'qty' ) );
			$lines = array();
			foreach ( $ids as $i => $pid ) {
				if ( $pid && $store::active() && $store::product( $pid ) ) {
					$lines[] = array(
						'id'  => $pid,
						'qty' => isset( $qtys[ $i ] ) ? max( 1, $qtys[ $i ] ) : 1,
					);
				}
			}
			$fields['products'] = $lines;
			$fields['coupon']   = self::text( 'coupon' );
		}
		$offer_product = true;
		if ( Upsell::is_offer( $step ) ) {
			$store = Stores::get( $funnel['store'] );
			$ids   = array_values( array_filter( array_map( 'absint', self::posted_list( 'product' ) ) ) );
			$offer = map_deep( self::posted_list( 'offer' ), 'sanitize_text_field' );
			$pid   = 0;
			foreach ( $ids as $id ) {
				if ( $store::active() && $store::product( $id ) ) {
					$pid = $id; // The last one chosen.
				}
			}
			if ( $pid && method_exists( $store, 'offer_sellable' ) && ! $store::offer_sellable( $pid ) ) {
				$pid           = 0;
				$offer_product = false;
			}
			$fields['products'] = $pid ? array(
				array(
					'id'  => $pid,
					'qty' => 1,
				),
			) : array();
			$mode               = isset( $offer['mode'] ) ? sanitize_key( $offer['mode'] ) : 'none';
			$raw                = self::decimal( isset( $offer['value'] ) ? (string) $offer['value'] : '0' );
			$fields['offer']    = array(
				'mode'  => $mode,
				'value' => 'percent' === $mode ? (int) round( (float) $raw ) : (int) round( (float) $raw * 100 ),
			);
		}
		$done    = Funnels::update_step( $step['id'], $fields );
		$next    = self::int( 'next' );
		$answers = Funnels::answers_of( $step );
		$routed  = $answers && Upsell::routes_on();
		if ( $routed ) {
			// Routes taken away first, so the new next step is checked without them.
			foreach ( $answers as $answer ) {
				if ( ! self::int( 'route_' . $answer ) ) {
					Funnels::route( $step['id'], $answer, 0 );
				}
			}
		}
		$link = Funnels::link( $step['id'], $next );
		if ( ! is_wp_error( $link ) && $routed ) {
			foreach ( $answers as $answer ) {
				$to = self::int( 'route_' . $answer );
				if ( $to ) {
					$route = Funnels::route( $step['id'], $answer, $to );
					if ( is_wp_error( $route ) ) {
						$link = $route;
					}
				}
			}
		}
		/**
		 * Fires when a step's settings were saved from its panel (the request
		 * is checked; Aluleth Funnels Pro saves its own fields).
		 *
		 * @param array $step   Step (before the save).
		 * @param array $funnel Funnel.
		 */
		do_action( 'aluleth_funnels_step_saved', $step, $funnel );
		$args = array( 'step' => $step['id'] );
		if ( is_wp_error( $done ) ) {
			$args['error'] = 0 === strpos( (string) $done->get_error_code(), 'alfn_' ) ? $done->get_error_code() : 'alfn_save';
		} elseif ( is_wp_error( $link ) ) {
			$args['error'] = $link->get_error_code();
		} elseif ( ! $offer_product ) {
			$args['error'] = 'alfn_offer_product';
		} else {
			$args['done'] = 'saved';
		}
		self::go( Admin::funnel_url( $funnel['id'], $args ) );
	}

	/**
	 * A typed amount as a number: "12.50", "12,50", "1,234.50" and "1.234,50" all work.
	 *
	 * @param string $text Typed amount.
	 * @return string
	 */
	public static function decimal( $text ) {
		$text  = preg_replace( '/[^0-9.,]/', '', (string) $text );
		$comma = strrpos( $text, ',' );
		$dot   = strrpos( $text, '.' );
		if ( false !== $comma && false !== $dot ) {
			// The last separator is the decimal one; the other one groups thousands.
			$text = $comma > $dot ? str_replace( ',', '.', str_replace( '.', '', $text ) ) : str_replace( ',', '', $text );
		} else {
			$sep = false !== $comma ? ',' : ( false !== $dot ? '.' : '' );
			if ( '' !== $sep ) {
				$thousands = function_exists( 'wc_get_price_thousand_separator' ) ? wc_get_price_thousand_separator() : ',';
				// "1.234.567", or "1.234" where the store groups thousands with that sign: thousands.
				if ( substr_count( $text, $sep ) > 1 || ( $sep === $thousands && preg_match( '/^\d{1,3}' . preg_quote( $sep, '/' ) . '\d{3}$/', $text ) ) ) {
					$text = str_replace( $sep, '', $text );
				} else {
					$text = str_replace( ',', '.', $text );
				}
			}
		}
		return '' !== $text ? $text : '0';
	}

	/**
	 * Saves the checkout options and the order bump of a checkout step.
	 *
	 * @return void
	 */
	public static function save_checkout() {
		self::check( 'save_checkout' );
		$step = Funnels::step( self::int( 'step' ) );
		if ( ! $step || 'checkout' !== $step['type'] ) {
			self::go( Admin::url( array( 'error' => 'alfn_step' ) ) );
		}
		self::pages( 'edit_post', $step['id'] );
		$funnel = self::funnel( $step['funnel'] );
		$store  = Stores::get( $funnel['store'] );
		$fields = array_map( 'sanitize_key', array_filter( self::posted_list( 'fields' ), 'is_scalar' ) );
		$posted = self::posted_list( 'bumps' );
		if ( ! $posted && self::posted_list( 'bump' ) ) {
			// The form of one bump (before several bumps).
			$posted = array( self::posted_list( 'bump' ) + array( 'key' => $step['bump']['key'] ) );
		}
		$checkout = array(
			'choice'  => 'one' === self::text( 'choice' ) ? 'one' : 'all',
			'qty'     => 1 === self::int( 'qty' ),
			'columns' => 1 === self::int( 'columns' ) ? 1 : 2,
			'express' => 1 === self::int( 'express' ),
			'fields'  => $fields,
		);
		if ( Store_Woo::KEY !== $funnel['store'] ) {
			// Only WooCommerce checkouts have these settings here.
			$checkout['express'] = true;
			$checkout['fields']  = array();
		}
		$stored = array();
		foreach ( $step['bumps'] as $old ) {
			$stored[ $old['key'] ] = $old;
		}
		$limit   = Checkout::bump_limit();
		$bumps   = array();
		$missing = false;
		foreach ( array_slice( array_values( $posted ), 0, $limit ) as $n => $raw ) {
			if ( ! is_array( $raw ) || ! empty( $raw['remove'] ) ) {
				continue;
			}
			$key = isset( $raw['key'] ) ? substr( sanitize_key( (string) $raw['key'] ), 0, 12 ) : '';
			$old = '' !== $key && isset( $stored[ $key ] ) ? $stored[ $key ] : null;
			if ( '' === $key && empty( $raw['on'] ) && empty( $raw['product'] ) ) {
				continue; // The "new bump" fields left empty.
			}
			$mode    = isset( $raw['mode'] ) ? sanitize_key( $raw['mode'] ) : 'none';
			$amount  = self::decimal( isset( $raw['value'] ) ? (string) $raw['value'] : '0' );
			$product = isset( $raw['product'] ) ? absint( $raw['product'] ) : 0;
			if ( $product && ( ! $store::active() || ! $store::product( $product ) ) ) {
				$product = 0;
			}
			$bump = array(
				'key'      => $key,
				'on'       => ! empty( $raw['on'] ),
				'product'  => $product,
				'mode'     => $mode,
				'value'    => 'percent' === $mode ? (int) round( (float) $amount ) : (int) round( (float) $amount * 100 ),
				'headline' => isset( $raw['headline'] ) ? (string) $raw['headline'] : '',
				'text'     => isset( $raw['text'] ) ? (string) $raw['text'] : '',
				'look'     => isset( $raw['look'] ) ? sanitize_key( $raw['look'] ) : 'dashed',
				'place'    => isset( $raw['place'] ) ? sanitize_key( $raw['place'] ) : 'pay',
				// Fields of Aluleth Funnels Pro stay as they were when they are not in the form.
				'kind'     => isset( $raw['kind'] ) ? sanitize_key( $raw['kind'] ) : ( $old ? $old['kind'] : 'add' ),
				'rules'    => isset( $raw['rules'] ) && is_array( $raw['rules'] ) ? $raw['rules'] : ( $old ? $old['rules'] : array() ),
			);
			/**
			 * A bump about to be saved from the checkout settings.
			 *
			 * @param array $bump Bump.
			 * @param array $raw  Sent fields.
			 * @param array $step Step.
			 */
			$bump     = (array) apply_filters( 'aluleth_funnels_bump_saved', $bump, $raw, $step );
			$missing  = $missing || ( $bump['on'] && ! $product );
			$position = isset( $raw['position'] ) ? max( 1, (int) $raw['position'] ) : $n + 1;
			// A bump moved up goes before the one that was there, a bump moved down after it.
			$moved   = $position < $n + 1 ? 0 : ( $position > $n + 1 ? 2 : 1 );
			$bumps[] = array( $position, $moved, $n, $bump );
		}
		usort(
			$bumps,
			static function ( $a, $b ) {
				return array( $a[0], $a[1], $a[2] ) <=> array( $b[0], $b[1], $b[2] );
			}
		);
		$bumps = array_column( $bumps, 3 );
		// Bumps past the limit (kept from Aluleth Funnels Pro) stay as they were.
		$bumps = array_merge( $bumps, array_slice( $step['bumps'], $limit ) );
		if ( ! $bumps ) {
			$bumps = array( Checkout::bump( array( 'key' => 'main' ) ) );
		}
		$done = Funnels::update_step(
			$step['id'],
			array(
				'checkout' => $checkout,
				'bumps'    => $bumps,
			)
		);
		$args = array(
			'view' => 'checkout',
			'step' => $step['id'],
		);
		$more = '';
		if ( ! is_wp_error( $done ) ) {
			/**
			 * The checkout settings were saved (nonce and rights already checked): Aluleth
			 * Funnels Pro saves its own parts of the form. Returns an error code, or ''.
			 *
			 * @param string $error  Error code so far.
			 * @param array  $step   Step (before the save).
			 * @param array  $funnel Funnel.
			 */
			$more = apply_filters( 'aluleth_funnels_checkout_saved', '', $step, $funnel );
			$more = is_string( $more ) ? sanitize_key( $more ) : '';
		}
		if ( is_wp_error( $done ) ) {
			$args['error'] = 'alfn_save';
		} elseif ( '' !== $more ) {
			$args['error'] = $more;
		} elseif ( $missing ) {
			$args['error'] = 'alfn_bump';
		} else {
			$args['done'] = 'saved';
		}
		self::go( Admin::url( $args ) );
	}

	/**
	 * Deletes a step.
	 *
	 * @return void
	 */
	public static function delete_step() {
		self::check( 'delete_step' );
		$step = Funnels::step( self::int( 'step' ) );
		if ( ! $step ) {
			self::go( Admin::url() );
		}
		self::pages( 'delete_post', $step['id'] );
		Funnels::delete_step( $step['id'] );
		self::go( Admin::funnel_url( $step['funnel'], array( 'done' => 'deleted' ) ) );
	}

	/**
	 * Saves the Funnels settings.
	 *
	 * @return void
	 */
	public static function settings() {
		self::check( 'settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, only administrators can change these settings.', 'aluleth-funnels' ), 403 );
		}
		$base = sanitize_title( self::text( 'base' ) );
		update_option( 'aluleth_funnels_base', '' !== $base ? $base : 'go', true );
		update_option( 'aluleth_funnels_skip_editors', 1 === self::int( 'skip_editors' ) ? '1' : '0', false );
		$posted = array_map( 'absint', array_filter( self::posted_list( 'store_checkout' ), 'is_scalar' ) );
		$stores = array();
		foreach ( Stores::all() as $key => $class ) {
			$sid = isset( $posted[ $key ] ) ? $posted[ $key ] : Checkout::store_step_id( $key );
			if ( $sid && isset( Checkout::store_choices( $key )[ $sid ] ) ) {
				$stores[ $key ] = $sid;
			}
		}
		update_option( 'aluleth_funnels_store_checkout', $stores, true );
		$raw  = map_deep( self::posted_list( 'tracking' ), 'sanitize_text_field' );
		$bad  = false;
		$keep = array();
		foreach ( array( 'meta', 'ga4', 'ads', 'tiktok' ) as $kind ) {
			$given         = isset( $raw[ $kind ] ) ? trim( (string) $raw[ $kind ] ) : '';
			$keep[ $kind ] = Tracking::id( $kind, $given );
			$bad           = $bad || ( '' !== $given && '' === $keep[ $kind ] );
		}
		foreach ( array( 'meta_base', 'google_base', 'tiktok_base' ) as $key ) {
			$keep[ $key ] = isset( $raw[ $key ] ) && 'site' === $raw[ $key ] ? 'site' : 'load';
		}
		$keep['open'] = ! empty( $raw['open'] );
		$keep['team'] = ! empty( $raw['team'] );
		update_option( Tracking::OPTION, $keep, true );
		/**
		 * The tracking settings were saved (Aluleth Funnels Pro saves its own fields; the nonce and the right were checked).
		 */
		do_action( 'aluleth_funnels_tracking_saved' );
		self::go(
			Admin::url(
				array(
					'view'                  => 'settings',
					$bad ? 'error' : 'done' => $bad ? 'alfn_tracking_id' : 'settings',
				)
			) . '#alfn-tracking'
		);
	}

	/**
	 * A funnel's own pixels (or none).
	 *
	 * @return void
	 */
	public static function tracking() {
		self::check( 'tracking' );
		$id     = self::int( 'funnel' );
		$funnel = Funnels::get( $id );
		if ( ! $funnel || ! current_user_can( 'edit_post', $funnel['id'] ) ) {
			self::go( Admin::url( array( 'error' => 'alfn_funnel' ) ) );
		}
		$raw  = map_deep( self::posted_list( 'tr' ), 'sanitize_text_field' );
		$pick = static function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && in_array( $raw[ $key ], array( 'site', 'own', 'off' ), true ) ? (string) $raw[ $key ] : 'site';
		};
		$keep = array(
			'mode'      => isset( $raw['mode'] ) && in_array( $raw['mode'], array( 'site', 'own', 'none' ), true ) ? (string) $raw['mode'] : 'site',
			'meta'      => $pick( 'meta' ),
			'meta_id'   => Tracking::id( 'meta', isset( $raw['meta_id'] ) ? $raw['meta_id'] : '' ),
			'google'    => $pick( 'google' ),
			'ga4'       => Tracking::id( 'ga4', isset( $raw['ga4'] ) ? $raw['ga4'] : '' ),
			'ads'       => Tracking::id( 'ads', isset( $raw['ads'] ) ? $raw['ads'] : '' ),
			'tiktok'    => $pick( 'tiktok' ),
			'tiktok_id' => Tracking::id( 'tiktok', isset( $raw['tiktok_id'] ) ? $raw['tiktok_id'] : '' ),
		);
		$bad  = false;
		foreach ( array(
			'meta_id'   => 'meta',
			'ga4'       => 'ga4',
			'ads'       => 'ads',
			'tiktok_id' => 'tiktok',
		) as $field => $kind ) {
			$bad = $bad || ( isset( $raw[ $field ] ) && '' !== trim( (string) $raw[ $field ] ) && '' === $keep[ $field ] );
		}
		update_post_meta( $funnel['id'], Tracking::META, $keep );
		self::go( Admin::funnel_url( $funnel['id'], $bad ? array( 'error' => 'alfn_tracking_id' ) : array( 'done' => 'tracking' ) ) );
	}
}
