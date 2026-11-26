<?php
/**
 * Blocks (and the same as shortcodes for other builders) used in step pages:
 * "Next step" button, opt-in form, the store's checkout, order details.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks.
 */
final class Blocks {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ) );
		add_action( 'enqueue_block_assets', array( __CLASS__, 'editor_look' ) );
	}

	/**
	 * Block editor of a step page: the template styles (badges, image places, questions).
	 *
	 * @return void
	 */
	public static function editor_look() {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && Types::STEP === $screen->post_type ) {
			wp_enqueue_style( 'aluleth-funnels-look' );
		}
	}

	/**
	 * Default consent text of the opt-in form.
	 *
	 * @return string
	 */
	public static function default_consent() {
		return __( 'Yes, send me tips and offers by email. I can unsubscribe at any time.', 'aluleth-funnels' );
	}

	/**
	 * Block category "Aluleth Funnels".
	 *
	 * @param array $categories Categories.
	 * @return array
	 */
	public static function category( $categories ) {
		$categories[] = array(
			'slug'  => 'aluleth-funnels',
			'title' => __( 'Aluleth Funnels', 'aluleth-funnels' ),
		);
		return $categories;
	}

	/**
	 * Registers the blocks and shortcodes.
	 *
	 * @return void
	 */
	public static function register() {
		wp_register_script( 'aluleth-funnels-blocks', plugins_url( 'assets/blocks.js', ALULETH_FUNNELS_FILE ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ), ALULETH_FUNNELS_VERSION, true );
		wp_set_script_translations( 'aluleth-funnels-blocks', 'aluleth-funnels', ALULETH_FUNNELS_DIR . '/languages' );
		wp_register_style( 'aluleth-funnels', plugins_url( 'assets/front.css', ALULETH_FUNNELS_FILE ), array(), ALULETH_FUNNELS_VERSION );
		wp_register_style( 'aluleth-funnels-look', plugins_url( 'assets/look.css', ALULETH_FUNNELS_FILE ), array(), ALULETH_FUNNELS_VERSION );
		// Lists with ticks, used by the templates (and offered for any list).
		register_block_style(
			'core/list',
			array(
				'name'         => 'alfn-check',
				'label'        => __( 'Ticks', 'aluleth-funnels' ),
				// Only these few rules, on the pages that use the style.
				'inline_style' => '.is-style-alfn-check{list-style:none;padding-left:0!important}.is-style-alfn-check>li{position:relative;padding-left:2em;margin:.6em 0}.is-style-alfn-check>li::before{content:"";position:absolute;left:0;top:.18em;width:1.35em;height:1.35em;border-radius:50%;background:currentColor;opacity:.13}.is-style-alfn-check>li::after{content:"";position:absolute;left:.5em;top:.4em;width:.36em;height:.7em;border:solid currentColor;border-width:0 .15em .15em 0;transform:rotate(45deg)}',
			)
		);
		$common = array(
			'editor_script' => 'aluleth-funnels-blocks',
			'style'         => 'aluleth-funnels',
			'category'      => 'aluleth-funnels',
			'uses_context'  => array( 'postId' ),
		);
		register_block_type(
			'aluleth-funnels/next',
			array_merge(
				$common,
				array(
					'attributes'      => array(
						'label' => array(
							'type'    => 'string',
							'default' => '',
						),
						'note'  => array(
							'type'    => 'string',
							'default' => '',
						),
					),
					'render_callback' => array( __CLASS__, 'render_next' ),
				)
			)
		);
		register_block_type(
			'aluleth-funnels/optin',
			array_merge(
				$common,
				array(
					'attributes'      => array(
						'button'     => array(
							'type'    => 'string',
							'default' => '',
						),
						'askName'    => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'askConsent' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'consent'    => array(
							'type'    => 'string',
							'default' => '',
						),
						'tag'        => array(
							'type'    => 'string',
							'default' => '',
						),
						'question'   => array(
							'type'    => 'string',
							'default' => '',
						),
						'choices'    => array(
							'type'    => 'string',
							'default' => '',
						),
					),
					'render_callback' => array( __CLASS__, 'render_optin' ),
				)
			)
		);
		register_block_type(
			'aluleth-funnels/checkout',
			array_merge(
				$common,
				array(
					'attributes'      => array(),
					'render_callback' => array( __CLASS__, 'render_checkout' ),
				)
			)
		);
		register_block_type(
			'aluleth-funnels/order',
			array_merge(
				$common,
				array(
					'attributes'      => array(
						'heading' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
					'render_callback' => array( __CLASS__, 'render_order' ),
				)
			)
		);
		register_block_type(
			'aluleth-funnels/calendar',
			array_merge(
				$common,
				array(
					'attributes'      => array(
						'title'    => array(
							'type'    => 'string',
							'default' => '',
						),
						'start'    => array(
							'type'    => 'string',
							'default' => '',
						),
						'duration' => array(
							'type'    => 'number',
							'default' => 60,
						),
						'location' => array(
							'type'    => 'string',
							'default' => '',
						),
						'details'  => array(
							'type'    => 'string',
							'default' => '',
						),
					),
					'render_callback' => array( __CLASS__, 'render_calendar' ),
				)
			)
		);
		register_block_type(
			'aluleth-funnels/upsell',
			array_merge(
				$common,
				array(
					'attributes'      => array(
						'yes'  => array(
							'type'    => 'string',
							'default' => '',
						),
						'no'   => array(
							'type'    => 'string',
							'default' => '',
						),
						'note' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
					'render_callback' => array( __CLASS__, 'render_offer' ),
				)
			)
		);
		add_shortcode( 'aluleth_funnel_upsell', array( __CLASS__, 'shortcode_offer' ) );
		add_shortcode( 'aluleth_funnel_next', array( __CLASS__, 'shortcode_next' ) );
		add_shortcode( 'aluleth_funnel_optin', array( __CLASS__, 'shortcode_optin' ) );
		add_shortcode( 'aluleth_funnel_checkout', array( __CLASS__, 'render_checkout' ) );
		add_shortcode( 'aluleth_funnel_order', array( __CLASS__, 'shortcode_order' ) );
		add_shortcode( 'aluleth_funnel_calendar', array( __CLASS__, 'shortcode_calendar' ) );
	}

	/**
	 * Whether this is the block editor asking for a preview.
	 *
	 * @return bool
	 */
	private static function in_editor() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Step a block is in.
	 *
	 * @param \WP_Block|null $block Block.
	 * @return array|null
	 */
	private static function step_of( $block = null ) {
		$step = Front::step();
		if ( $step ) {
			return $step;
		}
		$id = $block instanceof \WP_Block && isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
		return $id ? Funnels::step( $id ) : null;
	}

	/**
	 * Note shown only to editors.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function editor_note( $text ) {
		if ( ! self::in_editor() && ! ( is_user_logged_in() && current_user_can( 'edit_pages' ) ) ) {
			return '';
		}
		return '<p class="alfn-editor-note">' . esc_html( $text ) . '</p>';
	}

	/**
	 * "Next step" button.
	 *
	 * @param array          $attrs   label, note.
	 * @param string         $content Inner content.
	 * @param \WP_Block|null $block   Block.
	 * @return string
	 */
	public static function render_next( $attrs, $content = '', $block = null ) {
		$attrs = is_array( $attrs ) ? $attrs : array();
		$step  = self::step_of( $block );
		$next  = $step ? Funnels::next( $step['id'] ) : 0;
		$label = isset( $attrs['label'] ) && '' !== trim( (string) $attrs['label'] ) ? (string) $attrs['label'] : __( 'Yes, I want it', 'aluleth-funnels' );
		if ( ! $next && ! self::in_editor() ) {
			return self::editor_note( __( 'Join this step to a next step on the funnel canvas: the button shows up then.', 'aluleth-funnels' ) );
		}
		$html  = '<div class="alfn-next-wrap wp-block-buttons is-content-justification-center is-layout-flex"><div class="wp-block-button">';
		$html .= '<a class="wp-block-button__link wp-element-button alfn-next no-prefetch" href="' . esc_url( $next ? Funnels::url( $next ) : '#' ) . '">' . esc_html( $label ) . '</a>';
		$html .= '</div></div>';
		if ( isset( $attrs['note'] ) && '' !== trim( (string) $attrs['note'] ) ) {
			$html .= '<p class="alfn-next-note">' . esc_html( (string) $attrs['note'] ) . '</p>';
		}
		return $html;
	}

	/**
	 * Shortcode [aluleth_funnel_next label="…"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_next( $atts ) {
		$atts = shortcode_atts(
			array(
				'label' => '',
				'note'  => '',
			),
			$atts,
			'aluleth_funnel_next'
		);
		return self::render_next( $atts );
	}

	/**
	 * Opt-in form.
	 *
	 * @param array          $attrs   button, askName, askConsent, consent, tag, question, choices.
	 * @param string         $content Inner content.
	 * @param \WP_Block|null $block   Block.
	 * @return string
	 */
	public static function render_optin( $attrs, $content = '', $block = null ) {
		$attrs   = is_array( $attrs ) ? $attrs : array();
		$step    = self::step_of( $block );
		$button  = isset( $attrs['button'] ) && '' !== trim( (string) $attrs['button'] ) ? (string) $attrs['button'] : __( 'Send it to me', 'aluleth-funnels' );
		$name    = ! isset( $attrs['askName'] ) || (bool) $attrs['askName'];
		$ask     = ! isset( $attrs['askConsent'] ) || (bool) $attrs['askConsent'];
		$consent = isset( $attrs['consent'] ) && '' !== trim( (string) $attrs['consent'] ) ? (string) $attrs['consent'] : self::default_consent();
		if ( ! $step ) {
			return self::editor_note( __( 'The opt-in form works on funnel steps only.', 'aluleth-funnels' ) );
		}
		$uid      = 'alfn-' . $step['id'];
		$question = self::question( isset( $attrs['question'] ) ? (string) $attrs['question'] : '', isset( $attrs['choices'] ) ? (string) $attrs['choices'] : '' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- messages only.
		$error = isset( $_GET['alfn_error'] ) ? sanitize_key( wp_unslash( $_GET['alfn_error'] ) ) : '';
		$done  = ! empty( $_GET['alfn_done'] );
		// phpcs:enable
		$errors = array(
			'email'   => __( 'Please check your email address.', 'aluleth-funnels' ),
			'limit'   => __( 'Too many tries from your connection. Please try again in a few minutes.', 'aluleth-funnels' ),
			'expired' => __( 'This page was open for a long time. Please send the form again.', 'aluleth-funnels' ),
			'answer'  => __( 'Please choose an answer.', 'aluleth-funnels' ),
		);
		$html   = '<div class="alfn-optin" id="alfn-optin">';
		if ( $done ) {
			$html .= '<p class="alfn-optin-done" role="status">' . esc_html__( 'Thank you! Check your inbox.', 'aluleth-funnels' ) . '</p></div>';
			return $html;
		}
		$invalid = isset( $errors[ $error ] );
		if ( $invalid ) {
			$html .= '<p class="alfn-optin-error" id="' . esc_attr( $uid ) . '-error" role="alert">' . esc_html( $errors[ $error ] ) . '</p>';
		}
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="alfn-optin-form">';
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- signed settings of the form, read back in Front::optin().
		$cfg   = base64_encode(
			(string) wp_json_encode(
				array(
					'consent'  => $consent,
					'ask'      => $ask,
					'tag'      => isset( $attrs['tag'] ) ? (string) $attrs['tag'] : '',
					'question' => $question['label'],
					'choices'  => $question['choices'],
				)
			)
		);
		$html .= '<input type="hidden" name="action" value="aluleth_funnels_optin"><input type="hidden" name="alfn_step" value="' . esc_attr( (string) $step['id'] ) . '">';
		$html .= '<input type="hidden" name="alfn_cfg" value="' . esc_attr( $cfg ) . '"><input type="hidden" name="alfn_sig" value="' . esc_attr( Front::sign( $cfg, $step['id'] ) ) . '">';
		$html .= wp_nonce_field( 'aluleth_funnels_optin', '_wpnonce', false, false );
		$html .= '<div class="alfn-hp" aria-hidden="true"><label for="' . esc_attr( $uid ) . '-hp">' . esc_html__( 'Leave this empty', 'aluleth-funnels' ) . '</label><input type="text" id="' . esc_attr( $uid ) . '-hp" name="alfn_hp" tabindex="-1" autocomplete="off"></div>';
		if ( $name ) {
			$html .= '<p class="alfn-field"><label for="' . esc_attr( $uid ) . '-name">' . esc_html__( 'First name', 'aluleth-funnels' ) . '</label><input type="text" id="' . esc_attr( $uid ) . '-name" name="alfn_name" autocomplete="given-name" maxlength="100"></p>';
		}
		$html .= '<p class="alfn-field"><label for="' . esc_attr( $uid ) . '-email">' . esc_html__( 'Email', 'aluleth-funnels' ) . '</label><input type="email" id="' . esc_attr( $uid ) . '-email" name="alfn_email" autocomplete="email" required maxlength="190"' . ( $invalid ? ' aria-invalid="true" aria-describedby="' . esc_attr( $uid ) . '-error"' : '' ) . '></p>';
		if ( $question['choices'] ) {
			$html .= '<fieldset class="alfn-question"><legend>' . esc_html( $question['label'] ) . '</legend>';
			foreach ( $question['choices'] as $i => $choice ) {
				$html .= '<label class="alfn-choice"><input type="radio" name="alfn_answer" value="' . esc_attr( (string) $i ) . '" required> ' . esc_html( $choice ) . '</label>';
			}
			$html .= '</fieldset>';
		}
		if ( $ask ) {
			$html .= '<p class="alfn-consent"><label><input type="checkbox" name="alfn_consent" value="1"> ' . esc_html( $consent ) . '</label></p>';
		}
		$html .= '<div class="wp-block-button"><button type="submit" class="wp-block-button__link wp-element-button alfn-optin-button">' . esc_html( $button ) . '</button></div>';
		$html .= '</form></div>';
		return $html;
	}

	/**
	 * The opt-in question and its answers (2 to 6), or none.
	 *
	 * @param string $label   Question.
	 * @param string $choices Answers, one per line (or separated by |).
	 * @return array{label: string, choices: string[]}
	 */
	public static function question( $label, $choices ) {
		$label = trim( sanitize_text_field( $label ) );
		$list  = array();
		foreach ( preg_split( '/[\r\n|]+/', (string) $choices ) as $choice ) {
			$choice = trim( sanitize_text_field( $choice ) );
			if ( '' !== $choice && ! in_array( $choice, $list, true ) ) {
				$list[] = function_exists( 'mb_substr' ) ? mb_substr( $choice, 0, 80 ) : substr( $choice, 0, 80 );
			}
		}
		$list = array_slice( $list, 0, 6 );
		if ( '' === $label || count( $list ) < 2 ) {
			return array(
				'label'   => '',
				'choices' => array(),
			);
		}
		return array(
			'label'   => function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 160 ) : substr( $label, 0, 160 ),
			'choices' => $list,
		);
	}

	/**
	 * Shortcode [aluleth_funnel_optin button="…" name="yes" consent="yes" question="…" choices="A|B"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_optin( $atts ) {
		$atts = shortcode_atts(
			array(
				'button'       => '',
				'name'         => 'yes',
				'consent'      => 'yes',
				'consent_text' => '',
				'tag'          => '',
				'question'     => '',
				'choices'      => '',
			),
			$atts,
			'aluleth_funnel_optin'
		);
		return self::render_optin(
			array(
				'button'     => $atts['button'],
				'askName'    => 'no' !== $atts['name'],
				'askConsent' => 'no' !== $atts['consent'],
				'consent'    => $atts['consent_text'],
				'tag'        => $atts['tag'],
				'question'   => $atts['question'],
				'choices'    => $atts['choices'],
			)
		);
	}

	/**
	 * The store's checkout (on a checkout step).
	 *
	 * @param array          $attrs   Attributes.
	 * @param string         $content Inner content.
	 * @param \WP_Block|null $block   Block.
	 * @return string
	 */
	public static function render_checkout( $attrs = array(), $content = '', $block = null ) {
		if ( self::in_editor() ) {
			return '<div class="alfn-placeholder">' . esc_html__( 'The store checkout of this step shows here: contact, address, payment, order summary and the pay button.', 'aluleth-funnels' ) . '</div>';
		}
		$step = Front::step();
		if ( ! $step || 'checkout' !== $step['type'] ) {
			return self::editor_note( __( 'The checkout block works on checkout steps only.', 'aluleth-funnels' ) );
		}
		$store = Stores::get( Front::store() );
		if ( ! $store::active() ) {
			return self::editor_note( __( 'The store of this funnel is not active.', 'aluleth-funnels' ) );
		}
		if ( ! $step['products'] && ! Checkout::is_store_step( $step ) ) {
			return self::editor_note( __( 'Choose the product of this checkout on the funnel canvas.', 'aluleth-funnels' ) ) . '<p class="alfn-empty">' . esc_html__( 'This offer can not be bought at the moment.', 'aluleth-funnels' ) . '</p>';
		}
		return '<div class="alfn-checkout-wrap">' . Kses::store( $store::checkout_html() ) . '</div>';
	}

	/**
	 * Order details (on a thank-you step).
	 *
	 * @param array          $attrs   heading.
	 * @param string         $content Inner content.
	 * @param \WP_Block|null $block   Block.
	 * @return string
	 */
	public static function render_order( $attrs = array(), $content = '', $block = null ) {
		$attrs = is_array( $attrs ) ? $attrs : array();
		$step  = self::step_of( $block );
		$view  = null;
		if ( self::in_editor() ) {
			$view = array(
				'number'     => '1024',
				'items'      => array(
					array(
						'name'  => __( 'Your product', 'aluleth-funnels' ),
						'qty'   => 1,
						'total' => '49.00',
					),
				),
				'total'      => '49.00',
				'email'      => 'name@example.com',
				'first_name' => __( 'Alex', 'aluleth-funnels' ),
				'status'     => __( 'Paid', 'aluleth-funnels' ),
				'extra'      => '',
			);
		} elseif ( $step ) {
			$funnel = Funnels::get( $step['funnel'] );
			$store  = Stores::get( $funnel ? $funnel['store'] : 'woocommerce' );
			$view   = $store::active() ? $store::order_view( $step ) : null;
		}
		if ( ! $view ) {
			return '<div class="alfn-order alfn-order--none"><p>' . esc_html__( 'Thank you! The details of your order are in the email we sent you.', 'aluleth-funnels' ) . '</p></div>';
		}
		$heading = isset( $attrs['heading'] ) && '' !== trim( (string) $attrs['heading'] ) ? (string) $attrs['heading'] : __( 'Your order', 'aluleth-funnels' );
		$html    = '<div class="alfn-order">';
		if ( '' !== $view['first_name'] ) {
			/* translators: %s: first name. */
			$html .= '<p class="alfn-order-hello">' . esc_html( sprintf( __( 'Thank you, %s!', 'aluleth-funnels' ), $view['first_name'] ) ) . '</p>';
		}
		/* translators: 1: order number, 2: status (Paid…). */
		$html .= '<h2 class="alfn-order-title">' . esc_html( $heading ) . '</h2><p class="alfn-order-meta">' . esc_html( sprintf( __( 'Order %1$s · %2$s', 'aluleth-funnels' ), $view['number'], $view['status'] ) ) . '</p>';
		$html .= '<table class="alfn-order-items"><tbody>';
		foreach ( $view['items'] as $item ) {
			$html .= '<tr><td>' . esc_html( $item['name'] ) . ( $item['qty'] > 1 ? ' × ' . esc_html( (string) $item['qty'] ) : '' ) . '</td><td class="alfn-num">' . esc_html( $item['total'] ) . '</td></tr>';
		}
		$html .= '</tbody><tfoot><tr><th scope="row">' . esc_html__( 'Total', 'aluleth-funnels' ) . '</th><td class="alfn-num">' . esc_html( $view['total'] ) . '</td></tr></tfoot></table>';
		foreach ( isset( $view['more'] ) ? $view['more'] : array() as $more ) {
			/* translators: 1: order number, 2: status (Paid…). */
			$html .= '<p class="alfn-order-meta alfn-order-meta--more">' . esc_html( sprintf( __( 'Added in one click: order %1$s · %2$s', 'aluleth-funnels' ), $more['number'], $more['status'] ) ) . '</p>';
			$html .= '<table class="alfn-order-items alfn-order-items--more"><tbody>';
			foreach ( $more['items'] as $item ) {
				$html .= '<tr><td>' . esc_html( $item['name'] ) . ( $item['qty'] > 1 ? ' × ' . esc_html( (string) $item['qty'] ) : '' ) . '</td><td class="alfn-num">' . esc_html( $item['total'] ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		$offer = isset( $_GET['alfn_offer'] ) ? sanitize_key( wp_unslash( $_GET['alfn_offer'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only message.
		if ( 'failed' === $offer ) {
			$html .= '<p class="alfn-order-failed" role="status">' . esc_html__( 'The extra offer could not be paid, so it was not added. Nothing more was charged.', 'aluleth-funnels' ) . '</p>';
		} elseif ( 'pending' === $offer ) {
			$html .= '<p class="alfn-order-pending" role="status">' . esc_html__( 'Your extra offer is waiting for the payment provider to confirm the payment. You get a receipt by email once it is confirmed.', 'aluleth-funnels' ) . '</p>';
		}
		if ( '' !== $view['email'] ) {
			/* translators: %s: email address. */
			$html .= '<p class="alfn-order-email">' . esc_html( sprintf( __( 'A receipt was sent to %s.', 'aluleth-funnels' ), $view['email'] ) ) . '</p>';
		}
		if ( '' !== $view['extra'] ) {
			// The store's own thank-you output (payment instructions, tracking), as on its own page.
			$html .= '<div class="alfn-order-extra">' . Kses::store( $view['extra'] ) . '</div>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Shortcode [aluleth_funnel_order heading="…"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_order( $atts ) {
		$atts = shortcode_atts( array( 'heading' => '' ), $atts, 'aluleth_funnel_order' );
		return self::render_order( $atts );
	}

	/**
	 * Buttons of a one-click offer: price, "yes" (charged at once) and "no thanks".
	 *
	 * @param array          $attrs   yes, no, note.
	 * @param string         $content Inner content.
	 * @param \WP_Block|null $block   Block.
	 * @return string
	 */
	public static function render_offer( $attrs = array(), $content = '', $block = null ) {
		$attrs  = is_array( $attrs ) ? $attrs : array();
		$step   = self::step_of( $block );
		$yes    = isset( $attrs['yes'] ) && '' !== trim( (string) $attrs['yes'] ) ? (string) $attrs['yes'] : __( 'Yes, add it to my order', 'aluleth-funnels' );
		$no     = isset( $attrs['no'] ) && '' !== trim( (string) $attrs['no'] ) ? (string) $attrs['no'] : __( 'No thanks', 'aluleth-funnels' );
		$note   = isset( $attrs['note'] ) ? trim( (string) $attrs['note'] ) : '';
		$editor = self::in_editor();
		if ( ! $editor && ! Upsell::is_offer( $step ) ) {
			return self::editor_note( __( 'This block works on a one-click upsell step.', 'aluleth-funnels' ) );
		}
		$view = $step && Upsell::is_offer( $step ) ? Upsell::view( $step ) : null;
		if ( ! $view && $editor ) {
			$view = array(
				'name'    => __( 'Your offer', 'aluleth-funnels' ),
				'regular' => '49.00',
				'price'   => '29.00',
				'method'  => 'PayPal',
			);
		}
		if ( ! $view ) {
			return self::editor_note( __( 'Choose the offered product on the funnel canvas: the buttons show up then.', 'aluleth-funnels' ) );
		}
		$paid = $editor ? null : Upsell::current();
		wp_enqueue_script( 'aluleth-funnels-offer-step', plugins_url( 'assets/offer-step.js', ALULETH_FUNNELS_FILE ), array(), ALULETH_FUNNELS_VERSION, true );
		$html  = '<div class="alfn-offer-box">';
		$html .= '<p class="alfn-offer-price">';
		if ( '' !== $view['regular'] ) {
			$html .= '<del><span class="screen-reader-text">' . esc_html__( 'Regular price:', 'aluleth-funnels' ) . ' </span>' . esc_html( $view['regular'] ) . '</del> ';
		}
		$html .= '<strong><span class="screen-reader-text">' . esc_html__( 'Your price:', 'aluleth-funnels' ) . ' </span>' . esc_html( $view['price'] ) . '</strong></p>';
		if ( ! empty( $view['total'] ) ) {
			$html .= '<p class="alfn-offer-total">' . esc_html( $view['total'] ) . '</p>';
		}
		if ( $paid ) {
			$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="alfn-offer-form" data-busy="' . esc_attr__( 'Adding it to your order…', 'aluleth-funnels' ) . '" data-leaving="' . esc_attr__( 'One moment…', 'aluleth-funnels' ) . '">';
			$html .= '<input type="hidden" name="action" value="aluleth_funnels_offer">';
			$html .= '<input type="hidden" name="alfn_step" value="' . esc_attr( (string) $step['id'] ) . '">';
			$html .= wp_nonce_field( 'aluleth_funnels_offer_' . $step['id'], '_alfn_nonce', false, false );
			$html .= '<input type="hidden" name="alfn_sig" value="' . esc_attr( Upsell::sign( $paid, $step['id'] ) ) . '">';
			foreach ( $paid['ref'] as $key => $value ) {
				$html .= '<input type="hidden" name="alfn_ref[' . esc_attr( (string) $key ) . ']" value="' . esc_attr( (string) $value ) . '">';
			}
		} else {
			$html .= '<div class="alfn-offer-form">';
		}
		/**
		 * Fields of the offer form, before its buttons (the store's: a withdrawal box for a download).
		 *
		 * @param string     $fields HTML.
		 * @param array|null $step   Offer step.
		 * @param array|null $paid   Order answered (null in previews).
		 */
		$html .= (string) apply_filters( 'aluleth_funnels_offer_fields', '', $step, $paid );
		$html .= '<div class="wp-block-buttons is-content-justification-center is-layout-flex"><div class="wp-block-button">';
		$html .= '<button type="' . ( $paid ? 'submit' : 'button' ) . '" name="alfn_answer" value="yes" class="wp-block-button__link wp-element-button alfn-offer-yes"' . ( $paid ? '' : ' disabled' ) . '>' . esc_html( $yes ) . '</button>';
		$html .= '</div></div>';
		$html .= '<p class="alfn-offer-pay">' . esc_html(
			'' !== $view['method']
				/* translators: %s: payment method (PayPal…). */
				? sprintf( __( 'One click: it is charged to %s, the payment method you just used. Nothing to fill in again.', 'aluleth-funnels' ), $view['method'] )
				: __( 'One click: it is charged to the payment method you just used. Nothing to fill in again.', 'aluleth-funnels' )
		) . '</p>';
		if ( '' !== $note ) {
			$html .= '<p class="alfn-offer-note">' . esc_html( $note ) . '</p>';
		}
		$html .= '<button type="' . ( $paid ? 'submit' : 'button' ) . '" name="alfn_answer" value="no" formnovalidate class="alfn-offer-no"' . ( $paid ? '' : ' disabled' ) . '>' . esc_html( $no ) . '</button>';
		$html .= '<p class="alfn-offer-status screen-reader-text" role="status" aria-live="polite"></p>';
		$html .= $paid ? '</form>' : '</div>';
		if ( ! $paid && ! $editor ) {
			$html .= self::editor_note( __( 'Preview: the buttons work for buyers who have just paid in this funnel.', 'aluleth-funnels' ) );
		}
		return $html . '</div>';
	}

	/**
	 * Shortcode [aluleth_funnel_upsell yes="…" no="…" note="…"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_offer( $atts ) {
		$atts = shortcode_atts(
			array(
				'yes'  => '',
				'no'   => '',
				'note' => '',
			),
			$atts,
			'aluleth_funnel_upsell'
		);
		return self::render_offer( $atts );
	}

	/**
	 * Escapes a text for a calendar file.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function ics_text( $text ) {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\;', '\\,', '\\n', '\\n' ), (string) $text );
	}

	/**
	 * "Add to calendar" for a webinar or a call (thank-you pages): Google
	 * Calendar link and a calendar file for Apple Calendar and Outlook.
	 *
	 * @param array $attrs title, start (site time, Y-m-d H:i), duration (minutes), location, details.
	 * @return string
	 */
	public static function render_calendar( $attrs = array() ) {
		$attrs    = is_array( $attrs ) ? $attrs : array();
		$title    = isset( $attrs['title'] ) ? trim( sanitize_text_field( (string) $attrs['title'] ) ) : '';
		$start    = isset( $attrs['start'] ) ? trim( str_replace( 'T', ' ', sanitize_text_field( (string) $attrs['start'] ) ) ) : '';
		$minutes  = isset( $attrs['duration'] ) ? max( 5, min( 1440, (int) $attrs['duration'] ) ) : 60;
		$location = isset( $attrs['location'] ) ? sanitize_text_field( (string) $attrs['location'] ) : '';
		$details  = isset( $attrs['details'] ) ? sanitize_textarea_field( (string) $attrs['details'] ) : '';
		$time     = '' !== $start ? date_create_immutable( $start, wp_timezone() ) : false;
		if ( '' === $title || ! $time ) {
			return self::editor_note( __( 'Add calendar: give the event a title and a start date and time in the block settings.', 'aluleth-funnels' ) );
		}
		$utc    = new \DateTimeZone( 'UTC' );
		$from   = $time->setTimezone( $utc );
		$to     = $from->modify( '+' . $minutes . ' minutes' );
		$dates  = $from->format( 'Ymd\THis\Z' ) . '/' . $to->format( 'Ymd\THis\Z' );
		$google = add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( $title ),
				'dates'    => $dates,
				'details'  => rawurlencode( $details ),
				'location' => rawurlencode( $location ),
			),
			'https://calendar.google.com/calendar/render'
		);
		$ics    = implode(
			"\r\n",
			array(
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//Aluleth Funnels//EN',
				'BEGIN:VEVENT',
				'UID:' . md5( $title . $dates . home_url() ) . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
				'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
				'DTSTART:' . $from->format( 'Ymd\THis\Z' ),
				'DTEND:' . $to->format( 'Ymd\THis\Z' ),
				'SUMMARY:' . self::ics_text( $title ),
				'DESCRIPTION:' . self::ics_text( $details ),
				'LOCATION:' . self::ics_text( $location ),
				'END:VEVENT',
				'END:VCALENDAR',
			)
		);
		$when   = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time->getTimestamp() );
		$html   = '<div class="alfn-calendar">';
		$html  .= '<p class="alfn-calendar-title">' . esc_html( $title ) . '</p>';
		$html  .= '<p class="alfn-calendar-when">' . esc_html( $when ) . ( '' !== $location ? ' · ' . esc_html( $location ) : '' ) . '</p>';
		$html  .= '<p class="alfn-calendar-links"><a class="wp-element-button" href="' . esc_url( $google ) . '" target="_blank" rel="noopener">' . esc_html__( 'Add to Google Calendar', 'aluleth-funnels' ) . '</a> ';
		$html  .= '<a class="alfn-calendar-ics" href="' . esc_attr( 'data:text/calendar;charset=utf-8,' . rawurlencode( $ics ) ) . '" download="' . esc_attr( sanitize_file_name( $title ) . '.ics' ) . '">' . esc_html__( 'Apple Calendar or Outlook (.ics)', 'aluleth-funnels' ) . '</a></p>';
		return $html . '</div>';
	}

	/**
	 * Shortcode [aluleth_funnel_calendar title="…" start="2026-11-05 18:00" duration="60" location="…" details="…"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode_calendar( $atts ) {
		$atts = shortcode_atts(
			array(
				'title'    => '',
				'start'    => '',
				'duration' => 60,
				'location' => '',
				'details'  => '',
			),
			$atts,
			'aluleth_funnel_calendar'
		);
		return self::render_calendar( $atts );
	}
}
