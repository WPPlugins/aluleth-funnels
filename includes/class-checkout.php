<?php
/**
 * Settings of a checkout step: what the buyer can change (one option or all
 * products, quantities), the layout, the fields asked, the express pay
 * buttons, and the order bumps (one in the free plugin; Aluleth Funnels Pro
 * adds more, with conditions).
 *
 * Saved in the step data (post meta _aluleth_step) under "checkout", "bump"
 * (the first bump) and "more_bumps" (the others).
 * Prices are always worked out here from the store's own product price:
 * nothing the browser sends sets a price.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout.
 */
final class Checkout {

	/**
	 * Fields a checkout step can show or hide, with the choices each one has.
	 *
	 * @return array<string, array{label: string, help: string, choices: string[]}>
	 */
	public static function fields() {
		return array(
			'last_name' => array(
				'label'   => __( 'Last name', 'aluleth-funnels' ),
				'help'    => __( 'Contact', 'aluleth-funnels' ),
				'choices' => array( 'required', 'optional', 'hidden' ),
			),
			'company'   => array(
				'label'   => __( 'Company', 'aluleth-funnels' ),
				'help'    => __( 'Billing', 'aluleth-funnels' ),
				'choices' => array( 'required', 'optional', 'hidden' ),
			),
			'address'   => array(
				'label'   => __( 'Address, city, postcode', 'aluleth-funnels' ),
				'help'    => __( 'Billing. "Only when needed": asked only when something must be shipped.', 'aluleth-funnels' ),
				'choices' => array( 'auto' ),
			),
			'phone'     => array(
				'label'   => __( 'Phone', 'aluleth-funnels' ),
				'help'    => __( 'Billing', 'aluleth-funnels' ),
				'choices' => array( 'required', 'optional', 'hidden' ),
			),
		);
	}

	/**
	 * Name of a field choice.
	 *
	 * @param string $choice Choice.
	 * @return string
	 */
	public static function choice_label( $choice ) {
		$names = array(
			'required' => __( 'Required', 'aluleth-funnels' ),
			'optional' => __( 'Optional', 'aluleth-funnels' ),
			'hidden'   => __( 'Hidden', 'aluleth-funnels' ),
			'auto'     => __( 'Only when needed', 'aluleth-funnels' ),
			'store'    => __( 'As in your store', 'aluleth-funnels' ),
		);
		return isset( $names[ $choice ] ) ? $names[ $choice ] : $choice;
	}

