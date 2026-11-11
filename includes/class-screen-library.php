<?php
/**
 * Funnels › New funnel: the template library (filters by goal, builder and
 * look), the preview of a template with its colours, fonts and store, the
 * page drawn alone (shown in the preview frame), and the page designs a
 * step can take.
 *
 * Works without JavaScript: filters are a form, the preview options too.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Screen_Library.
 */
final class Screen_Library {

	/**
	 * Read-only choice from the address.
	 *
	 * @param string $key      Key.
	 * @param string $fallback Value when the address has none.
	 * @return string
	 */
	private static function q( $key, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen choices.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_key( wp_unslash( $_GET[ $key ] ) ) : $fallback;
	}

	/**
	 * Short name of each step type, for the step lines.
	 *
	 * @param array $tpl Template.
	 * @return string
	 */
	public static function steps_line( array $tpl ) {
		$names = array();
		foreach ( $tpl['steps'] as $step ) {
			$names[] = Funnels::type_short( $step['type'] );
		}
		return implode( ' → ', $names );
	}

	/**
	 * Builder chosen (an active one).
	 *
	 * @return string
	 */
	private static function builder() {
		$builders = Library::builders();
		$want     = self::q( 'builder' );
		if ( isset( $builders[ $want ] ) ) {
			return $want;
		}
		return Setup_Steps::default_builder();
	}

