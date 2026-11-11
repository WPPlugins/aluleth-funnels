<?php
/**
 * Funnels › Settings: address of the step pages, who is counted.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Screen_Settings.
 */
final class Screen_Settings {

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			echo '<p>' . esc_html__( 'Only administrators can change the Funnels settings.', 'aluleth-funnels' ) . '</p>';
			return;
		}
		?>
		<div class="alfn-head">
			<div>
				<p class="alfn-crumbs"><a href="<?php echo esc_url( Admin::url() ); ?>"><?php esc_html_e( 'Funnels', 'aluleth-funnels' ); ?></a> › <?php esc_html_e( 'Settings', 'aluleth-funnels' ); ?></p>
				<h1 class="alfn-title"><?php esc_html_e( 'Funnels settings', 'aluleth-funnels' ); ?></h1>
			</div>
			<?php if ( Setup_Steps::on() ) : ?>
				<div class="alfn-head-actions"><a class="al-button al-button--ghost" href="<?php echo esc_url( \Aluleth\Core\Setup::url( Setup_Steps::ID, 'store' ) ); ?>"><?php esc_html_e( 'Open the setup assistant', 'aluleth-funnels' ); ?></a></div>
			<?php endif; ?>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-box alfn-settings">
			<?php Admin::fields_e( 'settings' ); ?>
			<p class="al-field">
				<label for="alfn-base"><?php esc_html_e( 'Funnel pages start with', 'aluleth-funnels' ); ?></label>
				<span class="alfn-slug"><span><?php echo esc_html( untrailingslashit( home_url( '/' ) ) ); ?>/</span><input type="text" id="alfn-base" name="base" value="<?php echo esc_attr( Types::base() ); ?>" maxlength="40" required><span>/…</span></span>
				<span class="al-help"><?php esc_html_e( 'Changing it changes the address of every funnel page: links in ads and emails stop working.', 'aluleth-funnels' ); ?></span>
			</p>
			<h2><?php esc_html_e( 'Store checkout', 'aluleth-funnels' ); ?></h2>
			<p class="al-help"><?php esc_html_e( 'Carts that are not in a funnel can use a funnel checkout too (with its order bump and its thank-you page). Choose a checkout step without products, for example from the “Your store checkout” starter. Set it back to the normal checkout at any time.', 'aluleth-funnels' ); ?></p>
			<?php foreach ( Stores::all() as $key => $class ) : ?>
				<?php
				if ( ! $class::active() ) {
					continue;
				}
				$current = Checkout::store_step_id( $key );
				$choices = Checkout::store_choices( $key );
				?>
				<p class="al-field">
					<label for="alfn-store-<?php echo esc_attr( $key ); ?>">
						<?php
						/* translators: %s: store name. */
						echo esc_html( sprintf( __( '%s checkout', 'aluleth-funnels' ), $class::label() ) );
						?>
					</label>
					<select id="alfn-store-<?php echo esc_attr( $key ); ?>" name="store_checkout[<?php echo esc_attr( $key ); ?>]">
						<?php /* translators: %s: store name. */ ?>
						<option value="0"><?php echo esc_html( sprintf( __( 'Normal %s checkout', 'aluleth-funnels' ), $class::label() ) ); ?></option>
						<?php foreach ( $choices as $sid => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $sid ); ?>" <?php selected( $current, $sid ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( $current && ! Checkout::store_step( $key ) ) : ?>
						<span class="al-help"><?php esc_html_e( 'Its funnel is off: the normal checkout is used until you turn it on.', 'aluleth-funnels' ); ?></span>
					<?php endif; ?>
				</p>
			<?php endforeach; ?>
			<h2 id="alfn-pay"><?php esc_html_e( 'Payment check: one-click offers', 'aluleth-funnels' ); ?></h2>
			<p class="al-help"><?php esc_html_e( 'A one-click offer is charged to the payment the buyer has just made, without asking for it again. Only some payment methods allow it; buyers who paid another way skip the offer page (counted as “skipped”).', 'aluleth-funnels' ); ?></p>
			<?php foreach ( Upsell::methods() as $key => $methods ) : ?>
				<?php $class = Stores::get( $key ); ?>
				<table class="widefat striped alfn-pay-table">
					<caption class="screen-reader-text"><?php echo esc_html( $class::label() ); ?></caption>
					<thead><tr>
						<th scope="col"><?php echo esc_html( $class::label() ); ?></th>
						<th scope="col"><?php esc_html_e( 'One click', 'aluleth-funnels' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Details', 'aluleth-funnels' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $methods as $method ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $method['label'] ); ?></th>
							<td><span class="<?php echo $method['ok'] ? 'alfn-pay-ok' : 'alfn-pay-no'; ?>"><?php echo $method['ok'] ? esc_html__( 'Yes', 'aluleth-funnels' ) : esc_html__( 'No', 'aluleth-funnels' ); ?></span></td>
							<td><?php echo esc_html( $method['text'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endforeach; ?>
			<?php self::tracking(); ?>
			<h2><?php esc_html_e( 'Visits', 'aluleth-funnels' ); ?></h2>
			<p class="al-field">
				<label class="alfn-radio"><input type="checkbox" name="skip_editors" value="1" <?php checked( '1', (string) get_option( 'aluleth_funnels_skip_editors', '1' ) ); ?>> <?php esc_html_e( 'Don’t count visits of people who can edit pages (you and your team)', 'aluleth-funnels' ); ?></label>
			</p>
			<h2><?php esc_html_e( 'What is counted', 'aluleth-funnels' ); ?></h2>
			<p class="al-help"><?php esc_html_e( 'A visit counts once per browser session and step, with a session cookie that holds only the numbers of the steps seen (no identifier, deleted when the browser closes). Bots and link previews are not counted. Funnel pages are never cached, so every visitor gets their own checkout.', 'aluleth-funnels' ); ?></p>
			<p><button type="submit" class="al-button al-button--accent"><?php esc_html_e( 'Save', 'aluleth-funnels' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Pixels of the ad platforms and consent.
	 *
	 * @return void
	 */
	private static function tracking() {
		$t      = Tracking::settings();
		$banner = Tracking::banner();
		$bases  = array(
			'load' => __( 'Load it on funnel pages', 'aluleth-funnels' ),
			'site' => __( 'Already on my site (send the funnel events only)', 'aluleth-funnels' ),
		);
		$base   = static function ( $name, $value ) use ( $bases ) {
			echo '<select id="alfn-tr-' . esc_attr( $name ) . '" name="tracking[' . esc_attr( $name ) . ']">';
			foreach ( $bases as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		};
		?>
		<h2 id="alfn-tracking"><?php esc_html_e( 'Tracking: ad pixels', 'aluleth-funnels' ); ?></h2>
		<p class="al-help"><?php esc_html_e( 'Meta, Google and TikTok learn which ads bring buyers. Their pixels load on funnel pages only, after the visitor allows it, and get the funnel’s events: page seen, sign-up, checkout, order bump added, purchase. A funnel can use other pixels, or none, in its own settings on the canvas.', 'aluleth-funnels' ); ?></p>
		<div class="alfn-tr-grid">
			<fieldset class="alfn-tr-card">
				<legend><?php esc_html_e( 'Meta (Facebook, Instagram)', 'aluleth-funnels' ); ?></legend>
				<p class="al-field"><label for="alfn-tr-meta"><?php esc_html_e( 'Pixel ID', 'aluleth-funnels' ); ?></label><input type="text" id="alfn-tr-meta" name="tracking[meta]" value="<?php echo esc_attr( $t['meta'] ); ?>" inputmode="numeric" autocomplete="off" placeholder="824019375512340"></p>
				<p class="al-field"><label for="alfn-tr-meta_base"><?php esc_html_e( 'Base code', 'aluleth-funnels' ); ?></label><?php $base( 'meta_base', $t['meta_base'] ); ?></p>
				<?php
				/**
				 * More fields of a platform in the tracking settings (Aluleth Funnels Pro: sending from the server).
				 *
				 * @param string $platform meta, google or tiktok.
				 */
				do_action( 'aluleth_funnels_tracking_platform', 'meta' );
				?>
			</fieldset>
			<fieldset class="alfn-tr-card">
				<legend><?php esc_html_e( 'Google', 'aluleth-funnels' ); ?></legend>
				<p class="al-field"><label for="alfn-tr-ga4"><?php esc_html_e( 'Analytics 4 measurement ID', 'aluleth-funnels' ); ?></label><input type="text" id="alfn-tr-ga4" name="tracking[ga4]" value="<?php echo esc_attr( $t['ga4'] ); ?>" autocomplete="off" placeholder="G-7KQ2M9XW4D"></p>
				<p class="al-field"><label for="alfn-tr-ads"><?php esc_html_e( 'Google Ads conversion ID and label of the purchase', 'aluleth-funnels' ); ?></label><input type="text" id="alfn-tr-ads" name="tracking[ads]" value="<?php echo esc_attr( $t['ads'] ); ?>" autocomplete="off" placeholder="AW-11320944/Qf8XCJ2b0aQZ"></p>
				<p class="al-field"><label for="alfn-tr-google_base"><?php esc_html_e( 'Google tag', 'aluleth-funnels' ); ?></label><?php $base( 'google_base', $t['google_base'] ); ?></p>
				<?php
				/** This action is documented above. */
				do_action( 'aluleth_funnels_tracking_platform', 'google' );
				?>
			</fieldset>
			<fieldset class="alfn-tr-card">
				<legend><?php esc_html_e( 'TikTok', 'aluleth-funnels' ); ?></legend>
				<p class="al-field"><label for="alfn-tr-tiktok"><?php esc_html_e( 'Pixel ID', 'aluleth-funnels' ); ?></label><input type="text" id="alfn-tr-tiktok" name="tracking[tiktok]" value="<?php echo esc_attr( $t['tiktok'] ); ?>" autocomplete="off" placeholder="C4ABCD1234EFGH5678IJ"></p>
				<p class="al-field"><label for="alfn-tr-tiktok_base"><?php esc_html_e( 'Base code', 'aluleth-funnels' ); ?></label><?php $base( 'tiktok_base', $t['tiktok_base'] ); ?></p>
				<?php
				/** This action is documented above. */
				do_action( 'aluleth_funnels_tracking_platform', 'tiktok' );
				?>
			</fieldset>
		</div>
		<?php if ( ! has_action( 'aluleth_funnels_tracking_platform' ) ) : ?>
			<p class="al-help"><?php esc_html_e( 'Aluleth Funnels Pro also sends the purchases from your server, so ad blockers and closed tabs no longer hide them.', 'aluleth-funnels' ); ?></p>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Consent', 'aluleth-funnels' ); ?></h3>
		<?php if ( '' !== $banner ) : ?>
			<p class="alfn-tr-found">
				<?php
				/* translators: %s: cookie banner. */
				echo esc_html( sprintf( __( 'Cookie banner found: %s. The pixels wait for the visitor’s choice: Meta, TikTok and Google Ads need “marketing”, Google Analytics “statistics”.', 'aluleth-funnels' ), $banner ) );
				?>
			</p>
		<?php else : ?>
			<p class="alfn-tr-warn"><?php esc_html_e( 'No cookie banner found (one that uses the WP Consent API, such as Complianz, CookieYes, Cookiebot or iubenda). Without one, the pixels stay off.', 'aluleth-funnels' ); ?></p>
		<?php endif; ?>
		<p class="al-field">
			<input type="hidden" name="tracking[open]" value="0">
			<label class="alfn-radio"><input type="checkbox" name="tracking[open]" value="1" <?php checked( $t['open'] ); ?>> <?php esc_html_e( 'No visitor of my site needs to give consent: turn the pixels on without a cookie banner', 'aluleth-funnels' ); ?></label>
			<span class="al-help"><?php esc_html_e( 'Only when a banner is not needed where your visitors live (in Europe it is). With a banner, its choice always wins.', 'aluleth-funnels' ); ?></span>
		</p>
		<p class="al-field">
			<input type="hidden" name="tracking[team]" value="0">
			<label class="alfn-radio"><input type="checkbox" name="tracking[team]" value="1" <?php checked( $t['team'] ); ?>> <?php esc_html_e( 'Never track you and your logged-in team (your test orders never reach your ad accounts)', 'aluleth-funnels' ); ?></label>
		</p>
		<p class="al-help"><?php esc_html_e( 'Google Consent Mode is set for you when the plugin loads the Google tag: everything denied until the visitor chooses. Purchases are sent once the order is paid, with the order number as their id, so each platform counts them once.', 'aluleth-funnels' ); ?></p>
		<?php
	}
}
