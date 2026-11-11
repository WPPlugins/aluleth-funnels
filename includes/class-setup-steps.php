<?php
/**
 * The setup assistant of Aluleth Funnels (Aluleth › Get started): store,
 * page builder, first funnel, finishing touches. Opened by the site owner
 * from the empty Funnels list, the Plugins screen notice or the settings;
 * never on activation. Installs nothing and sends nothing.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

use Aluleth\Core\Setup;

defined( 'ABSPATH' ) || exit;

/**
 * Setup_Steps.
 */
final class Setup_Steps {

	/**
	 * Assistant id.
	 */
	const ID = 'aluleth-funnels';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'aluleth/setup/register', array( __CLASS__, 'add' ) );
	}

	/**
	 * Whether the core of this site has setup assistants.
	 *
	 * @return bool
	 */
	public static function on() {
		return class_exists( Setup::class );
	}

	/**
	 * Adds the assistant.
	 *
	 * @return void
	 */
	public static function add() {
		Setup::add(
			self::ID,
			array(
				'title'  => __( 'Set up Aluleth Funnels', 'aluleth-funnels' ),
				'plugin' => __( 'Aluleth Funnels', 'aluleth-funnels' ),
				'cap'    => Admin::cap(),
				'back'   => Admin::url(),
				'ready'  => array( __CLASS__, 'in_use' ),
				'finish' => array( __CLASS__, 'finish' ),
				'steps'  => array(
					'store'   => array(
						'title'   => __( 'Your store', 'aluleth-funnels' ),
						'hint'    => __( 'WooCommerce, FluentCart or Aluleth Commerce, payments', 'aluleth-funnels' ),
						'render'  => array( __CLASS__, 'store' ),
						'save'    => array( __CLASS__, 'save_store' ),
						'summary' => array( __CLASS__, 'store_summary' ),
					),
					'builder' => array(
						'title'   => __( 'Page builder', 'aluleth-funnels' ),
						'hint'    => __( 'used for new pages', 'aluleth-funnels' ),
						'render'  => array( __CLASS__, 'builder' ),
						'save'    => array( __CLASS__, 'save_builder' ),
						'summary' => array( __CLASS__, 'builder_summary' ),
					),
					'start'   => array(
						'title'   => __( 'Your first funnel', 'aluleth-funnels' ),
						'hint'    => __( 'import, template, AI or blank', 'aluleth-funnels' ),
						'render'  => array( __CLASS__, 'start' ),
						'save'    => array( __CLASS__, 'save_start' ),
						'summary' => array( __CLASS__, 'start_summary' ),
					),
					'finish'  => array(
						'title'  => __( 'Finishing touches', 'aluleth-funnels' ),
						'hint'   => __( 'store checkout, emails, tracking', 'aluleth-funnels' ),
						'render' => array( __CLASS__, 'touches' ),
					),
				),
			)
		);
	}

	/**
	 * The plugin is in use once a funnel exists.
	 *
	 * @return bool
	 */
	public static function in_use() {
		return (bool) Funnels::all();
	}

	/**
	 * An answer, or a fallback.
	 *
	 * @param string $key      Key.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	public static function answer( $key, $fallback = '' ) {
		if ( ! self::on() ) {
			return $fallback;
		}
		$answers = Setup::answers( self::ID );
		return isset( $answers[ $key ] ) && is_string( $answers[ $key ] ) && '' !== $answers[ $key ] ? $answers[ $key ] : $fallback;
	}

	/**
	 * Builders that can make pages here.
	 *
	 * @return array<string, array>
	 */
	private static function usable_builders() {
		$pro = (bool) apply_filters( 'aluleth_funnels_pro_templates', false );
		$out = array();
		foreach ( Library::builders() as $key => $b ) {
			if ( $b['active'] && ( 'free' === $b['tier'] || $pro ) && isset( Funnels::builders()[ $key ] ) ) {
				$out[ $key ] = $b;
			}
		}
		return $out;
	}

	/**
	 * The builder used for new pages (the answer, or Elementor when it is on, or blocks).
	 *
	 * @return string
	 */
	public static function default_builder() {
		$usable = self::usable_builders();
		$want   = self::answer( 'builder' );
		if ( isset( $usable[ $want ] ) ) {
			return $want;
		}
		return isset( $usable['elementor'] ) ? 'elementor' : 'block';
	}

	/**
	 * Step 1: stores found, and the payment methods that can take one-click offers.
	 *
	 * @param array $answers Answers.
	 * @return string
	 */
	public static function store( array $answers ) {
		$active = Stores::active();
		$html   = '<p>' . esc_html__( 'Funnels sell through your store: its products, taxes, shipping and payment methods.', 'aluleth-funnels' ) . '</p><ul class="al-setup-list">';
		foreach ( Stores::all() as $key => $class ) {
			$html .= '<li><span><b>' . esc_html( $class::label() ) . '</b></span>' . ( $class::active() ? '<span class="al-setup-ok">' . esc_html__( 'Found', 'aluleth-funnels' ) . '</span>' : '<span class="al-setup-no">' . esc_html__( 'Not installed', 'aluleth-funnels' ) . '</span>' ) . '</li>';
		}
		$html .= '</ul>';
		if ( ! $active ) {
			return $html . '<p class="al-setup-error">' . esc_html__( 'Install and set up WooCommerce, FluentCart or Aluleth Commerce first (Plugins › Add New), then come back: this assistant keeps your place.', 'aluleth-funnels' ) . '</p>';
		}
		if ( count( $active ) > 1 ) {
			$want  = isset( $answers['store'] ) ? (string) $answers['store'] : $active[0];
			$html .= '<fieldset class="al-setup-options"><legend>' . esc_html__( 'New funnels sell through', 'aluleth-funnels' ) . '</legend>';
			foreach ( $active as $key ) {
				$class = Stores::get( $key );
				$html .= '<label class="al-setup-option"><input type="radio" name="store" value="' . esc_attr( $key ) . '"' . checked( $want, $key, false ) . '><span><b>' . esc_html( $class::label() ) . '</b></span></label>';
			}
			$html .= '</fieldset>';
		}
		$methods = Upsell::methods();
		if ( $methods ) {
			$html .= '<h3>' . esc_html__( 'One-click offers after the payment', 'aluleth-funnels' ) . '</h3><ul class="al-setup-list">';
			foreach ( $methods as $key => $list ) {
				foreach ( $list as $m ) {
					$html .= '<li><span>' . esc_html( $m['label'] ) . ' <small class="al-help">' . esc_html( $m['text'] ) . '</small></span>' . ( $m['ok'] ? '<span class="al-setup-ok">' . esc_html__( 'One click', 'aluleth-funnels' ) . '</span>' : '<span class="al-setup-no">' . esc_html__( 'Skips the offer', 'aluleth-funnels' ) . '</span>' ) . '</li>';
				}
			}
			$html .= '</ul>';
		}
		return $html;
	}

	/**
	 * Saves step 1.
	 *
	 * @param array $posted  Posted values.
	 * @param array $answers Answers so far.
	 * @return array
	 */
	public static function save_store( array $posted, array $answers ) {
		$active = Stores::active();
		$store  = isset( $posted['store'] ) ? sanitize_key( $posted['store'] ) : '';
		if ( in_array( $store, $active, true ) ) {
			$answers['store'] = $store;
		} elseif ( $active ) {
			$answers['store'] = $active[0];
		}
		return $answers;
	}

	/**
	 * Summary of step 1.
	 *
	 * @param array $answers Answers.
	 * @return string
	 */
	public static function store_summary( array $answers ) {
		$class = isset( $answers['store'] ) ? Stores::get( (string) $answers['store'] ) : null;
		return $class ? $class::label() : __( 'not set', 'aluleth-funnels' );
	}

	/**
	 * Step 2: the page builder of new pages.
	 *
	 * @param array $answers Answers.
	 * @return string
	 */
	public static function builder( array $answers ) {
		$want = self::default_builder();
		$html = '<p>' . esc_html__( 'New funnel pages and templates are made with it. You can change it for each funnel.', 'aluleth-funnels' ) . '</p><fieldset class="al-setup-options"><legend class="screen-reader-text">' . esc_html__( 'Page builder', 'aluleth-funnels' ) . '</legend>';
		$pro  = (bool) apply_filters( 'aluleth_funnels_pro_templates', false );
		foreach ( Library::builders() as $key => $b ) {
			if ( ! $b['active'] || ! isset( Funnels::builders()[ $key ] ) ) {
				continue;
			}
			$locked = 'free' !== $b['tier'] && ! $pro;
			$html  .= '<label class="al-setup-option' . ( $locked ? ' is-off' : '' ) . '"><input type="radio" name="builder" value="' . esc_attr( $key ) . '"' . checked( $want, $key, false ) . ( $locked ? ' disabled' : '' ) . '><span><b>' . esc_html( $b['label'] ) . '</b>' . ( $locked ? ' <span class="al-pro">PRO</span>' : '' ) . '<small>' . esc_html( 'block' === $key ? __( 'Built into WordPress', 'aluleth-funnels' ) : __( 'Found on this site', 'aluleth-funnels' ) ) . '</small></span></label>';
		}
		return $html . '</fieldset>';
	}

	/**
	 * Saves step 2.
	 *
	 * @param array $posted  Posted values.
	 * @param array $answers Answers so far.
	 * @return array|\WP_Error
	 */
	public static function save_builder( array $posted, array $answers ) {
		$want = isset( $posted['builder'] ) ? sanitize_key( $posted['builder'] ) : '';
		if ( ! isset( self::usable_builders()[ $want ] ) ) {
			return new \WP_Error( 'alfn_builder', __( 'Choose one of the page builders shown.', 'aluleth-funnels' ) );
		}
		$answers['builder'] = $want;
		return $answers;
	}

	/**
	 * Summary of step 2.
	 *
	 * @param array $answers Answers.
	 * @return string
	 */
	public static function builder_summary( array $answers ) {
		$all = Library::builders();
		$key = self::default_builder();
		return isset( $all[ $key ] ) ? $all[ $key ]['label'] : $key;
	}

	/**
	 * Ways to start: key => label, text, whether it can be chosen.
	 *
	 * @return array<string, array{label: string, text: string, ok: bool, pro: bool}>
	 */
	private static function starts() {
		/** This filter is documented in includes/class-screen-import.php */
		$ai    = (bool) apply_filters( 'aluleth_funnels_ai_available', false );
		$woo   = function_exists( 'WC' );
		$found = Migrate::count();
		$names = array();
		foreach ( Migrate::scan() as $source ) {
			if ( $source['funnels'] ) {
				$names[] = $source['label'];
			}
		}
		return array(
			'import'   => array(
				/* translators: %s: plugin names, e.g. "CartFlows and WPFunnels". */
				'label' => $names ? sprintf( __( 'Bring my funnels from %s', 'aluleth-funnels' ), implode( ' · ', $names ) ) : __( 'Bring my funnels from another plugin', 'aluleth-funnels' ),
				'text'  => $found ? sprintf(
					/* translators: %d: number of funnels. */
					_n( '%d funnel found on this site · pages kept in their builder', '%d funnels found on this site · pages kept in their builder', $found, 'aluleth-funnels' ),
					$found
				) : __( 'No CartFlows, FunnelKit or WPFunnels funnel found on this site', 'aluleth-funnels' ),
				'ok'    => $found > 0,
				'pro'   => false,
			),
			'template' => array(
				'label' => __( 'Start from a template', 'aluleth-funnels' ),
				'text'  => __( 'Whole funnels: pages, checkout with its order bump, one-click offer, thank-you page', 'aluleth-funnels' ),
				'ok'    => true,
				'pro'   => false,
			),
			'ai'       => array(
				'label' => __( 'Describe it, AI drafts it', 'aluleth-funnels' ),
				'text'  => $woo ? __( 'WooCommerce stores: the funnel sells your WooCommerce products. Uses the AI provider connected in Settings › Connectors', 'aluleth-funnels' ) : __( 'Needs WooCommerce: AI funnels sell WooCommerce products. For FluentCart, Aluleth Commerce or a funnel without a store, start from a template', 'aluleth-funnels' ),
				'ok'    => $ai && $woo,
				'pro'   => ! $ai,
			),
			'blank'    => array(
				'label' => __( 'Blank funnel', 'aluleth-funnels' ),
				'text'  => __( 'A checkout and a thank-you page to start', 'aluleth-funnels' ),
				'ok'    => true,
				'pro'   => false,
			),
		);
	}

	/**
	 * Step 3: how to start.
	 *
	 * @param array $answers Answers.
	 * @return string
	 */
	public static function start( array $answers ) {
		$starts = self::starts();
		$want   = isset( $answers['start'] ) && ! empty( $starts[ $answers['start'] ]['ok'] ) ? (string) $answers['start'] : ( $starts['import']['ok'] ? 'import' : 'template' );
		$html   = '<fieldset class="al-setup-options"><legend class="screen-reader-text">' . esc_html__( 'How do you want to start?', 'aluleth-funnels' ) . '</legend>';
		foreach ( $starts as $key => $s ) {
			$html .= '<label class="al-setup-option' . ( $s['ok'] ? '' : ' is-off' ) . '"><input type="radio" name="start" value="' . esc_attr( $key ) . '"' . checked( $want, $key, false ) . ( $s['ok'] ? '' : ' disabled' ) . '><span><b>' . esc_html( $s['label'] ) . '</b>' . ( $s['pro'] && ! $s['ok'] ? ' <span class="al-pro">PRO</span>' : '' ) . '<small>' . esc_html( $s['text'] ) . '</small></span></label>';
		}
		return $html . '</fieldset><p class="al-help">' . esc_html__( 'Nothing is made yet: the last step takes you there.', 'aluleth-funnels' ) . '</p>';
	}

	/**
	 * Saves step 3.
	 *
	 * @param array $posted  Posted values.
	 * @param array $answers Answers so far.
	 * @return array|\WP_Error
	 */
	public static function save_start( array $posted, array $answers ) {
		$starts = self::starts();
		$want   = isset( $posted['start'] ) ? sanitize_key( $posted['start'] ) : '';
		if ( empty( $starts[ $want ]['ok'] ) ) {
			return new \WP_Error( 'alfn_start', __( 'Choose one of the ways to start.', 'aluleth-funnels' ) );
		}
		$answers['start'] = $want;
		return $answers;
	}

	/**
	 * Summary of step 3.
	 *
	 * @param array $answers Answers.
	 * @return string
	 */
	public static function start_summary( array $answers ) {
		$names = array(
			'import'   => __( 'Import', 'aluleth-funnels' ),
			'template' => __( 'A template', 'aluleth-funnels' ),
			'ai'       => __( 'With AI', 'aluleth-funnels' ),
			'blank'    => __( 'Blank', 'aluleth-funnels' ),
		);
		return isset( $answers['start'], $names[ $answers['start'] ] ) ? $names[ $answers['start'] ] : __( 'not chosen', 'aluleth-funnels' );
	}

	/**
	 * Step 4: what is left to set when you need it.
	 *
	 * @param array $answers Answers.
	 * @return string
	 */
	public static function touches( array $answers ) {
		$smtp = defined( 'ALULETH_SMTP_VERSION' );
		$rows = array(
			array(
				__( 'Store checkout', 'aluleth-funnels' ),
				__( 'Use a funnel checkout (with its order bump) for the whole shop. Off until you choose it.', 'aluleth-funnels' ),
				Admin::url( array( 'view' => 'settings' ) ),
			),
			array(
				__( 'Emails', 'aluleth-funnels' ),
				$smtp ? __( 'Funnel emails go out through Aluleth SMTP.', 'aluleth-funnels' ) : __( 'Funnel emails use WordPress mail. Aluleth SMTP (free) sends them through a real email service.', 'aluleth-funnels' ),
				'',
			),
			array(
				__( 'Tracking', 'aluleth-funnels' ),
				__( 'Meta, Google and TikTok pixels, with your consent tool. Off until you add them.', 'aluleth-funnels' ),
				Admin::url( array( 'view' => 'settings' ) ) . '#alfn-tracking',
			),
		);
		$html = '<ul class="al-setup-list">';
		foreach ( $rows as $row ) {
			$html .= '<li><span><b>' . esc_html( $row[0] ) . '</b><br><small class="al-help">' . esc_html( $row[1] ) . '</small></span>' . ( '' !== $row[2] ? '<a href="' . esc_url( $row[2] ) . '">' . esc_html__( 'Settings', 'aluleth-funnels' ) . '</a>' : '<span></span>' ) . '</li>';
		}
		$html .= '</ul>';
		$start = isset( $answers['start'] ) ? (string) $answers['start'] : '';
		$next  = array(
			'import'   => __( '“Finish” opens the import of your funnels.', 'aluleth-funnels' ),
			'template' => __( '“Finish” opens the template library.', 'aluleth-funnels' ),
			'ai'       => __( '“Finish” opens the AI funnel maker.', 'aluleth-funnels' ),
			'blank'    => __( '“Finish” makes a funnel with a checkout and a thank-you page, switched off.', 'aluleth-funnels' ),
		);
		return $html . '<p>' . esc_html( isset( $next[ $start ] ) ? $next[ $start ] : __( '“Finish” takes you to your funnels.', 'aluleth-funnels' ) ) . '</p>';
	}

	/**
	 * Where "Finish" goes.
	 *
	 * @param array $answers Answers.
	 * @return string
	 */
	public static function finish( array $answers ) {
		$start = isset( $answers['start'] ) ? (string) $answers['start'] : '';
		if ( 'import' === $start || 'ai' === $start ) {
			return Admin::url(
				array(
					'view' => 'new',
					'tab'  => $start,
				)
			);
		}
		if ( 'template' === $start ) {
			return Admin::url(
				array(
					'view'    => 'new',
					'builder' => self::default_builder(),
				)
			);
		}
		$made = (int) get_transient( 'alfn_setup_blank_' . get_current_user_id() );
		if ( 'blank' === $start && $made && Funnels::get( $made ) ) {
			return Admin::funnel_url( $made );
		}
		if ( 'blank' === $start && current_user_can( 'publish_pages' ) && Stores::active() ) {
			$store = isset( $answers['store'] ) && in_array( $answers['store'], Stores::active(), true ) ? (string) $answers['store'] : Stores::active()[0];
			$id    = Funnels::create( __( 'My first funnel', 'aluleth-funnels' ), $store, self::default_builder() );
			if ( $id ) {
				set_transient( 'alfn_setup_blank_' . get_current_user_id(), $id, HOUR_IN_SECONDS );
				Templates::build( $id, 'checkout' );
				return Admin::funnel_url( $id, array( 'done' => 'created' ) );
			}
		}
		return Admin::url();
	}
}
