<?php
/**
 * FluentCart checkout of a funnel step: options the buyer can pick,
 * quantities and the order bump, drawn into FluentCart's own checkout form.
 * Changes go through our own request (checked against the step and its
 * cart); FluentCart then redraws its summary.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Fluent_Checkout.
 */
final class Fluent_Checkout {

	/**
	 * Key of our bump line in a cart item (other_info).
	 */
	const BUMP = 'alfn_bump';

	/**
	 * Key of the bump a line belongs to (other_info).
	 */
	const BUMP_KEY = 'alfn_bump_key';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'fluent_cart/checkout_form_opening', array( __CLASS__, 'print_offer' ) );
		add_action( 'fluent_cart/after_billing_fields_section', array( __CLASS__, 'print_bump_contact' ) );
		add_action( 'fluent_cart/after_payment_methods', array( __CLASS__, 'print_bump_pay' ) );
		add_action( 'fluent_cart/checkout/before_summary_total', array( __CLASS__, 'print_bump_summary' ) );
		add_action( 'wp_ajax_aluleth_funnels_fc', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_aluleth_funnels_fc', array( __CLASS__, 'ajax' ) );
		add_filter( 'fluent_cart/checkout/validate_before_process', array( __CLASS__, 'validate' ), 20, 2 );
	}

	/**
	 * Before an order is placed: a bump line is only one item, at its price, in its own funnel cart.
	 *
	 * @param mixed $valid Result so far.
	 * @param array $data  Checkout data.
	 * @return mixed
	 */
	public static function validate( $valid, $data = array() ) {
		if ( is_wp_error( $valid ) || ! class_exists( '\FluentCart\App\Helpers\CartHelper' ) ) {
			return $valid;
		}
		try {
			$cart = \FluentCart\App\Helpers\CartHelper::getCart();
		} catch ( \Throwable $e ) {
			return $valid;
		}
		if ( ! is_object( $cart ) ) {
			return $valid;
		}
		foreach ( is_array( $cart->cart_data ) ? $cart->cart_data : array() as $item ) {
			if ( empty( $item['other_info'][ self::BUMP ] ) ) {
				continue;
			}
			$step  = Funnels::step( (int) $item['other_info'][ self::BUMP ] );
			$key   = self::item_bump( $item );
			$bump  = $step ? Checkout::bump_by_key( $step, $key ) : null;
			$shown = $step && $bump && ( Funnels::is_live( $step['funnel'] ) || Front::can_preview() ) ? self::shown_bumps( $step, $cart ) : array();
			// The bump line is left out when its product is looked for in the cart's normal lines.
			$offer = isset( $shown[ $key ] ) ? $shown[ $key ]['variation'] : null;
			$ok    = $offer && Store_Fluent::cart_step( $cart ) === $step['id']
				&& (int) $offer->id === (int) $item['object_id']
				&& Checkout::bump_price( (int) $offer->item_price, $bump ) === (int) $item['unit_price'];
			if ( $ok && 1 !== (int) $item['quantity'] ) {
				// One item at the bump price: the line is made again with one item.
				self::remove_line( $cart, $item );
				$again = self::apply(
					$step,
					$cart,
					array(
						'do'   => 'bump',
						'bump' => $key,
						'on'   => true,
					)
				);
				if ( is_wp_error( $again ) && 'replace' === $bump['kind'] ) {
					self::restore_main( $step, $cart );
				}
				return new \WP_Error( 'alfn_bump_qty', __( 'The special offer is for one item: we set it back to one. Please check your order and pay again.', 'aluleth-funnels' ) );
			}
			if ( ! $ok ) {
				self::remove_line( $cart, $item );
				if ( $step && $bump && 'replace' === $bump['kind'] ) {
					self::restore_main( $step, $cart );
				}
				return new \WP_Error( 'alfn_bump', __( 'The special offer in your order has changed and was taken out. Please check your order and pay again.', 'aluleth-funnels' ) );
			}
		}
		return $valid;
	}

	/**
	 * The funnel checkout step and its cart in this request, or null.
	 *
	 * @param mixed $data Hook data (with the cart).
	 * @return array|null step, cart.
	 */
	private static function context( $data = null ) {
		$cart = is_array( $data ) && isset( $data['cart'] ) && is_object( $data['cart'] ) ? $data['cart'] : null;
		$step = Front::step();
		if ( ! $step ) {
			if ( ! $cart ) {
				return null;
			}
			$step = Funnels::step( Store_Fluent::cart_step( $cart ) );
		}
		if ( ! $step || 'checkout' !== $step['type'] || Store_Fluent::KEY !== Front::store_of( $step ) || ! ( Funnels::is_live( $step['funnel'] ) || Front::can_preview() ) ) {
			return null;
		}
		if ( ! $cart ) {
			$hash = Store_Fluent::hash_in_url();
			$cart = '' !== $hash ? \FluentCart\App\Models\Cart::query()->where( 'cart_hash', $hash )->first() : null;
			if ( ! $cart && '' === $hash && Checkout::is_store_step( $step ) ) {
				// The store checkout pays the shopper's own cart (FluentCart's cookie).
				$cart = Store_Fluent::device_cart();
			}
		}
		if ( ! $cart || Store_Fluent::cart_step( $cart ) !== $step['id'] || ! empty( $cart->order_id ) || 'completed' === (string) $cart->stage ) {
			return null;
		}
		return array(
			'step' => $step,
			'cart' => $cart,
		);
	}

	/**
	 * Lines of a cart (variation id => quantity), without our bump.
	 *
	 * @param object $cart Cart.
	 * @return array<int, int>
	 */
	private static function lines( $cart ) {
		$out = array();
		foreach ( is_array( $cart->cart_data ) ? $cart->cart_data : array() as $item ) {
			if ( empty( $item['other_info'][ self::BUMP ] ) && isset( $item['object_id'] ) ) {
				$out[ (int) $item['object_id'] ] = (int) ( isset( $item['quantity'] ) ? $item['quantity'] : 1 );
			}
		}
		return $out;
	}

	/**
	 * Key of the bump a cart line belongs to.
	 *
	 * @param array $item Cart line.
	 * @return string
	 */
	private static function item_bump( array $item ) {
		// Lines made before bumps had keys belong to the first bump.
		return isset( $item['other_info'][ self::BUMP_KEY ] ) && '' !== (string) $item['other_info'][ self::BUMP_KEY ] ? (string) $item['other_info'][ self::BUMP_KEY ] : 'main';
	}

	/**
	 * The cart line of a bump of a step (null: none).
	 *
	 * @param object $cart Cart.
	 * @param array  $step Step data.
	 * @param string $key  Bump key.
	 * @return array|null
	 */
	private static function bump_line( $cart, array $step, $key ) {
		foreach ( is_array( $cart->cart_data ) ? $cart->cart_data : array() as $item ) {
			if ( isset( $item['other_info'][ self::BUMP ] ) && (int) $item['other_info'][ self::BUMP ] === $step['id'] && self::item_bump( $item ) === (string) $key ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Whether the cart holds a bump of the step.
	 *
	 * @param object $cart Cart.
	 * @param array  $step Step data.
	 * @param string $key  Bump key ('' : the first bump).
	 * @return bool
	 */
	private static function has_bump( $cart, array $step, $key = '' ) {
		return null !== self::bump_line( $cart, $step, '' === (string) $key ? $step['bump']['key'] : $key );
	}

	/**
	 * Takes one of our bump lines out of a cart.
	 *
	 * @param object $cart Cart.
	 * @param array  $item Cart line.
	 * @return mixed
	 */
	private static function remove_line( $cart, array $item ) {
		$match = array( 'other_info.' . self::BUMP => $item['other_info'][ self::BUMP ] );
		if ( isset( $item['other_info'][ self::BUMP_KEY ] ) ) {
			$match[ 'other_info.' . self::BUMP_KEY ] = $item['other_info'][ self::BUMP_KEY ];
		}
		return $cart->removeItem( (int) $item['object_id'], $match );
	}

	/**
	 * The variation of a bump, when it can be bought now.
	 *
	 * @param array       $step Step data.
	 * @param object|null $cart Cart (to leave out products it already holds).
	 * @param array|null  $bump Bump (null: the first one).
	 * @return object|null
	 */
	private static function bump_variation( array $step, $cart = null, $bump = null ) {
		$bump = is_array( $bump ) ? $bump : $step['bump'];
		if ( empty( $bump['on'] ) ) {
			return null;
		}
		// Not offered when the cart already holds it as a normal line (store checkout).
		if ( $cart && isset( self::lines( $cart )[ (int) $bump['product'] ] ) ) {
			return null;
		}
		$variation = Store_Fluent::variation( $bump['product'] );
		if ( ! $variation || 'subscription' === $variation->payment_type || is_wp_error( $variation->canPurchase( 1 ) ) ) {
			return null;
		}
		if ( in_array( (int) $variation->id, array_map( 'intval', array_column( $step['products'], 'id' ) ), true ) ) {
			return null;
		}
		return $variation;
	}

	/**
	 * What the bump conditions look at in a cart.
	 *
	 * @param array  $step Step data.
	 * @param object $cart Cart.
	 * @return array
	 */
	public static function facts( array $step, $cart ) {
		$facts    = Checkout::blank_facts();
		$products = array();
		$total    = 0;
		$taken    = array();
		foreach ( is_array( $cart->cart_data ) ? $cart->cart_data : array() as $item ) {
			if ( ! empty( $item['other_info'][ self::BUMP ] ) ) {
				$bump = (int) $item['other_info'][ self::BUMP ] === $step['id'] ? Checkout::bump_by_key( $step, self::item_bump( $item ) ) : null;
				if ( $bump ) {
					$taken[] = $bump['key'];
				}
				if ( $bump && 'replace' === Checkout::kind( $bump ) ) {
					// The conditions see the checkout's own products, as if the bump did not replace them.
					foreach ( $step['products'] as $line ) {
						$variation = Store_Fluent::variation( $line['id'] );
						if ( $variation ) {
							$products[] = (int) $variation->id;
							$total     += (int) $variation->item_price * ( 'subscription' === $variation->payment_type ? 1 : (int) $line['qty'] );
							if ( 'one' === $step['checkout']['choice'] ) {
								break;
							}
						}
					}
				}
				continue;
			}
			$products[] = (int) ( isset( $item['object_id'] ) ? $item['object_id'] : 0 );
			$total     += (int) ( isset( $item['unit_price'] ) ? $item['unit_price'] : 0 ) * (int) ( isset( $item['quantity'] ) ? $item['quantity'] : 1 );
		}
		$data              = is_array( $cart->checkout_data ) ? $cart->checkout_data : array();
		$facts['products'] = array_values( array_unique( array_filter( $products ) ) );
		$facts['total']    = $total;
		$facts['country']  = isset( $data['form_data']['billing_country'] ) ? strtoupper( (string) $data['form_data']['billing_country'] ) : '';
		$coupons           = $cart->coupons;
		$facts['coupons']  = is_array( $coupons ) ? array_values( array_filter( array_map( 'strval', $coupons ), 'strlen' ) ) : array();
		$facts['taken']    = $taken;
		return $facts;
	}

	/**
	 * Bumps the buyer sees now, with their variations.
	 *
	 * @param array  $step Step data.
	 * @param object $cart Cart.
	 * @return array[] key => bump, variation.
	 */
	public static function shown_bumps( array $step, $cart ) {
		$out = array();
		foreach ( Checkout::shown( $step, self::facts( $step, $cart ) ) as $bump ) {
			$variation = self::bump_variation( $step, $cart, $bump );
			if ( $variation ) {
				$out[ $bump['key'] ] = array(
					'bump'      => $bump,
					'variation' => $variation,
				);
			}
		}
		return $out;
	}

	/**
	 * Line of a bump of the step that replaced its products (null: none).
	 *
	 * @param object $cart   Cart.
	 * @param array  $step   Step data.
	 * @param string $except Bump key left out.
	 * @return array|null
	 */
	private static function replace_line( $cart, array $step, $except = '' ) {
		foreach ( is_array( $cart->cart_data ) ? $cart->cart_data : array() as $item ) {
			if ( empty( $item['other_info'][ self::BUMP ] ) || (int) $item['other_info'][ self::BUMP ] !== $step['id'] || self::item_bump( $item ) === (string) $except ) {
				continue;
			}
			$bump = Checkout::bump_by_key( $step, self::item_bump( $item ) );
			if ( $bump && 'replace' === Checkout::kind( $bump ) ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * The step's own products go back in the cart (a bump that replaced them was taken out).
	 *
	 * @param array  $step Step data.
	 * @param object $cart Cart.
	 * @return void
	 */
	private static function restore_main( array $step, $cart ) {
		if ( self::replace_line( $cart, $step ) ) {
			return; // Another bump still replaces them.
		}
		$ids   = array_map( 'intval', array_column( $step['products'], 'id' ) );
		$lines = self::lines( $cart );
		if ( array_intersect( $ids, array_keys( $lines ) ) ) {
			return;
		}
		foreach ( $step['products'] as $line ) {
			$variation = Store_Fluent::variation( $line['id'] );
			if ( ! $variation ) {
				continue;
			}
			$done = $cart->addByVariation(
				$variation,
				array(
					'quantity'      => 'subscription' === $variation->payment_type ? 1 : (int) $line['qty'],
					'will_validate' => true,
				)
			);
			if ( ! is_wp_error( $done ) && 'one' === $step['checkout']['choice'] ) {
				return;
			}
		}
	}

	/**
	 * What the buyer sees of the step's settings.
	 *
	 * @param array  $step Step data.
	 * @param object $cart Cart.
	 * @return array
	 */
	public static function view( array $step, $cart ) {
		$lines   = self::lines( $cart );
		$options = array();
		foreach ( $step['products'] as $line ) {
			$info = Store_Fluent::product( $line['id'] );
			if ( ! $info ) {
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
		foreach ( self::shown_bumps( $step, $cart ) as $key => $shown ) {
			$bump      = $shown['bump'];
			$variation = $shown['variation'];
			$regular   = (int) $variation->item_price;
			$price     = Checkout::bump_price( $regular, $bump );
			$info      = Store_Fluent::product( (int) $variation->id );
			$image     = get_post_thumbnail_id( (int) $variation->post_id );
			$bumps[]   = array(
				'key'      => (string) $key,
				'headline' => Checkout::headline( $bump, Store_Fluent::money( $price ), $info ? $info['label'] : '' ),
				'text'     => $bump['text'],
				'price'    => Store_Fluent::money( $price ),
				'regular'  => $price < $regular ? Store_Fluent::money( $regular ) : '',
				'image'    => $image ? (string) wp_get_attachment_image_url( $image, 'thumbnail' ) : '',
				'look'     => $bump['look'],
				'place'    => $bump['place'],
				'kind'     => $bump['kind'],
				'taken'    => self::has_bump( $cart, $step, $key ),
			);
		}
		return array(
			'step'    => $step['id'],
			'choice'  => $step['checkout']['choice'],
			'qty'     => (bool) $step['checkout']['qty'],
			'options' => ( count( $options ) > 1 || $step['checkout']['qty'] ) && ! self::replace_line( $cart, $step ) ? $options : array(),
			'bumps'   => $bumps,
			'bump'    => $bumps ? $bumps[0] : null,
		);
	}

	/**
	 * Script settings of the page (printed once).
	 *
	 * @param array  $step Step data.
	 * @param object $cart Cart.
	 * @return void
	 */
	private static function script( array $step, $cart ) {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		wp_enqueue_script( 'aluleth-funnels-offer', plugins_url( 'assets/offer.js', ALULETH_FUNNELS_FILE ), array(), ALULETH_FUNNELS_VERSION, true );
		wp_localize_script(
			'aluleth-funnels-offer',
			'alulethFunnelsOffer',
			array(
				'store'   => 'fluentcart',
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'aluleth_funnels_fc' ),
				'step'    => $step['id'],
				'hash'    => (string) $cart->cart_hash,
				'added'   => __( 'Added to your order.', 'aluleth-funnels' ),
				'removed' => __( 'Removed from your order.', 'aluleth-funnels' ),
				'failed'  => __( 'Sorry, this could not be changed. Please try again.', 'aluleth-funnels' ),
			)
		);
	}

	/**
	 * Options and quantities at the top of the form.
	 *
	 * @param mixed $data Hook data.
	 * @return void
	 */
	public static function print_offer( $data ) {
		$ctx = Front::step() ? self::context( $data ) : null;
		if ( ! $ctx ) {
			return;
		}
		$view = self::view( $ctx['step'], $ctx['cart'] );
		if ( $view['options'] || Checkout::bump_places( $ctx['step'] ) ) {
			self::script( $ctx['step'], $ctx['cart'] );
		}
		Admin::css( true );
		echo wp_kses( Offer_View::options( $view ), Admin::allowed() );
		Admin::css( false );
	}

	/**
	 * Prints the bump when it goes at this place.
	 *
	 * @param mixed  $data  Hook data.
	 * @param string $place Place.
	 * @return void
	 */
	private static function print_bump( $data, $place ) {
		$ctx = self::context( $data );
		if ( ! $ctx ) {
			return;
		}
		if ( ! in_array( $place, Checkout::bump_places( $ctx['step'] ), true ) ) {
			return;
		}
		if ( Front::step() ) {
			self::script( $ctx['step'], $ctx['cart'] );
		}
		Admin::css( true );
		echo wp_kses( Offer_View::bumps( self::view( $ctx['step'], $ctx['cart'] ), $place ), Admin::allowed() );
		Admin::css( false );
	}

	/**
	 * Bump after the contact and address fields.
	 *
	 * @param mixed $data Hook data.
	 * @return void
	 */
	public static function print_bump_contact( $data ) {
		self::print_bump( $data, 'contact' );
	}

	/**
	 * Bump above the pay button.
	 *
	 * @param mixed $data Hook data.
	 * @return void
	 */
	public static function print_bump_pay( $data ) {
		self::print_bump( $data, 'pay' );
	}

	/**
	 * Bump in the order summary.
	 *
	 * @param mixed $data Hook data.
	 * @return void
	 */
	public static function print_bump_summary( $data ) {
		self::print_bump( $data, 'summary' );
	}

	/**
	 * Applies a change the buyer asked for.
	 *
	 * @param array  $step Step data.
	 * @param object $cart Cart.
	 * @param array  $ask  do (bump, option, qty), on, id, qty.
	 * @return true|\WP_Error
	 */
	public static function apply( array $step, $cart, array $ask ) {
		$do  = isset( $ask['do'] ) ? (string) $ask['do'] : '';
		$ids = array_map( 'intval', array_column( $step['products'], 'id' ) );
		if ( 'bump' === $do ) {
			$want = isset( $ask['bump'] ) ? substr( sanitize_key( (string) $ask['bump'] ), 0, 12 ) : '';
			$bump = Checkout::bump_by_key( $step, '' !== $want ? $want : $step['bump']['key'] );
			if ( ! $bump ) {
				return new \WP_Error( 'alfn_bump', __( 'This offer is not available.', 'aluleth-funnels' ) );
			}
			if ( empty( $ask['on'] ) ) {
				$line = self::bump_line( $cart, $step, $bump['key'] );
				if ( ! $line ) {
					return true;
				}
				$done = self::remove_line( $cart, $line );
				if ( ! is_wp_error( $done ) && 'replace' === $bump['kind'] ) {
					self::restore_main( $step, $cart );
				}
				return is_wp_error( $done ) ? $done : true;
			}
			if ( self::has_bump( $cart, $step, $bump['key'] ) ) {
				return true;
			}
			$shown = self::shown_bumps( $step, $cart );
			if ( ! isset( $shown[ $bump['key'] ] ) ) {
				return new \WP_Error( 'alfn_bump', __( 'This offer is not available.', 'aluleth-funnels' ) );
			}
			$variation = $shown[ $bump['key'] ]['variation'];
			if ( 'replace' === Checkout::kind( $bump ) ) {
				// One replacement at a time.
				$other = self::replace_line( $cart, $step, $bump['key'] );
				if ( $other ) {
					self::remove_line( $cart, $other );
				}
				// The bump takes the place of the step's products.
				$ids = array_map( 'intval', array_column( $step['products'], 'id' ) );
				foreach ( array_keys( self::lines( $cart ) ) as $other ) {
					if ( in_array( $other, $ids, true ) ) {
						$cart->removeItem( $other, array(), false );
					}
				}
			}
			$regular               = (int) $variation->item_price;
			$variation->item_price = Checkout::bump_price( $regular, $bump );
			$done                  = $cart->addByVariation(
				$variation,
				array(
					'quantity'      => 1,
					'will_validate' => true,
					'matched_args'  => array( 'other_info.' . self::BUMP_KEY => $bump['key'] ),
					'other_info'    => array(
						self::BUMP             => $step['id'],
						self::BUMP_KEY         => $bump['key'],
						'is_price_locked'      => 'yes',
						'promo_price_original' => $regular,
					),
				)
			);
			if ( is_wp_error( $done ) && 'replace' === Checkout::kind( $bump ) ) {
				self::restore_main( $step, $cart );
			}
			return is_wp_error( $done ) ? $done : true;
		}
		$id = isset( $ask['id'] ) ? absint( $ask['id'] ) : 0;
		if ( ! in_array( $id, $ids, true ) ) {
			return new \WP_Error( 'alfn_product', __( 'This product is not part of the offer.', 'aluleth-funnels' ) );
		}
		if ( self::replace_line( $cart, $step ) ) {
			return new \WP_Error( 'alfn_change', __( 'This change is not possible here.', 'aluleth-funnels' ) );
		}
		$variation = Store_Fluent::variation( $id );
		if ( ! $variation ) {
			return new \WP_Error( 'alfn_product', __( 'This product is not available.', 'aluleth-funnels' ) );
		}
		$qtys = array_combine( $ids, array_map( 'intval', array_column( $step['products'], 'qty' ) ) );
		if ( 'option' === $do && 'one' === $step['checkout']['choice'] ) {
			foreach ( array_keys( self::lines( $cart ) ) as $other ) {
				if ( $other !== $id && in_array( $other, $ids, true ) ) {
					$cart->removeItem( $other );
				}
			}
			$qty  = 'subscription' === $variation->payment_type ? 1 : $qtys[ $id ];
			$done = $cart->addByVariation(
				$variation,
				array(
					'quantity'      => $qty,
					'by_input'      => true,
					'will_validate' => true,
				)
			);
			return is_wp_error( $done ) ? $done : true;
		}
		if ( 'qty' === $do && $step['checkout']['qty'] && isset( self::lines( $cart )[ $id ] ) && 'subscription' !== $variation->payment_type ) {
			$done = $cart->addByVariation(
				$variation,
				array(
					'quantity'      => max( 1, min( 99, isset( $ask['qty'] ) ? absint( $ask['qty'] ) : 1 ) ),
					'by_input'      => true,
					'will_validate' => true,
				)
			);
			return is_wp_error( $done ) ? $done : true;
		}
		return new \WP_Error( 'alfn_change', __( 'This change is not possible here.', 'aluleth-funnels' ) );
	}

	/**
	 * Our request from the checkout.
	 *
	 * @return void
	 */
	public static function ajax() {
		nocache_headers();
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aluleth_funnels_fc' ) ) {
			wp_send_json_error( array( 'message' => __( 'Please reload the page and try again.', 'aluleth-funnels' ) ), 403 );
		}
		$step_id = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
		$hash    = isset( $_POST['fct_cart_hash'] ) ? sanitize_key( wp_unslash( $_POST['fct_cart_hash'] ) ) : '';
		$ask     = array(
			'do'   => isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '',
			'on'   => ! empty( $_POST['on'] ) && '1' === sanitize_key( wp_unslash( $_POST['on'] ) ),
			'id'   => isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0,
			'qty'  => isset( $_POST['qty'] ) ? absint( $_POST['qty'] ) : 0,
			'bump' => isset( $_POST['bump'] ) ? substr( sanitize_key( wp_unslash( $_POST['bump'] ) ), 0, 12 ) : '',
		);
		// The cart must be this step's own cart (checked just below), so the nonce does not name the step.
		if ( ! $step_id || '' === $hash || ! Store_Fluent::active() ) {
			wp_send_json_error( array( 'message' => __( 'Please reload the page and try again.', 'aluleth-funnels' ) ), 403 );
		}
		$step = Funnels::step( $step_id );
		$cart = \FluentCart\App\Models\Cart::query()->where( 'cart_hash', $hash )->first();
		if ( ! $step || 'checkout' !== $step['type'] || ! $cart || Store_Fluent::cart_step( $cart ) !== $step_id || ! empty( $cart->order_id ) || 'completed' === (string) $cart->stage ) {
			wp_send_json_error( array( 'message' => __( 'Please reload the page and try again.', 'aluleth-funnels' ) ), 400 );
		}
		$shipping = method_exists( $cart, 'requireShipping' ) ? (bool) $cart->requireShipping() : false;
		$done     = self::apply( $step, $cart, $ask );
		if ( is_wp_error( $done ) ) {
			wp_send_json_error( array( 'message' => $done->get_error_message() ), 400 );
		}
		$cart  = $cart->fresh();
		$view  = self::view( $step, $cart );
		$bumps = array();
		foreach ( Checkout::bump_places( $step ) as $place ) {
			$bumps[ $place ] = Offer_View::bumps( $view, $place );
		}
		wp_send_json_success(
			array(
				'offer'  => $view['options'] ? Offer_View::options( $view ) : '<div data-alfn-offer hidden></div>',
				'bumps'  => $bumps,
				'reload' => method_exists( $cart, 'requireShipping' ) && (bool) $cart->requireShipping() !== $shipping,
			)
		);
	}
}
