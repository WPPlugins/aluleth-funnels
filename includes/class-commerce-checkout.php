<?php
/**
 * Aluleth Commerce checkout of a funnel step: options the buyer can pick,
 * quantities and order bumps, drawn into the store's own checkout. Changes go
 * through our own request (checked against the step and its cart); the store
 * then draws its summary again. Bump lines are priced by the store's line
 * filter on every change, so their price never comes from the browser.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Commerce_Checkout.
 */
final class Commerce_Checkout {

	/**
	 * Key of our bump in a cart line (meta).
	 */
	const BUMP = 'alfn_bump';

	/**
	 * Key of the bump a line belongs to (meta).
	 */
	const BUMP_KEY = 'alfn_bump_key';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'alc_checkout_start', array( __CLASS__, 'print_offer' ) );
		add_action( 'alc_checkout_after_details', array( __CLASS__, 'print_bump_contact' ) );
		add_action( 'alc_checkout_fields', array( __CLASS__, 'print_bump_pay' ) );
		add_action( 'alc_checkout_after_summary', array( __CLASS__, 'print_bump_summary' ) );
		add_filter( 'alc_cart_line', array( __CLASS__, 'price_line' ), 20, 3 );
		add_action( 'wp_ajax_aluleth_funnels_alc', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_aluleth_funnels_alc', array( __CLASS__, 'ajax' ) );
	}

	/**
	 * Meta of a cart line.
	 *
	 * @param array $item Cart line.
	 * @return array
	 */
	private static function meta( array $item ) {
		return isset( $item['meta'] ) && is_array( $item['meta'] ) ? $item['meta'] : array();
	}

	/**
	 * Step of a bump line (0: not a bump line).
	 *
	 * @param array $item Cart line.
	 * @return int
	 */
	private static function item_step( array $item ) {
		$meta = self::meta( $item );
		return isset( $meta[ self::BUMP ] ) ? (int) $meta[ self::BUMP ] : 0;
	}

	/**
	 * Key of the bump a cart line belongs to.
	 *
	 * @param array $item Cart line.
	 * @return string
	 */
	private static function item_bump( array $item ) {
		$meta = self::meta( $item );
		return isset( $meta[ self::BUMP_KEY ] ) && '' !== (string) $meta[ self::BUMP_KEY ] ? (string) $meta[ self::BUMP_KEY ] : 'main';
	}

	/**
	 * A bump line is priced at its offer price, one item, while the bump is still offered in
	 * this cart; otherwise it is taken out.
	 *
	 * @param array|false $line Line as the store prices it.
	 * @param array       $item Stored cart line.
	 * @param array       $cart Cart.
	 * @return array|false
	 */
	public static function price_line( $line, $item, $cart ) {
		if ( ! is_array( $line ) || ! is_array( $item ) || ! self::item_step( $item ) ) {
			return $line;
		}
		$step  = Funnels::step( self::item_step( $item ) );
		$key   = self::item_bump( $item );
		$bump  = $step && 'checkout' === $step['type'] ? Checkout::bump_by_key( $step, $key ) : null;
		$ok    = $bump && is_array( $cart ) && Store_Commerce::cart_step( (int) $cart['id'] ) === (int) $step['id'] && ( Funnels::is_live( $step['funnel'] ) || Front::can_preview() );
		$shown = $ok ? self::shown_bumps( $step, $cart ) : array();
		if ( ! isset( $shown[ $key ] ) || (int) $shown[ $key ]['found']['variation']['id'] !== (int) $item['variation_id'] ) {
			return false;
		}
		$line['unit_price'] = Checkout::bump_price( (int) $shown[ $key ]['found']['price'], $bump );
		$line['qty']        = 1;
		return $line;
	}

	/**
	 * The funnel checkout step and its cart in this request, or null.
	 *
	 * @return array|null step, cart, token.
	 */
	private static function context() {
		$step = Front::step();
		if ( ! $step || 'checkout' !== $step['type'] || Store_Commerce::KEY !== Front::store_of( $step ) || ! ( Funnels::is_live( $step['funnel'] ) || Front::can_preview() ) ) {
			return null;
		}
		$found = Store_Commerce::step_cart( $step );
		if ( ! $found || ! Store_Commerce::open_cart( $found['cart'] ) ) {
			return null;
		}
		return array(
			'step'  => $step,
			'cart'  => $found['cart'],
			'token' => $found['token'],
		);
	}

	/**
	 * Lines of a cart (variation id => quantity), without our bumps.
	 *
	 * @param array $cart Cart.
	 * @return array<int, int>
	 */
	private static function lines( array $cart ) {
		$out = array();
		foreach ( $cart['items'] as $item ) {
			if ( ! self::item_step( $item ) ) {
				$out[ (int) $item['variation_id'] ] = ( isset( $out[ (int) $item['variation_id'] ] ) ? $out[ (int) $item['variation_id'] ] : 0 ) + (int) $item['qty'];
			}
		}
		return $out;
	}

	/**
	 * Key of the cart line of a variation without our bumps ('' when none).
	 *
	 * @param array $cart Cart.
	 * @param int   $id   Variation id.
	 * @return string
	 */
	private static function line_key( array $cart, $id ) {
		foreach ( $cart['items'] as $key => $item ) {
			if ( ! self::item_step( $item ) && (int) $item['variation_id'] === (int) $id ) {
				return (string) $key;
			}
		}
		return '';
	}

	/**
	 * The cart line of a bump of a step (null: none).
	 *
	 * @param array  $cart Cart.
	 * @param array  $step Step data.
	 * @param string $key  Bump key.
	 * @return array|null
	 */
	private static function bump_line( array $cart, array $step, $key ) {
		foreach ( $cart['items'] as $item ) {
			if ( self::item_step( $item ) === (int) $step['id'] && self::item_bump( $item ) === (string) $key ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Takes a line out of the cart.
	 *
	 * @param array $cart Cart.
	 * @param array $item Cart line.
	 * @return array|\WP_Error
	 */
	private static function remove_line( array $cart, array $item ) {
		return \ALC_Cart::set_qty( (int) $cart['id'], (string) $item['key'], 0 );
	}

	/**
	 * The variation of a bump, when it can be bought now.
	 *
	 * @param array      $step Step data.
	 * @param array|null $cart Cart (to leave out products it already holds).
	 * @param array      $bump Bump.
	 * @return array|null From Store_Commerce::variation().
	 */
	private static function bump_variation( array $step, $cart, array $bump ) {
		if ( empty( $bump['on'] ) ) {
			return null;
		}
		// Not offered when the cart already holds it as a normal line (store checkout).
		if ( $cart && isset( self::lines( $cart )[ (int) $bump['product'] ] ) ) {
			return null;
		}
		$found = Store_Commerce::variation( $bump['product'] );
		if ( ! $found || ! Store_Commerce::in_stock( $found ) ) {
			return null;
		}
		if ( in_array( (int) $found['variation']['id'], array_map( 'intval', array_column( $step['products'], 'id' ) ), true ) ) {
			return null;
		}
		return $found;
	}

	/**
	 * What the bump conditions look at in a cart.
	 *
	 * @param array $step Step data.
	 * @param array $cart Cart.
	 * @return array
	 */
	public static function facts( array $step, array $cart ) {
		$facts    = Checkout::blank_facts();
		$products = array();
		$total    = 0;
		$taken    = array();
		foreach ( $cart['items'] as $item ) {
			if ( self::item_step( $item ) ) {
				$bump = self::item_step( $item ) === (int) $step['id'] ? Checkout::bump_by_key( $step, self::item_bump( $item ) ) : null;
				if ( $bump ) {
					$taken[] = $bump['key'];
				}
				if ( $bump && 'replace' === Checkout::kind( $bump ) ) {
					// The conditions see the checkout's own products, as if the bump did not replace them.
					foreach ( $step['products'] as $line ) {
						$found = Store_Commerce::variation( $line['id'] );
						if ( $found ) {
							$products[] = (int) $found['variation']['id'];
							$total     += $found['price'] * max( 1, (int) $line['qty'] );
							if ( 'one' === $step['checkout']['choice'] ) {
								break;
							}
						}
					}
				}
				continue;
			}
			$found = Store_Commerce::variation( (int) $item['variation_id'] );
			if ( $found ) {
				$products[] = (int) $item['variation_id'];
				$total     += $found['price'] * (int) $item['qty'];
			}
		}
		$data              = isset( $cart['data'] ) && is_array( $cart['data'] ) ? $cart['data'] : array();
		$facts['products'] = array_values( array_unique( array_filter( $products ) ) );
		$facts['total']    = $total;
		$facts['country']  = isset( $data['billing']['country'] ) ? strtoupper( (string) $data['billing']['country'] ) : '';
		$facts['coupons']  = array_values( array_filter( array_map( 'strval', (array) $cart['coupons'] ), 'strlen' ) );
		$facts['taken']    = $taken;
		return $facts;
	}

	/**
	 * Bumps the buyer sees now, with their variations.
	 *
	 * @param array $step Step data.
	 * @param array $cart Cart.
	 * @return array[] key => bump, found.
	 */
	public static function shown_bumps( array $step, array $cart ) {
		$out = array();
		foreach ( Checkout::shown( $step, self::facts( $step, $cart ) ) as $bump ) {
			$found = self::bump_variation( $step, $cart, $bump );
			if ( $found ) {
				$out[ $bump['key'] ] = array(
					'bump'  => $bump,
					'found' => $found,
				);
			}
		}
		return $out;
	}

	/**
	 * Line of a bump of the step that replaced its products (null: none).
	 *
	 * @param array  $cart   Cart.
	 * @param array  $step   Step data.
	 * @param string $except Bump key left out.
	 * @return array|null
	 */
	private static function replace_line( array $cart, array $step, $except = '' ) {
		foreach ( $cart['items'] as $item ) {
			if ( self::item_step( $item ) !== (int) $step['id'] || self::item_bump( $item ) === (string) $except ) {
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
	 * @param array $step    Step data.
	 * @param int   $cart_id Cart id.
	 * @return void
	 */
	private static function restore_main( array $step, $cart_id ) {
		$cart = \ALC_Cart::get( (int) $cart_id );
		if ( ! $cart || self::replace_line( $cart, $step ) ) {
			return; // Another bump still replaces them.
		}
		$ids = array_map( 'intval', array_column( $step['products'], 'id' ) );
		if ( array_intersect( $ids, array_keys( self::lines( $cart ) ) ) ) {
			return;
		}
		foreach ( $step['products'] as $line ) {
			$done = \ALC_Cart::add( (int) $cart_id, (int) $line['id'], max( 1, (int) $line['qty'] ) );
			if ( ! is_wp_error( $done ) && 'one' === $step['checkout']['choice'] ) {
				return;
			}
		}
	}

	/**
	 * What the buyer sees of the step's settings.
	 *
	 * @param array $step Step data.
	 * @param array $cart Cart.
	 * @return array
	 */
	public static function view( array $step, array $cart ) {
		$lines   = self::lines( $cart );
		$options = array();
		foreach ( $step['products'] as $line ) {
			$info = Store_Commerce::product( $line['id'] );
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
			$bump    = $shown['bump'];
			$found   = $shown['found'];
			$regular = (int) $found['price'];
			$price   = Checkout::bump_price( $regular, $bump );
			$image   = $found['variation']['image_id'] ? (int) $found['variation']['image_id'] : (int) $found['product']['image_id'];
			$bumps[] = array(
				'key'      => (string) $key,
				'headline' => Checkout::headline( $bump, Store_Commerce::money( $price ), Store_Commerce::name( $found ) ),
				'text'     => $bump['text'],
				'price'    => Store_Commerce::money( $price ),
				'regular'  => $price < $regular ? Store_Commerce::money( $regular ) : '',
				'image'    => $image ? (string) wp_get_attachment_image_url( $image, 'thumbnail' ) : '',
				'look'     => $bump['look'],
				'place'    => $bump['place'],
				'kind'     => $bump['kind'],
				'taken'    => null !== self::bump_line( $cart, $step, $key ),
			);
		}
		return array(
			'step'    => $step['id'],
			'choice'  => $step['checkout']['choice'],
			'qty'     => (bool) $step['checkout']['qty'],
			'options' => ( count( $options ) > 1 || $step['checkout']['qty'] ) && ! self::replace_line( $cart, $step ) && ! Checkout::is_store_step( $step ) ? $options : array(),
			'bumps'   => $bumps,
			'bump'    => $bumps ? $bumps[0] : null,
		);
	}

	/**
	 * Script settings of the page (printed once).
	 *
	 * @param array  $step  Step data.
	 * @param string $token Cart token.
	 * @return void
	 */
	private static function script( array $step, $token ) {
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
				'store'   => Store_Commerce::KEY,
				'action'  => 'aluleth_funnels_alc',
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'aluleth_funnels_alc' ),
				'step'    => $step['id'],
				'hash'    => (string) $token,
				'added'   => __( 'Added to your order.', 'aluleth-funnels' ),
				'removed' => __( 'Removed from your order.', 'aluleth-funnels' ),
				'failed'  => __( 'Sorry, this could not be changed. Please try again.', 'aluleth-funnels' ),
			)
		);
	}

	/**
	 * Options and quantities at the top of the checkout.
	 *
	 * @return void
	 */
	public static function print_offer() {
		$ctx = self::context();
		if ( ! $ctx ) {
			return;
		}
		$view = self::view( $ctx['step'], $ctx['cart'] );
		if ( $view['options'] || Checkout::bump_places( $ctx['step'] ) ) {
			self::script( $ctx['step'], $ctx['token'] );
		}
		Admin::css( true );
		echo wp_kses( Offer_View::options( $view ), Admin::allowed() );
		Admin::css( false );
	}

	/**
	 * Prints the bumps that go at this place.
	 *
	 * @param string $place Place.
	 * @return void
	 */
	private static function print_bump( $place ) {
		$ctx = self::context();
		if ( ! $ctx || ! in_array( $place, Checkout::bump_places( $ctx['step'] ), true ) ) {
			return;
		}
		self::script( $ctx['step'], $ctx['token'] );
		Admin::css( true );
		echo wp_kses( Offer_View::bumps( self::view( $ctx['step'], $ctx['cart'] ), $place ), Admin::allowed() );
		Admin::css( false );
	}

	/**
	 * Bumps after the buyer's details.
	 *
	 * @return void
	 */
	public static function print_bump_contact() {
		self::print_bump( 'contact' );
	}

	/**
	 * Bumps above the pay button.
	 *
	 * @return void
	 */
	public static function print_bump_pay() {
		self::print_bump( 'pay' );
	}

	/**
	 * Bumps after the order summary.
	 *
	 * @return void
	 */
	public static function print_bump_summary() {
		self::print_bump( 'summary' );
	}

	/**
	 * Applies a change the buyer asked for.
	 *
	 * @param array $step Step data.
	 * @param array $cart Cart.
	 * @param array $ask  do (bump, option, qty), on, id, qty, bump.
	 * @return true|\WP_Error
	 */
	public static function apply( array $step, array $cart, array $ask ) {
		$do  = isset( $ask['do'] ) ? (string) $ask['do'] : '';
		$ids = array_map( 'intval', array_column( $step['products'], 'id' ) );
		$cid = (int) $cart['id'];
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
				if ( ! is_wp_error( $done ) && 'replace' === Checkout::kind( $bump ) ) {
					self::restore_main( $step, $cid );
				}
				return is_wp_error( $done ) ? $done : true;
			}
			if ( self::bump_line( $cart, $step, $bump['key'] ) ) {
				return true;
			}
			$shown = self::shown_bumps( $step, $cart );
			if ( ! isset( $shown[ $bump['key'] ] ) ) {
				return new \WP_Error( 'alfn_bump', __( 'This offer is not available.', 'aluleth-funnels' ) );
			}
			$found = $shown[ $bump['key'] ]['found'];
			if ( 'replace' === Checkout::kind( $bump ) ) {
				// One replacement at a time.
				$other = self::replace_line( $cart, $step, $bump['key'] );
				if ( $other ) {
					self::remove_line( $cart, $other );
				}
				// The bump takes the place of the step's products.
				foreach ( ( \ALC_Cart::get( $cid ) ? \ALC_Cart::get( $cid )['items'] : array() ) as $item ) {
					if ( ! self::item_step( $item ) && in_array( (int) $item['variation_id'], $ids, true ) ) {
						\ALC_Cart::set_qty( $cid, (string) $item['key'], 0 );
					}
				}
			}
			$done = \ALC_Cart::add(
				$cid,
				(int) $found['variation']['id'],
				1,
				array(
					self::BUMP     => (int) $step['id'],
					self::BUMP_KEY => (string) $bump['key'],
				)
			);
			if ( is_wp_error( $done ) && 'replace' === Checkout::kind( $bump ) ) {
				self::restore_main( $step, $cid );
			}
			return is_wp_error( $done ) ? $done : true;
		}
		$id = isset( $ask['id'] ) ? absint( $ask['id'] ) : 0;
		if ( ! in_array( $id, $ids, true ) ) {
			return new \WP_Error( 'alfn_product', __( 'This product is not part of the offer.', 'aluleth-funnels' ) );
		}
		if ( self::replace_line( $cart, $step ) || Checkout::is_store_step( $step ) ) {
			return new \WP_Error( 'alfn_change', __( 'This change is not possible here.', 'aluleth-funnels' ) );
		}
		if ( ! Store_Commerce::variation( $id ) ) {
			return new \WP_Error( 'alfn_product', __( 'This product is not available.', 'aluleth-funnels' ) );
		}
		$qtys = array_combine( $ids, array_map( 'intval', array_column( $step['products'], 'qty' ) ) );
		if ( 'option' === $do && 'one' === $step['checkout']['choice'] ) {
			foreach ( $cart['items'] as $item ) {
				if ( ! self::item_step( $item ) && (int) $item['variation_id'] !== $id && in_array( (int) $item['variation_id'], $ids, true ) ) {
					\ALC_Cart::set_qty( $cid, (string) $item['key'], 0 );
				}
			}
			$key = self::line_key( $cart, $id );
			if ( '' !== $key ) {
				return true;
			}
			$done = \ALC_Cart::add( $cid, $id, max( 1, $qtys[ $id ] ) );
			return is_wp_error( $done ) ? $done : true;
		}
		$key = self::line_key( $cart, $id );
		if ( 'qty' === $do && $step['checkout']['qty'] && '' !== $key ) {
			$done = \ALC_Cart::set_qty( $cid, $key, max( 1, min( 99, isset( $ask['qty'] ) ? absint( $ask['qty'] ) : 1 ) ) );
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
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aluleth_funnels_alc' ) ) {
			wp_send_json_error( array( 'message' => __( 'Please reload the page and try again.', 'aluleth-funnels' ) ), 403 );
		}
		$step_id = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;
		$token   = isset( $_POST['cart'] ) ? sanitize_text_field( wp_unslash( $_POST['cart'] ) ) : '';
		$ask     = array(
			'do'   => isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '',
			'on'   => ! empty( $_POST['on'] ) && '1' === sanitize_key( wp_unslash( $_POST['on'] ) ),
			'id'   => isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0,
			'qty'  => isset( $_POST['qty'] ) ? absint( $_POST['qty'] ) : 0,
			'bump' => isset( $_POST['bump'] ) ? substr( sanitize_key( wp_unslash( $_POST['bump'] ) ), 0, 12 ) : '',
		);
		// The cart must be this step's own cart (checked just below), so the nonce does not name the step.
		if ( ! $step_id || '' === $token || ! Store_Commerce::active() ) {
			wp_send_json_error( array( 'message' => __( 'Please reload the page and try again.', 'aluleth-funnels' ) ), 403 );
		}
		$step = Funnels::step( $step_id );
		$cart = \ALC_Cart::by_token( $token );
		if ( ! $step || 'checkout' !== $step['type'] || ! $cart || Store_Commerce::cart_step( (int) $cart['id'] ) !== $step_id || ! ( Funnels::is_live( $step['funnel'] ) || Front::can_preview() ) ) {
			wp_send_json_error( array( 'message' => __( 'Please reload the page and try again.', 'aluleth-funnels' ) ), 400 );
		}
		$done = self::apply( $step, $cart, $ask );
		if ( is_wp_error( $done ) ) {
			wp_send_json_error( array( 'message' => $done->get_error_message() ), 400 );
		}
		$cart  = \ALC_Cart::get( (int) $cart['id'] );
		$view  = self::view( $step, $cart );
		$bumps = array();
		foreach ( Checkout::bump_places( $step ) as $place ) {
			$bumps[ $place ] = Offer_View::bumps( $view, $place );
		}
		wp_send_json_success(
			array(
				'offer'  => $view['options'] ? Offer_View::options( $view ) : '<div data-alfn-offer hidden></div>',
				'bumps'  => $bumps,
				'reload' => false,
			)
		);
	}
}
