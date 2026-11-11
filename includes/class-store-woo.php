<?php
/**
 * WooCommerce: products of a checkout step, the cart prepared for it, the
 * store's own checkout shown in the step page, and what happens to the order.
 *
 * A shopper's own cart is kept aside while they are in a funnel checkout and
 * comes back when they return to the shop. Payment fields always come from
 * the store's gateways: card numbers never reach this plugin.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Store_Woo.
 */
final class Store_Woo {

	/**
	 * Store key.
	 */
	const KEY = 'woocommerce';

	/**
	 * WooCommerce session key of the funnel checkout in progress.
	 */
	const SESSION = 'aluleth_funnel';

	/**
	 * WooCommerce session key of the shopper's own cart, kept aside.
	 */
	const SAVED = 'aluleth_funnel_saved';

	/**
	 * Hours an order's details stay on the thank-you page for a visitor.
	 */
	const VIEW_HOURS = 2;

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( '\WooCommerce' ) && function_exists( 'WC' );
	}

	/**
	 * Name of the store.
	 *
	 * @return string
	 */
	public static function label() {
		return 'WooCommerce';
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
		add_filter( 'woocommerce_is_checkout', array( __CLASS__, 'is_checkout' ) );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'order_created' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'order_created' ) );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'paid' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'paid' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'paid' ) );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'refunds' ) );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'refunds' ) );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'refunds' ) );
		add_filter( 'woocommerce_get_checkout_order_received_url', array( __CLASS__, 'received_url' ), 20, 2 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'added_elsewhere' ) );
		add_action( 'template_redirect', array( __CLASS__, 'back_in_shop' ), 20 );
		// After back_in_shop (20): the shopper's own cart is back before it goes to the store checkout.
		add_action( 'template_redirect', array( __CLASS__, 'to_store_step' ), 21 );
		Woo_Checkout::hooks();
		Woo_Upsell::hooks();
	}

	/**
	 * Amount in cents as the store shows it (plain text).
	 *
	 * @param int $cents Amount.
	 * @return string
	 */
	public static function money( $cents ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $cents / 100 ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Currency code.
	 *
	 * @return string
	 */
	public static function currency() {
		return (string) get_woocommerce_currency();
	}

	/**
	 * Payment method of an order (id and name), or null when the order is gone.
	 *
	 * @param int $order_id Order id.
	 * @return string[]|null
	 */
	public static function order_method( $order_id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
		return $order ? array( (string) $order->get_payment_method(), (string) $order->get_payment_method_title() ) : null;
	}

	/**
	 * The order of the address of a thank-you step (order number and key), only
	 * an order of this funnel and only shortly after it was placed (or to its customer).
	 *
	 * @param array $step Step.
	 * @return \WC_Order|null
	 */
	private static function viewed( array $step ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only, checked against the order key.
		$id  = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable
		$order = $id && function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		if ( ! $order instanceof \WC_Order || '' === $key || ! hash_equals( (string) $order->get_order_key(), $key ) || (int) $order->get_meta( '_aluleth_funnel' ) !== (int) $step['funnel'] ) {
			return null;
		}
		$created = $order->get_date_created();
		$fresh   = $created && ( time() - $created->getTimestamp() ) < self::VIEW_HOURS * HOUR_IN_SECONDS;
		$own     = is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id();
		return $fresh || $own ? $order : null;
	}

	/**
	 * Id of the order shown on a thank-you step (0: none).
	 *
	 * @param array $step Step.
	 * @return int
	 */
	public static function viewed_order( array $step ) {
		$order = self::viewed( $step );
		return $order ? (int) $order->get_id() : 0;
	}

	/**
	 * Products of an order: id, name, quantity and unit price (cents, with tax).
	 *
	 * @param int $order_id Order id.
	 * @return array[]
	 */
	public static function order_lines( $order_id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
		$out   = array();
		if ( ! $order ) {
			return $out;
		}
		foreach ( $order->get_items() as $item ) {
			$qty   = max( 1, (int) $item->get_quantity() );
			$out[] = array(
				'id'    => (int) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() ),
				'name'  => (string) $item->get_name(),
				'qty'   => $qty,
				'price' => (int) round( ( (float) $item->get_total() + (float) $item->get_total_tax() ) * 100 / $qty ),
			);
		}
		return $out;
	}

	/**
	 * Address of an order in the admin ('' when it is gone).
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function order_admin_url( $order_id ) {
		// Built from the id, without loading the order (lists of thousands of orders).
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'get_order_admin_edit_url' ) ) {
			return (string) \Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_edit_url( (int) $order_id );
		}
		return admin_url( 'post.php?post=' . (int) $order_id . '&action=edit' );
	}

	/**
	 * Products and variations matching a search (variable products are listed by variation).
	 *
	 * @param string $term Search.
	 * @return array[] id, label, price.
	 */
	public static function search( $term ) {
		$store = \WC_Data_Store::load( 'product' );
		$ids   = $store->search_products( wc_clean( (string) $term ), '', true, false, 30 );
		$out   = array();
		foreach ( array_filter( array_map( 'absint', (array) $ids ) ) as $id ) {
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
	 * A product that can be sold in a checkout step, or null. Variations
	 * with an "any" attribute are left out: the buyer would have to choose it.
	 *
	 * @param int $id Product or variation id.
	 * @return array|null id, label, price (cents), text.
	 */
	public static function product( $id ) {
		$product = wc_get_product( (int) $id );
		if ( ! $product || $product->is_type( array( 'variable', 'grouped', 'external' ) ) ) {
			return null;
		}
		$parent = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		if ( 'publish' !== get_post_status( $parent ) ) {
			return null;
		}
		if ( $product->is_type( 'variation' ) && in_array( '', array_map( 'strval', $product->get_variation_attributes() ), true ) ) {
			return null;
		}
		$cents = (int) round( (float) wc_get_price_to_display( $product ) * 100 );
		// Prices shown before tax (shop setting): the buyer is told that tax is added, as in the shop.
		$note = wc_tax_enabled() && $product->is_taxable() && 'excl' === get_option( 'woocommerce_tax_display_shop' ) ? WC()->countries->ex_tax_or_vat() : '';
		return array(
			'id'    => (int) $product->get_id(),
			'label' => wp_strip_all_tags( $product->get_name() ),
			'price' => $cents,
			'text'  => self::money( $cents ),
			'note'  => (string) $note,
		);
	}

	/**
	 * Products of a step that can be bought now.
	 *
	 * @param array $step Step data.
	 * @return array[] product, qty.
	 */
	public static function buyable( array $step ) {
		$out = array();
		foreach ( $step['products'] as $line ) {
			$product = wc_get_product( $line['id'] );
			if ( $product && self::product( $line['id'] ) && $product->is_purchasable() && $product->is_in_stock() ) {
				$out[] = array(
					'product' => $product,
					'qty'     => $line['qty'],
				);
			}
		}
		return $out;
	}

	/**
	 * Product ids (variation ids for variations) of a step, sorted.
	 *
	 * @param array $step Step data.
	 * @return int[]
	 */
	private static function step_ids( array $step ) {
		$ids = array_map( 'intval', array_column( $step['products'], 'id' ) );
		foreach ( array_slice( $step['bumps'], 0, Checkout::bump_limit() ) as $bump ) {
			if ( ! empty( $bump['on'] ) && $bump['product'] ) {
				$ids[] = (int) $bump['product'];
			}
		}
		sort( $ids );
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Whether a funnel checkout is over: its order was placed and no longer
	 * waits for payment (a declined or abandoned payment can be tried again).
	 *
	 * @param mixed $marker Session marker.
	 * @return bool
	 */
	public static function closed( $marker ) {
		if ( ! is_array( $marker ) || empty( $marker['placed'] ) ) {
			return false;
		}
		if ( true === $marker['placed'] ) {
			return true;
		}
		$order = wc_get_order( (int) $marker['placed'] );
		return ! ( $order && $order->has_status( array( 'pending', 'failed', 'checkout-draft' ) ) );
	}

	/**
	 * Fills the cart with the products of a checkout step (once per visit, so
	 * the buyer's own changes stay). The shopper's own cart is kept aside.
	 *
	 * @param array $step   Step data.
	 * @param array $funnel Funnel data.
	 * @return void
	 */
	public static function prepare( array $step, array $funnel ) {
		if ( ! function_exists( 'wc_load_cart' ) ) {
			return;
		}
		if ( null === WC()->cart ) {
			wc_load_cart();
		}
		if ( ! WC()->cart || ! WC()->session ) {
			return;
		}
		if ( Checkout::is_store_step( $step ) ) {
			// The store checkout sells the shop cart as it is.
			$marker = WC()->session->get( self::SESSION );
			if ( ! WC()->cart->is_empty() && ( ! is_array( $marker ) || $marker['step'] !== $step['id'] || self::closed( $marker ) ) ) {
				WC()->session->set(
					self::SESSION,
					array(
						'funnel' => $step['funnel'],
						'step'   => $step['id'],
						'sig'    => 'store',
						'store'  => true,
					)
				);
				Woo_Checkout::reset();
			}
			return;
		}
		$sig    = md5( (string) wp_json_encode( array( $step['id'], $step['products'], $step['coupon'], $step['checkout']['choice'] ) ) );
		$marker = WC()->session->get( self::SESSION );
		// Same visit, cart untouched: nothing to do. After a paid order (the buyer comes back
		// to buy again in the same session) the checkout starts over.
		if ( is_array( $marker ) && isset( $marker['sig'] ) && $marker['sig'] === $sig && ! WC()->cart->is_empty() && ! self::closed( $marker ) ) {
			return;
		}
		$lines = self::buyable( $step );
		if ( ! $lines ) {
			// Nothing to sell: the shopper's cart stays as it is.
			return;
		}
		if ( 'one' === $step['checkout']['choice'] ) {
			// The buyer picks one option: the first one is in the cart to start with.
			$lines = array_slice( $lines, 0, 1 );
		}
		// The shopper's own cart (also when it was in the store checkout) is kept aside.
		if ( ( ! is_array( $marker ) || ! empty( $marker['store'] ) ) && ! WC()->cart->is_empty() && ! WC()->session->get( self::SAVED ) ) {
			WC()->session->set( self::SAVED, WC()->cart->get_cart_for_session() );
		}
		WC()->cart->empty_cart( false );
		foreach ( $lines as $line ) {
			$product = $line['product'];
			if ( $product->is_type( 'variation' ) ) {
				WC()->cart->add_to_cart( $product->get_parent_id(), $line['qty'], $product->get_id(), $product->get_variation_attributes() );
			} else {
				WC()->cart->add_to_cart( $product->get_id(), $line['qty'] );
			}
		}
		if ( '' !== $step['coupon'] && ! WC()->cart->is_empty() ) {
			WC()->cart->apply_coupon( $step['coupon'] );
			wc_clear_notices();
		}
		WC()->session->set(
			self::SESSION,
			array(
				'funnel' => $funnel['id'],
				'step'   => $step['id'],
				'sig'    => $sig,
			)
		);
		Woo_Checkout::reset();
		if ( ! is_user_logged_in() ) {
			WC()->session->set_customer_session_cookie( true );
		}
	}

	/**
	 * The store's checkout page sends the cart to the funnel checkout chosen in Settings.
	 *
	 * @return void
	 */
	public static function to_store_step() {
		if ( Front::step() || is_admin() || ! function_exists( 'is_wc_endpoint_url' ) || is_wc_endpoint_url() || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		$page = (int) wc_get_page_id( 'checkout' );
		if ( $page <= 0 || ! is_page( $page ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only checks which page is asked; nothing is saved.
		if ( 'GET' !== $method || isset( $_GET['pay_for_order'] ) || isset( $_GET['elementor-preview'] ) || is_customize_preview() || is_preview() ) {
			return;
		}
		$step = Checkout::store_step( self::KEY );
		if ( ! $step ) {
			return;
		}
		// Parameters sent back by payment or tracking plugins are kept; cart actions were already done here.
		$args = array_diff_key( array_filter( wp_unslash( $_GET ), 'is_string' ), array_flip( array( 'add-to-cart', 'added-to-cart', 'quantity', 'variation_id', 'product_id', 'apply_coupon', 'remove_coupon', 'remove_item', 'undo_item', 'removed_item', 'wc-ajax', '_wpnonce', 'order_again', 'cancel_order' ) ) );
		$args = array_map( 'rawurlencode', array_map( 'sanitize_text_field', $args ) );
		// phpcs:enable
		wp_safe_redirect( Funnels::url( $step['id'], $args ) );
		exit;
	}

	/**
	 * Something added to the cart outside a funnel: the cart is the shopper's again.
	 *
	 * @return void
	 */
	public static function added_elsewhere() {
		if ( Front::step() || Woo_Checkout::busy() || ! WC()->session || ! WC()->session->get( self::SESSION ) ) {
			return;
		}
		WC()->session->set( self::SESSION, null );
		Woo_Checkout::reset();
	}

	/**
	 * Back in the shop: the shopper's own cart comes back.
	 * - Still holding the funnel's products on the cart or checkout page: the own cart replaces them.
	 * - Cart empty (they bought in the funnel): the own cart comes back.
	 * - Products added since: the own cart is added to them.
	 *
	 * @return void
	 */
	public static function back_in_shop() {
		if ( Front::step() || is_admin() || ! WC()->session || ! WC()->cart ) {
			return;
		}
		$saved  = WC()->session->get( self::SAVED );
		$marker = WC()->session->get( self::SESSION );
		$shop   = function_exists( 'is_cart' ) && ( is_cart() || is_checkout() );
		if ( $marker && ! $shop ) {
			return;
		}
		// Back from a cancelled payment, or a link of the funnel checkout itself: the funnel offer stays.
		$referer = (string) wp_get_referer();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks that the parameter is there.
		if ( $marker && ! self::closed( $marker ) && ( isset( $_GET['cancel_order'] ) || false !== strpos( $referer, '/' . Types::base() . '/' ) ) ) {
			return;
		}
		if ( $marker ) {
			WC()->session->set( self::SESSION, null );
			Woo_Checkout::reset();
			// The funnel was paid (the buyer skipped WooCommerce's own order page, which would
			// have emptied the cart): what was bought does not stay in the cart.
			if ( self::closed( $marker ) && ( ! is_array( $saved ) || ! $saved ) ) {
				WC()->cart->empty_cart();
			}
		}
		if ( ! is_array( $saved ) || ! $saved ) {
			if ( null !== $saved ) {
				WC()->session->set( self::SAVED, null );
			}
			return;
		}
		WC()->session->set( self::SAVED, null );
		if ( $marker || WC()->cart->is_empty() ) {
			WC()->session->set( 'cart', $saved );
			WC()->cart->get_cart_from_session();
			WC()->cart->calculate_totals();
			return;
		}
		foreach ( $saved as $item ) {
			if ( empty( $item['product_id'] ) ) {
				continue;
			}
			WC()->cart->add_to_cart( (int) $item['product_id'], isset( $item['quantity'] ) ? (int) $item['quantity'] : 1, isset( $item['variation_id'] ) ? (int) $item['variation_id'] : 0, isset( $item['variation'] ) ? (array) $item['variation'] : array() );
		}
		wc_clear_notices();
	}

	/**
	 * The store's checkout, as set on its checkout page (Checkout block or shortcode).
	 *
	 * @return string HTML.
	 */
	public static function checkout_html() {
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			$step = Front::step();
			if ( $step && Checkout::is_store_step( $step ) ) {
				return '<p class="alfn-empty">' . esc_html__( 'Your cart is empty.', 'aluleth-funnels' ) . ' <a href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">' . esc_html__( 'Back to the shop', 'aluleth-funnels' ) . '</a></p>';
			}
			return '<p class="alfn-empty">' . esc_html__( 'This offer can not be bought at the moment.', 'aluleth-funnels' ) . '</p>';
		}
		$page  = wc_get_page_id( 'checkout' );
		$block = $page > 0 ? self::find_block( parse_blocks( (string) get_post_field( 'post_content', $page ) ) ) : null;
		$step  = Front::step();
		$kind  = $block ? 'block' : 'classic';
		$class = Checkout::classes( $step, 'woo-' . $kind, array( 'alfn-checkout', 'alfn-checkout--woo' ) );
		if ( $block ) {
			if ( $step && 'checkout' === $step['type'] ) {
				$block = Woo_Checkout::place_blocks( $block, $step );
			}
			return '<div class="' . esc_attr( $class ) . '">' . render_block( $block ) . '</div>';
		}
		if ( $step && 'checkout' === $step['type'] ) {
			wp_enqueue_script( 'aluleth-funnels-offer', plugins_url( 'assets/offer.js', ALULETH_FUNNELS_FILE ), array( 'jquery' ), ALULETH_FUNNELS_VERSION, true );
		}
		return '<div class="' . esc_attr( $class . ' alfn-checkout--classic' ) . '">' . do_shortcode( '[woocommerce_checkout]' ) . '</div>';
	}

	/**
	 * Finds the Checkout block in a page's blocks.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array|null
	 */
	private static function find_block( array $blocks ) {
		foreach ( $blocks as $block ) {
			if ( 'woocommerce/checkout' === $block['blockName'] ) {
				return $block;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = self::find_block( $block['innerBlocks'] );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * A funnel checkout step counts as the checkout for WooCommerce (its scripts and gateways load).
	 *
	 * @param bool $is Is the checkout.
	 * @return bool
	 */
	public static function is_checkout( $is ) {
		$step = Front::step();
		// An empty cart (no product chosen yet) shows our message instead of sending the visitor to the cart page.
		return ( $step && 'checkout' === $step['type'] && self::KEY === Front::store() && WC()->cart && ! WC()->cart->is_empty() ) ? true : $is;
	}

	/**
	 * An order was placed from a funnel checkout: it is marked with the step,
	 * but only when it holds exactly the step's products (so an order made
	 * later elsewhere in the shop is never taken for a funnel order).
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public static function order_created( $order ) {
		if ( ! $order instanceof \WC_Order || ! WC()->session ) {
			return;
		}
		$marker = WC()->session->get( self::SESSION );
		$step   = is_array( $marker ) && isset( $marker['step'] ) ? Funnels::step( (int) $marker['step'] ) : null;
		// Once the order is placed and paid (or on its way), no other order is the funnel's.
		if ( ! $step || 'checkout' !== $step['type'] || self::closed( $marker ) ) {
			return;
		}
		$ids = array();
		foreach ( $order->get_items() as $item ) {
			$ids[] = (int) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() );
		}
		// Every item must be a product of the step (some may be missing when out of stock),
		// except in the store checkout, which sells the shop cart.
		$store = ! empty( $marker['store'] ) && Checkout::is_store_step( $step );
		if ( ! $ids || ( ! $store && array_diff( $ids, self::step_ids( $step ) ) ) ) {
			return;
		}
		$order->update_meta_data( '_aluleth_funnel', $step['funnel'] );
		$order->update_meta_data( '_aluleth_funnel_step', $step['id'] );
		$order->save();
		// The cart stays the funnel's (not the shopper's own) but tags no other order.
		$marker['placed'] = (int) $order->get_id();
		WC()->session->set( self::SESSION, $marker );
		Woo_Checkout::reset();
		$bump  = 0;
		$bumps = array_fill_keys( array_keys( Woo_Checkout::shown_bumps( $step ) ), 0 );
		foreach ( $order->get_items() as $item ) {
			if ( (int) $item->get_meta( '_alfn_bump' ) ) {
				$cents         = (int) round( ( (float) $item->get_total() + (float) $item->get_total_tax() ) * 100 );
				$key           = (string) $item->get_meta( '_alfn_bump_key' );
				$bump         += $cents;
				$key           = '' !== $key ? $key : 'main';
				$bumps[ $key ] = ( isset( $bumps[ $key ] ) ? $bumps[ $key ] : 0 ) + max( 1, $cents );
			}
		}
		Orders::created( self::KEY, (int) $order->get_id(), $step, (int) round( (float) $order->get_total() * 100 ), (string) $order->get_currency(), $bump, 0, $bumps );
		Orders::method( self::KEY, (int) $order->get_id(), (string) $order->get_payment_method(), (string) $order->get_payment_method_title() );
		if ( $order->is_paid() ) {
			self::paid( (int) $order->get_id() );
		}
	}

	/**
	 * An order is paid (or confirmed for cash on delivery).
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public static function paid( $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order || ! (int) $order->get_meta( '_aluleth_funnel_step' ) ) {
			return;
		}
		Woo_Upsell::confirmed( $order );
		// The buyer may have paid another way than first chosen (order pay page).
		if ( ! (int) $order->get_parent_id() && ! $order->get_meta( '_aluleth_offer_of' ) ) {
			Orders::method( self::KEY, (int) $order->get_id(), (string) $order->get_payment_method(), (string) $order->get_payment_method_title() );
		}
		Orders::paid(
			self::KEY,
			(int) $order->get_id(),
			array(
				'total'      => (int) round( (float) $order->get_total() * 100 ),
				'email'      => (string) $order->get_billing_email(),
				'first_name' => (string) $order->get_billing_first_name(),
				'last_name'  => (string) $order->get_billing_last_name(),
			)
		);
	}

	/**
	 * Money given back (part or all), or the order cancelled.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public static function refunds( $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order || ! (int) $order->get_meta( '_aluleth_funnel_step' ) ) {
			return;
		}
		$refunded = (int) round( (float) $order->get_total_refunded() * 100 );
		$full     = $order->has_status( array( 'refunded', 'cancelled' ) ) || $refunded >= (int) round( (float) $order->get_total() * 100 );
		Orders::refund_to( self::KEY, (int) $order->get_id(), $refunded, $full );
	}

	/**
	 * Order an offer page answers.
	 *
	 * @param array $step Offer step.
	 * @param array $src  Reference (query or posted).
	 * @return array|null
	 */
	public static function offer_parent( array $step, array $src ) {
		return Woo_Upsell::parent( $step, $src );
	}

	/**
	 * Answer already given to an offer.
	 *
	 * @param array $paid Order.
	 * @param int   $step Step id.
	 * @return string
	 */
	public static function offer_answer( array $paid, $step ) {
		return Woo_Upsell::answer( $paid, $step );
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
		Woo_Upsell::mark( $paid, $step, $answer, $detail );
	}

	/**
	 * Whether the offer can be charged in one click.
	 *
	 * @param array $paid Order.
	 * @param array $step Step.
	 * @return true|\WP_Error
	 */
	public static function offer_ready( array $paid, array $step ) {
		return Woo_Upsell::ready( $paid, $step );
	}

	/**
	 * What the offer costs the buyer of an order (prices shown, tax, amount charged).
	 *
	 * @param array $paid Order.
	 * @param array $step Step.
	 * @return array|null regular, price (cents as shown), tax, total, exempt, incl.
	 */
	public static function offer_prices( array $paid, array $step ) {
		$prices = Woo_Upsell::prices( $paid, $step );
		if ( ! $prices ) {
			return null;
		}
		return array(
			'regular'   => $prices['regular'],
			'price'     => $prices['price'],
			'tax'       => (int) round( $prices['tax'] * 100 ),
			'total'     => (int) round( $prices['total'] * 100 ),
			'exempt'    => $prices['exempt'],
			'incl'      => $prices['incl'],
			'tax_label' => WC()->countries->tax_or_vat(),
			'ex_label'  => WC()->countries->ex_tax_or_vat(),
		);
	}

	/**
	 * Charges the offer ('yes' paid, 'pending' not confirmed yet).
	 *
	 * @param array $paid Order.
	 * @param array $step Step.
	 * @return string|\WP_Error
	 */
	public static function offer_charge( array $paid, array $step ) {
		return Woo_Upsell::charge( $paid, $step );
	}

	/**
	 * Payment methods and one-click offers.
	 *
	 * @return array<int, array{label: string, ok: bool, text: string}>
	 */
	public static function offer_methods() {
		return Woo_Upsell::methods();
	}

	/**
	 * Whether a product can be a one-click offer.
	 *
	 * @param int $id Product id.
	 * @return bool
	 */
	public static function offer_sellable( $id ) {
		return Woo_Upsell::sellable( $id );
	}

	/**
	 * After payment, the buyer goes to the next step of the funnel (if it is still live).
	 *
	 * @param string    $url   Order received address.
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	public static function received_url( $url, $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return $url;
		}
		$step = Funnels::step( (int) $order->get_meta( '_aluleth_funnel_step' ) );
		$next = $step ? Funnels::next( $step['id'] ) : 0;
		if ( ! $next || ! Funnels::is_live( $step['funnel'] ) ) {
			return $url;
		}
		return Funnels::url(
			$next,
			array(
				'order' => (int) $order->get_id(),
				'key'   => $order->get_order_key(),
			)
		);
	}

	/**
	 * The order shown on a thank-you step: only an order of this funnel, with
	 * its order key, and only shortly after it was placed (or to its customer).
	 * WooCommerce's own thank-you hooks run, so payment instructions (bank
	 * transfer…) and tracking plugins work as on the store's own page.
	 *
	 * @param array $step Thank-you step.
	 * @return array|null number, items, total, email, first_name, status, extra (HTML).
	 */
	public static function order_view( array $step ) {
		$order = self::viewed( $step );
		if ( ! $order ) {
			return null;
		}
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'  => (string) $item->get_name(),
				'qty'   => (int) $item->get_quantity(),
				'total' => html_entity_decode( wp_strip_all_tags( wc_price( (float) $item->get_total() + (float) $item->get_total_tax(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ),
			);
		}
		ob_start();
		// Our block shows the order: WooCommerce's own table and addresses are left out.
		$table = has_action( 'woocommerce_thankyou', 'woocommerce_order_details_table' );
		if ( false !== $table ) {
			remove_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', $table );
		}
		do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WooCommerce's own hook.
		do_action( 'woocommerce_thankyou', $order->get_id() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
		$extra = (string) ob_get_clean();
		if ( false !== $table ) {
			add_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', $table );
		}
		$more = array();
		foreach ( Orders::children( self::KEY, (int) $order->get_id() ) as $child_id ) {
			$child = wc_get_order( $child_id );
			if ( ! $child || ! ( $child->is_paid() || $child->has_status( array( 'pending', 'on-hold' ) ) ) ) {
				continue;
			}
			$lines = array();
			foreach ( $child->get_items() as $item ) {
				$lines[] = array(
					'name'  => (string) $item->get_name(),
					'qty'   => (int) $item->get_quantity(),
					'total' => html_entity_decode( wp_strip_all_tags( wc_price( (float) $item->get_total() + (float) $item->get_total_tax(), array( 'currency' => $child->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' ),
				);
			}
			$more[] = array(
				'number' => (string) $child->get_order_number(),
				'items'  => $lines,
				'total'  => html_entity_decode( wp_strip_all_tags( $child->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ),
				'status' => wc_get_order_status_name( $child->get_status() ),
			);
		}
		return array(
			'more'       => $more,
			'number'     => (string) $order->get_order_number(),
			'items'      => $items,
			'total'      => html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ),
			'email'      => (string) $order->get_billing_email(),
			'first_name' => (string) $order->get_billing_first_name(),
			'status'     => wc_get_order_status_name( $order->get_status() ),
			'extra'      => $extra,
		);
	}
}
