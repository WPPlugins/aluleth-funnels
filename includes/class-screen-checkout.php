<?php
/**
 * Screen of a checkout step (mockups F4 and F5): what the buyer can change,
 * the layout, the fields, express pay and the order bump.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Screen_Checkout.
 */
final class Screen_Checkout {

	/**
	 * Renders the screen.
	 *
	 * @param int $step_id Step id.
	 * @return void
	 */
	public static function render( $step_id ) {
		$step   = Funnels::step( $step_id );
		$funnel = $step ? Funnels::get( $step['funnel'] ) : null;
		if ( ! $step || ! $funnel || 'checkout' !== $step['type'] ) {
			echo '<p>' . esc_html__( 'This checkout step no longer exists.', 'aluleth-funnels' ) . ' <a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Back to the funnels', 'aluleth-funnels' ) . '</a></p>';
			return;
		}
		$store    = Stores::get( $funnel['store'] );
		$woo      = Store_Woo::KEY === $funnel['store'];
		$settings = $step['checkout'];
		$period   = Admin::period();
		$back     = Admin::funnel_url( $funnel['id'], array( 'step' => $step['id'] ) );
		?>
		<div class="alfn-head">
			<div>
				<p class="alfn-crumbs"><a href="<?php echo esc_url( Admin::url() ); ?>"><?php esc_html_e( 'Funnels', 'aluleth-funnels' ); ?></a> › <a href="<?php echo esc_url( $back ); ?>"><?php echo esc_html( $funnel['title'] ); ?></a> › <?php echo esc_html( $step['title'] ); ?></p>
				<h1 class="alfn-title"><?php echo esc_html( Checkout::bump_limit() > 1 ? __( 'Checkout options and order bumps', 'aluleth-funnels' ) : __( 'Checkout options and order bump', 'aluleth-funnels' ) ); ?></h1>
			</div>
			<div class="alfn-head-actions">
				<?php
				Admin::period_form(
					array(
						'view' => 'checkout',
						'step' => $step['id'],
					)
				);
				?>
				<a class="al-button al-button--ghost" href="<?php echo esc_url( Funnels::url( $step['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the checkout', 'aluleth-funnels' ); ?></a>
				<a class="al-button al-button--ghost" href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back to the canvas', 'aluleth-funnels' ); ?></a>
			</div>
		</div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alfn-checkout-form" data-funnel="<?php echo esc_attr( (string) $funnel['id'] ); ?>">
			<?php Admin::fields_e( 'save_checkout' ); ?>
			<input type="hidden" name="step" value="<?php echo esc_attr( (string) $step['id'] ); ?>">
			<div class="alfn-two">
				<section class="alfn-box">
					<h2><?php esc_html_e( 'Products and choices', 'aluleth-funnels' ); ?></h2>
					<?php if ( $step['products'] ) : ?>
						<ul class="alfn-plain-list">
							<?php foreach ( $step['products'] as $line ) : ?>
								<?php $info = $store::active() ? $store::product( $line['id'] ) : null; ?>
								<li><?php echo esc_html( ( $info ? $info['label'] . ' · ' . $info['text'] : '#' . $line['id'] ) . ' × ' . $line['qty'] ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p class="al-help"><?php esc_html_e( 'No product in this checkout yet.', 'aluleth-funnels' ); ?></p>
					<?php endif; ?>
					<p class="al-help"><a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Change the products in the step panel', 'aluleth-funnels' ); ?></a></p>
					<fieldset class="alfn-fieldset">
						<legend><?php esc_html_e( 'With several products, the buyer…', 'aluleth-funnels' ); ?></legend>
						<label class="alfn-radio"><input type="radio" name="choice" value="all" <?php checked( 'all', $settings['choice'] ); ?>> <?php esc_html_e( 'buys all of them', 'aluleth-funnels' ); ?></label>
						<label class="alfn-radio"><input type="radio" name="choice" value="one" <?php checked( 'one', $settings['choice'] ); ?>> <?php esc_html_e( 'chooses one of them (the first one is chosen to start with)', 'aluleth-funnels' ); ?></label>
					</fieldset>
					<p class="al-field"><label class="alfn-check"><input type="checkbox" name="qty" value="1" <?php checked( $settings['qty'] ); ?>> <?php esc_html_e( 'The buyer can change the quantity', 'aluleth-funnels' ); ?></label></p>
					<?php
					/**
					 * Layout of a checkout step as the screen shows it ('1', '2', or a layout of Aluleth Funnels Pro).
					 *
					 * @param string $layout Layout.
					 * @param array  $step   Step.
					 */
					$layout = (string) apply_filters( 'aluleth_funnels_checkout_layout', (string) $settings['columns'], $step );
					?>
					<fieldset class="alfn-fieldset alfn-layouts">
						<legend><?php esc_html_e( 'Layout', 'aluleth-funnels' ); ?></legend>
						<label class="alfn-radio"><input type="radio" name="columns" value="2" <?php checked( '2', $layout ); ?>> <?php esc_html_e( 'Two columns (order summary on the side)', 'aluleth-funnels' ); ?></label>
						<label class="alfn-radio"><input type="radio" name="columns" value="1" <?php checked( '1', $layout ); ?>> <?php esc_html_e( 'One column (order summary on top)', 'aluleth-funnels' ); ?></label>
						<?php
						/**
						 * More layouts of a checkout step (Aluleth Funnels Pro).
						 *
						 * @param array  $step   Step.
						 * @param array  $funnel Funnel.
						 * @param string $layout Layout chosen.
						 */
						do_action( 'aluleth_funnels_checkout_layouts', $step, $funnel, $layout );
						?>
					</fieldset>
					<?php if ( $woo ) : ?>
						<p class="al-field"><label class="alfn-check"><input type="checkbox" name="express" value="1" <?php checked( $settings['express'] ); ?>> <?php esc_html_e( 'Express pay buttons at the top (Apple Pay, Google Pay… when your payment plugins offer them)', 'aluleth-funnels' ); ?></label></p>
					<?php endif; ?>
				</section>
				<section class="alfn-box">
					<h2><?php esc_html_e( 'Fields', 'aluleth-funnels' ); ?></h2>
					<?php if ( $woo ) : ?>
						<p class="al-help"><?php esc_html_e( 'Email, first name and country are always asked. The other fields follow your WooCommerce settings unless you choose here, for this checkout only.', 'aluleth-funnels' ); ?></p>
						<table class="widefat striped alfn-fields-table">
							<thead><tr><th scope="col"><?php esc_html_e( 'Field', 'aluleth-funnels' ); ?></th><th scope="col"><?php esc_html_e( 'In this checkout', 'aluleth-funnels' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( Checkout::fields() as $key => $field ) : ?>
								<tr>
									<th scope="row"><label for="alfn-field-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label><span class="al-help"><?php echo esc_html( $field['help'] ); ?></span></th>
									<td><select id="alfn-field-<?php echo esc_attr( $key ); ?>" name="fields[<?php echo esc_attr( $key ); ?>]">
										<?php foreach ( array_merge( array( 'store' ), $field['choices'] ) as $choice ) : ?>
											<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $settings['fields'][ $key ], $choice ); ?>><?php echo esc_html( Checkout::choice_label( $choice ) ); ?></option>
										<?php endforeach; ?>
									</select></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php else : ?>
						<?php if ( Store_Commerce::KEY === $funnel['store'] ) : ?>
							<p class="al-help"><?php esc_html_e( 'Aluleth Commerce checkouts ask the fields set in Commerce › Settings › Checkout.', 'aluleth-funnels' ); ?></p>
						<?php else : ?>
							<p class="al-help"><?php esc_html_e( 'FluentCart checkouts ask the fields set in FluentCart › Settings › Checkout fields.', 'aluleth-funnels' ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
				</section>
			</div>

			<?php
			/**
			 * More sections of the checkout screen, before the order bumps (Aluleth Funnels Pro).
			 *
			 * @param array  $step   Step.
			 * @param array  $funnel Funnel.
			 * @param string $period Period of the numbers (days).
			 */
			do_action( 'aluleth_funnels_checkout_sections', $step, $funnel, $period );
			self::bumps_section( $step, $funnel, $period );
			?>
			<p><button type="submit" class="al-button al-button--accent"><?php esc_html_e( 'Save the checkout', 'aluleth-funnels' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * The order bumps of a checkout (one in the free plugin).
	 *
	 * @param array  $step   Step.
	 * @param array  $funnel Funnel.
	 * @param string $period Period.
	 * @return void
	 */
	private static function bumps_section( array $step, array $funnel, $period ) {
		$limit   = Checkout::bump_limit();
		$bumps   = array_slice( $step['bumps'], 0, $limit );
		$since   = Stats::since( $period );
		$visits  = Stats::funnel( $funnel['id'], $since );
		$orders  = Orders::bumps( $funnel['id'], $since );
		$numbers = Orders::bump_numbers( $funnel['id'], $since );
		$count   = count( $bumps );
		?>
		<section class="alfn-box alfn-bump-box">
			<h2><?php echo esc_html( $limit > 1 ? __( 'Order bumps', 'aluleth-funnels' ) : __( 'Order bump', 'aluleth-funnels' ) ); ?></h2>
			<?php if ( $limit > 1 ) : ?>
				<p class="al-help">
					<?php
					/* translators: %d: most bumps in one checkout. */
					echo esc_html( sprintf( __( 'Up to %d bumps. They show together, in this order.', 'aluleth-funnels' ), $limit ) );
					?>
				</p>
			<?php else : ?>
				<?php
				$b = isset( $orders[ $step['id'] ] ) ? $orders[ $step['id'] ] : array(
					'orders' => 0,
					'taken'  => 0,
					'added'  => 0,
				);
				?>
				<div class="alfn-panel-stats">
					<div><span><?php esc_html_e( 'Shown', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( number_format_i18n( isset( $visits['steps'][ $step['id'] ] ) ? $visits['steps'][ $step['id'] ]['visits'] : 0 ) ); ?></strong></div>
					<div><span><?php esc_html_e( 'Taken', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( number_format_i18n( $b['taken'] ) ); ?></strong> <small>
					<?php
					/* translators: %s: percentage of buyers. */
					echo esc_html( sprintf( __( '%s of buyers', 'aluleth-funnels' ), Admin::pct( $b['taken'], $b['orders'] ) ) );
					?>
					</small></div>
					<div><span><?php esc_html_e( 'Added', 'aluleth-funnels' ); ?></span><strong><?php echo esc_html( Stores::money( $funnel['store'], $b['added'] ) ); ?></strong></div>
				</div>
			<?php endif; ?>
			<?php foreach ( $bumps as $i => $bump ) : ?>
				<?php self::bump_fields( $step, $funnel, $bump, $i, $count, isset( $numbers[ $step['id'] ][ $bump['key'] ] ) ? $numbers[ $step['id'] ][ $bump['key'] ] : null ); ?>
			<?php endforeach; ?>
			<?php if ( $count < $limit ) : ?>
				<details class="alfn-bump-new">
					<summary class="al-button al-button--ghost"><?php esc_html_e( 'Add a bump', 'aluleth-funnels' ); ?></summary>
					<?php self::bump_fields( $step, $funnel, Checkout::bump( array( 'key' => '' ) ), $count, $count + 1, null, true ); ?>
				</details>
			<?php endif; ?>
			<p class="al-help"><?php esc_html_e( 'When ticked, the product is added to the order. It is paid with the order, so it works with every payment method. The bump price only applies in this checkout.', 'aluleth-funnels' ); ?></p>
		</section>
		<?php
	}

	/**
	 * Fields of one order bump.
	 *
	 * @param array      $step    Step.
	 * @param array      $funnel  Funnel.
	 * @param array      $bump    Bump.
	 * @param int        $i       Position (0: first).
	 * @param int        $count   Bumps in the list.
	 * @param array|null $numbers Its numbers (shown, taken, added), when several bumps.
	 * @param bool       $is_new  A bump not saved yet.
	 * @return void
	 */
	private static function bump_fields( array $step, array $funnel, array $bump, $i, $count, $numbers, $is_new = false ) {
		$store   = Stores::get( $funnel['store'] );
		$product = $bump['product'] && $store::active() ? $store::product( $bump['product'] ) : null;
		$several = Checkout::bump_limit() > 1;
		$uid     = 'alfn-bump-' . (int) $i;
		$name    = 'bumps[' . (int) $i . ']';
		?>
		<fieldset class="alfn-bump-item<?php echo $several ? ' is-several' : ''; ?>">
			<?php if ( $several ) : ?>
				<legend>
					<?php
					/* translators: 1: position, 2: product name. */
					echo esc_html( $is_new ? __( 'New bump', 'aluleth-funnels' ) : sprintf( __( 'Bump %1$d · %2$s', 'aluleth-funnels' ), $i + 1, $product ? $product['label'] : __( 'no product yet', 'aluleth-funnels' ) ) );
					?>
				</legend>
				<?php if ( ! $is_new ) : ?>
					<p class="alfn-bump-numbers al-help">
						<?php
						$numbers = $numbers ? $numbers : array(
							'shown' => 0,
							'taken' => 0,
							'added' => 0,
						);
						/* translators: 1: buyers who took it, 2: buyers who saw it, 3: percentage, 4: amount added. */
						echo esc_html( sprintf( __( 'Taken by %1$s of %2$s buyers who saw it (%3$s) · added %4$s', 'aluleth-funnels' ), number_format_i18n( $numbers['taken'] ), number_format_i18n( $numbers['shown'] ), Admin::pct( $numbers['taken'], $numbers['shown'] ), Stores::money( $funnel['store'], $numbers['added'] ) ) );
						?>
					</p>
					<div class="alfn-bump-order">
						<label for="<?php echo esc_attr( $uid ); ?>-pos"><?php esc_html_e( 'Position', 'aluleth-funnels' ); ?></label>
						<select id="<?php echo esc_attr( $uid ); ?>-pos" name="<?php echo esc_attr( $name . '[position]' ); ?>">
							<?php for ( $p = 1; $p <= $count; $p++ ) : ?>
								<option value="<?php echo esc_attr( (string) $p ); ?>" <?php selected( $i + 1, $p ); ?>><?php echo esc_html( number_format_i18n( $p ) ); ?></option>
							<?php endfor; ?>
						</select>
						<label class="alfn-check"><input type="checkbox" name="<?php echo esc_attr( $name . '[remove]' ); ?>" value="1"> <?php esc_html_e( 'Delete this bump', 'aluleth-funnels' ); ?></label>
					</div>
				<?php else : ?>
					<input type="hidden" name="<?php echo esc_attr( $name . '[position]' ); ?>" value="<?php echo esc_attr( (string) ( $i + 1 ) ); ?>">
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( ! $several && Checkout::has_rules( $bump ) ) : ?>
				<p class="al-help alfn-bump-rules-note"><?php esc_html_e( 'This bump has conditions made with Aluleth Funnels Pro (a separate plugin): it shows only while that plugin is active.', 'aluleth-funnels' ); ?></p>
			<?php endif; ?>
			<input type="hidden" name="<?php echo esc_attr( $name . '[key]' ); ?>" value="<?php echo esc_attr( $is_new ? '' : $bump['key'] ); ?>">
			<p class="al-field"><label class="alfn-check"><input type="checkbox" name="<?php echo esc_attr( $name . '[on]' ); ?>" value="1" <?php checked( $bump['on'] ); ?>> <?php echo esc_html( $several ? __( 'On (offer this product with a tick box)', 'aluleth-funnels' ) : __( 'Offer one more product with a tick box in this checkout', 'aluleth-funnels' ) ); ?></label></p>
			<div class="alfn-two">
				<div>
					<div class="alfn-bump-product">
						<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-id"><?php esc_html_e( 'Product (ID)', 'aluleth-funnels' ); ?></label>
							<input type="number" id="<?php echo esc_attr( $uid ); ?>-id" name="<?php echo esc_attr( $name . '[product]' ); ?>" data-alfn-single="1" min="0" class="small-text" value="<?php echo esc_attr( $bump['product'] ? (string) $bump['product'] : '' ); ?>">
							<span class="alfn-bump-name al-help"><?php echo esc_html( $product ? $product['label'] . ' · ' . $product['text'] : ( $bump['product'] ? __( 'Not for sale at the moment.', 'aluleth-funnels' ) : '' ) ); ?></span></p>
						<div class="alfn-search alfn-bump-search" hidden>
							<label for="<?php echo esc_attr( $uid ); ?>-search"><?php esc_html_e( 'Find a product', 'aluleth-funnels' ); ?></label>
							<input type="search" id="<?php echo esc_attr( $uid ); ?>-search" class="alfn-search-input" autocomplete="off" placeholder="<?php esc_attr_e( 'Name or SKU', 'aluleth-funnels' ); ?>">
							<ul class="alfn-results" aria-label="<?php esc_attr_e( 'Products found', 'aluleth-funnels' ); ?>"></ul>
							<p class="screen-reader-text alfn-results-count" role="status" aria-live="polite"></p>
						</div>
					</div>
					<fieldset class="alfn-fieldset">
						<legend><?php esc_html_e( 'Price in the bump', 'aluleth-funnels' ); ?></legend>
						<?php
						$modes = array(
							'none'    => __( 'Store price', 'aluleth-funnels' ),
							'percent' => __( '% off', 'aluleth-funnels' ),
							'amount'  => __( 'Amount off', 'aluleth-funnels' ),
							'fixed'   => __( 'Fixed price', 'aluleth-funnels' ),
						);
						?>
						<?php foreach ( $modes as $mode => $label ) : ?>
							<label class="alfn-radio"><input type="radio" name="<?php echo esc_attr( $name . '[mode]' ); ?>" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $mode, $bump['mode'] ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
						<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-value"><?php esc_html_e( 'Value (a percentage, or an amount like 12.50)', 'aluleth-funnels' ); ?></label>
							<input type="text" inputmode="decimal" id="<?php echo esc_attr( $uid ); ?>-value" name="<?php echo esc_attr( $name . '[value]' ); ?>" class="small-text" value="<?php echo esc_attr( 'percent' === $bump['mode'] ? (string) $bump['value'] : ( 'none' === $bump['mode'] ? '' : number_format( $bump['value'] / 100, 2, '.', '' ) ) ); ?>"></p>
					</fieldset>
				</div>
				<div>
					<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-headline"><?php esc_html_e( 'Headline (the tick box label)', 'aluleth-funnels' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $uid ); ?>-headline" name="<?php echo esc_attr( $name . '[headline]' ); ?>" maxlength="120" value="<?php echo esc_attr( $bump['headline'] ); ?>" placeholder="<?php esc_attr_e( 'Yes, add {product} for {price}', 'aluleth-funnels' ); ?>">
						<span class="al-help"><?php esc_html_e( '{product} and {price} are replaced by the product name and the bump price.', 'aluleth-funnels' ); ?></span></p>
					<p class="al-field"><label for="<?php echo esc_attr( $uid ); ?>-text"><?php esc_html_e( 'Text', 'aluleth-funnels' ); ?></label>
						<textarea id="<?php echo esc_attr( $uid ); ?>-text" name="<?php echo esc_attr( $name . '[text]' ); ?>" rows="3" maxlength="400"><?php echo esc_textarea( $bump['text'] ); ?></textarea></p>
					<fieldset class="alfn-fieldset alfn-looks">
						<legend><?php esc_html_e( 'Look', 'aluleth-funnels' ); ?></legend>
						<?php foreach ( Checkout::looks() as $key => $label ) : ?>
							<label class="alfn-look alfn-look--<?php echo esc_attr( $key ); ?>"><input type="radio" name="<?php echo esc_attr( $name . '[look]' ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $bump['look'] ); ?>> <span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
					</fieldset>
					<fieldset class="alfn-fieldset">
						<legend><?php esc_html_e( 'Where', 'aluleth-funnels' ); ?></legend>
						<?php foreach ( Checkout::places() as $key => $label ) : ?>
							<label class="alfn-radio"><input type="radio" name="<?php echo esc_attr( $name . '[place]' ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $bump['place'] ); ?>> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</fieldset>
				</div>
			</div>
			<fieldset class="alfn-fieldset alfn-bump-kind">
				<legend><?php esc_html_e( 'When ticked, the product…', 'aluleth-funnels' ); ?></legend>
				<label class="alfn-radio"><input type="radio" name="<?php echo esc_attr( $name . '[kind]' ); ?>" value="add" <?php checked( 'replace' !== $bump['kind'] ); ?>> <?php esc_html_e( 'is added to the order', 'aluleth-funnels' ); ?></label>
				<label class="alfn-radio"><input type="radio" name="<?php echo esc_attr( $name . '[kind]' ); ?>" value="replace" <?php checked( 'replace', $bump['kind'] ); ?>> <?php esc_html_e( 'replaces the products of this checkout (an upgrade or a bundle)', 'aluleth-funnels' ); ?></label>
			</fieldset>
			<?php
			/**
			 * More fields of an order bump (Aluleth Funnels Pro: conditions).
			 *
			 * @param array  $bump   Bump.
			 * @param string $name   Field name prefix (bumps[i]).
			 * @param string $uid    Id prefix.
			 * @param array  $step   Step.
			 * @param array  $funnel Funnel.
			 */
			do_action( 'aluleth_funnels_bump_fields', $bump, $name, $uid, $step, $funnel );
			?>
		</fieldset>
		<?php
	}
}
