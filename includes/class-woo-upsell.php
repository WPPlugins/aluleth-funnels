<?php
/**
 * One-click offers in WooCommerce funnels, with WooCommerce PayPal Payments.
 *
 * When the step after a checkout is an offer and the buyer pays with the
 * PayPal account button, the checkout asks PayPal to keep the account for
 * this shop (PayPal Payments' own Vault support; the buyer agrees in
 * PayPal's window). Card buyers are never asked. The offer is then a
 * separate WooCommerce order, charged to that account through PayPal
 * Payments' own API client, and confirmed like any other PayPal payment.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Woo_Upsell.
 */
final class Woo_Upsell {

	/**
	 * PayPal Payments gateway id.
	 */
	const PPCP = 'ppcp-gateway';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'ppcp_create_order_request_body_data', array( __CLASS__, 'vault' ), 30, 3 );
		add_action( 'woocommerce_paypal_payments_after_order_processor', array( __CLASS__, 'keep_token' ), 10, 2 );
		add_action( 'aluleth_funnels_woo_offer_check', array( __CLASS__, 'check' ), 10, 2 );
		add_action( 'woocommerce_paypal_payments_payment_capture_completed_webhook_handler', array( __CLASS__, 'webhook_meta' ), 10, 2 );
		add_filter( 'woocommerce_paypal_payments_sdk_disabled_funding_hook', array( __CLASS__, 'no_card_button' ), 20, 2 );
	}

	/**
	 * Funnel checkouts: no PayPal "card" button among the express buttons when
	 * PayPal Payments' own card form ("Debit & Credit Cards") is on. The card
	 * form opened by that button is squeezed into the narrow express area;
	 * buyers pay by card in the payment methods below instead.
	 *
	 * @param array $disabled Funding sources turned off.
	 * @param array $flags    Context.
	 * @return array
	 */
	public static function no_card_button( $disabled, $flags = array() ) {
		$step = Front::step();
		if ( ! is_array( $disabled ) || ! $step || 'checkout' !== $step['type'] || Store_Woo::KEY !== Front::store_of( $step ) ) {
			return $disabled;
		}
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		if ( ! isset( $gateways['ppcp-credit-card-gateway'] ) || 'yes' !== $gateways['ppcp-credit-card-gateway']->enabled ) {
			return $disabled; // Without the card form, the card button is the only way to pay by card.
		}
		$disabled[] = 'card';
		return array_values( array_unique( $disabled ) );
	}

	/**
	 * PayPal confirmed an offer order by webhook: its PayPal order id is kept
	 * (PayPal Payments needs it to refund).
	 *
	 * @param \WC_Order $wc_order Order.
	 * @param string    $order_id PayPal order id.
	 * @return void
	 */
	public static function webhook_meta( $wc_order, $order_id = '' ) {
		if ( $wc_order instanceof \WC_Order && (int) $wc_order->get_meta( '_aluleth_offer_of' ) && '' === (string) $wc_order->get_meta( '_ppcp_paypal_order_id' ) && '' !== (string) $order_id ) {
			$wc_order->update_meta_data( '_ppcp_paypal_order_id', sanitize_text_field( (string) $order_id ) );
			$wc_order->update_meta_data( '_ppcp_paypal_intent', 'CAPTURE' );
			$wc_order->save();
		}
	}

	/**
	 * PayPal Payments' service container, or null.
	 *
	 * @return object|null
	 */
	private static function ppcp() {
		if ( ! class_exists( '\WooCommerce\PayPalCommerce\PPCP' ) || ! method_exists( '\WooCommerce\PayPalCommerce\PPCP', 'container' ) ) {
			return null;
		}
		try {
			$container = \WooCommerce\PayPalCommerce\PPCP::container();
			return $container && $container->has( 'api.endpoint.order' ) && $container->has( 'api.factory.purchase-unit' ) ? $container : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Whether PayPal Payments' PayPal gateway is turned on.
	 *
	 * @return bool
	 */
	private static function ppcp_on() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return false;
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		return isset( $gateways[ self::PPCP ] ) && 'yes' === $gateways[ self::PPCP ]->enabled;
	}

	/**
	 * Whether this PayPal account may keep buyers' accounts (PayPal's
	 * "vaulting" capability).
	 *
	 * @return bool
	 */
	public static function vaulting() {
		static $known = null;
		if ( null !== $known ) {
			return $known;
		}
		$ok        = false;
		$container = self::ppcp();
		try {
			// PayPal Payments keeps the account status in its own cache.
			if ( $container && $container->has( 'api.reference-transaction-status' ) ) {
				$ok = (bool) $container->get( 'api.reference-transaction-status' )->reference_transaction_enabled();
			}
		} catch ( \Throwable $e ) {
			$ok = false;
		}
		/**
		 * Whether the connected PayPal account may keep buyers' accounts.
		 *
		 * @param bool $ok PayPal's answer.
		 */
		$known = (bool) apply_filters( 'aluleth_funnels_ppcp_vaulting', $ok );
		return $known;
	}

	/**
	 * Payment methods that can charge an offer (method id => label, ready, charge).
	 *
	 * @return array<string, array{label: string, ready: callable, charge: callable}>
	 */
	public static function chargers() {
		$out = array();
		if ( self::ppcp() && class_exists( '\WooCommerce\PayPalCommerce\ApiClient\Entity\PaymentSource' ) ) {
			$out[ self::PPCP ] = array(
				'label'  => 'PayPal',
				'ready'  => array( __CLASS__, 'paypal_ready' ),
				'charge' => array( __CLASS__, 'paypal_charge' ),
			);
		}
		return (array) apply_filters( 'aluleth_funnels_woo_offer_chargers', $out );
	}

	/**
	 * Asks PayPal to keep the buyer's account, only when the buyer pays with
	 * the PayPal account button in a funnel checkout followed by an offer.
	 *
	 * @param array  $data           Order request body.
	 * @param string $payment_method Gateway id.
	 * @param array  $request_data   Checkout request (funding_source…).
	 * @return array
	 */
	public static function vault( $data, $payment_method = '', $request_data = array() ) {
		if ( ! is_array( $data ) || self::PPCP !== $payment_method || ! is_array( $request_data ) ) {
			return $data;
		}
		$funding = isset( $request_data['funding_source'] ) ? (string) $request_data['funding_source'] : '';
		if ( 'paypal' !== $funding ) {
			return $data; // Cards, Pay Later…: nobody is asked to make a PayPal account.
		}
		try {
			$step = Woo_Checkout::current();
			if ( ! $step || ! Upsell::follows( $step ) || ! self::vaulting() ) {
				return $data;
			}
		} catch ( \Throwable $e ) {
			return $data;
		}
		$source = isset( $data['payment_source'] ) ? (array) $data['payment_source'] : array();
		$paypal = isset( $source['paypal'] ) ? (array) $source['paypal'] : array();
		$attrs  = isset( $paypal['attributes'] ) ? (array) $paypal['attributes'] : array();
		if ( ! empty( $attrs['vault'] ) ) {
			return $data; // PayPal Payments already keeps it (its own "save PayPal" setting).
		}
		$attrs['vault']         = array(
			'store_in_vault' => 'ON_SUCCESS',
			'usage_type'     => 'MERCHANT',
		);
		$paypal['attributes']   = $attrs;
		$source['paypal']       = $paypal;
		$data['payment_source'] = $source;
		return $data;
	}

	/**
	 * After a funnel checkout paid with PayPal: keeps the token PayPal gave
	 * for the time of the offer.
	 *
	 * @param \WC_Order $wc_order WooCommerce order.
	 * @param object    $order    PayPal order.
	 * @return void
	 */
	public static function keep_token( $wc_order, $order ) {
		try {
			if ( ! $wc_order instanceof \WC_Order || ! is_object( $order ) || ! method_exists( $order, 'payment_source' ) ) {
				return;
			}
			$step = Funnels::step( (int) $wc_order->get_meta( '_aluleth_funnel_step' ) );
			if ( ! $step || ! Upsell::follows( $step ) ) {
				return;
			}
			$token = self::token_of( $order );
			if ( '' !== $token ) {
				set_transient( 'alfn_wc_vault_' . (int) $wc_order->get_id(), $token, Upsell::HOURS * HOUR_IN_SECONDS );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * Vault token of a PayPal order ('' none).
	 *
	 * @param object $order PayPal order.
	 * @return string
	 */
	private static function token_of( $order ) {
		$source = $order->payment_source();
		if ( ! is_object( $source ) || ! method_exists( $source, 'properties' ) ) {
			return '';
		}
		$props = $source->properties();
		$vault = isset( $props->attributes->vault ) ? $props->attributes->vault : null;
		if ( ! $vault || empty( $vault->id ) ) {
			return '';
		}
		$status = isset( $vault->status ) ? strtoupper( (string) $vault->status ) : 'VAULTED';
		return in_array( $status, array( 'VAULTED', 'APPROVED' ), true ) ? (string) $vault->id : '';
	}

	/**
	 * The order an offer page answers, from its reference (order and key).
	 *
	 * @param array $step Offer step.
	 * @param array $src  Query or posted reference.
	 * @return array|null id, store, ref, method, method_label, order.
	 */
	public static function parent( array $step, array $src ) {
		$id  = isset( $src['order'] ) && is_scalar( $src['order'] ) ? absint( $src['order'] ) : 0;
		$key = isset( $src['key'] ) && is_string( $src['key'] ) ? sanitize_text_field( $src['key'] ) : '';
		$wc  = $id ? wc_get_order( $id ) : null;
		if ( ! $wc instanceof \WC_Order || '' === $key || ! hash_equals( (string) $wc->get_order_key(), $key ) || ! $wc->is_paid() ) {
			return null;
		}
		$from = Funnels::step( (int) $wc->get_meta( '_aluleth_funnel_step' ) );
		if ( ! $from || $from['funnel'] !== (int) $step['funnel'] || 'checkout' !== $from['type'] ) {
			return null;
		}
		$created = $wc->get_date_created();
		if ( ! $created || time() - $created->getTimestamp() > Upsell::HOURS * HOUR_IN_SECONDS ) {
			return null;
		}
		$method   = (string) $wc->get_payment_method();
		$chargers = self::chargers();
		return array(
			'id'           => (int) $wc->get_id(),
			'store'        => Store_Woo::KEY,
			'ref'          => array(
				'order' => (int) $wc->get_id(),
				'key'   => (string) $wc->get_order_key(),
			),
			'method'       => $method,
			'method_label' => isset( $chargers[ $method ] ) ? $chargers[ $method ]['label'] : (string) $wc->get_payment_method_title(),
			'order'        => $wc,
		);
	}

	/**
	 * Saved answer of an offer.
	 *
	 * @param array $paid Order.
	 * @param int   $step Step id.
	 * @return array{answer: string, detail: string, order: int}
	 */
	private static function state( array $paid, $step ) {
		$wc    = wc_get_order( (int) $paid['id'] ); // Fresh: another request may have answered.
		$value = $wc ? $wc->get_meta( '_aluleth_offer_' . (int) $step ) : null;
		return array(
			'answer' => is_array( $value ) && isset( $value['answer'] ) ? (string) $value['answer'] : '',
			'detail' => is_array( $value ) && isset( $value['detail'] ) ? (string) $value['detail'] : '',
			'order'  => is_array( $value ) && isset( $value['order'] ) ? (int) $value['order'] : 0,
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
	 * Records the answer to an offer, with a note on the order (see
	 * Fluent_Upsell::mark for the answers).
	 *
	 * @param array  $paid     Order.
	 * @param int    $step     Step id.
	 * @param string $answer   Answer.
	 * @param string $detail   Detail.
	 * @param int    $order_id Offer order (0: none or the same as before).
	 * @return void
	 */
	public static function mark( array $paid, $step, $answer, $detail = '', $order_id = 0 ) {
		$before = self::state( $paid, $step );
		if ( $before['answer'] === $answer && 'yes' === $answer ) {
			return;
		}
		$wc = wc_get_order( (int) $paid['id'] );
		if ( ! $wc ) {
			return;
		}
		$wc->update_meta_data(
			'_aluleth_offer_' . (int) $step,
			array(
				'answer' => $answer,
				'detail' => Text::cut( (string) $detail, 300 ),
				'order'  => $order_id ? (int) $order_id : $before['order'],
				'at'     => time(),
			)
		);
		Orders::answer( Store_Woo::KEY, (int) $paid['id'], (int) $step, (string) $answer );
		$title = get_the_title( (int) $step );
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
		if ( isset( $texts[ $answer ] ) ) {
			$wc->add_order_note( sprintf( $texts[ $answer ], $title ) . ( '' !== $detail && in_array( $answer, array( 'failed', 'skipped' ), true ) ? ' ' . $detail : '' ) );
		}
		$wc->save();
		// The kept payment method is forgotten once no other offer can follow.
		// A payment confirmed (or refused) later: the buyer already went the "yes" way.
		$way = in_array( $before['answer'], array( 'pending', 'charging' ), true ) ? 'yes' : Upsell::route_answer( $answer );
		if ( in_array( $answer, array( 'yes', 'no', 'failed', 'skipped', 'hidden' ), true ) && ! Upsell::more_after( (int) $step, $way ) ) {
			delete_transient( 'alfn_wc_vault_' . (int) $paid['id'] );
		}
	}

	/**
	 * Price of the offer in cents (0 when the product is not for sale).
	 *
	 * @param array $step Offer step.
	 * @return int
	 */
	public static function offer_price( array $step ) {
		$product = $step['products'] ? Store_Woo::product( $step['products'][0]['id'] ) : null;
		return $product ? Upsell::price( (int) $product['price'], Upsell::offer( isset( $step['offer'] ) ? $step['offer'] : array() ) ) : 0;
	}

	/**
	 * Whether a product can be a one-click offer (sold once, not a subscription).
	 *
	 * @param int $id Product id.
	 * @return bool
	 */
	public static function sellable( $id ) {
		$product = wc_get_product( (int) $id );
		return $product && ! $product->is_type( array( 'subscription', 'variable-subscription', 'subscription_variation', 'variable', 'grouped', 'external' ) );
	}

	/**
	 * Whether the offer can be charged in one click (true) or why not
	 * (code alfn_unsure: can not tell right now).
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return true|\WP_Error
	 */
	public static function ready( array $paid, array $step ) {
		$chargers = self::chargers();
		if ( ! isset( $chargers[ $paid['method'] ] ) ) {
			/* translators: %s: payment method. */
			return new \WP_Error( 'alfn_method', sprintf( __( '%s can not charge an offer in one click.', 'aluleth-funnels' ), $paid['method_label'] ) );
		}
		$product = $step['products'] ? wc_get_product( (int) $step['products'][0]['id'] ) : null;
		if ( ! $product || ! self::sellable( $product->get_id() ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return new \WP_Error( 'alfn_product', __( 'The offered product is not for sale.', 'aluleth-funnels' ) );
		}
		$prices = self::prices( $paid, $step );
		if ( ! $prices || $prices['total'] <= 0 ) {
			return new \WP_Error( 'alfn_free', __( 'The offer price is 0.', 'aluleth-funnels' ) );
		}
		return call_user_func( $chargers[ $paid['method'] ]['ready'], $paid );
	}

	/**
	 * The buyer said yes: makes the offer's order and charges it, once.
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
		$chargers = self::chargers();
		if ( 'charging' === $state['answer'] && $state['order'] ) {
			$order = wc_get_order( $state['order'] );
			if ( ! $order || ! isset( $chargers[ $paid['method'] ] ) ) {
				self::mark( $paid, $step['id'], 'failed', __( 'The order for the offer is missing.', 'aluleth-funnels' ) );
				return new \WP_Error( 'alfn_order', __( 'The order for the offer is missing.', 'aluleth-funnels' ) );
			}
		} else {
			$ready = self::ready( $paid, $step );
			if ( is_wp_error( $ready ) ) {
				if ( 'alfn_unsure' !== $ready->get_error_code() ) {
					self::mark( $paid, $step['id'], 'failed', $ready->get_error_message() );
				}
				return $ready;
			}
			$order = self::make_order( $paid, $step );
			if ( is_wp_error( $order ) ) {
				self::mark( $paid, $step['id'], 'failed', $order->get_error_message() );
				return $order;
			}
			self::mark( $paid, $step['id'], 'charging', (string) $order->get_id(), (int) $order->get_id() );
		}
		if ( $order->is_paid() ) {
			return self::settle( $paid, $step, $order, true );
		}
		self::schedule( (int) $paid['id'], (int) $step['id'] );
		$result = call_user_func( $chargers[ $paid['method'] ]['charge'], $paid, $order, $step );
		return self::settle( $paid, $step, wc_get_order( $order->get_id() ), $result );
	}

	/**
	 * Records what the payment request gave.
	 *
	 * @param array                 $paid   Order.
	 * @param array                 $step   Offer step.
	 * @param \WC_Order             $order  Offer order.
	 * @param true|string|\WP_Error $result Charger result.
	 * @return string|\WP_Error
	 */
	private static function settle( array $paid, array $step, $order, $result ) {
		if ( true === $result ) {
			self::unschedule( (int) $paid['id'], (int) $step['id'] );
			self::mark( $paid, $step['id'], 'yes', (string) $order->get_id(), (int) $order->get_id() );
			return 'yes';
		}
		if ( is_wp_error( $result ) ) {
			self::unschedule( (int) $paid['id'], (int) $step['id'] );
			Orders::failed( Store_Woo::KEY, (int) $order->get_id() );
			$order->update_status( 'cancelled', __( 'The one-click offer was not paid:', 'aluleth-funnels' ) . ' ' . $result->get_error_message() );
			self::mark( $paid, $step['id'], 'failed', $result->get_error_message(), (int) $order->get_id() );
			return $result;
		}
		self::mark( $paid, $step['id'], 'pending', (string) $order->get_id(), (int) $order->get_id() );
		return 'pending';
	}

	/**
	 * Makes the offer's order (the product at the offer price, the buyer's addresses).
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return \WC_Order|\WP_Error
	 */
	private static function make_order( array $paid, array $step ) {
		$main    = $paid['order'];
		$product = wc_get_product( (int) $step['products'][0]['id'] );
		// The offer is priced for this buyer as WooCommerce prices the product in their cart:
		// the original order's tax address and tax exemption, the shop's tax settings and classes.
		$quote = self::prices( $paid, $step );
		if ( ! $quote ) {
			return new \WP_Error( 'alfn_order', __( 'The order for the offer could not be made.', 'aluleth-funnels' ) );
		}
		try {
			$order = wc_create_order(
				array(
					'customer_id' => (int) $main->get_customer_id(),
					'created_via' => 'aluleth-funnels',
				)
			);
			if ( is_wp_error( $order ) ) {
				return new \WP_Error( 'alfn_order', __( 'The order for the offer could not be made.', 'aluleth-funnels' ) );
			}
			$order->set_address( $main->get_address( 'billing' ), 'billing' );
			$order->set_address( $main->get_address( 'shipping' ), 'shipping' );
			// The original purchase's tax exemption goes with the offer, so WooCommerce keeps it
			// when the order is recalculated (Edit order › Recalculate) or refunded.
			$order->update_meta_data( 'is_vat_exempt', $quote['exempt'] ? 'yes' : 'no' );
			$order->add_product(
				$product,
				1,
				array(
					'subtotal' => $quote['net'],
					'total'    => $quote['net'],
				)
			);
			foreach ( $order->get_items() as $item ) {
				// The order's own copy of the line (the one its totals read).
				$item->set_taxes(
					$quote['taxes'] ? array(
						'subtotal' => $quote['taxes'],
						'total'    => $quote['taxes'],
					) : false
				);
			}
			$order->set_currency( $main->get_currency() );
			$order->set_payment_method( $main->get_payment_method() );
			$order->set_payment_method_title( $main->get_payment_method_title() );
			$order->set_customer_ip_address( $main->get_customer_ip_address() );
			$order->update_meta_data( '_aluleth_funnel', (int) $step['funnel'] );
			$order->update_meta_data( '_aluleth_funnel_step', (int) $step['id'] );
			$order->update_meta_data( '_aluleth_offer_of', (int) $main->get_id() );
			$order->update_taxes();
			$order->calculate_totals( false );
			/* translators: 1: step name, 2: order number. */
			$order->add_order_note( sprintf( __( 'One-click offer “%1$s”, after order #%2$s.', 'aluleth-funnels' ), $step['title'], $main->get_order_number() ) );
			if ( $quote['exempt'] ) {
				$order->add_order_note( __( 'No tax: the order before it was tax exempt.', 'aluleth-funnels' ) );
			}
			$order->save();
		} catch ( \Throwable $e ) {
			if ( isset( $order ) && $order instanceof \WC_Order && $order->get_id() ) {
				$order->delete( true );
			}
			return new \WP_Error( 'alfn_order', __( 'The order for the offer could not be made.', 'aluleth-funnels' ) );
		}
		// The amount charged is the one the offer page showed (with its tax): never charge another one.
		if ( (int) round( (float) $order->get_total() * 100 ) !== (int) round( $quote['total'] * 100 ) ) {
			$order->delete( true );
			return new \WP_Error( 'alfn_order', __( 'The order for the offer could not be made.', 'aluleth-funnels' ) );
		}
		Orders::created( Store_Woo::KEY, (int) $order->get_id(), $step, (int) round( (float) $order->get_total() * 100 ), strtoupper( (string) $main->get_currency() ), 0, (int) $main->get_id() );
		return $order;
	}

	/**
	 * Whether an order is tax exempt (set by WooCommerce at checkout from the customer,
	 * for example by a VAT number plugin; filter woocommerce_order_is_vat_exempt).
	 *
	 * @param \WC_Order $order Order.
	 * @return bool
	 */
	public static function exempt( $order ) {
		return (bool) apply_filters( 'woocommerce_order_is_vat_exempt', 'yes' === $order->get_meta( 'is_vat_exempt' ), $order );
	}

	/**
	 * What the offer costs the buyer of an order, worked out as WooCommerce works out the
	 * product's line in that buyer's cart (WC_Cart_Totals):
	 * - the tax rates of the original order's tax address (WC_Order::get_taxable_location());
	 * - prices entered with tax: a tax-exempt buyer pays the price without the shop's base tax,
	 *   other buyers pay the same price everywhere (filter woocommerce_adjust_non_base_location_prices);
	 * - a tax-exempt order: no tax on the offer.
	 * The offer's share of the price is the one set in the funnel (percent, amount off, fixed price),
	 * taken from the price this buyer sees, so the page, the order and the payment agree.
	 *
	 * @param array $paid Order (with the WooCommerce order).
	 * @param array $step Offer step.
	 * @return array|null regular, price (cents, as shown), net, taxes (rate id => tax), tax, total, exempt, incl (shown with tax).
	 */
	public static function prices( array $paid, array $step ) {
		$main    = isset( $paid['order'] ) ? $paid['order'] : null;
		$product = $step['products'] ? wc_get_product( (int) $step['products'][0]['id'] ) : null;
		if ( ! $main instanceof \WC_Order || ! $product || ! Store_Woo::product( $product->get_id() ) ) {
			return null;
		}
		$entered = (float) $product->get_price( 'edit' );
		$full    = self::quote( $main, $product, $entered );
		$incl    = 'incl' === get_option( 'woocommerce_tax_display_shop' );
		$regular = (int) round( ( $incl ? $full['total'] : $full['net'] ) * 100 );
		if ( $regular < 1 ) {
			return null;
		}
		$set   = Upsell::offer( isset( $step['offer'] ) ? $step['offer'] : array() );
		$offer = Upsell::price( $regular, $set );
		// A percentage applies to the price as entered; an amount or a fixed price is the price shown.
		$share = 'percent' === $set['mode'] ? ( 100 - $set['value'] ) / 100 : $offer / $regular;
		$price = (float) wc_format_decimal( $entered * $share, wc_get_price_decimals() );
		$quote = self::quote( $main, $product, $price );
		return array_merge(
			$quote,
			array(
				'regular' => $regular,
				'price'   => (int) round( ( $incl ? $quote['total'] : $quote['net'] ) * 100 ),
				'incl'    => $incl,
			)
		);
	}

	/**
	 * One product line for the buyer of an order (see prices()).
	 *
	 * @param \WC_Order   $main    Original order.
	 * @param \WC_Product $product Product.
	 * @param float       $price   Price as entered in the shop (with or without tax).
	 * @return array{net: float, taxes: array<int, float>, tax: float, total: float, exempt: bool}
	 */
	private static function quote( $main, $product, $price ) {
		$exempt   = self::exempt( $main );
		$decimals = wc_get_price_decimals();
		$price    = (float) $price;
		$incl     = wc_prices_include_tax();
		$taxes    = array();
		if ( wc_tax_enabled() && $product->is_taxable() ) {
			$rates = \WC_Tax::get_rates_from_location( $product->get_tax_class(), self::location( $main ) );
			if ( $incl ) {
				$adjust = apply_filters( 'woocommerce_adjust_non_base_location_prices', true );
				$base   = \WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) );
				if ( $exempt ) {
					// WC_Cart_Totals::remove_item_base_taxes(): the price without the tax it holds.
					$price = round( $price - array_sum( \WC_Tax::calc_tax( $price, $adjust ? $base : $rates, true ) ), $decimals );
					$incl  = false;
				} elseif ( $adjust && $rates !== $base ) {
					// WC_Cart_Totals::adjust_non_base_location_price(): the base tax swapped for the buyer's.
					$net   = $price - array_sum( \WC_Tax::calc_tax( $price, $base, true ) );
					$price = round( $net + array_sum( \WC_Tax::calc_tax( $net, $rates, false ) ), $decimals );
				}
			}
			if ( ! $exempt ) {
				$taxes = array_map(
					static function ( $tax ) {
						return (float) wc_round_tax_total( $tax );
					},
					\WC_Tax::calc_tax( $price, $rates, $incl )
				);
				$taxes = array_filter( $taxes );
			}
		}
		$tax = array_sum( $taxes );
		$net = round( $incl ? $price - $tax : $price, $decimals );
		return array(
			'net'    => $net,
			'taxes'  => $taxes,
			'tax'    => round( $tax, $decimals ),
			'total'  => round( $net + $tax, $decimals ),
			'exempt' => $exempt,
		);
	}

	/**
	 * Tax address of the original order (as WooCommerce taxes it: billing, shipping or the shop,
	 * the shop for local pickup).
	 *
	 * @param \WC_Order $main Original order.
	 * @return string[] country, state, postcode, city.
	 */
	private static function location( $main ) {
		if ( method_exists( $main, 'get_taxable_location' ) ) {
			$l = $main->get_taxable_location();
			return array( (string) $l['country'], (string) $l['state'], (string) $l['postcode'], (string) $l['city'] );
		}
		$based = get_option( 'woocommerce_tax_based_on' );
		if ( 'base' === $based ) {
			return array( WC()->countries->get_base_country(), WC()->countries->get_base_state(), WC()->countries->get_base_postcode(), WC()->countries->get_base_city() );
		}
		if ( 'shipping' === $based && $main->get_shipping_country() ) {
			return array( $main->get_shipping_country(), $main->get_shipping_state(), $main->get_shipping_postcode(), $main->get_shipping_city() );
		}
		return array( $main->get_billing_country(), $main->get_billing_state(), $main->get_billing_postcode(), $main->get_billing_city() );
	}

	/**
	 * A check of an offer payment ten minutes later.
	 *
	 * @param int $paid_id Order id.
	 * @param int $step    Step id.
	 * @return void
	 */
	private static function schedule( $paid_id, $step ) {
		if ( ! wp_next_scheduled( 'aluleth_funnels_woo_offer_check', array( (int) $paid_id, (int) $step ) ) ) {
			wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, 'aluleth_funnels_woo_offer_check', array( (int) $paid_id, (int) $step ) );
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
		wp_clear_scheduled_hook( 'aluleth_funnels_woo_offer_check', array( (int) $paid_id, (int) $step ) );
	}

	/**
	 * The later check: an offer asked for but not confirmed is asked again
	 * with the same request (the provider answers it once).
	 *
	 * @param int $paid_id Order id.
	 * @param int $step_id Step id.
	 * @return void
	 */
	public static function check( $paid_id, $step_id ) {
		try {
			$main = wc_get_order( (int) $paid_id );
			$step = Funnels::step( (int) $step_id );
			if ( ! $main || ! $step ) {
				return;
			}
			$chargers = self::chargers();
			$method   = (string) $main->get_payment_method();
			$paid     = array(
				'id'           => (int) $main->get_id(),
				'store'        => Store_Woo::KEY,
				'ref'          => array(),
				'method'       => $method,
				'method_label' => isset( $chargers[ $method ] ) ? $chargers[ $method ]['label'] : (string) $main->get_payment_method_title(),
				'order'        => $main,
			);
			$state    = self::state( $paid, $step['id'] );
			if ( ! in_array( $state['answer'], array( 'charging', 'pending' ), true ) || ! $state['order'] ) {
				return;
			}
			$order = wc_get_order( $state['order'] );
			if ( ! $order ) {
				return;
			}
			if ( $order->is_paid() ) {
				self::mark( $paid, $step['id'], 'yes', (string) $order->get_id(), (int) $order->get_id() );
				return;
			}
			if ( ! $order->has_status( array( 'pending', 'on-hold' ) ) || ! isset( $chargers[ $method ] ) ) {
				return;
			}
			$made = $order->get_date_created();
			if ( ! $made || time() - $made->getTimestamp() > 3 * HOUR_IN_SECONDS ) {
				// Too late to send the same request again safely: the team checks it with the provider.
				$order->add_order_note( __( 'The payment provider has still not confirmed this payment. Check it in your payment account before sending anything.', 'aluleth-funnels' ) );
				return;
			}
			$result = self::PPCP === $method && '' !== (string) $order->get_meta( '_ppcp_paypal_order_id' )
				? self::paypal_lookup( $order )
				: call_user_func( $chargers[ $method ]['charge'], $paid, $order, $step );
			if ( 'pending' === $result && 'pending' === $state['answer'] ) {
				$order->add_order_note( __( 'The payment provider has still not confirmed this payment. Check it in your payment account before sending anything.', 'aluleth-funnels' ) );
				return;
			}
			if ( 'pending' === self::settle( $paid, $step, wc_get_order( $order->get_id() ), $result ) ) {
				self::schedule( (int) $paid['id'], (int) $step['id'] );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * An offer order was paid (also when the provider confirms it later).
	 *
	 * @param \WC_Order $order Paid order.
	 * @return void
	 */
	public static function confirmed( $order ) {
		$main_id = (int) $order->get_meta( '_aluleth_offer_of' );
		$step_id = (int) $order->get_meta( '_aluleth_funnel_step' );
		if ( ! $main_id || ! $step_id ) {
			return;
		}
		$paid  = array(
			'id'    => $main_id,
			'order' => wc_get_order( $main_id ),
		);
		$state = self::state( $paid, $step_id );
		if ( in_array( $state['answer'], array( 'charging', 'pending', 'failed' ), true ) && $state['order'] === (int) $order->get_id() ) {
			self::unschedule( $main_id, $step_id );
			self::mark( $paid, $step_id, 'yes', (string) $order->get_id(), (int) $order->get_id() );
		}
	}

	/**
	 * Saved PayPal account of an order: token, '' none, null when PayPal
	 * could not be asked right now.
	 *
	 * @param \WC_Order $wc Order.
	 * @return string|null
	 */
	private static function paypal_token( $wc ) {
		$key  = 'alfn_wc_vault_' . (int) $wc->get_id();
		$kept = get_transient( $key );
		if ( false !== $kept ) {
			return '-' === $kept ? '' : (string) $kept;
		}
		$paypal_id = (string) $wc->get_meta( '_ppcp_paypal_order_id' );
		$container = self::ppcp();
		if ( '' === $paypal_id || ! $container ) {
			set_transient( $key, '-', Upsell::HOURS * HOUR_IN_SECONDS );
			return '';
		}
		try {
			$order = $container->get( 'api.endpoint.order' )->order( $paypal_id );
		} catch ( \Throwable $e ) {
			return null;
		}
		$token = self::token_of( $order );
		set_transient( $key, '' !== $token ? $token : '-', Upsell::HOURS * HOUR_IN_SECONDS );
		return $token;
	}

	/**
	 * PayPal: ready when PayPal kept the buyer's account at checkout.
	 *
	 * @param array $paid Order.
	 * @return true|\WP_Error
	 */
	public static function paypal_ready( array $paid ) {
		$token = self::paypal_token( $paid['order'] );
		if ( null === $token ) {
			return new \WP_Error( 'alfn_unsure', __( 'PayPal could not be asked right now.', 'aluleth-funnels' ) );
		}
		if ( '' === $token ) {
			return new \WP_Error( 'alfn_vault', __( 'PayPal did not keep this buyer’s PayPal account (paid by card, refused in PayPal, or your PayPal account can not keep payment methods).', 'aluleth-funnels' ) );
		}
		return true;
	}

	/**
	 * Request id of the offer order's payment (the same for a repeated request).
	 *
	 * @var string
	 */
	private static $request_id = '';

	/**
	 * Gives our payment request its id and more time.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  Address.
	 * @return array
	 */
	public static function request_args( $args, $url ) {
		if ( '' !== self::$request_id && false !== strpos( (string) $url, '/v2/checkout/orders' ) && isset( $args['method'] ) && 'POST' === $args['method'] ) {
			$args['headers']['PayPal-Request-Id'] = self::$request_id;
			$args['timeout']                      = max( isset( $args['timeout'] ) ? (float) $args['timeout'] : 5, 30 );
		}
		return $args;
	}

	/**
	 * Offers are always taken at once (not authorized for later).
	 *
	 * @return string
	 */
	public static function capture_intent() {
		return 'CAPTURE';
	}

	/**
	 * PayPal: charges the kept account through PayPal Payments' API client.
	 *
	 * @param array     $paid  Order.
	 * @param \WC_Order $order Offer order.
	 * @param array     $step  Offer step.
	 * @return true|string|\WP_Error true = paid, 'pending' = not confirmed yet.
	 */
	public static function paypal_charge( array $paid, $order, array $step ) {
		$token     = self::paypal_token( $paid['order'] );
		$container = self::ppcp();
		if ( ! $token || ! $container ) {
			return null === $token || ! $container ? 'pending' : new \WP_Error( 'alfn_vault', __( 'PayPal did not keep this buyer’s PayPal account.', 'aluleth-funnels' ) );
		}
		self::$request_id = 'alfn_offer_wc_' . $order->get_id() . '_' . substr( md5( (string) $order->get_order_key() ), 0, 12 );
		add_filter( 'ppcp_request_args', array( __CLASS__, 'request_args' ), 99, 2 );
		add_filter( 'woocommerce_paypal_payments_order_intent', array( __CLASS__, 'capture_intent' ), 99 );
		try {
			$unit     = $container->get( 'api.factory.purchase-unit' )->from_wc_order( $order );
			$source   = new \WooCommerce\PayPalCommerce\ApiClient\Entity\PaymentSource( 'paypal', (object) array( 'vault_id' => $token ) );
			$shipping = 'NO_SHIPPING';
			if ( $container->has( 'api.factory.shipping-preference' ) ) {
				$shipping = (string) $container->get( 'api.factory.shipping-preference' )->from_state( $unit, 'renewal' );
			}
			$paypal = $container->get( 'api.endpoint.order' )->create( array( $unit ), $shipping, null, '', array(), $source );
		} catch ( \Throwable $e ) {
			$paypal = $e;
		}
		remove_filter( 'ppcp_request_args', array( __CLASS__, 'request_args' ), 99 );
		remove_filter( 'woocommerce_paypal_payments_order_intent', array( __CLASS__, 'capture_intent' ), 99 );
		self::$request_id = '';
		if ( $paypal instanceof \Throwable ) {
			return self::refused( $paypal ) ? new \WP_Error( 'alfn_paypal', $paypal->getMessage() ) : 'pending';
		}
		return self::paypal_result( $order, $paypal, $container );
	}

	/**
	 * Asks PayPal how an offer order's payment stands (the PayPal order is known).
	 *
	 * @param \WC_Order $order Offer order.
	 * @return true|string|\WP_Error
	 */
	private static function paypal_lookup( $order ) {
		$container = self::ppcp();
		if ( ! $container ) {
			return 'pending';
		}
		try {
			$paypal = $container->get( 'api.endpoint.order' )->order( (string) $order->get_meta( '_ppcp_paypal_order_id' ) );
		} catch ( \Throwable $e ) {
			return 'pending';
		}
		return self::paypal_result( $order, $paypal, $container );
	}

	/**
	 * Records a PayPal order on the offer order and says how its payment stands.
	 *
	 * @param \WC_Order $order     Offer order.
	 * @param object    $paypal    PayPal order.
	 * @param object    $container PayPal Payments' services.
	 * @return true|string|\WP_Error
	 */
	private static function paypal_result( $order, $paypal, $container ) {
		$units = $paypal->purchase_units();
		$unit  = $units ? $units[0] : null;
		if ( ! $unit || (string) $unit->custom_id() !== (string) $order->get_id() ) {
			return 'pending';
		}
		$payments = $unit->payments();
		$captures = $payments ? $payments->captures() : array();
		$capture  = $captures ? $captures[0] : null;
		// Fresh: PayPal's webhook may have dealt with the order meanwhile.
		$order = wc_get_order( $order->get_id() );
		$order->update_meta_data( '_ppcp_paypal_order_id', $paypal->id() );
		$order->update_meta_data( '_ppcp_paypal_intent', 'CAPTURE' );
		try {
			if ( $container->has( 'settings.environment' ) ) {
				$order->update_meta_data( '_ppcp_paypal_payment_mode', $container->get( 'settings.environment' )->is_sandbox() ? 'sandbox' : 'live' );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		$status = $capture ? strtoupper( (string) $capture->status()->name() ) : '';
		if ( $order->is_paid() ) {
			$order->save();
			return true;
		}
		if ( 'COMPLETED' === $status ) {
			$order->save();
			$order->payment_complete( $capture->id() );
			return true;
		}
		if ( $capture ) {
			$order->set_transaction_id( $capture->id() );
		}
		$order->save();
		if ( 'PENDING' === $status ) {
			return 'pending';
		}
		if ( ! $capture ) {
			// PayPal answered without a readable capture: only a clear "not completed" is a failure.
			$order_status = is_object( $paypal->status() ) ? strtoupper( (string) $paypal->status()->name() ) : '';
			if ( in_array( $order_status, array( 'VOIDED', 'PAYER_ACTION_REQUIRED' ), true ) ) {
				/* translators: %s: PayPal status. */
				return new \WP_Error( 'alfn_paypal', sprintf( __( 'PayPal did not take the payment (status: %s).', 'aluleth-funnels' ), $order_status ) );
			}
			return 'pending';
		}
		/* translators: %s: PayPal status. */
		return new \WP_Error( 'alfn_paypal', sprintf( __( 'PayPal did not take the payment (status: %s).', 'aluleth-funnels' ), $status ) );
	}

	/**
	 * Whether a PayPal Payments error is a clear "no" from PayPal.
	 *
	 * @param \Throwable $error Error.
	 * @return bool
	 */
	private static function refused( $error ) {
		if ( ! $error instanceof \WooCommerce\PayPalCommerce\ApiClient\Exception\PayPalApiException ) {
			return false; // No answer from PayPal: the payment may still go through.
		}
		$code = (int) $error->status_code();
		if ( $code < 400 || $code >= 500 || in_array( $code, array( 408, 409, 429 ), true ) ) {
			return false;
		}
		// A duplicate invoice id means an earlier request for this very order may have been paid.
		return ! $error->has_detail( 'PREVIOUS_REQUEST_IN_PROGRESS' ) && ! $error->has_detail( 'DUPLICATE_REQUEST_ID' ) && ! $error->has_detail( 'DUPLICATE_INVOICE_ID' );
	}

	/**
	 * Payment methods and whether they charge offers in one click.
	 *
	 * @return array<int, array{label: string, ok: bool, text: string}>
	 */
	public static function methods() {
		$out      = array();
		$chargers = self::chargers();
		if ( ! self::ppcp() ) {
			$out[] = array(
				'label' => 'WooCommerce PayPal Payments',
				'ok'    => false,
				'text'  => __( 'Install and connect WooCommerce PayPal Payments to charge offers with PayPal.', 'aluleth-funnels' ),
			);
		} elseif ( ! self::ppcp_on() ) {
			$out[] = array(
				'label' => 'PayPal (WooCommerce PayPal Payments)',
				'ok'    => false,
				'text'  => __( 'Connect your PayPal account and turn PayPal on in WooCommerce › Settings › Payments.', 'aluleth-funnels' ),
			);
		} elseif ( ! self::vaulting() ) {
			$out[] = array(
				'label' => 'PayPal (WooCommerce PayPal Payments)',
				'ok'    => false,
				'text'  => __( 'Your PayPal account can not keep buyers’ PayPal accounts yet (ask PayPal to turn on vaulting, also called reference transactions).', 'aluleth-funnels' ),
			);
		} else {
			$out[] = array(
				'label' => 'PayPal (WooCommerce PayPal Payments)',
				'ok'    => true,
				'text'  => __( 'Yes, for buyers who pay with their PayPal account button (PayPal asks them to keep it for this shop). Card buyers are never asked to make a PayPal account; they skip the offer.', 'aluleth-funnels' ),
			);
		}
		$out[] = array(
			'label' => 'Stripe, WooPayments',
			'ok'    => false,
			'text'  => __( 'Coming in a next version.', 'aluleth-funnels' ),
		);
		$out[] = array(
			'label' => __( 'Bank transfer, cash on delivery and others', 'aluleth-funnels' ),
			'ok'    => false,
			'text'  => __( 'They can not charge again without the buyer: the offer is skipped.', 'aluleth-funnels' ),
		);
		foreach ( $chargers as $key => $charger ) {
			if ( self::PPCP !== $key ) {
				$out[] = array(
					'label' => (string) $charger['label'],
					'ok'    => true,
					'text'  => __( 'Yes (added by another plugin).', 'aluleth-funnels' ),
				);
			}
		}
		return $out;
	}
}
