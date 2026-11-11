<?php
/**
 * FluentCart: products of a checkout step (variations), a cart made for the
 * step, FluentCart's own checkout shown in the step page, and what happens
 * to the order. Payment fields come from FluentCart's gateways.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Store_Fluent.
 */
final class Store_Fluent {

	/**
	 * Store key.
	 */
	const KEY = 'fluentcart';

	/**
	 * Whether FluentCart is active.
	 *
	 * @return bool
	 */
	public static function active() {
		foreach ( array( 'App\Models\ProductVariation', 'Api\StoreSettings', 'Api\CurrencySettings', 'App\Helpers\CartHelper', 'App\Models\Cart', 'App\Models\Order', 'App\Models\OrderItem', 'App\Models\OrderTransaction', 'App\Models\Customer' ) as $name ) {
			if ( ! class_exists( '\\FluentCart\\' . $name ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Name of the store.
	 *
	 * @return string
	 */
	public static function label() {
		return 'FluentCart';
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		if ( ! self::active() ) {
			return;
		}
		add_action( 'fluent_cart/order_created', array( __CLASS__, 'on_created' ), 20 );
		add_action( 'fluent_cart/order_paid', array( __CLASS__, 'on_paid' ), 20 );
		add_action( 'fluent_cart/order_fully_refunded', array( __CLASS__, 'on_full_refund' ), 20 );
		add_action( 'fluent_cart/order_canceled', array( __CLASS__, 'on_full_refund' ), 20 );
		add_action( 'fluent_cart/order_partially_refunded', array( __CLASS__, 'on_part_refund' ), 20 );
		add_filter( 'fluent_cart/payment/success_url', array( __CLASS__, 'success_url' ), 20, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'to_store_step' ), 5 );
		Fluent_Checkout::hooks();
		Fluent_Upsell::hooks();
	}

	/**
	 * Order an offer page answers.
	 *
	 * @param array $step Offer step.
	 * @param array $src  Reference (query or posted).
	 * @return array|null
	 */
	public static function offer_parent( array $step, array $src ) {
		return Fluent_Upsell::parent( $step, $src );
	}

	/**
	 * Answer already given to an offer.
	 *
	 * @param array $paid Order.
	 * @param int   $step   Step id.
	 * @return string
	 */
	public static function offer_answer( array $paid, $step ) {
		return Fluent_Upsell::answer( $paid, $step );
	}

	/**
	 * Records an answer.
	 *
	 * @param array  $paid Order.
	 * @param int    $step   Step id.
	 * @param string $answer Answer.
	 * @param string $detail Detail.
	 * @return void
	 */
	public static function offer_mark( array $paid, $step, $answer, $detail = '' ) {
		Fluent_Upsell::mark( $paid, $step, $answer, $detail );
	}

	/**
	 * Whether the offer can be charged in one click.
	 *
	 * @param array $paid Order.
	 * @param array $step   Step.
	 * @return true|\WP_Error
	 */
	public static function offer_ready( array $paid, array $step ) {
		return Fluent_Upsell::ready( $paid, $step );
	}

	/**
	 * Charges the offer ('yes' paid, 'pending' not confirmed yet).
	 *
	 * @param array $paid Order.
	 * @param array $step   Step.
	 * @return string|\WP_Error
	 */
	public static function offer_charge( array $paid, array $step ) {
		return Fluent_Upsell::charge( $paid, $step );
	}

	/**
	 * Payment methods and one-click offers.
	 *
	 * @return array
	 */
	public static function offer_methods() {
		return Fluent_Upsell::methods();
	}

	/**
	 * Whether a product can be a one-click offer (sold once, not a subscription).
	 *
	 * @param int $id Variation id.
	 * @return bool
	 */
	public static function offer_sellable( $id ) {
		$variation = self::variation( $id );
		return $variation && 'subscription' !== (string) $variation->payment_type;
	}

	/**
	 * Runs our part of a FluentCart event without ever breaking FluentCart's own work (a payment in progress).
	 *
	 * @param callable $work Work.
	 * @param array    $args Arguments.
	 * @return void
	 */
	private static function safely( $work, array $args ) {
		try {
			call_user_func_array( $work, $args );
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Aluleth Funnels (FluentCart): ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug sites only.
			}
		}
	}

	/**
	 * Hook: an order was placed.
	 *
	 * @param array $data Event data.
	 * @return void
	 */
	public static function on_created( $data ) {
		self::safely( array( __CLASS__, 'order_created' ), array( $data ) );
	}

	/**
	 * Hook: an order is paid.
	 *
	 * @param array $data Event data.
	 * @return void
	 */
	public static function on_paid( $data ) {
		self::safely( array( __CLASS__, 'order_paid' ), array( $data ) );
	}

	/**
	 * Hook: an order is fully refunded or cancelled.
	 *
	 * @param array $data Event data.
	 * @return void
	 */
	public static function on_full_refund( $data ) {
		self::safely( array( __CLASS__, 'order_refunded' ), array( $data, true ) );
	}

	/**
	 * Hook: part of an order is refunded.
	 *
	 * @param array $data Event data.
	 * @return void
	 */
	public static function on_part_refund( $data ) {
		self::safely( array( __CLASS__, 'order_refunded' ), array( $data, false ) );
	}

	/**
	 * Amount in cents as the store shows it.
	 *
	 * @param int $cents Amount.
	 * @return string
	 */
	public static function money( $cents ) {
		return html_entity_decode( wp_strip_all_tags( (string) \FluentCart\Api\CurrencySettings::getFormattedPrice( (int) $cents ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Currency code.
	 *
	 * @return string
	 */
	public static function currency() {
		return strtoupper( (string) ( new \FluentCart\Api\StoreSettings() )->getCurrency() );
	}

	/**
	 * Payment method of an order (id and name), or null when the order is gone.
	 *
	 * @param int $order_id Order id.
	 * @return string[]|null
	 */
	public static function order_method( $order_id ) {
		$order = \FluentCart\App\Models\Order::query()->find( (int) $order_id );
		return $order ? array( (string) $order->payment_method, (string) $order->payment_method_title ) : null;
	}

	/**
	 * Address of an order in the admin.
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function order_admin_url( $order_id ) {
		return admin_url( 'admin.php?page=fluent-cart#/orders/' . (int) $order_id . '/view' );
	}

	/**
	 * A sellable variation with its product, or null.
	 *
	 * @param int $id Variation id.
	 * @return object|null
	 */
	public static function variation( $id ) {
		$variation = \FluentCart\App\Models\ProductVariation::query()->with( array( 'product' ) )->find( (int) $id );
		if ( ! $variation || ! $variation->product || 'publish' !== $variation->product->post_status || 'active' !== $variation->item_status ) {
			return null;
		}
		return $variation;
	}

	/**
	 * A product (variation) that can be sold in a checkout step, or null.
	 *
	 * @param int $id Variation id.
	 * @return array|null id, label, price (cents), text.
	 */
	public static function product( $id ) {
		$variation = self::variation( $id );
		if ( ! $variation ) {
			return null;
		}
		$title  = wp_strip_all_tags( (string) $variation->product->post_title );
		$vtitle = trim( wp_strip_all_tags( (string) $variation->variation_title ) );
		$count  = \FluentCart\App\Models\ProductVariation::query()->where( 'post_id', $variation->post_id )->where( 'item_status', 'active' )->count();
		return array(
			'id'    => (int) $variation->id,
			'label' => $count > 1 && '' !== $vtitle && $vtitle !== $title ? $title . ' – ' . $vtitle : $title,
			'price' => (int) $variation->item_price,
			'text'  => self::money( (int) $variation->item_price ),
			'note'  => self::tax_note(),
		);
	}

	/**
	 * "+ Tax" after a price when the store adds tax on top of its prices.
	 *
	 * @return string
	 */
	public static function tax_note() {
		if ( ! is_callable( array( '\\FluentCart\\App\\Modules\\Tax\\TaxModule', 'isTaxEnabled' ) ) || ! \FluentCart\App\Modules\Tax\TaxModule::isTaxEnabled() ) {
			return '';
		}
		$settings = ( new \FluentCart\App\Modules\Tax\TaxModule() )->getSettings();
		if ( isset( $settings['tax_inclusion'] ) && 'included' === $settings['tax_inclusion'] ) {
			return '';
		}
		$label = isset( $settings['tax_display_label'] ) && '' !== trim( (string) $settings['tax_display_label'] ) ? (string) $settings['tax_display_label'] : __( 'Tax', 'aluleth-funnels' );
		return '+ ' . sanitize_text_field( $label );
	}

	/**
	 * Products found by name or SKU.
	 *
	 * @param string $term Search.
	 * @return array[]
	 */
	public static function search( $term ) {
		$term  = trim( (string) $term );
		$posts = get_posts(
			array(
				'post_type'      => 'fluent-products',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'fields'         => 'ids',
				's'              => $term,
			)
		);
		$query = \FluentCart\App\Models\ProductVariation::query()->where( 'item_status', 'active' );
		if ( '' !== $term ) {
			$query->where(
				function ( $q ) use ( $posts, $term ) {
					$q->where( 'sku', 'LIKE', '%' . $term . '%' );
					if ( $posts ) {
						$q->orWhereIn( 'post_id', $posts );
					}
				}
			);
		}
		$out = array();
		foreach ( $query->orderBy( 'post_id' )->limit( 40 )->get() as $variation ) {
			$item = self::product( (int) $variation->id );
			if ( $item ) {
				$out[] = $item;
			}
			if ( count( $out ) >= 20 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Cart hash in the address ('' when none).
	 *
	 * @return string
	 */
	public static function hash_in_url() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the cart is checked against the step below.
		return isset( $_GET['fct_cart_hash'] ) ? sanitize_key( wp_unslash( $_GET['fct_cart_hash'] ) ) : '';
	}

	/**
	 * Campaign tags of the visit, kept on the redirect.
	 *
	 * @return array<string, string>
	 */
	private static function utm() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only campaign tags.
		$keep = array_intersect_key( wp_unslash( $_GET ), array_flip( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) ) );
		return array_map( 'rawurlencode', array_map( 'sanitize_text_field', array_filter( $keep, 'is_string' ) ) );
	}

	/**
	 * Step a cart was made for (0: none).
	 *
	 * @param object|null $cart Cart.
	 * @return int
	 */
	public static function cart_step( $cart ) {
		if ( ! is_object( $cart ) ) {
			return 0;
		}
		$data = is_array( $cart->checkout_data ) ? $cart->checkout_data : array();
		$step = isset( $data['alfn_step'] ) ? (int) $data['alfn_step'] : 0;
		if ( ! $step && ! empty( $cart->cart_hash ) ) {
			$step = (int) get_transient( 'alfn_fch_' . sanitize_key( $cart->cart_hash ) );
		}
		return $step;
	}

	/**
	 * Makes a FluentCart cart with the step's products, and sends the visitor
	 * to the same step with the cart in the address (FluentCart's checkout reads it).
	 *
	 * @param array $step   Step data.
	 * @param array $funnel Funnel data.
	 * @return void
	 */
	public static function prepare( array $step, array $funnel ) {
		if ( Checkout::is_store_step( $step ) ) {
			self::prepare_store( $step );
			return;
		}
		$hash   = self::hash_in_url();
		$cookie = 'alfn_fc_' . $step['id'];
		if ( '' === $hash && isset( $_COOKIE[ $cookie ] ) ) {
			// The cart made for this browser earlier (no new cart on each visit).
			$hash = sanitize_key( wp_unslash( $_COOKIE[ $cookie ] ) );
			$cart = '' !== $hash ? \FluentCart\App\Models\Cart::query()->where( 'cart_hash', $hash )->first() : null;
			if ( $cart && self::cart_step( $cart ) === $step['id'] && empty( $cart->order_id ) && 'completed' !== (string) $cart->stage ) {
				wp_safe_redirect( Funnels::url( $step['id'], array_merge( self::utm(), array( 'fct_cart_hash' => $hash ) ) ) );
				exit;
			}
			$hash = '';
		}
		if ( '' !== $hash ) {
			$cart = \FluentCart\App\Models\Cart::query()->where( 'cart_hash', $hash )->first();
			if ( $cart && self::cart_step( $cart ) === $step['id'] && empty( $cart->order_id ) && 'completed' !== (string) $cart->stage ) {
				return;
			}
		}
		// Requests without any cookie (scripts) make at most 30 carts an hour per connection;
		// people (who share addresses behind proxies and phone networks) get a much higher limit.
		$limit = empty( $_COOKIE ) ? 30 : 1000;
		if ( ! Rate::hit( 'fc_cart|' . ( empty( $_COOKIE ) ? 'n' : 'c' ) . \Aluleth\Core\Util::ip_hash(), $limit, HOUR_IN_SECONDS ) ) {
			return;
		}
		$items = array();
		foreach ( $step['products'] as $line ) {
			if ( $items && 'one' === $step['checkout']['choice'] ) {
				// The buyer picks one option: the first one is in the cart to start with.
				break;
			}
			$variation = self::variation( $line['id'] );
			if ( ! $variation ) {
				continue;
			}
			$qty = 'subscription' === $variation->payment_type ? 1 : (int) $line['qty'];
			if ( is_wp_error( $variation->canPurchase( $qty ) ) ) {
				continue;
			}
			$items[] = \FluentCart\App\Helpers\CartHelper::generateCartItemFromVariation( $variation, $qty );
		}
		if ( ! $items ) {
			return;
		}
		$cart                = new \FluentCart\App\Models\Cart();
		$cart->cart_data     = $items;
		$cart                = \FluentCart\App\Helpers\CartHelper::addCommonCartData( $cart );
		$cart->cart_group    = 'instant';
		$cart->checkout_data = array(
			'alfn_step'   => (int) $step['id'],
			'alfn_funnel' => (int) $funnel['id'],
		);
		$cart->cart_hash     = md5( 'alfn' . $step['id'] . wp_generate_uuid4() );
		$cart->save();
		set_transient( 'alfn_fch_' . $cart->cart_hash, (int) $step['id'], 2 * DAY_IN_SECONDS );
		setcookie(
			$cookie,
			$cart->cart_hash,
			array(
				'expires'  => time() + 2 * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		if ( '' !== $step['coupon'] ) {
			$cart->applyCoupon( array( $step['coupon'] ) );
		}
		wp_safe_redirect( Funnels::url( $step['id'], array_merge( self::utm(), array( 'fct_cart_hash' => $cart->cart_hash ) ) ) );
		exit;
	}

	/**
	 * Whether a cart can still be paid (not ordered, not completed, not empty).
	 *
	 * @param object|null $cart Cart.
	 * @return bool
	 */
	private static function open_cart( $cart ) {
		return is_object( $cart ) && ! empty( $cart->cart_data ) && empty( $cart->order_id ) && 'completed' !== (string) $cart->stage;
	}

	/**
	 * The shopper's own cart (FluentCart's cookie), or null.
	 *
	 * @return object|null
	 */
	private static function shop_cart() {
		// A "Buy now" cart in the address comes first, unless a funnel step already has it.
		$hash = self::hash_in_url();
		if ( '' !== $hash ) {
			$cart = \FluentCart\App\Models\Cart::query()->where( 'cart_hash', $hash )->where( 'cart_group', 'instant' )->first();
			if ( self::open_cart( $cart ) && ! self::cart_step( $cart ) ) {
				return $cart;
			}
		}
		return self::device_cart();
	}

	/**
	 * The shopper's cart kept in FluentCart's cookie (not a "Buy now" cart), or null.
	 *
	 * @return object|null
	 */
	public static function device_cart() {
		$hash = class_exists( '\\FluentCart\\Api\\Cookie\\Cookie' ) ? (string) \FluentCart\Api\Cookie\Cookie::getCartHash() : '';
		$cart = null;
		if ( '' !== $hash ) {
			$cart = \FluentCart\App\Models\Cart::query()->where( 'cart_hash', sanitize_key( $hash ) )->where( 'cart_group', 'global' )->first();
		}
		if ( ! $cart && is_user_logged_in() ) {
			$cart = \FluentCart\App\Models\Cart::query()->where( 'user_id', get_current_user_id() )->where( 'cart_group', 'global' )->where( 'stage', '!=', 'completed' )->orderBy( 'updated_at', 'DESC' )->first();
		}
		return self::open_cart( $cart ) ? $cart : null;
	}

	/**
	 * Address of a store step for a cart ("Buy now" carts travel in the address, the others in FluentCart's cookie).
	 *
	 * @param array  $step Step data.
	 * @param object $cart Cart.
	 * @return string
	 */
	private static function store_url( array $step, $cart ) {
		$args = self::utm();
		if ( 'instant' === (string) $cart->cart_group ) {
			$args['fct_cart_hash'] = (string) $cart->cart_hash;
		}
		return Funnels::url( $step['id'], $args );
	}

	/**
	 * Marks the shopper's cart for the store checkout step.
	 *
	 * @param object $cart Cart.
	 * @param array  $step Step data.
	 * @return void
	 */
	private static function claim( $cart, array $step ) {
		$data                = is_array( $cart->checkout_data ) ? $cart->checkout_data : array();
		$data['alfn_step']   = (int) $step['id'];
		$data['alfn_funnel'] = (int) $step['funnel'];
		$data['alfn_store']  = 1;
		$cart->checkout_data = $data;
		$cart->save();
		set_transient( 'alfn_fch_' . sanitize_key( (string) $cart->cart_hash ), (int) $step['id'], 2 * DAY_IN_SECONDS );
	}

	/**
	 * Store checkout step: the shopper's own cart is paid there.
	 *
	 * @param array $step Step data.
	 * @return void
	 */
	private static function prepare_store( array $step ) {
		$hash = self::hash_in_url();
		if ( '' !== $hash ) {
			$cart = \FluentCart\App\Models\Cart::query()->where( 'cart_hash', $hash )->first();
			if ( self::open_cart( $cart ) && self::cart_step( $cart ) === $step['id'] ) {
				return;
			}
		}
		$cart = self::shop_cart();
		if ( ! $cart ) {
			return;
		}
		self::claim( $cart, $step );
		if ( 'instant' === (string) $cart->cart_group && '' === $hash ) {
			wp_safe_redirect( self::store_url( $step, $cart ) );
			exit;
		}
		// The shopper's own cart stays in FluentCart's cookie: FluentCart's checkout finds it.
	}

	/**
	 * FluentCart's checkout page sends the cart to the funnel checkout chosen in Settings.
	 *
	 * @return void
	 */
	public static function to_store_step() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks which page is asked.
		if ( Front::step() || is_admin() || 'GET' !== $method || isset( $_GET['elementor-preview'] ) || is_customize_preview() || is_preview() ) {
			return;
		}
		// A cart in the address that already belongs to a funnel step is left alone.
		$hash = self::hash_in_url();
		if ( '' !== $hash ) {
			$known = \FluentCart\App\Models\Cart::query()->where( 'cart_hash', $hash )->first();
			if ( $known && self::cart_step( $known ) ) {
				return;
			}
		}
		try {
			$page = (int) ( new \FluentCart\Api\StoreSettings() )->get( 'checkout_page_id' );
		} catch ( \Throwable $e ) {
			return;
		}
		if ( $page <= 0 || ! is_page( $page ) ) {
			return;
		}
		$step = Checkout::store_step( self::KEY );
		$cart = $step ? self::shop_cart() : null;
		if ( ! $cart ) {
			return;
		}
		self::claim( $cart, $step );
		wp_safe_redirect( self::store_url( $step, $cart ) );
		exit;
	}

	/**
	 * FluentCart's checkout for the cart in the address.
	 *
	 * @return string HTML.
	 */
	public static function checkout_html() {
		$step = Front::step();
		$own  = $step && Checkout::is_store_step( $step ) && self::device_cart() && self::cart_step( self::device_cart() ) === $step['id'];
		if ( '' === self::hash_in_url() && ! $own ) {
			if ( $step && Checkout::is_store_step( $step ) ) {
				return '<p class="alfn-empty">' . esc_html__( 'Your cart is empty.', 'aluleth-funnels' ) . '</p>';
			}
			return '<p class="alfn-empty">' . esc_html__( 'This offer can not be bought at the moment.', 'aluleth-funnels' ) . '</p>';
		}
		$class = Checkout::classes( $step, 'fluent', array( 'alfn-checkout', 'alfn-checkout--fluent' ) );
		return '<div class="' . esc_attr( $class ) . '">' . do_shortcode( '[fluent_cart_checkout]' ) . '</div>';
	}

	/**
	 * Order of a FluentCart event.
	 *
	 * @param mixed $data Event data.
	 * @return object|null
	 */
	private static function order_of( $data ) {
		$order = is_array( $data ) && isset( $data['order'] ) ? $data['order'] : null;
		return is_object( $order ) && ! empty( $order->id ) ? $order : null;
	}

	/**
	 * Step an order was placed from (0: none).
	 *
	 * @param object $order Order.
	 * @return int
	 */
	private static function order_step( $order ) {
		$step = (int) $order->getMeta( '_aluleth_funnel_step' );
		return $step ? $step : Orders::step_of( self::KEY, (int) $order->id );
	}

	/**
	 * An order was placed: it is marked with the step of its cart.
	 *
	 * @param array $data Event data.
	 * @return void
	 */
	public static function order_created( $data ) {
		$order = self::order_of( $data );
		if ( ! $order ) {
			return;
		}
		$cart = \FluentCart\App\Models\Cart::query()->where( 'order_id', $order->id )->orderBy( 'created_at', 'DESC' )->first();
		if ( ! $cart && is_array( $data ) && isset( $data['cart'] ) && is_object( $data['cart'] ) ) {
			$cart = $data['cart'];
		}
		$step = Funnels::step( self::cart_step( $cart ) );
		if ( ! $step || 'checkout' !== $step['type'] ) {
			return;
		}
		// A shop cart sent to the store checkout counts only while that step is still the store checkout.
		$cdata = is_object( $cart ) && is_array( $cart->checkout_data ) ? $cart->checkout_data : array();
		if ( ! empty( $cdata['alfn_store'] ) && ! Checkout::is_store_step( $step ) ) {
			return;
		}
		$order->updateMeta( '_aluleth_funnel_step', $step['id'] );
		$bump  = 0;
		$bumps = is_object( $cart ) ? array_fill_keys( array_keys( Fluent_Checkout::shown_bumps( $step, $cart ) ), 0 ) : array();
		foreach ( is_object( $cart ) && is_array( $cart->cart_data ) ? $cart->cart_data : array() as $item ) {
			if ( isset( $item['other_info']['alfn_bump'] ) && (int) $item['other_info']['alfn_bump'] === $step['id'] ) {
				$cents         = (int) ( isset( $item['line_total'] ) ? $item['line_total'] : 0 );
				$key           = isset( $item['other_info']['alfn_bump_key'] ) && '' !== (string) $item['other_info']['alfn_bump_key'] ? (string) $item['other_info']['alfn_bump_key'] : 'main';
				$bump         += $cents;
				$bumps[ $key ] = ( isset( $bumps[ $key ] ) ? $bumps[ $key ] : 0 ) + max( 1, $cents );
			}
		}
		Orders::created( self::KEY, (int) $order->id, $step, (int) $order->total_amount, strtoupper( (string) $order->currency ), $bump, 0, $bumps );
		Orders::method( self::KEY, (int) $order->id, (string) $order->payment_method, (string) $order->payment_method_title );
		if ( 'paid' === (string) $order->payment_status ) {
			self::order_paid( $data );
		}
	}

	/**
	 * An order is paid.
	 *
	 * @param array $data Event data.
	 * @return void
	 */
	public static function order_paid( $data ) {
		$order = self::order_of( $data );
		if ( ! $order || ! self::order_step( $order ) ) {
			return;
		}
		$customer = class_exists( '\FluentCart\App\Models\Customer' ) && $order->customer_id ? \FluentCart\App\Models\Customer::query()->find( (int) $order->customer_id ) : null;
		Fluent_Upsell::confirmed( $order );
		if ( ! (int) $order->getMeta( '_aluleth_offer_of' ) ) {
			Orders::method( self::KEY, (int) $order->id, (string) $order->payment_method, (string) $order->payment_method_title );
		}
		Orders::paid(
			self::KEY,
			(int) $order->id,
			array(
				'total'      => (int) $order->total_amount,
				'email'      => $customer ? (string) $customer->email : '',
				'first_name' => $customer ? (string) $customer->first_name : '',
				'last_name'  => $customer ? (string) $customer->last_name : '',
			)
		);
	}

	/**
	 * Money given back on an order (part or all), or the order cancelled.
	 *
	 * @param array $data Event data.
	 * @param bool  $full Fully refunded or cancelled.
	 * @return void
	 */
	public static function order_refunded( $data, $full ) {
		$order = self::order_of( $data );
		if ( $order && self::order_step( $order ) ) {
			Orders::refund_to( self::KEY, (int) $order->id, (int) $order->total_refund, $full );
		}
	}

	/**
	 * After payment, the buyer goes to the next step of the funnel.
	 *
	 * @param string $url     Receipt address.
	 * @param array  $context transaction_hash, order.
	 * @return string
	 */
	public static function success_url( $url, $context ) {
		$order = is_array( $context ) && isset( $context['order'] ) && is_object( $context['order'] ) ? $context['order'] : null;
		if ( ! $order ) {
			return $url;
		}
		try {
			$step = Funnels::step( self::order_step( $order ) );
		} catch ( \Throwable $e ) {
			return $url;
		}
		$next = $step ? Funnels::next( $step['id'] ) : 0;
		$hash = isset( $context['transaction_hash'] ) ? sanitize_key( (string) $context['transaction_hash'] ) : '';
		if ( ! $next || '' === $hash || ! Funnels::is_live( $step['funnel'] ) ) {
			return $url;
		}
		return Funnels::url( $next, array( 'trx_hash' => $hash ) );
	}

	/**
	 * Lines of an order, for the thank-you page.
	 *
	 * @param int $order_id Order id.
	 * @return array[] name, qty, total.
	 */
	private static function items_of( $order_id ) {
		$items = array();
		foreach ( \FluentCart\App\Models\OrderItem::query()->where( 'order_id', (int) $order_id )->get() as $item ) {
			$name    = trim( (string) $item->post_title );
			$vtitle  = trim( (string) $item->title );
			$items[] = array(
				'name'  => '' !== $vtitle && $vtitle !== $name ? $name . ' – ' . $vtitle : $name,
				'qty'   => (int) $item->quantity,
				'total' => self::money( (int) $item->line_total ),
			);
		}
		return $items;
	}

	/**
	 * The order of the address of a thank-you step (transaction hash), only an
	 * order of this funnel and only shortly after it was placed (or to its customer).
	 *
	 * @param array $step Step.
	 * @return object|null
	 */
	private static function viewed( array $step ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only; the hash is a random id of the payment.
		$hash = isset( $_GET['trx_hash'] ) ? sanitize_key( wp_unslash( $_GET['trx_hash'] ) ) : '';
		if ( '' === $hash || ! class_exists( '\FluentCart\App\Models\OrderTransaction' ) ) {
			return null;
		}
		$trx   = \FluentCart\App\Models\OrderTransaction::query()->where( 'uuid', $hash )->first();
		$order = $trx ? \FluentCart\App\Models\Order::query()->find( (int) $trx->order_id ) : null;
		$from  = $order ? Funnels::step( self::order_step( $order ) ) : null;
		if ( ! $order || ! $from || $from['funnel'] !== (int) $step['funnel'] ) {
			return null;
		}
		$customer = $order->customer_id ? \FluentCart\App\Models\Customer::query()->find( (int) $order->customer_id ) : null;
		$age      = time() - (int) strtotime( (string) $order->created_at . ' UTC' );
		$fresh    = $age < Store_Woo::VIEW_HOURS * HOUR_IN_SECONDS;
		$own      = $customer && is_user_logged_in() && get_current_user_id() === (int) $customer->user_id;
		return $fresh || $own ? $order : null;
	}

	/**
	 * Id of the order shown on a thank-you step (0: none).
	 *
	 * @param array $step Step.
	 * @return int
	 */
	public static function viewed_order( array $step ) {
		try {
			$order = self::viewed( $step );
		} catch ( \Throwable $e ) {
			$order = null;
		}
		return $order ? (int) $order->id : 0;
	}

	/**
	 * Products of an order: id (variation), name, quantity and unit price (cents).
	 *
	 * @param int $order_id Order id.
	 * @return array[]
	 */
	public static function order_lines( $order_id ) {
		$out = array();
		try {
			foreach ( \FluentCart\App\Models\OrderItem::query()->where( 'order_id', (int) $order_id )->get() as $item ) {
				$qty   = max( 1, (int) $item->quantity );
				$out[] = array(
					'id'    => (int) ( $item->object_id ? $item->object_id : $item->post_id ),
					'name'  => trim( (string) $item->post_title ),
					'qty'   => $qty,
					'price' => (int) round( (int) $item->line_total / $qty ),
				);
			}
		} catch ( \Throwable $e ) {
			return array();
		}
		return $out;
	}

	/**
	 * The order shown on a thank-you step: found by its transaction hash, only
	 * an order of this funnel, and only shortly after it was placed (or to its customer).
	 *
	 * @param array $step Thank-you step.
	 * @return array|null
	 */
	public static function order_view( array $step ) {
		try {
			$order = self::viewed( $step );
			if ( ! $order ) {
				return null;
			}
			$customer = $order->customer_id ? \FluentCart\App\Models\Customer::query()->find( (int) $order->customer_id ) : null;
			$more     = array();
			foreach ( Orders::children( self::KEY, (int) $order->id ) as $child_id ) {
				$child = \FluentCart\App\Models\Order::query()->find( $child_id );
				if ( $child && in_array( (string) $child->payment_status, array( 'paid', 'pending' ), true ) ) {
					$more[] = array(
						'number' => (string) ( ! empty( $child->invoice_no ) ? $child->invoice_no : $child->id ),
						'items'  => self::items_of( (int) $child->id ),
						'total'  => self::money( (int) $child->total_amount ),
						'status' => ucfirst( str_replace( '_', ' ', (string) $child->payment_status ) ),
					);
				}
			}
			return array(
				'more'       => $more,
				'number'     => (string) ( ! empty( $order->invoice_no ) ? $order->invoice_no : ( ! empty( $order->receipt_number ) ? $order->receipt_number : $order->id ) ),
				'items'      => self::items_of( (int) $order->id ),
				'total'      => self::money( (int) $order->total_amount ),
				'email'      => $customer ? (string) $customer->email : '',
				'first_name' => $customer ? (string) $customer->first_name : '',
				'status'     => ucfirst( str_replace( '_', ' ', (string) $order->payment_status ) ),
				'extra'      => '',
			);
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
