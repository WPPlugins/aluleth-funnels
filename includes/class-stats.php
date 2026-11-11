<?php
/**
 * Numbers of each step, per day: visits, people who went on, revenue.
 *
 * A visit counts once per browser session and step (a session cookie with
 * the step ids seen, no identifier). A sales page "converts" when the visitor
 * reaches the step after it; an opt-in when the form is sent; a checkout when
 * its order is paid. Bots, link previews and the site's own editors are not
 * counted.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Stats.
 */
final class Stats {

	/**
	 * Counted columns.
	 */
	const COLUMNS = array( 'visits', 'conversions', 'revenue', 'skipped' );

	/**
	 * Session cookie: steps seen.
	 */
	const SEEN = 'alfn_s';

	/**
	 * Session cookie: steps that already converted.
	 */
	const DONE = 'alfn_c';

	/**
	 * Steps already read from or written to the cookies in this request.
	 *
	 * @var array<string, int[]>
	 */
	private static $cookies = array();

	/**
	 * Adds to a step's numbers for a day.
	 *
	 * @param int         $step_id   Step id.
	 * @param int         $funnel_id Funnel id.
	 * @param string      $column    visits, conversions or revenue.
	 * @param int         $amount    How much (revenue in cents, can be negative).
	 * @param string|null $day       Y-m-d (default today, site time).
	 * @return void
	 */
	public static function add( $step_id, $funnel_id, $column, $amount = 1, $day = null ) {
		global $wpdb;
		if ( ! in_array( $column, self::COLUMNS, true ) || ! $step_id ) {
			return;
		}
		$table = Installer::table( 'stats' );
		$day   = $day ? $day : wp_date( 'Y-m-d' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own table.
		$done = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i + %d WHERE step_id = %d AND day = %s', $table, $column, $column, (int) $amount, (int) $step_id, $day ) );
		if ( ! $done ) {
			$row            = array(
				'step_id'     => (int) $step_id,
				'day'         => $day,
				'funnel_id'   => (int) $funnel_id,
				'visits'      => 0,
				'conversions' => 0,
				'revenue'     => 0,
			);
			$row[ $column ] = (int) $amount;
			$suppress       = $wpdb->suppress_errors( true );
			$inserted       = $wpdb->insert( $table, $row );
			$wpdb->suppress_errors( $suppress );
			if ( ! $inserted ) {
				// Another request made the row first.
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i + %d WHERE step_id = %d AND day = %s', $table, $column, $column, (int) $amount, (int) $step_id, $day ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Whether this request should not count (bots, previews, the site's editors).
	 *
	 * @param bool $post Whether a sent form (POST) counts too.
	 * @return bool
	 */
	public static function excluded( $post = false ) {
		if ( is_user_logged_in() && current_user_can( 'edit_pages' ) && get_option( 'aluleth_funnels_skip_editors', '1' ) ) {
			return true;
		}
		return self::is_bot( $post );
	}

	/**
	 * Whether the request comes from a robot, a link preview or a prefetch (not a person).
	 *
	 * @param bool $post Whether a sent form (POST) is fine too.
	 * @return bool
	 */
	public static function is_bot( $post = false ) {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method && ! ( $post && 'POST' === $method ) ) {
			return true;
		}
		foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_MOZ', 'HTTP_X_PURPOSE' ) as $header ) {
			if ( isset( $_SERVER[ $header ] ) && false !== stripos( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ), 'prefetch' ) ) {
				return true;
			}
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return '' === $agent || (bool) preg_match( '/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|whatsapp|telegram|curl|wget|python|headless|lighthouse|pingdom|uptime/i', $agent );
	}

	/**
	 * Step ids stored in a session cookie.
	 *
	 * @param string $name Cookie.
	 * @return int[]
	 */
	private static function cookie( $name ) {
		if ( isset( self::$cookies[ $name ] ) ) {
			return self::$cookies[ $name ];
		}
		$raw = isset( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : '';
		$ids = array_values( array_filter( array_map( 'absint', explode( '.', $raw ) ) ) );
		return array_slice( $ids, -40 );
	}

	/**
	 * Saves a session cookie.
	 *
	 * @param string $name Cookie.
	 * @param int[]  $ids  Step ids.
	 * @return void
	 */
	private static function remember( $name, array $ids ) {
		$ids                    = array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), -40 );
		self::$cookies[ $name ] = $ids;
		if ( ! headers_sent() ) {
			setcookie(
				$name,
				implode( '.', $ids ),
				array(
					'expires'  => 0,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}

	/**
	 * Counts a visit of a step (once per session), and a conversion for the
	 * sales page the visitor came through.
	 *
	 * @param array $step   Step data.
	 * @param array $funnel Funnel data.
	 * @return bool Whether the visit was counted.
	 */
	public static function visit( array $step, array $funnel ) {
		if ( self::excluded() ) {
			return false;
		}
		$seen = self::cookie( self::SEEN );
		if ( in_array( $step['id'], $seen, true ) ) {
			return false;
		}
		self::add( $step['id'], $funnel['id'], 'visits', 1 );
		$seen[] = $step['id'];
		self::remember( self::SEEN, $seen );
		/**
		 * A visit of a step was counted (once per visit and step; Aluleth Funnels Pro records where it came from).
		 *
		 * @param array $step   Step (the version shown, during an A/B test).
		 * @param array $funnel Funnel.
		 */
		do_action( 'aluleth_funnels_visit_counted', $step, $funnel );
		foreach ( Funnels::before( $funnel, Funnels::base_id( $step ) ) as $prev ) {
			// The step before, or the version of it this visitor saw (A/B tests).
			$versions = has_filter( 'aluleth_funnels_serve_step' ) ? Funnels::versions_of( $prev ) : array();
			foreach ( array_merge( array( $prev ), $versions ) as $seen_step ) {
				if ( in_array( $seen_step, $seen, true ) ) {
					$before = Funnels::step( $seen_step );
					// Sales and thank-you pages convert when the visitor goes on (orders and offers count when paid).
					if ( $before && in_array( $before['type'], array( 'sales', 'thankyou' ), true ) ) {
						self::converted( $before, $funnel );
					}
				}
			}
		}
		return true;
	}

	/**
	 * Counts a conversion of a step (once per session).
	 *
	 * @param array $step   Step data.
	 * @param array $funnel Funnel data.
	 * @return void
	 */
	public static function converted( array $step, array $funnel ) {
		if ( self::excluded( true ) ) {
			return;
		}
		$done = self::cookie( self::DONE );
		if ( in_array( $step['id'], $done, true ) ) {
			return;
		}
		self::add( $step['id'], $funnel['id'], 'conversions', 1 );
		$done[] = $step['id'];
		self::remember( self::DONE, $done );
	}

	/**
	 * Numbers of a funnel since a day: per step, and in total.
	 *
	 * @param int    $funnel_id Funnel id.
	 * @param string $since     Y-m-d.
	 * @return array{steps: array<int, array{visits: int, conversions: int, revenue: int}>, visits: int, revenue: int}
	 */
	public static function funnel( $funnel_id, $since ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT step_id, SUM(visits) AS visits, SUM(conversions) AS conversions, SUM(revenue) AS revenue, SUM(skipped) AS skipped FROM %i WHERE funnel_id = %d AND day >= %s GROUP BY step_id', Installer::table( 'stats' ), (int) $funnel_id, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array(
			'steps'   => array(),
			'visits'  => 0,
			'revenue' => 0,
		);
		foreach ( (array) $rows as $row ) {
			// The numbers of a version of a step (A/B tests) count for that step.
			$step = Funnels::base_id( (int) $row->step_id );
			$step = $step ? $step : (int) $row->step_id;
			if ( ! isset( $out['steps'][ $step ] ) ) {
				$out['steps'][ $step ] = array(
					'visits'      => 0,
					'conversions' => 0,
					'revenue'     => 0,
					'skipped'     => 0,
				);
			}
			$out['steps'][ $step ]['visits']      += (int) $row->visits;
			$out['steps'][ $step ]['conversions'] += (int) $row->conversions;
			$out['steps'][ $step ]['revenue']     += (int) $row->revenue;
			$out['steps'][ $step ]['skipped']     += (int) $row->skipped;
			$out['revenue']                       += (int) $row->revenue;
		}
		$funnel        = Funnels::get( $funnel_id );
		$first         = $funnel ? Funnels::first( $funnel ) : 0;
		$out['visits'] = $first && isset( $out['steps'][ $first ] ) ? $out['steps'][ $first ]['visits'] : 0;
		return $out;
	}

	/**
	 * Days back of a period choice.
	 *
	 * @param string $period 7, 30 or 365.
	 * @return string Y-m-d of the first day.
	 */
	public static function since( $period ) {
		$days = in_array( (int) $period, array( 7, 30, 365 ), true ) ? (int) $period : 30;
		return wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * Forgets the numbers of a step.
	 *
	 * @param int $step_id Step id.
	 * @return void
	 */
	public static function forget_step( $step_id ) {
		global $wpdb;
		$wpdb->delete( Installer::table( 'stats' ), array( 'step_id' => (int) $step_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Forgets the numbers and order links of a funnel.
	 *
	 * @param int $funnel_id Funnel id.
	 * @return void
	 */
	public static function forget_funnel( $funnel_id ) {
		global $wpdb;
		$wpdb->delete( Installer::table( 'stats' ), array( 'funnel_id' => (int) $funnel_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Installer::table( 'orders' ), array( 'funnel_id' => (int) $funnel_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		/**
		 * A funnel's numbers are gone (Aluleth Funnels Pro forgets its visits).
		 *
		 * @param int $funnel_id Funnel id.
		 */
		do_action( 'aluleth_funnels_numbers_forgotten', (int) $funnel_id );
	}
}
