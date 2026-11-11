<?php
/**
 * Funnels › list: key numbers, funnels as cards (live / drafts), stores.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Screen_List.
 */
final class Screen_List {

	/**
	 * Numbers of one funnel for a period.
	 *
	 * @param array  $funnel Funnel data.
	 * @param string $since  Y-m-d.
	 * @return array visits, orders, revenue, optins, checkout (has one), conv (people who did the goal).
	 */
	public static function numbers( array $funnel, $since ) {
		$stats    = Stats::funnel( $funnel['id'], $since );
		$orders   = Orders::totals( $funnel['id'], $since );
		$checkout = false;
		$optins   = 0;
		foreach ( array_keys( $funnel['nodes'] ) as $sid ) {
			$step = Funnels::step( $sid );
			if ( ! $step ) {
				continue;
			}
			if ( 'checkout' === $step['type'] ) {
				$checkout = true;
			} elseif ( 'optin' === $step['type'] && isset( $stats['steps'][ $sid ] ) ) {
				$optins += $stats['steps'][ $sid ]['conversions'];
			}
		}
		return array(
			'visits'   => $stats['visits'],
			'orders'   => $orders['orders'],
			'revenue'  => $orders['revenue'],
			'refunded' => $orders['refunded'],
			'optins'   => $optins,
			'checkout' => $checkout,
			'conv'     => $checkout ? $orders['orders'] : $optins,
			'steps'    => $stats['steps'],
		);
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
		$tab     = isset( $_GET['tab'] ) && 'draft' === $_GET['tab'] ? 'draft' : 'live';
		$period  = Admin::period();
		$since   = Stats::since( $period );
		$live    = Funnels::all( 'live' );
		$drafts  = Funnels::all( 'draft' );
		$shown   = 'draft' === $tab ? $drafts : $live;
		$money   = array();
		$bumps   = array();
		$totals  = array(
			'revenue' => 0,
			'orders'  => 0,
			'visits'  => 0,
			'optins'  => 0,
		);
		$numbers = array();
		foreach ( array_merge( $live, $drafts ) as $post ) {
			$funnel = Funnels::get( $post->ID );
			if ( ! $funnel ) {
				continue;
			}
			$n                        = self::numbers( $funnel, $since );
			$numbers[ $funnel['id'] ] = array( $funnel, $n );
			$totals['revenue']       += $n['revenue'];
			$totals['orders']        += $n['orders'];
			$totals['visits']        += $n['visits'];
			$totals['optins']        += $n['optins'];
			if ( $n['revenue'] || $n['orders'] ) {
				$key           = $funnel['store'];
				$money[ $key ] = ( isset( $money[ $key ] ) ? $money[ $key ] : 0 ) + $n['revenue'];
				$added         = array_sum( array_column( Orders::bumps( $funnel['id'], $since ), 'added' ) ) + Orders::offers( $funnel['id'], $since );
				if ( $added ) {
					$bumps[ $key ] = ( isset( $bumps[ $key ] ) ? $bumps[ $key ] : 0 ) + $added;
				}
			}
		}
		$active  = Stores::active();
		$revenue = array();
		foreach ( $money as $key => $cents ) {
			$revenue[] = Stores::money( $key, $cents );
		}
		$extra = array();
		foreach ( $bumps as $key => $cents ) {
			$extra[] = Stores::money( $key, $cents );
		}
		?>
		<div class="alfn-head">
			<div>
				<p class="alfn-crumbs"><?php esc_html_e( 'Aluleth › Funnels', 'aluleth-funnels' ); ?></p>
				<h1 class="alfn-title"><?php esc_html_e( 'Funnels', 'aluleth-funnels' ); ?></h1>
			</div>
			<div class="alfn-head-actions">
				<?php
				/** This action is documented in includes/class-screen-canvas.php */
				do_action( 'aluleth_funnels_head_links', null );
				?>
				<?php Admin::period_form( 'draft' === $tab ? array( 'tab' => 'draft' ) : array() ); ?>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a class="al-button al-button--ghost" href="<?php echo esc_url( Admin::url( array( 'view' => 'settings' ) ) ); ?>"><?php esc_html_e( 'Settings', 'aluleth-funnels' ); ?></a>
				<?php endif; ?>
				<a class="al-button al-button--accent" href="<?php echo esc_url( Admin::url( array( 'view' => 'new' ) ) ); ?>"><?php esc_html_e( '+ New funnel', 'aluleth-funnels' ); ?></a>
			</div>
		</div>
		<?php
		if ( Setup_Steps::on() ) {
			echo wp_kses_post( \Aluleth\Core\Setup::card( Setup_Steps::ID, __( 'Your store, your page builder, then your first funnel: from a template, from AI, or brought from CartFlows, FunnelKit or WPFunnels. Every step can be skipped.', 'aluleth-funnels' ) ) );
		}
		?>

		<div class="alfn-tiles">
			<div class="alfn-tile"><span><?php esc_html_e( 'Revenue from funnels', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( $revenue ? implode( ' + ', $revenue ) : Stores::money( $active ? $active[0] : 'woocommerce', 0 ) ); ?></strong></div>
			<div class="alfn-tile"><span><?php esc_html_e( 'From order bumps and one-click offers', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( $extra ? implode( ' + ', $extra ) : Stores::money( $active ? $active[0] : 'woocommerce', 0 ) ); ?></strong></div>
			<div class="alfn-tile"><span><?php esc_html_e( 'Orders', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['orders'] ) ); ?></strong></div>
			<div class="alfn-tile"><span><?php esc_html_e( 'Visits', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['visits'] ) ); ?></strong></div>
			<div class="alfn-tile"><span><?php esc_html_e( 'New contacts from opt-ins', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( number_format_i18n( $totals['optins'] ) ); ?></strong></div>
		</div>

		<div class="alfn-columns">
			<section class="alfn-main-col" aria-label="<?php esc_attr_e( 'Your funnels', 'aluleth-funnels' ); ?>">
				<nav class="alfn-tabs" aria-label="<?php esc_attr_e( 'Status', 'aluleth-funnels' ); ?>">
					<a href="<?php echo esc_url( Admin::url( array( 'period' => $period ) ) ); ?>" class="<?php echo 'live' === $tab ? 'is-on' : ''; ?>" <?php echo 'live' === $tab ? 'aria-current="page"' : ''; ?>>
						<?php
						/* translators: %d: number of funnels. */
						echo esc_html( sprintf( __( 'Live · %d', 'aluleth-funnels' ), count( $live ) ) );
						?>
					</a>
					<?php
					$drafts_url = Admin::url(
						array(
							'tab'    => 'draft',
							'period' => $period,
						)
					);
					?>
					<a href="<?php echo esc_url( $drafts_url ); ?>" class="<?php echo 'draft' === $tab ? 'is-on' : ''; ?>" <?php echo 'draft' === $tab ? 'aria-current="page"' : ''; ?>>
						<?php
						/* translators: %d: number of funnels. */
						echo esc_html( sprintf( __( 'Drafts · %d', 'aluleth-funnels' ), count( $drafts ) ) );
						?>
					</a>
				</nav>
				<?php if ( ! $shown ) : ?>
					<div class="alfn-empty-box">
						<p><strong><?php echo 'draft' === $tab ? esc_html__( 'No draft.', 'aluleth-funnels' ) : esc_html__( 'No live funnel yet.', 'aluleth-funnels' ); ?></strong></p>
						<p><?php esc_html_e( 'A funnel takes visitors from one page to the next: a sales or opt-in page, a checkout made for one offer, then a thank-you page. Every step shows how many people go on.', 'aluleth-funnels' ); ?></p>
						<p><a class="al-button al-button--accent" href="<?php echo esc_url( Admin::url( array( 'view' => 'new' ) ) ); ?>"><?php esc_html_e( 'Make a funnel', 'aluleth-funnels' ); ?></a></p>
					</div>
				<?php endif; ?>
				<?php
				foreach ( $shown as $post ) {
					if ( isset( $numbers[ $post->ID ] ) ) {
						self::card( $numbers[ $post->ID ][0], $numbers[ $post->ID ][1] );
					}
				}
				?>
			</section>

			<aside class="alfn-side">
				<section class="alfn-box">
					<h2><?php esc_html_e( 'Stores', 'aluleth-funnels' ); ?></h2>
					<?php foreach ( Stores::all() as $key => $class ) : ?>
						<p class="alfn-store-line">
							<span class="alfn-dot <?php echo $class::active() ? 'is-on' : ''; ?>" aria-hidden="true"></span>
							<strong><?php echo esc_html( $class::label() ); ?></strong>
							<span><?php echo $class::active() ? esc_html__( 'active: checkout steps can sell with it', 'aluleth-funnels' ) : esc_html__( 'not active', 'aluleth-funnels' ); ?></span>
						</p>
					<?php endforeach; ?>
					<?php if ( ! $active ) : ?>
						<p class="al-help"><?php esc_html_e( 'Without a store, funnels can still collect leads (opt-in steps).', 'aluleth-funnels' ); ?></p>
					<?php endif; ?>
				</section>
				<section class="alfn-box">
					<h2><?php esc_html_e( 'Works with your other Aluleth plugins', 'aluleth-funnels' ); ?></h2>
					<p><?php esc_html_e( 'People who sign up or buy become contacts, with the funnel on their timeline. With Aluleth CRM you can start automations from it, and emails go through Aluleth SMTP when it is active.', 'aluleth-funnels' ); ?></p>
				</section>
			</aside>
		</div>
		<?php
	}

	/**
	 * A funnel card.
	 *
	 * @param array $funnel Funnel data.
	 * @param array $n      Numbers.
	 * @return void
	 */
	private static function card( array $funnel, array $n ) {
		$store = Stores::get( $funnel['store'] );
		?>
		<article class="alfn-card">
			<a class="alfn-mini" href="<?php echo esc_url( Admin::funnel_url( $funnel['id'] ) ); ?>" aria-hidden="true" tabindex="-1">
				<?php foreach ( array_slice( Funnels::path( $funnel ), 0, 5 ) as $sid ) : ?>
					<?php $step = Funnels::step( $sid ); ?>
					<span class="alfn-chip alfn-chip--<?php echo esc_attr( $step ? $step['type'] : 'sales' ); ?>"><?php echo esc_html( $step ? Funnels::type_short( $step['type'] ) : '' ); ?></span>
				<?php endforeach; ?>
				<?php if ( ! $funnel['nodes'] ) : ?>
					<span class="alfn-chip"><?php esc_html_e( 'No step yet', 'aluleth-funnels' ); ?></span>
				<?php endif; ?>
			</a>
			<div class="alfn-card-body">
				<div class="alfn-card-top">
					<div class="alfn-card-name">
						<a href="<?php echo esc_url( Admin::funnel_url( $funnel['id'] ) ); ?>"><?php echo esc_html( $funnel['title'] ); ?></a>
						<span class="alfn-badge alfn-badge--<?php echo esc_attr( $funnel['store'] ); ?>"><?php echo esc_html( $store::label() ); ?></span>
						<?php if ( ! $funnel['live'] ) : ?>
							<span class="alfn-badge"><?php esc_html_e( 'Draft', 'aluleth-funnels' ); ?></span>
						<?php endif; ?>
					</div>
					<div class="alfn-card-actions">
						<a class="al-button al-button--ghost" href="<?php echo esc_url( Admin::funnel_url( $funnel['id'] ) ); ?>"><?php esc_html_e( 'Open', 'aluleth-funnels' ); ?></a>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php Admin::fields_e( 'duplicate' ); ?>
							<input type="hidden" name="funnel" value="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
							<button type="submit" class="al-button al-button--ghost"><?php esc_html_e( 'Duplicate', 'aluleth-funnels' ); ?></button>
						</form>
					</div>
				</div>
				<dl class="alfn-numbers">
					<div><dt><?php esc_html_e( 'Visits', 'aluleth-funnels' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $n['visits'] ) ); ?></dd></div>
					<div><dt><?php echo $n['checkout'] ? esc_html__( 'Bought', 'aluleth-funnels' ) : esc_html__( 'Signed up', 'aluleth-funnels' ); ?></dt><dd><?php echo esc_html( Admin::pct( $n['conv'], $n['visits'] ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Orders', 'aluleth-funnels' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $n['orders'] ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Revenue', 'aluleth-funnels' ); ?></dt><dd><?php echo esc_html( Stores::money( $funnel['store'], $n['revenue'] ) ); ?></dd></div>
				</dl>
				<?php if ( ! $funnel['live'] ) : ?>
					<?php $problem = Actions::problem( $funnel ); ?>
					<p class="alfn-card-note"><?php echo '' !== $problem ? esc_html( $problem ) : esc_html__( 'Ready to go live.', 'aluleth-funnels' ); ?></p>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}
}
