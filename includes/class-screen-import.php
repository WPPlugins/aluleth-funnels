<?php
/**
 * Funnels › New funnel › Import: the funnels of CartFlows, FunnelKit and
 * WPFunnels found on this site, a check that says what each part becomes and
 * what can't come over, then the import (switched off, as drafts).
 *
 * Also the tabs of the New funnel screen (Templates, With AI, Import).
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Screen_Import.
 */
final class Screen_Import {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( 'admin_post_aluleth_funnels_migrate', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Tabs of the New funnel screen.
	 *
	 * @param string $current templates, ai or import.
	 * @return void
	 */
	public static function tabs( $current ) {
		/**
		 * Whether the AI funnel maker can be used (Aluleth Funnels Pro, licence active).
		 *
		 * @param bool $on False.
		 */
		$pro  = (bool) apply_filters( 'aluleth_funnels_ai_available', false );
		$tabs = array(
			'templates' => __( 'Templates', 'aluleth-funnels' ),
			'ai'        => __( 'With AI', 'aluleth-funnels' ),
			'import'    => __( 'Import from another plugin', 'aluleth-funnels' ),
		);
		echo '<nav class="alfn-tabs alfn-newtabs" aria-label="' . esc_attr__( 'Ways to start', 'aluleth-funnels' ) . '">';
		foreach ( $tabs as $key => $label ) {
			$args = array( 'view' => 'new' );
			if ( 'templates' !== $key ) {
				$args['tab'] = $key;
			}
			echo '<a href="' . esc_url( Admin::url( $args ) ) . '"' . ( $key === $current ? ' class="is-on" aria-current="page"' : '' ) . '>' . esc_html( $label );
			if ( 'ai' === $key && ! $pro ) {
				echo ' <span class="alfn-pro">PRO</span>';
			}
			echo '</a>';
		}
		echo '</nav>';
	}

	/**
	 * The With AI tab: Aluleth Funnels Pro draws it.
	 *
	 * @return void
	 */
	public static function ai() {
		self::head( __( 'Describe your funnel, AI drafts it', 'aluleth-funnels' ), 'ai' );
		if ( has_action( 'aluleth_funnels_new_ai' ) ) {
			/**
			 * The With AI tab of the New funnel screen (Aluleth Funnels Pro).
			 */
			do_action( 'aluleth_funnels_new_ai' );
			return;
		}
		echo '<div class="alfn-empty-box"><h2>' . esc_html__( 'A whole funnel from a few sentences', 'aluleth-funnels' ) . '</h2><p>' . esc_html__( 'With Aluleth Funnels Pro, say what you sell and pick the products: the AI connected in Settings › Connectors writes the pages of one of our templates, the order bump and offers among your products (prices from your store), and the funnel emails. It is made as a draft, switched off.', 'aluleth-funnels' ) . '</p><p>' . esc_html__( 'AI funnels sell WooCommerce products, so they need WooCommerce. Funnels for FluentCart or Aluleth Commerce and funnels that collect leads without a store are made from a template or a blank funnel.', 'aluleth-funnels' ) . '</p></div>';
	}

	/**
	 * Screen head with the tabs.
	 *
	 * @param string $title   Title.
	 * @param string $current Current tab.
	 * @return void
	 */
	private static function head( $title, $current ) {
		echo '<div class="alfn-head"><div><p class="alfn-crumbs"><a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Funnels', 'aluleth-funnels' ) . '</a> › ' . esc_html__( 'New funnel', 'aluleth-funnels' ) . '</p><h1 class="alfn-title">' . esc_html( $title ) . '</h1></div></div>';
		self::tabs( $current );
	}

	/**
	 * The report saved for the current person (and forgets it).
	 *
	 * @return array|null
	 */
	private static function take_report() {
		$key    = 'alfn_migrate_' . get_current_user_id();
		$report = get_transient( $key );
		delete_transient( $key );
		return is_array( $report ) ? $report : null;
	}

