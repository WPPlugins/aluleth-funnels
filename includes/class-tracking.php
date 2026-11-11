<?php
/**
 * Pixels of the ad platforms (Meta, Google Analytics 4 and Google Ads,
 * TikTok) on funnel pages: the funnel's events sent from the visitor's
 * browser, and only after the visitor's consent (WP Consent API, the Aluleth
 * cookie banner, or none needed when the site owner says so).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Tracking.
 */
final class Tracking {

	/**
	 * Option with the site's pixels.
	 */
	const OPTION = 'aluleth_funnels_tracking';

	/**
	 * Funnel meta with the funnel's own choice.
	 */
	const META = '_alfn_tracking';

	/**
	 * Session cookie: purchases already sent from this browser.
	 */
	const SENT = 'alfn_px';

	/**
	 * Short cookie: a sign-up to send on the next page.
	 */
	const LEAD = 'alfn_lead';

	/**
	 * Consent: statistics.
	 */
	const STATISTICS = 1;

	/**
	 * Consent: marketing.
	 */
	const MARKETING = 2;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 20 );
	}

	/**
	 * The site's pixels, cleaned.
	 *
	 * @return array{meta: string, meta_base: string, ga4: string, ads: string, google_base: string, tiktok: string, tiktok_base: string, open: bool, team: bool}
	 */
	public static function settings() {
		$raw = get_option( self::OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'meta'        => self::id( 'meta', isset( $raw['meta'] ) ? $raw['meta'] : '' ),
			'meta_base'   => isset( $raw['meta_base'] ) && 'site' === $raw['meta_base'] ? 'site' : 'load',
			'ga4'         => self::id( 'ga4', isset( $raw['ga4'] ) ? $raw['ga4'] : '' ),
			'ads'         => self::id( 'ads', isset( $raw['ads'] ) ? $raw['ads'] : '' ),
			'google_base' => isset( $raw['google_base'] ) && 'site' === $raw['google_base'] ? 'site' : 'load',
			'tiktok'      => self::id( 'tiktok', isset( $raw['tiktok'] ) ? $raw['tiktok'] : '' ),
			'tiktok_base' => isset( $raw['tiktok_base'] ) && 'site' === $raw['tiktok_base'] ? 'site' : 'load',
			'open'        => ! empty( $raw['open'] ),
			'team'        => ! isset( $raw['team'] ) || ! empty( $raw['team'] ),
		);
	}

	/**
	 * An id cleaned ('' when it is not one).
	 *
	 * - meta: the pixel id (digits);
	 * - ga4: G-…;
	 * - ads: AW-… with the purchase conversion label after a slash (AW-123/AbC);
	 * - tiktok: the pixel code (letters and digits).
	 *
	 * @param string $kind  meta, ga4, ads or tiktok.
	 * @param mixed  $value Value.
	 * @return string
	 */
	public static function id( $kind, $value ) {
		$value    = trim( (string) $value );
		$patterns = array(
			'meta'   => '/^\d{8,20}$/',
			'ga4'    => '/^G-[A-Z0-9]{4,20}$/',
			'ads'    => '/^AW-\d{5,15}(\/[A-Za-z0-9_\-]{3,40})?$/',
			'tiktok' => '/^[A-Z0-9]{10,30}$/',
		);
		if ( 'ga4' === $kind || 'tiktok' === $kind ) {
			$value = strtoupper( $value );
		}
		if ( 'ads' === $kind ) {
			$value = (string) preg_replace( '/^aw-/i', 'AW-', $value );
		}
		return isset( $patterns[ $kind ] ) && preg_match( $patterns[ $kind ], $value ) ? $value : '';
	}

	/**
	 * A funnel's own choice, cleaned.
	 *
	 * @param int $funnel_id Funnel id.
	 * @return array{mode: string, meta: string, google: string, ga4: string, ads: string, tiktok: string, tiktok_id: string}
	 */
	public static function of_funnel( $funnel_id ) {
		$raw  = get_post_meta( (int) $funnel_id, self::META, true );
		$raw  = is_array( $raw ) ? $raw : array();
		$pick = static function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && in_array( $raw[ $key ], array( 'site', 'own', 'off' ), true ) ? (string) $raw[ $key ] : 'site';
		};
		return array(
			'mode'      => isset( $raw['mode'] ) && in_array( $raw['mode'], array( 'site', 'own', 'none' ), true ) ? (string) $raw['mode'] : 'site',
			'meta'      => $pick( 'meta' ),
			'meta_id'   => self::id( 'meta', isset( $raw['meta_id'] ) ? $raw['meta_id'] : '' ),
			'google'    => $pick( 'google' ),
			'ga4'       => self::id( 'ga4', isset( $raw['ga4'] ) ? $raw['ga4'] : '' ),
			'ads'       => self::id( 'ads', isset( $raw['ads'] ) ? $raw['ads'] : '' ),
			'tiktok'    => $pick( 'tiktok' ),
			'tiktok_id' => self::id( 'tiktok', isset( $raw['tiktok_id'] ) ? $raw['tiktok_id'] : '' ),
		);
	}

	/**
	 * The ids a funnel uses: each one with whether the plugin loads its base code.
	 *
	 * @param int $funnel_id Funnel id.
	 * @return array{meta: array{id: string, load: bool}, ga4: array{id: string, load: bool}, ads: array{id: string, load: bool}, tiktok: array{id: string, load: bool}}
	 */
	public static function ids( $funnel_id ) {
		$site = self::settings();
		$own  = self::of_funnel( $funnel_id );
		$out  = array(
			'meta'   => array(
				'id'   => $site['meta'],
				'load' => 'load' === $site['meta_base'],
			),
			'ga4'    => array(
				'id'   => $site['ga4'],
				'load' => 'load' === $site['google_base'],
			),
			'ads'    => array(
				'id'   => $site['ads'],
				'load' => 'load' === $site['google_base'],
			),
			'tiktok' => array(
				'id'   => $site['tiktok'],
				'load' => 'load' === $site['tiktok_base'],
			),
		);
		if ( 'none' === $own['mode'] ) {
			foreach ( $out as $k => $v ) {
				$out[ $k ]['id'] = '';
			}
			return $out;
		}
		if ( 'own' !== $own['mode'] ) {
			return $out;
		}
		// A funnel's own id is always loaded by the plugin (the site's code only knows the site's ids).
		$set = static function ( $key, $choice, $id ) use ( &$out ) {
			if ( 'off' === $choice ) {
				$out[ $key ]['id'] = '';
			} elseif ( 'own' === $choice ) {
				$out[ $key ] = array(
					'id'   => $id,
					'load' => true,
				);
			}
		};
		$set( 'meta', $own['meta'], $own['meta_id'] );
		$set( 'ga4', $own['google'], $own['ga4'] );
		$set( 'ads', $own['google'], $own['ads'] );
		$set( 'tiktok', $own['tiktok'], $own['tiktok_id'] );
		return $out;
	}

	/**
	 * Whether a cookie banner tells the visitor's choice through the WP Consent API.
	 *
	 * @return bool
	 */
	public static function consent_api() {
		return function_exists( 'wp_has_consent' ) && function_exists( 'wp_get_consent_type' ) && (bool) wp_get_consent_type();
	}

	/**
	 * Name of the cookie banner found ('' when none tells its choices).
	 *
	 * @return string
	 */
	public static function banner() {
		if ( self::consent_api() ) {
			return __( 'a cookie banner using the WP Consent API', 'aluleth-funnels' );
		}
		if ( self::aluleth_banner() ) {
			return __( 'the Aluleth cookie banner', 'aluleth-funnels' );
		}
		/**
		 * Name of a cookie banner the funnels follow ('' none). The Aluleth
		 * banner of the Aluleth sites says so here.
		 *
		 * @param string $name Name.
		 */
		return (string) apply_filters( 'aluleth_funnels_consent_banner', '' );
	}

	/**
	 * Whether the Aluleth cookie banner (of the Aluleth sites) is on this site.
	 *
	 * @return bool
	 */
	public static function aluleth_banner() {
		return function_exists( 'alc_render' );
	}

	/**
	 * The visitor's consent in this request (read from the cookie banner's cookies).
	 * A banner's choice always wins; "open" only counts when the site has no banner.
	 * You, your team and robots never consent (nothing is sent for them).
	 *
	 * @return int 1 statistics + 2 marketing.
	 */
	public static function consent_now() {
		$bits = 0;
		if ( self::server_left_out() ) {
			return 0;
		}
		if ( self::consent_api() ) {
			$bits = ( wp_has_consent( 'statistics' ) ? self::STATISTICS : 0 ) | ( wp_has_consent( 'marketing' ) ? self::MARKETING : 0 );
		} elseif ( isset( $_COOKIE['al_consent'] ) ) {
			// The Aluleth cookie banner: {"v":1,"analytics":1,"marketing":0}.
			$data = json_decode( sanitize_text_field( wp_unslash( $_COOKIE['al_consent'] ) ), true );
			if ( is_array( $data ) && isset( $data['v'] ) && 1 === (int) $data['v'] ) {
				$bits = ( ! empty( $data['analytics'] ) ? self::STATISTICS : 0 ) | ( ! empty( $data['marketing'] ) ? self::MARKETING : 0 );
			}
		} elseif ( '' === self::banner() && self::settings()['open'] ) {
			$bits = self::STATISTICS | self::MARKETING;
		}
		/**
		 * The visitor's consent (1 statistics + 2 marketing), for another cookie banner.
		 *
		 * @param int $bits Consent.
		 */
		return max( 0, min( 3, (int) apply_filters( 'aluleth_funnels_tracking_consent', $bits ) ) );
	}

	/**
	 * Whether a funnel sends anything (some id set).
	 *
	 * @param array $ids Ids.
	 * @return bool
	 */
	private static function any( array $ids ) {
		foreach ( $ids as $one ) {
			if ( '' !== $one['id'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether this visitor is left out (your team, robots).
	 *
	 * @return bool
	 */
	public static function left_out() {
		if ( Stats::is_bot() ) {
			return true;
		}
		return self::team();
	}

	/**
	 * Whether this request is from your team (when the team is left out).
	 *
	 * @return bool
	 */
	private static function team() {
		return self::settings()['team'] && is_user_logged_in() && current_user_can( 'edit_posts' );
	}

	/**
	 * Left out in a request that places an order or signs up (a form sent: POST is fine).
	 *
	 * @return bool
	 */
	public static function server_left_out() {
		return self::team() || Stats::is_bot( true );
	}

	/**
	 * Script and events of a funnel page.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$step = Front::step();
		if ( ! $step ) {
			return;
		}
		$funnel = Funnels::get( $step['funnel'] );
		if ( ! $funnel || ! $funnel['live'] || self::left_out() ) {
			return;
		}
		$ids = self::ids( $funnel['id'] );
		if ( ! self::any( $ids ) ) {
			return;
		}
		wp_enqueue_script( 'aluleth-funnels-track', plugins_url( 'assets/track.js', ALULETH_FUNNELS_FILE ), array(), ALULETH_FUNNELS_VERSION, array( 'in_footer' => true ) );
		$config = self::config( $step, $funnel, $ids );
		wp_add_inline_script( 'aluleth-funnels-track', 'window.alfnTrack = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * What the page's script needs: ids, consent rules and the events of this page.
	 *
	 * @param array $step   Step shown.
	 * @param array $funnel Funnel.
	 * @param array $ids    Ids.
	 * @return array
	 */
	public static function config( array $step, array $funnel, array $ids ) {
		$store    = Stores::get( $funnel['store'] );
		$active   = $store && $store::active();
		$currency = $active ? strtoupper( (string) $store::currency() ) : '';
		$events   = array();
		$base     = Funnels::base_id( $step );
		$kind     = Upsell::is_offer( $step ) ? 'offer' : Funnels::kind( $step['type'] );
		if ( 'sales' === $kind ) {
			$next     = Funnels::next( $base );
			$check    = $next ? Funnels::step( $next ) : null;
			$items    = $check && 'checkout' === $check['type'] && $active ? self::step_items( $store, $check ) : array();
			$events[] = self::event( 'view', 'view-' . $base . '-' . wp_generate_password( 8, false ), $items, $currency );
		} elseif ( 'checkout' === $kind && $active ) {
			$events[] = self::event( 'checkout', 'checkout-' . $base . '-' . wp_generate_password( 8, false ), self::step_items( $store, $step ), $currency );
		}
		$lead = self::lead( $funnel['id'] );
		if ( '' !== $lead ) {
			$events[] = array(
				'n'  => 'lead',
				'id' => $lead,
			);
		}
		if ( $active ) {
			foreach ( self::purchases( $step, $funnel ) as $purchase ) {
				$events[] = $purchase;
			}
		}
		$config = array(
			'cmp'      => self::consent_api(),
			'banner'   => self::aluleth_banner() ? 'aluleth' : ( '' !== self::banner() ? 'other' : '' ),
			'open'     => self::settings()['open'] && '' === self::banner(),
			'meta'     => $ids['meta'],
			'ga4'      => $ids['ga4'],
			'ads'      => $ids['ads'],
			'tiktok'   => $ids['tiktok'],
			'currency' => $currency,
			'events'   => $events,
			'bumps'    => 'checkout' === $kind && $active ? self::bumps( $store, $step, $currency ) : (object) array(),
		);
		/**
		 * What a funnel page's tracking script gets.
		 *
		 * @param array $config Config.
		 * @param array $step   Step.
		 * @param array $funnel Funnel.
		 */
		return (array) apply_filters( 'aluleth_funnels_tracking_config', $config, $step, $funnel );
	}

	/**
	 * One event for the script.
	 *
	 * @param string $name     view, checkout, add, lead or purchase.
	 * @param string $id       Event id (the same from the server, so it counts once).
	 * @param array  $items    Products: id, name, qty, price (cents).
	 * @param string $currency Currency.
	 * @return array
	 */
	private static function event( $name, $id, array $items, $currency ) {
		$value = 0;
		$list  = array();
		foreach ( $items as $item ) {
			$value += $item['price'] * $item['qty'];
			$list[] = array(
				'id'    => (string) $item['id'],
				'name'  => (string) $item['name'],
				'qty'   => (int) $item['qty'],
				'price' => round( $item['price'] / 100, 2 ),
			);
		}
		return array(
			'n'     => $name,
			'id'    => $id,
			'value' => round( $value / 100, 2 ),
			'cur'   => $currency,
			'items' => $list,
		);
	}

	/**
	 * Products of a checkout step at their price now.
	 *
	 * @param string $store Store class.
	 * @param array  $step  Step.
	 * @return array[]
	 */
	private static function step_items( $store, array $step ) {
		$out = array();
		foreach ( $step['products'] as $line ) {
			$product = $store::product( $line['id'] );
			if ( $product ) {
				$out[] = array(
					'id'    => $product['id'],
					'name'  => $product['label'],
					'qty'   => (int) $line['qty'],
					'price' => (int) $product['price'],
				);
			}
		}
		return $out;
	}

	/**
	 * Order bumps of a checkout, by key: what an "added to cart" event sends.
	 *
	 * @param string $store    Store class.
	 * @param array  $step     Checkout step.
	 * @param string $currency Currency.
	 * @return array
	 */
	private static function bumps( $store, array $step, $currency ) {
		$out = array();
		foreach ( $step['bumps'] as $bump ) {
			if ( empty( $bump['on'] ) || ! $bump['product'] ) {
				continue;
			}
			$product = $store::product( $bump['product'] );
			if ( ! $product ) {
				continue;
			}
			$price               = Checkout::bump_price( (int) $product['price'], $bump );
			$out[ $bump['key'] ] = self::event(
				'add',
				'',
				array(
					array(
						'id'    => $product['id'],
						'name'  => '' !== $bump['headline'] ? $bump['headline'] : $product['label'],
						'qty'   => 1,
						'price' => $price,
					),
				),
				$currency
			);
		}
		return $out ? $out : (object) array();
	}

	/**
	 * A sign-up made just before (from the short cookie the opt-in leaves), sent once.
	 *
	 * @param int $funnel_id Funnel id.
	 * @return string Event id ('' none).
	 */
	private static function lead( $funnel_id ) {
		$raw = isset( $_COOKIE[ self::LEAD ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::LEAD ] ) ) : '';
		if ( ! preg_match( '/^(\d+)\.(lead-[a-z0-9\-]{8,40})$/', $raw, $m ) || (int) $m[1] !== (int) $funnel_id ) {
			return '';
		}
		self::cookie( self::LEAD, '', time() - HOUR_IN_SECONDS );
		return $m[2];
	}

	/**
	 * Leaves a sign-up for the next page, and gives its event id.
	 *
	 * @param int $funnel_id Funnel id.
	 * @return string
	 */
	public static function remember_lead( $funnel_id ) {
		$id = 'lead-' . strtolower( wp_generate_password( 16, false ) );
		self::cookie( self::LEAD, (int) $funnel_id . '.' . $id, time() + 10 * MINUTE_IN_SECONDS );
		return $id;
	}

	/**
	 * Paid orders this page can tell the pixels about: the order of the thank-you
	 * or offer page and its one-click offers, each sent once from this browser.
	 *
	 * @param array $step   Step.
	 * @param array $funnel Funnel.
	 * @return array[] Events.
	 */
	private static function purchases( array $step, array $funnel ) {
		$store = Stores::get( $funnel['store'] );
		$main  = 0;
		if ( Upsell::is_offer( $step ) ) {
			$paid = Upsell::current();
			$main = is_array( $paid ) && isset( $paid['id'] ) ? (int) $paid['id'] : 0;
		} elseif ( 'thankyou' === $step['type'] && method_exists( $store, 'viewed_order' ) ) {
			$main = (int) $store::viewed_order( $step );
		}
		if ( ! $main ) {
			return array();
		}
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT order_id, total, currency FROM %i WHERE store = %s AND ( order_id = %d OR parent_id = %d ) AND funnel_id = %d AND status = 'paid' ORDER BY id", Installer::table( 'orders' ), $funnel['store'], $main, $main, (int) $funnel['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$sent = self::sent();
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$key = substr( $funnel['store'], 0, 1 ) . (int) $row->order_id;
			if ( in_array( $key, $sent, true ) ) {
				continue;
			}
			$sent[] = $key;
			$items  = $store::order_lines( (int) $row->order_id );
			$event  = self::event( 'purchase', self::purchase_id( $funnel['store'], (int) $row->order_id ), $items, (string) $row->currency );
			// The order's total (with shipping, tax and discounts), not only the products.
			$event['value'] = round( (int) $row->total / 100, 2 );
			$event['order'] = (string) $row->order_id;
			$out[]          = $event;
		}
		if ( $out ) {
			self::cookie( self::SENT, implode( '.', array_slice( $sent, -20 ) ), 0 );
		}
		return $out;
	}

	/**
	 * Event id of a purchase (the server sends the same).
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order id.
	 * @return string
	 */
	public static function purchase_id( $store, $order_id ) {
		return 'order-' . sanitize_key( $store ) . '-' . (int) $order_id;
	}

	/**
	 * Purchases already sent from this browser.
	 *
	 * @return string[]
	 */
	private static function sent() {
		$raw = isset( $_COOKIE[ self::SENT ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::SENT ] ) ) : '';
		return array_values(
			array_filter(
				explode( '.', $raw ),
				static function ( $k ) {
					return (bool) preg_match( '/^[a-z]\d+$/', $k );
				}
			)
		); // phpcs:ignore Generic.Functions.OpeningFunctionBraceKernighanRitchie.ContentAfterBrace,Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- short filter.
	}

	/**
	 * Sets a cookie for the funnel pages (and for the rest of this request).
	 *
	 * @param string $name    Name.
	 * @param string $value   Value ('' with a past time deletes it).
	 * @param int    $expires 0: end of the browser visit.
	 * @return void
	 */
	private static function cookie( $name, $value, $expires ) {
		if ( ! headers_sent() ) {
			setcookie(
				$name,
				$value,
				array(
					'expires'  => $expires,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		if ( '' === $value ) {
			unset( $_COOKIE[ $name ] );
		} else {
			$_COOKIE[ $name ] = $value;
		}
	}
}
