<?php
/**
 * Starter funnels and the first content of each kind of step, for the block
 * editor and for Elementor (the same parts, our parts as shortcodes there).
 * Texts in [brackets] are there to be replaced; colours and fonts come from
 * the theme.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Templates.
 */
final class Templates {

	/**
	 * Starter funnels: what each one is for and its steps.
	 *
	 * @return array<string, array{label: string, help: string, steps: array<int, array{0: string, 1: string}>}>
	 */
	public static function goals() {
		return array(
			'product'  => array(
				'label' => __( 'Sell a product or a course', 'aluleth-funnels' ),
				'help'  => __( 'Sales page, checkout, thank-you page.', 'aluleth-funnels' ),
				'steps' => array(
					array( 'sales', __( 'Sales page', 'aluleth-funnels' ) ),
					array( 'checkout', __( 'Checkout', 'aluleth-funnels' ) ),
					array( 'thankyou', __( 'Thank you', 'aluleth-funnels' ) ),
				),
			),
			'leads'    => array(
				'label' => __( 'Get leads', 'aluleth-funnels' ),
				'help'  => __( 'Opt-in page for a free guide, then the page with the guide.', 'aluleth-funnels' ),
				'steps' => array(
					array( 'optin', __( 'Get the free guide', 'aluleth-funnels' ) ),
					array( 'sales', __( 'Your guide', 'aluleth-funnels' ) ),
				),
			),
			'tripwire' => array(
				'label' => __( 'Leads and a small first offer', 'aluleth-funnels' ),
				'help'  => __( 'Opt-in, a low-price offer, checkout, thank-you page.', 'aluleth-funnels' ),
				'steps' => array(
					array( 'optin', __( 'Get the free guide', 'aluleth-funnels' ) ),
					array( 'sales', __( 'Your guide and a small offer', 'aluleth-funnels' ) ),
					array( 'checkout', __( 'Checkout', 'aluleth-funnels' ) ),
					array( 'thankyou', __( 'Thank you', 'aluleth-funnels' ) ),
				),
			),
			'checkout' => array(
				'label' => __( 'A checkout for one product', 'aluleth-funnels' ),
				'help'  => __( 'A checkout page to link from anywhere, then thank you.', 'aluleth-funnels' ),
				'steps' => array(
					array( 'checkout', __( 'Checkout', 'aluleth-funnels' ) ),
					array( 'thankyou', __( 'Thank you', 'aluleth-funnels' ) ),
				),
			),
			'store'    => array(
				'label' => __( 'Your store checkout', 'aluleth-funnels' ),
				'help'  => __( 'A checkout for the shop cart (with an order bump), then thank you. Choose it in Settings.', 'aluleth-funnels' ),
				'steps' => array(
					array( 'checkout', __( 'Checkout', 'aluleth-funnels' ) ),
					array( 'thankyou', __( 'Thank you', 'aluleth-funnels' ) ),
				),
			),
			'blank'    => array(
				'label' => __( 'Start blank', 'aluleth-funnels' ),
				'help'  => __( 'No step yet: add them on the canvas.', 'aluleth-funnels' ),
				'steps' => array(),
			),
		);
	}

	/**
	 * Makes the steps of a starter funnel.
	 *
	 * @param int    $funnel_id Funnel id.
	 * @param string $goal      Goal key.
	 * @return int Steps made.
	 */
	public static function build( $funnel_id, $goal ) {
		$goals = self::goals();
		$goal  = isset( $goals[ $goal ] ) ? $goal : 'blank';
		$made  = 0;
		$after = 0;
		foreach ( $goals[ $goal ]['steps'] as $pair ) {
			$id = Funnels::add_step( $funnel_id, $pair[0], $pair[1], $after );
			if ( ! is_wp_error( $id ) ) {
				$after = (int) $id;
				++$made;
			}
		}
		return $made;
	}