	/**
	 * Default settings of a checkout step ("store" = the store's own settings for a field).
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'choice'  => 'all',
			'qty'     => false,
			'columns' => 2,
			'express' => true,
			'fields'  => array(
				'last_name' => 'store',
				'company'   => 'store',
				'address'   => 'store',
				'phone'     => 'store',
			),
		);
	}

	/**
	 * Clean checkout settings.
	 *
	 * @param mixed $in Saved or sent settings.
	 * @return array
	 */
	public static function settings( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$out = self::defaults();
		if ( isset( $in['choice'] ) && in_array( $in['choice'], array( 'all', 'one' ), true ) ) {
			$out['choice'] = $in['choice'];
		}
		if ( isset( $in['qty'] ) ) {
			$out['qty'] = (bool) $in['qty'];
		}
		if ( isset( $in['columns'] ) ) {
			$out['columns'] = 1 === (int) $in['columns'] ? 1 : 2;
		}
		if ( isset( $in['express'] ) ) {
			$out['express'] = (bool) $in['express'];
		}
		$fields = isset( $in['fields'] ) && is_array( $in['fields'] ) ? $in['fields'] : array();
		foreach ( self::fields() as $key => $field ) {
			if ( isset( $fields[ $key ] ) && in_array( $fields[ $key ], array_merge( array( 'store' ), $field['choices'] ), true ) ) {
				$out['fields'][ $key ] = (string) $fields[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Looks of the order bump.
	 *
	 * @return array<string, string>
	 */
	public static function looks() {
		return array(
			'dashed'   => __( 'Dashed box', 'aluleth-funnels' ),
			'card'     => __( 'Card with photo', 'aluleth-funnels' ),
			'slim'     => __( 'Slim line', 'aluleth-funnels' ),
			'theme'    => __( 'Your colours', 'aluleth-funnels' ),
			'template' => __( 'Colours of the template', 'aluleth-funnels' ),
		);
	}

	/**
	 * Places of the order bump.
	 *
	 * @return array<string, string>
	 */
	public static function places() {
		return array(
			'pay'     => __( 'Just above the pay button', 'aluleth-funnels' ),
			'contact' => __( 'After the contact fields', 'aluleth-funnels' ),
			'summary' => __( 'In the order summary', 'aluleth-funnels' ),
		);
	}

	/**
	 * Clean order bump settings.
	 *
	 * @param mixed $in Saved or sent settings.
	 * @return array on, product, mode (none, percent, amount, fixed), value, headline, text, look, place.
	 */
	public static function bump( $in ) {
		$in   = is_array( $in ) ? $in : array();
		$key  = isset( $in['key'] ) ? substr( sanitize_key( (string) $in['key'] ), 0, 12 ) : '';
		$kind = isset( $in['kind'] ) && 'replace' === $in['kind'] ? 'replace' : 'add';
		$raw  = isset( $in['rules'] ) && is_array( $in['rules'] ) ? $in['rules'] : array();
		/**
		 * Conditions of a bump, cleaned (set by Aluleth Funnels Pro; the free
		 * plugin keeps them as they are and does not use them).
		 *
		 * @param array $rules Conditions (plain text values).
		 * @param array $raw   Saved or sent conditions.
		 */
		$rules = (array) apply_filters( 'aluleth_funnels_bump_rules', map_deep( array_slice( $raw, 0, 10 ), 'sanitize_text_field' ), $raw );
		$modes = array( 'none', 'percent', 'amount', 'fixed' );
		$mode  = isset( $in['mode'] ) && in_array( $in['mode'], $modes, true ) ? (string) $in['mode'] : 'none';
		$value = isset( $in['value'] ) ? max( 0, (int) $in['value'] ) : 0;
		if ( 'percent' === $mode ) {
			$value = min( 100, $value );
		}
		$look  = isset( $in['look'] ) && isset( self::looks()[ $in['look'] ] ) ? (string) $in['look'] : 'dashed';
		$place = isset( $in['place'] ) && isset( self::places()[ $in['place'] ] ) ? (string) $in['place'] : 'pay';
		return array(
			'on'       => ! empty( $in['on'] ) && ! empty( $in['product'] ),
			'product'  => isset( $in['product'] ) ? absint( $in['product'] ) : 0,
			'mode'     => $mode,
			'value'    => min( 100000000, $value ),
			'headline' => isset( $in['headline'] ) ? Text::cut( sanitize_text_field( (string) $in['headline'] ), 120 ) : '',
			'text'     => isset( $in['text'] ) ? Text::cut( sanitize_textarea_field( (string) $in['text'] ), 400 ) : '',
			'look'     => $look,
			'place'    => $place,
			'key'      => '' !== $key ? $key : 'main',
			'kind'     => $kind,
			'rules'    => $rules,
		);
	}

	/**
	 * Most order bumps in one checkout.
	 *
	 * @return int
	 */
	public static function bump_limit() {
		/**
		 * Most order bumps in one checkout (up to 5).
		 *
		 * @param int $limit Limit.
		 */
		return max( 1, min( 5, (int) apply_filters( 'aluleth_funnels_bump_limit', 5 ) ) );
	}

	/**
	 * Classes of the box around a funnel checkout.
	 *
	 * @param array|null $step  Step shown (null: none).
	 * @param string     $kind  woo-block, woo-classic or fluent.
	 * @param string[]   $base  Classes it always has.
	 * @return string
	 */
	public static function classes( $step, $kind, array $base ) {
		if ( $step && 1 === (int) $step['checkout']['columns'] ) {
			$base[] = 'alfn-checkout--one';
		}
		if ( $step && 'checkout' === $step['type'] ) {
			/**
			 * Classes of the box around a funnel checkout (Aluleth Funnels Pro adds its layouts).
			 *
			 * @param string[] $base Classes.
			 * @param array    $step Step.
			 * @param string   $kind woo-block, woo-classic or fluent.
			 */
			$base = (array) apply_filters( 'aluleth_funnels_checkout_classes', $base, $step, $kind );
		}
		return implode( ' ', array_unique( array_map( 'sanitize_html_class', $base ) ) );
	}

	/**
	 * Every bump of a step's saved data (the first one, then the others), cleaned.
	 *
	 * @param array $data Step data as saved.
	 * @return array[]
	 */
	public static function bumps_of( array $data ) {
		$out  = array( self::bump( isset( $data['bump'] ) ? $data['bump'] : array() ) );
		$keys = array( $out[0]['key'] => true );
		foreach ( isset( $data['more_bumps'] ) && is_array( $data['more_bumps'] ) ? array_slice( $data['more_bumps'], 0, 4 ) : array() as $raw ) {
			$bump = self::bump( $raw );
			if ( isset( $keys[ $bump['key'] ] ) ) {
				continue;
			}
			$keys[ $bump['key'] ] = true;
			$out[]                = $bump;
		}
		return $out;
	}

	/**
	 * A new key for a bump.
	 *
	 * @return string
	 */
	public static function new_key() {
		return 'b' . strtolower( wp_generate_password( 7, false, false ) );
	}

	/**
	 * A bump of a step by its key (null: none).
	 *
	 * @param array  $step Step data.
	 * @param string $key  Bump key ('' : the first bump).
	 * @return array|null
	 */
	public static function bump_by_key( array $step, $key ) {
		$key = '' === (string) $key ? 'main' : (string) $key;
		foreach ( isset( $step['bumps'] ) ? $step['bumps'] : array( $step['bump'] ) as $bump ) {
			if ( $bump['key'] === $key ) {
				return $bump;
			}
		}
		return null;
	}

	/**
	 * What a bump does: add its product, or replace the checkout's products
	 * (an upgrade or a bundle).
	 *
	 * @param array $bump Bump.
	 * @return string add or replace.
	 */
	public static function kind( array $bump ) {
		return isset( $bump['kind'] ) && 'replace' === $bump['kind'] ? 'replace' : 'add';
	}

	/**
	 * Whether a bump has conditions (set with Aluleth Funnels Pro).
	 *
	 * @param array $bump Bump.
	 * @return bool
	 */
	public static function has_rules( array $bump ) {
		return ! empty( $bump['rules']['items'] );
	}

	/**
	 * What the bump conditions look at in a cart or an order, nothing known.
	 *
	 * @return array{products: ?int[], total: ?int, country: string, coupons: ?string[], taken: string[]}
	 */
	public static function blank_facts() {
		return array(
			'products' => null,
			'total'    => null,
			'country'  => '',
			'coupons'  => null,
			'taken'    => array(),
		);
	}

	/**
	 * Bumps a buyer can see in a checkout, in their order: every bump that is on
	 * (a bump with conditions, set with Aluleth Funnels Pro, only through the filter).
	 *
	 * @param array $step  Step data.
	 * @param array $facts Cart or order facts (see blank_facts()).
	 * @return array[]
	 */
	public static function shown( array $step, array $facts ) {
		$bumps = isset( $step['bumps'] ) ? $step['bumps'] : array( $step['bump'] );
		// Conditions are set with Aluleth Funnels Pro: without it, a bump that has some is not shown
		// (rather than shown to every buyer).
		$list = array();
		foreach ( array_slice( array_values( $bumps ), 0, self::bump_limit() ) as $bump ) {
			if ( is_array( $bump ) && ! empty( $bump['on'] ) && ! self::has_rules( $bump ) ) {
				$list[] = $bump;
			}
		}
		/**
		 * Bumps a buyer can see in a checkout.
		 *
		 * @param array[] $list  Bumps.
		 * @param array   $step  Step data.
		 * @param array   $facts Cart or order facts.
		 */
		$list = (array) apply_filters( 'aluleth_funnels_bumps_shown', $list, $step, $facts + self::blank_facts() );
		$out  = array();
		$seen = array();
		foreach ( $list as $bump ) {
			// Each product once.
			if ( is_array( $bump ) && ! empty( $bump['on'] ) && ! isset( $seen[ (int) $bump['product'] ] ) ) {
				$seen[ (int) $bump['product'] ] = true;
				$out[]                          = $bump;
			}
		}
		return $out;
	}

	/**
	 * Places where a step's bumps can show (for the Checkout block).
	 *
	 * @param array $step Step data.
	 * @return string[]
	 */
	public static function bump_places( array $step ) {
		$places = array();
		foreach ( isset( $step['bumps'] ) ? $step['bumps'] : array( $step['bump'] ) as $i => $bump ) {
			if ( ! empty( $bump['on'] ) && $i < self::bump_limit() ) {
				$places[ $bump['place'] ] = true;
			}
		}
		return array_keys( $places );
	}

	/**
	 * Price of the bump product in the bump.
	 *
	 * @param int   $regular Store price in cents.
	 * @param array $bump    Bump settings.
	 * @return int Cents.
	 */
	public static function bump_price( $regular, array $bump ) {
		$regular = max( 0, (int) $regular );
		switch ( $bump['mode'] ) {
			case 'percent':
				return (int) round( $regular * ( 100 - $bump['value'] ) / 100 );
			case 'amount':
				return max( 0, $regular - (int) $bump['value'] );
			case 'fixed':
				return min( $regular, (int) $bump['value'] );
		}
		return $regular;
	}

	/**
	 * Headline shown next to the tick box, with the price.
	 *
	 * @param array  $bump  Bump settings.
	 * @param string $price Price text.
	 * @param string $name  Product name.
	 * @return string
	 */
	public static function headline( array $bump, $price, $name ) {
		if ( '' !== $bump['headline'] ) {
			return str_replace( array( '{price}', '{product}' ), array( $price, $name ), $bump['headline'] );
		}
		/* translators: 1: product name, 2: price. */
		return sprintf( __( 'Yes, add %1$s for %2$s', 'aluleth-funnels' ), $name, $price );
	}

	/**
	 * Checkout step chosen to replace a store's own checkout (0: none).
	 *
	 * @param string $store Store key.
	 * @return int
	 */
	public static function store_step_id( $store ) {
		$all = get_option( 'aluleth_funnels_store_checkout', array() );
		return is_array( $all ) && isset( $all[ $store ] ) ? absint( $all[ $store ] ) : 0;
	}

	/**
	 * The checkout step that replaces a store's checkout now (its funnel live), or null.
	 *
	 * @param string $store Store key.
	 * @return array|null
	 */
	public static function store_step( $store ) {
		$step = Funnels::step( self::store_step_id( $store ) );
		if ( ! $step || 'checkout' !== $step['type'] || Front::store_of( $step ) !== $store || ! Funnels::is_live( $step['funnel'] ) ) {
			return null;
		}
		return $step;
	}

	/**
	 * Whether a step is the one chosen for its store's checkout (it sells the shop cart, not products of its own).
	 *
	 * @param array $step Step data.
	 * @return bool
	 */
	public static function is_store_step( array $step ) {
		$store = Front::store_of( $step );
		return '' !== $store && 'checkout' === $step['type'] && self::store_step_id( $store ) === Funnels::base_id( $step );
	}

	/**
	 * Checkout steps that can be chosen for a store (all funnels of that store).
	 *
	 * @param string $store Store key.
	 * @return array<int, string> Step id => label.
	 */
	public static function store_choices( $store ) {
		$out = array();
		foreach ( Funnels::all() as $post ) {
			$funnel = Funnels::get( $post->ID );
			if ( ! $funnel || $store !== $funnel['store'] ) {
				continue;
			}
			foreach ( array_keys( $funnel['nodes'] ) as $sid ) {
				$step = Funnels::step( $sid );
				if ( $step && 'checkout' === $step['type'] ) {
					/* translators: 1: funnel, 2: step, 3: live or off. */
					$out[ $sid ] = sprintf( __( '%1$s › %2$s (%3$s)', 'aluleth-funnels' ), $funnel['title'], $step['title'], $funnel['live'] ? __( 'live', 'aluleth-funnels' ) : __( 'off', 'aluleth-funnels' ) );
				}
			}
		}
		return $out;
	}
}
