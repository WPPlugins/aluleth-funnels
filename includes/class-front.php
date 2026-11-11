<?php
/**
 * Step pages for visitors: only live funnels are shown (drafts only to the
 * people who manage funnels), pages are never cached, visits are counted,
 * checkout steps get their cart, and opt-in forms are received here.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

use Aluleth\Core\Util;

defined( 'ABSPATH' ) || exit;

/**
 * Front.
 */
final class Front {

	/**
	 * Step being shown.
	 *
	 * @var array|null
	 */
	private static $step = null;

	/**
	 * Its funnel.
	 *
	 * @var array|null
	 */
	private static $funnel = null;

	/**
	 * Version of a step loaded at the step's address in this request (0: none).
	 *
	 * @var int
	 */
	private static $served = 0;

	/**
	 * Version of a step shown at the step's address in this request (0: none).
	 *
	 * @return int
	 */
	public static function served() {
		return self::$served;
	}

	/**
	 * Query arguments of this request, cleaned, to keep on a redirect.
	 *
	 * @return array
	 */
	private static function passthrough_query() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only passed on.
		return Upsell::passthrough( wp_unslash( $_GET ) );
	}

	/**
	 * Query arguments a step without a page passes on: the order reference,
	 * and the campaign tags and ad click ids, so the next page still sees them.
	 *
	 * @return array
	 */
	public static function carry_query() {
		$out = self::passthrough_query();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'gbraid', 'wbraid', 'fbclid', 'ttclid', 'msclkid' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only passed on.
			if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) {
				$value = substr( sanitize_text_field( wp_unslash( $_GET[ $key ] ) ), 0, 200 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( '' !== $value ) {
					$out[ $key ] = $value;
				}
			}
		}
		return $out;
	}

	/**
	 * Opt-ins one address can send in 10 minutes.
	 */
	const OPTIN_LIMIT = 8;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'request', array( __CLASS__, 'serve' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'template' ), 99 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_nopriv_aluleth_funnels_optin', array( __CLASS__, 'optin' ) );
		add_action( 'admin_post_aluleth_funnels_optin', array( __CLASS__, 'optin' ) );
		add_filter( 'wp_speculation_rules_href_exclude_paths', array( __CLASS__, 'no_prefetch' ) );
		add_filter( 'aluleth_popups/page_popups', array( __CLASS__, 'no_popups' ) );
	}

	/**
	 * No Aluleth popup on checkout and thank-you steps (nothing between the buyer and the payment).
	 *
	 * @param array $popups Popups of the page.
	 * @return array
	 */
	public static function no_popups( $popups ) {
		// Popups are chosen on "wp", before the step is set up: the step is read here.
		$step = self::$step ? self::$step : ( is_singular( Types::STEP ) ? Funnels::step( get_queried_object_id() ) : null );
		return $step && ( in_array( $step['type'], array( 'checkout', 'thankyou' ), true ) || Upsell::is_offer( $step ) ) ? array() : $popups;
	}

	/**
	 * Funnel pages are never loaded ahead by the browser: a checkout must be
	 * prepared for the real visit, and visits must count once.
	 *
	 * @param string[] $paths Paths excluded from speculative loading.
	 * @return string[]
	 */
	public static function no_prefetch( $paths ) {
		$paths[] = '/' . Types::base() . '/*';
		return $paths;
	}

	/**
	 * Step shown in this request (null outside funnel pages).
	 *
	 * @return array|null
	 */
	public static function step() {
		return self::$step;
	}

	/**
	 * Store of the funnel shown ('' outside funnel pages).
	 *
	 * @return string
	 */
	public static function store() {
		return self::$funnel ? self::$funnel['store'] : '';
	}

	/**
	 * Store of a step's funnel ('' when the funnel is gone).
	 *
	 * @param array $step Step data.
	 * @return string
	 */
	public static function store_of( array $step ) {
		static $stores = array();
		$id            = (int) $step['funnel'];
		if ( ! isset( $stores[ $id ] ) ) {
			$funnel        = Funnels::get( $id );
			$stores[ $id ] = $funnel ? $funnel['store'] : '';
		}
		return $stores[ $id ];
	}

	/**
	 * Whether the current person may see draft funnels.
	 *
	 * @return bool
	 */
	public static function can_preview() {
		return is_user_logged_in() && current_user_can( Admin::cap() );
	}

	/**
	 * A step's address can show one of its versions (A/B tests of Aluleth
	 * Funnels Pro): the address stays, the version's page is loaded instead.
	 *
	 * @param array $vars Query variables.
	 * @return array
	 */
	public static function serve( $vars ) {
		if ( is_admin() || ! is_array( $vars ) ) {
			return $vars;
		}
		$slug = '';
		if ( isset( $vars[ Types::STEP ] ) && is_string( $vars[ Types::STEP ] ) ) {
			$slug = $vars[ Types::STEP ];
		} elseif ( isset( $vars['post_type'], $vars['name'] ) && Types::STEP === $vars['post_type'] && is_string( $vars['name'] ) ) {
			$slug = $vars['name'];
		}
		if ( '' === $slug || ! has_filter( 'aluleth_funnels_serve_step' ) ) {
			return $vars;
		}
		$found = get_posts(
			array(
				'post_type'      => Types::STEP,
				'name'           => sanitize_title( $slug ),
				'post_status'    => array( 'publish', 'private', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$step  = $found ? Funnels::step( (int) $found[0] ) : null;
		if ( ! $step || $step['variant_of'] ) {
			return $vars;
		}
		/**
		 * Step page to show at a step's address (a version of it, or itself).
		 *
		 * @param int   $id   Step id.
		 * @param array $step Step.
		 */
		$serve   = (int) apply_filters( 'aluleth_funnels_serve_step', $step['id'], $step );
		$version = $serve !== $step['id'] ? Funnels::step( $serve ) : null;
		// Only a version shown like its step (a version set back to draft is not shown).
		if ( ! $version || $version['variant_of'] !== $step['id'] || get_post_status( $version['id'] ) !== get_post_status( $step['id'] ) ) {
			return $vars;
		}
		$name = get_post_field( 'post_name', $version['id'] );
		if ( isset( $vars[ Types::STEP ] ) ) {
			$vars[ Types::STEP ] = $name;
		}
		$vars['name'] = $name;
		self::$served = (int) $version['id'];
		return $vars;
	}

	/**
	 * Sets up a step page.
	 *
	 * @return void
	 */
	public static function route() {
		if ( ! is_singular( Types::STEP ) ) {
			return;
		}
		$step   = Funnels::step( get_queried_object_id() );
		$funnel = $step ? Funnels::get( $step['funnel'] ) : null;
		$live   = $funnel && $funnel['live'];
		if ( $step && $step['variant_of'] && self::$served !== $step['id'] && ! self::can_preview() ) {
			// A version is only shown at the address of its step.
			wp_safe_redirect( Funnels::url( $step['variant_of'], self::passthrough_query() ) );
			exit;
		}
		if ( ! $funnel || ( ! $live && ! self::can_preview() ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		self::$step   = $step;
		self::$funnel = $funnel;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared by page-cache plugins.
		}
		nocache_headers();
		if ( ! Funnels::has_page( $step ) ) {
			/**
			 * A step without a page is visited (Aluleth Funnels Pro: a condition
			 * sends the visitor to its yes or no step, and stops here).
			 *
			 * @param array $step   Step.
			 * @param array $funnel Funnel.
			 * @param array $query  Order reference of the address, to pass on.
			 */
			do_action( 'aluleth_funnels_pageless_step', $step, $funnel, self::carry_query() );
			// Without it, straight on to the next step (counted as gone through).
			if ( $live && ! Stats::is_bot() ) {
				Stats::visit( $step, $funnel );
				Stats::converted( $step, $funnel );
			}
			$next = Funnels::next( $step['id'] );
			wp_safe_redirect( $next ? Funnels::url( $next, self::carry_query() ) : home_url( '/' ) );
			exit;
		}
		if ( Upsell::is_offer( $step ) ) {
			// Buyers who can not take the offer in one click go straight on.
			Upsell::route( $step, $funnel );
		}
		if ( $live ) {
			Stats::visit( $step, $funnel );
		}
		if ( 'checkout' === $step['type'] && ! Stats::is_bot() ) {
			$store = Stores::get( $funnel['store'] );
			if ( $store::active() ) {
				$store::prepare( $step, $funnel );
			}
		}
		// Buttons of the templates lead to the next step, whatever the builder: WordPress's
		// own template output buffer (6.9+) hands us the finished page.
		add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'next_links' ) );
	}

	/**
	 * Gives the template buttons (link "#alfn-next") the address of the next step.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	public static function next_links( $html ) {
		if ( ! self::$step || false === strpos( (string) $html, Design::NEXT ) ) {
			return $html;
		}
		$next = Funnels::next( self::$step['id'] );
		$url  = $next ? Funnels::url( $next ) : '#';
		return str_replace(
			array( 'href="' . Design::NEXT . '"', "href='" . Design::NEXT . "'" ),
			array( 'href="' . esc_url( $url ) . '"', "href='" . esc_url( $url ) . "'" ),
			(string) $html
		);
	}

	/**
	 * Blank layout (no header, menu or footer of the theme) unless the step asks for the theme's.
	 *
	 * @param string $template Template file.
	 * @return string
	 */
	public static function template( $template ) {
		if ( self::$step && 'canvas' === self::$step['layout'] && 'elementor_canvas' !== get_page_template_slug() ) {
			/**
			 * Whether a step page uses the plugin's blank layout (a page builder
			 * that draws its own page, like Bricks, keeps its template).
			 *
			 * @param bool  $blank Use the blank layout.
			 * @param array $step  Step.
			 */
			if ( apply_filters( 'aluleth_funnels_blank_layout', true, self::$step ) ) {
				return ALULETH_FUNNELS_DIR . '/templates/canvas.php';
			}
		}
		return $template;
	}

	/**
	 * Body classes of a step page.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( self::$step ) {
			$classes[] = 'alfn-step';
			$classes[] = 'alfn-step--' . self::$step['type'];
			if ( Look::of_step( self::$step['id'] ) ) {
				$classes[] = 'alfn-has-look';
			}
		}
		return $classes;
	}

	/**
	 * Checkout and thank-you pages stay out of search engines.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( self::$step && ( in_array( self::$step['type'], array( 'checkout', 'thankyou' ), true ) || Upsell::is_offer( self::$step ) ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/**
	 * Styles of the step pages.
	 *
	 * @return void
	 */
	public static function assets() {
		if ( self::$step || has_block( 'aluleth-funnels/optin' ) || has_block( 'aluleth-funnels/next' ) ) {
			wp_enqueue_style( 'aluleth-funnels', plugins_url( 'assets/front.css', ALULETH_FUNNELS_FILE ), array(), ALULETH_FUNNELS_VERSION );
		}
		if ( self::$step ) {
			wp_enqueue_style( 'aluleth-funnels-look', plugins_url( 'assets/look.css', ALULETH_FUNNELS_FILE ), array(), ALULETH_FUNNELS_VERSION );
		}
	}

	/**
	 * Settings of the opt-in form on a step page (consent text, tag).
	 *
	 * @param int $step_id Step id.
	 * @return array{consent: string, ask: bool, tag: string}
	 */
	public static function optin_settings( $step_id ) {
		$out    = array(
			'consent'  => Blocks::default_consent(),
			'ask'      => true,
			'tag'      => '',
			'question' => '',
			'choices'  => array(),
		);
		$blocks = parse_blocks( (string) get_post_field( 'post_content', (int) $step_id ) );
		$found  = self::find_optin( $blocks );
		if ( $found ) {
			$attrs           = isset( $found['attrs'] ) ? $found['attrs'] : array();
			$out['consent']  = isset( $attrs['consent'] ) && '' !== trim( (string) $attrs['consent'] ) ? (string) $attrs['consent'] : $out['consent'];
			$out['ask']      = ! isset( $attrs['askConsent'] ) || (bool) $attrs['askConsent'];
			$out['tag']      = isset( $attrs['tag'] ) ? sanitize_text_field( (string) $attrs['tag'] ) : '';
			$question        = Blocks::question( isset( $attrs['question'] ) ? (string) $attrs['question'] : '', isset( $attrs['choices'] ) ? (string) $attrs['choices'] : '' );
			$out['question'] = $question['label'];
			$out['choices']  = $question['choices'];
		}
		return $out;
	}

	/**
	 * Settings the form was shown with (signed in the form, so a shortcode or
	 * Elementor form records its own consent text), else those of the page's block.
	 *
	 * @param int    $step_id Step id.
	 * @param string $cfg     Posted settings (base64 JSON).
	 * @param string $sig     Their signature.
	 * @return array{consent: string, ask: bool, tag: string, question: string, choices: string[]}
	 */
	private static function posted_settings( $step_id, $cfg, $sig ) {
		$cfg = (string) $cfg;
		$sig = (string) $sig;
		if ( '' !== $cfg && hash_equals( self::sign( $cfg, $step_id ), $sig ) ) {
			$data = json_decode( (string) base64_decode( $cfg, true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- our own signed value.
			if ( is_array( $data ) ) {
				$question = Blocks::question( isset( $data['question'] ) ? (string) $data['question'] : '', isset( $data['choices'] ) && is_array( $data['choices'] ) ? implode( "\n", array_map( 'strval', $data['choices'] ) ) : '' );
				return array(
					'consent'  => isset( $data['consent'] ) ? (string) $data['consent'] : Blocks::default_consent(),
					'ask'      => ! empty( $data['ask'] ),
					'tag'      => isset( $data['tag'] ) ? sanitize_text_field( (string) $data['tag'] ) : '',
					'question' => $question['label'],
					'choices'  => $question['choices'],
				);
			}
		}
		return self::optin_settings( $step_id );
	}

	/**
	 * Signature of an opt-in form's settings.
	 *
	 * @param string $cfg     Encoded settings.
	 * @param int    $step_id Step id.
	 * @return string
	 */
	public static function sign( $cfg, $step_id ) {
		return hash_hmac( 'sha256', $cfg . '|' . (int) $step_id, wp_salt( 'nonce' ) );
	}

	/**
	 * Finds the opt-in block in a page's blocks.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array|null
	 */
	private static function find_optin( array $blocks ) {
		foreach ( $blocks as $block ) {
			if ( 'aluleth-funnels/optin' === $block['blockName'] ) {
				return $block;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = self::find_optin( $block['innerBlocks'] );
				if ( $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Cookie of this visit: the contact who signed up and the answers they gave
	 * (signed; read by the steps that send people one way or another).
	 */
	const VISITOR = 'alfn_vis';

	/**
	 * The visitor's contact and answers (empty when none, or when the cookie was changed).
	 *
	 * @return array{c: int, a: array}
	 */
	public static function visitor() {
		$none = array(
			'c' => 0,
			'a' => array(),
		);
		$raw  = isset( $_COOKIE[ self::VISITOR ] ) && is_string( $_COOKIE[ self::VISITOR ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::VISITOR ] ) ) : '';
		$dot  = strrpos( $raw, '.' );
		if ( false === $dot ) {
			return $none;
		}
		$body = substr( $raw, 0, $dot );
		if ( ! hash_equals( hash_hmac( 'sha256', 'visitor|' . $body, wp_salt( 'nonce' ) ), substr( $raw, $dot + 1 ) ) ) {
			return $none;
		}
		$data = json_decode( (string) base64_decode( strtr( $body, '-_', '+/' ), true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- our own signed value.
		if ( ! is_array( $data ) ) {
			return $none;
		}
		return array(
			'c' => isset( $data['c'] ) ? absint( $data['c'] ) : 0,
			'a' => isset( $data['a'] ) && is_array( $data['a'] ) ? $data['a'] : array(),
		);
	}

	/**
	 * Remembers who signed up and their answer, for this visit (a session cookie).
	 *
	 * @param int    $contact   Contact id (0: keep the one known).
	 * @param int    $funnel_id Funnel id.
	 * @param int    $step_id   Opt-in step id.
	 * @param string $answer    Answer ('' none).
	 * @return void
	 */
	public static function remember( $contact, $funnel_id, $step_id, $answer ) {
		$data = self::visitor();
		if ( $contact ) {
			$data['c'] = (int) $contact;
		}
		if ( '' !== $answer ) {
			$data['a'][ (string) (int) $funnel_id ][ (string) (int) $step_id ] = (string) $answer;
			$data['a'] = array_slice( $data['a'], -5, null, true );
		}
		$body                     = strtr( base64_encode( (string) wp_json_encode( $data ) ), '+/', '-_' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- a signed cookie value.
		$value                    = $body . '.' . hash_hmac( 'sha256', 'visitor|' . $body, wp_salt( 'nonce' ) );
		$_COOKIE[ self::VISITOR ] = $value;
		if ( ! headers_sent() ) {
			setcookie(
				self::VISITOR,
				$value,
				array(
					'expires'  => 0,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}

	/**
	 * Back to the opt-in page with a message.
	 *
	 * @param int    $step_id Step id.
	 * @param string $error   Error code.
	 * @return void
	 */
	private static function back( $step_id, $error ) {
		wp_safe_redirect( Funnels::url( $step_id, array( 'alfn_error' => $error ) ) . '#alfn-optin' );
		exit;
	}

	/**
	 * Receives an opt-in form: the visitor becomes a contact, then goes to the next step.
	 *
	 * @return void
	 */
	public static function optin() {
		$valid   = isset( $_POST['_wpnonce'] ) && false !== wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ), 'aluleth_funnels_optin' );
		$step_id = $valid && isset( $_POST['alfn_step'] ) ? absint( $_POST['alfn_step'] ) : 0;
		if ( ! $valid ) {
			// The page was open too long: back to the page of the form, with the "expired" message.
			$from = wp_get_referer();
			wp_safe_redirect( $from ? add_query_arg( 'alfn_error', 'expired', $from ) . '#alfn-optin' : home_url( '/' ) );
			exit;
		}
		$step   = Funnels::step( $step_id );
		$funnel = $step ? Funnels::get( $step['funnel'] ) : null;
		if ( ! $step || ! $funnel || ( ! $funnel['live'] && ! self::can_preview() ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		// A field people never see: only robots fill it in.
		if ( ! empty( $_POST['alfn_hp'] ) ) {
			self::back( $step['id'], 'expired' );
		}
		$email = isset( $_POST['alfn_email'] ) ? Util::email( sanitize_text_field( wp_unslash( $_POST['alfn_email'] ) ) ) : '';
		if ( '' === $email ) {
			self::back( $step['id'], 'email' );
		}
		if ( ! Rate::hit( 'optin|' . Util::ip_hash(), self::OPTIN_LIMIT, 10 * MINUTE_IN_SECONDS ) ) {
			self::back( $step['id'], 'limit' );
		}

		$settings  = self::posted_settings( $step['id'], isset( $_POST['alfn_cfg'] ) ? sanitize_text_field( wp_unslash( $_POST['alfn_cfg'] ) ) : '', isset( $_POST['alfn_sig'] ) ? sanitize_key( wp_unslash( $_POST['alfn_sig'] ) ) : '' );
		$marketing = $settings['ask'] && ! empty( $_POST['alfn_consent'] );
		$pick      = isset( $_POST['alfn_answer'] ) && is_scalar( $_POST['alfn_answer'] ) ? absint( $_POST['alfn_answer'] ) : -1;
		$answer    = $settings['choices'] && isset( $settings['choices'][ $pick ] ) ? $settings['choices'][ $pick ] : '';
		if ( $settings['choices'] && '' === $answer ) {
			self::back( $step['id'], 'answer' );
		}
		$first   = isset( $_POST['alfn_name'] ) ? sanitize_text_field( wp_unslash( $_POST['alfn_name'] ) ) : '';
		$core    = aluleth_core();
		$contact = $core->contacts()->upsert(
			$email,
			array( 'first_name' => $first ),
			array(
				'source'    => 'aluleth-funnels',
				'status'    => $marketing ? 'subscribed' : 'transactional',
				'consent'   => $marketing,
				'fill_only' => true,
				'link_user' => is_user_logged_in() && Util::email( wp_get_current_user()->user_email ) === $email,
			)
		);
		if ( $contact ) {
			$row = $core->contacts()->get( $contact );
			if ( $marketing && $row && 'subscribed' === $row->status ) {
				$core->consents()->record( $contact, 'email_marketing', true, 'funnel:' . $funnel['id'], $settings['consent'] );
			}
			if ( '' !== $settings['tag'] ) {
				$core->tags()->add( $contact, array( $settings['tag'] ) );
			}
			$core->events()->record(
				'funnel.optin',
				array(
					'contact' => $contact,
					'object'  => array( 'funnel', $funnel['id'] ),
					'source'  => 'aluleth-funnels',
					'data'    => array_filter(
						array(
							'title'    => $funnel['title'],
							'step'     => $step['id'],
							'question' => $settings['question'],
							'answer'   => $answer,
						)
					),
				)
			);
		}
		self::remember( (int) $contact, $funnel['id'], $step['id'], $answer );
		/**
		 * Someone sent a funnel's opt-in form (before going on; also in a preview).
		 *
		 * @param array $step   Opt-in step.
		 * @param array $funnel Funnel.
		 * @param array $person email, first_name, contact (id, 0 when the core could not save it),
		 *                      marketing (agreed to marketing emails), question, answer.
		 */
		do_action(
			'aluleth_funnels_optin_sent',
			$step,
			$funnel,
			array(
				'email'      => $email,
				'first_name' => $first,
				'contact'    => (int) $contact,
				'marketing'  => $marketing,
				'question'   => $settings['question'],
				'answer'     => $answer,
			)
		);
		if ( $funnel['live'] ) {
			Stats::converted( $step, $funnel );
			// The pixels hear of the sign-up on the next page; Aluleth Funnels Pro can send it from the server too.
			$lead = Tracking::remember_lead( $funnel['id'] );
			/**
			 * Someone signed up in a funnel's opt-in.
			 *
			 * @param array  $step     Opt-in step.
			 * @param array  $funnel   Funnel.
			 * @param string $email    Email address.
			 * @param string $event_id Id of the sign-up event (the browser sends the same).
			 */
			do_action( 'aluleth_funnels_lead', $step, $funnel, $email, $lead );
		}
		$next = Funnels::next( $step['id'] );
		if ( $next ) {
			wp_safe_redirect( Funnels::url( $next ) );
		} else {
			wp_safe_redirect( Funnels::url( $step['id'], array( 'alfn_done' => 1 ) ) . '#alfn-optin' );
		}
		exit;
	}
}
