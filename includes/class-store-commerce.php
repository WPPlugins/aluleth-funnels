<?php
/**
 * Aluleth Commerce: products of a checkout step (variations), a cart made for
 * the step, Aluleth Commerce's own checkout drawn in the step page for that
 * cart (the shopper's own cart is not touched), and what happens to the order.
 * Payment fields come from Aluleth Commerce's gateways.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Store_Commerce.
 */
final class Store_Commerce {

	/**
	 * Store key.
	 */
	const KEY = 'aluleth-commerce';

	/**
	 * How long a cart made for a step is kept for the browser.
	 */
	const CART_DAYS = 2;

	/**
	 * Cart of the step shown in this request (token).
	 *
	 * @var string
	 */
	private static $token = '';

	/**
	 * Whether Aluleth Commerce is active (with what funnels need: a checkout for one cart).
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( '\ALC_Cart' ) && class_exists( '\ALC_Products' ) && function_exists( 'alc_order_summary' ) && method_exists( '\ALC_Storefront', 'checkout_for' );
	}

	/**
	 * Name of the store.
	 *
	 * @return string
	 */
	public static function label() {
		return 'Aluleth Commerce';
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
		add_action( 'alc_order_created', array( __CLASS__, 'on_created' ), 20 );
		add_action( 'alc_order_paid', array( __CLASS__, 'on_paid' ), 20 );
		add_action( 'alc_order_refunded', array( __CLASS__, 'on_refunded' ), 20 );
		add_filter( 'alc_thanks_url', array( __CLASS__, 'thanks_url' ), 20, 3 );
		add_filter( 'alc_checkout_return_url', array( __CLASS__, 'return_url' ), 20, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'to_store_step' ), 5 );
		Commerce_Checkout::hooks();
		Commerce_Upsell::hooks();
	}

	/**
	 * Runs our part of a store event without ever breaking the store's own work (a payment in progress).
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
				error_log( 'Aluleth Funnels (Aluleth Commerce): ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug sites only.
			}
		}
	}

	/**
	 * Hook: an order was placed.
	 *
	 * @param array $order Order.
	 * @return void
	 */
	public static function on_created( $order ) {
		self::safely( array( __CLASS__, 'order_created' ), array( $order ) );
	}

	/**
	 * Hook: an order is paid.
	 *
	 * @param array $order Order.
	 * @return void
	 */
	public static function on_paid( $order ) {
		self::safely( array( __CLASS__, 'order_paid' ), array( $order ) );
	}

	/**
	 * Hook: money was given back.
	 *
	 * @param array $order Order (after the refund).
	 * @return void
	 */
	public static function on_refunded( $order ) {
		self::safely( array( __CLASS__, 'order_refunded' ), array( $order ) );
	}

	/**
	 * Amount in minor units as the store shows it.
	 *
	 * @param int $cents Amount.
	 * @return string
	 */
	public static function money( $cents ) {
		return html_entity_decode( wp_strip_all_tags( (string) alc_price( (int) $cents ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Currency code.
	 *
	 * @return string
	 */
	public static function currency() {
		return strtoupper( (string) alc_currency() );
	}

	/**
	 * Payment method of an order (id and name), or null when the order is gone.
	 *
	 * @param int $order_id Order id.
	 * @return string[]|null
	 */
	public static function order_method( $order_id ) {
		$order = \ALC_Orders::get( (int) $order_id );
		return $order ? array( (string) $order['gateway'], self::gateway_title( (string) $order['gateway'] ) ) : null;
	}

	/**
	 * Name of a payment method.
	 *
	 * @param string $id Gateway id.
	 * @return string
	 */
	private static function gateway_title( $id ) {
		$gateway = '' !== $id ? \ALC_Gateways::get( $id ) : null;
		return $gateway && method_exists( $gateway, 'title' ) ? wp_strip_all_tags( (string) $gateway->title() ) : (string) $id;
	}

	/**
	 * Address of an order in the admin.
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function order_admin_url( $order_id ) {
		$summary = alc_order_summary( (int) $order_id );
		return $summary ? (string) $summary['admin_url'] : '';
	}

	/**
	 * A sellable variation with its product, or null.
	 *
	 * @param int $id Variation id.
	 * @return array|null variation, product.
	 */
	public static function variation( $id ) {
		$variation = \ALC_Products::variation( (int) $id );
		$product   = $variation ? \ALC_Products::get( (int) $variation['product_id'] ) : null;
		if ( ! $product || 'publish' !== $product['status'] || 'external' === $product['type'] ) {
			return null;
		}
		return array(
			'variation' => $variation,
			'product'   => $product,
			'price'     => (int) \ALC_Prices::effective( $variation ),
		);
	}

	/**
	 * Whether a variation can be bought now (in stock).
	 *
	 * @param array $found From variation().
	 * @return bool
	 */
	public static function in_stock( array $found ) {
		return 'outofstock' !== \ALC_Products::stock_status( $found['variation'] );
	}

	/**
	 * Name of a variation as the buyer reads it.
	 *
	 * @param array $found From variation().
	 * @return string
	 */
	public static function name( array $found ) {
		$title  = wp_strip_all_tags( (string) $found['product']['name'] );
		$vtitle = trim( wp_strip_all_tags( (string) $found['variation']['title'] ) );
		return count( $found['product']['variations'] ) > 1 && '' !== $vtitle && $vtitle !== $title ? $title . ' – ' . $vtitle : $title;
	}

	/**
	 * A product (variation) that can be sold in a checkout step, or null.
	 *
	 * @param int $id Variation id.
	 * @return array|null id, label, price (minor units), text.
	 */
	public static function product( $id ) {
		$found = self::variation( $id );
		if ( ! $found ) {
			return null;
		}
		return array(
			'id'    => (int) $found['variation']['id'],
			'label' => self::name( $found ),
			'price' => $found['price'],
			'text'  => self::money( $found['price'] ),
			'note'  => self::tax_note(),
		);
	}

	/**
	 * "+ VAT" after a price when the store adds tax on top of its prices.
	 *
	 * @return string
	 */
	public static function tax_note() {
		if ( \ALC_Settings::get( 'store.prices_include_tax', true ) ) {
			return '';
		}
		return '+ ' . __( 'Tax', 'aluleth-funnels' );
	}

	/**
	 * Products found by name or SKU.
	 *
	 * @param string $term Search.
	 * @return array[]
	 */
	public static function search( $term ) {
		$term = trim( (string) $term );
		$ids  = array();
		$args = array(
			'post_type'      => \ALC_Catalog::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'fields'         => 'ids',
		);
		if ( '' !== $term ) {
			$args['s'] = $term;
		}
		foreach ( get_posts( $args ) as $post_id ) {
			$product = \ALC_Products::get_by_post( (int) $post_id );
			foreach ( $product ? $product['variations'] : array() as $variation ) {
				$ids[] = (int) $variation['id'];
			}
		}
		if ( '' !== $term ) {
			foreach ( \ALC_DB::rows( 'SELECT id FROM ' . \ALC_DB::t( 'variations' ) . ' WHERE sku LIKE %s ORDER BY id LIMIT 40', array( '%' . \ALC_DB::esc_like( $term ) . '%' ) ) as $row ) {
				$ids[] = (int) $row['id'];
			}
		}
		$out = array();
		foreach ( array_unique( $ids ) as $id ) {
			$item = self::product( $id );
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
	 * Step a cart was made for, or taken to (0: none).
	 *
	 * @param int $cart_id Cart id.
	 * @return int
	 */
	public static function cart_step( $cart_id ) {
		return (int) get_transient( 'alfn_alc_' . (int) $cart_id );
	}

	/**
	 * Notes the step of a cart.
	 *
	 * @param int  $cart_id Cart id.
	 * @param int  $step_id Step id.
	 * @param bool $store   The shopper's own cart (store checkout step).
	 * @return void
	 */
	private static function claim( $cart_id, $step_id, $store = false ) {
		set_transient( 'alfn_alc_' . (int) $cart_id, (int) $step_id, self::CART_DAYS * DAY_IN_SECONDS );
		if ( $store ) {
			set_transient( 'alfn_alcs_' . (int) $cart_id, 1, self::CART_DAYS * DAY_IN_SECONDS );
		} else {
			delete_transient( 'alfn_alcs_' . (int) $cart_id );
		}
	}

	/**
	 * Whether a cart is the shopper's own cart taken to the store checkout step.
	 *
	 * @param int $cart_id Cart id.
	 * @return bool
	 */
	private static function is_shop_cart( $cart_id ) {
		return (bool) get_transient( 'alfn_alcs_' . (int) $cart_id );
	}

	/**
	 * Whether a cart can still be paid (has lines; an order still waiting for its payment
	 * gives it back as soon as the buyer changes it).
	 *
	 * @param array|null $cart Cart.
	 * @return bool
	 */
	public static function open_cart( $cart ) {
		return is_array( $cart ) && ! empty( $cart['items'] );
	}

	/**
	 * The shopper's own cart (the store's cookie), with its token, or null.
	 *
	 * @return array|null cart, token.
	 */
	public static function shop_cart() {
		$token = isset( $_COOKIE[ \ALC_Cart::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ \ALC_Cart::COOKIE ] ) ) : '';
		$cart  = '' !== $token ? \ALC_Cart::by_token( $token ) : null;
		return self::open_cart( $cart ) ? array(
			'cart'  => $cart,
			'token' => $token,
		) : null;
	}

	/**
	 * Name of the browser cookie that keeps the cart of a step.
	 *
	 * @param int $step_id Step id.
	 * @return string
	 */
	private static function cookie( $step_id ) {
		return 'alfn_alc_' . (int) $step_id;
	}

	/**
	 * The cart of the step in this request: its token, or ''.
	 *
	 * @return string
	 */
	public static function token() {
		return self::$token;
	}

	/**
	 * The cart of a step for this browser (from its cookie), with its token, or null.
	 *
	 * @param array $step Step.
	 * @return array|null cart, token.
	 */
	public static function step_cart( array $step ) {
		if ( '' !== self::$token ) {
			$cart = \ALC_Cart::by_token( self::$token );
			return $cart ? array(
				'cart'  => $cart,
				'token' => self::$token,
			) : null;
		}
		if ( Checkout::is_store_step( $step ) ) {
			$own = self::shop_cart();
			return $own && self::cart_step( (int) $own['cart']['id'] ) === (int) $step['id'] ? $own : null;
		}
		$name  = self::cookie( $step['id'] );
		$token = isset( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : '';
		$cart  = '' !== $token ? \ALC_Cart::by_token( $token ) : null;
		if ( ! $cart || self::cart_step( (int) $cart['id'] ) !== (int) $step['id'] ) {
			return null;
		}
		return array(
			'cart'  => $cart,
			'token' => $token,
		);
	}

	/**
	 * Makes a cart with the step's products for this browser (or finds the one made earlier).
	 * The cart stays apart from the shopper's own cart.
	 *
	 * @param array $step   Step data.
	 * @param array $funnel Funnel data.
	 * @return void
	 */
	public static function prepare( array $step, array $funnel ) {
		unset( $funnel );
		self::$token = '';
		if ( Checkout::is_store_step( $step ) ) {
			$own = self::shop_cart();
			if ( $own ) {
				self::claim( (int) $own['cart']['id'], (int) $step['id'], true );
				self::$token = $own['token'];
			}
			return;
		}
		$found = self::step_cart( $step );
		if ( $found && self::open_cart( $found['cart'] ) ) {
			self::$token = $found['token'];
			return;
		}
		// Requests without any cookie (scripts) make at most 30 carts an hour per connection;
		// people (who share addresses behind proxies and phone networks) get a much higher limit.
		$limit = empty( $_COOKIE ) ? 30 : 1000;
		if ( ! Rate::hit( 'alc_cart|' . ( empty( $_COOKIE ) ? 'n' : 'c' ) . \Aluleth\Core\Util::ip_hash(), $limit, HOUR_IN_SECONDS ) ) {
			return;
		}
		$lines = array();
		foreach ( $step['products'] as $line ) {
			if ( $lines && 'one' === $step['checkout']['choice'] ) {
				// The buyer picks one option: the first one is in the cart to start with.
				break;
			}
			$found = self::variation( $line['id'] );
			if ( $found && self::in_stock( $found ) ) {
				$lines[] = array( (int) $found['variation']['id'], max( 1, (int) $line['qty'] ) );
			}
		}
		if ( ! $lines ) {
			return;
		}
		$customer        = is_user_logged_in() ? \ALC_Customers::of_user( get_current_user_id() ) : null;
		list( $token, $cart ) = \ALC_Cart::create( $customer ? (int) $customer['id'] : null );
		if ( ! $cart ) {
			return;
		}
		self::claim( (int) $cart['id'], (int) $step['id'] );
		$added = false;
		foreach ( $lines as $line ) {
			$added = ! is_wp_error( \ALC_Cart::add( (int) $cart['id'], $line[0], $line[1] ) ) || $added;
		}
		if ( ! $added ) {
			return;
		}
		if ( '' !== $step['coupon'] ) {
			\ALC_Cart::add_coupon( (int) $cart['id'], $step['coupon'] );
		}
		if ( ! headers_sent() ) {
			setcookie(
				self::cookie( $step['id'] ),
				$token,
				array(
					'expires'  => time() + self::CART_DAYS * DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		self::$token = $token;
	}

	/**
	 * The store's checkout page sends the shopper's cart to the funnel checkout chosen in Settings.
	 *
	 * @return void
	 */
	public static function to_store_step() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks which page is asked.
		if ( Front::step() || is_admin() || 'GET' !== $method || isset( $_GET['elementor-preview'] ) || isset( $_GET['paypal'] ) || is_customize_preview() || is_preview() || ! \ALC_Storefront::is_page( 'checkout' ) ) {
			return;
		}
		$step = Checkout::store_step( self::KEY );
		$own  = $step ? self::shop_cart() : null;
		if ( ! $own ) {
			return;
		}
		self::claim( (int) $own['cart']['id'], (int) $step['id'], true );
		wp_safe_redirect( Funnels::url( $step['id'] ) );
		exit;
	}

	/**
	 * The store's checkout for the cart of the step.
	 *
	 * @return string HTML.
	 */
	public static function checkout_html() {
		$step = Front::step();
		$cart = $step ? self::step_cart( $step ) : null;
		if ( ! $cart || ! self::open_cart( $cart['cart'] ) ) {
			if ( $step && Checkout::is_store_step( $step ) ) {
				return '<p class="alfn-empty">' . esc_html__( 'Your cart is empty.', 'aluleth-funnels' ) . '</p>';
			}
			return '<p class="alfn-empty">' . esc_html__( 'This offer can not be bought at the moment.', 'aluleth-funnels' ) . '</p>';
		}
		$class = Checkout::classes( $step, 'commerce', array( 'alfn-checkout', 'alfn-checkout--commerce' ) );
		return '<div class="' . esc_attr( $class ) . '">' . \ALC_Storefront::checkout_for( $cart['token'] ) . '</div>';
	}

	/**
	 * Step an order was placed from (0: none).
	 *
	 * @param int $order_id Order id.
	 * @return int
	 */
	public static function order_step( $order_id ) {
		$step = (int) alc_get_order_meta( (int) $order_id, '_aluleth_funnel_step' );
		return $step ? $step : Orders::step_of( self::KEY, (int) $order_id );
	}

	/**
	 * An order was placed: it is marked with the step of its cart.
	 *
	 * @param array $order Order.
	 * @return void
	 */
	public static function order_created( $order ) {
		if ( ! is_array( $order ) || empty( $order['id'] ) || empty( $order['cart_id'] ) ) {
			return;
		}
		$cart_id = (int) $order['cart_id'];
		$step    = Funnels::step( self::cart_step( $cart_id ) );
		if ( ! $step || 'checkout' !== $step['type'] ) {
			return;
		}
		// A shop cart sent to the store checkout counts only while that step is still the store checkout.
		if ( self::is_shop_cart( $cart_id ) && ! Checkout::is_store_step( $step ) ) {
			return;
		}
		alc_update_order_meta( (int) $order['id'], '_aluleth_funnel_step', (int) $step['id'] );
		$cart  = \ALC_Cart::get( $cart_id );
		$bump  = 0;
		$bumps = $cart ? array_fill_keys( array_keys( Commerce_Checkout::shown_bumps( $step, $cart ) ), 0 ) : array();
		foreach ( \ALC_Orders::lines( (int) $order['id'] ) as $line ) {
			if ( 'product' !== $line['type'] ) {
				continue;
			}
			$meta = alc_get_order_line_meta( (int) $line['id'], 'options' );
			if ( is_array( $meta ) && isset( $meta[ Commerce_Checkout::BUMP ] ) && (int) $meta[ Commerce_Checkout::BUMP ] === (int) $step['id'] ) {
				$key           = isset( $meta[ Commerce_Checkout::BUMP_KEY ] ) && '' !== (string) $meta[ Commerce_Checkout::BUMP_KEY ] ? (string) $meta[ Commerce_Checkout::BUMP_KEY ] : 'main';
				$cents         = (int) $line['total'];
				$bump         += $cents;
				$bumps[ $key ] = ( isset( $bumps[ $key ] ) ? $bumps[ $key ] : 0 ) + max( 1, $cents );
			}
		}
		Orders::created( self::KEY, (int) $order['id'], $step, (int) $order['total'], strtoupper( (string) $order['currency'] ), $bump, 0, $bumps );
		Orders::method( self::KEY, (int) $order['id'], (string) $order['gateway'], self::gateway_title( (string) $order['gateway'] ) );
	}

	/**
	 * An order is paid.
	 *
	 * @param array $order Order.
	 * @return void
	 */
	public static function order_paid( $order ) {
		if ( ! is_array( $order ) || empty( $order['id'] ) || ! self::order_step( (int) $order['id'] ) ) {
			return;
		}
		$summary = alc_order_summary( (int) $order['id'] );
		Orders::method( self::KEY, (int) $order['id'], (string) $order['gateway'], self::gateway_title( (string) $order['gateway'] ) );
		Orders::paid(
			self::KEY,
			(int) $order['id'],
			array(
				'total'      => (int) $order['total'],
				'email'      => $summary ? (string) $summary['email'] : (string) $order['email'],
				'first_name' => $summary ? (string) $summary['first_name'] : '',
				'last_name'  => $summary ? (string) $summary['last_name'] : '',
			)
		);
	}

	/**
	 * Money given back on an order (part or all).
	 *
	 * @param array $order Order.
	 * @return void
	 */
	public static function order_refunded( $order ) {
		if ( is_array( $order ) && ! empty( $order['id'] ) && self::order_step( (int) $order['id'] ) ) {
			$refunded = (int) $order['refunded_total'];
			Orders::refund_to( self::KEY, (int) $order['id'], $refunded, $refunded >= (int) $order['total'] );
		}
	}

	/**
	 * After payment, the buyer goes to the next step of the funnel.
	 *
	 * @param string $url      Thank-you page.
	 * @param int    $order_id Order.
	 * @param string $key      Access key of the order.
	 * @return string
	 */
	public static function thanks_url( $url, $order_id, $key ) {
		try {
			$step = Funnels::step( self::order_step( (int) $order_id ) );
		} catch ( \Throwable $e ) {
			return $url;
		}
		$next = $step ? Funnels::next( $step['id'] ) : 0;
		if ( ! $next || '' === (string) $key || ! Funnels::is_live( $step['funnel'] ) ) {
			return $url;
		}
		return Funnels::url(
			$next,
			array(
				'alc_order' => (int) $order_id,
				'alc_key'   => rawurlencode( (string) $key ),
			)
		);
	}

	/**
	 * A cancelled payment brings the buyer back to the funnel checkout the order came from.
	 *
	 * @param string $url      Store checkout.
	 * @param int    $order_id Order.
	 * @return string
	 */
	public static function return_url( $url, $order_id ) {
		$step = Funnels::step( self::order_step( (int) $order_id ) );
		return $step && Funnels::is_live( $step['funnel'] ) ? Funnels::url( $step['id'] ) : $url;
	}

	/**
	 * The order of the address of a thank-you step (order and key), only an order of this
	 * funnel and only shortly after it was placed (or to its customer).
	 *
	 * @param array $step Step.
	 * @return array|null
	 */
	private static function viewed( array $step ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only; the key is the order's own access key.
		$id  = isset( $_GET['alc_order'] ) ? absint( $_GET['alc_order'] ) : 0;
		$key = isset( $_GET['alc_key'] ) ? sanitize_text_field( wp_unslash( $_GET['alc_key'] ) ) : '';
		// phpcs:enable
		$order = $id && '' !== $key ? \ALC_Orders::get_with_key( $id, $key ) : null;
		$from  = $order ? Funnels::step( self::order_step( (int) $order['id'] ) ) : null;
		if ( ! $order || ! $from || (int) $from['funnel'] !== (int) $step['funnel'] ) {
			return null;
		}
		$age   = time() - (int) strtotime( (string) $order['created_at'] . ' UTC' );
		$fresh = $age < Store_Woo::VIEW_HOURS * HOUR_IN_SECONDS;
		$sum   = alc_order_summary( (int) $order['id'] );
		$own   = $sum && $sum['user_id'] && is_user_logged_in() && get_current_user_id() === (int) $sum['user_id'];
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
		return $order ? (int) $order['id'] : 0;
	}

	/**
	 * Products of an order: id (variation), name, quantity and unit price (minor units).
	 *
	 * @param int $order_id Order id.
	 * @return array[]
	 */
	public static function order_lines( $order_id ) {
		$out = array();
		foreach ( \ALC_Orders::lines( (int) $order_id ) as $line ) {
			if ( 'product' !== $line['type'] ) {
				continue;
			}
			$qty   = max( 1, (int) $line['qty'] );
			$out[] = array(
				'id'    => (int) $line['variation_id'],
				'name'  => (string) $line['name'],
				'qty'   => $qty,
				'price' => (int) round( (int) $line['total'] / $qty ),
			);
		}
		return $out;
	}

	/**
	 * Lines of an order, for the thank-you page.
	 *
	 * @param int    $order_id Order id.
	 * @param string $currency Currency.
	 * @return array[] name, qty, total.
	 */
	private static function items_of( $order_id, $currency ) {
		$items = array();
		foreach ( \ALC_Orders::lines( (int) $order_id ) as $line ) {
			if ( 'product' !== $line['type'] ) {
				continue;
			}
			$items[] = array(
				'name'  => (string) $line['name'],
				'qty'   => (int) $line['qty'],
				'total' => html_entity_decode( wp_strip_all_tags( (string) alc_price( (int) $line['total'], $currency ) ), ENT_QUOTES, 'UTF-8' ),
			);
		}
		return $items;
	}

	/**
	 * The order shown on a thank-you step.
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
			$sum      = alc_order_summary( (int) $order['id'] );
			$statuses = array(
				'paid'               => __( 'Paid', 'aluleth-funnels' ),
				'partially_refunded' => __( 'Paid', 'aluleth-funnels' ),
				'refunded'           => __( 'Refunded', 'aluleth-funnels' ),
			);
			$status   = isset( $statuses[ $order['payment_status'] ] ) ? $statuses[ $order['payment_status'] ] : __( 'Waiting for payment', 'aluleth-funnels' );
			return array(
				'more'       => array(),
				'number'     => (string) $order['number'],
				'items'      => self::items_of( (int) $order['id'], (string) $order['currency'] ),
				'total'      => html_entity_decode( wp_strip_all_tags( (string) alc_price( (int) $order['total'], (string) $order['currency'] ) ), ENT_QUOTES, 'UTF-8' ),
				'email'      => (string) $order['email'],
				'first_name' => $sum ? (string) $sum['first_name'] : '',
				'status'     => $status,
				'extra'      => self::instructions( $order ),
			);
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * What the buyer must still do (bank transfer details), as the store's own thank-you page shows it.
	 *
	 * @param array $order Order.
	 * @return string HTML.
	 */
	private static function instructions( array $order ) {
		return method_exists( '\ALC_Storefront', 'instructions' ) ? '<div class="alc">' . \ALC_Storefront::instructions( $order ) . '</div>' : '';
	}

	/**
	 * Order an offer page answers.
	 *
	 * @param array $step Offer step.
	 * @param array $src  Reference (query or posted).
	 * @return array|null
	 */
	public static function offer_parent( array $step, array $src ) {
		return Commerce_Upsell::supported() ? Commerce_Upsell::parent( $step, $src ) : null;
	}

	/**
	 * Answer already given to an offer.
	 *
	 * @param array $paid Order.
	 * @param int   $step Step id.
	 * @return string
	 */
	public static function offer_answer( array $paid, $step ) {
		return Commerce_Upsell::answer( $paid, $step );
	}

	/**
	 * Records an answer.
	 *
	 * @param array  $paid   Order.
	 * @param int    $step   Step id.
	 * @param string $answer Answer.
	 * @param string $detail Detail.
	 * @return void
	 */
	public static function offer_mark( array $paid, $step, $answer, $detail = '' ) {
		Commerce_Upsell::mark( $paid, $step, $answer, $detail );
	}

	/**
	 * Whether the offer can be charged in one click.
	 *
	 * @param array $paid Order.
	 * @param array $step Step.
	 * @return true|\WP_Error
	 */
	public static function offer_ready( array $paid, array $step ) {
		return Commerce_Upsell::ready( $paid, $step );
	}

	/**
	 * What the buyer pays for the offer.
	 *
	 * @param array $paid Order.
	 * @param array $step Step.
	 * @return array|null
	 */
	public static function offer_prices( array $paid, array $step ) {
		return Commerce_Upsell::prices( $paid, $step );
	}

	/**
	 * Last check before a "yes" is charged (alfn_back: back to the offer page).
	 *
	 * @param array $paid Order.
	 * @param array $step Step.
	 * @return true|\WP_Error
	 */
	public static function offer_confirm( array $paid, array $step ) {
		return Commerce_Upsell::confirm( $paid, $step );
	}

	/**
	 * Charges the offer ('yes' paid, 'pending' not confirmed yet).
	 *
	 * @param array $paid Order.
	 * @param array $step Step.
	 * @return string|\WP_Error
	 */
	public static function offer_charge( array $paid, array $step ) {
		return Commerce_Upsell::charge( $paid, $step );
	}

	/**
	 * Payment methods and one-click offers.
	 *
	 * @return array<int, array{label: string, ok: bool, text: string}>
	 */
	public static function offer_methods() {
		return Commerce_Upsell::methods();
	}

	/**
	 * Whether a product can be a one-click offer (sold once, not a subscription).
	 *
	 * @param int $id Variation id.
	 * @return bool
	 */
	public static function offer_sellable( $id ) {
		return Commerce_Upsell::sellable( $id );
	}
}
