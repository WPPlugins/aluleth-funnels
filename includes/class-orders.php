<?php
/**
 * Orders placed through a funnel checkout: kept in our own table so the
 * numbers of a funnel read the same for both stores, and the buyer becomes
 * a contact (with the purchase on their timeline).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

use Aluleth\Core\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Orders.
 */
final class Orders {

	/**
	 * A row, or null.
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order id.
	 * @return object|null
	 */
	public static function find( $store, $order_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE store = %s AND order_id = %d', Installer::table( 'orders' ), $store, $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Step an order was placed from (0: none).
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order id.
	 * @return int
	 */
	public static function step_of( $store, $order_id ) {
		$row = self::find( $store, $order_id );
		return $row ? (int) $row->step_id : 0;
	}

	/**
	 * An order was placed from a checkout step (not paid yet).
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order id.
	 * @param array  $step     Step data.
	 * @param int    $total    Total in cents.
	 * @param string $currency Currency.
	 * @param int    $bump     Part of the total that is the order bump (cents).
	 * @param int    $main_order   Order a one-click offer was added to (0: none).
	 * @param array  $bumps    Each bump shown: key => cents it added (0: not taken).
	 * @return void
	 */
	public static function created( $store, $order_id, array $step, $total, $currency, $bump = 0, $main_order = 0, array $bumps = array() ) {
		$record = array();
		foreach ( array_slice( $bumps, 0, 5, true ) as $key => $cents ) {
			$record[ substr( sanitize_key( (string) $key ), 0, 12 ) ] = max( 0, (int) $cents );
		}
		$record = $record ? (string) wp_json_encode( $record ) : null;
		global $wpdb;
		$table = Installer::table( 'orders' );
		$row   = self::find( $store, $order_id );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table.
		if ( $row ) {
			if ( 'pending' === $row->status ) {
				// Paying again (after a failed payment): the visitor's choice now counts. Told to
				// other plugins only when the order changed (not for the same order sent twice at once).
				$values  = array(
					'total'    => (int) $total,
					'bump'     => max( 0, (int) $bump ),
					'bumps'    => $record,
					'currency' => substr( strtoupper( $currency ), 0, 3 ),
				);
				$changed = (int) $row->total !== $values['total'] || (int) $row->bump !== $values['bump']
					|| (string) $row->bumps !== (string) $values['bumps'] || (string) $row->currency !== $values['currency'];
				$wpdb->update(
					$table,
					$values + array(
						'consent' => (int) $row->parent_id ? (int) $row->consent : Tracking::consent_now(),
					),
					array( 'id' => (int) $row->id )
				);
				if ( $changed && ! (int) $row->parent_id ) {
					/** This action is documented below. */
					do_action( 'aluleth_funnels_order_created', $store, (int) $order_id, $step, 0 );
				}
			}
			return;
		}
		// A one-click offer is paid like the order it came from, by the same visitor.
		$parent   = $main_order ? self::find( $store, $main_order ) : null;
		$inserted = $wpdb->insert(
			$table,
			array(
				'funnel_id'    => (int) $step['funnel'],
				'step_id'      => (int) $step['id'],
				'store'        => $store,
				'order_id'     => (int) $order_id,
				'parent_id'    => max( 0, (int) $main_order ),
				'total'        => (int) $total,
				'bump'         => max( 0, (int) $bump ),
				'bumps'        => $record,
				/**
				 * Version of a step under A/B test the buyer saw (0: none), for the test's numbers.
				 *
				 * @param int    $version  Step id of the version.
				 * @param array  $step     Step the order was placed from.
				 * @param string $store    Store key.
				 * @param int    $order_id Order id.
				 */
				'ab_step'      => max( 0, (int) apply_filters( 'aluleth_funnels_order_ab', 0, $step, $store, $order_id ) ),
				'method'       => $parent ? (string) $parent->method : '',
				'method_title' => $parent ? (string) $parent->method_title : '',
				/**
				 * Visit an order came from (Aluleth Funnels Pro records visits; 0: none).
				 *
				 * @param int    $visit    Visit id.
				 * @param array  $step     Step the order was placed from.
				 * @param string $store    Store key.
				 * @param int    $order_id Order id.
				 */
				'visit_id'     => $parent ? (int) $parent->visit_id : max( 0, (int) apply_filters( 'aluleth_funnels_order_visit', 0, $step, $store, $order_id ) ),
				// An offer: what was allowed at payment, and still allowed now.
				'consent'      => $parent ? (int) $parent->consent & Tracking::consent_now() : Tracking::consent_now(),
				'currency'     => substr( strtoupper( $currency ), 0, 3 ),
				'status'       => 'pending',
				'created_at'   => Util::now(),
			)
		);
		// phpcs:enable
		if ( ! $inserted ) {
			// The same order recorded at the same moment by another request (unique store + order): that one tells the others.
			return;
		}
		/**
		 * An order was placed from a funnel (Aluleth Funnels Pro keeps what the
		 * ad platforms need to match the buyer, when the buyer allowed it).
		 *
		 * @param string $store    Store key.
		 * @param int    $order_id Order id.
		 * @param array  $step     Step.
		 * @param int    $main     Order a one-click offer was added to (0: none).
		 */
		do_action( 'aluleth_funnels_order_created', $store, (int) $order_id, $step, max( 0, (int) $main_order ) );
	}

	/**
	 * An order is paid: it counts once in the step's numbers, and the buyer becomes a contact.
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order id.
	 * @param array  $info     total (cents), email, first_name, last_name.
	 * @return void
	 */
	public static function paid( $store, $order_id, array $info ) {
		global $wpdb;
		$row = self::find( $store, $order_id );
		// An offer marked failed can still be confirmed later by the payment provider, and an
		// unpaid order cancelled by the store (stock hold) can still be paid late.
		if ( ! $row || ! in_array( $row->status, array( 'pending', 'failed', 'cancelled' ), true ) ) {
			return;
		}
		$total = isset( $info['total'] ) ? (int) $info['total'] : (int) $row->total;
		$day   = wp_date( 'Y-m-d' );
		// Only one request can switch the row from pending to paid.
		$done = $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'paid', paid_at = %s, paid_day = %s, total = %d WHERE id = %d AND status = %s", Installer::table( 'orders' ), Util::now(), $day, $total, (int) $row->id, $row->status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $done ) {
			return;
		}
		Stats::add( (int) $row->step_id, (int) $row->funnel_id, 'conversions', 1, $day );
		Stats::add( (int) $row->step_id, (int) $row->funnel_id, 'revenue', $total, $day );
		/**
		 * A funnel order is paid (counted once).
		 *
		 * @param object $row      Order row (before this payment: status still pending or failed).
		 * @param int    $total    Total paid (cents).
		 * @param string $store    Store key.
		 * @param int    $order_id Order id.
		 */
		do_action( 'aluleth_funnels_order_paid', $row, $total, $store, (int) $order_id );

		$email = isset( $info['email'] ) ? (string) $info['email'] : '';
		if ( '' === Util::email( $email ) ) {
			return;
		}
		/**
		 * Who paid a funnel order (after the order counted; Aluleth Funnels Pro's emails).
		 *
		 * @param object $row      Order row (before this payment).
		 * @param array  $person   email, first_name.
		 * @param int    $total    Total paid (cents).
		 * @param string $store    Store key.
		 * @param int    $order_id Order id.
		 */
		do_action(
			'aluleth_funnels_buyer',
			$row,
			array(
				'email'      => Util::email( $email ),
				'first_name' => isset( $info['first_name'] ) ? sanitize_text_field( (string) $info['first_name'] ) : '',
			),
			$total,
			$store,
			(int) $order_id
		);
		$core       = aluleth_core();
		$contact_id = $core->contacts()->upsert(
			$email,
			array(
				'first_name' => isset( $info['first_name'] ) ? (string) $info['first_name'] : '',
				'last_name'  => isset( $info['last_name'] ) ? (string) $info['last_name'] : '',
			),
			array(
				'source'    => 'aluleth-funnels',
				'fill_only' => true,
				'link_user' => false,
			)
		);
		if ( ! $contact_id ) {
			return;
		}
		$wpdb->update( Installer::table( 'orders' ), array( 'contact_id' => $contact_id ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$core->events()->record(
			(int) $row->parent_id ? 'funnel.offer' : 'funnel.purchased',
			array(
				'contact'  => $contact_id,
				'object'   => array( 'funnel', (int) $row->funnel_id ),
				'value'    => $total / 100,
				'currency' => (string) $row->currency,
				'source'   => 'aluleth-funnels',
				'data'     => array(
					'title' => get_the_title( (int) $row->funnel_id ),
					'store' => $store,
					'order' => (int) $order_id,
				),
			)
		);
	}

	/**
	 * Money given back on a paid order (all of it or part): what was not taken
	 * back yet leaves the numbers of the day the order was paid.
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order id.
	 * @param int    $refunded Total refunded so far on the order (cents).
	 * @param bool   $full     Whether the order is now fully refunded or cancelled.
	 * @return void
	 */
	public static function refund_to( $store, $order_id, $refunded, $full ) {
		global $wpdb;
		$row = self::find( $store, $order_id );
		if ( ! $row ) {
			return;
		}
		if ( 'pending' === $row->status ) {
			if ( $full ) {
				// Cancelled before it was paid: nothing to take back, and a late payment still counts (see paid()).
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'cancelled' WHERE id = %d AND status = 'pending'", Installer::table( 'orders' ), (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			return;
		}
		if ( 'paid' !== $row->status ) {
			return;
		}
		$target = $full ? (int) $row->total : max( 0, min( (int) $row->total, (int) $refunded ) );
		// Only the request that moves the refunded amount from what it was takes the difference out.
		$done  = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET refunded = %d, status = %s WHERE id = %d AND refunded = %d AND status = %s', Installer::table( 'orders' ), $target, $full ? 'refunded' : 'paid', (int) $row->id, (int) $row->refunded, 'paid' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$delta = $target - (int) $row->refunded;
		if ( $done && $delta > 0 ) {
			$day = $row->paid_day ? (string) $row->paid_day : wp_date( 'Y-m-d' );
			Stats::add( (int) $row->step_id, (int) $row->funnel_id, 'revenue', -1 * $delta, $day );
			/**
			 * Money of a paid funnel order was given back.
			 *
			 * @param object $row   Order row (before this refund).
			 * @param int    $delta Amount given back now (cents).
			 * @param bool   $full  Whether the order is now fully refunded.
			 */
			do_action( 'aluleth_funnels_order_refunded', $row, $delta, (bool) $full );
		}
	}

	/**
	 * A one-click offer could not be charged: its order is not counted.
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order id.
	 * @return void
	 */
	public static function failed( $store, $order_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'failed' WHERE store = %s AND order_id = %d AND status = 'pending'", Installer::table( 'orders' ), $store, (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Orders of one-click offers added to an order (paid or being paid).
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Main order id.
	 * @return int[] Order ids.
	 */
	public static function children( $store, $order_id ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT order_id FROM %i WHERE store = %s AND parent_id = %d AND status IN ('pending','paid') ORDER BY id", Installer::table( 'orders' ), $store, (int) $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Payment method of an order, as the store recorded it.
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order id.
	 * @param string $method   Method id (gateway).
	 * @param string $title    Method name shown to the buyer.
	 * @return void
	 */
	public static function method( $store, $order_id, $method, $title ) {
		$method = substr( sanitize_key( (string) $method ), 0, 40 );
		if ( '' === $method ) {
			return;
		}
		global $wpdb;
		$where = array(
			'store'    => (string) $store,
			'order_id' => (int) $order_id,
		);
		$done  = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			Installer::table( 'orders' ),
			array(
				'method'       => $method,
				'method_title' => Text::cut( sanitize_text_field( (string) $title ), 100 ),
			),
			$where
		);
		if ( false === $done ) {
			// A name the database refuses (an emoji in an old table): the method alone.
			$wpdb->update( Installer::table( 'orders' ), array( 'method' => $method ), $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		}
	}

	/**
	 * The buyer's answer to a one-click offer, kept with the order it was offered after.
	 *
	 * @param string $store    Store key.
	 * @param int    $order_id Order the offer came after.
	 * @param int    $step     Offer step.
	 * @param string $answer   yes, no, pending, charging, failed, skipped or hidden.
	 * @return void
	 */
	public static function answer( $store, $order_id, $step, $answer ) {
		$row = self::find( $store, $order_id );
		if ( ! $row ) {
			return;
		}
		global $wpdb;
		// The answers of one order are one value: two answers at the same moment (a payment
		// confirmed while the buyer answers the next offer) take turns, each on the latest value.
		$lock   = 'alfn_lock_answers_' . (int) $row->id;
		$token  = Mutex::wait( $lock, 30, 10 );
		$now    = $wpdb->get_var( $wpdb->prepare( 'SELECT offers FROM %i WHERE id = %d', Installer::table( 'orders' ), (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table, read again under the lock.
		$record = json_decode( (string) $now, true );
		$record = is_array( $record ) ? $record : array();
		$record[ (string) Funnels::base_id( (int) $step ) ] = substr( sanitize_key( (string) $answer ), 0, 10 );
		$wpdb->update( Installer::table( 'orders' ), array( 'offers' => (string) wp_json_encode( array_slice( $record, -20, null, true ) ) ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		Mutex::release( $lock, $token );
		/**
		 * A buyer answered a one-click offer.
		 *
		 * @param object $row    Funnel order row of the order the offer follows.
		 * @param int    $step   Offer step id.
		 * @param string $answer yes, no, failed or skipped.
		 */
		do_action( 'aluleth_funnels_offer_answered', $row, (int) $step, sanitize_key( (string) $answer ) );
	}

	/**
	 * Payment method of orders placed before 0.9.0, read from the store (50 at a time, in the admin).
	 *
	 * @return void
	 */
	public static function fill_methods() {
		if ( ! get_option( 'aluleth_funnels_fill_methods' ) || wp_doing_ajax() || ! current_user_can( Admin::cap() ) || get_transient( 'alfn_fill_methods_lock' ) ) {
			return;
		}
		set_transient( 'alfn_fill_methods_lock', 1, MINUTE_IN_SECONDS );
		$active = Stores::active();
		global $wpdb;
		$rows = $active ? $wpdb->get_results( $wpdb->prepare( 'SELECT id, store, order_id FROM %i WHERE method = %s AND store IN (' . implode( ',', array_fill( 0, count( $active ), '%s' ) ) . ') ORDER BY id LIMIT 50', array_merge( array( Installer::table( 'orders' ), '' ), $active ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- own table, one placeholder per store.
		if ( ! $rows ) {
			delete_option( 'aluleth_funnels_fill_methods' );
			delete_transient( 'alfn_fill_methods_lock' );
			return;
		}
		foreach ( $rows as $row ) {
			$found = Stores::get( $row->store )::order_method( (int) $row->order_id );
			// An order gone, or paid without a method (a free order): nothing to read, never asked again.
			$found = $found && '' !== sanitize_key( $found[0] ) ? $found : null;
			$done  = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
				Installer::table( 'orders' ),
				array(
					'method'       => $found ? substr( sanitize_key( $found[0] ), 0, 40 ) : 'none',
					'method_title' => $found ? Text::cut( sanitize_text_field( $found[1] ), 100 ) : '',
				),
				array( 'id' => (int) $row->id )
			);
			if ( false === $done ) {
				// A name the database refuses: never asked again.
				$wpdb->update( Installer::table( 'orders' ), array( 'method' => 'none' ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			}
		}
		delete_transient( 'alfn_fill_methods_lock' );
	}

	/**
	 * What one-click offers added to a funnel since a day (cents, before refunds, like order bumps).
	 *
	 * @param int    $funnel_id Funnel id.
	 * @param string $since     Y-m-d.
	 * @return int
	 */
	public static function offers( $funnel_id, $since ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(total) FROM %i WHERE funnel_id = %d AND parent_id > 0 AND paid_day >= %s AND status IN ('paid','refunded')", Installer::table( 'orders' ), (int) $funnel_id, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Order bump numbers of a funnel's checkout steps since a day: paid orders
	 * with the bump, and what the bump added (cents, before refunds).
	 *
	 * @param int    $funnel_id Funnel id.
	 * @param string $since     Y-m-d.
	 * @return array<int, array{orders: int, taken: int, added: int}> By step id.
	 */
	public static function bumps( $funnel_id, $since ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT step_id, COUNT(*) AS n, SUM(CASE WHEN bump > 0 THEN 1 ELSE 0 END) AS taken, SUM(bump) AS added FROM %i WHERE funnel_id = %d AND paid_day >= %s AND status IN ('paid','refunded') GROUP BY step_id", Installer::table( 'orders' ), (int) $funnel_id, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->step_id ] = array(
				'orders' => (int) $row->n,
				'taken'  => (int) $row->taken,
				'added'  => (int) $row->added,
			);
		}
		return $out;
	}

	/**
	 * Numbers of each bump of a funnel's checkouts since a day: paid orders
	 * where it was shown, where it was taken, and what it added (cents).
	 *
	 * @param int    $funnel_id Funnel id.
	 * @param string $since     Y-m-d.
	 * @return array<int, array<string, array{shown: int, taken: int, added: int}>> By step id, then bump key.
	 */
	public static function bump_numbers( $funnel_id, $since ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT step_id, bumps FROM %i WHERE funnel_id = %d AND paid_day >= %s AND status IN ('paid','refunded') AND bumps IS NOT NULL", Installer::table( 'orders' ), (int) $funnel_id, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$record = json_decode( (string) $row->bumps, true );
			foreach ( is_array( $record ) ? $record : array() as $key => $cents ) {
				$step = (int) $row->step_id;
				if ( ! isset( $out[ $step ][ $key ] ) ) {
					$out[ $step ][ $key ] = array(
						'shown' => 0,
						'taken' => 0,
						'added' => 0,
					);
				}
				++$out[ $step ][ $key ]['shown'];
				if ( (int) $cents > 0 ) {
					++$out[ $step ][ $key ]['taken'];
					$out[ $step ][ $key ]['added'] += (int) $cents;
				}
			}
		}
		return $out;
	}

	/**
	 * Paid orders of a funnel since a day (site time): count, revenue kept and refunds (cents).
	 *
	 * @param int    $funnel_id Funnel id.
	 * @param string $since     Y-m-d.
	 * @return array{orders: int, revenue: int, refunded: int} Orders count main orders only (not one-click offers).
	 */
	public static function totals( $funnel_id, $since ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(CASE WHEN parent_id = 0 THEN 1 ELSE 0 END) AS n, SUM(total) AS total, SUM(refunded) AS refunded FROM %i WHERE funnel_id = %d AND paid_day >= %s AND status IN ('paid','refunded')", Installer::table( 'orders' ), (int) $funnel_id, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array(
			'orders'   => $row ? (int) $row->n : 0,
			'revenue'  => $row ? (int) $row->total - (int) $row->refunded : 0,
			'refunded' => $row ? (int) $row->refunded : 0,
		);
	}
}
