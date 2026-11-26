<?php
/**
 * Funnels and their steps: data, canvas (where each step sits and which step
 * comes next) and addresses.
 *
 * A funnel's data (post meta _aluleth_funnel): store, builder, nodes
 * (step id => x, y on the canvas), edges (from step => to step) and routes
 * (from an offer step: answer => step, for the buyers who said no or could
 * not be charged; used when Aluleth Funnels Pro turns routes on).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Funnels.
 */
final class Funnels {

	/**
	 * Meta key of a funnel's data.
	 */
	const META = '_aluleth_funnel';

	/**
	 * Meta key of a step's data.
	 */
	const STEP_META = '_aluleth_step';

	/**
	 * Most steps in one funnel.
	 */
	const MAX_STEPS = 30;

	/**
	 * Space between two steps side by side on the canvas.
	 */
	const GAP_X = 300;

	/**
	 * Where the first step goes on the canvas (right of the list of steps you can add).
	 */
	const START_X = 250;
	const START_Y = 120;

	/**
	 * Step types.
	 *
	 * @return array<string, array{label: string, help: string}>
	 */
	public static function types() {
		$types = array(
			'sales'    => array(
				'label' => __( 'Sales or landing page', 'aluleth-funnels' ),
				'help'  => __( 'present the offer', 'aluleth-funnels' ),
			),
			'optin'    => array(
				'label' => __( 'Opt-in', 'aluleth-funnels' ),
				'help'  => __( 'get the email address', 'aluleth-funnels' ),
			),
			'checkout' => array(
				'label' => __( 'Checkout', 'aluleth-funnels' ),
				'help'  => __( 'WooCommerce, FluentCart or Aluleth Commerce', 'aluleth-funnels' ),
			),
			'upsell'   => array(
				'label' => __( 'One-click upsell', 'aluleth-funnels' ),
				'help'  => __( 'an offer after payment, no new payment form', 'aluleth-funnels' ),
			),
			'thankyou' => array(
				'label' => __( 'Thank-you page', 'aluleth-funnels' ),
				'help'  => __( 'order details, next steps', 'aluleth-funnels' ),
			),
		);
		/**
		 * Step types (Aluleth Funnels Pro adds more).
		 *
		 * @param array $types Type => label, help.
		 */
		return (array) apply_filters( 'aluleth_funnels_step_types', $types );
	}

	/**
	 * Step types that can be added to a funnel now (Aluleth Funnels Pro
	 * takes its own away while its licence is not active).
	 *
	 * @return array<string, array{label: string, help: string}>
	 */
	public static function addable() {
		$types = self::types();
		/**
		 * Step types that can be added.
		 *
		 * @param array $types Type => label, help.
		 */
		return array_intersect_key( (array) apply_filters( 'aluleth_funnels_addable_types', $types ), $types );
	}

	/**
	 * Answers to an offer that can have their own next step.
	 *
	 * @return string[]
	 */
	public static function answers() {
		return array( 'no', 'failed' );
	}

	/**
	 * Answers of a step that can have their own next step: an offer's, or
	 * those Aluleth Funnels Pro gives its own kinds (a condition: "no").
	 *
	 * @param array|null $step Step.
	 * @return string[]
	 */
	public static function answers_of( $step ) {
		if ( ! is_array( $step ) ) {
			return array();
		}
		$answers = Upsell::is_offer( $step ) ? self::answers() : array();
		/**
		 * Answers of a step that can lead to their own step.
		 *
		 * @param string[] $answers no and/or failed.
		 * @param array    $step    Step.
		 */
		$answers = (array) apply_filters( 'aluleth_funnels_step_answers', $answers, $step );
		return array_values( array_intersect( self::answers(), $answers ) );
	}

	/**
	 * Whether a step is a page people see (Aluleth Funnels Pro's conditions are not:
	 * they send people on at once).
	 *
	 * @param array|null $step Step.
	 * @return bool
	 */
	public static function has_page( $step ) {
		/**
		 * Whether a step shows a page.
		 *
		 * @param bool  $page Shows a page.
		 * @param array $step Step.
		 */
		if ( ! is_array( $step ) ) {
			return true;
		}
		// A condition made with Aluleth Funnels Pro stays without a page when the add-on is gone (people go on to its next step).
		$raw  = ! empty( $step['id'] ) ? get_post_meta( (int) $step['id'], self::STEP_META, true ) : null;
		$page = ! ( is_array( $raw ) && isset( $raw['type'] ) && 'condition' === $raw['type'] );
		return (bool) apply_filters( 'aluleth_funnels_step_has_page', $page, $step );
	}

