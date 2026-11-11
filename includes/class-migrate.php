<?php
/**
 * Import from other funnel plugins (CartFlows, FunnelKit, WPFunnels).
 *
 * Each source reads its own data straight from the database, so the other
 * plugin can be active or switched off, and gives back the same neutral
 * funnel. This class checks it (what changes, what can't come over) and
 * makes an Aluleth funnel from it: copies of the pages in the same builder
 * with their checkout, opt-in, next-step, offer and order parts swapped for
 * ours, the products, coupon, order bumps, one-click offers and routes. The
 * originals, the other plugin's settings, stats and orders are not touched.
 * Imported funnels start switched off.
 *
 * Neutral funnel: id, title, store (bool: the store checkout of the other
 * plugin), steps (ordered): ref, type (sales, optin, checkout, upsell,
 * downsell, thankyou), title, page (post id to copy, 0: our starter page),
 * layout (canvas, theme), products [[id, qty]], coupon, bumps [[product, mode,
 * value (percent or cents), headline, text, place, on]], offer [mode, value],
 * next (ref), no (ref), notes []; notes [] for the whole funnel.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Migrate.
 */
final class Migrate {

	/**
	 * Funnel meta: where an imported funnel comes from.
	 */
	const META = '_alfn_imported';

	/**
	 * Most funnels imported in one go.
	 */
	const MAX = 20;

	/**
	 * Sources: key => class.
	 *
	 * @return array<string, string>
	 */
	public static function sources() {
		return array(
			'cartflows' => Migrate_Cartflows::class,
			'funnelkit' => Migrate_Funnelkit::class,
			'wpfunnels' => Migrate_Wpfunnels::class,
		);
	}

	/**
	 * What is on this site: per source, its name, whether the plugin is on and its funnels.
	 *
	 * @return array<string, array{label: string, active: bool, funnels: array}>
	 */
	public static function scan() {
		static $seen = null;
		if ( null !== $seen ) {
			return $seen;
		}
		$out = array();
		foreach ( self::sources() as $key => $class ) {
			$out[ $key ] = array(
				'label'   => $class::label(),
				'active'  => $class::active(),
				'funnels' => $class::found(),
			);
		}
		$seen = $out;
		return $out;
	}

	/**
	 * Funnels found in every source.
	 *
	 * @return int
	 */
	public static function count() {
		$n = 0;
		foreach ( self::scan() as $source ) {
			$n += count( $source['funnels'] );
		}
		return $n;
	}

	/**
	 * A neutral funnel, or null.
	 *
	 * @param string $source Source key.
	 * @param int    $id     Funnel id in that source.
	 * @return array|null
	 */
	public static function read( $source, $id ) {
		$sources = self::sources();
		if ( ! isset( $sources[ $source ] ) ) {
			return null;
		}
		$class  = $sources[ $source ];
		$funnel = $class::read( (int) $id );
		if ( ! is_array( $funnel ) || empty( $funnel['steps'] ) ) {
			return null;
		}
		$funnel['source'] = $source;
		$funnel['label']  = $class::label();
		return $funnel;
	}

