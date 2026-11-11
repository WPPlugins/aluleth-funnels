<?php
/**
 * A funnel: the canvas (steps and arrows with their numbers), the panel of
 * the selected step, the steps you can add, and the same steps as a list.
 *
 * Works without JavaScript: steps are links, panels are forms; with it,
 * steps open without reloading and can be dragged (or moved with the arrow keys).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Screen_Canvas.
 */
final class Screen_Canvas {

	/**
	 * Step card size on the canvas (the arrows join the cards at PORT_Y).
	 */
	const NODE_W = 228;
	const NODE_H = 300;
	const PORT_Y = 150;

	/**
	 * Colours of each kind of step (band, band text, mark).
	 *
	 * @param string $type Step type.
	 * @return array{0: string, 1: string}
	 */
	public static function band( $type ) {
		$bands = array(
			'sales'    => array( '#2F5BEA', '#FFFFFF' ),
			'optin'    => array( '#5B36F2', '#FFFFFF' ),
			'checkout' => array( '#0E1116', '#FFFFFF' ),
			'upsell'   => array( '#FF6A1F', '#0E1116' ),
			'thankyou' => array( '#3A4150', '#FFFFFF' ),
		);
		/**
		 * Colours of the step cards on the canvas (Aluleth Funnels Pro adds its kinds).
		 *
		 * @param array $bands Type => band colour, text colour.
		 */
		$bands = (array) apply_filters( 'aluleth_funnels_step_bands', $bands );
		return isset( $bands[ $type ] ) ? $bands[ $type ] : array( '#6B7280', '#FFFFFF' );
	}

