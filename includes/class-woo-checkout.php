<?php
/**
 * WooCommerce checkout of a funnel step: options the buyer can pick,
 * quantities, the order bump, the fields asked and the layout. Works with
 * the Checkout block (inner blocks + Store API) and with the classic
 * checkout shortcode.
 *
 * Every change the browser asks for is checked against the step's settings,
 * and prices of the bump come from the product's own price: the browser
 * never sends a price.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Woo_Checkout.
 */
final class Woo_Checkout {

	/**
	 * Namespace of our data in the Store API.
	 */
	const NS = 'aluleth-funnels';

	/**
	 * Cart item key of a bump line (the step id).
	 */
	const BUMP = 'alfn_bump';

	/**
	 * Cart item key of the bump a line belongs to (the bump key).
	 */
	const BUMP_KEY = 'alfn_bump_key';

	/**
	 * Step of the funnel checkout in progress, cached for the request.
	 *
	 * @var array|null|false
	 */
	private static $current = false;

	/**
	 * Whether we are changing the cart ourselves (not the shopper adding something elsewhere).
	 *
	 * @var bool
	 */
	private static $busy = false;

	/**
	 * Whether the cart is being changed by the funnel checkout itself.
	 *
	 * @return bool
	 */
	public static function busy() {
		return self::$busy;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		// Fields.
		add_filter( 'woocommerce_get_country_locale_default', array( __CLASS__, 'locale_default' ), 50 );
		add_filter( 'woocommerce_get_country_locale_base', array( __CLASS__, 'locale_default' ), 50 );
		add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'locale' ), 50 );
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'billing_fields' ), 50 );
		foreach ( array( 'phone', 'company' ) as $field ) {
			add_filter( 'option_woocommerce_checkout_' . $field . '_field', array( __CLASS__, 'field_option_' . $field ), 50 );
			add_filter( 'default_option_woocommerce_checkout_' . $field . '_field', array( __CLASS__, 'field_option_' . $field ), 50 );
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'block_fields' ), 100 );
		// Bump price and the cart.
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'prices' ), 20 );
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'keep_bump_in_funnel' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'line_item' ), 10, 3 );
		// Classic checkout.
		add_action( 'woocommerce_checkout_before_customer_details', array( __CLASS__, 'classic_offer' ) );
		add_action( 'woocommerce_after_checkout_billing_form', array( __CLASS__, 'classic_bump_contact' ) );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'classic_bump_pay' ) );
		add_action( 'woocommerce_checkout_order_review', array( __CLASS__, 'classic_bump_summary' ), 15 );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'classic_update' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( __CLASS__, 'classic_fragments' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'classic_recheck' ), 10, 2 );
		add_action( 'woocommerce_store_api_cart_errors', array( __CLASS__, 'block_recheck' ), 10, 2 );
		// Checkout block.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'store_api' ) );
		}
		add_action( 'woocommerce_blocks_checkout_block_registration', array( __CLASS__, 'block_integration' ) );
	}

	/**
	 * The checkout step this request belongs to (a funnel checkout not placed yet), or null.
	 *
	 * @return array|null
	 */
	public static function current() {
		if ( false !== self::$current ) {
			return self::$current;
		}
		$step = null;
		if ( function_exists( 'WC' ) && WC()->session ) {
			$marker = WC()->session->get( Store_Woo::SESSION );
			if ( is_array( $marker ) && ! empty( $marker['step'] ) && ! Store_Woo::closed( $marker ) ) {
				$found = Funnels::step( (int) $marker['step'] );
				$step  = $found && 'checkout' === $found['type'] && Store_Woo::KEY === Front::store_of( $found ) && ( Funnels::is_live( $found['funnel'] ) || Front::can_preview() ) ? $found : null;
			}
			self::$current = $step;
		}
		return $step;
	}

	/**
	 * Forgets the cached step (after the marker changed).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$current = false;
	}

	/**
	 * Setting of a field in the current funnel checkout ('store' when none).
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	private static function field( $key ) {
		$step = self::current();
		return $step ? $step['checkout']['fields'][ $key ] : 'store';
	}

	/**
	 * Whether the billing address is left out (asked only when something is shipped).
	 *
	 * @return bool
	 */
	private static function no_address() {
		if ( 'auto' !== self::field( 'address' ) || ! WC()->cart ) {
			return false;
		}
		return ! WC()->cart->needs_shipping();
	}

	/**
	 * Applies a choice to one address field of the locale.
	 *
	 * @param array  $field  Field data.
	 * @param string $choice required, optional, hidden.
	 * @return array
	 */
	private static function apply_choice( array $field, $choice ) {
		if ( 'required' === $choice ) {
			$field['required'] = true;
			$field['hidden']   = false;
		} elseif ( 'optional' === $choice ) {
			$field['required'] = false;
			$field['hidden']   = false;
		} elseif ( 'hidden' === $choice ) {
			$field['required'] = false;
			$field['hidden']   = true;
		}
		return $field;
	}

	/**
	 * Address fields left out when the address is not needed.
	 *
	 * @return string[]
	 */
	private static function address_keys() {
		return array( 'address_1', 'address_2', 'city', 'state', 'postcode' );
	}

	/**
	 * Default address fields of the locale.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function locale_default( $fields ) {
		if ( ! self::current() || ! is_array( $fields ) ) {
			return $fields;
		}
		foreach ( array( 'last_name', 'company' ) as $key ) {
			if ( isset( $fields[ $key ] ) ) {
				$fields[ $key ] = self::apply_choice( (array) $fields[ $key ], self::field( $key ) );
			}
		}
		if ( self::no_address() ) {
			foreach ( self::address_keys() as $key ) {
				if ( isset( $fields[ $key ] ) ) {
					$fields[ $key ] = self::apply_choice( (array) $fields[ $key ], 'hidden' );
				}
			}
		}
		return $fields;
	}

	/**
	 * Country by country locale (countries can ask for a state or postcode on their own).
	 *
	 * @param array $locales Locales.
	 * @return array
	 */
	public static function locale( $locales ) {
		if ( ! self::current() || ! is_array( $locales ) ) {
			return $locales;
		}
		$hide = self::no_address();
		foreach ( $locales as $country => $fields ) {
			if ( ! is_array( $fields ) ) {
				continue;
			}
			foreach ( array( 'last_name', 'company' ) as $key ) {
				if ( 'store' !== self::field( $key ) ) {
					$locales[ $country ][ $key ] = self::apply_choice( isset( $fields[ $key ] ) ? (array) $fields[ $key ] : array(), self::field( $key ) );
				}
			}
			if ( $hide ) {
				foreach ( self::address_keys() as $key ) {
					$locales[ $country ][ $key ] = self::apply_choice( isset( $fields[ $key ] ) ? (array) $fields[ $key ] : array(), 'hidden' );
				}
			}
		}
		return $locales;
	}

	/**
	 * The Checkout block starts from its own list of fields (before a country
	 * is chosen): the choices of this checkout are applied to it in the page.
	 *
	 * @return void
	 */
	public static function block_fields() {
		$step = Front::step();
		if ( ! $step || 'checkout' !== $step['type'] || Store_Woo::KEY !== Front::store() || ! self::current() ) {
			return;
		}
		$changes = array();
		foreach ( array( 'last_name', 'company', 'phone' ) as $key ) {
			$choice = self::field( $key );
			if ( 'store' !== $choice ) {
				$changes[ $key ] = array(
					'required' => 'required' === $choice,
					'hidden'   => 'hidden' === $choice,
				);
			}
		}
		if ( self::no_address() ) {
			foreach ( self::address_keys() as $key ) {
				$changes[ $key ] = array(
					'required' => false,
					'hidden'   => true,
				);
			}
		}
		if ( ! $changes ) {
			return;
		}
		$script = '(function(s,c){if(!s||!s.defaultFields){return;}Object.keys(c).forEach(function(k){if(s.defaultFields[k]){s.defaultFields[k].required=c[k].required;s.defaultFields[k].hidden=c[k].hidden;}});})(window.wcSettings,' . wp_json_encode( $changes ) . ');';
		wp_add_inline_script( 'wc-settings', $script, 'after' );
	}

	/**
	 * Billing fields of the classic checkout.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function billing_fields( $fields ) {
		if ( ! self::current() || ! is_array( $fields ) ) {
			return $fields;
		}
		$keys = array(
			'last_name' => 'billing_last_name',
			'company'   => 'billing_company',
			'phone'     => 'billing_phone',
		);
		foreach ( $keys as $key => $name ) {
			$choice = self::field( $key );
			if ( 'hidden' === $choice ) {
				unset( $fields[ $name ] );
			} elseif ( 'required' === $choice || 'optional' === $choice ) {
				if ( isset( $fields[ $name ] ) ) {
					$fields[ $name ]['required'] = 'required' === $choice;
				}
			}
		}
		if ( self::no_address() ) {
			foreach ( self::address_keys() as $key ) {
				unset( $fields[ 'billing_' . $key ] );
			}
		}
		return $fields;
	}

	/**
	 * Phone field of the Checkout block.
	 *
	 * @param mixed $value Store setting.
	 * @return mixed
	 */
	public static function field_option_phone( $value ) {
		$choice = self::current() ? self::field( 'phone' ) : 'store';
		return 'store' === $choice ? $value : $choice;
	}

	/**
	 * Company field of the Checkout block.
	 *
	 * @param mixed $value Store setting.
	 * @return mixed
	 */
	public static function field_option_company( $value ) {
		$choice = self::current() ? self::field( 'company' ) : 'store';
		return 'store' === $choice ? $value : $choice;
	}

	/**
	 * Product of a cart line (variation or product).
	 *
	 * @param array $item Cart item.
	 * @return int
	 */
	private static function line_id( array $item ) {
		return (int) ( ! empty( $item['variation_id'] ) ? $item['variation_id'] : ( isset( $item['product_id'] ) ? $item['product_id'] : 0 ) );
	}

	/**
	 * The product of a bump, when it can be bought now.
	 *
	 * @param array      $step Step data.
	 * @param array|null $bump Bump (null: the first one).
	 * @return \WC_Product|null
	 */
	public static function bump_product( array $step, $bump = null ) {
		$bump = is_array( $bump ) ? $bump : $step['bump'];
		if ( empty( $bump['on'] ) || ! Store_Woo::product( $bump['product'] ) ) {
			return null;
		}
		$product = wc_get_product( $bump['product'] );
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return null;
		}
		// A product already sold in the step (or already in the cart) is not offered again.
		if ( in_array( (int) $product->get_id(), array_map( 'intval', array_column( $step['products'], 'id' ) ), true ) ) {
			return null;
		}
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $item ) {
			if ( empty( $item[ self::BUMP ] ) && self::line_id( $item ) === (int) $product->get_id() ) {
				return null;
			}
		}
		return $product;
	}

	/**
	 * Key of the bump a cart line belongs to.
	 *
	 * @param array $item Cart item.
	 * @return string
	 */
	private static function item_bump( array $item ) {
		// Lines made before bumps had keys belong to the first bump.
		return isset( $item[ self::BUMP_KEY ] ) && '' !== (string) $item[ self::BUMP_KEY ] ? (string) $item[ self::BUMP_KEY ] : 'main';
	}

	/**
	 * What the bump conditions look at in the cart: its products (the step's
	 * own ones too while a bump replaces them), total, country and coupons.
	 *
	 * @param array $step Step data.
	 * @return array
	 */
	public static function facts( array $step ) {
		$facts = Checkout::blank_facts();
		if ( ! WC()->cart ) {
			return $facts;
		}
		$products = array();
		$total    = 0;
		$taken    = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! empty( $item[ self::BUMP ] ) ) {
				$bump = (int) $item[ self::BUMP ] === $step['id'] ? Checkout::bump_by_key( $step, self::item_bump( $item ) ) : null;
				if ( $bump ) {
					$taken[] = $bump['key'];
				}
				if ( $bump && 'replace' === Checkout::kind( $bump ) ) {
					// The conditions see the checkout's own products, as if the bump did not replace them.
					foreach ( Store_Woo::buyable( $step ) as $line ) {
						$products[] = (int) $line['product']->get_id();
						$products[] = (int) $line['product']->get_parent_id();
						$total     += self::raw_cents( $line['product'] ) * (int) $line['qty'];
						if ( 'one' === $step['checkout']['choice'] ) {
							break;
						}
					}
				}
				continue;
			}
			$products[] = (int) ( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
			$products[] = (int) ( isset( $item['variation_id'] ) ? $item['variation_id'] : 0 );
			if ( ! empty( $item['data'] ) && $item['data'] instanceof \WC_Product ) {
				$total += (int) round( (float) $item['data']->get_price( 'edit' ) * 100 ) * (int) $item['quantity'];
			}
		}
		$facts['products'] = array_values( array_unique( array_filter( $products ) ) );
		$facts['total']    = $total;
		$facts['country']  = WC()->customer ? strtoupper( (string) WC()->customer->get_billing_country() ) : '';
		$facts['coupons']  = array_values( array_map( 'strval', WC()->cart->get_applied_coupons() ) );
		$facts['taken']    = $taken;
		return $facts;
	}

	/**
	 * Bumps the buyer sees now, with their products.
	 *
	 * @param array $step Step data.
	 * @return array[] bump, product.
	 */
	public static function shown_bumps( array $step ) {
		$out = array();
		foreach ( Checkout::shown( $step, self::facts( $step ) ) as $bump ) {
			$product = self::bump_product( $step, $bump );
			if ( $product ) {
				$out[ $bump['key'] ] = array(
					'bump'    => $bump,
					'product' => $product,
				);
			}
		}
		return $out;
	}

	/**
	 * Store price of a product in cents (as entered, before the display tax setting).
	 *
	 * @param \WC_Product $product Product.
	 * @return int
	 */
	private static function raw_cents( $product ) {
		return (int) round( (float) $product->get_price( 'edit' ) * 100 );
	}

	/**
	 * Price text of a product at a price (with the store's tax display).
	 *
	 * @param \WC_Product $product Product.
	 * @param int         $cents   Price in cents (as entered).
	 * @return string
	 */
	private static function price_text( $product, $cents ) {
		$shown = wc_get_price_to_display( $product, array( 'price' => $cents / 100 ) );
		return html_entity_decode( wp_strip_all_tags( wc_price( $shown ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Cart line of a bump of a step.
	 *
	 * @param array  $step Step data.
	 * @param string $key  Bump key ('' : the first bump).
	 * @return string Cart item key ('' when not).
	 */
	private static function bump_key( array $step, $key = '' ) {
		$key = '' === (string) $key ? $step['bump']['key'] : (string) $key;
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $cart_key => $item ) {
			if ( isset( $item[ self::BUMP ] ) && (int) $item[ self::BUMP ] === $step['id'] && self::item_bump( $item ) === $key ) {
				return (string) $cart_key;
			}
		}
		return '';
	}

	/**
	 * Changes the buyer asked for: another option, a quantity, a bump.
	 *
	 * @param array $step Step data.
	 * @param array $ask  action (option, qty, bump), id, qty, on, bump (key).
	 * @return bool Whether something changed.
	 */
	public static function apply( array $step, array $ask ) {
		if ( ! WC()->cart ) {
			return false;
		}
		self::$busy = true;
		try {
			return self::change( $step, $ask );
		} finally {
			self::$busy = false;
		}
	}

	/**
	 * Adds a product to the cart.
	 *
	 * @param \WC_Product $product Product.
	 * @param int         $qty     Quantity.
	 * @param array       $data    Cart item data.
	 * @return bool
	 */
	private static function add( $product, $qty, array $data = array() ) {
		$parent = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$var    = $product->is_type( 'variation' ) ? $product->get_id() : 0;
		$attrs  = $product->is_type( 'variation' ) ? $product->get_variation_attributes() : array();
		return (bool) WC()->cart->add_to_cart( $parent, $qty, $var, $attrs, $data );
	}

	/**
	 * Cart line of a bump of the step that replaced its products ('' none).
	 *
	 * @param array  $step   Step data.
	 * @param string $except Bump key left out.
	 * @return string
	 */
	private static function replace_line( array $step, $except = '' ) {
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $cart_key => $item ) {
			if ( empty( $item[ self::BUMP ] ) || (int) $item[ self::BUMP ] !== $step['id'] || self::item_bump( $item ) === (string) $except ) {
				continue;
			}
			$bump = Checkout::bump_by_key( $step, self::item_bump( $item ) );
			if ( $bump && 'replace' === Checkout::kind( $bump ) ) {
				return (string) $cart_key;
			}
		}
		return '';
	}

	/**
	 * The step's own products go back in the cart (a bump that replaced them was taken out).
	 *
	 * @param array $step Step data.
	 * @return void
	 */
	private static function restore_main( array $step ) {
		if ( '' !== self::replace_line( $step ) ) {
			return; // Another bump still replaces them.
		}
		$ids = array_map( 'intval', array_column( $step['products'], 'id' ) );
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( empty( $item[ self::BUMP ] ) && in_array( self::line_id( $item ), $ids, true ) ) {
				return;
			}
		}
		$lines = Store_Woo::buyable( $step );
		if ( 'one' === $step['checkout']['choice'] ) {
			$lines = array_slice( $lines, 0, 1 );
		}
		foreach ( $lines as $line ) {
			self::add( $line['product'], $line['qty'] );
		}
	}

	/**
	 * Does the change (see apply()).
	 *
	 * @param array $step Step data.
	 * @param array $ask  Change.
	 * @return bool
	 */
	private static function change( array $step, array $ask ) {
		$action = isset( $ask['action'] ) ? (string) $ask['action'] : '';
		$ids    = array_map( 'intval', array_column( $step['products'], 'id' ) );
		$qtys   = array_combine( $ids, array_map( 'intval', array_column( $step['products'], 'qty' ) ) );
		if ( 'bump' === $action ) {
			$want = isset( $ask['bump'] ) ? substr( sanitize_key( (string) $ask['bump'] ), 0, 12 ) : '';
			$bump = Checkout::bump_by_key( $step, '' !== $want ? $want : $step['bump']['key'] );
			if ( ! $bump ) {
				return false;
			}
			$key = self::bump_key( $step, $bump['key'] );
			if ( empty( $ask['on'] ) ) {
				if ( ! $key ) {
					return false;
				}
				WC()->cart->remove_cart_item( $key );
				if ( 'replace' === $bump['kind'] ) {
					self::restore_main( $step );
				}
				return true;
			}
			$shown = self::shown_bumps( $step );
			if ( $key || ! isset( $shown[ $bump['key'] ] ) ) {
				return false;
			}
			if ( 'replace' === Checkout::kind( $bump ) ) {
				// One replacement at a time.
				$other = self::replace_line( $step, $bump['key'] );
				if ( '' !== $other ) {
					WC()->cart->remove_cart_item( $other );
				}
				// The bump takes the place of the step's products.
				foreach ( WC()->cart->get_cart() as $cart_key => $item ) {
					if ( empty( $item[ self::BUMP ] ) && in_array( self::line_id( $item ), $ids, true ) ) {
						WC()->cart->remove_cart_item( $cart_key );
					}
				}
			}
			$done = self::add(
				$shown[ $bump['key'] ]['product'],
				1,
				array(
					self::BUMP     => $step['id'],
					self::BUMP_KEY => $bump['key'],
				)
			);
			if ( ! $done && 'replace' === Checkout::kind( $bump ) ) {
				self::restore_main( $step );
			}
			return $done;
		}
		$id = isset( $ask['id'] ) ? absint( $ask['id'] ) : 0;
		if ( ! in_array( $id, $ids, true ) || '' !== self::replace_line( $step ) ) {
			return false; // Not a product of the step, or a bump replaced them.
		}
		if ( 'option' === $action && 'one' === $step['checkout']['choice'] ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! Store_Woo::product( $id ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return false;
			}
			foreach ( WC()->cart->get_cart() as $key => $item ) {
				if ( ! isset( $item[ self::BUMP ] ) && in_array( self::line_id( $item ), $ids, true ) ) {
					WC()->cart->remove_cart_item( $key );
				}
			}
			self::add( $product, $qtys[ $id ] );
			return true;
		}
		if ( 'qty' === $action && $step['checkout']['qty'] ) {
			$qty = max( 1, min( 99, isset( $ask['qty'] ) ? absint( $ask['qty'] ) : 1 ) );
			foreach ( WC()->cart->get_cart() as $key => $item ) {
				if ( ! isset( $item[ self::BUMP ] ) && self::line_id( $item ) === $id ) {
					return (bool) WC()->cart->set_quantity( $key, $qty, true );
				}
			}
		}
		return false;
	}

	/**
	 * Bump lines get the bump price (worked out from the product's own price).
	 *
	 * @param \WC_Cart $cart Cart.
	 * @return void
	 */
	public static function prices( $cart ) {
		if ( ! $cart instanceof \WC_Cart ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item[ self::BUMP ] ) || empty( $item['data'] ) || ! $item['data'] instanceof \WC_Product ) {
				continue;
			}
			// One bump item, never more at the bump price.
			if ( 1 !== (int) $item['quantity'] ) {
				$cart->cart_contents[ $key ]['quantity'] = 1;
			}
			$step = Funnels::step( (int) $item[ self::BUMP ] );
			$bump = $step ? Checkout::bump_by_key( $step, self::item_bump( $item ) ) : null;
			if ( ! $bump || self::line_id( $item ) !== (int) $bump['product'] ) {
				continue; // Taken out of the cart when it loads (keep_bump_in_funnel()).
			}
			$product = wc_get_product( $item['data']->get_id() );
			if ( $product ) {
				$item['data']->set_price( Checkout::bump_price( self::raw_cents( $product ), $bump ) / 100 );
			}
		}
	}

	/**
	 * A bump line only stays in the cart of its own funnel checkout (its price is for there only),
	 * while its bump is still offered to this buyer.
	 *
	 * @param \WC_Cart $cart Cart.
	 * @return void
	 */
	public static function keep_bump_in_funnel( $cart ) {
		if ( ! $cart instanceof \WC_Cart || self::$busy ) {
			return;
		}
		$step    = self::current();
		$shown   = null;
		$restore = false;
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item[ self::BUMP ] ) ) {
				continue;
			}
			if ( $step && (int) $item[ self::BUMP ] === $step['id'] ) {
				$shown = null === $shown ? self::shown_bumps( $step ) : $shown;
				$bkey  = self::item_bump( $item );
				if ( isset( $shown[ $bkey ] ) && (int) $shown[ $bkey ]['product']->get_id() === self::line_id( $item ) ) {
					continue;
				}
				$bump    = Checkout::bump_by_key( $step, self::item_bump( $item ) );
				$restore = $restore || ( $bump && 'replace' === $bump['kind'] );
			}
			unset( $cart->cart_contents[ $key ] );
		}
		if ( $restore && WC()->cart === $cart ) {
			self::$busy = true;
			try {
				self::restore_main( $step );
			} finally {
				self::$busy = false;
			}
		}
	}

	/**
	 * Label of a bump line in the cart and checkout.
	 *
	 * @param array $data Item data shown.
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function item_data( $data, $item ) {
		if ( ! empty( $item[ self::BUMP ] ) ) {
			$data[] = array(
				'key'   => __( 'Offer', 'aluleth-funnels' ),
				'value' => __( 'Added at checkout', 'aluleth-funnels' ),
			);
		}
		return $data;
	}

	/**
	 * The order line of a bump is marked (step and bump).
	 *
	 * @param \WC_Order_Item_Product $line   Order line.
	 * @param string                 $key    Cart item key.
	 * @param array                  $values Cart item.
	 * @return void
	 */
	public static function line_item( $line, $key, $values ) {
		if ( ! empty( $values[ self::BUMP ] ) && is_object( $line ) && method_exists( $line, 'add_meta_data' ) ) {
			$line->add_meta_data( '_alfn_bump', (int) $values[ self::BUMP ], true );
			$line->add_meta_data( '_alfn_bump_key', self::item_bump( $values ), true );
		}
	}

	/**
	 * What the buyer sees of a step's checkout settings (for the block and the classic checkout).
	 *
	 * @param array $step Step data.
	 * @return array step, choice, qty, options[], bumps[], bump (the first one shown, or null).
	 */
	public static function view( array $step ) {
		$lines = array();
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $item ) {
			if ( empty( $item[ self::BUMP ] ) ) {
				$lines[ self::line_id( $item ) ] = (int) $item['quantity'];
			}
		}
		$options = array();
		foreach ( $step['products'] as $line ) {
			$product = wc_get_product( $line['id'] );
			$info    = Store_Woo::product( $line['id'] );
			if ( ! $product || ! $info || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				continue;
			}
			$options[] = array(
				'id'       => $info['id'],
				'label'    => $info['label'],
				'price'    => $info['text'],
				'qty'      => isset( $lines[ $info['id'] ] ) ? $lines[ $info['id'] ] : $line['qty'],
				'selected' => isset( $lines[ $info['id'] ] ),
			);
		}
		$bumps = array();
		foreach ( self::shown_bumps( $step ) as $key => $shown ) {
			$bump    = $shown['bump'];
			$product = $shown['product'];
			$regular = self::raw_cents( $product );
			$price   = Checkout::bump_price( $regular, $bump );
			$text    = self::price_text( $product, $price );
			$image   = $product->get_image_id() ? wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' ) : '';
			$bumps[] = array(
				'key'      => (string) $key,
				'headline' => Checkout::headline( $bump, $text, wp_strip_all_tags( $product->get_name() ) ),
				'text'     => $bump['text'],
				'price'    => $text,
				'regular'  => $price < $regular ? self::price_text( $product, $regular ) : '',
				'image'    => $image ? (string) $image : '',
				'look'     => $bump['look'],
				'place'    => $bump['place'],
				'kind'     => $bump['kind'],
				'taken'    => '' !== self::bump_key( $step, $key ),
			);
		}
		return array(
			'step'    => $step['id'],
			'base'    => (int) Funnels::base_id( $step ),
			'choice'  => $step['checkout']['choice'],
			'qty'     => (bool) $step['checkout']['qty'],
			'options' => ( count( $options ) > 1 || $step['checkout']['qty'] ) && '' === self::replace_line( $step ) ? $options : array(),
			'bumps'   => $bumps,
			'bump'    => $bumps ? $bumps[0] : null,
		);
	}

	/**
	 * Store API: our data in the cart, and the changes the checkout can ask for.
	 *
	 * @return void
	 */
	public static function store_api() {
		if ( function_exists( 'woocommerce_store_api_register_endpoint_data' ) && class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' ) ) {
			woocommerce_store_api_register_endpoint_data(
				array(
					'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER,
					'namespace'       => self::NS,
					'data_callback'   => array( __CLASS__, 'cart_data' ),
					'schema_callback' => array( __CLASS__, 'cart_schema' ),
					'schema_type'     => ARRAY_A,
				)
			);
		}
		if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			woocommerce_store_api_register_update_callback(
				array(
					'namespace' => self::NS,
					'callback'  => array( __CLASS__, 'cart_update' ),
				)
			);
		}
	}

	/**
	 * Our data in the Store API cart.
	 *
	 * @return array
	 */
	public static function cart_data() {
		$step = self::current();
		return $step ? self::view( $step ) : array();
	}

	/**
	 * Schema of our data in the Store API cart.
	 *
	 * @return array
	 */
	public static function cart_schema() {
		$fields = array( 'step', 'base', 'choice', 'qty', 'options', 'bumps', 'bump' );
		$out    = array();
		foreach ( $fields as $field ) {
			$out[ $field ] = array(
				'description' => $field,
				'type'        => array( 'integer', 'string', 'boolean', 'array', 'object', 'null' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			);
		}
		return $out;
	}

	/**
	 * A change asked from the Checkout block.
	 *
	 * @param array $data action, id, qty, on.
	 * @return void
	 */
	public static function cart_update( $data ) {
		$step = self::current();
		if ( $step && is_array( $data ) ) {
			self::apply( $step, $data );
		}
	}

	/**
	 * Registers our script with the Checkout block.
	 *
	 * @param object $registry Integration registry.
	 * @return void
	 */
	public static function block_integration( $registry ) {
		if ( is_object( $registry ) && method_exists( $registry, 'register' ) && interface_exists( '\Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface' ) ) {
			require_once __DIR__ . '/class-woo-blocks-integration.php';
			$registry->register( new Woo_Blocks_Integration() );
		}
	}

	/**
	 * Inner blocks of our parts, placed into the Checkout block of a step page.
	 *
	 * @param array $block Parsed Checkout block.
	 * @param array $step  Step data.
	 * @return array
	 */
	public static function place_blocks( array $block, array $step ) {
		$view   = self::view( $step );
		$places = Checkout::bump_places( $step );
		foreach ( $block['innerBlocks'] as $i => $inner ) {
			if ( 'woocommerce/checkout-fields-block' === $inner['blockName'] ) {
				if ( ! $step['checkout']['express'] ) {
					$inner = self::remove_inner( $inner, 'woocommerce/checkout-express-payment-block' );
				}
				if ( $view['options'] ) {
					$inner = self::insert_inner( $inner, 'aluleth-funnels/offer', '', 'first' );
				}
				// One block per place a bump can show (the bumps shown change with the cart).
				if ( in_array( 'contact', $places, true ) ) {
					$inner = self::insert_inner( $inner, 'aluleth-funnels/bump-contact', 'woocommerce/checkout-contact-information-block', 'after' );
				}
				if ( in_array( 'pay', $places, true ) ) {
					$inner = self::insert_inner( $inner, 'aluleth-funnels/bump', 'woocommerce/checkout-actions-block', 'before' );
				}
				$block['innerBlocks'][ $i ] = $inner;
			}
			if ( 'woocommerce/checkout-totals-block' === $inner['blockName'] && in_array( 'summary', $places, true ) ) {
				$block['innerBlocks'][ $i ] = self::insert_inner( $inner, 'aluleth-funnels/bump-summary', 'woocommerce/checkout-order-summary-block', 'after' );
			}
		}
		/**
		 * The Checkout block of a funnel step, before it is shown (Aluleth Funnels Pro adds its parts).
		 *
		 * @param array $block Parsed Checkout block.
		 * @param array $step  Step data.
		 */
		return (array) apply_filters( 'aluleth_funnels_checkout_block', $block, $step );
	}

	/**
	 * Inserts an inner block into the fields of the Checkout block (when it is not there yet).
	 *
	 * @param array  $block Parsed Checkout block.
	 * @param string $name  Block name.
	 * @param string $near  Block it goes next to.
	 * @param string $where before or after.
	 * @return array
	 */
	public static function add_field_block( array $block, $name, $near, $where ) {
		foreach ( $block['innerBlocks'] as $i => $inner ) {
			if ( 'woocommerce/checkout-fields-block' !== $inner['blockName'] ) {
				continue;
			}
			foreach ( $inner['innerBlocks'] as $child ) {
				if ( $name === $child['blockName'] ) {
					return $block;
				}
			}
			$block['innerBlocks'][ $i ] = self::insert_inner( $inner, $name, $near, $where );
		}
		return $block;
	}

	/**
	 * Removes an inner block.
	 *
	 * @param array  $host Block that holds the inner blocks.
	 * @param string $name   Block name.
	 * @return array
	 */
	private static function remove_inner( array $host, $name ) {
		$index = 0;
		foreach ( $host['innerContent'] as $c => $chunk ) {
			if ( null !== $chunk ) {
				continue;
			}
			if ( isset( $host['innerBlocks'][ $index ] ) && $name === $host['innerBlocks'][ $index ]['blockName'] ) {
				unset( $host['innerContent'][ $c ], $host['innerBlocks'][ $index ] );
				$host['innerContent'] = array_values( $host['innerContent'] );
				$host['innerBlocks']  = array_values( $host['innerBlocks'] );
				return $host;
			}
			++$index;
		}
		return $host;
	}

	/**
	 * Inserts our inner block before or after another one (or first).
	 *
	 * @param array  $host Block that holds the inner blocks.
	 * @param string $name   Our block name.
	 * @param string $near   Block it goes next to.
	 * @param string $where  before, after or first.
	 * @return array
	 */
	private static function insert_inner( array $host, $name, $near, $where ) {
		$html  = '<div data-block-name="' . esc_attr( $name ) . '" class="wp-block-' . esc_attr( str_replace( '/', '-', $name ) ) . '"></div>';
		$new   = array(
			'blockName'    => $name,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => $html,
			'innerContent' => array( $html ),
		);
		$index = 0;
		$found = null;
		foreach ( $host['innerContent'] as $c => $chunk ) {
			if ( null !== $chunk ) {
				continue;
			}
			if ( 'first' === $where || ( isset( $host['innerBlocks'][ $index ] ) && $near === $host['innerBlocks'][ $index ]['blockName'] ) ) {
				$found = array( $c, $index );
				break;
			}
			++$index;
		}
		if ( null === $found ) {
			if ( 'first' === $where || 'before' === $where ) {
				return $host;
			}
			// Not found: last inside the block (before its closing tag).
			$last = count( $host['innerContent'] );
			for ( $i = count( $host['innerContent'] ) - 1; $i >= 0; $i-- ) {
				if ( null !== $host['innerContent'][ $i ] ) {
					$last = $i;
					break;
				}
			}
			$host['innerBlocks'][] = $new;
			array_splice( $host['innerContent'], $last, 0, array( null ) );
			return $host;
		}
		list( $c, $index ) = $found;
		$offset            = 'after' === $where ? 1 : 0;
		array_splice( $host['innerBlocks'], $index + $offset, 0, array( $new ) );
		array_splice( $host['innerContent'], $c + $offset, 0, array( null ) );
		return $host;
	}

	/**
	 * Options and quantities in the classic checkout.
	 *
	 * @return void
	 */
	public static function classic_offer() {
		$step = Front::step() ? self::current() : null;
		if ( ! $step ) {
			return;
		}
		$view = self::view( $step );
		if ( $view['options'] ) {
			Admin::css( true );
			echo wp_kses( Offer_View::options( $view ), Admin::allowed() );
			Admin::css( false );
		} elseif ( '' !== self::replace_line( $step ) ) {
			echo '<div data-alfn-offer hidden></div>'; // The options come back when the bump is taken out.
		}
	}

	/**
	 * Prints the bump in the classic checkout when it goes at this place.
	 *
	 * @param string $place Place.
	 * @return void
	 */
	private static function classic_bump( $place ) {
		$step = Front::step() || wp_doing_ajax() ? self::current() : null;
		if ( ! $step ) {
			return;
		}
		if ( in_array( $place, Checkout::bump_places( $step ), true ) ) {
			Admin::css( true );
			echo wp_kses( Offer_View::bumps( self::view( $step ), $place ), Admin::allowed() );
			Admin::css( false );
		}
	}

	/**
	 * Bump after the contact fields (classic checkout).
	 *
	 * @return void
	 */
	public static function classic_bump_contact() {
		self::classic_bump( 'contact' );
	}

	/**
	 * Bump above the pay button (classic checkout).
	 *
	 * @return void
	 */
	public static function classic_bump_pay() {
		self::classic_bump( 'pay' );
	}

	/**
	 * Bump next to the order summary (classic checkout).
	 *
	 * @return void
	 */
	public static function classic_bump_summary() {
		self::classic_bump( 'summary' );
	}

	/**
	 * The classic checkout refreshes the order: our choices come with the form.
	 *
	 * @param string $posted Form data (query string).
	 * @return void
	 */
	public static function classic_update( $posted ) {
		$step = self::current();
		if ( ! $step || ! is_string( $posted ) ) {
			return;
		}
		$form = array();
		parse_str( $posted, $form );
		if ( isset( $form['alfn_option'] ) ) {
			$option = absint( $form['alfn_option'] );
			$view   = self::view( $step );
			$chosen = array_column( array_filter( $view['options'], static fn( $o ) => $o['selected'] ), 'id' );
			if ( $option && ! in_array( $option, $chosen, true ) ) {
				self::apply(
					$step,
					array(
						'action' => 'option',
						'id'     => $option,
					)
				);
			}
		}
		if ( isset( $form['alfn_qty'] ) && is_array( $form['alfn_qty'] ) ) {
			foreach ( $form['alfn_qty'] as $id => $qty ) {
				self::apply(
					$step,
					array(
						'action' => 'qty',
						'id'     => absint( $id ),
						'qty'    => absint( $qty ),
					)
				);
			}
		}
		if ( isset( $form['alfn_bump_shown'] ) ) {
			// Each bump shown in the form: ticked or not.
			$shown = is_array( $form['alfn_bump_shown'] ) ? array_keys( $form['alfn_bump_shown'] ) : array( $step['bump']['key'] );
			$taken = isset( $form['alfn_bump'] ) ? $form['alfn_bump'] : array();
			foreach ( array_slice( $shown, 0, 5 ) as $key ) {
				$key = substr( sanitize_key( (string) $key ), 0, 12 );
				self::apply(
					$step,
					array(
						'action' => 'bump',
						'bump'   => $key,
						'on'     => is_array( $taken ) ? ! empty( $taken[ $key ] ) : ! empty( $taken ),
					)
				);
			}
		}
	}

	/**
	 * The classic checkout redraws the bumps of every place after a change
	 * (the bumps shown change with the cart and the country).
	 *
	 * @param array $fragments Fragments.
	 * @return array
	 */
	public static function classic_fragments( $fragments ) {
		$step = self::current();
		if ( ! $step || ! is_array( $fragments ) ) {
			return $fragments;
		}
		$view = self::view( $step );
		foreach ( Checkout::bump_places( $step ) as $place ) {
			$fragments[ '[data-alfn-bumps="' . $place . '"]' ] = Offer_View::bumps( $view, $place );
		}
		if ( $view['options'] || '' !== self::replace_line( $step ) ) {
			$fragments['[data-alfn-offer]'] = $view['options'] ? Offer_View::options( $view ) : '<div data-alfn-offer hidden></div>';
		}
		return $fragments;
	}

	/**
	 * Just before an order is made: bump lines the buyer no longer gets
	 * (the address sent with the order changed the conditions) are taken out.
	 *
	 * @return bool Whether something was taken out.
	 */
	public static function recheck() {
		$step = self::current();
		if ( ! $step || ! WC()->cart ) {
			return false;
		}
		$before = array_keys( WC()->cart->get_cart() );
		self::keep_bump_in_funnel( WC()->cart );
		if ( ! array_diff( $before, array_keys( WC()->cart->get_cart() ) ) ) {
			return false;
		}
		WC()->cart->calculate_totals();
		return true;
	}

	/**
	 * Classic checkout: the order is stopped when a bump was taken out.
	 *
	 * @param array     $data   Posted data.
	 * @param \WP_Error $errors Errors.
	 * @return void
	 */
	public static function classic_recheck( $data, $errors ) {
		if ( $errors instanceof \WP_Error && self::recheck() ) {
			$errors->add( 'alfn_bump', __( 'The special offer in your order has changed and was taken out. Please check your order and pay again.', 'aluleth-funnels' ) );
		}
	}

	/**
	 * Checkout block: same check when the cart is checked before the order.
	 *
	 * @param \WP_Error $errors Errors.
	 * @param mixed     $cart   Cart.
	 * @return void
	 */
	public static function block_recheck( $errors, $cart = null ) {
		if ( $errors instanceof \WP_Error && self::recheck() ) {
			$errors->add( 'alfn_bump', __( 'The special offer in your order has changed and was taken out. Please check your order and pay again.', 'aluleth-funnels' ) );
		}
	}
}