	/**
	 * The Import tab.
	 *
	 * @return void
	 */
	public static function render() {
		self::head( __( 'Bring your funnels from another plugin', 'aluleth-funnels' ), 'import' );
		$report = self::take_report();
		if ( $report ) {
			self::report( $report );
			return;
		}
		$scan = Migrate::scan();
		$done = Migrate::imported();
		$any  = false;
		foreach ( $scan as $source ) {
			$any = $any || $source['funnels'];
		}
		echo '<p class="al-help alfn-import-lead">' . esc_html__( 'Your funnels are read from this site’s database, so the other plugin can be on or switched off. Their pages are copied in the same page builder with their checkout, opt-in, next-step and offer parts swapped for ours; the originals stay as they are. Stats, A/B history and orders stay in the other plugin. Imported funnels start switched off.', 'aluleth-funnels' ) . '</p>';
		if ( ! $any ) {
			echo '<div class="alfn-empty-box"><h2>' . esc_html__( 'No funnel found', 'aluleth-funnels' ) . '</h2><p>' . esc_html__( 'No CartFlows, FunnelKit or WPFunnels funnel was found on this site. When one of them has funnels here, even switched off, they show up on this tab.', 'aluleth-funnels' ) . '</p></div>';
			return;
		}
		$can = current_user_can( 'publish_pages' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="alfn-import">';
		wp_nonce_field( 'aluleth_funnels_migrate' );
		echo '<input type="hidden" name="action" value="aluleth_funnels_migrate">';
		foreach ( $scan as $key => $source ) {
			if ( ! $source['funnels'] ) {
				continue;
			}
			$n = count( $source['funnels'] );
			echo '<fieldset class="alfn-box alfn-import-source"><legend>' . esc_html( $source['label'] ) . ' <span class="alfn-badge">' . esc_html(
				sprintf(
					/* translators: %d: number of funnels. */
					_n( '%d funnel', '%d funnels', $n, 'aluleth-funnels' ),
					$n
				)
			) . '</span> <span class="alfn-badge">' . esc_html( $source['active'] ? __( 'plugin on', 'aluleth-funnels' ) : __( 'plugin off (its data is still here)', 'aluleth-funnels' ) ) . '</span></legend><ul class="alfn-import-list">';
			foreach ( $source['funnels'] as $f ) {
				$ref = $key . ':' . (int) $f['id'];
				$fid = 'alfn-pick-' . $key . '-' . (int) $f['id'];
				echo '<li><input type="checkbox" id="' . esc_attr( $fid ) . '" name="pick[]" value="' . esc_attr( $ref ) . '"' . ( isset( $done[ $ref ] ) ? '' : ' checked' ) . '> <label for="' . esc_attr( $fid ) . '"><b>' . esc_html( '' !== $f['title'] ? $f['title'] : __( '(no name)', 'aluleth-funnels' ) ) . '</b> <span class="al-help">' . esc_html(
					sprintf(
						/* translators: %d: number of steps. */
						_n( '%d step', '%d steps', (int) $f['steps'], 'aluleth-funnels' ),
						(int) $f['steps']
					)
				) . '</span></label>';
				if ( isset( $done[ $ref ] ) ) {
					echo ' <a class="alfn-badge" href="' . esc_url( Admin::funnel_url( $done[ $ref ] ) ) . '">' . esc_html__( 'Imported already: open', 'aluleth-funnels' ) . '</a>';
				}
				echo '</li>';
			}
			echo '</ul></fieldset>';
		}
		echo '<div class="alfn-import-mapping alfn-box"><h2>' . esc_html__( 'What each part becomes', 'aluleth-funnels' ) . '</h2><table class="widefat striped"><tbody>';
		$rows = array(
			array( __( 'Landing or sales page', 'aluleth-funnels' ), __( 'Sales page (a copy of the page)', 'aluleth-funnels' ) ),
			array( __( 'Opt-in step, or a page with an opt-in form', 'aluleth-funnels' ), __( 'Opt-in with our form', 'aluleth-funnels' ) ),
			array( __( 'Checkout: products, quantities, coupon', 'aluleth-funnels' ), __( 'Checkout', 'aluleth-funnels' ) ),
			array( __( 'Order bumps', 'aluleth-funnels' ), __( 'Order bumps: product, price, texts, place', 'aluleth-funnels' ) ),
			array( __( 'Upsells and downsells', 'aluleth-funnels' ), __( 'One-click offers and their paths', 'aluleth-funnels' ) ),
			array( __( 'Thank-you page', 'aluleth-funnels' ), __( 'Thank-you page with our order details', 'aluleth-funnels' ) ),
		);
		foreach ( $rows as $row ) {
			echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( $row[1] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p class="alfn-import-actions"><button type="submit" name="do" value="check" class="al-button al-button--ghost">' . esc_html__( 'Check first', 'aluleth-funnels' ) . '</button> ';
		if ( $can ) {
			echo '<button type="submit" name="do" value="import" class="al-button al-button--accent">' . esc_html__( 'Import the ticked funnels', 'aluleth-funnels' ) . '</button>';
		} else {
			echo '<span class="al-help">' . esc_html__( 'Only people who can publish pages can import funnels (their steps are pages).', 'aluleth-funnels' ) . '</span>';
		}
		echo '</p></form>';
	}

	/**
	 * A check or import report.
	 *
	 * @param array $report kind (check, done), items.
	 * @return void
	 */
	private static function report( array $report ) {
		$check = 'check' === $report['kind'];
		$picks = array();
		$made  = 0;
		foreach ( $report['items'] as $item ) {
			$made += empty( $item['id'] ) ? 0 : 1;
		}
		if ( $check ) {
			echo '<div class="alfn-flash" role="status">' . esc_html__( 'Nothing was made yet. Here is what each funnel would become.', 'aluleth-funnels' ) . '</div>';
		} else {
			echo '<div class="alfn-flash" role="status">' . esc_html(
				sprintf(
					/* translators: %d: number of funnels. */
					_n( '%d funnel imported, switched off. The other plugin was not changed: switch it off when you are ready.', '%d funnels imported, switched off. The other plugin was not changed: switch it off when you are ready.', $made, 'aluleth-funnels' ),
					$made
				)
			) . '</div>';
		}
		foreach ( $report['items'] as $item ) {
			$picks[] = $item['ref'];
			echo '<section class="alfn-box alfn-import-report"><h2>' . esc_html( $item['title'] ) . ' <span class="alfn-badge">' . esc_html( $item['label'] ) . '</span>';
			if ( ! empty( $item['id'] ) ) {
				echo ' <a class="al-button al-button--accent" href="' . esc_url( Admin::funnel_url( (int) $item['id'] ) ) . '">' . esc_html__( 'Open on the canvas', 'aluleth-funnels' ) . '</a>';
			}
			echo '</h2>';
			if ( ! empty( $item['error'] ) ) {
				echo '<p class="alfn-flash alfn-flash--error">' . esc_html( $item['error'] ) . '</p>';
			}
			if ( ! empty( $item['plan'] ) ) {
				echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Step', 'aluleth-funnels' ) . '</th><th scope="col">' . esc_html__( 'Becomes', 'aluleth-funnels' ) . '</th><th scope="col">' . esc_html__( 'Notes', 'aluleth-funnels' ) . '</th></tr></thead><tbody>';
				foreach ( $item['plan']['steps'] as $row ) {
					echo '<tr><td>' . esc_html( $row['title'] ) . '</td><td>' . esc_html( $row['make'] ? $row['type'] . ' · ' . implode( ', ', $row['what'] ) : __( 'Not imported', 'aluleth-funnels' ) ) . '</td><td>';
					foreach ( $row['notes'] as $note ) {
						echo '<span class="alfn-import-note">' . esc_html( $note ) . '</span>';
					}
					echo '</td></tr>';
				}
				echo '</tbody></table>';
				foreach ( $item['plan']['notes'] as $note ) {
					echo '<p class="alfn-import-note">' . esc_html( $note ) . '</p>';
				}
			}
			echo '</section>';
		}
		if ( $check && $picks && current_user_can( 'publish_pages' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'aluleth_funnels_migrate' );
			echo '<input type="hidden" name="action" value="aluleth_funnels_migrate"><input type="hidden" name="do" value="import">';
			foreach ( $picks as $ref ) {
				echo '<input type="hidden" name="pick[]" value="' . esc_attr( $ref ) . '">';
			}
			echo '<p class="alfn-import-actions"><a class="al-button al-button--ghost" href="' . esc_url(
				Admin::url(
					array(
						'view' => 'new',
						'tab'  => 'import',
					)
				)
			) . '">' . esc_html__( 'Back to the list', 'aluleth-funnels' ) . '</a> <button type="submit" class="al-button al-button--accent">' . esc_html(
				sprintf(
					/* translators: %d: number of funnels. */
					_n( 'Import %d funnel', 'Import these %d funnels', count( $picks ), 'aluleth-funnels' ),
					count( $picks )
				)
			) . '</button></p></form>';
		} else {
			echo '<p><a class="al-button al-button--ghost" href="' . esc_url(
				Admin::url(
					array(
						'view' => 'new',
						'tab'  => 'import',
					)
				)
			) . '">' . esc_html__( 'Back to the list', 'aluleth-funnels' ) . '</a></p>';
		}
	}

	/**
	 * Check or import (admin-post).
	 *
	 * @return void
	 */
	public static function handle() {
		check_admin_referer( 'aluleth_funnels_migrate' );
		if ( ! current_user_can( Admin::cap() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage funnels.', 'aluleth-funnels' ), 403 );
		}
		$do    = isset( $_POST['do'] ) && 'import' === sanitize_key( wp_unslash( $_POST['do'] ) ) ? 'import' : 'check';
		$back  = Admin::url(
			array(
				'view' => 'new',
				'tab'  => 'import',
			)
		);
		$picks = isset( $_POST['pick'] ) && is_array( $_POST['pick'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['pick'] ) ) : array();
		$picks = array_slice( array_values( array_unique( $picks ) ), 0, Migrate::MAX );
		if ( 'import' === $do && ! current_user_can( 'publish_pages' ) ) {
			wp_safe_redirect( add_query_arg( 'error', 'alfn_pages', $back ) );
			exit;
		}
		if ( ! $picks ) {
			wp_safe_redirect( add_query_arg( 'error', 'alfn_pick', $back ) );
			exit;
		}
		$items = array();
		foreach ( $picks as $ref ) {
			$parts = explode( ':', $ref, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$source = sanitize_key( $parts[0] );
			$funnel = Migrate::read( $source, absint( $parts[1] ) );
			if ( ! $funnel ) {
				continue;
			}
			$item   = array(
				'ref'   => $source . ':' . absint( $parts[1] ),
				'title' => '' !== $funnel['title'] ? $funnel['title'] : __( '(no name)', 'aluleth-funnels' ),
				'label' => $funnel['label'],
				'plan'  => Migrate::plan( $funnel ),
				'id'    => 0,
				'error' => '',
			);
			$recent = Migrate::imported();
			$mark   = isset( $recent[ $item['ref'] ] ) ? get_post_meta( $recent[ $item['ref'] ], Migrate::META, true ) : array();
			if ( 'import' === $do && is_array( $mark ) && isset( $mark['at'] ) && (int) $mark['at'] > time() - 2 * MINUTE_IN_SECONDS ) {
				// The same form sent twice.
				$item['id'] = $recent[ $item['ref'] ];
			} elseif ( 'import' === $do ) {
				$done = Migrate::import( $funnel );
				if ( is_wp_error( $done ) ) {
					$item['error'] = $done->get_error_message();
				} else {
					$item['id']   = $done['id'];
					$item['plan'] = $done['plan'];
				}
			}
			$items[] = $item;
		}
		set_transient(
			'alfn_migrate_' . get_current_user_id(),
			array(
				'kind'  => 'import' === $do ? 'done' : 'check',
				'items' => $items,
			),
			10 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( $back );
		exit;
	}
}