	/**
	 * The first content of a step, as neutral parts (the same for every builder).
	 *
	 * @param string $type Step type.
	 * @return array[] Parts: [heading, text, level], [text, text], [list, items, ordered], [part, name], [faq, question, answer].
	 */
	public static function parts( $type ) {
		switch ( Funnels::kind( $type ) ) {
			case 'optin':
				return array(
					array( 'heading', __( 'Get [your free guide]', 'aluleth-funnels' ), 1 ),
					array( 'text', __( '[One sentence on what the guide helps with, and for whom.]', 'aluleth-funnels' ) ),
					array( 'list', array( __( '[What they learn first]', 'aluleth-funnels' ), __( '[A quick win they can try today]', 'aluleth-funnels' ), __( '[The mistake most people make]', 'aluleth-funnels' ) ), false ),
					array( 'part', 'optin' ),
					array( 'text', __( 'No spam. One click to unsubscribe.', 'aluleth-funnels' ) ),
				);
			case 'checkout':
				return array(
					array( 'heading', __( 'Complete your order', 'aluleth-funnels' ), 1 ),
					array( 'text', __( '[Remind them what they get, in one sentence.]', 'aluleth-funnels' ) ),
					array( 'part', 'checkout' ),
					array( 'text', __( 'Secure payment. [Your refund promise, e.g. 30 days.]', 'aluleth-funnels' ) ),
				);
			case 'upsell':
				return array(
					array( 'heading', __( 'Wait – one more thing for your order', 'aluleth-funnels' ), 1 ),
					array( 'text', __( '[What this adds to what they just bought, in one sentence.]', 'aluleth-funnels' ) ),
					array( 'list', array( __( '[What they get]', 'aluleth-funnels' ), __( '[Why it helps right now]', 'aluleth-funnels' ), __( '[Why the price is lower only here]', 'aluleth-funnels' ) ), false ),
					array( 'part', 'upsell' ),
				);
			case 'thankyou':
				return array(
					array( 'heading', __( 'Thank you!', 'aluleth-funnels' ), 1 ),
					array( 'part', 'order' ),
					array( 'heading', __( 'What happens next', 'aluleth-funnels' ), 2 ),
					array( 'list', array( __( '[Where to find what they bought]', 'aluleth-funnels' ), __( '[When it ships or starts]', 'aluleth-funnels' ), __( '[How to reach you with a question]', 'aluleth-funnels' ) ), true ),
				);
			case 'sales':
			default:
				return array(
					array( 'heading', __( '[Your offer in one clear sentence]', 'aluleth-funnels' ), 1 ),
					array( 'text', __( '[Who it is for and what changes for them.]', 'aluleth-funnels' ) ),
					array( 'list', array( __( '[First benefit]', 'aluleth-funnels' ), __( '[Second benefit]', 'aluleth-funnels' ), __( '[Third benefit]', 'aluleth-funnels' ) ), false ),
					array( 'part', 'next' ),
					array( 'heading', __( 'Questions', 'aluleth-funnels' ), 2 ),
					array( 'faq', __( '[A question people ask]', 'aluleth-funnels' ), __( '[Your answer.]', 'aluleth-funnels' ) ),
					array( 'part', 'next' ),
				);
		}
	}

	/**
	 * First content of a step in the block editor.
	 *
	 * @param string     $type  Step type.
	 * @param string     $store Store key.
	 * @param array|null $parts Neutral parts (null: the type's starter parts).
	 * @return string Block markup.
	 */
	public static function starter( $type, $store = 'woocommerce', $parts = null ) {
		if ( ! Funnels::has_page(
			array(
				'id'   => 0,
				'type' => (string) $type,
			)
		) ) {
			return ''; // A step without a page (a condition) has no content.
		}
		$html = '';
		foreach ( is_array( $parts ) ? $parts : self::parts( $type ) as $part ) {
			switch ( $part[0] ) {
				case 'heading':
					$attrs = 2 === $part[2] ? '' : ' ' . wp_json_encode( array( 'level' => $part[2] ) );
					$html .= '<!-- wp:heading' . $attrs . ' --><h' . $part[2] . ' class="wp-block-heading">' . esc_html( $part[1] ) . '</h' . $part[2] . '><!-- /wp:heading -->';
					break;
				case 'text':
					$html .= '<!-- wp:paragraph --><p>' . esc_html( $part[1] ) . '</p><!-- /wp:paragraph -->';
					break;
				case 'list':
					$tag   = $part[2] ? 'ol' : 'ul';
					$html .= '<!-- wp:list' . ( $part[2] ? ' {"ordered":true}' : '' ) . ' --><' . $tag . ' class="wp-block-list">';
					foreach ( $part[1] as $item ) {
						$html .= '<!-- wp:list-item --><li>' . esc_html( $item ) . '</li><!-- /wp:list-item -->';
					}
					$html .= '</' . $tag . '><!-- /wp:list -->';
					break;
				case 'faq':
					$html .= '<!-- wp:details --><details class="wp-block-details"><summary>' . esc_html( $part[1] ) . '</summary><!-- wp:paragraph --><p>' . esc_html( $part[2] ) . '</p><!-- /wp:paragraph --></details><!-- /wp:details -->';
					break;
				case 'part':
					$html .= '<!-- wp:aluleth-funnels/' . $part[1] . ' /-->';
					break;
			}
		}
		return '<!-- wp:group {"layout":{"type":"constrained","contentSize":"720px"}} --><div class="wp-block-group">' . $html . '</div><!-- /wp:group -->';
	}