	/**
	 * Letter of a kind of step (in the palette and on the cards).
	 *
	 * @param string $type Step type.
	 * @return string
	 */
	public static function letter( $type ) {
		$label = Funnels::type_short( $type );
		$first = Text::cut( $label, 1 );
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $first, 'UTF-8' ) : strtoupper( $first );
	}

	/**
	 * Path of an arrow between two steps.
	 *
	 * @param array $a From x, y.
	 * @param array $b To x, y.
	 * @return string SVG path.
	 */
	public static function arrow( array $a, array $b ) {
		$x1 = $a['x'] + self::NODE_W;
		$y1 = $a['y'] + self::PORT_Y;
		$x2 = $b['x'] - 8;
		$y2 = $b['y'] + self::PORT_Y;
		if ( $x2 < $x1 + 20 ) {
			// The next step is to the left or under: go round below.
			$down = max( $y1, $y2 ) + self::NODE_H - self::PORT_Y + 40;
			return sprintf( 'M%d %d C%d %d %d %d %d %d S%d %d %d %d', $x1, $y1, $x1 + 60, $y1, $x1 + 60, $down, ( $x1 + $x2 ) / 2, $down, $x2 - 60, $y2, $x2, $y2 );
		}
		$dx = max( 40, abs( $x2 - $x1 ) / 2 );
		return sprintf( 'M%d %d C%d %d %d %d %d %d', $x1, $y1, $x1 + $dx, $y1, $x2 - $dx, $y2, $x2, $y2 );
	}

	/**
	 * Middle of an arrow (where its number and its + go).
	 *
	 * @param array $a From x, y.
	 * @param array $b To x, y.
	 * @return array{x: int, y: int}
	 */
	public static function middle( array $a, array $b ) {
		$x1 = $a['x'] + self::NODE_W;
		$x2 = $b['x'];
		if ( $x2 < $x1 + 20 ) {
			return array(
				'x' => (int) ( ( $x1 + $x2 ) / 2 ),
				'y' => (int) ( max( $a['y'], $b['y'] ) + self::NODE_H + 40 ),
			);
		}
		return array(
			'x' => (int) ( ( $x1 + $x2 ) / 2 ),
			'y' => (int) ( ( $a['y'] + $b['y'] ) / 2 + self::PORT_Y ),
		);
	}

	/**
	 * Number on an arrow: the share of the step's visitors who went on.
	 *
	 * @param array $step Step the arrow leaves.
	 * @param array $s    Its numbers.
	 * @return string
	 */
	private static function edge_label( array $step, array $s ) {
		/**
		 * Number on the main arrow of a step (null: the plugin's own).
		 *
		 * @param string|null $label Label.
		 * @param array       $step  Step the arrow leaves.
		 * @param array       $s     Its numbers.
		 */
		$own = apply_filters( 'aluleth_funnels_edge_label', null, $step, $s );
		if ( is_string( $own ) ) {
			return $own;
		}
		if ( ! $s['visits'] ) {
			// No visit yet: the arrow says what it counts.
			if ( 'checkout' === $step['type'] ) {
				return __( 'Paid', 'aluleth-funnels' );
			}
			if ( Upsell::is_offer( $step ) ) {
				return __( 'Took it', 'aluleth-funnels' );
			}
			return 'optin' === $step['type'] ? __( 'Signed up', 'aluleth-funnels' ) : __( 'Go on', 'aluleth-funnels' );
		}
		$pct = Admin::pct( $s['conversions'], $s['visits'] );
		if ( 'checkout' === $step['type'] ) {
			/* translators: %s: percentage. */
			return sprintf( __( '%s paid', 'aluleth-funnels' ), $pct );
		}
		if ( Upsell::is_offer( $step ) ) {
			/* translators: %s: percentage. */
			return sprintf( __( '%s took it', 'aluleth-funnels' ), $pct );
		}
		if ( 'optin' === $step['type'] ) {
			/* translators: %s: percentage. */
			return sprintf( __( '%s signed up', 'aluleth-funnels' ), $pct );
		}
		return $pct;
	}

	/**
	 * The page drawing of a step (its template look, or the starter page).
	 *
	 * @param array $step Step.
	 * @return string
	 */
	public static function thumb( array $step ) {
		if ( ! Funnels::has_page( $step ) ) {
			/**
			 * Drawing on the card of a step without a page (escaped SVG or HTML).
			 *
			 * @param string $html Drawing.
			 * @param array  $step Step.
			 */
			return (string) apply_filters( 'aluleth_funnels_node_thumb', '', $step );
		}
		$look = Look::of_step( $step['id'] );
		if ( $look ) {
			return Mini::page( $look['sections'] ? $look['sections'] : Mini::starter_kinds( $step['type'] ), $look['colors'] );
		}
		return Mini::page( Mini::starter_kinds( $step['type'] ), Look::palettes()['ink']['colors'] );
	}

	/**
	 * Forms that add a step of each kind after a step (in a menu).
	 *
	 * @param array  $funnel Funnel.
	 * @param int    $after  Step it comes after.
	 * @param string $list_class Class of the list.
	 * @return void
	 */
	private static function add_forms( array $funnel, $after, $list_class ) {
		echo '<ul class="' . esc_attr( $list_class ) . '">';
		foreach ( Funnels::addable() as $type => $info ) {
			$band = self::band( $type );
			echo '<li><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			Admin::fields_e( 'add_step' );
			echo '<input type="hidden" name="funnel" value="' . esc_attr( (string) $funnel['id'] ) . '"><input type="hidden" name="type" value="' . esc_attr( $type ) . '"><input type="hidden" name="after" value="' . esc_attr( (string) $after ) . '">';
			echo '<button type="submit"><span class="alfn-letter" aria-hidden="true" style="' . esc_attr( 'background:' . $band[0] . ';color:' . $band[1] ) . '">' . esc_html( self::letter( $type ) ) . '</span>' . esc_html( $info['label'] ) . '</button>';
			echo '</form></li>';
		}
		echo '</ul>';
	}

	/**
	 * Renders the screen.
	 *
	 * @param int $id Funnel id.
	 * @return void
	 */
	public static function render( $id ) {
		$funnel = Funnels::get( $id );
		if ( ! $funnel ) {
			echo '<p>' . esc_html__( 'This funnel no longer exists.', 'aluleth-funnels' ) . ' <a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Back to the funnels', 'aluleth-funnels' ) . '</a></p>';
			return;
		}
		$period = Admin::period();
		$since  = Stats::since( $period );
		$n      = Screen_List::numbers( $funnel, $since );
		$path   = Funnels::path( $funnel );
		$steps  = array();
		foreach ( $path as $sid ) {
			$step = Funnels::step( $sid );
			if ( $step ) {
				$steps[ $sid ] = $step;
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only choice of a panel.
		$selected = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 0;
		if ( ! isset( $steps[ $selected ] ) ) {
			$selected = $path ? (int) $path[0] : 0;
		}
		$store    = Stores::get( $funnel['store'] );
		$first    = Funnels::first( $funnel );
		$problem  = Actions::problem( $funnel );
		$builders = Library::builders();
		$added    = array_sum( array_column( Orders::bumps( $funnel['id'], $since ), 'added' ) ) + Orders::offers( $funnel['id'], $since );
		$width    = 1100;
		$height   = 640;
		foreach ( $funnel['nodes'] as $xy ) {
			$width  = max( $width, $xy['x'] + self::NODE_W + 160 );
			$height = max( $height, $xy['y'] + self::NODE_H + 140 );
		}
		$data = array(
			'funnel' => $funnel['id'],
			'edges'  => array(),
			'w'      => self::NODE_W,
			'h'      => self::NODE_H,
			'port'   => self::PORT_Y,
			'gap'    => Funnels::GAP_X,
			'startX' => Funnels::START_X,
			'startY' => Funnels::START_Y,
			'path'   => array_map( 'intval', $path ),
		);
		foreach ( $funnel['edges'] as $from => $to ) {
			$data['edges'][] = array( (int) $from, (int) $to );
		}
		$zero   = array(
			'visits'      => 0,
			'conversions' => 0,
			'revenue'     => 0,
		);
		$routes = array();
		if ( Upsell::routes_on() ) {
			foreach ( $funnel['routes'] as $from => $answers ) {
				if ( ! isset( $steps[ $from ] ) || ! Funnels::answers_of( $steps[ $from ] ) ) {
					continue;
				}
				$s = isset( $n['steps'][ $from ] ) ? $n['steps'][ $from ] + array( 'skipped' => 0 ) : $zero + array( 'skipped' => 0 );
				foreach ( $answers as $answer => $to ) {
					if ( ! isset( $steps[ $to ] ) || ! in_array( $answer, Funnels::answers_of( $steps[ $from ] ), true ) ) {
						continue;
					}
					$count = 'no' === $answer ? max( 0, $s['visits'] - $s['conversions'] ) : (int) $s['skipped'];
					/* translators: %s: number of people. */
					$label = sprintf( 'no' === $answer ? __( 'No thanks %s', 'aluleth-funnels' ) : __( 'Not charged %s', 'aluleth-funnels' ), number_format_i18n( $count ) );
					/**
					 * Label of a route arrow (an answer's own next step).
					 *
					 * @param string $label  Label.
					 * @param string $answer no or failed.
					 * @param array  $step   Step the arrow leaves.
					 * @param int    $count  People who took it.
					 */
					$label    = (string) apply_filters( 'aluleth_funnels_route_label', $label, $answer, $steps[ $from ], $count );
					$routes[] = array(
						'from'   => (int) $from,
						'to'     => (int) $to,
						'answer' => $answer,
						'label'  => $label,
					);
				}
			}
		}
		?>
		<header class="alfn-fhead">
			<div class="alfn-fhead-title">
				<a class="alfn-fhead-back" href="<?php echo esc_url( Admin::url() ); ?>"><span aria-hidden="true">‹</span><span class="screen-reader-text"><?php esc_html_e( 'Back to the funnels', 'aluleth-funnels' ); ?></span></a>
				<div>
					<div class="alfn-title-row">
						<h1 class="alfn-title"><?php echo esc_html( $funnel['title'] ); ?></h1>
						<span class="alfn-badge <?php echo $funnel['live'] ? 'alfn-badge--live' : ''; ?>"><?php echo $funnel['live'] ? esc_html__( 'Live', 'aluleth-funnels' ) : esc_html__( 'Draft', 'aluleth-funnels' ); ?></span>
						<details class="alfn-rename">
							<summary><?php esc_html_e( 'Rename', 'aluleth-funnels' ); ?></summary>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php Admin::fields_e( 'rename' ); ?>
								<input type="hidden" name="funnel" value="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
								<label class="screen-reader-text" for="alfn-rename"><?php esc_html_e( 'Funnel name', 'aluleth-funnels' ); ?></label>
								<input type="text" id="alfn-rename" name="title" value="<?php echo esc_attr( $funnel['title'] ); ?>" maxlength="190" required>
								<button type="submit" class="al-button"><?php esc_html_e( 'Save', 'aluleth-funnels' ); ?></button>
							</form>
						</details>
					</div>
					<p class="alfn-fhead-meta">
						<?php
						/* translators: 1: store, 2: page builder, 3: number of steps. */
						echo esc_html( sprintf( _n( '%1$s · %2$s · %3$d step', '%1$s · %2$s · %3$d steps', count( $steps ), 'aluleth-funnels' ), $store::label(), isset( $builders[ $funnel['builder'] ] ) ? $builders[ $funnel['builder'] ]['label'] : $funnel['builder'], count( $steps ) ) );
						?>
					</p>
				</div>
			</div>
			<div class="alfn-head-actions">
				<?php
				/**
				 * Links in the head of a funnel's canvas (Aluleth Funnels Pro: numbers).
				 *
				 * @param array $funnel Funnel.
				 */
				do_action( 'aluleth_funnels_head_links', $funnel );
				self::tracking_form( $funnel );
				?>
				<?php Admin::period_form( array( 'funnel' => $funnel['id'] ) ); ?>
				<a class="al-button al-button--ghost" href="#alfn-steps-list"><?php esc_html_e( 'Steps as a list', 'aluleth-funnels' ); ?></a>
				<?php if ( $first ) : ?>
					<a class="al-button al-button--ghost" href="<?php echo esc_url( Funnels::url( $first ) ); ?>" target="_blank" rel="noopener"><?php echo $funnel['live'] ? esc_html__( 'Open the funnel', 'aluleth-funnels' ) : esc_html__( 'Preview', 'aluleth-funnels' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'aluleth-funnels' ); ?></span></a>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php Admin::fields_e( 'live' ); ?>
					<input type="hidden" name="funnel" value="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
					<input type="hidden" name="on" value="<?php echo $funnel['live'] ? '0' : '1'; ?>">
					<button type="submit" class="alfn-live-switch <?php echo $funnel['live'] ? 'is-on' : ''; ?>"><span class="alfn-live-dot" aria-hidden="true"></span><?php echo $funnel['live'] ? esc_html__( 'Live – turn off', 'aluleth-funnels' ) : esc_html__( 'Turn on', 'aluleth-funnels' ); ?></button>
				</form>
			</div>
		</header>

		<?php if ( ! $funnel['live'] && '' !== $problem ) : ?>
			<p class="alfn-todo"><strong><?php esc_html_e( 'Before it can go live:', 'aluleth-funnels' ); ?></strong> <?php echo esc_html( $problem ); ?></p>
		<?php endif; ?>

		<div class="alfn-work">
			<section class="alfn-canvas-box" aria-label="<?php esc_attr_e( 'Funnel canvas', 'aluleth-funnels' ); ?>">
				<div class="alfn-strip">
					<span class="alfn-strip-period">
						<?php
						/* translators: %s: number of days. */
						echo esc_html( sprintf( _n( 'Last %s day', 'Last %s days', (int) $period, 'aluleth-funnels' ), number_format_i18n( (int) $period ) ) );
						?>
					</span>
					<span><strong><?php echo esc_html( number_format_i18n( $n['visits'] ) ); ?></strong> <?php esc_html_e( 'visits', 'aluleth-funnels' ); ?></span>
					<?php if ( $n['checkout'] ) : ?>
						<span><strong><?php echo esc_html( Stores::money( $funnel['store'], $n['revenue'] ) ); ?></strong> <?php esc_html_e( 'revenue', 'aluleth-funnels' ); ?></span>
						<span><strong><?php echo esc_html( $n['visits'] ? Stores::money( $funnel['store'], (int) round( $n['revenue'] / $n['visits'] ) ) : '—' ); ?></strong> <?php esc_html_e( 'per visitor', 'aluleth-funnels' ); ?></span>
						<span><strong><?php echo esc_html( number_format_i18n( $n['orders'] ) ); ?></strong> <?php esc_html_e( 'orders', 'aluleth-funnels' ); ?> · <?php echo esc_html( Admin::pct( $n['orders'], $n['visits'] ) ); ?></span>
						<span><strong><?php echo esc_html( Stores::money( $funnel['store'], $added ) ); ?></strong> <?php esc_html_e( 'from bump and offer', 'aluleth-funnels' ); ?></span>
					<?php else : ?>
						<span><strong><?php echo esc_html( number_format_i18n( $n['optins'] ) ); ?></strong> <?php esc_html_e( 'sign-ups', 'aluleth-funnels' ); ?> · <?php echo esc_html( Admin::pct( $n['optins'], $n['visits'] ) ); ?></span>
					<?php endif; ?>
					<span class="alfn-strip-note"><?php esc_html_e( 'Numbers on the arrows: where people go next.', 'aluleth-funnels' ); ?></span>
				</div>
				<div class="alfn-board" data-funnel="<?php echo esc_attr( (string) wp_json_encode( $data ) ); ?>">
					<div class="alfn-stage" style="width:<?php echo (int) $width; ?>px;height:<?php echo (int) $height; ?>px">
						<svg class="alfn-edges" width="<?php echo (int) $width; ?>" height="<?php echo (int) $height; ?>" aria-hidden="true" focusable="false">
							<defs><marker id="alfn-ah" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0 0 L10 5 L0 10 z"></path></marker></defs>
							<?php foreach ( $funnel['edges'] as $from => $to ) : ?>
								<path data-from="<?php echo esc_attr( (string) $from ); ?>" data-to="<?php echo esc_attr( (string) $to ); ?>" d="<?php echo esc_attr( self::arrow( $funnel['nodes'][ $from ], $funnel['nodes'][ $to ] ) ); ?>" marker-end="url(#alfn-ah)"></path>
							<?php endforeach; ?>
							<?php foreach ( $routes as $route ) : ?>
								<path class="<?php echo esc_attr( 'alfn-route alfn-route--' . $route['answer'] ); ?>" data-from="<?php echo esc_attr( (string) $route['from'] ); ?>" data-to="<?php echo esc_attr( (string) $route['to'] ); ?>" d="<?php echo esc_attr( self::arrow( $funnel['nodes'][ $route['from'] ], $funnel['nodes'][ $route['to'] ] ) ); ?>" marker-end="url(#alfn-ah)"></path>
							<?php endforeach; ?>
						</svg>
						<?php foreach ( $routes as $route ) : ?>
							<?php $mid = self::middle( $funnel['nodes'][ $route['from'] ], $funnel['nodes'][ $route['to'] ] ); ?>
							<div class="<?php echo esc_attr( 'alfn-edge alfn-edge--route alfn-edge--' . $route['answer'] ); ?>" data-from="<?php echo esc_attr( (string) $route['from'] ); ?>" data-to="<?php echo esc_attr( (string) $route['to'] ); ?>" style="left:<?php echo (int) $mid['x']; ?>px;top:<?php echo (int) $mid['y']; ?>px">
								<span class="alfn-edge-num"><?php echo esc_html( $route['label'] ); ?></span>
							</div>
						<?php endforeach; ?>
						<?php foreach ( $funnel['edges'] as $from => $to ) : ?>
							<?php
							if ( ! isset( $steps[ $from ], $steps[ $to ] ) ) {
								continue;
							}
							$mid = self::middle( $funnel['nodes'][ $from ], $funnel['nodes'][ $to ] );
							$s   = isset( $n['steps'][ $from ] ) ? $n['steps'][ $from ] : $zero;
							?>
							<div class="alfn-edge" data-from="<?php echo esc_attr( (string) $from ); ?>" data-to="<?php echo esc_attr( (string) $to ); ?>" style="left:<?php echo (int) $mid['x']; ?>px;top:<?php echo (int) $mid['y']; ?>px">
								<span class="alfn-edge-num"><?php echo esc_html( self::edge_label( $steps[ $from ], $s ) ); ?></span>
								<details class="alfn-edge-add">
									<summary>
										<span aria-hidden="true">+</span>
										<span class="screen-reader-text">
											<?php
											/* translators: 1: step name, 2: step name. */
											echo esc_html( sprintf( __( 'Add a step between %1$s and %2$s', 'aluleth-funnels' ), $steps[ $from ]['title'], $steps[ $to ]['title'] ) );
											?>
										</span>
									</summary>
									<?php self::add_forms( $funnel, (int) $from, 'alfn-add-menu' ); ?>
								</details>
							</div>
						<?php endforeach; ?>
						<?php foreach ( $steps as $sid => $step ) : ?>
							<?php
							$xy       = $funnel['nodes'][ $sid ];
							$s        = isset( $n['steps'][ $sid ] ) ? $n['steps'][ $sid ] : $zero;
							$band     = self::band( $step['type'] );
							$stats    = self::card_stats( $funnel, $step, $s );
							$node_url = Admin::funnel_url(
								$funnel['id'],
								array(
									'step'   => $sid,
									'period' => $period,
								)
							);
							?>
							<?php
							/**
							 * More classes of a step's card on the canvas (Aluleth Funnels Pro: a step under A/B test).
							 *
							 * @param string[] $classes Classes.
							 * @param array    $step    Step.
							 */
							$node_classes = implode( ' ', array_map( 'sanitize_html_class', (array) apply_filters( 'aluleth_funnels_node_classes', array(), $step ) ) );
							?>
							<article class="alfn-node alfn-node--<?php echo esc_attr( $step['type'] ); ?> <?php echo $sid === $selected ? 'is-selected' : ''; ?> <?php echo esc_attr( $node_classes ); ?>" data-id="<?php echo esc_attr( (string) $sid ); ?>" style="left:<?php echo (int) $xy['x']; ?>px;top:<?php echo (int) $xy['y']; ?>px">
								<div class="alfn-node-band" style="<?php echo esc_attr( 'background:' . $band[0] . ';color:' . $band[1] ); ?>">
									<span class="alfn-node-type"><span class="alfn-letter" aria-hidden="true"><?php echo esc_html( self::letter( $step['type'] ) ); ?></span><?php echo esc_html( Funnels::type_short( $step['type'] ) ); ?></span>
									<?php if ( (int) $sid === (int) $first ) : ?>
										<span class="alfn-node-tag"><?php esc_html_e( 'Start', 'aluleth-funnels' ); ?></span>
									<?php elseif ( ! isset( $funnel['edges'][ $sid ] ) ) : ?>
										<span class="alfn-node-tag"><?php esc_html_e( 'End', 'aluleth-funnels' ); ?></span>
									<?php endif; ?>
								</div>
								<a class="alfn-node-open" href="<?php echo esc_url( $node_url ); ?>" <?php echo $sid === $selected ? 'aria-current="true"' : ''; ?>>
									<span class="alfn-node-thumb">
									<?php
									Admin::css( true );
									echo wp_kses( self::thumb( $step ), Admin::allowed() );
									Admin::css( false );
									?>
									</span>
									<strong class="alfn-node-title"><?php echo esc_html( $step['title'] ); ?></strong>
									<span class="screen-reader-text"><?php esc_html_e( 'Open the settings of this step', 'aluleth-funnels' ); ?></span>
								</a>
								<dl class="alfn-node-stats">
									<?php foreach ( $stats as $pair ) : ?>
										<div><dt><?php echo esc_html( $pair[0] ); ?></dt><dd><?php echo esc_html( $pair[1] ); ?></dd></div>
									<?php endforeach; ?>
								</dl>
								<?php
								/**
								 * More on a step's card (Aluleth Funnels Pro: the A/B test so far).
								 *
								 * @param array $step   Step.
								 * @param array $funnel Funnel.
								 */
								do_action( 'aluleth_funnels_node_extra', $step, $funnel );
								?>
								<?php if ( Funnels::has_page( $step ) ) : ?>
								<div class="alfn-node-actions">
									<a class="alfn-node-edit" href="<?php echo esc_url( Admin::edit_url( $sid ) ); ?>"><?php esc_html_e( 'Edit page', 'aluleth-funnels' ); ?><span class="screen-reader-text"> <?php echo esc_html( $step['title'] ); ?></span></a>
									<a class="alfn-node-design" href="
									<?php
									echo esc_url(
										Admin::url(
											array(
												'view' => 'designs',
												'step' => $sid,
											)
										)
									);
									?>
																		"><?php esc_html_e( 'Design', 'aluleth-funnels' ); ?><span class="screen-reader-text"> <?php echo esc_html( $step['title'] ); ?></span></a>
								</div>
								<?php endif; ?>
							</article>
						<?php endforeach; ?>
						<?php if ( ! $steps ) : ?>
							<p class="alfn-board-empty"><?php esc_html_e( 'No step yet. Drag one from the list on the left, or click it.', 'aluleth-funnels' ); ?></p>
						<?php endif; ?>
					</div>
				</div>

				<aside class="alfn-palette" aria-label="<?php esc_attr_e( 'Steps you can add', 'aluleth-funnels' ); ?>">
					<h2><?php esc_html_e( 'Add a step', 'aluleth-funnels' ); ?></h2>
					<p class="al-help alfn-palette-help"><?php esc_html_e( 'Drag it onto the canvas, or click it: it goes after the selected step.', 'aluleth-funnels' ); ?></p>
					<?php foreach ( Funnels::addable() as $type => $info ) : ?>
						<?php $band = self::band( $type ); ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php Admin::fields_e( 'add_step' ); ?>
							<input type="hidden" name="funnel" value="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
							<input type="hidden" name="type" value="<?php echo esc_attr( $type ); ?>">
							<input type="hidden" name="after" value="<?php echo esc_attr( (string) $selected ); ?>" class="alfn-after">
							<input type="hidden" name="x" value="" class="alfn-drop-x">
							<input type="hidden" name="y" value="" class="alfn-drop-y">
							<button type="submit" class="alfn-add alfn-add--<?php echo esc_attr( $type ); ?>" data-type="<?php echo esc_attr( $type ); ?>">
								<span class="alfn-letter" aria-hidden="true" style="<?php echo esc_attr( 'background:' . $band[0] . ';color:' . $band[1] ); ?>"><?php echo esc_html( self::letter( $type ) ); ?></span>
								<span><strong><?php echo esc_html( $info['label'] ); ?></strong><small><?php echo esc_html( $info['help'] ); ?></small></span>
							</button>
						</form>
					<?php endforeach; ?>
					<?php
					/**
					 * Note under the steps that can be added (empty: none).
					 *
					 * @param string $note Note.
					 */
					$palette_note = (string) apply_filters( 'aluleth_funnels_palette_note', '' );
					?>
					<?php if ( '' !== $palette_note ) : ?>
						<p class="alfn-palette-pro"><?php echo esc_html( $palette_note ); ?></p>
					<?php endif; ?>
				</aside>

				<div class="alfn-tools" hidden>
					<button type="button" class="alfn-tool" data-zoom="-1" aria-label="<?php esc_attr_e( 'Zoom out', 'aluleth-funnels' ); ?>">−</button>
					<span class="alfn-zoom-pct" aria-live="polite">100%</span>
					<button type="button" class="alfn-tool" data-zoom="1" aria-label="<?php esc_attr_e( 'Zoom in', 'aluleth-funnels' ); ?>">+</button>
					<span class="alfn-tools-sep" aria-hidden="true"></span>
					<button type="button" class="alfn-tool" data-zoom="0"><?php esc_html_e( 'Fit', 'aluleth-funnels' ); ?></button>
					<button type="button" class="alfn-tool" data-tidy="1"><?php esc_html_e( 'Tidy up', 'aluleth-funnels' ); ?></button>
					<button type="button" class="alfn-tool" data-undo="1" disabled><?php esc_html_e( 'Undo', 'aluleth-funnels' ); ?></button>
				</div>
				<div class="alfn-map" hidden aria-hidden="true"><div class="alfn-map-in"></div><span class="alfn-map-view"></span></div>
				<p class="alfn-live-msg screen-reader-text" role="status" aria-live="polite"></p>
			</section>

			<div class="alfn-panels">
				<?php foreach ( $steps as $sid => $step ) : ?>
					<?php self::panel( $funnel, $step, $steps, isset( $n['steps'][ $sid ] ) ? $n['steps'][ $sid ] : null, $sid === $selected ); ?>
				<?php endforeach; ?>
			</div>
		</div>
		<p class="alfn-canvas-help al-help"><?php esc_html_e( 'Drag a step to move it. With the keyboard: Tab to a step, arrow keys to move it (Shift for bigger moves), Enter to open it.', 'aluleth-funnels' ); ?></p>

		<section class="alfn-box alfn-steps-table" id="alfn-steps-list">
			<h2><?php esc_html_e( 'Steps as a list', 'aluleth-funnels' ); ?></h2>
			<div class="alfn-table-wrap">
				<table class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Step', 'aluleth-funnels' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Kind', 'aluleth-funnels' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Visits', 'aluleth-funnels' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Went on or bought', 'aluleth-funnels' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Revenue', 'aluleth-funnels' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Next step', 'aluleth-funnels' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $steps as $sid => $step ) : ?>
						<?php
						$s    = isset( $n['steps'][ $sid ] ) ? $n['steps'][ $sid ] : $zero;
						$next = isset( $funnel['edges'][ $sid ] ) && isset( $steps[ $funnel['edges'][ $sid ] ] ) ? $steps[ $funnel['edges'][ $sid ] ]['title'] : '—';
						if ( Upsell::routes_on() && Funnels::answers_of( $step ) ) {
							$route_names = array(
								/* translators: %s: step name. */
								'no'     => __( 'if no: %s', 'aluleth-funnels' ),
								/* translators: %s: step name. */
								'failed' => __( 'if not charged: %s', 'aluleth-funnels' ),
							);
							foreach ( Funnels::answers_of( $step ) as $answer ) {
								$to = isset( $funnel['routes'][ $sid ][ $answer ] ) ? (int) $funnel['routes'][ $sid ][ $answer ] : 0;
								if ( $to && isset( $steps[ $to ] ) ) {
									$next .= ' · ' . sprintf( $route_names[ $answer ], $steps[ $to ]['title'] );
								}
							}
						}
						?>
						<tr>
							<td><a href="<?php echo esc_url( Admin::funnel_url( $funnel['id'], array( 'step' => $sid ) ) ); ?>"><?php echo esc_html( $step['title'] ); ?></a></td>
							<td><?php echo esc_html( Funnels::type_short( $step['type'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $s['visits'] ) ); ?></td>
							<td><?php echo 'thankyou' === $step['type'] ? '—' : esc_html( number_format_i18n( $s['conversions'] ) . ' · ' . Admin::pct( $s['conversions'], $s['visits'] ) ); ?></td>
							<td><?php echo 'checkout' === $step['type'] || Upsell::is_offer( $step ) ? esc_html( Stores::money( $funnel['store'], $s['revenue'] ) ) : '—'; ?></td>
							<td><?php echo esc_html( $next ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-danger" data-confirm="1">
				<?php Admin::fields_e( 'delete' ); ?>
				<input type="hidden" name="funnel" value="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
				<button type="submit" class="al-button al-button--ghost alfn-delete"><?php esc_html_e( 'Delete this funnel', 'aluleth-funnels' ); ?></button>
				<span class="al-help"><?php esc_html_e( 'Its pages and numbers are deleted; orders stay in your store.', 'aluleth-funnels' ); ?></span>
			</form>
		</section>
		<?php
	}

	/**
	 * Three numbers of a step card.
	 *
	 * @param array $funnel Funnel.
	 * @param array $step   Step.
	 * @param array $s      Numbers.
	 * @return array[] Label, value.
	 */
	private static function card_stats( array $funnel, array $step, array $s ) {
		/**
		 * Numbers on a step's card (null: the plugin's own).
		 *
		 * @param array[]|null $stats  Label, value pairs.
		 * @param array        $step   Step.
		 * @param array        $s      Its numbers.
		 * @param array        $funnel Funnel.
		 */
		$own = apply_filters( 'aluleth_funnels_card_stats', null, $step, $s, $funnel );
		if ( is_array( $own ) ) {
			return $own;
		}
		$visits = array( __( 'Visits', 'aluleth-funnels' ), number_format_i18n( $s['visits'] ) );
		$rate   = Admin::pct( $s['conversions'], $s['visits'] );
		switch ( $step['type'] ) {
			case 'checkout':
				return array( $visits, array( __( 'Paid', 'aluleth-funnels' ), $rate ), array( __( 'Revenue', 'aluleth-funnels' ), $step['products'] || Checkout::is_store_step( $step ) ? Stores::money( $funnel['store'], $s['revenue'] ) : __( 'No product', 'aluleth-funnels' ) ) );
			case 'optin':
				return array( $visits, array( __( 'Signed up', 'aluleth-funnels' ), $rate ), array( __( 'People', 'aluleth-funnels' ), number_format_i18n( $s['conversions'] ) ) );
			case 'thankyou':
				return array( $visits, array( __( 'Kind', 'aluleth-funnels' ), __( 'End', 'aluleth-funnels' ) ), array( __( 'Layout', 'aluleth-funnels' ), 'canvas' === $step['layout'] ? __( 'Page only', 'aluleth-funnels' ) : __( 'Theme', 'aluleth-funnels' ) ) );
		}
		if ( Upsell::is_offer( $step ) ) {
			return array( array( __( 'Shown', 'aluleth-funnels' ), number_format_i18n( $s['visits'] ) ), array( __( 'Took it', 'aluleth-funnels' ), $rate ), array( __( 'Added', 'aluleth-funnels' ), $step['products'] ? Stores::money( $funnel['store'], $s['revenue'] ) : __( 'No product', 'aluleth-funnels' ) ) );
		}
		return array( $visits, array( __( 'Go on', 'aluleth-funnels' ), $rate ), array( __( 'People', 'aluleth-funnels' ), number_format_i18n( $s['conversions'] ) ) );
	}

	/**
	 * One line about a checkout step's options and bump.
	 *
	 * @param array $step Step.
	 * @return string
	 */
	private static function checkout_summary( array $step ) {
		$parts   = array();
		$parts[] = 'one' === $step['checkout']['choice'] ? __( 'Buyer chooses one product', 'aluleth-funnels' ) : __( 'Buyer gets every product', 'aluleth-funnels' );
		if ( $step['checkout']['qty'] ) {
			$parts[] = __( 'quantity can change', 'aluleth-funnels' );
		}
		$on = count( array_filter( array_slice( $step['bumps'], 0, Checkout::bump_limit() ), static fn( $b ) => ! empty( $b['on'] ) ) );
		/* translators: %d: number of order bumps on. */
		$parts[] = $on > 1 ? sprintf( _n( '%d order bump on', '%d order bumps on', $on, 'aluleth-funnels' ), $on ) : ( $on ? __( 'order bump on', 'aluleth-funnels' ) : __( 'no order bump', 'aluleth-funnels' ) );
		return implode( ' · ', $parts );
	}

	/**
	 * Settings of a one-click offer in its panel: product, price, payment methods.
	 *
	 * @param array  $funnel Funnel.
	 * @param array  $step   Offer step.
	 * @param string $uid    Id prefix.
	 * @return void
	 */
	private static function offer_fields( array $funnel, array $step, $uid ) {
		$store   = Stores::get( $funnel['store'] );
		$pid     = $step['products'] ? (int) $step['products'][0]['id'] : 0;
		$product = $pid && $store::active() ? $store::product( $pid ) : null;
		$offer   = $step['offer'];
		$value   = 'percent' === $offer['mode'] ? (string) $offer['value'] : ( 'none' === $offer['mode'] ? '' : number_format( $offer['value'] / 100, 2, '.', '' ) );
		$modes   = array(
			'none'    => __( 'Store price', 'aluleth-funnels' ),
			'percent' => __( '% off', 'aluleth-funnels' ),
			'amount'  => __( 'Amount off', 'aluleth-funnels' ),
			'fixed'   => __( 'Fixed price', 'aluleth-funnels' ),
		);
		$methods = array();
		$ready   = false;
		foreach ( method_exists( $store, 'offer_methods' ) && $store::active() ? $store::offer_methods() : array() as $method ) {
			if ( $method['ok'] ) {
				$methods[] = $method['label'];
				$ready     = true;
			}
		}
		?>
		<fieldset class="alfn-offer-set alfn-offer-product" data-funnel="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
			<legend><?php esc_html_e( 'The offer', 'aluleth-funnels' ); ?></legend>
			<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-offer-id"><?php esc_html_e( 'Product (ID)', 'aluleth-funnels' ); ?></label>
				<input type="number" id="<?php echo esc_attr( $uid ); ?>-offer-id" name="product[]" data-alfn-single="1" min="0" class="small-text" value="<?php echo esc_attr( $pid ? (string) $pid : '' ); ?>">
				<span class="alfn-single-name al-help"><?php echo esc_html( $product ? $product['label'] . ' · ' . $product['text'] : ( $pid ? __( 'Not for sale at the moment.', 'aluleth-funnels' ) : '' ) ); ?></span></p>
			<div class="alfn-search" hidden>
				<label for="<?php echo esc_attr( $uid ); ?>-offer-search"><?php esc_html_e( 'Find a product', 'aluleth-funnels' ); ?></label>
				<input type="search" id="<?php echo esc_attr( $uid ); ?>-offer-search" class="alfn-search-input" autocomplete="off" placeholder="<?php esc_attr_e( 'Name or SKU', 'aluleth-funnels' ); ?>">
				<ul class="alfn-results" aria-label="<?php esc_attr_e( 'Products found', 'aluleth-funnels' ); ?>"></ul>
				<p class="screen-reader-text alfn-results-count" role="status" aria-live="polite"></p>
			</div>
			<div class="alfn-offer-price-row">
				<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-offer-mode"><?php esc_html_e( 'Price', 'aluleth-funnels' ); ?></label>
					<select id="<?php echo esc_attr( $uid ); ?>-offer-mode" name="offer[mode]">
						<?php foreach ( $modes as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $offer['mode'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></p>
				<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-offer-value"><?php esc_html_e( 'Value', 'aluleth-funnels' ); ?></label>
					<input type="text" inputmode="decimal" id="<?php echo esc_attr( $uid ); ?>-offer-value" name="offer[value]" class="small-text" value="<?php echo esc_attr( $value ); ?>"></p>
			</div>
			<span class="al-help"><?php esc_html_e( 'A percentage, or an amount like 12.50. The offer is a separate order at this price (no tax or shipping added), refunded on its own.', 'aluleth-funnels' ); ?></span>
			<?php if ( $ready ) : ?>
				<p class="al-help">
					<?php
					/* translators: %s: payment methods (PayPal…). */
					echo esc_html( sprintf( __( 'Charged in one click with: %s. Buyers who paid another way skip this page.', 'aluleth-funnels' ), implode( ', ', $methods ) ) );
					?>
					<a href="<?php echo esc_url( Admin::url( array( 'view' => 'settings' ) ) . '#alfn-pay' ); ?>"><?php esc_html_e( 'Payment check', 'aluleth-funnels' ); ?></a>
				</p>
			<?php else : ?>
				<p class="alfn-todo">
					<?php
					/* translators: %s: store name. */
					echo esc_html( sprintf( __( 'None of your %s payment methods can charge this offer in one click yet.', 'aluleth-funnels' ), $store::label() ) );
					?>
					<a href="<?php echo esc_url( Admin::url( array( 'view' => 'settings' ) ) . '#alfn-pay' ); ?>"><?php esc_html_e( 'Payment check', 'aluleth-funnels' ); ?></a>
				</p>
			<?php endif; ?>
		</fieldset>
		<?php
	}

	/**
	 * Panel of a step (its settings form).
	 *
	 * @param array      $funnel   Funnel.
	 * @param array      $step     Step.
	 * @param array      $steps    All steps.
	 * @param array|null $s        Numbers.
	 * @param bool       $selected Shown.
	 * @return void
	 */
	private static function panel( array $funnel, array $step, array $steps, $s, $selected ) {
		$store        = Stores::get( $funnel['store'] );
		$next         = isset( $funnel['edges'][ $step['id'] ] ) ? (int) $funnel['edges'][ $step['id'] ] : 0;
		$s            = $s ? $s : array(
			'visits'      => 0,
			'conversions' => 0,
			'revenue'     => 0,
		);
		$uid          = 'alfn-p' . $step['id'];
		$checkout_url = Admin::url(
			array(
				'view' => 'checkout',
				'step' => $step['id'],
			)
		);
		?>
		<aside class="alfn-panel" id="alfn-panel-<?php echo esc_attr( (string) $step['id'] ); ?>" data-step="<?php echo esc_attr( (string) $step['id'] ); ?>" aria-label="<?php echo esc_attr( $step['title'] ); ?>" <?php echo $selected ? '' : 'hidden'; ?>>
			<p class="alfn-panel-type alfn-chip alfn-chip--<?php echo esc_attr( $step['type'] ); ?>"><?php echo esc_html( Funnels::type_short( $step['type'] ) ); ?></p>
			<h2 class="alfn-panel-title"><?php echo esc_html( $step['title'] ); ?></h2>
			<?php $page = Funnels::has_page( $step ); ?>
			<?php if ( $page ) : ?>
			<div class="alfn-panel-links">
				<a class="al-button al-button--accent" href="<?php echo esc_url( Admin::edit_url( $step['id'] ) ); ?>"><?php esc_html_e( 'Edit the page', 'aluleth-funnels' ); ?></a>
				<a class="al-button al-button--ghost" href="
				<?php
				echo esc_url(
					Admin::url(
						array(
							'view' => 'designs',
							'step' => $step['id'],
						)
					)
				);
				?>
															"><?php esc_html_e( 'Choose a design', 'aluleth-funnels' ); ?></a>
				<a class="al-button al-button--ghost" href="<?php echo esc_url( Funnels::url( $step['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'aluleth-funnels' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'aluleth-funnels' ); ?></span></a>
			</div>
			<div class="alfn-panel-stats">
				<div><span><?php esc_html_e( 'Visits', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( number_format_i18n( $s['visits'] ) ); ?></strong></div>
				<?php if ( 'thankyou' !== $step['type'] ) : ?>
					<div><span><?php echo 'checkout' === $step['type'] ? esc_html__( 'Paid orders', 'aluleth-funnels' ) : ( 'optin' === $step['type'] ? esc_html__( 'Signed up', 'aluleth-funnels' ) : ( Upsell::is_offer( $step ) ? esc_html__( 'Took the offer', 'aluleth-funnels' ) : esc_html__( 'Went on', 'aluleth-funnels' ) ) ); ?></span><strong><?php echo esc_html( number_format_i18n( $s['conversions'] ) ); ?></strong> <small><?php echo esc_html( Admin::pct( $s['conversions'], $s['visits'] ) ); ?></small></div>
				<?php endif; ?>
				<?php if ( 'checkout' === $step['type'] || Upsell::is_offer( $step ) ) : ?>
					<div><span><?php esc_html_e( 'Revenue', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( Stores::money( $funnel['store'], $s['revenue'] ) ); ?></strong></div>
				<?php endif; ?>
				<?php if ( Upsell::is_offer( $step ) && ! empty( $s['skipped'] ) ) : ?>
					<div><span><?php esc_html_e( 'Skipped (could not be charged in one click)', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( number_format_i18n( $s['skipped'] ) ); ?></strong></div>
				<?php endif; ?>
			</div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-step-form">
				<?php Admin::fields_e( 'save_step' ); ?>
				<input type="hidden" name="step" value="<?php echo esc_attr( (string) $step['id'] ); ?>">
				<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-title"><?php esc_html_e( 'Name', 'aluleth-funnels' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $uid ); ?>-title" name="title" value="<?php echo esc_attr( $step['title'] ); ?>" maxlength="190" required></p>
				<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-slug"><?php esc_html_e( 'Address', 'aluleth-funnels' ); ?></label>
					<span class="alfn-slug"><span>/<?php echo esc_html( Types::base() ); ?>/</span><input type="text" id="<?php echo esc_attr( $uid ); ?>-slug" name="slug" value="<?php echo esc_attr( $step['slug'] ); ?>" maxlength="190"></span></p>
				<?php if ( 'checkout' === $step['type'] ) : ?>
					<fieldset class="alfn-products" data-funnel="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
						<legend><?php esc_html_e( 'Products in this checkout', 'aluleth-funnels' ); ?></legend>
						<?php if ( ! $store::active() ) : ?>
							<p class="al-help">
								<?php
								/* translators: %s: store name. */
								echo esc_html( sprintf( __( '%s is not active.', 'aluleth-funnels' ), $store::label() ) );
								?>
							</p>
						<?php endif; ?>
						<ul class="alfn-lines">
							<?php foreach ( $step['products'] as $i => $line ) : ?>
								<?php $product = $store::active() ? $store::product( $line['id'] ) : null; ?>
								<li class="alfn-line">
									<input type="hidden" name="product[]" value="<?php echo esc_attr( (string) $line['id'] ); ?>">
									<span class="alfn-line-name"><?php echo esc_html( $product ? $product['label'] . ' · ' . $product['text'] : '#' . $line['id'] . ' ' . __( '(no longer for sale)', 'aluleth-funnels' ) ); ?></span>
									<label class="screen-reader-text" for="<?php echo esc_attr( $uid . '-q' . $i ); ?>"><?php esc_html_e( 'Quantity', 'aluleth-funnels' ); ?></label>
									<input type="number" id="<?php echo esc_attr( $uid . '-q' . $i ); ?>" name="qty[]" value="<?php echo esc_attr( (string) $line['qty'] ); ?>" min="1" max="99" class="small-text">
									<button type="button" class="al-button al-button--ghost alfn-line-remove" hidden><?php esc_html_e( 'Remove', 'aluleth-funnels' ); ?></button>
								</li>
							<?php endforeach; ?>
						</ul>
						<div class="alfn-search" hidden>
							<label for="<?php echo esc_attr( $uid ); ?>-search"><?php esc_html_e( 'Find a product', 'aluleth-funnels' ); ?></label>
							<input type="search" id="<?php echo esc_attr( $uid ); ?>-search" class="alfn-search-input" autocomplete="off" placeholder="<?php esc_attr_e( 'Name or SKU', 'aluleth-funnels' ); ?>">
							<ul class="alfn-results" aria-label="<?php esc_attr_e( 'Products found', 'aluleth-funnels' ); ?>"></ul>
							<p class="screen-reader-text alfn-results-count" role="status" aria-live="polite"></p>
						</div>
						<p class="al-field alfn-by-id"><label for="<?php echo esc_attr( $uid ); ?>-add"><?php esc_html_e( 'Add by product ID', 'aluleth-funnels' ); ?></label>
							<input type="number" id="<?php echo esc_attr( $uid ); ?>-add" name="product[]" min="1" class="small-text"><input type="hidden" name="qty[]" value="1"></p>
						<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-coupon"><?php esc_html_e( 'Coupon applied in this checkout (optional)', 'aluleth-funnels' ); ?></label>
							<input type="text" id="<?php echo esc_attr( $uid ); ?>-coupon" name="coupon" value="<?php echo esc_attr( $step['coupon'] ); ?>" maxlength="60"></p>
					</fieldset>
					<p class="alfn-checkout-link">
						<a class="al-button al-button--ghost" href="<?php echo esc_url( $checkout_url ); ?>"><?php esc_html_e( 'Checkout options and order bump', 'aluleth-funnels' ); ?></a>
						<span class="al-help"><?php echo esc_html( self::checkout_summary( $step ) ); ?></span>
					</p>
				<?php endif; ?>
				<?php if ( Upsell::is_offer( $step ) ) : ?>
					<?php self::offer_fields( $funnel, $step, $uid ); ?>
				<?php endif; ?>
				<?php
				/**
				 * Label of the "Next step" field of a step (Aluleth Funnels Pro: "If yes" on a condition).
				 *
				 * @param string $label Label.
				 * @param array  $step  Step.
				 */
				$next_label = (string) apply_filters( 'aluleth_funnels_next_label', __( 'Next step', 'aluleth-funnels' ), $step );
				?>
				<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-next"><?php echo esc_html( $next_label ); ?></label>
					<select id="<?php echo esc_attr( $uid ); ?>-next" name="next">
						<option value="0"><?php esc_html_e( 'None (end of the funnel)', 'aluleth-funnels' ); ?></option>
						<?php foreach ( $steps as $sid => $other ) : ?>
							<?php
							if ( $sid === $step['id'] ) {
								continue;
							}
							?>
							<option value="<?php echo esc_attr( (string) $sid ); ?>" <?php selected( $next, $sid ); ?>><?php echo esc_html( $other['title'] . ' (' . Funnels::type_short( $other['type'] ) . ')' ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( 'checkout' === $step['type'] ) : ?>
						<span class="al-help"><?php esc_html_e( 'Buyers go there after paying (usually the thank-you page).', 'aluleth-funnels' ); ?></span>
					<?php elseif ( Upsell::is_offer( $step ) && Upsell::routes_on() ) : ?>
						<span class="al-help"><?php esc_html_e( 'Buyers who take the offer go there, and the others too unless you choose another step below.', 'aluleth-funnels' ); ?></span>
					<?php elseif ( Upsell::is_offer( $step ) ) : ?>
						<span class="al-help"><?php esc_html_e( 'Buyers go there whether they take the offer or not (usually the thank-you page).', 'aluleth-funnels' ); ?></span>
					<?php endif; ?>
				</p>
				<?php if ( Funnels::answers_of( $step ) && Upsell::routes_on() ) : ?>
					<?php
					/**
					 * Labels of the fields of a step's answers (its routes).
					 *
					 * @param array $labels Answer => label.
					 * @param array $step   Step.
					 */
					$route_labels = (array) apply_filters(
						'aluleth_funnels_route_fields',
						array(
							'no'     => __( 'If they say no', 'aluleth-funnels' ),
							'failed' => __( 'If they can not be charged', 'aluleth-funnels' ),
						),
						$step
					);
					?>
					<?php foreach ( Funnels::answers_of( $step ) as $answer ) : ?>
						<?php $current = isset( $funnel['routes'][ $step['id'] ][ $answer ] ) ? (int) $funnel['routes'][ $step['id'] ][ $answer ] : 0; ?>
						<p class="al-field"><label for="<?php echo esc_attr( $uid . '-route-' . $answer ); ?>"><?php echo esc_html( $route_labels[ $answer ] ); ?></label>
							<select id="<?php echo esc_attr( $uid . '-route-' . $answer ); ?>" name="<?php echo esc_attr( 'route_' . $answer ); ?>">
								<option value="0"><?php echo Upsell::is_offer( $step ) ? esc_html__( 'The next step', 'aluleth-funnels' ) : esc_html__( 'Same step as above', 'aluleth-funnels' ); ?></option>
								<?php foreach ( $steps as $sid => $other ) : ?>
									<?php
									if ( $sid === $step['id'] ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( (string) $sid ); ?>" <?php selected( $current, $sid ); ?>><?php echo esc_html( $other['title'] . ' (' . Funnels::type_short( $other['type'] ) . ')' ); ?></option>
								<?php endforeach; ?>
							</select></p>
					<?php endforeach; ?>
				<?php endif; ?>
				<?php
				/**
				 * More settings of a step in its panel (inside its form; Aluleth Funnels Pro).
				 *
				 * @param array  $step   Step.
				 * @param array  $funnel Funnel.
				 * @param array  $steps  All steps of the funnel.
				 * @param string $uid    Id prefix of the panel's fields.
				 */
				do_action( 'aluleth_funnels_step_panel', $step, $funnel, $steps, $uid );
				?>
				<?php if ( $page ) : ?>
				<fieldset class="alfn-fieldset">
					<legend><?php esc_html_e( 'Page layout', 'aluleth-funnels' ); ?></legend>
					<label class="alfn-radio"><input type="radio" name="layout" value="canvas" <?php checked( 'canvas', $step['layout'] ); ?>> <?php esc_html_e( 'Page only (no menu, header or footer of the theme)', 'aluleth-funnels' ); ?></label>
					<label class="alfn-radio"><input type="radio" name="layout" value="theme" <?php checked( 'theme', $step['layout'] ); ?>> <?php esc_html_e( 'With the theme’s header and footer', 'aluleth-funnels' ); ?></label>
				</fieldset>
				<?php endif; ?>
				<p><button type="submit" class="al-button"><?php esc_html_e( 'Save the step', 'aluleth-funnels' ); ?></button></p>
			</form>
			<?php if ( ! $page ) : ?>
				<?php // No page: nothing to test. ?>
			<?php elseif ( has_action( 'aluleth_funnels_panel_after' ) ) : ?>
				<?php
				/**
				 * After a step's settings in its panel, with forms of its own
				 * (Aluleth Funnels Pro: the A/B test of the step).
				 *
				 * @param array $step   Step.
				 * @param array $funnel Funnel.
				 */
				do_action( 'aluleth_funnels_panel_after', $step, $funnel );
				?>
			<?php else : ?>
				<p class="al-help alfn-ab-pro"><?php esc_html_e( 'A/B tests of this step (up to 4 versions, the numbers say which one sells more): Aluleth Funnels Pro.', 'aluleth-funnels' ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-danger" data-confirm="1">
				<?php Admin::fields_e( 'delete_step' ); ?>
				<input type="hidden" name="step" value="<?php echo esc_attr( (string) $step['id'] ); ?>">
				<button type="submit" class="al-button al-button--ghost alfn-delete"><?php esc_html_e( 'Delete this step', 'aluleth-funnels' ); ?></button>
			</form>
		</aside>
		<?php
	}

	/**
	 * The funnel's own pixels (a dropdown in the head).
	 *
	 * @param array $funnel Funnel.
	 * @return void
	 */
	private static function tracking_form( array $funnel ) {
		$own    = Tracking::of_funnel( $funnel['id'] );
		$site   = Tracking::settings();
		$any    = '' !== $site['meta'] . $site['ga4'] . $site['ads'] . $site['tiktok'];
		$sel    = static function ( $name, $value, $labels ) {
			echo '<select id="alfn-ftr-' . esc_attr( $name ) . '" name="tr[' . esc_attr( $name ) . ']">';
			foreach ( $labels as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		};
		$labels = static function ( $site_id ) {
			return array(
				/* translators: %s: id or "none". */
				'site' => sprintf( __( 'The site’s (%s)', 'aluleth-funnels' ), '' !== $site_id ? $site_id : __( 'none set', 'aluleth-funnels' ) ),
				'own'  => __( 'Another ID', 'aluleth-funnels' ),
				'off'  => __( 'Off', 'aluleth-funnels' ),
			);
		};
		?>
		<details class="alfn-ftr">
			<summary class="al-button al-button--ghost"><?php esc_html_e( 'Tracking', 'aluleth-funnels' ); ?></summary>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-ftr-panel">
				<?php Admin::fields_e( 'tracking' ); ?>
				<input type="hidden" name="funnel" value="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
				<p class="alfn-ftr-title"><?php esc_html_e( 'Ad pixels of this funnel', 'aluleth-funnels' ); ?></p>
				<?php if ( ! $any ) : ?>
					<p class="al-help">
						<?php esc_html_e( 'No pixel is set for the site yet:', 'aluleth-funnels' ); ?>
						<a href="<?php echo esc_url( Admin::url( array( 'view' => 'settings' ) ) . '#alfn-tracking' ); ?>"><?php esc_html_e( 'Settings › Tracking', 'aluleth-funnels' ); ?></a>
					</p>
				<?php endif; ?>
				<label class="alfn-radio"><input type="radio" name="tr[mode]" value="site" <?php checked( $own['mode'], 'site' ); ?>> <?php esc_html_e( 'The site’s pixels', 'aluleth-funnels' ); ?></label>
				<label class="alfn-radio"><input type="radio" name="tr[mode]" value="own" <?php checked( $own['mode'], 'own' ); ?>> <?php esc_html_e( 'Choose for this funnel', 'aluleth-funnels' ); ?></label>
				<div class="alfn-ftr-own">
					<p class="al-field"><label for="alfn-ftr-meta"><?php esc_html_e( 'Meta', 'aluleth-funnels' ); ?></label><?php $sel( 'meta', $own['meta'], $labels( $site['meta'] ) ); ?>
						<label class="screen-reader-text" for="alfn-ftr-meta_id"><?php esc_html_e( 'Meta pixel ID', 'aluleth-funnels' ); ?></label><input type="text" id="alfn-ftr-meta_id" name="tr[meta_id]" value="<?php echo esc_attr( $own['meta_id'] ); ?>" placeholder="<?php esc_attr_e( 'Pixel ID', 'aluleth-funnels' ); ?>" inputmode="numeric" autocomplete="off"></p>
					<p class="al-field"><label for="alfn-ftr-google"><?php esc_html_e( 'Google', 'aluleth-funnels' ); ?></label><?php $sel( 'google', $own['google'], $labels( trim( $site['ga4'] . ' ' . $site['ads'] ) ) ); ?>
						<label class="screen-reader-text" for="alfn-ftr-ga4"><?php esc_html_e( 'Analytics 4 measurement ID', 'aluleth-funnels' ); ?></label><input type="text" id="alfn-ftr-ga4" name="tr[ga4]" value="<?php echo esc_attr( $own['ga4'] ); ?>" placeholder="G-…" autocomplete="off">
						<label class="screen-reader-text" for="alfn-ftr-ads"><?php esc_html_e( 'Google Ads conversion ID and label', 'aluleth-funnels' ); ?></label><input type="text" id="alfn-ftr-ads" name="tr[ads]" value="<?php echo esc_attr( $own['ads'] ); ?>" placeholder="AW-…/label" autocomplete="off"></p>
					<p class="al-field"><label for="alfn-ftr-tiktok"><?php esc_html_e( 'TikTok', 'aluleth-funnels' ); ?></label><?php $sel( 'tiktok', $own['tiktok'], $labels( $site['tiktok'] ) ); ?>
						<label class="screen-reader-text" for="alfn-ftr-tiktok_id"><?php esc_html_e( 'TikTok pixel ID', 'aluleth-funnels' ); ?></label><input type="text" id="alfn-ftr-tiktok_id" name="tr[tiktok_id]" value="<?php echo esc_attr( $own['tiktok_id'] ); ?>" placeholder="<?php esc_attr_e( 'Pixel ID', 'aluleth-funnels' ); ?>" autocomplete="off"></p>
				</div>
				<label class="alfn-radio"><input type="radio" name="tr[mode]" value="none" <?php checked( $own['mode'], 'none' ); ?>> <?php esc_html_e( 'No tracking in this funnel', 'aluleth-funnels' ); ?></label>
				<p><button type="submit" class="al-button al-button--accent"><?php esc_html_e( 'Save', 'aluleth-funnels' ); ?></button></p>
			</form>
		</details>
		<?php
	}
}
