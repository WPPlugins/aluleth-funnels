<?php
/**
 * One-click offers in Aluleth Commerce funnels.
 *
 * When the step after a checkout is an offer, the checkout asks Aluleth Commerce to keep the
 * buyer's card with the payment provider (Stripe: the card is saved for this one order; the
 * checkout says so). The offer is then a separate Aluleth Commerce order, made from a cart the
 * server fills with the buyer's details, and charged to that card with no payment page. Once
 * no other offer can follow, the provider forgets the card.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Commerce_Upsell.
 */
final class Commerce_Upsell {

	/**
	 * Cart line meta: the offer step the line is priced for.
	 */
	const LINE = '_alfn_offer';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'alc_payment_keep_method', array( __CLASS__, 'keep' ), 10, 3 );
		add_filter( 'alc_cart_line', array( __CLASS__, 'price_line' ), 30, 3 );
		add_action( 'alc_order_created', array( __CLASS__, 'created' ), 5 );
		add_action( 'alc_order_paid', array( __CLASS__, 'confirmed' ), 25 );
		add_action( 'alc_checkout_after_summary', array( __CLASS__, 'print_keep_note' ), 5 );
		add_action( 'aluleth_funnels_offer_check', array( __CLASS__, 'check' ), 10, 2 );
		add_filter( 'aluleth_funnels_offer_fields', array( __CLASS__, 'fields' ), 10, 3 );
		add_filter( 'aluleth_funnels_offer_fields', array( __CLASS__, 'notes' ), 5, 3 );
		add_filter( 'alc_cart_quiet', array( __CLASS__, 'quiet' ), 10, 2 );
	}

	/**
	 * Offer carts stay out of the cart events other plugins follow (no "cart left behind" e-mail).
	 *
	 * @param bool $quiet   Quiet.
	 * @param int  $cart_id Cart.
	 * @return bool
	 */
	public static function quiet( $quiet, $cart_id ) {
		return $quiet || self::cart_of( (int) $cart_id ) > 0;
	}

	/**
	 * Whether this Aluleth Commerce can charge a kept card (0.3.20 and newer).
	 *
	 * @return bool
	 */
	public static function supported() {
		return function_exists( 'alc_place_with_saved' ) && function_exists( 'alc_charge_saved' ) && function_exists( 'alc_saved_payment_of' );
	}

	/**
	 * Payment methods that can charge an offer in one click (gateway id => label).
	 *
	 * @return array<string, string>
	 */
	public static function chargers() {
		$out = array();
		if ( self::supported() ) {
			foreach ( \ALC_Gateways::all() as $gateway ) {
				if ( $gateway->enabled() && method_exists( $gateway, 'charge_saved' ) ) {
					$out[ $gateway->id() ] = wp_strip_all_tags( (string) $gateway->title() );
				}
			}
		}
		return $out;
	}

	/**
	 * The funnel checkout step an order (or a cart about to be ordered) comes from, when an offer follows it.
	 *
	 * @param array $order Order.
	 * @return array|null Step.
	 */
	private static function checkout_with_offer( array $order ) {
		$step_id = ! empty( $order['id'] ) ? (int) alc_get_order_meta( (int) $order['id'], '_aluleth_funnel_step' ) : 0;
		if ( ! $step_id && ! empty( $order['cart_id'] ) ) {
			$step_id = Store_Commerce::cart_step( (int) $order['cart_id'] );
		}
		$step = $step_id ? Funnels::step( $step_id ) : null;
		if ( ! $step || 'checkout' !== $step['type'] || ! Upsell::follows( $step ) || ! Funnels::is_live( $step['funnel'] ) ) {
			return null;
		}
		// Same rule as the order's funnel step: a shop cart counts only while the step is the store checkout.
		if ( ! empty( $order['cart_id'] ) && get_transient( 'alfn_alcs_' . (int) $order['cart_id'] ) && ! Checkout::is_store_step( $step ) ) {
			return null;
		}
		return $step;
	}

	/**
	 * The checkout asks the payment provider to keep the card when an offer follows it.
	 *
	 * @param bool   $keep    Keep it.
	 * @param array  $order   Order.
	 * @param string $gateway Gateway id.
	 * @return bool
	 */
	public static function keep( $keep, $order, $gateway ) {
		if ( $keep || ! is_array( $order ) || ! isset( self::chargers()[ (string) $gateway ] ) ) {
			return $keep;
		}
		try {
			return null !== self::checkout_with_offer( $order );
		} catch ( \Throwable $e ) {
			return $keep;
		}
	}

	/**
	 * The checkout tells the buyer that the card is kept for the offer on the next page.
	 *
	 * @return void
	 */
	public static function print_keep_note() {
		$step = Front::step();
		if ( ! $step || 'checkout' !== $step['type'] || Store_Commerce::KEY !== Front::store_of( $step ) || ! Upsell::follows( $step ) || ! self::chargers() ) {
			return;
		}
		echo '<p class="alfn-keep-note">' . esc_html__( 'If you pay online (card, Apple Pay, Google Pay…), your payment method is kept for this order only, so you can add the offer on the next page in one click. It is forgotten after that page, and a few hours later at the latest.', 'aluleth-funnels' ) . '</p>';
	}

	/**
	 * The order an offer page answers, from its address (alc_order and alc_key).
	 *
	 * @param array $step Offer step.
	 * @param array $src  Query or posted reference.
	 * @return array|null id, store, ref, method, method_label, order.
	 */
	public static function parent( array $step, array $src ) {
		$id  = isset( $src['alc_order'] ) && is_scalar( $src['alc_order'] ) ? absint( $src['alc_order'] ) : 0;
		$key = isset( $src['alc_key'] ) && is_scalar( $src['alc_key'] ) ? sanitize_text_field( (string) $src['alc_key'] ) : '';
		if ( ! $id || '' === $key ) {
			return null;
		}
		try {
			$order = \ALC_Orders::get_with_key( $id, $key );
			if ( ! $order ) {
				return null;
			}
			$from = Funnels::step( Store_Commerce::order_step( (int) $order['id'] ) );
			if ( ! $from || (int) $from['funnel'] !== (int) $step['funnel'] || 'checkout' !== $from['type'] ) {
				return null;
			}
			if ( time() - (int) strtotime( (string) $order['created_at'] . ' UTC' ) > Upsell::HOURS * HOUR_IN_SECONDS ) {
				return null;
			}
			$order = self::sync( $order );
			if ( ! in_array( $order['status'], \ALC_Orders::PAID_STATES, true ) ) {
				return null;
			}
			$chargers = self::chargers();
			$method   = (string) $order['gateway'];
			return array(
				'id'           => (int) $order['id'],
				'store'        => Store_Commerce::KEY,
				'ref'          => array(
					'alc_order' => (int) $order['id'],
					'alc_key'   => $key,
				),
				'method'       => $method,
				'method_label' => isset( $chargers[ $method ] ) ? $chargers[ $method ] : $method,
				'order'        => $order,
			);
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * A card payment the provider confirmed but whose confirmation has not reached the shop yet
	 * (the buyer comes back before the webhook): read at the provider, as the thank-you page does.
	 *
	 * @param array $order Order.
	 * @return array Order, as it is now.
	 */
	private static function sync( array $order ) {
		if ( 'pending_payment' !== $order['status'] ) {
			return $order;
		}
		$p = \ALC_Payments::open_of( (int) $order['id'] );
		$g = $p ? \ALC_Gateways::get( $p['gateway'] ) : null;
		if ( $g && ! empty( $p['gateway_ref'] ) && method_exists( $g, 'fetch_payment' ) ) {
			$state = $g->fetch_payment( (string) $p['gateway_ref'] );
			if ( ! is_wp_error( $state ) && 'succeeded' === $state['status'] ) {
				\ALC_Payments::succeeded( $p, $state['amount'], $state['currency'], $state['details'] );
			}
		}
		$now = \ALC_Orders::get( (int) $order['id'] );
		return $now ? $now : $order;
	}

	/**
	 * Saved answer of an offer.
	 *
	 * @param array $paid Order.
	 * @param int   $step Step id.
	 * @return array{answer: string, detail: string, order: int, cart: int}
	 */
	private static function state( array $paid, $step ) {
		$value = alc_get_order_meta( (int) $paid['id'], '_aluleth_offer_' . (int) $step );
		return array(
			'answer' => is_array( $value ) && isset( $value['answer'] ) ? (string) $value['answer'] : '',
			'detail' => is_array( $value ) && isset( $value['detail'] ) ? (string) $value['detail'] : '',
			'order'  => is_array( $value ) && isset( $value['order'] ) ? (int) $value['order'] : 0,
			'cart'   => is_array( $value ) && isset( $value['cart'] ) ? (int) $value['cart'] : 0,
		);
	}

	/**
	 * The answer already given to an offer ('' none yet).
	 *
	 * @param array $paid Order.
	 * @param int   $step Step id.
	 * @return string
	 */
	public static function answer( array $paid, $step ) {
		return self::state( $paid, $step )['answer'];
	}

	/**
	 * Records the answer to an offer (no, skipped, hidden, charging, pending, yes, failed), with a
	 * line in the order's history.
	 *
	 * @param array  $paid     Order.
	 * @param int    $step     Step id.
	 * @param string $answer   Answer.
	 * @param string $detail   Detail.
	 * @param int    $order_id Offer order (0: none or the same as before).
	 * @param int    $cart_id  Offer cart (0: the same as before).
	 * @return void
	 */
	public static function mark( array $paid, $step, $answer, $detail = '', $order_id = 0, $cart_id = 0 ) {
		$before = self::state( $paid, $step );
		if ( $before['answer'] === $answer && 'yes' === $answer ) {
			return;
		}
		alc_update_order_meta(
			(int) $paid['id'],
			'_aluleth_offer_' . (int) $step,
			array(
				'answer' => (string) $answer,
				'detail' => Text::cut( (string) $detail, 300 ),
				'order'  => $order_id ? (int) $order_id : $before['order'],
				'cart'   => $cart_id ? (int) $cart_id : $before['cart'],
				'at'     => time(),
			)
		);
		$way = in_array( $before['answer'], array( 'pending', 'charging' ), true ) ? 'yes' : Upsell::route_answer( $answer );
		if ( in_array( $answer, array( 'yes', 'no', 'failed', 'skipped', 'hidden' ), true ) && ! Upsell::more_after( (int) $step, $way ) ) {
			// No other offer can follow: the provider forgets the card.
			alc_forget_saved( (int) $paid['id'] );
		}
		Orders::answer( Store_Commerce::KEY, (int) $paid['id'], (int) $step, (string) $answer );
		$texts = array(
			/* translators: %s: step name. */
			'yes'     => __( 'Funnel offer “%s” accepted in one click.', 'aluleth-funnels' ),
			/* translators: %s: step name. */
			'no'      => __( 'Funnel offer “%s” declined.', 'aluleth-funnels' ),
			/* translators: %s: step name. */
			'pending' => __( 'Funnel offer “%s” accepted; waiting for the payment provider to confirm the payment.', 'aluleth-funnels' ),
			/* translators: %s: step name. */
			'failed'  => __( 'Funnel offer “%s” accepted, but the payment did not go through.', 'aluleth-funnels' ),
			/* translators: %s: step name. */
			'skipped' => __( 'Funnel offer “%s” not shown: this payment can not be charged again in one click.', 'aluleth-funnels' ),
		);
		if ( isset( $texts[ $answer ] ) && class_exists( '\ALC_Events' ) ) {
			\ALC_Events::log(
				'order',
				(int) $paid['id'],
				'funnel_offer',
				array(
					'note'   => sprintf( $texts[ $answer ], get_the_title( (int) $step ) ) . ( '' !== $detail && in_array( $answer, array( 'failed', 'skipped' ), true ) ? ' ' . $detail : '' ),
					'answer' => (string) $answer,
				)
			);
		}
	}

	/**
	 * The offered variation, or null.
	 *
	 * @param array $step Offer step.
	 * @return array|null From Store_Commerce::variation().
	 */
	private static function offered( array $step ) {
		return $step['products'] ? Store_Commerce::variation( $step['products'][0]['id'] ) : null;
	}

	/**
	 * Offer price of one unit (minor units, as the store enters prices).
	 *
	 * @param array $step Offer step.
	 * @return int
	 */
	public static function offer_price( array $step ) {
		$found = self::offered( $step );
		return $found ? Upsell::price( (int) $found['price'], Upsell::offer( isset( $step['offer'] ) ? $step['offer'] : array() ) ) : 0;
	}

	/**
	 * Whether the offer can be charged in one click (true) or why not (alfn_unsure: can not tell now).
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return true|\WP_Error
	 */
	public static function ready( array $paid, array $step ) {
		$chargers = self::chargers();
		if ( ! isset( $chargers[ $paid['method'] ] ) ) {
			$label = Store_Commerce::order_method( (int) $paid['id'] );
			/* translators: %s: payment method. */
			return new \WP_Error( 'alfn_method', sprintf( __( '%s can not charge an offer in one click.', 'aluleth-funnels' ), $label ? $label[1] : $paid['method'] ) );
		}
		$found = self::offered( $step );
		if ( ! $found || ! Store_Commerce::in_stock( $found ) ) {
			return new \WP_Error( 'alfn_product', __( 'The offered product is not for sale.', 'aluleth-funnels' ) );
		}
		if ( ! self::sellable_found( $found ) ) {
			return new \WP_Error( 'alfn_product', __( 'Subscriptions and licences sold by subscription can not be offered in one click yet.', 'aluleth-funnels' ) );
		}
		if ( self::offer_price( $step ) < 1 ) {
			return new \WP_Error( 'alfn_free', __( 'The offer price is 0.', 'aluleth-funnels' ) );
		}
		$cart = self::cart( $paid, $step );
		if ( is_wp_error( $cart ) || ! $cart ) {
			return new \WP_Error( 'alfn_cart', is_wp_error( $cart ) ? $cart->get_error_message() : __( 'The order for the offer could not be made.', 'aluleth-funnels' ) );
		}
		// The store's own checks, as the click would meet them: shown only when the click can work.
		$totals = self::totals( $cart );
		$check  = \ALC_Checkout::validate( $cart, $totals, array_merge( self::args( $paid, $step ), array( 'waiver' => true ) ) );
		if ( is_wp_error( $check ) ) {
			return new \WP_Error( 'alfn_store', $check->get_error_message() );
		}
		if ( ! isset( \ALC_Gateways::available( $totals, $cart )[ $paid['method'] ] ) ) {
			return new \WP_Error( 'alfn_method', __( 'The payment method can not take this amount.', 'aluleth-funnels' ) );
		}
		$from = alc_saved_payment_of( (int) $paid['id'] );
		if ( ! $from ) {
			return new \WP_Error( 'alfn_vault', __( 'The card of this order was not kept (paid another way, or the store could not keep it).', 'aluleth-funnels' ) );
		}
		$gateway = \ALC_Gateways::get( $from['gateway'] );
		$saved   = $gateway && method_exists( $gateway, 'saved_method' ) ? $gateway->saved_method( $from ) : true;
		if ( is_wp_error( $saved ) ) {
			return 'alc_unsure' === $saved->get_error_code() ? new \WP_Error( 'alfn_unsure', $saved->get_error_message() ) : new \WP_Error( 'alfn_vault', $saved->get_error_message() );
		}
		return true;
	}

	/**
	 * Whether a found variation can be sold in one click (not a subscription).
	 *
	 * @param array $found From Store_Commerce::variation().
	 * @return bool
	 */
	private static function sellable_found( array $found ) {
		if ( ! class_exists( '\ALCP_Subscription_Plans' ) || ! method_exists( '\ALCP_Subscription_Plans', 'get' ) ) {
			return true;
		}
		$plan = \ALCP_Subscription_Plans::get( (int) $found['product']['id'], (int) $found['variation']['id'] );
		return ! ( is_array( $plan ) && isset( $plan['mode'] ) && 'always' === $plan['mode'] );
	}

	/**
	 * Whether a product can be a one-click offer.
	 *
	 * @param int $id Variation id.
	 * @return bool
	 */
	public static function sellable( $id ) {
		$found = Store_Commerce::variation( (int) $id );
		return $found && self::sellable_found( $found );
	}

	/**
	 * The cart of an offer for an order: made once, with the buyer's details and the offer line.
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return array|\WP_Error Cart.
	 */
	private static function cart( array $paid, array $step ) {
		$state = self::state( $paid, $step['id'] );
		$cart  = $state['cart'] ? \ALC_Cart::get( $state['cart'] ) : null;
		if ( $cart && ! $cart['locked_by_order_id'] && self::cart_of( (int) $cart['id'] ) === (int) $step['id'] ) {
			return $cart;
		}
		if ( $cart && $cart['locked_by_order_id'] ) {
			return $cart; // Already ordered: the same order is charged again.
		}
		$order = $paid['order'];
		list( , $cart ) = \ALC_Cart::create( ! empty( $order['customer_id'] ) ? (int) $order['customer_id'] : null );
		if ( ! $cart ) {
			return new \WP_Error( 'alfn_cart', __( 'The order for the offer could not be made.', 'aluleth-funnels' ) );
		}
		set_transient( 'alfn_alc_ocart_' . (int) $cart['id'], (int) $step['id'], DAY_IN_SECONDS );
		$found = self::offered( $step );
		$added = \ALC_Cart::add( (int) $cart['id'], (int) $found['variation']['id'], 1, array( self::LINE => (int) $step['id'] ) );
		if ( is_wp_error( $added ) ) {
			return $added;
		}
		$data = self::buyer_data( $order );
		$done = \ALC_Cart::set_data( (int) $cart['id'], $data );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		alc_update_order_meta(
			(int) $paid['id'],
			'_aluleth_offer_' . (int) $step['id'],
			array_merge(
				(array) alc_get_order_meta( (int) $paid['id'], '_aluleth_offer_' . (int) $step['id'] ),
				array( 'cart' => (int) $cart['id'] )
			)
		);
		return \ALC_Cart::get( (int) $cart['id'] );
	}

	/**
	 * Totals of an offer cart, worked out once per request and cart version.
	 *
	 * @param array $cart Cart.
	 * @return array
	 */
	private static function totals( array $cart, $fresh = false ) {
		static $memo = array();
		$key = (int) $cart['id'] . ':' . (int) $cart['version'];
		if ( $fresh || ! isset( $memo[ $key ] ) ) {
			$memo[ $key ] = \ALC_Cart::totals( $cart );
		}
		return $memo[ $key ];
	}

	/**
	 * Offer step a cart was made for (0: not an offer cart).
	 *
	 * @param int $cart_id Cart.
	 * @return int
	 */
	private static function cart_of( $cart_id ) {
		return (int) get_transient( 'alfn_alc_ocart_' . (int) $cart_id );
	}

	/**
	 * The buyer's details of an order, as cart data (from its cart, else its addresses).
	 *
	 * @param array $order Order.
	 * @return array
	 */
	private static function buyer_data( array $order ) {
		$data      = array( 'email' => (string) $order['email'] );
		$addresses = \ALC_Orders::addresses( (int) $order['id'] );
		$fields    = array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'postcode', 'city', 'state', 'country', 'phone' );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			if ( ! empty( $addresses[ $type ] ) ) {
				$data[ $type ] = array_intersect_key( (array) $addresses[ $type ], array_flip( $fields ) );
			}
		}
		if ( ! empty( $data['shipping'] ) && ( empty( $data['billing'] ) || $data['shipping'] !== $data['billing'] ) ) {
			$data['ship_elsewhere'] = true;
		}
		if ( ! empty( $order['vat_number'] ) ) {
			$data['vat_number'] = (string) $order['vat_number'];
		}
		// From the order's own cart, only what still matches the order (the buyer can change that cart).
		$cart = ! empty( $order['cart_id'] ) ? \ALC_Cart::get( (int) $order['cart_id'] ) : null;
		if ( $cart && strtolower( (string) ( isset( $cart['data']['email'] ) ? $cart['data']['email'] : '' ) ) === strtolower( (string) $order['email'] ) ) {
			$same = true;
			foreach ( array( 'billing', 'shipping' ) as $type ) {
				$was  = isset( $data[ $type ] ) ? $data[ $type ] : array();
				$now  = isset( $cart['data'][ $type ] ) ? (array) $cart['data'][ $type ] : array();
				$same = $same && ( ! $was || ( ( isset( $now['country'] ) ? $now['country'] : '' ) === ( isset( $was['country'] ) ? $was['country'] : '' ) && ( isset( $now['postcode'] ) ? $now['postcode'] : '' ) === ( isset( $was['postcode'] ) ? $was['postcode'] : '' ) ) );
			}
			if ( $same && ! empty( $cart['data']['shipping_choice'] ) ) {
				$data['shipping_choice'] = $cart['data']['shipping_choice'];
			}
			if ( ! empty( $data['vat_number'] ) && isset( $cart['data']['vat_number'], $cart['data']['vat_valid'] ) && $cart['data']['vat_number'] === $data['vat_number'] ) {
				$data['vat_valid'] = $cart['data']['vat_valid'];
			}
		}
		// The VAT number check made for the order counts for the offer (also when its cart is gone).
		if ( ! empty( $data['vat_number'] ) && empty( $data['vat_valid'] ) && ! empty( $order['vies_result'] ) && in_array( $order['vies_result'], array( 'valid', 'unavailable' ), true ) ) {
			$country           = strtoupper( substr( (string) $data['vat_number'], 0, 2 ) );
			$data['vat_valid'] = array(
				'status'  => (string) $order['vies_result'],
				'number'  => (string) $data['vat_number'],
				'country' => 'EL' === $country ? 'GR' : $country,
			);
		}
		return $data;
	}

	/**
	 * Checkout arguments of the offer order.
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return array
	 */
	private static function args( array $paid, array $step ) {
		return array(
			// The terms the buyer accepted with the order the offer adds to (the offer page links them).
			'terms'      => ! empty( $paid['order']['terms_accepted_at'] ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the offer answer checks its nonce first.
			'waiver'     => ! self::needs_waiver( $paid, $step ) || ! empty( $_POST['alfn_waiver'] ),
			'ip'         => class_exists( '\\ALC_Tax_Evidence' ) && method_exists( '\\ALC_Tax_Evidence', 'client_ip' ) ? \ALC_Tax_Evidence::client_ip() : '',
			'ip_country' => class_exists( '\\ALC_Tax_Evidence' ) && method_exists( '\\ALC_Tax_Evidence', 'ip_country' ) ? \ALC_Tax_Evidence::ip_country() : '',
			'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '',
			'locale'     => determine_locale(),
			'user_id'    => get_current_user_id(),
			'source'     => 'funnel_offer',
		);
	}

	/**
	 * The offer line of an offer cart gets the offer price (only in a cart made here).
	 *
	 * @param array|false $line Line.
	 * @param array       $item Cart item.
	 * @param array       $cart Cart.
	 * @return array|false
	 */
	public static function price_line( $line, $item, $cart ) {
		if ( ! is_array( $line ) || ! is_array( $item ) || empty( $item['meta'][ self::LINE ] ) ) {
			return $line;
		}
		$step_id = (int) $item['meta'][ self::LINE ];
		$step    = Funnels::step( $step_id );
		$found   = $step && $step['products'] ? Store_Commerce::variation( $step['products'][0]['id'] ) : null;
		if ( ! $step || ! $found || ! is_array( $cart ) || self::cart_of( (int) $cart['id'] ) !== $step_id || ! Upsell::is_offer( $step ) || (int) $item['variation_id'] !== (int) $found['variation']['id'] ) {
			return false; // Not an offer cart made here: the line goes.
		}
		$line['unit_price'] = self::offer_price( $step );
		$line['qty']        = 1;
		return $line;
	}

	/**
	 * What the buyer pays for the offer, as the store works it out for this order (tax, delivery).
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return array|null regular, price, tax, total, incl, tax_label, ex_label.
	 */
	public static function prices( array $paid, array $step ) {
		$found = self::offered( $step );
		if ( ! $found ) {
			return null;
		}
		$cart = self::cart( $paid, $step );
		if ( is_wp_error( $cart ) || ! $cart ) {
			return null;
		}
		$totals = self::totals( $cart );
		$incl   = isset( $totals['prices_include_tax'] ) ? (bool) $totals['prices_include_tax'] : (bool) \ALC_Settings::get( 'store.prices_include_tax', true );
		$total  = (int) $totals['totals']['total'];
		// The amount shown is the amount charged: kept, and checked again at the click.
		$state = (array) alc_get_order_meta( (int) $paid['id'], '_aluleth_offer_' . (int) $step['id'] );
		if ( ! isset( $state['quote'] ) || (int) $state['quote'] !== $total ) {
			$state['quote'] = $total;
			alc_update_order_meta( (int) $paid['id'], '_aluleth_offer_' . (int) $step['id'], $state );
		}
		return array(
			'regular'   => (int) $found['price'],
			'price'     => self::offer_price( $step ),
			'tax'       => (int) $totals['totals']['tax'],
			'total'     => $total,
			'delivery'  => (int) $totals['totals']['shipping'] + (int) $totals['totals']['fees'],
			'exempt'    => false,
			'incl'      => $incl,
			'tax_label' => __( 'VAT', 'aluleth-funnels' ),
			'ex_label'  => __( 'excl. VAT', 'aluleth-funnels' ),
		);
	}

	/**
	 * Whether the offer is a download sold to a consumer (the buyer gives up the right of
	 * withdrawal to get it now).
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return bool
	 */
	public static function needs_waiver( array $paid, array $step ) {
		$found = self::offered( $step );
		if ( ! $found || 'digital' !== (string) $found['product']['kind'] ) {
			return false;
		}
		// Same rule as the store checkout: no withdrawal question for a business (B2B VAT treatment).
		$cart = self::cart( $paid, $step );
		if ( is_wp_error( $cart ) || ! $cart ) {
			return true;
		}
		$totals = self::totals( $cart );
		return empty( $totals['tax_context']['b2b'] );
	}

	/**
	 * Fields of the offer form: the withdrawal box for a download.
	 *
	 * @param string     $html Fields.
	 * @param array      $step Offer step.
	 * @param array|null $paid Order (null in previews).
	 * @return string
	 */
	public static function fields( $html, $step, $paid ) {
		if ( ! is_array( $step ) || Store_Commerce::KEY !== Front::store_of( $step ) ) {
			return $html;
		}
		if ( is_array( $paid ) ) {
			$need = self::needs_waiver( $paid, $step );
		} else {
			$found = self::offered( $step );
			$need  = $found && 'digital' === (string) $found['product']['kind'];
		}
		if ( ! $need ) {
			return $html;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		$asked = isset( $_GET['alfn_need'] ) && 'waiver' === sanitize_key( wp_unslash( $_GET['alfn_need'] ) );
		return $html . ( $asked ? '<p class="alfn-offer-need" role="alert">' . esc_html__( 'Tick the box to get the download now.', 'aluleth-funnels' ) . '</p>' : '' )
			. '<p class="alfn-offer-waiver"><label><input type="checkbox" name="alfn_waiver" value="1" required> ' . esc_html__( 'I want the download now and give up my right of withdrawal for it.', 'aluleth-funnels' ) . '</label></p>';
	}

	/**
	 * What the offer form says for every Aluleth Commerce offer: the terms of the order, a price
	 * that changed.
	 *
	 * @param string     $html Fields.
	 * @param array      $step Offer step.
	 * @param array|null $paid Order.
	 * @return string
	 */
	public static function notes( $html, $step, $paid ) {
		if ( ! is_array( $step ) || Store_Commerce::KEY !== Front::store_of( $step ) ) {
			return $html;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		if ( isset( $_GET['alfn_need'] ) && 'changed' === sanitize_key( wp_unslash( $_GET['alfn_need'] ) ) ) {
			$html .= '<p class="alfn-offer-need" role="alert">' . esc_html__( 'The amount changed since the page opened: here it is again. Nothing was charged.', 'aluleth-funnels' ) . '</p>';
		}
		$terms = (int) \ALC_Settings::get( 'checkout.terms_page', 0 );
		if ( $terms && get_permalink( $terms ) ) {
			/* translators: %s: link to the terms and conditions. */
			$html .= '<p class="alfn-offer-terms">' . sprintf( esc_html__( 'Under the same %s as your order.', 'aluleth-funnels' ), '<a href="' . esc_url( get_permalink( $terms ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'terms and conditions', 'aluleth-funnels' ) . '</a>' ) . '</p>';
		}
		return $html;
	}

	/**
	 * Before a "yes" is charged: the withdrawal box of a download must be ticked.
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return true|\WP_Error Error code alfn_back: back to the offer page.
	 */
	public static function confirm( array $paid, array $step ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the offer answer checks its nonce first.
		if ( self::needs_waiver( $paid, $step ) && empty( $_POST['alfn_waiver'] ) ) {
			return new \WP_Error( 'alfn_back', 'waiver' );
		}
		// The amount changed since the page was shown (price, tax, delivery): shown again first.
		$state = (array) alc_get_order_meta( (int) $paid['id'], '_aluleth_offer_' . (int) $step['id'] );
		$cart  = self::cart( $paid, $step );
		if ( isset( $state['quote'] ) && ! is_wp_error( $cart ) && $cart && ! $cart['locked_by_order_id'] && (int) self::totals( $cart, true )['totals']['total'] !== (int) $state['quote'] ) {
			return new \WP_Error( 'alfn_back', 'changed' );
		}
		return true;
	}

	/**
	 * An order placed from an offer cart: marked with its offer step and the order it follows.
	 *
	 * @param array $order Order.
	 * @return void
	 */
	public static function created( $order ) {
		if ( ! is_array( $order ) || empty( $order['id'] ) || empty( $order['cart_id'] ) ) {
			return;
		}
		$step_id = self::cart_of( (int) $order['cart_id'] );
		$step    = $step_id ? Funnels::step( $step_id ) : null;
		if ( ! $step ) {
			return;
		}
		$main = (int) get_transient( 'alfn_alc_omain_' . (int) $order['cart_id'] );
		alc_update_order_meta( (int) $order['id'], '_aluleth_funnel_step', (int) $step['id'] );
		alc_update_order_meta( (int) $order['id'], '_aluleth_offer_of', $main );
		Orders::created( Store_Commerce::KEY, (int) $order['id'], $step, (int) $order['total'], strtoupper( (string) $order['currency'] ), 0, $main );
	}

	/**
	 * The buyer said yes: the offer's order is made and charged to the kept card (once: a repeated
	 * call goes on with the same order and the same payment request).
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return string|\WP_Error 'yes', 'pending' or why it failed.
	 */
	public static function charge( array $paid, array $step ) {
		$state = self::state( $paid, $step['id'] );
		if ( in_array( $state['answer'], array( 'yes', 'pending' ), true ) ) {
			return $state['answer'];
		}
		if ( in_array( $state['answer'], array( 'no', 'failed', 'skipped', 'hidden' ), true ) ) {
			return new \WP_Error( 'alfn_answered', __( 'This offer was already answered.', 'aluleth-funnels' ) );
		}
		if ( 'charging' === $state['answer'] && $state['order'] ) {
			// A request that stopped half way: the same order and payment request again.
			$result = alc_charge_saved( $state['order'] );
		} else {
			$ready = self::ready( $paid, $step );
			if ( is_wp_error( $ready ) ) {
				if ( 'alfn_unsure' !== $ready->get_error_code() ) {
					self::mark( $paid, $step['id'], 'failed', $ready->get_error_message() );
				}
				return $ready;
			}
			$cart = self::cart( $paid, $step );
			if ( is_wp_error( $cart ) ) {
				self::mark( $paid, $step['id'], 'failed', $cart->get_error_message() );
				return $cart;
			}
			set_transient( 'alfn_alc_omain_' . (int) $cart['id'], (int) $paid['id'], DAY_IN_SECONDS );
			self::mark( $paid, $step['id'], 'charging', '', 0, (int) $cart['id'] );
			self::schedule( (int) $paid['id'], (int) $step['id'] );
			$args   = self::args( $paid, $step );
			$result = alc_place_with_saved( (int) $cart['id'], (int) $paid['id'], $args );
		}
		return self::settle( $paid, $step, $result );
	}

	/**
	 * Records what the payment request gave.
	 *
	 * @param array           $paid   Order.
	 * @param array           $step   Offer step.
	 * @param array|\WP_Error $result alc_place_with_saved() / alc_charge_saved() result.
	 * @return string|\WP_Error
	 */
	private static function settle( array $paid, array $step, $result ) {
		if ( is_wp_error( $result ) ) {
			self::unschedule( (int) $paid['id'], (int) $step['id'] );
			self::mark( $paid, $step['id'], 'failed', $result->get_error_message() );
			return $result;
		}
		$order_id = ! empty( $result['order']['id'] ) ? (int) $result['order']['id'] : 0;
		if ( 'paid' === $result['status'] ) {
			self::unschedule( (int) $paid['id'], (int) $step['id'] );
			self::mark( $paid, $step['id'], 'yes', (string) $order_id, $order_id );
			return 'yes';
		}
		if ( 'failed' === $result['status'] ) {
			self::unschedule( (int) $paid['id'], (int) $step['id'] );
			if ( $order_id ) {
				Orders::failed( Store_Commerce::KEY, $order_id );
			}
			self::mark( $paid, $step['id'], 'failed', (string) $result['message'], $order_id );
			return new \WP_Error( 'alfn_refused', (string) $result['message'] );
		}
		// Asked, not confirmed: the provider's webhook or the later check confirms it.
		self::mark( $paid, $step['id'], $order_id ? 'pending' : 'charging', (string) $order_id, $order_id );
		return 'pending';
	}

	/**
	 * A check of an offer payment ten minutes later, in case its request stopped.
	 *
	 * @param int $paid_id Order id.
	 * @param int $step    Step id.
	 * @return void
	 */
	private static function schedule( $paid_id, $step ) {
		if ( ! wp_next_scheduled( 'aluleth_funnels_offer_check', array( (int) $paid_id, (int) $step ) ) ) {
			wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, 'aluleth_funnels_offer_check', array( (int) $paid_id, (int) $step ) );
		}
	}

	/**
	 * No check needed any more.
	 *
	 * @param int $paid_id Order id.
	 * @param int $step    Step id.
	 * @return void
	 */
	private static function unschedule( $paid_id, $step ) {
		wp_clear_scheduled_hook( 'aluleth_funnels_offer_check', array( (int) $paid_id, (int) $step ) );
	}

	/**
	 * The later check: an offer whose payment was asked for but not confirmed is asked again (the
	 * provider answers the same request once).
	 *
	 * @param int $paid_id Order id.
	 * @param int $step_id Step id.
	 * @return void
	 */
	public static function check( $paid_id, $step_id ) {
		try {
			if ( ! self::supported() ) {
				return;
			}
			$main = \ALC_Orders::get( (int) $paid_id );
			$step = Funnels::step( (int) $step_id );
			if ( ! $main || ! $step || Store_Commerce::KEY !== Front::store_of( $step ) ) {
				return;
			}
			$paid  = array(
				'id'           => (int) $main['id'],
				'store'        => Store_Commerce::KEY,
				'ref'          => array(),
				'method'       => (string) $main['gateway'],
				'method_label' => (string) $main['gateway'],
				'order'        => $main,
			);
			$state = self::state( $paid, $step['id'] );
			if ( ! in_array( $state['answer'], array( 'charging', 'pending' ), true ) ) {
				return;
			}
			$order_id = $state['order'];
			if ( ! $order_id && $state['cart'] ) {
				$cart     = \ALC_Cart::get( $state['cart'] );
				$order_id = $cart && $cart['locked_by_order_id'] ? (int) $cart['locked_by_order_id'] : 0;
			}
			if ( ! $order_id ) {
				// The request stopped before the order was made: nothing was charged.
				self::mark( $paid, $step['id'], 'failed', __( 'The order for the offer was not made.', 'aluleth-funnels' ) );
				return;
			}
			$order = \ALC_Orders::get( $order_id );
			if ( $order && time() - (int) strtotime( (string) $order['created_at'] . ' UTC' ) > 3 * HOUR_IN_SECONDS ) {
				\ALC_Events::log( 'order', $order_id, 'funnel_offer', array( 'note' => __( 'The payment provider has still not confirmed this payment. Check it in your payment account before sending anything.', 'aluleth-funnels' ) ) );
				return;
			}
			$done = self::settle( $paid, $step, alc_charge_saved( $order_id ) );
			if ( 'pending' === $done ) {
				self::schedule( (int) $paid['id'], (int) $step['id'] );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * An offer order was paid (also when the provider confirms it later): its answer becomes "yes".
	 *
	 * @param array $order Paid order.
	 * @return void
	 */
	public static function confirmed( $order ) {
		if ( ! is_array( $order ) || empty( $order['id'] ) ) {
			return;
		}
		$main_id = (int) alc_get_order_meta( (int) $order['id'], '_aluleth_offer_of' );
		$step_id = (int) alc_get_order_meta( (int) $order['id'], '_aluleth_funnel_step' );
		$main    = $main_id ? \ALC_Orders::get( $main_id ) : null;
		if ( ! $main || ! $step_id ) {
			return;
		}
		$paid  = array(
			'id'    => (int) $main['id'],
			'store' => Store_Commerce::KEY,
			'order' => $main,
		);
		$state = self::state( $paid, $step_id );
		if ( in_array( $state['answer'], array( 'charging', 'pending', 'failed' ), true ) && ( ! $state['order'] || $state['order'] === (int) $order['id'] ) ) {
			self::unschedule( (int) $main['id'], $step_id );
			self::mark( $paid, $step_id, 'yes', (string) $order['id'], (int) $order['id'] );
		}
	}

	/**
	 * Payment methods of the store and whether they charge offers in one click.
	 *
	 * @return array<int, array{label: string, ok: bool, text: string}>
	 */
	public static function methods() {
		$out      = array();
		$chargers = self::chargers();
		foreach ( \ALC_Gateways::all() as $gateway ) {
			if ( ! $gateway->enabled() ) {
				continue;
			}
			$id    = $gateway->id();
			$ok    = isset( $chargers[ $id ] );
			$out[] = array(
				'label' => wp_strip_all_tags( (string) $gateway->title() ),
				'ok'    => $ok,
				'text'  => $ok
					? __( 'Yes: the card is kept for the order, then forgotten after the offers. Payments the bank wants the buyer to confirm skip the offer.', 'aluleth-funnels' )
					: ( 'stripe' === $id && ! self::supported() ? __( 'Update Aluleth Commerce to charge offers with Stripe.', 'aluleth-funnels' ) : __( 'It can not charge again without the buyer: buyers go straight to the next page.', 'aluleth-funnels' ) ),
			);
		}
		if ( ! $out ) {
			$out[] = array(
				'label' => __( 'Payment methods', 'aluleth-funnels' ),
				'ok'    => false,
				'text'  => __( 'No payment method is turned on in Aluleth Commerce.', 'aluleth-funnels' ),
			);
		}
		return $out;
	}
}