	/**
	 * The library.
	 *
	 * @return void
	 */
	public static function render() {
		$all      = Library::all();
		$goals    = Library::goals();
		$looks    = Library::looks();
		$builders = Library::builders();
		$goal     = self::q( 'goal' );
		$goal     = isset( $goals[ $goal ] ) ? $goal : '';
		$builder  = self::builder();
		$plan     = self::q( 'plan' );
		$plan     = in_array( $plan, array( 'free', 'pro' ), true ) ? $plan : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$want_looks = isset( $_GET['look'] ) && is_array( $_GET['look'] ) ? array_values( array_intersect( array_map( 'sanitize_key', wp_unslash( $_GET['look'] ) ), array_keys( $looks ) ) ) : array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$search = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$counts = array_fill_keys( array_keys( $goals ), 0 );
		$list   = array();
		foreach ( $all as $tpl ) {
			$counts[ $tpl['goal'] ] = isset( $counts[ $tpl['goal'] ] ) ? $counts[ $tpl['goal'] ] + 1 : 1;
			if ( '' !== $goal && $tpl['goal'] !== $goal ) {
				continue;
			}
			if ( '' !== $plan && $tpl['tier'] !== $plan ) {
				continue;
			}
			if ( $want_looks && ! in_array( $tpl['look'], $want_looks, true ) ) {
				continue;
			}
			if ( '' !== $search && false === stripos( $tpl['name'] . ' ' . $tpl['text'] . ' ' . $goals[ $tpl['goal'] ], $search ) ) {
				continue;
			}
			$list[] = $tpl;
		}
		$pro    = (bool) apply_filters( 'aluleth_funnels_pro_templates', false );
		$active = Stores::active();
		$base   = admin_url( 'admin.php' );
		?>
		<div class="alfn-head">
			<div>
				<p class="alfn-crumbs"><a href="<?php echo esc_url( Admin::url() ); ?>"><?php esc_html_e( 'Funnels', 'aluleth-funnels' ); ?></a> › <?php esc_html_e( 'New funnel', 'aluleth-funnels' ); ?></p>
				<h1 class="alfn-title"><?php esc_html_e( 'Pick a funnel to start from', 'aluleth-funnels' ); ?></h1>
				<p class="al-help"><?php esc_html_e( 'Every template is a whole funnel: its pages, the checkout with its order bump, the one-click offer and the thank-you page, made for your page builder.', 'aluleth-funnels' ); ?></p>
				<?php Screen_Import::tabs( 'templates' ); ?>
			</div>
			<div class="alfn-head-actions">
				<details class="alfn-blank">
					<summary class="al-button al-button--ghost"><?php esc_html_e( 'Start blank', 'aluleth-funnels' ); ?></summary>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-blank-form">
						<?php Admin::fields_e( 'create' ); ?>
						<input type="hidden" name="goal" value="blank">
						<p class="al-field"><label for="alfn-blank-title"><?php esc_html_e( 'Funnel name', 'aluleth-funnels' ); ?></label>
							<input type="text" id="alfn-blank-title" name="title" required maxlength="190"></p>
						<p class="al-field"><label for="alfn-blank-store"><?php esc_html_e( 'Store', 'aluleth-funnels' ); ?></label>
							<select id="alfn-blank-store" name="store">
								<?php foreach ( Stores::all() as $key => $class ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $active ? $active[0] : 'woocommerce', $key ); ?>><?php echo esc_html( $class::label() . ( $class::active() ? '' : ' ' . __( '(not active)', 'aluleth-funnels' ) ) ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<p class="al-field"><label for="alfn-blank-builder"><?php esc_html_e( 'Build the pages with', 'aluleth-funnels' ); ?></label>
							<select id="alfn-blank-builder" name="builder">
								<?php foreach ( Funnels::builders() as $key => $label ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<button type="submit" class="al-button al-button--accent"><?php esc_html_e( 'Make an empty funnel', 'aluleth-funnels' ); ?></button>
					</form>
				</details>
			</div>
		</div>

		<div class="alfn-lib">
			<form method="get" action="<?php echo esc_url( $base ); ?>" class="alfn-lib-filters" aria-label="<?php esc_attr_e( 'Filters', 'aluleth-funnels' ); ?>" data-alfn-autosubmit>
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE ); ?>">
				<input type="hidden" name="view" value="new">
				<p class="alfn-lib-search">
					<label class="screen-reader-text" for="alfn-lib-q"><?php esc_html_e( 'Search templates', 'aluleth-funnels' ); ?></label>
					<input type="search" id="alfn-lib-q" name="q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search: course, box, webinar…', 'aluleth-funnels' ); ?>">
				</p>
				<fieldset>
					<legend><?php esc_html_e( 'Goal', 'aluleth-funnels' ); ?></legend>
					<label class="alfn-lib-opt <?php echo '' === $goal ? 'is-on' : ''; ?>"><span><input type="radio" name="goal" value="" <?php checked( '', $goal ); ?>> <?php esc_html_e( 'All funnels', 'aluleth-funnels' ); ?></span><small><?php echo esc_html( number_format_i18n( count( $all ) ) ); ?></small></label>
					<?php foreach ( $goals as $key => $label ) : ?>
						<?php
						if ( ! $counts[ $key ] ) {
							continue;
						}
						?>
						<label class="alfn-lib-opt <?php echo $key === $goal ? 'is-on' : ''; ?>"><span><input type="radio" name="goal" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $goal ); ?>> <?php echo esc_html( $label ); ?></span><small><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></small></label>
					<?php endforeach; ?>
				</fieldset>
				<fieldset>
					<legend><?php esc_html_e( 'Page builder', 'aluleth-funnels' ); ?></legend>
					<?php foreach ( $builders as $key => $b ) : ?>
						<label class="alfn-lib-opt <?php echo $key === $builder ? 'is-on' : ''; ?>"><span><input type="radio" name="builder" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $builder ); ?>> <?php echo esc_html( $b['label'] ); ?></span><small><?php echo $b['active'] ? '' : esc_html__( 'not active', 'aluleth-funnels' ); ?></small></label>
					<?php endforeach; ?>
					<?php if ( ! $pro && ! self::pro_installed() ) : ?>
						<p class="al-help"><?php esc_html_e( 'Free: 10 funnels for the block editor and Elementor. Aluleth Funnels Pro adds more funnels with each update, and makes every template for more page builders (Bricks, Divi, Breakdance and Oxygen today, more are coming).', 'aluleth-funnels' ); ?></p>
					<?php endif; ?>
				</fieldset>
				<fieldset>
					<legend><?php esc_html_e( 'Look', 'aluleth-funnels' ); ?></legend>
					<div class="alfn-lib-looks">
						<?php foreach ( $looks as $key => $label ) : ?>
							<label class="alfn-lib-chip <?php echo in_array( $key, $want_looks, true ) ? 'is-on' : ''; ?>"><input type="checkbox" name="look[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $want_looks, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<?php if ( $pro ) : ?>
					<fieldset>
						<legend><?php esc_html_e( 'Plan', 'aluleth-funnels' ); ?></legend>
						<div class="alfn-lib-looks">
							<?php
							foreach ( array(
								''     => __( 'All', 'aluleth-funnels' ),
								'free' => __( 'Free', 'aluleth-funnels' ),
								'pro'  => __( 'Pro', 'aluleth-funnels' ),
							) as $key => $label ) :
								?>
								<label class="alfn-lib-chip <?php echo $key === $plan ? 'is-on' : ''; ?>"><input type="radio" name="plan" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $plan ); ?>> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
						</div>
					</fieldset>
				<?php endif; ?>
				<p class="alfn-lib-apply"><button type="submit" class="al-button"><?php esc_html_e( 'Show', 'aluleth-funnels' ); ?></button></p>
			</form>

			<section class="alfn-lib-main" aria-labelledby="alfn-lib-count">
				<p class="alfn-lib-count" id="alfn-lib-count" role="status">
					<?php
					/* translators: 1: number of templates, 2: builder name. */
					echo esc_html( sprintf( _n( '%1$s funnel for %2$s', '%1$s funnels for %2$s', count( $list ), 'aluleth-funnels' ), number_format_i18n( count( $list ) ), $builders[ $builder ]['label'] ) );
					?>
				</p>
				<?php if ( ! $builders[ $builder ]['active'] ) : ?>
					<p class="alfn-todo">
						<?php
						/* translators: %s: builder name. */
						echo esc_html( sprintf( __( '%s is not active on this site: you can look at the templates, and use them once it is.', 'aluleth-funnels' ), $builders[ $builder ]['label'] ) );
						?>
					</p>
				<?php endif; ?>
				<div class="alfn-lib-grid">
					<?php foreach ( $list as $tpl ) : ?>
						<?php self::card( $tpl, $builder ); ?>
					<?php endforeach; ?>
					<?php if ( ! $pro && ! self::pro_installed() && '' === $search ) : ?>
						<article class="alfn-tpl alfn-tpl--pro">
							<div class="alfn-tpl-pro-in">
								<span class="alfn-tier alfn-tier--pro"><?php esc_html_e( 'PRO', 'aluleth-funnels' ); ?></span>
								<strong><?php esc_html_e( 'More funnels, more builders', 'aluleth-funnels' ); ?></strong>
								<span><?php esc_html_e( 'Aluleth Funnels Pro adds more funnels (live cohorts, trials, subscriptions, events…), new ones with each update, and makes every template for Bricks, Divi, Breakdance and Oxygen too. More page builders are coming.', 'aluleth-funnels' ); ?></span>
								<a class="al-button al-button--accent" href="<?php echo esc_url( 'https://market.alulethmarketing.com/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Aluleth Funnels Pro', 'aluleth-funnels' ); ?></a>
							</div>
						</article>
					<?php endif; ?>
				</div>
				<?php if ( ! $list ) : ?>
					<p class="alfn-empty-list"><?php esc_html_e( 'No template matches these filters.', 'aluleth-funnels' ); ?> <a href="<?php echo esc_url( Admin::url( array( 'view' => 'new' ) ) ); ?>"><?php esc_html_e( 'Show them all', 'aluleth-funnels' ); ?></a></p>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Whether Aluleth Funnels Pro is installed and active (with or without its licence).
	 *
	 * @return bool
	 */
	private static function pro_installed() {
		return (bool) did_action( 'aluleth_funnels_pro/loaded' );
	}

	/**
	 * What a Pro template or builder needs.
	 *
	 * @return string
	 */
	private static function pro_needed() {
		return __( 'Comes with Aluleth Funnels Pro, a separate plugin.', 'aluleth-funnels' );
	}

	/**
	 * One template card.
	 *
	 * @param array  $tpl     Template.
	 * @param string $builder Builder key.
	 * @return void
	 */
	private static function card( array $tpl, $builder ) {
		$c       = $tpl['colors'];
		$on      = Library::builders()[ $builder ]['active'];
		$usable  = Library::usable( $tpl, $builder ) && $on;
		$preview = Admin::url(
			array(
				'view'    => 'template',
				'tpl'     => $tpl['id'],
				'builder' => $builder,
			)
		);
		$pages   = array_slice( $tpl['steps'], 0, 3 );
		?>
		<article class="alfn-tpl" data-text="<?php echo esc_attr( strtolower( $tpl['name'] . ' ' . $tpl['text'] ) ); ?>">
			<a class="alfn-tpl-pic" href="<?php echo esc_url( $preview ); ?>" tabindex="-1" aria-hidden="true" style="<?php echo esc_attr( 'background:' . $c['soft'] ); ?>">
				<?php foreach ( $pages as $i => $step ) : ?>
					<span class="alfn-tpl-page alfn-tpl-page--<?php echo (int) $i; ?>">
					<?php
					Admin::css( true );
					echo wp_kses( Mini::page( Library::kinds_of( $step ), $c ), Admin::allowed() );
					Admin::css( false );
					?>
					</span>
				<?php endforeach; ?>
			</a>
			<span class="alfn-tier alfn-tier--<?php echo esc_attr( $tpl['tier'] ); ?>"><?php echo 'pro' === $tpl['tier'] ? esc_html__( 'PRO', 'aluleth-funnels' ) : esc_html__( 'FREE', 'aluleth-funnels' ); ?></span>
			<div class="alfn-tpl-body">
				<div class="alfn-tpl-name">
					<h2><a href="<?php echo esc_url( $preview ); ?>"><?php echo esc_html( $tpl['name'] ); ?></a></h2>
					<span class="alfn-dots" aria-hidden="true"><i style="<?php echo esc_attr( 'background:' . $c['accent'] ); ?>"></i><i style="<?php echo esc_attr( 'background:' . $c['tint'] ); ?>"></i><i style="<?php echo esc_attr( 'background:' . $c['ink'] ); ?>"></i></span>
				</div>
				<p class="alfn-tpl-steps"><?php echo esc_html( self::steps_line( $tpl ) ); ?></p>
				<p class="alfn-tpl-text"><?php echo esc_html( $tpl['text'] ); ?></p>
				<div class="alfn-tpl-actions">
					<a class="al-button al-button--ghost" href="<?php echo esc_url( $preview ); ?>"><?php esc_html_e( 'Preview', 'aluleth-funnels' ); ?><span class="screen-reader-text"> <?php echo esc_html( $tpl['name'] ); ?></span></a>
					<?php if ( $usable ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php Admin::fields_e( 'import' ); ?>
							<input type="hidden" name="tpl" value="<?php echo esc_attr( $tpl['id'] ); ?>">
							<input type="hidden" name="builder" value="<?php echo esc_attr( $builder ); ?>">
							<button type="submit" class="al-button al-button--accent"><?php esc_html_e( 'Use this funnel', 'aluleth-funnels' ); ?><span class="screen-reader-text"> <?php echo esc_html( $tpl['name'] ); ?></span></button>
						</form>
					<?php elseif ( $on ) : ?>
						<span class="alfn-tpl-lock"><?php echo esc_html( self::pro_needed() ); ?></span>
					<?php endif; ?>
				</div>
			</div>
		</article>
		<?php
	}

	/**
	 * Preview of a template: its steps, a page, and the choices before importing.
	 *
	 * @return void
	 */
	public static function preview() {
		$tpl = Library::get( self::q( 'tpl' ) );
		if ( ! $tpl ) {
			echo '<p>' . esc_html__( 'This template does not exist.', 'aluleth-funnels' ) . ' <a href="' . esc_url( Admin::url( array( 'view' => 'new' ) ) ) . '">' . esc_html__( 'Back to the templates', 'aluleth-funnels' ) . '</a></p>';
			return;
		}
		$builders = Library::builders();
		$builder  = self::builder();
		$index    = min( count( $tpl['steps'] ) - 1, max( 0, absint( self::q( 'step', '0' ) ) ) );
		$palettes = Look::palettes();
		$palette  = self::q( 'palette' );
		$palette  = isset( $palettes[ $palette ] ) || 'theme' === $palette ? $palette : '';
		$fonts    = self::q( 'fonts' );
		$fonts    = isset( Look::fonts()[ $fonts ] ) || 'theme' === $fonts ? $fonts : '';
		$device   = self::q( 'device', 'desktop' );
		$device   = in_array( $device, array( 'desktop', 'tablet', 'phone' ), true ) ? $device : 'desktop';
		$look     = Library::look( $tpl, $palette, $fonts );
		$ids      = array_keys( Library::all() );
		$at       = array_search( $tpl['id'], $ids, true );
		$prev     = $ids[ ( $at - 1 + count( $ids ) ) % count( $ids ) ];
		$next     = $ids[ ( $at + 1 ) % count( $ids ) ];
		$keep     = array(
			'view'    => 'template',
			'builder' => $builder,
			'palette' => $palette,
			'fonts'   => $fonts,
			'device'  => $device,
		);
		$frame    = Admin::url(
			array(
				'view'    => 'frame',
				'tpl'     => $tpl['id'],
				'step'    => $index,
				'palette' => $palette,
				'fonts'   => $fonts,
			)
		);
		$usable   = Library::usable( $tpl, $builder );
		$theme    = Look::theme_colors();
		$active   = Stores::active();
		$fnames   = Look::fonts();
		?>
		<div class="alfn-pv" data-device="<?php echo esc_attr( $device ); ?>">
			<header class="alfn-pv-head">
				<div class="alfn-pv-title">
					<a class="alfn-pv-back" href="
					<?php
					echo esc_url(
						Admin::url(
							array(
								'view'    => 'new',
								'builder' => $builder,
							)
						)
					);
					?>
													"><span aria-hidden="true">‹</span><span class="screen-reader-text"><?php esc_html_e( 'Back to the templates', 'aluleth-funnels' ); ?></span></a>
					<div>
						<h1><?php echo esc_html( $tpl['name'] ); ?></h1>
						<p>
							<?php
							/* translators: 1: goal, 2: number of steps, 3: builder, 4: Free or Pro. */
							echo esc_html( sprintf( __( '%1$s · %2$d steps · %3$s · %4$s', 'aluleth-funnels' ), Library::goals()[ $tpl['goal'] ], count( $tpl['steps'] ), $builders[ $builder ]['label'], 'pro' === $tpl['tier'] ? __( 'Pro', 'aluleth-funnels' ) : __( 'Free', 'aluleth-funnels' ) ) );
							?>
						</p>
					</div>
				</div>
				<div class="alfn-pv-devices" role="group" aria-label="<?php esc_attr_e( 'Screen size', 'aluleth-funnels' ); ?>">
					<?php
					foreach ( array(
						'desktop' => __( 'Desktop', 'aluleth-funnels' ),
						'tablet'  => __( 'Tablet', 'aluleth-funnels' ),
						'phone'   => __( 'Phone', 'aluleth-funnels' ),
					) as $key => $label ) :
						?>
						<a href="
						<?php
						echo esc_url(
							Admin::url(
								array_merge(
									$keep,
									array(
										'tpl'    => $tpl['id'],
										'step'   => $index,
										'device' => $key,
									)
								)
							)
						);
						?>
									" data-device="<?php echo esc_attr( $key ); ?>" <?php echo $key === $device ? 'aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
				<div class="alfn-pv-nav">
					<a href="<?php echo esc_url( Admin::url( array_merge( $keep, array( 'tpl' => $prev ) ) ) ); ?>"><?php esc_html_e( 'Previous', 'aluleth-funnels' ); ?></a>
					<a href="<?php echo esc_url( Admin::url( array_merge( $keep, array( 'tpl' => $next ) ) ) ); ?>"><?php esc_html_e( 'Next template', 'aluleth-funnels' ); ?></a>
				</div>
			</header>
			<div class="alfn-pv-body">
				<nav class="alfn-pv-steps" aria-label="<?php esc_attr_e( 'Pages of this funnel', 'aluleth-funnels' ); ?>">
					<?php foreach ( $tpl['steps'] as $i => $step ) : ?>
						<a href="
						<?php
						echo esc_url(
							Admin::url(
								array_merge(
									$keep,
									array(
										'tpl'  => $tpl['id'],
										'step' => $i,
									)
								)
							)
						);
						?>
									" <?php echo $i === $index ? 'aria-current="page"' : ''; ?> data-step="<?php echo (int) $i; ?>">
							<span class="alfn-pv-thumb">
							<?php
							Admin::css( true );
							echo wp_kses( Mini::page( Library::kinds_of( $step ), $look['colors'] ), Admin::allowed() );
							Admin::css( false );
							?>
							</span>
							<span><strong><?php echo esc_html( Funnels::type_short( $step['type'] ) ); ?></strong><small><?php echo (int) ( $i + 1 ); ?></small></span>
						</a>
					<?php endforeach; ?>
				</nav>
				<section class="alfn-pv-stage" aria-label="<?php esc_attr_e( 'Page preview', 'aluleth-funnels' ); ?>">
					<div class="alfn-pv-screen">
						<iframe src="<?php echo esc_url( $frame ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %s: page name. */ __( 'Preview: %s', 'aluleth-funnels' ), $tpl['steps'][ $index ]['title'] ) ); ?>" loading="lazy"></iframe>
					</div>
				</section>
				<aside class="alfn-pv-side" aria-labelledby="alfn-pv-make">
					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="alfn-pv-form alfn-pv-choose">
						<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE ); ?>">
						<input type="hidden" name="view" value="template">
						<input type="hidden" name="tpl" value="<?php echo esc_attr( $tpl['id'] ); ?>">
						<input type="hidden" name="step" value="<?php echo (int) $index; ?>">
						<input type="hidden" name="device" value="<?php echo esc_attr( $device ); ?>">
						<h2 id="alfn-pv-make"><?php esc_html_e( 'Make it yours before importing', 'aluleth-funnels' ); ?></h2>
						<fieldset class="alfn-pv-colors">
							<legend><?php esc_html_e( 'Colours', 'aluleth-funnels' ); ?></legend>
							<?php
							$choices = array(
								'' => array(
									'label'  => __( 'Template colours', 'aluleth-funnels' ),
									'colors' => $tpl['colors'],
								),
							);
							if ( $theme ) {
								$choices['theme'] = array(
									'label'  => __( 'My theme’s colours', 'aluleth-funnels' ),
									'colors' => $theme,
								);
							}
							$choices = $choices + $palettes;
							foreach ( $choices as $key => $set ) :
								?>
								<label class="alfn-pv-color <?php echo (string) $key === $palette ? 'is-on' : ''; ?>">
									<span><input type="radio" name="palette" value="<?php echo esc_attr( (string) $key ); ?>" <?php checked( (string) $key, $palette ); ?>> <?php echo esc_html( $set['label'] ); ?></span>
									<span class="alfn-dots" aria-hidden="true"><i style="<?php echo esc_attr( 'background:' . $set['colors']['accent'] ); ?>"></i><i style="<?php echo esc_attr( 'background:' . $set['colors']['ink'] ); ?>"></i><i style="<?php echo esc_attr( 'background:' . $set['colors']['soft'] ); ?>"></i></span>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="al-field"><label for="alfn-pv-fonts"><?php esc_html_e( 'Fonts', 'aluleth-funnels' ); ?></label>
							<select id="alfn-pv-fonts" name="fonts">
								<option value="" <?php selected( '', $fonts ); ?>>
									<?php
									/* translators: %s: font name. */
									echo esc_html( sprintf( __( '%s (template)', 'aluleth-funnels' ), $fnames[ $tpl['head'] ]['name'] ) );
									?>
								</option>
								<option value="theme" <?php selected( 'theme', $fonts ); ?>><?php esc_html_e( 'My theme’s fonts', 'aluleth-funnels' ); ?></option>
								<?php foreach ( $fnames as $key => $font ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $fonts ); ?>><?php echo esc_html( $font['name'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<span class="al-help"><?php esc_html_e( 'The fonts come with the plugin and load from your site.', 'aluleth-funnels' ); ?></span>
						</p>
						<p class="al-field"><label for="alfn-pv-builder"><?php esc_html_e( 'Page builder', 'aluleth-funnels' ); ?></label>
							<select id="alfn-pv-builder" name="builder">
								<?php foreach ( $builders as $key => $b ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $builder ); ?>><?php echo esc_html( $b['label'] . ( $b['active'] ? '' : ' ' . __( '(not active)', 'aluleth-funnels' ) ) ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<button type="submit" class="al-button al-button--ghost alfn-pv-refresh"><?php esc_html_e( 'Update the preview', 'aluleth-funnels' ); ?></button>
					</form>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-pv-form alfn-pv-import-form">
						<?php Admin::fields_e( 'import' ); ?>
						<input type="hidden" name="tpl" value="<?php echo esc_attr( $tpl['id'] ); ?>">
						<input type="hidden" name="palette" value="<?php echo esc_attr( $palette ); ?>">
						<input type="hidden" name="fonts" value="<?php echo esc_attr( $fonts ); ?>">
						<input type="hidden" name="builder" value="<?php echo esc_attr( $builder ); ?>">
						<p class="al-field"><label for="alfn-pv-store"><?php esc_html_e( 'Store', 'aluleth-funnels' ); ?></label>
							<select id="alfn-pv-store" name="store">
								<?php foreach ( Stores::all() as $key => $class ) : ?>
									<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $active ? $active[0] : 'woocommerce', $key ); ?>><?php echo esc_html( $class::label() . ( $class::active() ? '' : ' ' . __( '(not active)', 'aluleth-funnels' ) ) ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<p class="al-field"><label for="alfn-pv-title"><?php esc_html_e( 'Funnel name', 'aluleth-funnels' ); ?></label>
							<input type="text" id="alfn-pv-title" name="title" value="<?php echo esc_attr( $tpl['name'] ); ?>" maxlength="190"></p>
						<div class="alfn-pv-what">
							<strong><?php esc_html_e( 'What gets imported', 'aluleth-funnels' ); ?></strong>
							<span>
								<?php
								/* translators: 1: number of pages, 2: builder name. */
								echo esc_html( sprintf( _n( '%1$d %2$s page and the funnel on the canvas.', '%1$d %2$s pages and the funnel on the canvas, with the order bump and offer texts.', count( $tpl['steps'] ), 'aluleth-funnels' ), count( $tpl['steps'] ), $builders[ $builder ]['label'] ) );
								?>
								<?php esc_html_e( 'Images are places you fill; texts in [brackets] are yours to write. You choose the products after.', 'aluleth-funnels' ); ?>
							</span>
						</div>
						<?php if ( ! $builders[ $builder ]['active'] ) : ?>
							<p class="alfn-todo">
								<?php
								/* translators: %s: builder name. */
								echo esc_html( sprintf( __( '%s is not active on this site.', 'aluleth-funnels' ), $builders[ $builder ]['label'] ) );
								?>
							</p>
						<?php elseif ( ! $usable ) : ?>
							<p class="alfn-todo"><?php echo esc_html( self::pro_needed() ); ?></p>
						<?php else : ?>
							<button type="submit" class="al-button al-button--accent alfn-pv-import"><?php esc_html_e( 'Import this funnel', 'aluleth-funnels' ); ?></button>
						<?php endif; ?>
					</form>
				</aside>
			</div>
		</div>
		<?php
	}

	/**
	 * A template page alone (inside the preview frame), then stop.
	 *
	 * @return void
	 */
	public static function frame() {
		if ( ! current_user_can( Admin::cap() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage funnels.', 'aluleth-funnels' ), 403 );
		}
		$tpl = Library::get( self::q( 'tpl' ) );
		if ( ! $tpl ) {
			wp_die( esc_html__( 'This template does not exist.', 'aluleth-funnels' ), 404 );
		}
		$index = min( count( $tpl['steps'] ) - 1, max( 0, absint( self::q( 'step', '0' ) ) ) );
		$look  = Library::look( $tpl, self::q( 'palette' ), self::q( 'fonts' ) );
		$tree  = Design::tree( $tpl['steps'][ $index ]['sections'], $look );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		$css = Look::font_css( array_values( array_intersect( array( $look['head'], $look['body'] ), array_keys( Look::fonts() ) ) ) ) . Render_Html::css();
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $tpl['steps'][ $index ]['title'] ) . '</title>';
		wp_register_style( 'aluleth-funnels-frame', false, array(), ALULETH_FUNNELS_VERSION );
		wp_add_inline_style( 'aluleth-funnels-frame', wp_strip_all_tags( $css ) );
		wp_print_styles( 'aluleth-funnels-frame' );
		echo '</head><body>';
		Admin::css( true );
		echo wp_kses( Render_Html::page( $tree, $look ), Admin::allowed() );
		Admin::css( false );
		echo '</body></html>';
		exit;
	}

	/**
	 * Page designs a step can take (from every template's page of that kind).
	 *
	 * @param int $step_id Step id.
	 * @return void
	 */
	public static function designs( $step_id ) {
		$step   = Funnels::step( $step_id );
		$funnel = $step ? Funnels::get( $step['funnel'] ) : null;
		if ( ! $step || ! $funnel ) {
			echo '<p>' . esc_html__( 'This step no longer exists.', 'aluleth-funnels' ) . '</p>';
			return;
		}
		$own     = Importer::funnel_look( $funnel );
		$builder = isset( Library::builders()[ $funnel['builder'] ] ) ? $funnel['builder'] : 'block';
		$back    = Admin::funnel_url( $funnel['id'], array( 'step' => $step['id'] ) );
		?>
		<div class="alfn-head">
			<div>
				<p class="alfn-crumbs"><a href="<?php echo esc_url( Admin::url() ); ?>"><?php esc_html_e( 'Funnels', 'aluleth-funnels' ); ?></a> › <a href="<?php echo esc_url( $back ); ?>"><?php echo esc_html( $funnel['title'] ); ?></a> › <?php echo esc_html( $step['title'] ); ?></p>
				<h1 class="alfn-title"><?php esc_html_e( 'Choose a design for this page', 'aluleth-funnels' ); ?></h1>
				<p class="al-help">
					<?php
					/* translators: %s: kind of step. */
					echo esc_html( sprintf( __( 'Pages of the templates made for a step like this one (%s). The design replaces what is on the page now.', 'aluleth-funnels' ), Funnels::type_short( $step['type'] ) ) );
					?>
				</p>
			</div>
			<div class="alfn-head-actions"><a class="al-button al-button--ghost" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back to the canvas', 'aluleth-funnels' ); ?></a></div>
		</div>
		<div class="alfn-lib-grid alfn-designs">
			<?php foreach ( Library::designs( $step['type'] ) as $d ) : ?>
				<?php
				$tpl    = Library::get( $d['template'] );
				$colors = $own ? $own['colors'] : $tpl['colors'];
				$usable = Library::usable( $tpl, $builder );
				$frame  = Admin::url(
					array(
						'view' => 'template',
						'tpl'  => $tpl['id'],
						'step' => $d['index'],
					)
				);
				?>
				<article class="alfn-tpl alfn-design">
					<a class="alfn-tpl-pic alfn-design-pic" href="<?php echo esc_url( $frame ); ?>" tabindex="-1" aria-hidden="true" style="<?php echo esc_attr( 'background:' . $colors['soft'] ); ?>">
						<span class="alfn-tpl-page alfn-tpl-page--1">
						<?php
						Admin::css( true );
						echo wp_kses( Mini::page( Library::kinds_of( $tpl['steps'][ $d['index'] ] ), $colors ), Admin::allowed() );
						Admin::css( false );
						?>
						</span>
					</a>
					<span class="alfn-tier alfn-tier--<?php echo esc_attr( $d['tier'] ); ?>"><?php echo 'pro' === $d['tier'] ? esc_html__( 'PRO', 'aluleth-funnels' ) : esc_html__( 'FREE', 'aluleth-funnels' ); ?></span>
					<div class="alfn-tpl-body">
						<h2><?php echo esc_html( $d['title'] ); ?></h2>
						<p class="alfn-tpl-steps">
							<?php
							/* translators: %s: template name. */
							echo esc_html( sprintf( __( 'From “%s”', 'aluleth-funnels' ), $d['name'] ) );
							?>
						</p>
						<?php if ( $usable ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-design-form" data-confirm="1">
								<?php Admin::fields_e( 'step_design' ); ?>
								<input type="hidden" name="step" value="<?php echo esc_attr( (string) $step['id'] ); ?>">
								<input type="hidden" name="tpl" value="<?php echo esc_attr( $tpl['id'] ); ?>">
								<input type="hidden" name="index" value="<?php echo esc_attr( (string) $d['index'] ); ?>">
								<?php if ( $own ) : ?>
									<fieldset class="alfn-fieldset">
										<legend class="screen-reader-text"><?php esc_html_e( 'Colours and fonts', 'aluleth-funnels' ); ?></legend>
										<label class="alfn-radio"><input type="radio" name="palette" value="" checked> <?php esc_html_e( 'Colours and fonts of this funnel', 'aluleth-funnels' ); ?></label>
										<label class="alfn-radio"><input type="radio" name="palette" value="template"> <?php esc_html_e( 'Colours and fonts of the template', 'aluleth-funnels' ); ?></label>
									</fieldset>
								<?php endif; ?>
								<button type="submit" class="al-button al-button--accent"><?php esc_html_e( 'Use this design', 'aluleth-funnels' ); ?><span class="screen-reader-text"> <?php echo esc_html( $d['name'] . ' – ' . $d['title'] ); ?></span></button>
							</form>
						<?php else : ?>
							<p class="al-help"><?php echo esc_html( self::pro_needed() ); ?></p>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
