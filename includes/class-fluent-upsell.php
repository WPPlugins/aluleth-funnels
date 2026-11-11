<?php
/**
 * One-click offers in FluentCart funnels.
 *
 * PayPal: when the step after a checkout is an offer, the checkout asks
 * PayPal to keep the buyer's PayPal account for this shop (FluentCart's own
 * Vault support; the buyer agrees in PayPal's window). The offer is then a
 * separate FluentCart order, charged to that account through FluentCart's
 * own PayPal code, and confirmed like any other PayPal payment.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

use FluentCart\App\Models\Order;
use FluentCart\App\Models\OrderAddress;
use FluentCart\App\Models\OrderItem;
use FluentCart\App\Models\OrderTransaction;

defined( 'ABSPATH' ) || exit;

/**
 * Fluent_Upsell.
 */
final class Fluent_Upsell {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'fluent_cart/payments/paypal_vault_one_time', array( __CLASS__, 'vault' ), 20, 2 );
		add_action( 'aluleth_funnels_offer_check', array( __CLASS__, 'check' ), 10, 2 );
		add_action( 'fluent_cart/checkout_form_opening', array( __CLASS__, 'print_funding' ), 30 );
	}

	/**
	 * Checkout followed by an offer: a field that says which PayPal button the
	 * buyer used. Only the PayPal account button keeps the account for the
	 * offer; card buttons never do (nobody is asked to make a PayPal account).
	 *
	 * @return void
	 */
	public static function print_funding() {
		$step = Front::step();
		if ( ! $step || 'checkout' !== $step['type'] || ! Upsell::follows( $step ) ) {
			return;
		}
		wp_enqueue_script( 'aluleth-funnels-paypal-funding', plugins_url( 'assets/paypal-funding.js', ALULETH_FUNNELS_FILE ), array(), ALULETH_FUNNELS_VERSION, true );
		echo '<input type="hidden" name="alfn_funding" value="">';
	}

	/**
	 * Payment methods that can charge an offer: method key => label, ready
	 * check and charge. Other plugins (or a test) can add one.
	 *
	 * @return array<string, array{label: string, ready: callable, charge: callable}>
	 */
	public static function chargers() {
		$out = array();
		if ( class_exists( '\FluentCart\App\Modules\PaymentMethods\PayPalGateway\API\API' ) && method_exists( '\FluentCart\App\Modules\PaymentMethods\PayPalGateway\Processor', 'settleVaultChargeResponse' ) ) {
			$out['paypal'] = array(
				'label'  => 'PayPal',
				'ready'  => array( __CLASS__, 'paypal_ready' ),
				'charge' => array( __CLASS__, 'paypal_charge' ),
			);
		}
		return (array) apply_filters( 'aluleth_funnels_fluent_offer_chargers', $out );
	}

	/**
	 * Asks PayPal to keep the buyer's account when the next step is an offer.
	 *
	 * @param bool  $vault   Vault already asked for.
	 * @param array $context order, transaction, subscription.
	 * @return bool
	 */
	public static function vault( $vault, $context ) {
		if ( $vault || ! is_array( $context ) || ! empty( $context['subscription'] ) ) {
			return $vault;
		}
		try {
			$order = isset( $context['order'] ) && is_object( $context['order'] ) ? $context['order'] : null;
			if ( ! $order ) {
				return $vault;
			}
			$step = Funnels::step( self::order_step( $order ) );
			if ( ! $step || 'checkout' !== $step['type'] || ! Upsell::follows( $step ) ) {
				return $vault;
			}
			// Only when the buyer chose the PayPal account button: card buyers never have to make an account.
			$funding = isset( $_REQUEST['alfn_funding'] ) ? sanitize_key( wp_unslash( $_REQUEST['alfn_funding'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice inside FluentCart's own checked checkout request.
			if ( 'paypal' !== $funding ) {
				return $vault;
			}
			// FluentCart Pro remembers when this PayPal account refused to keep payment methods.
			if ( class_exists( '\FluentCartPro\App\Modules\SavedPaymentMethods\PayPal\PayPalVaultCapability' ) ) {
				$capability = new \FluentCartPro\App\Modules\SavedPaymentMethods\PayPal\PayPalVaultCapability();
				if ( method_exists( $capability, 'isAvailable' ) && ! $capability->isAvailable() ) {
					return $vault;
				}
			}
			return true;
		} catch ( \Throwable $e ) {
			return $vault;
		}
	}

	/**
	 * Funnel step an order was placed from (its meta, else its cart).
	 *
	 * @param object $order Order.
	 * @return int
	 */
	private static function order_step( $order ) {
		$step = (int) $order->getMeta( '_aluleth_funnel_step' );
		if ( ! $step ) {
			$cart = \FluentCart\App\Models\Cart::query()->where( 'order_id', $order->id )->orderBy( 'created_at', 'DESC' )->first();
			$step = Store_Fluent::cart_step( $cart );
		}
		return $step;
	}

	/**
	 * The order an offer page answers, from its reference (trx_hash).
	 *
	 * @param array $step Offer step.
	 * @param array $src  Query or posted reference.
	 * @return array|null id, store, ref, method, method_label, order.
	 */
	public static function parent( array $step, array $src ) {
		$hash = isset( $src['trx_hash'] ) && is_string( $src['trx_hash'] ) ? sanitize_key( $src['trx_hash'] ) : '';
		if ( '' === $hash ) {
			return null;
		}
		try {
			$trx   = OrderTransaction::query()->where( 'uuid', $hash )->first();
			$order = $trx ? Order::query()->find( (int) $trx->order_id ) : null;
			if ( ! $order || 'paid' !== (string) $order->payment_status ) {
				return null;
			}
			$from = Funnels::step( (int) $order->getMeta( '_aluleth_funnel_step' ) );
			if ( ! $from || $from['funnel'] !== (int) $step['funnel'] || 'checkout' !== $from['type'] ) {
				return null;
			}
			$age = time() - (int) strtotime( (string) $order->created_at . ' UTC' );
			if ( $age > Upsell::HOURS * HOUR_IN_SECONDS ) {
				return null;
			}
			$method   = (string) $order->payment_method;
			$chargers = self::chargers();
			return array(
				'id'           => (int) $order->id,
				'store'        => Store_Fluent::KEY,
				'ref'          => array( 'trx_hash' => $hash ),
				'method'       => $method,
				'method_label' => isset( $chargers[ $method ] ) ? $chargers[ $method ]['label'] : (string) $order->payment_method_title,
				'order'        => $order,
			);
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * The answer already given to an offer ('' none yet).
	 *
	 * @param array $paid Order.
	 * @param int   $step   Step id.
	 * @return string
	 */
	public static function answer( array $paid, $step ) {
		$value = $paid['order']->getMeta( '_aluleth_offer_' . (int) $step );
		return is_array( $value ) && isset( $value['answer'] ) ? (string) $value['answer'] : '';
	}

	/**
	 * Saved answer of an offer: answer and detail.
	 *
	 * @param array $paid Order.
	 * @param int   $step Step id.
	 * @return array{answer: string, detail: string, order: int}
	 */
	private static function state( array $paid, $step ) {
		$value = $paid['order']->getMeta( '_aluleth_offer_' . (int) $step );
		return array(
			'answer' => is_array( $value ) && isset( $value['answer'] ) ? (string) $value['answer'] : '',
			'detail' => is_array( $value ) && isset( $value['detail'] ) ? (string) $value['detail'] : '',
			'order'  => is_array( $value ) && isset( $value['order'] ) ? (int) $value['order'] : 0,
		);
	}

	/**
	 * Records the answer to an offer, with a line in the order's activity.
	 *
	 * Answers: no, skipped, charging (the offer order is made and its payment
	 * is being asked for), pending (asked, the payment provider has not
	 * confirmed yet), yes, failed. The detail is the offer order id (charging,
	 * pending, yes) or a reason.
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
			return; // Already recorded (the payment confirmation came first).
		}
		$paid['order']->updateMeta(
			'_aluleth_offer_' . (int) $step,
			array(
				'answer' => $answer,
				'detail' => Text::cut( (string) $detail, 300 ),
				'order'  => $order_id ? (int) $order_id : $before['order'],
				'at'     => time(),
			)
		);
		// The kept payment method is forgotten once no other offer can follow.
		// A payment confirmed (or refused) later: the buyer already went the "yes" way.
		$way = in_array( $before['answer'], array( 'pending', 'charging' ), true ) ? 'yes' : Upsell::route_answer( $answer );
		if ( in_array( $answer, array( 'yes', 'no', 'failed', 'skipped', 'hidden' ), true ) && ! Upsell::more_after( (int) $step, $way ) ) {
			delete_transient( 'alfn_fc_vault_' . (int) $paid['id'] );
		}
		Orders::answer( Store_Fluent::KEY, (int) $paid['id'], (int) $step, (string) $answer );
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
		if ( isset( $texts[ $answer ] ) && method_exists( $paid['order'], 'addLog' ) ) {
			$paid['order']->addLog( __( 'Aluleth Funnels', 'aluleth-funnels' ), sprintf( $texts[ $answer ], $title ) . ( '' !== $detail && in_array( $answer, array( 'failed', 'skipped' ), true ) ? ' ' . $detail : '' ), 'failed' === $answer ? 'error' : 'info' );
		}
	}

	/**
	 * Tax of the offer line, worked out by FluentCart at the address of the
	 * order it follows (null when the store collects no tax).
	 *
	 * @param object $main      Order the offer follows.
	 * @param object $variation Variation offered.
	 * @param int    $price     Offer price (cents).
	 * @return array|null FluentCart's result (tax_total, exclusive_tax_total, tax_behavior, tax_lines, line_items…).
	 */
	private static function offer_tax( $main, $variation, $price ) {
		if ( ! is_callable( array( '\\FluentCart\\App\\Services\\Tax\\AdminOrderTaxService', 'calculate' ) ) || ! is_callable( array( '\\FluentCart\\App\\Modules\\Tax\\TaxModule', 'isTaxEnabled' ) ) || ! \FluentCart\App\Modules\Tax\TaxModule::isTaxEnabled() ) {
			return null;
		}
		$address = array();
		foreach ( OrderAddress::query()->where( 'order_id', $main->id )->get() as $row ) {
			$address[ (string) $row->type ] = array(
				'country'  => (string) $row->country,
				'state'    => (string) $row->state,
				'city'     => (string) $row->city,
				'postcode' => (string) $row->postcode,
			);
		}
		$settings = ( new \FluentCart\App\Modules\Tax\TaxModule() )->getSettings();
		$basis    = isset( $settings['tax_calculation_basis'] ) ? (string) $settings['tax_calculation_basis'] : 'shipping';
		$where    = \FluentCart\App\Services\Tax\AdminOrderTaxService::resolveAddressForBasis( $basis, isset( $address['billing'] ) ? $address['billing'] : array(), isset( $address['shipping'] ) ? $address['shipping'] : null );
		$result   = \FluentCart\App\Services\Tax\AdminOrderTaxService::calculate(
			array(
				array(
					'post_id'   => (int) $variation->post_id,
					'object_id' => (int) $variation->id,
					'subtotal'  => (int) $price,
					'quantity'  => 1,
				),
			),
			$where
		);
		return is_array( $result ) ? $result : null;
	}

	/**
	 * Price of the offer in cents (0 when the product is not for sale).
	 *
	 * @param array $step Offer step.
	 * @return int
	 */
	public static function offer_price( array $step ) {
		$variation = $step['products'] ? Store_Fluent::variation( $step['products'][0]['id'] ) : null;
		return $variation ? Upsell::price( (int) $variation->item_price, Upsell::offer( isset( $step['offer'] ) ? $step['offer'] : array() ) ) : 0;
	}

	/**
	 * Whether the offer can be charged in one click (true) or why not. The
	 * error code alfn_unsure means "can not tell right now" (nothing is recorded).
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
		$variation = $step['products'] ? Store_Fluent::variation( $step['products'][0]['id'] ) : null;
		if ( ! $variation ) {
			return new \WP_Error( 'alfn_product', __( 'The offered product is not for sale.', 'aluleth-funnels' ) );
		}
		if ( 'subscription' === (string) $variation->payment_type ) {
			return new \WP_Error( 'alfn_product', __( 'Subscriptions can not be offered in one click yet.', 'aluleth-funnels' ) );
		}
		if ( method_exists( $variation, 'canPurchase' ) ) {
			$can = $variation->canPurchase( 1 );
			if ( is_wp_error( $can ) ) {
				return new \WP_Error( 'alfn_product', $can->get_error_message() );
			}
		}
		if ( self::offer_price( $step ) < 1 ) {
			return new \WP_Error( 'alfn_free', __( 'The offer price is 0.', 'aluleth-funnels' ) );
		}
		return call_user_func( $chargers[ $paid['method'] ]['ready'], $paid );
	}

	/**
	 * The buyer said yes: makes the offer's order and charges it (once: a
	 * repeated call goes on with the same order and the same payment request).
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return string|\WP_Error 'yes' (paid), 'pending' (asked, not confirmed yet) or why it failed.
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
			// A request that stopped half way: the same order and payment request again.
			$order = Order::query()->find( $state['order'] );
			$trx   = $order ? OrderTransaction::query()->where( 'order_id', $order->id )->where( 'transaction_type', 'charge' )->orderBy( 'id', 'DESC' )->first() : null;
			if ( ! $order || ! $trx || ! isset( $chargers[ $paid['method'] ] ) ) {
				self::mark( $paid, $step['id'], 'failed', __( 'The order for the offer is missing.', 'aluleth-funnels' ) );
				return new \WP_Error( 'alfn_order', __( 'The order for the offer is missing.', 'aluleth-funnels' ) );
			}
		} else {
			$ready = self::ready( $paid, $step );
			if ( is_wp_error( $ready ) ) {
				if ( 'alfn_unsure' !== $ready->get_error_code() ) {
					self::mark( $paid, $step['id'], 'failed', $ready->get_error_message() );
				}
				return $ready; // Nothing was made or charged.
			}
			$made = self::make_order( $paid, $step );
			if ( is_wp_error( $made ) ) {
				self::mark( $paid, $step['id'], 'failed', $made->get_error_message() );
				return $made;
			}
			list( $order, $trx ) = $made;
			self::mark( $paid, $step['id'], 'charging', (string) $order->id, (int) $order->id );
		}
		// Should this request stop before the end, a check later finishes the job.
		self::schedule( (int) $paid['id'], (int) $step['id'] );
		$result = call_user_func( $chargers[ $paid['method'] ]['charge'], $paid, $order, OrderTransaction::query()->find( (int) $trx->id ), $step );
		return self::settle( $paid, $step, $order, $trx, $result );
	}

	/**
	 * Records what the payment request gave.
	 *
	 * @param array                 $paid   Order.
	 * @param array                 $step   Offer step.
	 * @param object                $order  Offer order.
	 * @param object                $trx    Its transaction.
	 * @param true|string|\WP_Error $result Charger result.
	 * @return string|\WP_Error
	 */
	private static function settle( array $paid, array $step, $order, $trx, $result ) {
		if ( true === $result ) {
			self::unschedule( (int) $paid['id'], (int) $step['id'] );
			self::mark( $paid, $step['id'], 'yes', (string) $order->id, (int) $order->id );
			return 'yes';
		}
		if ( is_wp_error( $result ) ) {
			self::unschedule( (int) $paid['id'], (int) $step['id'] );
			OrderTransaction::query()->where( 'id', (int) $trx->id )->where( 'status', 'pending' )->update( array( 'status' => 'failed' ) );
			if ( method_exists( $order, 'addLog' ) ) {
				$order->addLog( __( 'Aluleth Funnels', 'aluleth-funnels' ), $result->get_error_message(), 'error' );
			}
			Orders::failed( Store_Fluent::KEY, (int) $order->id );
			self::cancel( $order );
			self::mark( $paid, $step['id'], 'failed', $result->get_error_message(), (int) $order->id );
			return $result;
		}
		// Sent, not confirmed: the provider's webhook or the later check confirms it.
		self::mark( $paid, $step['id'], 'pending', (string) $order->id, (int) $order->id );
		return 'pending';
	}

	/**
	 * Cancels an offer order that was not paid, the way FluentCart does it
	 * (the stock set aside for it goes back on sale).
	 *
	 * @param object $order Offer order.
	 * @return void
	 */
	private static function cancel( $order ) {
		$old                   = (string) $order->status;
		$order->status         = 'canceled';
		$order->payment_status = 'failed';
		$order->save();
		try {
			if ( class_exists( '\FluentCart\App\Events\Order\OrderStatusUpdated' ) ) {
				( new \FluentCart\App\Events\Order\OrderStatusUpdated(
					$order,
					$old,
					'canceled',
					true,
					array(
						'title'   => __( 'Order status updated', 'aluleth-funnels' ),
						'content' => __( 'The one-click offer was not paid: order canceled.', 'aluleth-funnels' ),
					),
					'order_status'
				) )->dispatch();
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * Makes the offer's order (with its line, addresses and payment record).
	 *
	 * @param array $paid Order.
	 * @param array $step Offer step.
	 * @return array|\WP_Error [order, transaction].
	 */
	private static function make_order( array $paid, array $step ) {
		global $wpdb;
		$variation = Store_Fluent::variation( $step['products'][0]['id'] );
		$price     = self::offer_price( $step );
		$main      = $paid['order'];
		$kind      = '' !== (string) $variation->fulfillment_type ? (string) $variation->fulfillment_type : 'digital';
		// Taxed as FluentCart taxes the product at the buyer's address (when the store collects tax).
		$tax      = self::offer_tax( $main, $variation, $price );
		$line_tax = $tax && isset( $tax['line_items'][0]['tax_amount'] ) ? (int) $tax['line_items'][0]['tax_amount'] : 0;
		$total    = $price + ( $tax ? (int) $tax['exclusive_tax_total'] : 0 );
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		try {
			$order = Order::query()->create(
				array(
					'status'               => 'pending',
					'type'                 => 'payment',
					'fulfillment_type'     => $kind,
					'shipping_status'      => 'physical' === $kind ? 'unshipped' : '',
					'customer_id'          => (int) $main->customer_id,
					'payment_method'       => (string) $main->payment_method,
					'payment_method_title' => (string) $main->payment_method_title,
					'payment_status'       => 'pending',
					'currency'             => (string) $main->currency,
					'mode'                 => (string) $main->mode,
					'tax_behavior'         => $tax ? (int) $tax['tax_behavior'] : 0,
					'subtotal'             => $price,
					'tax_total'            => $tax ? (int) $tax['tax_total'] : 0,
					'shipping_total'       => 0,
					'total_amount'         => $total,
					'total_paid'           => 0,
					'ip_address'           => (string) $main->ip_address,
					'config'               => array(
						'aluleth_offer_of'   => (int) $main->id,
						'aluleth_offer_step' => (int) $step['id'],
					),
				)
			);
			foreach ( OrderAddress::query()->where( 'order_id', $main->id )->get() as $address ) {
				OrderAddress::query()->create(
					array(
						'order_id'  => $order->id,
						'type'      => $address->type,
						'name'      => $address->name,
						'address_1' => $address->address_1,
						'address_2' => $address->address_2,
						'city'      => $address->city,
						'state'     => $address->state,
						'postcode'  => $address->postcode,
						'country'   => $address->country,
						'meta'      => $address->meta,
					)
				);
			}
			OrderItem::query()->create(
				array(
					'order_id'         => $order->id,
					'post_id'          => (int) $variation->post_id,
					'object_id'        => (int) $variation->id,
					'post_title'       => (string) $variation->product->post_title,
					'title'            => (string) $variation->variation_title,
					'fulfillment_type' => $kind,
					'payment_type'     => 'onetime',
					'quantity'         => 1,
					'unit_price'       => $price,
					'subtotal'         => $price,
					'tax_amount'       => $line_tax,
					'discount_total'   => 0,
					'line_total'       => $price,
					'line_meta'        => $tax && isset( $tax['line_items'][0]['line_meta'] ) ? (array) $tax['line_items'][0]['line_meta'] : array(),
					'other_info'       => array( 'aluleth_offer' => (int) $step['id'] ),
				)
			);
			$trx = OrderTransaction::query()->create(
				array(
					'order_id'         => $order->id,
					'order_type'       => 'payment',
					'transaction_type' => 'charge',
					'payment_method'   => (string) $main->payment_method,
					'payment_mode'     => (string) $main->mode,
					'status'           => 'pending',
					'currency'         => (string) $main->currency,
					'total'            => $total,
					'meta'             => array( 'aluleth_offer_of' => (int) $main->id ),
				)
			);
			$order->updateMeta( '_aluleth_funnel_step', (int) $step['id'] );
			$order->updateMeta( '_aluleth_offer_of', (int) $main->id );
			if ( $tax && is_callable( array( '\\FluentCart\\App\\Modules\\Tax\\TaxModule', 'persistTaxRates' ) ) ) {
				\FluentCart\App\Modules\Tax\TaxModule::persistTaxRates( (int) $order->id, (array) $tax['tax_lines'], array( 'country' => (string) $tax['tax_country'] ) );
			}
			$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return new \WP_Error( 'alfn_order', __( 'The order for the offer could not be made.', 'aluleth-funnels' ) );
		}
		Orders::created( Store_Fluent::KEY, (int) $order->id, $step, $total, strtoupper( (string) $main->currency ), 0, (int) $main->id );
		if ( method_exists( $order, 'addLog' ) ) {
			/* translators: 1: step name, 2: order number. */
			$order->addLog( __( 'Aluleth Funnels', 'aluleth-funnels' ), sprintf( __( 'One-click offer “%1$s”, after order #%2$s.', 'aluleth-funnels' ), $step['title'], (string) ( $main->invoice_no ? $main->invoice_no : $main->id ) ) );
		}
		// Like an order from the checkout: stock is set aside, other plugins hear of it.
		try {
			if ( class_exists( '\FluentCart\App\Events\Order\OrderCreated' ) ) {
				$customer = class_exists( '\FluentCart\App\Models\Customer' ) && $main->customer_id ? \FluentCart\App\Models\Customer::query()->find( (int) $main->customer_id ) : null;
				( new \FluentCart\App\Events\Order\OrderCreated( $order, null, $customer, $trx ) )->dispatch();
			}
		} catch ( \Throwable $e ) {
			unset( $e ); // The order stands; only the news of it was lost.
		}
		return array( $order, $trx );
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
	 * The later check: an offer whose payment was asked for but not confirmed
	 * is asked again with the same request (the provider answers it once).
	 *
	 * @param int $paid_id Order id.
	 * @param int $step_id Step id.
	 * @return void
	 */
	public static function check( $paid_id, $step_id ) {
		try {
			$main = Order::query()->find( (int) $paid_id );
			$step = Funnels::step( (int) $step_id );
			if ( ! $main || ! $step ) {
				return;
			}
			$chargers = self::chargers();
			$paid     = array(
				'id'           => (int) $main->id,
				'store'        => Store_Fluent::KEY,
				'ref'          => array(),
				'method'       => (string) $main->payment_method,
				'method_label' => isset( $chargers[ (string) $main->payment_method ] ) ? $chargers[ (string) $main->payment_method ]['label'] : (string) $main->payment_method_title,
				'order'        => $main,
			);
			$state    = self::state( $paid, $step['id'] );
			if ( ! in_array( $state['answer'], array( 'charging', 'pending' ), true ) || ! $state['order'] ) {
				return;
			}
			$order = Order::query()->find( $state['order'] );
			$trx   = $order ? OrderTransaction::query()->where( 'order_id', $order->id )->where( 'transaction_type', 'charge' )->orderBy( 'id', 'DESC' )->first() : null;
			if ( ! $order || ! $trx ) {
				return;
			}
			if ( 'succeeded' === (string) $trx->status ) {
				self::mark( $paid, $step['id'], 'yes', (string) $order->id, (int) $order->id );
				return;
			}
			if ( 'pending' !== (string) $trx->status || ! isset( $chargers[ $paid['method'] ] ) ) {
				return;
			}
			if ( time() - (int) strtotime( (string) $order->created_at . ' UTC' ) > 3 * HOUR_IN_SECONDS ) {
				// Too late to send the same request again safely: the team checks it with the provider.
				if ( method_exists( $order, 'addLog' ) ) {
					$order->addLog( __( 'Aluleth Funnels', 'aluleth-funnels' ), __( 'The payment provider has still not confirmed this payment. Check it in your payment account before sending anything.', 'aluleth-funnels' ), 'error' );
				}
				return;
			}
			$result = call_user_func( $chargers[ $paid['method'] ]['charge'], $paid, $order, $trx, $step );
			if ( 'pending' === $result && 'pending' === $state['answer'] ) {
				// Still not confirmed after a second try: the store team checks it with the provider.
				if ( method_exists( $order, 'addLog' ) ) {
					$order->addLog( __( 'Aluleth Funnels', 'aluleth-funnels' ), __( 'The payment provider has still not confirmed this payment. Check it in your payment account before sending anything.', 'aluleth-funnels' ), 'error' );
				}
				return;
			}
			$done = self::settle( $paid, $step, $order, $trx, $result );
			if ( 'pending' === $done ) {
				self::schedule( (int) $paid['id'], (int) $step['id'] );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * An offer order was paid (also when the payment provider confirms it
	 * later): its answer becomes "yes".
	 *
	 * @param object $order Paid order.
	 * @return void
	 */
	public static function confirmed( $order ) {
		$main_id = (int) $order->getMeta( '_aluleth_offer_of' );
		$step_id = (int) $order->getMeta( '_aluleth_funnel_step' );
		$main    = $main_id ? Order::query()->find( $main_id ) : null;
		if ( ! $main || ! $step_id ) {
			return;
		}
		$paid  = array(
			'id'    => (int) $main->id,
			'order' => $main,
		);
		$state = self::state( $paid, $step_id );
		if ( in_array( $state['answer'], array( 'charging', 'pending', 'failed' ), true ) && $state['order'] === (int) $order->id ) {
			self::unschedule( (int) $main->id, $step_id );
			self::mark( $paid, $step_id, 'yes', (string) $order->id, (int) $order->id );
		}
	}

	/**
	 * Saved PayPal account of an order: the token, '' when PayPal kept none,
	 * or null when PayPal could not be asked right now. Asked once, then kept
	 * for the time of the offer.
	 *
	 * @param object $order Order.
	 * @return string|null
	 */
	private static function paypal_token( $order ) {
		$key  = 'alfn_fc_vault_' . (int) $order->id;
		$kept = get_transient( $key );
		if ( false !== $kept ) {
			return '-' === $kept ? '' : (string) $kept;
		}
		$token = '';
		$trx   = OrderTransaction::query()->where( 'order_id', $order->id )->where( 'transaction_type', 'charge' )->where( 'status', 'succeeded' )->orderBy( 'id', 'DESC' )->first();
		$meta  = $trx && is_array( $trx->meta ) ? $trx->meta : array();
		if ( ! empty( $meta['paypal_order_id'] ) ) {
			$found = \FluentCart\App\Modules\PaymentMethods\PayPalGateway\API\API::verifyPayment( (string) $meta['paypal_order_id'] );
			if ( ! is_array( $found ) ) {
				return null; // Not a "no": PayPal did not answer.
			}
			if ( isset( $found['payment_source']['paypal']['attributes']['vault']['id'] ) ) {
				$status = isset( $found['payment_source']['paypal']['attributes']['vault']['status'] ) ? strtoupper( (string) $found['payment_source']['paypal']['attributes']['vault']['status'] ) : 'VAULTED';
				if ( 'VAULTED' === $status || 'APPROVED' === $status ) {
					$token = (string) $found['payment_source']['paypal']['attributes']['vault']['id'];
				}
			}
		}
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
	 * Gives PayPal requests more time while an offer is charged.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  Address.
	 * @return array
	 */
	public static function paypal_timeout( $args, $url ) {
		if ( false !== strpos( (string) $url, '.paypal.com/' ) ) {
			$args['timeout'] = max( isset( $args['timeout'] ) ? (float) $args['timeout'] : 5, 30 );
		}
		return $args;
	}

	/**
	 * Whether a PayPal error is a clear "no" (PayPal answered and refused),
	 * rather than no answer or a PayPal outage (the payment may have gone through).
	 *
	 * @param \WP_Error $error Error.
	 * @return bool
	 */
	private static function paypal_refused( $error ) {
		$body = $error->get_error_data();
		if ( ! is_array( $body ) ) {
			return false;
		}
		$name = isset( $body['name'] ) ? strtoupper( (string) $body['name'] ) : '';
		if ( '' === $name || in_array( $name, array( 'INTERNAL_SERVER_ERROR', 'SERVICE_UNAVAILABLE', 'RATE_LIMIT_REACHED' ), true ) ) {
			return false;
		}
		foreach ( isset( $body['details'] ) && is_array( $body['details'] ) ? $body['details'] : array() as $detail ) {
			$issue = is_array( $detail ) && isset( $detail['issue'] ) ? strtoupper( (string) $detail['issue'] ) : '';
			if ( in_array( $issue, array( 'PREVIOUS_REQUEST_IN_PROGRESS', 'DUPLICATE_REQUEST_ID' ), true ) ) {
				return false; // The first request may still go through.
			}
		}
		return true;
	}

	/**
	 * PayPal: charges the kept account through FluentCart's PayPal code. The
	 * request id makes PayPal answer a repeated request with the first answer.
	 *
	 * @param array  $paid  Order.
	 * @param object $order Offer order.
	 * @param object $trx   Its transaction.
	 * @param array  $step  Offer step.
	 * @return true|string|\WP_Error true = paid, 'pending' = not confirmed yet.
	 */
	public static function paypal_charge( array $paid, $order, $trx, array $step ) {
		$token = self::paypal_token( $paid['order'] );
		if ( ! $token ) {
			return null === $token ? 'pending' : new \WP_Error( 'alfn_vault', __( 'PayPal did not keep this buyer’s PayPal account.', 'aluleth-funnels' ) );
		}
		$currency = strtoupper( (string) $trx->currency );
		$unit     = array(
			'reference_id' => (string) $trx->uuid,
			'custom_id'    => (string) $trx->uuid,
			'description'  => substr( wp_strip_all_tags( (string) $step['title'] ), 0, 120 ),
			'amount'       => array(
				'currency_code' => $currency,
				'value'         => \FluentCart\App\Modules\PaymentMethods\PayPalGateway\PayPalHelper::formatAmount( (int) $trx->total, $currency ),
			),
		);
		$request  = array( 'PayPal-Request-Id' => 'alfn_offer_' . $trx->uuid );
		add_filter( 'http_request_args', array( __CLASS__, 'paypal_timeout' ), 99, 2 );
		// Without a clear answer, the later check sends this very request again (PayPal does not charge twice).
		$paypal = \FluentCart\App\Modules\PaymentMethods\PayPalGateway\API\API::createOrder( $unit, array( 'payment_source' => array( 'paypal' => array( 'vault_id' => $token ) ) ), $request );
		remove_filter( 'http_request_args', array( __CLASS__, 'paypal_timeout' ), 99 );
		if ( is_wp_error( $paypal ) ) {
			return self::paypal_refused( $paypal ) ? new \WP_Error( 'alfn_paypal', $paypal->get_error_message() ) : 'pending';
		}
		if ( ! isset( $paypal['purchase_units'][0]['reference_id'] ) || (string) $paypal['purchase_units'][0]['reference_id'] !== (string) $trx->uuid ) {
			return 'pending'; // Not the answer to this payment: left for the check.
		}
		$done = ( new \FluentCart\App\Modules\PaymentMethods\PayPalGateway\Processor() )->settleVaultChargeResponse( OrderTransaction::query()->find( (int) $trx->id ), $paypal );
		if ( true === $done ) {
			return true;
		}
		return is_wp_error( $done ) ? $done : 'pending';
	}

	/**
	 * Payment methods of the store and whether they charge offers in one click.
	 *
	 * @return array<int, array{label: string, ok: bool, text: string}>
	 */
	public static function methods() {
		$out      = array();
		$chargers = self::chargers();
		$paypal   = false;
		try {
			$paypal = class_exists( '\FluentCart\App\Modules\PaymentMethods\PayPalGateway\PayPalSettingsBase' ) && ( new \FluentCart\App\Modules\PaymentMethods\PayPalGateway\PayPalSettingsBase() )->isActive();
		} catch ( \Throwable $e ) {
			$paypal = false;
		}
		$out[] = array(
			'label' => 'PayPal',
			'ok'    => $paypal && isset( $chargers['paypal'] ),
			'text'  => $paypal ? ( isset( $chargers['paypal'] ) ? __( 'Yes, for buyers who pay with their PayPal account (PayPal asks them to keep it for this shop). Card payments skip the offer.', 'aluleth-funnels' ) : __( 'Update FluentCart to charge offers with PayPal.', 'aluleth-funnels' ) ) : __( 'PayPal is not turned on in FluentCart.', 'aluleth-funnels' ),
		);
		$out[] = array(
			'label' => 'Stripe',
			'ok'    => false,
			'text'  => __( 'Coming in a next version.', 'aluleth-funnels' ),
		);
		$out[] = array(
			'label' => __( 'Offline payments, Paddle and others', 'aluleth-funnels' ),
			'ok'    => false,
			'text'  => __( 'They can not charge again without the buyer: the offer is skipped.', 'aluleth-funnels' ),
		);
		foreach ( $chargers as $key => $charger ) {
			if ( 'paypal' !== $key ) {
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
