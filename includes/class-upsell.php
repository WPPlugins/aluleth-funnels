<?php
/**
 * One-click upsells: an offer shown after payment, charged with the payment
 * method the buyer just used, without asking for it again.
 *
 * The buyer reaches an upsell step from the step that took the payment, with
 * the reference of that order in the address (FluentCart: trx_hash;
 * WooCommerce: order and key). The store finds the order, says whether it can
 * be charged again in one click, and makes a separate order for the offer.
 * When it can not be charged, the step is skipped (and counted as skipped).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Upsell.
 */
final class Upsell {

	/**
	 * Hours after payment during which the offer can still be answered.
	 */
	const HOURS = 2;

	/**
	 * Cookie that ties offers to the browser that paid.
	 */
	const COOKIE = 'alfn_offer';

	/**
	 * Order the current visit answers (set by route()).
	 *
	 * @var array|null
	 */
	private static $paid = null;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_post_nopriv_aluleth_funnels_offer', array( __CLASS__, 'answer' ) );
		add_action( 'admin_post_aluleth_funnels_offer', array( __CLASS__, 'answer' ) );
	}

	/**
	 * Step types that are one-click offers.
	 *
	 * @return string[]
	 */
	public static function types() {
		return (array) apply_filters( 'aluleth_funnels_offer_types', array( 'upsell' ) );
	}

	/**
	 * Whether a step is a one-click offer.
	 *
	 * @param array|null $step Step.
	 * @return bool
	 */
	public static function is_offer( $step ) {
		return is_array( $step ) && in_array( $step['type'], self::types(), true );
	}

	/**
	 * Most one-click offers in one funnel.
	 *
	 * @return int
	 */
	public static function limit() {
		return max( 1, (int) apply_filters( 'aluleth_funnels_offer_limit', 10 ) );
	}

	/**
	 * Whether offers can send each answer to its own step.
	 *
	 * @return bool
	 */
	public static function routes_on() {
		/**
		 * Whether the buyers who say no, or can not be charged, can go to their own step.
		 *
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'aluleth_funnels_offer_routes', true );
	}

	/**
	 * Step after an offer for an answer (yes, no, failed, or '' when the
	 * offer was not answered on this visit).
	 *
	 * @param array  $step   Offer step.
	 * @param string $answer Answer.
	 * @param array  $paid   Order ('' none).
	 * @return int
	 */
	public static function next_for( array $step, $answer, $paid = null ) {
		$next = Funnels::next( $step['id'] );
		if ( self::routes_on() && in_array( $answer, Funnels::answers(), true ) ) {
			$funnel = Funnels::get( $step['funnel'] );
			$base   = Funnels::base_id( $step );
			if ( $funnel && isset( $funnel['routes'][ $base ][ $answer ] ) ) {
				$next = (int) $funnel['routes'][ $base ][ $answer ];
			}
		}
		/**
		 * Step the buyer goes to after an offer.
		 *
		 * @param int        $next   Step id (0: none).
		 * @param array      $step   Offer step.
		 * @param string     $answer yes, no, failed or ''.
		 * @param array|null $paid   Order.
		 */
		return (int) apply_filters( 'aluleth_funnels_offer_next', $next, $step, (string) $answer, is_array( $paid ) ? $paid : null );
	}

	/**
	 * Whether another one-click offer can come after a step (the payment
	 * method is then kept for it).
	 *
	 * @param int         $step_id Step id.
	 * @param string|null $answer  yes, no or failed: only the way of that
	 *                             answer counts (null: every way).
	 * @return bool
	 */
	public static function more_after( $step_id, $answer = null ) {
		$step   = Funnels::step( $step_id );
		$funnel = $step ? Funnels::get( $step['funnel'] ) : null;
		if ( ! $funnel ) {
			return false;
		}
		$todo = array();
		if ( null !== $answer && self::is_offer( $step ) ) {
			$todo[] = self::next_for( $step, (string) $answer );
		} elseif ( isset( $funnel['edges'][ Funnels::base_id( $step ) ] ) ) {
			$todo[] = (int) $funnel['edges'][ Funnels::base_id( $step ) ];
		}
		if ( null === $answer && self::routes_on() ) {
			foreach ( isset( $funnel['routes'][ Funnels::base_id( $step ) ] ) ? $funnel['routes'][ Funnels::base_id( $step ) ] : array() as $to ) {
				$todo[] = (int) $to;
			}
		}
		$seen = array(
			$step['id']               => true,
			Funnels::base_id( $step ) => true,
		);
		while ( $todo ) {
			$at = array_pop( $todo );
			if ( isset( $seen[ $at ] ) ) {
				continue;
			}
			$seen[ $at ] = true;
			$other       = Funnels::step( $at );
			if ( self::is_offer( $other ) ) {
				return true;
			}
			if ( isset( $funnel['edges'][ $at ] ) ) {
				$todo[] = (int) $funnel['edges'][ $at ];
			}
		}
		return false;
	}

	/**
	 * Price settings of an offer, cleaned.
	 *
	 * @param mixed $raw Saved or posted settings.
	 * @return array{mode: string, value: int}
	 */
	public static function offer( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$mode = isset( $raw['mode'] ) && in_array( $raw['mode'], array( 'none', 'percent', 'amount', 'fixed' ), true ) ? (string) $raw['mode'] : 'none';
		$val  = isset( $raw['value'] ) ? max( 0, (int) $raw['value'] ) : 0;
		if ( 'percent' === $mode ) {
			$val = min( 100, $val );
		}
		return array(
			'mode'  => $mode,
			'value' => $val,
		);
	}

	/**
	 * Price of the offer in cents.
	 *
	 * @param int   $regular Regular price in cents.
	 * @param array $offer   Offer settings.
	 * @return int
	 */
	public static function price( $regular, array $offer ) {
		return Checkout::bump_price( $regular, $offer );
	}

	/**
	 * Whether the step after a step is a one-click offer (in a live funnel):
	 * the checkout then asks the payment method to be kept for it.
	 *
	 * @param array $step Step that takes the payment.
	 * @return bool
	 */
	public static function follows( array $step ) {
		$next = Funnels::step( Funnels::next( $step['id'] ) );
		return $next && self::ahead( $next, 0 ) && Funnels::is_live( $step['funnel'] );
	}

	/**
	 * Whether a step is an offer, or a step without a page (a condition)
	 * that can lead to one.
	 *
	 * @param array $step  Step.
	 * @param int   $depth Steps without a page walked so far.
	 * @return bool
	 */
	private static function ahead( array $step, $depth ) {
		if ( self::is_offer( $step ) ) {
			return true;
		}
		if ( $depth >= 6 || Funnels::has_page( $step ) ) {
			return false;
		}
		foreach ( Funnels::targets( $step['id'] ) as $to ) {
			$next = Funnels::step( $to );
			if ( $next && self::ahead( $next, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The store of a step's funnel (its class), or null when it is not active.
	 *
	 * @param array $step Step.
	 * @return string|null
	 */
	private static function store( array $step ) {
		$key   = Front::store_of( $step );
		$class = '' !== $key ? Stores::get( $key ) : '';
		return '' !== $class && $class::active() && method_exists( $class, 'offer_parent' ) ? $class : null;
	}

	/**
	 * Order the current visit answers (on an offer step), or null.
	 *
	 * @return array|null
	 */
	public static function current() {
		return self::$paid;
	}

	/**
	 * Signature of an answer: it proves the form came from the offer page of this order.
	 *
	 * @param array $paid Order.
	 * @param int   $step   Step id.
	 * @return string
	 */
	public static function sign( array $paid, $step ) {
		return hash_hmac( 'sha256', 'offer|' . $paid['store'] . '|' . $paid['id'] . '|' . (int) $step . '|' . wp_json_encode( $paid['ref'] ), wp_salt( 'nonce' ) );
	}

	/**
	 * Where the buyer goes after an offer (with the order reference, so the
	 * thank-you page can show it).
	 *
	 * @param array      $step   Offer step.
	 * @param array|null $paid   Order.
	 * @param array      $extra  More query arguments.
	 * @param string     $answer yes, no, failed or '' (see next_for()).
	 * @return string
	 */
	public static function next_url( array $step, $paid, array $extra = array(), $answer = '' ) {
		$next = self::next_for( $step, $answer, $paid );
		$args = array_merge( $paid ? $paid['ref'] : array(), $extra );
		return $next ? Funnels::url( $next, $args ) : home_url( '/' );
	}

	/**
	 * The order reference of the address, cleaned, to pass on to the next step.
	 *
	 * @param array $src Query or posted values.
	 * @return array<string, string|int>
	 */
	public static function passthrough( array $src ) {
		$out = array(
			'trx_hash' => isset( $src['trx_hash'] ) && is_string( $src['trx_hash'] ) ? sanitize_key( $src['trx_hash'] ) : '',
			'order'    => isset( $src['order'] ) && is_scalar( $src['order'] ) ? absint( $src['order'] ) : 0,
			'key'      => isset( $src['key'] ) && is_string( $src['key'] ) ? sanitize_text_field( $src['key'] ) : '',
		);
		return array_filter( $out );
	}

	/**
	 * Visit of an offer step: shown only to a buyer who just paid in this
	 * funnel, with a payment method that can be charged again; otherwise the
	 * buyer goes straight on.
	 *
	 * @param array $step   Step.
	 * @param array $funnel Funnel.
	 * @return void
	 */
	public static function route( array $step, array $funnel ) {
		$store = self::store( $step );
		$paid  = $store ? $store::offer_parent( $step, wp_unslash( $_GET ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order reference is checked by the store.
		if ( ! $paid ) {
			if ( Front::can_preview() ) {
				return; // The team sees the page; the buttons explain why they do nothing.
			}
			// Not paid yet (bank transfer, cash on delivery…): on to the thank-you page, which still shows the order.
			self::go( self::next_url( $step, null, self::passthrough( wp_unslash( $_GET ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order reference is only passed on.

		}
		// Link previews and robots never answer, nor ask the payment provider anything.
		if ( Stats::is_bot() ) {
			self::go( self::next_url( $step, $paid ) );
		}
		$given = $store::offer_answer( $paid, $step['id'] );
		if ( '' !== $given ) {
			self::go( self::next_url( $step, $paid, array(), self::route_answer( $given ) ) );
		}
		// The offer belongs to the browser that paid: a copied address can not take it.
		if ( ! self::claim( $paid, $step['id'] ) ) {
			self::go( self::next_url( $step, $paid ) );
		}
		/**
		 * Whether this buyer sees the offer (Aluleth Funnels Pro: conditions,
		 * most offers per order). A buyer who does not see it goes on as if
		 * they had said no.
		 *
		 * @param bool  $show   Shown.
		 * @param array $step   Offer step.
		 * @param array $paid   Order.
		 * @param array $funnel Funnel.
		 */
		if ( ! apply_filters( 'aluleth_funnels_offer_show', true, $step, $paid, $funnel ) ) {
			$store::offer_mark( $paid, $step['id'], 'hidden' );
			self::go( self::next_url( $step, $paid, array(), 'no' ) );
		}
		$ready = $store::offer_ready( $paid, $step );
		if ( is_wp_error( $ready ) ) {
			if ( 'alfn_unsure' !== $ready->get_error_code() ) {
				if ( $funnel['live'] && ! Stats::excluded() ) {
					Stats::add( $step['id'], $funnel['id'], 'skipped', 1 );
				}
				$store::offer_mark( $paid, $step['id'], 'skipped', $ready->get_error_message() );
			}
			self::go( self::next_url( $step, $paid, array(), 'failed' ) );
		}
		/**
		 * The buyer sees an offer (Aluleth Funnels Pro counts it).
		 *
		 * @param array $step   Offer step.
		 * @param array $paid   Order.
		 * @param array $funnel Funnel.
		 */
		do_action( 'aluleth_funnels_offer_shown', $step, $paid, $funnel );
		self::$paid = $paid;
	}

	/**
	 * Route of a saved answer.
	 *
	 * @param string $given Saved answer (yes, pending, no, hidden, failed, skipped…).
	 * @return string yes, no or failed.
	 */
	public static function route_answer( $given ) {
		if ( in_array( $given, array( 'no', 'hidden' ), true ) ) {
			return 'no';
		}
		return in_array( $given, array( 'failed', 'skipped' ), true ) ? 'failed' : 'yes';
	}

	/**
	 * Name of the record that ties an offer to a browser.
	 *
	 * @param array $paid Order.
	 * @param int   $step Step id.
	 * @return string
	 */
	private static function claim_key( array $paid, $step ) {
		return 'alfn_oc_' . md5( $paid['store'] . '|' . $paid['id'] . '|' . (int) $step );
	}

	/**
	 * The browser's offer key (a random value in a cookie; '' none).
	 *
	 * @return string
	 */
	private static function browser_key() {
		$key = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return 32 === strlen( $key ) ? $key : '';
	}

	/**
	 * Ties the offer to the first browser that opens it (the buyer's, right
	 * after paying), or says whether this is that browser.
	 *
	 * @param array $paid Order.
	 * @param int   $step Step id.
	 * @return bool
	 */
	public static function claim( array $paid, $step ) {
		$stored  = get_transient( self::claim_key( $paid, $step ) );
		$browser = self::browser_key();
		if ( false !== $stored ) {
			return '' !== $browser && hash_equals( (string) $stored, $browser );
		}
		if ( '' === $browser ) {
			$browser = strtolower( wp_generate_password( 32, false, false ) );
			if ( headers_sent() ) {
				return false;
			}
			setcookie(
				self::COOKIE,
				$browser,
				array(
					'expires'  => 0,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			$_COOKIE[ self::COOKIE ] = $browser;
		}
		set_transient( self::claim_key( $paid, $step ), $browser, self::HOURS * HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Takes a lock for an answer (only one request at a time gets it).
	 *
	 * @param string $name Lock name.
	 * @return bool
	 */
	private static function lock( $name ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- an atomic lock; the options API can not take one.
		$since = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
		if ( null !== $since && (int) $since < time() - 5 * MINUTE_IN_SECONDS ) {
			// Left by a request that stopped: only the request that removes it may take it.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $wpdb->options, $name, (string) $since ) );
		}
		$done = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, $name, (string) time(), 'off' ) );
		// phpcs:enable
		return 1 === (int) $done;
	}

	/**
	 * Gives a lock back.
	 *
	 * @param string $name Lock name.
	 * @return void
	 */
	private static function unlock( $name ) {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Redirects and stops.
	 *
	 * @param string $url Address.
	 * @return void
	 */
	private static function go( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * The buyer answered the offer (yes or no).
	 *
	 * @return void
	 */
	public static function answer() {
		$step_id = isset( $_POST['alfn_step'] ) ? absint( $_POST['alfn_step'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce of this step is checked just below.
		$nonce   = isset( $_POST['_alfn_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_alfn_nonce'] ) ) : '';
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked right after these reads, before anything is done.
		$yes = isset( $_POST['alfn_answer'] ) && 'yes' === $_POST['alfn_answer'];
		$sig = isset( $_POST['alfn_sig'] ) ? sanitize_key( wp_unslash( $_POST['alfn_sig'] ) ) : '';
		$ref = isset( $_POST['alfn_ref'] ) && is_array( $_POST['alfn_ref'] ) ? wp_unslash( $_POST['alfn_ref'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read by the store, which sanitizes each value.
		// phpcs:enable
		if ( ! $step_id || ! wp_verify_nonce( $nonce, 'aluleth_funnels_offer_' . $step_id ) ) {
			// An old page or a request from elsewhere: back to the offer, nothing is charged.
			self::go( $step_id ? Funnels::url( $step_id, self::passthrough( $ref ) ) : home_url( '/' ) );
		}
		// The answer is also signed with the order reference (sign()) and tied to the browser (claim()).
		$step   = Funnels::step( $step_id );
		$funnel = $step ? Funnels::get( $step['funnel'] ) : null;
		if ( ! $step || ! $funnel || ! self::is_offer( $step ) || ( ! $funnel['live'] && ! Front::can_preview() ) ) {
			self::go( home_url( '/' ) );
		}
		$store = self::store( $step );
		$paid  = $store ? $store::offer_parent( $step, $ref ) : null;
		if ( ! $paid || ! hash_equals( self::sign( $paid, $step['id'] ), $sig ) || false === get_transient( self::claim_key( $paid, $step['id'] ) ) || ! self::claim( $paid, $step['id'] ) ) {
			self::go( self::next_url( $step, $paid, $paid ? array() : self::passthrough( $ref ) ) );
		}
		// One answer per order and offer: a second click (or a second tab) does nothing more.
		$lock = 'alfn_offer_lock_' . md5( $paid['store'] . '|' . $paid['id'] . '|' . $step['id'] );
		if ( ! self::lock( $lock ) ) {
			// A second click while the first is at work: back to the offer, which then
			// sends the buyer on the way of the answer saved.
			self::go( Funnels::url( $step['id'], $paid['ref'] ) );
		}
		$extra    = array();
		$answer   = '';
		$charging = false;
		try {
			$given = $store::offer_answer( $paid, $step['id'] );
			if ( '' === $given ) {
				if ( ! $yes ) {
					$store::offer_mark( $paid, $step['id'], 'no' );
					$answer = 'no';
				} else {
					$check = method_exists( $store, 'offer_confirm' ) ? $store::offer_confirm( $paid, $step ) : true;
					if ( is_wp_error( $check ) && 'alfn_back' === $check->get_error_code() ) {
						// Something to tick first (a download's withdrawal box): back to the offer, nothing is charged.
						self::unlock( $lock );
						self::go( Funnels::url( $step['id'], array_merge( $paid['ref'], array( 'alfn_need' => sanitize_key( (string) $check->get_error_message() ) ) ) ) );
					}
					$charging = true;
					$done     = $store::offer_charge( $paid, $step );
					$answer   = 'yes';
					if ( is_wp_error( $done ) ) {
						$extra['alfn_offer'] = 'failed';
						$answer              = 'failed';
					} elseif ( 'pending' === $done ) {
						$extra['alfn_offer'] = 'pending';
					}
				}
			} else {
				$answer = self::route_answer( $given );
			}
		} catch ( \Throwable $e ) {
			if ( $charging ) {
				// What happened to the payment is checked again later (see the store's offer check).
				$extra['alfn_offer'] = 'pending';
				$answer              = 'yes';
			} else {
				// The buyer said no (or had answered already): never the "yes" way.
				$answer = $yes ? 'yes' : 'no';
				if ( $yes ) {
					$extra['alfn_offer'] = 'pending';
				}
			}
		}
		self::unlock( $lock );
		self::go( self::next_url( $step, $paid, $extra, $answer ) );
	}

	/**
	 * What the offer block shows: product, prices, payment method.
	 *
	 * @param array $step Offer step.
	 * @return array|null name, regular, price, total (texts), method.
	 */
	public static function view( array $step ) {
		$key   = Front::store_of( $step );
		$store = '' !== $key ? Stores::get( $key ) : '';
		if ( '' === $store || ! $store::active() || ! $step['products'] ) {
			return null;
		}
		$product = $store::product( $step['products'][0]['id'] );
		if ( ! $product ) {
			return null;
		}
		$method = self::$paid ? (string) self::$paid['method_label'] : '';
		// For the buyer who just paid: the prices as the store works them out for that order
		// (its tax address and tax exemption), the same amounts as the offer's order and payment.
		$prices = self::$paid && method_exists( $store, 'offer_prices' ) ? $store::offer_prices( self::$paid, $step ) : null;
		if ( $prices ) {
			$total = '';
			if ( $prices['tax'] > 0 && $prices['incl'] ) {
				/* translators: 1: tax name (VAT, Tax), 2: tax amount. */
				$total = sprintf( __( '%1$s included: %2$s.', 'aluleth-funnels' ), $prices['tax_label'], $store::money( $prices['tax'] ) );
			} elseif ( $prices['tax'] > 0 ) {
				/* translators: 1: amount charged, 2: tax name (VAT, Tax), 3: tax amount. */
				$total = sprintf( __( 'Total charged: %1$s (%2$s: %3$s).', 'aluleth-funnels' ), $store::money( $prices['total'] ), $prices['tax_label'], $store::money( $prices['tax'] ) );
			}
			if ( ! empty( $prices['delivery'] ) ) {
				/* translators: 1: amount charged, 2: delivery and fees. */
				$total = sprintf( __( 'Total charged: %1$s, with %2$s of delivery and fees.', 'aluleth-funnels' ), $store::money( $prices['total'] ), $store::money( $prices['delivery'] ) ) . ( $prices['tax'] > 0 && $prices['incl'] ? ' ' . $total : '' );
			}
			return array(
				'name'    => $product['label'],
				'regular' => $prices['price'] < $prices['regular'] ? $store::money( $prices['regular'] ) : '',
				'price'   => $store::money( $prices['price'] ) . ( $prices['tax'] > 0 && ! $prices['incl'] ? ' ' . $prices['ex_label'] : '' ),
				'total'   => $total,
				'method'  => $method,
			);
		}
		$offer = self::offer( isset( $step['offer'] ) ? $step['offer'] : array() );
		$price = self::price( $product['price'], $offer );
		return array(
			'name'    => $product['label'],
			'regular' => $price < $product['price'] ? $store::money( $product['price'] ) : '',
			'price'   => $store::money( $price ) . ( empty( $product['note'] ) ? '' : ' ' . $product['note'] ),
			'total'   => '',
			'method'  => $method,
		);
	}

	/**
	 * Why an offer step can not work, for the canvas ('' when it can).
	 *
	 * @param array $step   Offer step.
	 * @param array $funnel Funnel.
	 * @return string
	 */
	public static function problem( array $step, array $funnel ) {
		$store = Stores::get( $funnel['store'] );
		if ( ! $step['products'] ) {
			/* translators: %s: step name. */
			return sprintf( __( 'Choose the product offered in “%s” first.', 'aluleth-funnels' ), $step['title'] );
		}
		$product = $store::active() ? $store::product( $step['products'][0]['id'] ) : null;
		if ( $product && self::price( $product['price'], $step['offer'] ) < 1 ) {
			/* translators: %s: step name. */
			return sprintf( __( 'The price of the offer in “%s” is 0: choose a price above 0.', 'aluleth-funnels' ), $step['title'] );
		}
		if ( ! Funnels::next( $step['id'] ) ) {
			/* translators: %s: step name. */
			return sprintf( __( 'Join “%s” to the page buyers see after the offer (usually the thank-you page).', 'aluleth-funnels' ), $step['title'] );
		}
		$funnel_data = Funnels::get( $step['funnel'] );
		$paid        = $funnel_data && self::after_checkout( $funnel_data, $step['id'] );
		if ( ! $paid ) {
			/* translators: %s: step name. */
			return sprintf( __( '“%s” must come right after a checkout, or after offers or conditions that come after one: the offer is charged to the payment just made.', 'aluleth-funnels' ), $step['title'] );
		}
		if ( ! $store::active() ) {
			return '';
		}
		$ok = false;
		foreach ( method_exists( $store, 'offer_methods' ) ? $store::offer_methods() : array() as $method ) {
			$ok = $ok || $method['ok'];
		}
		if ( ! method_exists( $store, 'offer_parent' ) || ! $ok ) {
			/* translators: %s: store name. */
			return sprintf( __( 'None of your %s payment methods can charge a one-click offer yet (see Funnels › Settings). Remove the offer step to go live.', 'aluleth-funnels' ), $store::label() );
		}
		return '';
	}

	/**
	 * Whether a checkout leads to an offer, straight or through other offers.
	 *
	 * @param array $funnel Funnel.
	 * @param int   $id     Offer step id.
	 * @return bool
	 */
	private static function after_checkout( array $funnel, $id ) {
		$todo = Funnels::sources( $funnel, $id );
		$seen = array( (int) $id => true );
		while ( $todo ) {
			$at = (int) array_pop( $todo );
			if ( isset( $seen[ $at ] ) ) {
				continue;
			}
			$seen[ $at ] = true;
			$prev        = Funnels::step( $at );
			if ( ! $prev ) {
				continue;
			}
			if ( 'checkout' === $prev['type'] ) {
				return true;
			}
			if ( self::is_offer( $prev ) || ! Funnels::has_page( $prev ) ) {
				// Through offers, and through steps without a page (conditions).
				$todo = array_merge( $todo, Funnels::sources( $funnel, $at ) );
			}
		}
		return false;
	}

	/**
	 * Payment methods and whether they can be charged in one click, per store,
	 * for the settings screen.
	 *
	 * @return array<string, array<int, array{label: string, ok: bool, text: string}>>
	 */
	public static function methods() {
		$out = array();
		foreach ( Stores::all() as $key => $class ) {
			if ( $class::active() && method_exists( $class, 'offer_methods' ) ) {
				$out[ $key ] = $class::offer_methods();
			}
		}
		return $out;
	}
}
