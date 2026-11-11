<?php
/**
 * Aluleth Funnels main class.
 *
 * @package Aluleth\Funnels
 */

namespace Aluleth\Funnels;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress.
 */
final class Plugin {

	/**
	 * Single instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks everything.
	 *
	 * @return void
	 */
	public function boot() {
		add_action( 'init', array( $this, 'maybe_upgrade' ), 6 );
		add_filter( 'aluleth/access/areas', array( $this, 'access_area' ) );
		add_filter( 'aluleth/settings/uninstall', array( $this, 'uninstall_choice' ) );
		add_filter( 'aluleth/event/label', array( $this, 'event_label' ), 10, 2 );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'eraser' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ALULETH_FUNNELS_FILE ), array( $this, 'action_links' ) );
		Types::hooks();
		Blocks::hooks();
		Front::hooks();
		Stores::hooks();
		Upsell::hooks();
		Look::hooks();
		Tracking::hooks();
		Setup_Steps::hooks();
		if ( is_admin() ) {
			Admin::register();
			Screen_Import::hooks();
		}
	}

	/**
	 * Updates the tables when the plugin was updated.
	 *
	 * @return void
	 */
	public function maybe_upgrade() {
		if ( get_option( 'aluleth_funnels_db_version' ) !== Installer::DB_VERSION ) {
			Installer::install();
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Access area "funnels" in Aluleth › Settings › Access.
	 *
	 * @param array $areas Areas.
	 * @return array
	 */
	public function access_area( $areas ) {
		$areas['funnels'] = array(
			'label'   => __( 'Funnels: make, change and turn on funnels, see their numbers', 'aluleth-funnels' ),
			'default' => array(),
			'help'    => __( 'Editing the step pages also needs the right to edit pages.', 'aluleth-funnels' ),
		);
		return $areas;
	}

	/**
	 * "Delete on uninstall" choice in Aluleth › Settings.
	 *
	 * @param array $choices Choices.
	 * @return array
	 */
	public function uninstall_choice( $choices ) {
		$choices['funnels'] = array(
			'option' => 'aluleth_funnels_delete_data',
			'label'  => __( 'Aluleth Funnels: funnels, their pages and numbers', 'aluleth-funnels' ),
			'help'   => __( 'Deleted with the plugin. Orders stay in your store.', 'aluleth-funnels' ),
		);
		return $choices;
	}

	/**
	 * Labels of the funnel events in contact timelines.
	 *
	 * @param string $label Label.
	 * @param object $event Event.
	 * @return string
	 */
	public function event_label( $label, $event ) {
		$data   = is_array( $event->data ) ? $event->data : array();
		$title  = isset( $data['title'] ) ? (string) $data['title'] : '';
		$labels = array(
			/* translators: %s: funnel name. */
			'funnel.optin'     => __( 'Signed up in the funnel %s', 'aluleth-funnels' ),
			/* translators: %s: funnel name. */
			'funnel.purchased' => __( 'Bought in the funnel %s', 'aluleth-funnels' ),
			/* translators: %s: funnel name. */
			'funnel.offer'     => __( 'Took the one-click offer in the funnel %s', 'aluleth-funnels' ),
		);
		return isset( $labels[ $event->type ] ) ? sprintf( $labels[ $event->type ], $title ) : $label;
	}

	/**
	 * Personal data exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function exporter( $exporters ) {
		$exporters['aluleth-funnels'] = array(
			'exporter_friendly_name' => __( 'Aluleth Funnels orders', 'aluleth-funnels' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Personal data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function eraser( $erasers ) {
		$erasers['aluleth-funnels'] = array(
			'eraser_friendly_name' => __( 'Aluleth Funnels', 'aluleth-funnels' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Contact id of an email (0 when none).
	 *
	 * @param string $email Email.
	 * @return int
	 */
	private static function contact_of( $email ) {
		$contact = aluleth_core()->contacts()->get_by_email( $email );
		return $contact ? (int) $contact->id : 0;
	}

	/**
	 * Funnel orders of a person (the orders themselves are exported by the store).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		global $wpdb;
		$contact = self::contact_of( $email );
		$data    = array();
		if ( $contact ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE contact_id = %d ORDER BY id', Installer::table( 'orders' ), $contact ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( (array) $rows as $row ) {
				$data[] = array(
					'group_id'    => 'aluleth-funnels',
					'group_label' => __( 'Funnel orders', 'aluleth-funnels' ),
					'item_id'     => 'aluleth-funnel-order-' . (int) $row->id,
					'data'        => array(
						array(
							'name'  => __( 'Funnel', 'aluleth-funnels' ),
							'value' => get_the_title( (int) $row->funnel_id ),
						),
						array(
							'name'  => __( 'Store and order', 'aluleth-funnels' ),
							'value' => $row->store . ' #' . (int) $row->order_id,
						),
						array(
							'name'  => __( 'Status', 'aluleth-funnels' ),
							'value' => $row->status,
						),
						array(
							'name'  => __( 'Date', 'aluleth-funnels' ),
							'value' => $row->created_at,
						),
					),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Funnel orders no longer name the person (numbers stay).
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		global $wpdb;
		$contact = self::contact_of( $email );
		$rows    = $contact ? (int) $wpdb->update( Installer::table( 'orders' ), array( 'contact_id' => 0 ), array( 'contact_id' => $contact ) ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array(
			'items_removed'  => $rows > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * "Funnels" link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( Admin::url() ) . '">' . esc_html__( 'Funnels', 'aluleth-funnels' ) . '</a>' );
		return $links;
	}
}