	/**
	 * Shortcode of one of our parts (for Elementor and other builders).
	 *
	 * @param string $name next, optin, checkout, order, upsell.
	 * @return string
	 */
	public static function shortcode( $name ) {
		$codes = array(
			'next'     => '[aluleth_funnel_next]',
			'optin'    => '[aluleth_funnel_optin]',
			'checkout' => '[aluleth_funnel_checkout]',
			'order'    => '[aluleth_funnel_order]',
			'upsell'   => '[aluleth_funnel_upsell]',
		);
		return isset( $codes[ $name ] ) ? $codes[ $name ] : '';
	}

	/**
	 * First content of a step for Elementor (its page data).
	 *
	 * @param string     $type  Step type.
	 * @param array|null $parts Neutral parts (null: the type's starter parts).
	 * @return array Elementor elements.
	 */
	public static function elementor( $type, $parts = null ) {
		$widgets = array();
		$id      = static function () {
			return substr( md5( wp_generate_uuid4() ), 0, 7 );
		};
		foreach ( is_array( $parts ) ? $parts : self::parts( $type ) as $part ) {
			switch ( $part[0] ) {
				case 'heading':
					$widget = array(
						'widgetType' => 'heading',
						'settings'   => array(
							'title'       => $part[1],
							'header_size' => 'h' . $part[2],
						),
					);
					break;
				case 'text':
					$widget = array(
						'widgetType' => 'text-editor',
						'settings'   => array( 'editor' => '<p>' . esc_html( $part[1] ) . '</p>' ),
					);
					break;
				case 'list':
					$tag   = $part[2] ? 'ol' : 'ul';
					$items = '';
					foreach ( $part[1] as $item ) {
						$items .= '<li>' . esc_html( $item ) . '</li>';
					}
					$widget = array(
						'widgetType' => 'text-editor',
						'settings'   => array( 'editor' => '<' . $tag . '>' . $items . '</' . $tag . '>' ),
					);
					break;
				case 'faq':
					$widget = array(
						'widgetType' => 'toggle',
						'settings'   => array(
							'tabs' => array(
								array(
									'_id'         => $id(),
									'tab_title'   => $part[1],
									'tab_content' => '<p>' . esc_html( $part[2] ) . '</p>',
								),
							),
						),
					);
					break;
				default:
					$widget = array(
						'widgetType' => 'shortcode',
						'settings'   => array( 'shortcode' => self::shortcode( $part[1] ) ),
					);
			}
			$widgets[] = array_merge(
				array(
					'id'       => $id(),
					'elType'   => 'widget',
					'elements' => array(),
				),
				$widget
			);
		}
		if ( ! self::elementor_containers() ) {
			// Sites without Elementor's flexbox containers: a section with one column.
			return array(
				array(
					'id'       => $id(),
					'elType'   => 'section',
					'settings' => array(
						'content_width' => array(
							'unit' => 'px',
							'size' => 720,
						),
					),
					'elements' => array(
						array(
							'id'       => $id(),
							'elType'   => 'column',
							'settings' => array( '_column_size' => 100 ),
							'elements' => $widgets,
							'isInner'  => false,
						),
					),
					'isInner'  => false,
				),
			);
		}
		return array(
			array(
				'id'       => $id(),
				'elType'   => 'container',
				'settings' => array(
					'content_width' => 'boxed',
					'boxed_width'   => array(
						'unit'  => 'px',
						'size'  => 720,
						'sizes' => array(),
					),
					'flex_gap'      => array(
						'unit'   => 'px',
						'size'   => 16,
						'column' => '16',
						'row'    => '16',
					),
				),
				'elements' => $widgets,
				'isInner'  => false,
			),
		);
	}

	/**
	 * Whether Elementor's flexbox containers are on (the default since Elementor 3.16).
	 *
	 * @return bool
	 */
	public static function elementor_containers() {
		if ( ! class_exists( '\\Elementor\\Plugin' ) || empty( \Elementor\Plugin::$instance ) || empty( \Elementor\Plugin::$instance->experiments ) ) {
			return true;
		}
		return (bool) \Elementor\Plugin::$instance->experiments->is_feature_active( 'container' );
	}

	/**
	 * Makes a step page an Elementor page with the starter content.
	 *
	 * @param int        $step_id Step id.
	 * @param string     $type    Step type.
	 * @param array|null $parts   Neutral parts (null: the type's starter parts).
	 * @return void
	 */
	public static function to_elementor( $step_id, $type, $parts = null ) {
		update_post_meta( (int) $step_id, '_aluleth_step_builder', 'elementor' );
		update_post_meta( (int) $step_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( (int) $step_id, '_elementor_template_type', 'wp-page' );
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			update_post_meta( (int) $step_id, '_elementor_version', ELEMENTOR_VERSION );
		}
		update_post_meta( (int) $step_id, '_elementor_data', wp_slash( (string) wp_json_encode( self::elementor( $type, $parts ) ) ) );
	}
}