	/**
	 * Steps a step can lead to: its next step, then its routes.
	 *
	 * @param int $id Step id.
	 * @return int[]
	 */
	public static function targets( $id ) {
		$step   = self::step( $id );
		$funnel = $step ? self::get( $step['funnel'] ) : null;
		if ( ! $funnel ) {
			return array();
		}
		$base = self::base_id( $step );
		$out  = isset( $funnel['edges'][ $base ] ) ? array( (int) $funnel['edges'][ $base ] ) : array();
		// Routes only count when they are used.
		$used = Upsell::routes_on() ? self::answers_of( $step ) : array();
		foreach ( isset( $funnel['routes'][ $base ] ) ? (array) $funnel['routes'][ $base ] : array() as $answer => $to ) {
			if ( in_array( $answer, $used, true ) ) {
				$out[] = (int) $to;
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * What a step type works like (Aluleth Funnels Pro's downsell works like
	 * an upsell): pages, designs and drawings follow it.
	 *
	 * @param string $type Step type.
	 * @return string
	 */
	public static function kind( $type ) {
		/**
		 * Base type of a step type.
		 *
		 * @param string $kind Kind (the type itself by default).
		 * @param string $type Type.
		 */
		$kind = (string) apply_filters( 'aluleth_funnels_step_kind', (string) $type, (string) $type );
		return in_array( $kind, array( 'sales', 'optin', 'checkout', 'upsell', 'thankyou' ), true ) ? $kind : (string) $type;
	}

	/**
	 * Short name of a step type.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function type_short( $type ) {
		$names = array(
			'sales'    => __( 'Sales page', 'aluleth-funnels' ),
			'optin'    => __( 'Opt-in', 'aluleth-funnels' ),
			'checkout' => __( 'Checkout', 'aluleth-funnels' ),
			'upsell'   => __( 'Upsell', 'aluleth-funnels' ),
			'thankyou' => __( 'Thank you', 'aluleth-funnels' ),
		);
		/**
		 * Short names of the step types (Aluleth Funnels Pro adds its types).
		 *
		 * @param array $names Type => name.
		 */
		$names = (array) apply_filters( 'aluleth_funnels_step_short', $names );
		return isset( $names[ $type ] ) ? (string) $names[ $type ] : $type;
	}

	/**
	 * Builders a step page can be made with (only the active ones besides the block editor).
	 *
	 * @return array<string, string>
	 */
	public static function builders() {
		$out = array( 'block' => __( 'Block editor', 'aluleth-funnels' ) );
		if ( did_action( 'elementor/loaded' ) || defined( 'ELEMENTOR_VERSION' ) ) {
			$out['elementor'] = __( 'Elementor', 'aluleth-funnels' );
		}
		/**
		 * Builders a funnel can be made with. A page builder adds its key here when it
		 * also makes template pages (filter aluleth_funnels_template_builders) and fills
		 * new steps (action aluleth_funnels_step_added).
		 *
		 * @param array<string, string> $out Key => label.
		 */
		$more = (array) apply_filters( 'aluleth_funnels_builders', array() );
		foreach ( $more as $key => $label ) {
			$key = sanitize_key( (string) $key );
			if ( '' !== $key && ! isset( $out[ $key ] ) && is_scalar( $label ) ) {
				$out[ $key ] = (string) $label;
			}
		}
		return $out;
	}

	/**
	 * A funnel's data, or null.
	 *
	 * @param int $id Funnel id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || Types::FUNNEL !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$data  = get_post_meta( $post->ID, self::META, true );
		$data  = is_array( $data ) ? $data : array();
		$out   = array(
			'id'      => (int) $post->ID,
			'title'   => (string) $post->post_title,
			'live'    => 'publish' === $post->post_status,
			'store'   => isset( $data['store'] ) && isset( Stores::all()[ $data['store'] ] ) ? (string) $data['store'] : 'woocommerce',
			'builder' => isset( $data['builder'] ) ? sanitize_key( $data['builder'] ) : 'block',
			'nodes'   => array(),
			'edges'   => array(),
			'routes'  => array(),
			'created' => (string) $post->post_date,
		);
		$steps = self::step_ids( $out['id'] );
		foreach ( isset( $data['nodes'] ) && is_array( $data['nodes'] ) ? $data['nodes'] : array() as $step => $xy ) {
			if ( in_array( (int) $step, $steps, true ) ) {
				$out['nodes'][ (int) $step ] = array(
					'x' => max( 0, min( 4000, (int) ( isset( $xy['x'] ) ? $xy['x'] : 0 ) ) ),
					'y' => max( 0, min( 4000, (int) ( isset( $xy['y'] ) ? $xy['y'] : 0 ) ) ),
				);
			}
		}
		foreach ( isset( $data['edges'] ) && is_array( $data['edges'] ) ? $data['edges'] : array() as $from => $to ) {
			if ( in_array( (int) $from, $steps, true ) && in_array( (int) $to, $steps, true ) && (int) $from !== (int) $to ) {
				$out['edges'][ (int) $from ] = (int) $to;
			}
		}
		foreach ( isset( $data['routes'] ) && is_array( $data['routes'] ) ? $data['routes'] : array() as $from => $answers ) {
			if ( ! in_array( (int) $from, $steps, true ) || ! is_array( $answers ) ) {
				continue;
			}
			foreach ( self::answers() as $answer ) {
				$to = isset( $answers[ $answer ] ) ? (int) $answers[ $answer ] : 0;
				if ( $to && $to !== (int) $from && in_array( $to, $steps, true ) ) {
					$out['routes'][ (int) $from ][ $answer ] = $to;
				}
			}
		}
		// Steps not placed yet go to the right of the others.
		$x = self::START_X;
		foreach ( $out['nodes'] as $xy ) {
			$x = max( $x, $xy['x'] + self::GAP_X );
		}
		foreach ( $steps as $step ) {
			if ( ! isset( $out['nodes'][ $step ] ) ) {
				$out['nodes'][ $step ] = array(
					'x' => $x,
					'y' => self::START_Y,
				);
				$x                    += self::GAP_X;
			}
		}
		return $out;
	}

	/**
	 * Saves the canvas part of a funnel's data (store and builder stay).
	 *
	 * @param int   $id    Funnel id.
	 * @param array $data  'nodes' and/or 'edges' and/or 'store'/'builder'.
	 * @return void
	 */
	public static function save( $id, array $data ) {
		$old = get_post_meta( (int) $id, self::META, true );
		$old = is_array( $old ) ? $old : array();
		update_post_meta( (int) $id, self::META, array_merge( $old, $data ) );
	}

	/**
	 * Funnels, newest first.
	 *
	 * @param string $status 'live', 'draft' or '' for both.
	 * @return \WP_Post[]
	 */
	public static function all( $status = '' ) {
		$statuses = array(
			'live'  => array( 'publish' ),
			'draft' => array( 'draft' ),
		);
		return get_posts(
			array(
				'post_type'      => Types::FUNNEL,
				'post_status'    => isset( $statuses[ $status ] ) ? $statuses[ $status ] : array( 'publish', 'draft' ),
				'posts_per_page' => 200,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
	}

	/**
	 * Makes a funnel (a draft).
	 *
	 * @param string $title   Name.
	 * @param string $store   woocommerce or fluentcart.
	 * @param string $builder block or elementor.
	 * @return int Funnel id (0 on failure).
	 */
	public static function create( $title, $store, $builder ) {
		$id = wp_insert_post(
			array(
				'post_type'   => Types::FUNNEL,
				'post_status' => 'draft',
				'post_title'  => '' !== trim( (string) $title ) ? sanitize_text_field( $title ) : __( 'New funnel', 'aluleth-funnels' ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 0;
		}
		self::save(
			(int) $id,
			array(
				'store'   => isset( Stores::all()[ $store ] ) ? $store : 'woocommerce',
				'builder' => isset( self::builders()[ $builder ] ) ? $builder : 'block',
				'nodes'   => array(),
				'edges'   => array(),
			)
		);
		return (int) $id;
	}

	/**
	 * Ids of a funnel's steps.
	 *
	 * @param int $funnel_id Funnel id.
	 * @return int[]
	 */
	public static function step_ids( $funnel_id ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Types::STEP,
					'post_status'    => array( 'publish', 'draft', 'private' ),
					'post_parent'    => (int) $funnel_id,
					'posts_per_page' => self::MAX_STEPS,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * A step's data, or null.
	 *
	 * @param int $id Step id.
	 * @return array|null
	 */
	public static function step( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || Types::STEP !== $post->post_type ) {
			return null;
		}
		$data     = get_post_meta( $post->ID, self::STEP_META, true );
		$data     = is_array( $data ) ? $data : array();
		$products = array();
		foreach ( isset( $data['products'] ) && is_array( $data['products'] ) ? $data['products'] : array() as $line ) {
			$pid = isset( $line['id'] ) ? (int) $line['id'] : 0;
			if ( $pid > 0 ) {
				$products[] = array(
					'id'  => $pid,
					'qty' => max( 1, min( 99, isset( $line['qty'] ) ? (int) $line['qty'] : 1 ) ),
				);
			}
		}
		$type   = isset( $data['type'] ) && isset( self::types()[ $data['type'] ] ) ? (string) $data['type'] : 'sales';
		$layout = (string) get_post_meta( $post->ID, '_aluleth_step_layout', true );
		// A version of a step (A/B tests of Aluleth Funnels Pro) is a step page under that step.
		$parent = $post->post_parent ? get_post( (int) $post->post_parent ) : null;
		$of     = $parent && Types::STEP === $parent->post_type ? (int) $parent->ID : 0;
		return array(
			'id'         => (int) $post->ID,
			'funnel'     => $of ? (int) $parent->post_parent : (int) $post->post_parent,
			'variant_of' => $of,
			'type'       => $type,
			'title'      => (string) $post->post_title,
			'slug'       => (string) $post->post_name,
			'products'   => array_slice( $products, 0, 10 ),
			'coupon'     => isset( $data['coupon'] ) ? (string) $data['coupon'] : '',
			'layout'     => 'theme' === $layout ? 'theme' : 'canvas',
			'checkout'   => Checkout::settings( isset( $data['checkout'] ) ? $data['checkout'] : array() ),
			'bump'       => Checkout::bump( isset( $data['bump'] ) ? $data['bump'] : array() ),
			'bumps'      => Checkout::bumps_of( $data ),
			'offer'      => Upsell::offer( isset( $data['offer'] ) ? $data['offer'] : array() ),
		);
	}

	/**
	 * Saves a step's settings (only the keys given).
	 *
	 * @param int   $id     Step id.
	 * @param array $fields title, slug, products, coupon, layout, checkout, bump, offer.
	 * @return true|\WP_Error
	 */
	public static function update_step( $id, array $fields ) {
		$step = self::step( $id );
		if ( ! $step ) {
			return new \WP_Error( 'alfn_step', __( 'This step no longer exists.', 'aluleth-funnels' ) );
		}
		$post = array( 'ID' => $step['id'] );
		if ( isset( $fields['title'] ) && '' !== trim( (string) $fields['title'] ) ) {
			$post['post_title'] = sanitize_text_field( (string) $fields['title'] );
		}
		if ( isset( $fields['slug'] ) && '' !== sanitize_title( (string) $fields['slug'] ) ) {
			$post['post_name'] = sanitize_title( (string) $fields['slug'] );
		}
		if ( count( $post ) > 1 ) {
			// Only the title or address change: the page content must come back as it was.
			$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
			if ( $kses ) {
				kses_remove_filters();
			}
			$done = wp_update_post( wp_slash( $post ), true );
			if ( $kses ) {
				kses_init_filters();
			}
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		$data = get_post_meta( $step['id'], self::STEP_META, true );
		$data = is_array( $data ) ? $data : array();
		if ( isset( $fields['products'] ) && is_array( $fields['products'] ) ) {
			$lines = array();
			foreach ( $fields['products'] as $line ) {
				$pid = isset( $line['id'] ) ? absint( $line['id'] ) : 0;
				if ( $pid > 0 && count( $lines ) < 10 ) {
					$lines[] = array(
						'id'  => $pid,
						'qty' => max( 1, min( 99, isset( $line['qty'] ) ? absint( $line['qty'] ) : 1 ) ),
					);
				}
			}
			$data['products'] = $lines;
		}
		if ( isset( $fields['coupon'] ) ) {
			$data['coupon'] = substr( sanitize_text_field( (string) $fields['coupon'] ), 0, 60 );
		}
		if ( isset( $fields['checkout'] ) && is_array( $fields['checkout'] ) ) {
			$data['checkout'] = Checkout::settings( $fields['checkout'] );
		}
		if ( isset( $fields['bump'] ) && is_array( $fields['bump'] ) ) {
			$first        = isset( $data['bump'] ) ? Checkout::bump( $data['bump'] ) : null;
			$data['bump'] = Checkout::bump( $fields['bump'] + ( $first ? array( 'key' => $first['key'] ) : array() ) );
		}
		if ( isset( $fields['bumps'] ) && is_array( $fields['bumps'] ) ) {
			// Every bump, in order: the first one, then the others (up to 5 in all).
			$list   = array();
			$keys   = array();
			$posted = array();
			foreach ( $fields['bumps'] as $raw ) {
				if ( is_array( $raw ) && ! empty( $raw['key'] ) ) {
					$posted[ (string) $raw['key'] ] = true;
				}
			}
			foreach ( array_slice( array_values( $fields['bumps'] ), 0, 5 ) as $raw ) {
				$bump = Checkout::bump( $raw );
				if ( empty( $raw['key'] ) || isset( $keys[ $bump['key'] ] ) ) {
					// A new bump never takes a key a bump had before (lines in carts carry it).
					$bump['key'] = ! $list && ! isset( $posted['main'] ) && empty( $data['bump'] ) ? 'main' : Checkout::new_key();
				}
				$keys[ $bump['key'] ] = true;
				$list[]               = $bump;
			}
			if ( $list ) {
				$data['bump']       = array_shift( $list );
				$data['more_bumps'] = $list;
			}
		}
		if ( isset( $fields['offer'] ) && is_array( $fields['offer'] ) ) {
			$data['offer'] = Upsell::offer( $fields['offer'] );
		}
		update_post_meta( $step['id'], self::STEP_META, $data );
		if ( isset( $fields['layout'] ) ) {
			update_post_meta( $step['id'], '_aluleth_step_layout', 'theme' === $fields['layout'] ? 'theme' : 'canvas' );
		}
		return true;
	}

	/**
	 * Adds a step to a funnel, after another one (or at the end).
	 *
	 * @param int         $funnel_id Funnel id.
	 * @param string      $type      Step type.
	 * @param string      $title     Title.
	 * @param int         $after     Step it comes after (0: after the last step of the path).
	 * @param string|null $content   Page content (null: the starter content of the type).
	 * @return int|\WP_Error Step id.
	 */
	public static function add_step( $funnel_id, $type, $title = '', $after = 0, $content = null ) {
		$funnel = self::get( $funnel_id );
		if ( ! $funnel ) {
			return new \WP_Error( 'alfn_funnel', __( 'This funnel no longer exists.', 'aluleth-funnels' ) );
		}
		if ( ! isset( self::types()[ $type ] ) ) {
			return new \WP_Error( 'alfn_type', __( 'Unknown kind of step.', 'aluleth-funnels' ) );
		}
		if ( count( $funnel['nodes'] ) >= self::MAX_STEPS ) {
			/* translators: %d: most steps in a funnel. */
			return new \WP_Error( 'alfn_max', sprintf( __( 'A funnel can have up to %d steps.', 'aluleth-funnels' ), self::MAX_STEPS ) );
		}
		if ( in_array( $type, Upsell::types(), true ) ) {
			$offers = 0;
			foreach ( array_keys( $funnel['nodes'] ) as $sid ) {
				$offers += Upsell::is_offer( self::step( $sid ) ) ? 1 : 0;
			}
			if ( $offers >= Upsell::limit() ) {
				return new \WP_Error( 'alfn_offer_max', 1 === Upsell::limit() ? __( 'This funnel already has its one-click offer.', 'aluleth-funnels' ) : __( 'This funnel already has the most one-click offers a funnel can have.', 'aluleth-funnels' ) );
			}
		}
		$title = '' !== trim( (string) $title ) ? sanitize_text_field( $title ) : self::types()[ $type ]['label'];
		$id    = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => Types::STEP,
					'post_status'  => $funnel['live'] ? 'publish' : 'private',
					'post_parent'  => (int) $funnel_id,
					'post_title'   => $title,
					'post_name'    => sanitize_title( $funnel['title'] . '-' . $title ),
					'post_content' => null === $content ? Templates::starter( $type, $funnel['store'] ) : (string) $content,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( (int) $id, self::STEP_META, array( 'type' => $type ) );
		update_post_meta( (int) $id, '_aluleth_step_layout', 'canvas' );
		if ( 'elementor' === $funnel['builder'] && null === $content && self::has_page( self::step( (int) $id ) ) ) {
			Templates::to_elementor( (int) $id, $type );
		}
		/**
		 * Fires when a step was added to a funnel, before it is placed on the canvas
		 * (the funnel's page builder can give it its starter content).
		 *
		 * @param int    $id      Step id.
		 * @param string $type    Step type.
		 * @param array  $funnel  Funnel (with its 'builder').
		 * @param bool   $starter Whether the page got the starter content of its type.
		 */
		do_action( 'aluleth_funnels_step_added', (int) $id, (string) $type, $funnel, null === $content && self::has_page( self::step( (int) $id ) ) );

		$order = self::path( $funnel );
		if ( ! $after && $order ) {
			$after = end( $order );
		}
		$after = isset( $funnel['nodes'][ (int) $after ] ) ? (int) $after : 0;
		$edges = $funnel['edges'];
		$nodes = $funnel['nodes'];
		if ( $after ) {
			if ( isset( $edges[ $after ] ) ) {
				$edges[ (int) $id ] = $edges[ $after ];
			}
			$edges[ $after ]    = (int) $id;
			$nodes[ (int) $id ] = array(
				'x' => $nodes[ $after ]['x'] + self::GAP_X,
				'y' => $nodes[ $after ]['y'],
			);
			// Steps further right make room.
			foreach ( $nodes as $sid => $xy ) {
				if ( (int) $sid !== (int) $id && $xy['x'] > $nodes[ $after ]['x'] && abs( $xy['y'] - $nodes[ $after ]['y'] ) < 120 ) {
					$nodes[ $sid ]['x'] += self::GAP_X;
				}
			}
		} else {
			$x = self::START_X;
			foreach ( $nodes as $xy ) {
				$x = max( $x, $xy['x'] + self::GAP_X );
			}
			$nodes[ (int) $id ] = array(
				'x' => $nodes ? $x : self::START_X,
				'y' => self::START_Y,
			);
		}
		$placed = array(
			'nodes'  => $nodes,
			'edges'  => $edges,
			'routes' => $funnel['routes'],
		);
		/**
		 * Where a new step goes on the canvas and in the flow (Aluleth Funnels
		 * Pro puts a downsell under the offer, for those who said no).
		 *
		 * @param array  $placed nodes, edges and routes with the new step.
		 * @param int    $id     New step id.
		 * @param string $type   Step type.
		 * @param int    $after  Step it was added after (0: none).
		 * @param array  $funnel Funnel before the step was added.
		 */
		$placed = (array) apply_filters( 'aluleth_funnels_step_placed', $placed, (int) $id, $type, $after, $funnel );
		self::save(
			$funnel_id,
			array(
				'nodes'  => isset( $placed['nodes'] ) ? (array) $placed['nodes'] : $nodes,
				'edges'  => isset( $placed['edges'] ) ? (array) $placed['edges'] : $edges,
				'routes' => isset( $placed['routes'] ) ? (array) $placed['routes'] : $funnel['routes'],
			)
		);
		return (int) $id;
	}

	/**
	 * Deletes a step; the step before it then leads to the step after it.
	 *
	 * @param int $id Step id.
	 * @return bool
	 */
	public static function delete_step( $id ) {
		$step = self::step( $id );
		if ( ! $step ) {
			return false;
		}
		$funnel = self::get( $step['funnel'] );
		if ( $funnel ) {
			$edges = $funnel['edges'];
			$next  = isset( $edges[ $step['id'] ] ) ? $edges[ $step['id'] ] : 0;
			unset( $edges[ $step['id'] ] );
			foreach ( $edges as $from => $to ) {
				if ( $to === $step['id'] ) {
					if ( $next ) {
						$edges[ $from ] = $next;
					} else {
						unset( $edges[ $from ] );
					}
				}
			}
			$nodes  = $funnel['nodes'];
			$routes = $funnel['routes'];
			unset( $nodes[ $step['id'] ], $routes[ $step['id'] ] );
			foreach ( $routes as $from => $answers ) {
				foreach ( $answers as $answer => $to ) {
					if ( $to === $step['id'] ) {
						unset( $routes[ $from ][ $answer ] );
					}
				}
			}
			self::save(
				$funnel['id'],
				array(
					'nodes'  => $nodes,
					'edges'  => $edges,
					'routes' => array_filter( $routes ),
				)
			);
		}
		foreach ( self::versions_of( $step['id'] ) as $version ) {
			Stats::forget_step( $version );
			wp_delete_post( $version, true );
		}
		Stats::forget_step( $step['id'] );
		return (bool) wp_delete_post( $step['id'], true );
	}

	/**
	 * Sets which step comes after a step (0: none).
	 *
	 * @param int $from Step id.
	 * @param int $to   Next step id (same funnel) or 0.
	 * @return true|\WP_Error
	 */
	public static function link( $from, $to ) {
		$step = self::step( $from );
		$next = $to ? self::step( $to ) : null;
		if ( ! $step || ( $to && ( ! $next || $next['funnel'] !== $step['funnel'] || $next['id'] === $step['id'] ) ) ) {
			return new \WP_Error( 'alfn_link', __( 'These steps can not be joined.', 'aluleth-funnels' ) );
		}
		$funnel    = self::get( $step['funnel'] );
		$edges     = $funnel['edges'];
		$routes_on = Upsell::routes_on();
		if ( $to ) {
			// No loops: the next step must not lead back here.
			if ( self::reaches( $funnel, (int) $to, $step['id'], $routes_on ) ) {
				return new \WP_Error( 'alfn_loop', __( 'This would send buyers round in a circle.', 'aluleth-funnels' ) );
			}
			$edges[ $step['id'] ] = (int) $to;
		} else {
			unset( $edges[ $step['id'] ] );
		}
		$data = array( 'edges' => $edges );
		if ( ! $routes_on && $funnel['routes'] ) {
			// Routes kept from Aluleth Funnels Pro never make a circle with the new
			// links: they are put back one by one, each only if no circle comes.
			$check = array_merge(
				$funnel,
				array(
					'edges'  => $edges,
					'routes' => array(),
				)
			);
			foreach ( $funnel['routes'] as $from => $answers ) {
				foreach ( $answers as $answer => $target ) {
					if ( ! self::reaches( $check, (int) $target, (int) $from ) ) {
						$check['routes'][ (int) $from ][ $answer ] = (int) $target;
					}
				}
			}
			$data['routes'] = $check['routes'];
		}
		self::save( $funnel['id'], $data );
		return true;
	}

	/**
	 * Whether a step leads (through next steps and routes) to another step.
	 *
	 * @param array $funnel Funnel data.
	 * @param int   $from   Step id.
	 * @param int   $target Step id.
	 * @param bool  $routes Whether routes count.
	 * @return bool
	 */
	public static function reaches( array $funnel, $from, $target, $routes = true ) {
		$todo = array( (int) $from );
		$seen = array();
		while ( $todo ) {
			$at = array_pop( $todo );
			if ( $at === (int) $target ) {
				return true;
			}
			if ( isset( $seen[ $at ] ) ) {
				continue;
			}
			$seen[ $at ] = true;
			if ( isset( $funnel['edges'][ $at ] ) ) {
				$todo[] = (int) $funnel['edges'][ $at ];
			}
			foreach ( $routes && isset( $funnel['routes'][ $at ] ) ? $funnel['routes'][ $at ] : array() as $to ) {
				$todo[] = (int) $to;
			}
		}
		return false;
	}

	/**
	 * Steps that lead straight to a step (by their next step, or by a
	 * route when routes are on).
	 *
	 * @param array $funnel Funnel data.
	 * @param int   $id     Step id.
	 * @return int[]
	 */
	public static function sources( array $funnel, $id ) {
		$out = self::before( $funnel, $id );
		if ( Upsell::routes_on() ) {
			foreach ( $funnel['routes'] as $from => $answers ) {
				if ( in_array( (int) $id, array_map( 'intval', $answers ), true ) ) {
					$out[] = (int) $from;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Sets where an offer's buyers go after an answer (0: the next step).
	 *
	 * @param int    $from   Offer step id.
	 * @param string $answer no or failed.
	 * @param int    $to     Step id (same funnel) or 0.
	 * @return true|\WP_Error
	 */
	public static function route( $from, $answer, $to ) {
		$step = self::step( $from );
		$next = $to ? self::step( $to ) : null;
		if ( ! $step || ! in_array( $answer, self::answers_of( $step ), true ) || ( $to && ( ! $next || $next['funnel'] !== $step['funnel'] || $next['id'] === $step['id'] ) ) ) {
			return new \WP_Error( 'alfn_link', __( 'These steps can not be joined.', 'aluleth-funnels' ) );
		}
		$funnel = self::get( $step['funnel'] );
		$routes = $funnel['routes'];
		if ( $to ) {
			if ( self::reaches( $funnel, (int) $to, $step['id'] ) ) {
				return new \WP_Error( 'alfn_loop', __( 'This would send buyers round in a circle.', 'aluleth-funnels' ) );
			}
			$routes[ $step['id'] ][ $answer ] = (int) $to;
		} else {
			unset( $routes[ $step['id'] ][ $answer ] );
		}
		self::save( $funnel['id'], array( 'routes' => array_filter( $routes ) ) );
		return true;
	}

	/**
	 * Step that comes after a step (0: none).
	 *
	 * @param int $id Step id.
	 * @return int
	 */
	public static function next( $id ) {
		$step = self::step( $id );
		if ( ! $step ) {
			return 0;
		}
		$funnel = self::get( $step['funnel'] );
		$base   = self::base_id( $step );
		return $funnel && isset( $funnel['edges'][ $base ] ) ? (int) $funnel['edges'][ $base ] : 0;
	}

	/**
	 * The step a step stands for in the funnel: itself, or the step it is a
	 * version of (A/B tests).
	 *
	 * @param array|int $step Step data or id.
	 * @return int
	 */
	public static function base_id( $step ) {
		$step = is_array( $step ) ? $step : self::step( (int) $step );
		if ( ! $step ) {
			return 0;
		}
		return ! empty( $step['variant_of'] ) ? (int) $step['variant_of'] : (int) $step['id'];
	}

	/**
	 * Versions of a step (A/B tests), every status.
	 *
	 * @param int $id Step id.
	 * @return int[]
	 */
	public static function versions_of( $id ) {
		$id = (int) $id;
		if ( ! $id ) {
			return array();
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Types::STEP,
					'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
					'post_parent'    => $id,
					'posts_per_page' => -1,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			)
		);
	}

	/**
	 * Steps that lead to a step.
	 *
	 * @param array $funnel Funnel data.
	 * @param int   $id     Step id.
	 * @return int[]
	 */
	public static function before( array $funnel, $id ) {
		return array_map( 'intval', array_keys( $funnel['edges'], (int) $id, true ) );
	}

	/**
	 * Steps in path order: from the first step (one nothing leads to), then
	 * the steps outside the path.
	 *
	 * @param array $funnel Funnel data.
	 * @return int[]
	 */
	public static function path( array $funnel ) {
		$targets = array_flip( array_values( $funnel['edges'] ) );
		$starts  = array();
		foreach ( array_keys( $funnel['nodes'] ) as $sid ) {
			if ( ! isset( $targets[ $sid ] ) ) {
				$starts[] = (int) $sid;
			}
		}
		usort(
			$starts,
			static function ( $a, $b ) use ( $funnel ) {
				return $funnel['nodes'][ $a ]['x'] <=> $funnel['nodes'][ $b ]['x'];
			}
		);
		$out = array();
		foreach ( $starts as $at ) {
			while ( $at && ! isset( $out[ $at ] ) ) {
				$out[ $at ] = true;
				$at         = isset( $funnel['edges'][ $at ] ) ? (int) $funnel['edges'][ $at ] : 0;
			}
		}
		foreach ( array_keys( $funnel['nodes'] ) as $sid ) {
			$out[ (int) $sid ] = true;
		}
		return array_map( 'intval', array_keys( $out ) );
	}

	/**
	 * First step of a funnel (where its link goes).
	 *
	 * @param array $funnel Funnel data.
	 * @return int
	 */
	public static function first( array $funnel ) {
		$path = self::path( $funnel );
		return $path ? (int) $path[0] : 0;
	}

	/**
	 * Address of a step.
	 *
	 * @param int   $id   Step id.
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function url( $id, array $args = array() ) {
		// A version of a step (A/B tests) is shown at its step's address.
		$parent = (int) wp_get_post_parent_id( (int) $id );
		if ( $parent && Types::STEP === get_post_type( $parent ) ) {
			$id = $parent;
		}
		$url = (string) get_permalink( (int) $id );
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/**
	 * Whether visitors can see a funnel (it is live).
	 *
	 * @param int $id Funnel id.
	 * @return bool
	 */
	public static function is_live( $id ) {
		return 'publish' === get_post_status( (int) $id );
	}

	/**
	 * Turns a funnel on or off.
	 *
	 * @param int  $id Funnel id.
	 * @param bool $on Live.
	 * @return void
	 */
	public static function set_live( $id, $on ) {
		wp_update_post(
			array(
				'ID'          => (int) $id,
				'post_status' => $on ? 'publish' : 'draft',
			)
		);
		// Step pages of a funnel that is off are private (only the team sees them).
		foreach ( self::step_ids( $id ) as $sid ) {
			self::step_status( $sid, $on ? 'publish' : 'private' );
			foreach ( self::versions_of( $sid ) as $version ) {
				// Pages kept aside after a test stay drafts.
				if ( ! get_post_meta( $version, '_alfn_archived', true ) ) {
					self::step_status( $version, $on ? 'publish' : 'private' );
				}
			}
		}
	}

	/**
	 * Changes only the status of a step page (its content is not saved again,
	 * so nothing is filtered out of it for people without the unfiltered_html right).
	 *
	 * @param int    $id     Step id.
	 * @param string $status publish or private.
	 * @return void
	 */
	public static function step_status( $id, $status ) {
		global $wpdb;
		$post = get_post( (int) $id );
		if ( ! $post || $post->post_status === $status ) {
			return;
		}
		$old = $post->post_status;
		$wpdb->update( $wpdb->posts, array( 'post_status' => $status ), array( 'ID' => $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $post->ID );
		wp_transition_post_status( $status, $old, get_post( $post->ID ) );
	}

	/**
	 * Copies a funnel with its steps (the copy is a draft).
	 *
	 * @param int $id Funnel id.
	 * @return int New funnel id (0 on failure).
	 */
	public static function duplicate( $id ) {
		$funnel = self::get( $id );
		if ( ! $funnel ) {
			return 0;
		}
		/* translators: %s: funnel name. */
		$copy = self::create( sprintf( __( '%s (copy)', 'aluleth-funnels' ), $funnel['title'] ), $funnel['store'], $funnel['builder'] );
		if ( ! $copy ) {
			return 0;
		}
		// Builders of the Pro add-on (Bricks…) are kept as they are.
		self::save( $copy, array( 'builder' => $funnel['builder'] ) );
		$map = array();
		foreach ( self::path( $funnel ) as $sid ) {
			$post = get_post( $sid );
			$step = self::step( $sid );
			$new  = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => Types::STEP,
						'post_status'  => 'private',
						'post_parent'  => $copy,
						'post_title'   => $post->post_title,
						'post_name'    => $post->post_name . '-copy',
						'post_content' => $post->post_content,
					)
				),
				true
			);
			if ( is_wp_error( $new ) ) {
				continue;
			}
			$map[ $sid ] = (int) $new;
			update_post_meta( (int) $new, self::STEP_META, wp_slash( get_post_meta( $sid, self::STEP_META, true ) ) );
			update_post_meta( (int) $new, '_aluleth_step_layout', $step['layout'] );
			foreach ( array( '_elementor_data', '_elementor_edit_mode', '_elementor_template_type', '_elementor_page_settings', '_aluleth_step_builder' ) as $key ) {
				$value = get_post_meta( $sid, $key, true );
				if ( '' !== $value && null !== $value ) {
					update_post_meta( (int) $new, $key, wp_slash( $value ) );
				}
			}
			/**
			 * Fires when a step was copied with its funnel (a builder copies its own data).
			 *
			 * @param int $new_id Id of the copy.
			 * @param int $old_id Id of the step copied.
			 */
			do_action( 'aluleth_funnels_step_copied', (int) $new, (int) $sid );
		}
		$nodes = array();
		$edges = array();
		foreach ( $funnel['nodes'] as $sid => $xy ) {
			if ( isset( $map[ $sid ] ) ) {
				$nodes[ $map[ $sid ] ] = $xy;
			}
		}
		foreach ( $funnel['edges'] as $from => $to ) {
			if ( isset( $map[ $from ], $map[ $to ] ) ) {
				$edges[ $map[ $from ] ] = $map[ $to ];
			}
		}
		$routes = array();
		foreach ( $funnel['routes'] as $from => $answers ) {
			foreach ( $answers as $answer => $to ) {
				if ( isset( $map[ $from ], $map[ $to ] ) ) {
					$routes[ $map[ $from ] ][ $answer ] = $map[ $to ];
				}
			}
		}
		self::save(
			$copy,
			array(
				'nodes'  => $nodes,
				'edges'  => $edges,
				'routes' => $routes,
			)
		);
		return $copy;
	}

	/**
	 * Deletes a funnel, its steps and their numbers (orders stay in the store).
	 *
	 * @param int $id Funnel id.
	 * @return bool
	 */
	public static function delete( $id ) {
		$funnel = self::get( $id );
		if ( ! $funnel ) {
			return false;
		}
		foreach ( self::step_ids( $funnel['id'] ) as $sid ) {
			foreach ( self::versions_of( $sid ) as $version ) {
				wp_delete_post( $version, true );
			}
			Stats::forget_step( $sid );
			wp_delete_post( $sid, true );
		}
		Stats::forget_funnel( $funnel['id'] );
		return (bool) wp_delete_post( $funnel['id'], true );
	}
}