	/**
	 * Funnels of ours already made from a source funnel: "source:id" => our funnel id.
	 *
	 * @return array<string, int>
	 */
	public static function imported() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status <> 'trash'", self::META, Types::FUNNEL ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$data = maybe_unserialize( $row->meta_value );
			if ( is_array( $data ) && isset( $data['source'], $data['id'] ) ) {
				$out[ $data['source'] . ':' . (int) $data['id'] ] = (int) $row->post_id;
			}
		}
		return $out;
	}

	/**
	 * Our step type for a neutral one ('' when it can't be made here).
	 *
	 * @param string $type Neutral type.
	 * @return string
	 */
	public static function our_type( $type ) {
		$types = Funnels::types();
		if ( 'downsell' === $type && ! isset( $types['downsell'] ) ) {
			return isset( $types['upsell'] ) ? 'upsell' : '';
		}
		return isset( $types[ $type ] ) ? $type : '';
	}

	/**
	 * What will happen to each step, and what can't come over, without making anything.
	 *
	 * @param array $funnel Neutral funnel.
	 * @return array{steps: array, notes: string[]} Per step: ref, title, type, what, notes.
	 */
	public static function plan( array $funnel ) {
		$notes  = isset( $funnel['notes'] ) ? (array) $funnel['notes'] : array();
		$offers = 0;
		$steps  = array();
		$types  = Funnels::types();
		foreach ( $funnel['steps'] as $step ) {
			$type = self::our_type( $step['type'] );
			$row  = array(
				'ref'   => $step['ref'],
				'title' => $step['title'],
				'type'  => '' !== $type ? $types[ $type ]['label'] : $step['type'],
				'make'  => '' !== $type,
				'what'  => array(),
				'notes' => isset( $step['notes'] ) ? (array) $step['notes'] : array(),
			);
			if ( '' === $type ) {
				$row['notes'][] = __( 'This kind of step can’t be made here: the step before it leads to the step after it.', 'aluleth-funnels' );
			}
			if ( 'downsell' === $step['type'] && 'upsell' === $type ) {
				$row['notes'][] = __( 'A downsell becomes a one-click offer, shown to the buyers who said no to the offer before it.', 'aluleth-funnels' );
			}
			if ( in_array( $type, Upsell::types(), true ) ) {
				++$offers;
				if ( $offers > Upsell::limit() ) {
					$row['make']    = false;
					$row['notes'][] = sprintf( /* translators: %d: most one-click offers in a funnel. */ __( 'Not imported: a funnel has at most %d one-click offers. The step before it leads to the step after it.', 'aluleth-funnels' ), Upsell::limit() );
				}
			}
			$row['what'][] = $step['page'] ? __( 'a copy of its page', 'aluleth-funnels' ) : __( 'our starter page', 'aluleth-funnels' );
			if ( ! empty( $step['products'] ) ) {
				/* translators: %d: number of products. */
				$row['what'][] = sprintf( _n( '%d product', '%d products', count( $step['products'] ), 'aluleth-funnels' ), count( $step['products'] ) );
			}
			if ( '' !== (string) ( isset( $step['coupon'] ) ? $step['coupon'] : '' ) ) {
				/* translators: %s: coupon code. */
				$row['what'][] = sprintf( __( 'coupon “%s”', 'aluleth-funnels' ), $step['coupon'] );
			}
			$bumps = isset( $step['bumps'] ) ? count( $step['bumps'] ) : 0;
			if ( $bumps ) {
				/* translators: %d: number of order bumps. */
				$row['what'][] = sprintf( _n( '%d order bump', '%d order bumps', $bumps, 'aluleth-funnels' ), $bumps );
				if ( $bumps > Checkout::bump_limit() ) {
					/* translators: %d: order bumps used at once. */
					$row['notes'][] = sprintf( __( 'The order bumps after the first %d are imported switched off.', 'aluleth-funnels' ), Checkout::bump_limit() );
				}
			}
			if ( ! empty( $step['no'] ) && ! Upsell::routes_on() ) {
				$row['notes'][] = __( 'Its “no thanks” path becomes the same as “yes”.', 'aluleth-funnels' );
			}
			$steps[] = $row;
		}
		if ( ! empty( $funnel['store'] ) ) {
			$notes[] = __( 'This was the store checkout of the other plugin: it is imported as a normal funnel. Choose it in Funnels › Settings when you are ready.', 'aluleth-funnels' );
		}
		return array(
			'steps' => $steps,
			'notes' => $notes,
		);
	}

	/**
	 * Builder the funnel's pages are made with.
	 *
	 * @param array $funnel Neutral funnel.
	 * @return string
	 */
	private static function builder_of( array $funnel ) {
		$elementor = did_action( 'elementor/loaded' ) > 0 || defined( 'ELEMENTOR_VERSION' );
		foreach ( $funnel['steps'] as $step ) {
			if ( $step['page'] && $elementor && 'builder' === get_post_meta( (int) $step['page'], '_elementor_edit_mode', true ) ) {
				return 'elementor';
			}
		}
		return 'block';
	}

	/**
	 * Makes an Aluleth funnel from a neutral one.
	 *
	 * @param array $funnel Neutral funnel (from read()).
	 * @return array{id: int, steps: int, plan: array}|\WP_Error
	 */
	public static function import( array $funnel ) {
		$plan    = self::plan( $funnel );
		$builder = self::builder_of( $funnel );
		$id      = Funnels::create( $funnel['title'], 'woocommerce', $builder );
		if ( ! $id ) {
			return new \WP_Error( 'alfn_create', __( 'The funnel could not be made.', 'aluleth-funnels' ) );
		}
		// Marked at once: a funnel stopped half-way is still known as imported.
		update_post_meta(
			$id,
			self::META,
			array(
				'source' => (string) $funnel['source'],
				'id'     => (int) $funnel['id'],
				'at'     => time(),
			)
		);
		$make = array();
		foreach ( $plan['steps'] as $i => $row ) {
			$make[ (string) $row['ref'] ] = $row['make'];
		}
		$map = array();
		$src = array();
		foreach ( $funnel['steps'] as $step ) {
			if ( empty( $make[ (string) $step['ref'] ] ) ) {
				continue;
			}
			$sid = Funnels::add_step( $id, self::our_type( $step['type'] ), $step['title'], 0, $step['page'] ? '' : null );
			if ( is_wp_error( $sid ) ) {
				/* translators: 1: step name, 2: reason. */
				$plan['notes'][] = sprintf( __( '“%1$s” could not be made: %2$s', 'aluleth-funnels' ), $step['title'], $sid->get_error_message() );
				continue;
			}
			$map[ (string) $step['ref'] ] = (int) $sid;
			$src[ (int) $sid ]            = $step;
		}
		if ( ! $map ) {
			Funnels::delete( $id );
			return new \WP_Error( 'alfn_create', __( 'The funnel could not be made.', 'aluleth-funnels' ) );
		}

		// The flow: each step's next one (skipped steps are walked through), and "no" paths.
		$by_ref = array();
		foreach ( $funnel['steps'] as $step ) {
			$by_ref[ (string) $step['ref'] ] = $step;
		}
		$resolve = static function ( $ref ) use ( $by_ref, $map ) {
			$seen = array();
			while ( $ref && ! isset( $map[ (string) $ref ] ) && isset( $by_ref[ (string) $ref ] ) && ! isset( $seen[ (string) $ref ] ) ) {
				$seen[ (string) $ref ] = true;
				$ref                   = $by_ref[ (string) $ref ]['next'];
			}
			return $ref && isset( $map[ (string) $ref ] ) ? $map[ (string) $ref ] : 0;
		};
		$edges   = array();
		$routes  = array();
		foreach ( $src as $sid => $step ) {
			$to = $resolve( $step['next'] );
			if ( $to && $to !== $sid ) {
				$edges[ $sid ] = $to;
			}
			$no = ! empty( $step['no'] ) ? $resolve( $step['no'] ) : 0;
			if ( $no && $no !== $sid && Upsell::routes_on() && Upsell::is_offer( Funnels::step( $sid ) ) ) {
				$routes[ $sid ]['no'] = $no;
			}
		}
		Funnels::save(
			$id,
			array(
				'edges'  => $edges,
				'routes' => $routes,
				'nodes'  => self::layout( $map, $src, $edges, $routes, $resolve( $funnel['steps'][0]['ref'] ) ),
			)
		);

		// Pages, then settings.
		foreach ( $src as $sid => $step ) {
			$next = isset( $edges[ $sid ] ) ? Funnels::url( $edges[ $sid ] ) : '';
			if ( $step['page'] ) {
				self::copy_page( (int) $step['page'], $sid, $builder, $next, self::our_type( $step['type'] ) );
			}
			$fields = array( 'layout' => 'theme' === $step['layout'] ? 'theme' : 'canvas' );
			if ( ! empty( $step['products'] ) ) {
				$fields['products'] = $step['products'];
			}
			if ( isset( $step['coupon'] ) && '' !== (string) $step['coupon'] ) {
				$fields['coupon'] = (string) $step['coupon'];
			}
			if ( ! empty( $step['bumps'] ) ) {
				$bumps = array();
				foreach ( array_values( $step['bumps'] ) as $n => $bump ) {
					$bump['on'] = ! empty( $bump['on'] ) && $n < Checkout::bump_limit();
					$bumps[]    = $bump;
				}
				$fields['bumps'] = $bumps;
			}
			if ( ! empty( $step['offer'] ) && Upsell::is_offer( Funnels::step( $sid ) ) ) {
				$fields['offer'] = $step['offer'];
			}
			Funnels::update_step( $sid, $fields );
		}
		/**
		 * Fires after a funnel was imported from another plugin.
		 *
		 * @param int   $id     Our funnel id.
		 * @param array $funnel Neutral funnel.
		 * @param array $map    Source step ref => our step id.
		 */
		do_action( 'aluleth_funnels_imported', $id, $funnel, $map );
		return array(
			'id'    => (int) $id,
			'steps' => count( $map ),
			'plan'  => $plan,
		);
	}

	/**
	 * Canvas places: the main path in a row, "no" paths below.
	 *
	 * @param array $map    Ref => step id.
	 * @param array $src    Step id => neutral step.
	 * @param array $edges  Step id => next step id.
	 * @param array $routes Step id => answers.
	 * @param int   $first  First step id.
	 * @return array<int, array{x: int, y: int}>
	 */
	private static function layout( array $map, array $src, array $edges, array $routes, $first ) {
		$nodes = array();
		$x     = Funnels::START_X;
		$at    = $first ? $first : (int) reset( $map );
		$guard = 0;
		while ( $at && ! isset( $nodes[ $at ] ) && $guard++ < Funnels::MAX_STEPS ) {
			$nodes[ $at ] = array(
				'x' => $x,
				'y' => Funnels::START_Y,
			);
			$x           += Funnels::GAP_X;
			$at           = isset( $edges[ $at ] ) ? $edges[ $at ] : 0;
		}
		// Steps off the main path (a "no" path, or not linked): a row below, under the step that leads there.
		$below = Funnels::START_Y + 200;
		foreach ( array_keys( $src ) as $sid ) {
			if ( isset( $nodes[ $sid ] ) ) {
				continue;
			}
			$from = 0;
			foreach ( $routes as $o => $answers ) {
				if ( in_array( $sid, $answers, true ) ) {
					$from = (int) $o;
				}
			}
			$nodes[ $sid ] = array(
				'x' => $from && isset( $nodes[ $from ] ) ? $nodes[ $from ]['x'] + Funnels::GAP_X : $x,
				'y' => $below,
			);
			if ( ! $from ) {
				$x += Funnels::GAP_X;
			}
		}
		return $nodes;
	}

	/**
	 * Copies a page into a step (block or classic content, Elementor data).
	 *
	 * @param int    $from    Page to copy.
	 * @param int    $to      Our step.
	 * @param string $builder Builder of the funnel.
	 * @param string $next    Address of the next step ('' when none).
	 * @param string $type    Our step type.
	 * @return void
	 */
	private static function copy_page( $from, $to, $builder, $next, $type ) {
		$post = get_post( $from );
		if ( ! $post ) {
			return;
		}
		$part    = self::part_of( $type );
		$content = self::swap_content( (string) $post->post_content, $next );
		if ( $part && false === strpos( $content, 'aluleth-funnels/' . $part[0] ) && false === strpos( $content, $part[1] ) ) {
			// Their part (an offer button of a Pro add-on, a widget we don't know) did not become ours: ours goes at the end.
			$content .= false !== strpos( $content, '<!-- wp:' ) ? "\n\n<!-- wp:aluleth-funnels/" . $part[0] . ' /-->' : "\n\n" . $part[1] . ']';
		}
		wp_update_post(
			wp_slash(
				array(
					'ID'           => (int) $to,
					'post_content' => $content,
				)
			)
		);
		$data = get_post_meta( $from, '_elementor_data', true );
		if ( 'elementor' === $builder && 'builder' === get_post_meta( $from, '_elementor_edit_mode', true ) && '' !== $data ) {
			$tree = is_array( $data ) ? $data : json_decode( (string) $data, true );
			if ( is_array( $tree ) ) {
				$tree = self::swap_elementor( $tree, $next );
				if ( $part && false === strpos( (string) wp_json_encode( $tree ), $part[1] ) ) {
					$widget = array(
						'id'         => substr( md5( wp_generate_uuid4() ), 0, 7 ),
						'elType'     => 'widget',
						'widgetType' => 'shortcode',
						'settings'   => array( 'shortcode' => $part[1] . ']' ),
						'elements'   => array(),
					);
					$tree[] = Templates::elementor_containers() ? array(
						'id'       => substr( md5( wp_generate_uuid4() ), 0, 7 ),
						'elType'   => 'container',
						'settings' => array(),
						'elements' => array( $widget ),
						'isInner'  => false,
					) : array(
						'id'       => substr( md5( wp_generate_uuid4() ), 0, 7 ),
						'elType'   => 'section',
						'settings' => array(),
						'elements' => array(
							array(
								'id'       => substr( md5( wp_generate_uuid4() ), 0, 7 ),
								'elType'   => 'column',
								'settings' => array( '_column_size' => 100 ),
								'elements' => array( $widget ),
								'isInner'  => false,
							),
						),
						'isInner'  => false,
					);
				}
				update_post_meta( $to, '_aluleth_step_builder', 'elementor' );
				update_post_meta( $to, '_elementor_edit_mode', 'builder' );
				update_post_meta( $to, '_elementor_template_type', 'wp-page' );
				update_post_meta( $to, '_elementor_version', (string) get_post_meta( $from, '_elementor_version', true ) );
				$settings = get_post_meta( $from, '_elementor_page_settings', true );
				if ( is_array( $settings ) ) {
					update_post_meta( $to, '_elementor_page_settings', $settings );
				}
				update_post_meta( $to, '_elementor_data', wp_slash( (string) wp_json_encode( $tree ) ) );
			}
		}
	}

	/**
	 * The part a step's page needs: [block name, shortcode start], or null.
	 *
	 * @param string $type Our step type.
	 * @return array|null
	 */
	private static function part_of( $type ) {
		if ( 'checkout' === $type ) {
			return array( 'checkout', '[aluleth_funnel_checkout' );
		}
		if ( 'optin' === $type ) {
			return array( 'optin', '[aluleth_funnel_optin' );
		}
		if ( 'thankyou' === $type ) {
			return array( 'order', '[aluleth_funnel_order' );
		}
		if ( Upsell::is_offer(
			array(
				'id'   => 0,
				'type' => (string) $type,
			)
		) ) {
			return array( 'upsell', '[aluleth_funnel_upsell' );
		}
		return null;
	}

	/**
	 * Their blocks and shortcodes become ours.
	 *
	 * @param string $content Page content.
	 * @param string $next    Address of the next step.
	 * @return string
	 */
	public static function swap_content( $content, $next = '' ) {
		if ( false !== strpos( $content, '<!-- wp:' ) ) {
			$blocks  = self::swap_blocks( parse_blocks( $content ), $next );
			$content = serialize_blocks( $blocks );
		} else {
			$content = self::swap_codes( $content );
		}
		return self::swap_links( $content, $next );
	}

	/**
	 * Block names: theirs => ours ('' removes the block).
	 *
	 * @return array<string, string>
	 */
	private static function block_map() {
		return array(
			'wcfb/checkout-form'          => 'aluleth-funnels/checkout',
			'wpfunnels/checkout-form'     => 'aluleth-funnels/checkout',
			'bwfblocks/checkout-form'     => 'aluleth-funnels/checkout',
			'wcfb/optin-form'             => 'aluleth-funnels/optin',
			'wpfunnels/optin-form'        => 'aluleth-funnels/optin',
			'bwfblocks/optin-form'        => 'aluleth-funnels/optin',
			'bwfblocks/popup-form'        => 'aluleth-funnels/optin',
			'wcfb/order-detail-form'      => 'aluleth-funnels/order',
			'wpfunnels/order-details'     => 'aluleth-funnels/order',
			'bwfblocks/order-details'     => 'aluleth-funnels/order',
			'wcfb/next-step-button'       => 'aluleth-funnels/next',
			'wpfunnels/next-step-button'  => 'aluleth-funnels/next',
			'wpfunnels/offer-button'      => 'aluleth-funnels/upsell',
			'bwfblocks/customer-details'  => '',
			'wpfunnels/order-bump'        => '',
			'wcfpb/offer-yes-no-button'   => 'aluleth-funnels/upsell',
			'wcfpb/offer-yes-no-link'     => '',
			'bwfblocks/mini-cart'         => '',
			'wpfunnels/lms-checkout'      => 'aluleth-funnels/checkout',
			'wpfunnels/lms-order-details' => 'aluleth-funnels/order',
		);
	}

	/**
	 * Our block for one of theirs: a name, '' to remove it, null when it is not theirs.
	 *
	 * @param string $name Block name.
	 * @return string|null
	 */
	private static function ours( $name ) {
		$map = self::block_map();
		if ( isset( $map[ $name ] ) ) {
			return $map[ $name ];
		}
		return null; // Other blocks (layout, headings…) stay as they are.
	}

	/**
	 * Swaps blocks, walking inner blocks.
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param string $next   Address of the next step.
	 * @return array
	 */
	private static function swap_blocks( array $blocks, $next ) {
		$out = array();
		foreach ( $blocks as $block ) {
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( null !== self::ours( $name ) ) {
				$ours  = self::ours( $name );
				$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
				if ( 'wpfunnels/offer-button' === $name && isset( $attrs['offerAction'] ) && 'reject' === $attrs['offerAction'] ) {
					$ours = ''; // Our offer part has its own "no thanks" link.
				}
				if ( '' === $ours ) {
					continue;
				}
				$new = array();
				if ( 'aluleth-funnels/next' === $ours ) {
					$label = self::first_text( $attrs, array( 'buttonText', 'btnText', 'text', 'label' ) );
					if ( '' !== $label ) {
						$new['label'] = $label;
					}
				} elseif ( 'aluleth-funnels/upsell' === $ours ) {
					$label = self::first_text( $attrs, array( 'buttonText', 'btnText', 'text' ) );
					if ( '' !== $label ) {
						$new['yes'] = $label;
					}
				} elseif ( 'aluleth-funnels/optin' === $ours ) {
					$label = self::first_text( $attrs, array( 'buttonText', 'submitButtonText', 'button_text' ) );
					if ( '' !== $label ) {
						$new['button'] = $label;
					}
				}
				$out[] = array(
					'blockName'    => $ours,
					'attrs'        => $new,
					'innerBlocks'  => array(),
					'innerHTML'    => '',
					'innerContent' => array(),
				);
				continue;
			}
			if ( isset( $block['innerHTML'] ) && false !== strpos( (string) $block['innerHTML'], '[' ) ) {
				$block['innerHTML']    = self::swap_codes( (string) $block['innerHTML'] );
				$block['innerContent'] = array_map(
					static function ( $part ) {
						return is_string( $part ) ? Migrate::swap_codes( $part ) : $part;
					},
					isset( $block['innerContent'] ) ? (array) $block['innerContent'] : array()
				);
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$inner = self::swap_blocks( $block['innerBlocks'], $next );
				if ( count( $inner ) !== count( $block['innerBlocks'] ) ) {
					// A removed inner block: drop its place in the content.
					$kept    = array();
					$i       = 0;
					$removed = array();
					foreach ( $block['innerBlocks'] as $n => $old ) {
						$removed[ $n ] = ! self::kept( $old );
					}
					foreach ( (array) $block['innerContent'] as $part ) {
						if ( null === $part ) {
							if ( empty( $removed[ $i ] ) ) {
								$kept[] = null;
							}
							++$i;
							continue;
						}
						$kept[] = $part;
					}
					$block['innerContent'] = $kept;
				}
				$block['innerBlocks'] = $inner;
			}
			$out[] = $block;
		}
		return $out;
	}

	/**
	 * Whether a block stays (is not removed by the swap).
	 *
	 * @param array $block Parsed block.
	 * @return bool
	 */
	private static function kept( array $block ) {
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$ours = self::ours( $name );
		if ( null === $ours ) {
			return true;
		}
		if ( 'wpfunnels/offer-button' === $name && isset( $block['attrs']['offerAction'] ) && 'reject' === $block['attrs']['offerAction'] ) {
			return false;
		}
		return '' !== $ours;
	}

	/**
	 * First non-empty text among some keys.
	 *
	 * @param array    $attrs Attributes or settings.
	 * @param string[] $keys  Keys.
	 * @return string
	 */
	private static function first_text( array $attrs, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $attrs[ $key ] ) && is_string( $attrs[ $key ] ) && '' !== trim( wp_strip_all_tags( $attrs[ $key ] ) ) ) {
				return Text::cut( str_replace( array( '[', ']' ), '', sanitize_text_field( $attrs[ $key ] ) ), 120 );
			}
		}
		return '';
	}

	/**
	 * Their shortcodes become ours.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function swap_codes( $text ) {
		$text  = (string) $text;
		$codes = array(
			'cartflows_checkout'       => '[aluleth_funnel_checkout]',
			'wpf_checkout'             => '[aluleth_funnel_checkout]',
			'wpfunnels_checkout'       => '[aluleth_funnel_checkout]',
			'wfacp_forms'              => '[aluleth_funnel_checkout]',
			'cartflows_optin'          => '[aluleth_funnel_optin]',
			'wpf_optin_form'           => '[aluleth_funnel_optin]',
			'wfop_form'                => '[aluleth_funnel_optin]',
			'cartflows_order_details'  => '[aluleth_funnel_order]',
			'wpfunnels_order_details'  => '[aluleth_funnel_order]',
			'wfty_order_details'       => '[aluleth_funnel_order]',
			'wpf_next_step_button'     => 'next',
			'funnel_sell_accept'       => 'offer',
			'funnel_sell_reject'       => '',
			'cartflows_offer_link_yes' => '',
			'cartflows_offer_link_no'  => '',
			'wfty_customer_details'    => '',
			'wfacp_mini_cart'          => '',
		);
		if ( false === strpos( $text, '[' ) ) {
			return $text;
		}
		// CartFlows Pro offer links are written as a link's address: the whole link goes (our offer part is added).
		$text = (string) preg_replace( '#<a\b[^>]*href=(["\'])\s*\[cartflows_offer_link_(?:yes|no)[^\]]*\]\s*\1[^>]*>.*?</a>#is', '', $text );
		return (string) preg_replace_callback(
			'/\[(' . implode( '|', array_map( 'preg_quote', array_keys( $codes ) ) ) . ')(\s[^\]]*)?\](?:[^\[]*\[\/\1\])?/',
			static function ( $m ) use ( $codes ) {
				$ours = $codes[ $m[1] ];
				$atts = isset( $m[2] ) ? shortcode_parse_atts( trim( $m[2] ) ) : array();
				$atts = is_array( $atts ) ? $atts : array();
				if ( 'next' === $ours ) {
					$label = isset( $atts['btn_text'] ) ? str_replace( array( '[', ']' ), '', sanitize_text_field( (string) $atts['btn_text'] ) ) : '';
					return '' !== $label ? '[aluleth_funnel_next label="' . esc_attr( $label ) . '"]' : '[aluleth_funnel_next]';
				}
				if ( 'offer' === $ours ) {
					$label = isset( $atts['btn_text'] ) ? str_replace( array( '[', ']' ), '', sanitize_text_field( (string) $atts['btn_text'] ) ) : '';
					return '' !== $label ? '[aluleth_funnel_upsell yes="' . esc_attr( $label ) . '"]' : '[aluleth_funnel_upsell]';
				}
				return $ours;
			},
			$text
		);
	}

	/**
	 * Their "go to the next step" links point to our next step.
	 *
	 * @param string $text Text.
	 * @param string $next Address of the next step.
	 * @return string
	 */
	private static function swap_links( $text, $next ) {
		if ( '' === $next ) {
			return $text;
		}
		$href = 'href="' . esc_url( $next ) . '"';
		return (string) preg_replace_callback(
			'/href=(["\'])[^"\']*(?:wcf-next-step|wffn-next-link=yes)[^"\']*\1/i',
			static function () use ( $href ) {
				return $href;
			},
			$text
		);
	}

	/**
	 * Elementor widgets: theirs => [our shortcode or kind, …].
	 *
	 * @return array<string, string>
	 */
	private static function widget_map() {
		return array(
			'checkout-form'        => '[aluleth_funnel_checkout]',
			'wpfnl-checkout'       => '[aluleth_funnel_checkout]',
			'wfacp_form'           => '[aluleth_funnel_checkout]',
			'optin-form'           => '[aluleth_funnel_optin]',
			'wpfnl-optin-form'     => '[aluleth_funnel_optin]',
			'wffn-optin-form'      => '[aluleth_funnel_optin]',
			'order-details-form'   => '[aluleth_funnel_order]',
			'wpfnl-order-detail'   => '[aluleth_funnel_order]',
			'wfty-order-detail'    => '[aluleth_funnel_order]',
			'next-step-button'     => 'next',
			'wpfnl-next-step'      => 'next',
			'wpfnl-offer'          => 'offer',
			'wpfnl-order-bump'     => '',
			'offer-yes-no-button'  => 'offer',
			'offer-yes-no-link'    => '',
			'wfty-customer-detail' => '',
		);
	}

	/**
	 * Swaps widgets in Elementor data, and their next-step links.
	 *
	 * @param array  $elements Elements.
	 * @param string $next     Address of the next step.
	 * @return array
	 */
	public static function swap_elementor( array $elements, $next = '' ) {
		$map = self::widget_map();
		$out = array();
		foreach ( $elements as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$type = isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '';
			$set  = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
			if ( isset( $el['elType'] ) && 'widget' === $el['elType'] && isset( $map[ $type ] ) ) {
				$ours   = $map[ $type ];
				$answer = isset( $set['offer_type'] ) ? $set['offer_type'] : ( isset( $set['offer_action'] ) ? $set['offer_action'] : '' );
				if ( 'offer' === $ours && in_array( $answer, array( 'reject', 'no' ), true ) ) {
					$ours = '';
				}
				if ( '' === $ours ) {
					continue;
				}
				if ( 'next' === $ours ) {
					$label = self::first_text( $set, array( 'text', 'button_text', 'title' ) );
					$ours  = '' !== $label ? '[aluleth_funnel_next label="' . esc_attr( $label ) . '"]' : '[aluleth_funnel_next]';
				} elseif ( 'offer' === $ours ) {
					$label = self::first_text( $set, array( 'text', 'button_text', 'title' ) );
					$ours  = '' !== $label ? '[aluleth_funnel_upsell yes="' . esc_attr( $label ) . '"]' : '[aluleth_funnel_upsell]';
				}
				$out[] = array(
					'id'         => isset( $el['id'] ) ? (string) $el['id'] : substr( md5( wp_generate_uuid4() ), 0, 7 ),
					'elType'     => 'widget',
					'widgetType' => 'shortcode',
					'settings'   => array( 'shortcode' => $ours ),
					'elements'   => array(),
				);
				continue;
			}
			if ( isset( $el['elType'] ) && 'widget' === $el['elType'] && false !== strpos( (string) wp_json_encode( $set ), 'cartflows_offer_link' ) ) {
				continue; // A button that led to a CartFlows Pro offer answer: our offer part is added instead.
			}
			$el['settings'] = self::swap_settings( $set, $next );
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				$el['elements'] = self::swap_elementor( $el['elements'], $next );
			}
			$out[] = $el;
		}
		return $out;
	}

	/**
	 * Shortcodes and next-step links inside widget settings.
	 *
	 * @param array  $settings Settings.
	 * @param string $next     Address of the next step.
	 * @return array
	 */
	private static function swap_settings( array $settings, $next ) {
		foreach ( $settings as $key => $value ) {
			if ( is_array( $value ) ) {
				$settings[ $key ] = self::swap_settings( $value, $next );
			} elseif ( is_string( $value ) ) {
				if ( 'url' === $key && '' !== $next && preg_match( '/wcf-next-step|wffn-next-link=yes/i', $value ) ) {
					$settings[ $key ] = $next;
				} elseif ( false !== strpos( $value, '[' ) || false !== stripos( $value, 'href' ) ) {
					$settings[ $key ] = self::swap_links( self::swap_codes( $value ), $next );
				}
			}
		}
		return $settings;
	}

	/**
	 * Bump place from the other plugin's position name.
	 *
	 * @param string $position Position.
	 * @return string pay, contact or summary.
	 */
	public static function place( $position ) {
		$position = strtolower( (string) $position );
		if ( false !== strpos( $position, 'customer' ) || false !== strpos( $position, 'before-checkout' ) || false !== strpos( $position, 'billing' ) ) {
			return 'contact';
		}
		if ( false !== strpos( $position, 'order' ) || false !== strpos( $position, 'summary' ) || false !== strpos( $position, 'review' ) ) {
			return 'summary';
		}
		return 'pay';
	}

	/**
	 * Price change from a type and a value of the other plugin.
	 *
	 * @param string $type  percent-like, amount-like or fixed-like words.
	 * @param mixed  $value Value (in the store currency for amounts).
	 * @return array{mode: string, value: int}
	 */
	public static function price_change( $type, $value ) {
		$type  = strtolower( (string) $type );
		$value = (float) str_replace( ',', '.', (string) $value );
		if ( $value <= 0 ) {
			return array(
				'mode'  => 'none',
				'value' => 0,
			);
		}
		if ( false !== strpos( $type, 'percent' ) ) {
			return array(
				'mode'  => 'percent',
				'value' => (int) min( 100, round( $value ) ),
			);
		}
		if ( in_array( $type, array( 'fixed_price', 'custom_price', 'flat_price', 'fixed-price' ), true ) ) {
			return array(
				'mode'  => 'fixed',
				'value' => (int) round( $value * 100 ),
			);
		}
		if ( false !== strpos( $type, 'price' ) || false !== strpos( $type, 'amount' ) || false !== strpos( $type, 'flat' ) || false !== strpos( $type, 'fixed' ) ) {
			return array(
				'mode'  => 'amount',
				'value' => (int) round( $value * 100 ),
			);
		}
		return array(
			'mode'  => 'none',
			'value' => 0,
		);
	}

	/**
	 * Page layout from a page template name: canvas (no theme header) or theme.
	 *
	 * @param int $page Page id.
	 * @return string
	 */
	public static function layout_of( $page ) {
		$tpl = (string) get_post_meta( (int) $page, '_wp_page_template', true );
		return preg_match( '/canvas|without_header|full-width|fullwidth|checkout/i', $tpl ) ? 'canvas' : 'theme';
	}

	/**
	 * Whether a page was made with a builder whose layout we can't copy (Bricks, Oxygen, Breakdance).
	 *
	 * @param int $page Page id.
	 * @return string Builder name, '' when the page can be copied.
	 */
	public static function foreign_builder( $page ) {
		$checks = array(
			'Bricks'     => '_bricks_page_content_2',
			'Oxygen'     => 'ct_builder_json',
			'Breakdance' => '_breakdance_data',
		);
		foreach ( $checks as $name => $key ) {
			if ( '' !== get_post_meta( (int) $page, $key, true ) ) {
				return $name;
			}
		}
		if ( 'builder' === get_post_meta( (int) $page, '_elementor_edit_mode', true ) && ! ( did_action( 'elementor/loaded' ) > 0 || defined( 'ELEMENTOR_VERSION' ) ) ) {
			return 'Elementor';
		}
		return '';
	}

	/**
	 * Product lines [[id, qty]] that exist in the store, with notes for the others.
	 *
	 * @param array $lines Lines: id, qty.
	 * @param array $notes Notes (filled).
	 * @return array
	 */
	public static function products( array $lines, array &$notes ) {
		$out = array();
		foreach ( $lines as $line ) {
			$pid = isset( $line['id'] ) ? absint( $line['id'] ) : 0;
			if ( ! $pid ) {
				continue;
			}
			if ( function_exists( 'wc_get_product' ) && ! wc_get_product( $pid ) ) {
				/* translators: %d: product id. */
				$notes[] = sprintf( __( 'Product #%d no longer exists in the store: left out.', 'aluleth-funnels' ), $pid );
				continue;
			}
			$out[] = array(
				'id'  => $pid,
				'qty' => max( 1, min( 99, isset( $line['qty'] ) ? (int) $line['qty'] : 1 ) ),
			);
		}
		return array_slice( $out, 0, 10 );
	}

	/**
	 * A step page and its notes: the page to copy, or 0 (our starter page) with the reason.
	 *
	 * @param int   $page  Page id.
	 * @param array $notes Notes (filled).
	 * @return int
	 */
	public static function page( $page, array &$notes ) {
		$post = $page ? get_post( (int) $page ) : null;
		if ( ! $post ) {
			return 0;
		}
		// With the other plugin off its post type is not registered: then editing others' pages is needed.
		if ( ! ( post_type_exists( $post->post_type ) ? current_user_can( 'read_post', (int) $page ) : current_user_can( 'edit_others_pages' ) ) ) {
			$notes[] = __( 'You can’t read its page: it gets our starter page.', 'aluleth-funnels' );
			return 0;
		}
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$notes[] = __( 'Pages are copied only by people allowed to publish any HTML (administrators): it gets our starter page.', 'aluleth-funnels' );
			return 0;
		}
		$foreign = self::foreign_builder( (int) $page );
		if ( '' !== $foreign ) {
			/* translators: %s: page builder name. */
			$notes[] = sprintf( __( 'Its page was made with %s, which can’t be copied here: it gets our starter page.', 'aluleth-funnels' ), $foreign );
			return 0;
		}
		if ( '' === trim( (string) $post->post_content ) && '' === (string) get_post_meta( (int) $page, '_elementor_data', true ) ) {
			return 0; // An empty page: our starter content is better.
		}
		return (int) $page;
	}
}
