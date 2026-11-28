<?php
/**
 * Admin form handlers (admin-post.php).
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles every Sar-Zar admin form with nonce and capability checks.
 */
class Sar_Admin_Actions {

	/**
	 * Plugin.
	 *
	 * @var Sar_Plugin
	 */
	private $plugin;

	/**
	 * Constructor.
	 *
	 * @param Sar_Plugin $plugin Plugin.
	 */
	public function __construct( Sar_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Action => array( method, capability ).
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private function actions() {
		return array(
			'sar_zar_save_connection'   => array( 'save_connection', 'manage_options' ),
			'sar_zar_delete_connection' => array( 'delete_connection', 'manage_options' ),
			'sar_zar_toggle_connection' => array( 'toggle_connection', 'manage_options' ),
			'sar_zar_save_feed'         => array( 'save_feed', 'manage_options' ),
			'sar_zar_delete_feed'       => array( 'delete_feed', 'manage_options' ),
			'sar_zar_reset_feeds'       => array( 'reset_feeds', 'manage_options' ),
			'sar_zar_save_settings'     => array( 'save_settings', 'manage_options' ),
			'sar_zar_save_wc'           => array( 'save_wc', 'manage_woocommerce' ),
			'sar_zar_set_active'        => array( 'set_active', 'manage_options' ),
			'sar_zar_quick_start'       => array( 'quick_start', 'manage_options' ),
			'sar_zar_export'            => array( 'export', 'manage_options' ),
			'sar_zar_import'            => array( 'import', 'manage_options' ),
			'sar_zar_import_navasan'    => array( 'import_navasan', 'manage_options' ),
			'sar_zar_clear_log'         => array( 'clear_log', 'manage_options' ),
		);
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		foreach ( array_keys( $this->actions() ) as $action ) {
			add_action( 'admin_post_' . $action, array( $this, 'dispatch' ) );
		}
	}

	/**
	 * Verifies nonce/capability and runs the handler.
	 *
	 * @return void
	 */
	public function dispatch() {
		$action  = current_action();
		$action  = substr( (string) $action, strlen( 'admin_post_' ) );
		$actions = $this->actions();
		if ( ! isset( $actions[ $action ] ) ) {
			wp_die( esc_html__( 'Unknown action.', 'sar-zar' ) );
		}
		list( $method, $cap ) = $actions[ $action ];
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'sar-zar' ), 403 );
		}
		check_admin_referer( $action );
		call_user_func( array( $this, $method ) );
	}

	/**
	 * Unslashed POST array value.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private function post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in dispatch(); values are sanitized by the repositories.
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : null;
	}

	/**
	 * Redirects back with a notice code.
	 *
	 * @param string              $tab    Tab.
	 * @param string              $notice Notice code.
	 * @param array<string,mixed> $args   Extra args.
	 * @return void
	 */
	private function back( $tab, $notice, array $args = array() ) {
		wp_safe_redirect( Sar_Admin::url( $tab, array_merge( array( 'sar_notice' => $notice ), $args ) ) );
		exit;
	}

	/**
	 * Saves a connection.
	 *
	 * @return void
	 */
	public function save_connection() {
		$raw    = (array) $this->post( 'connection' );
		$result = $this->plugin->connections()->save( $raw );
		if ( is_wp_error( $result ) ) {
			set_transient( 'sar_zar_form_error_' . get_current_user_id(), $result->get_error_message(), 60 );
			$this->back(
				'connections',
				'error',
				array(
					'action' => 'edit',
					'id'     => isset( $raw['id'] ) ? sanitize_key( (string) $raw['id'] ) : '',
				)
			);
		}
		$this->back( 'connections', 'connection_saved', array( 'highlight' => $result ) );
	}

	/**
	 * Deletes a connection.
	 *
	 * @return void
	 */
	public function delete_connection() {
		$this->plugin->connections()->delete( sanitize_key( (string) $this->post( 'id' ) ) );
		$this->back( 'connections', 'connection_deleted' );
	}

	/**
	 * Enables/disables a connection.
	 *
	 * @return void
	 */
	public function toggle_connection() {
		$this->plugin->connections()->set_enabled( sanitize_key( (string) $this->post( 'id' ) ), (bool) $this->post( 'enabled' ) );
		$this->back( 'connections', 'connection_saved' );
	}

	/**
	 * Saves a feed.
	 *
	 * @return void
	 */
	public function save_feed() {
		$raw      = (array) $this->post( 'feed' );
		$original = sanitize_key( (string) $this->post( 'original_key' ) );
		if ( isset( $raw['sources'] ) && is_array( $raw['sources'] ) ) {
			$raw['sources'] = array_values( $raw['sources'] );
		}
		$result = $this->plugin->feeds()->save( $raw, $original );
		if ( is_wp_error( $result ) ) {
			set_transient( 'sar_zar_form_error_' . get_current_user_id(), $result->get_error_message(), 60 );
			$this->back(
				'feeds',
				'error',
				array(
					'action' => 'edit',
					'feed'   => $original,
				)
			);
		}
		if ( '' !== $original && $original !== $result ) {
			$this->plugin->store()->prune_states( array_keys( $this->plugin->feeds()->all() ) );
		}
		$this->back(
			'feeds',
			'feed_saved',
			array(
				'action' => 'edit',
				'feed'   => $result,
			)
		);
	}

	/**
	 * Deletes a feed.
	 *
	 * @return void
	 */
	public function delete_feed() {
		$this->plugin->feeds()->delete( sanitize_key( (string) $this->post( 'feed' ) ) );
		$this->back( 'feeds', 'feed_deleted' );
	}

	/**
	 * Restores default feeds (keeps custom ones).
	 *
	 * @return void
	 */
	public function reset_feeds() {
		$feeds = array_merge( $this->plugin->feeds()->all(), Sar_Feeds::defaults() );
		$this->plugin->feeds()->replace_all( $feeds );
		$this->back( 'feeds', 'feeds_reset' );
	}

	/**
	 * Saves general settings (display or fetching section).
	 *
	 * @return void
	 */
	public function save_settings() {
		$raw     = (array) $this->post( 'settings' );
		$section = sanitize_key( (string) $this->post( 'section' ) );
		$current = Sar_Settings::all();
		$flags   = array(
			'display'  => array( 'live_updates', 'loader', 'highlight' ),
			'fetching' => array( 'ondemand_refresh' ),
			'tools'    => array( 'remove_data' ),
		);
		// Unchecked checkboxes are absent from POST.
		foreach ( isset( $flags[ $section ] ) ? $flags[ $section ] : array() as $flag ) {
			$current[ $flag ] = empty( $raw[ $flag ] ) ? 0 : 1;
		}
		if ( 'fetching' === $section && ! isset( $raw['weekend_days'] ) ) {
			$raw['weekend_days'] = array();
		}
		Sar_Settings::update( array_merge( $current, $raw ) );
		$tab = 'fetching' === $section ? 'feeds' : ( 'tools' === $section ? 'tools' : 'display' );
		$this->back( $tab, 'settings_saved' );
	}

	/**
	 * Saves WooCommerce settings.
	 *
	 * @return void
	 */
	public function save_wc() {
		Sar_Wc_Settings::update( (array) $this->post( 'wc' ) );
		$this->back( 'woocommerce', 'settings_saved' );
	}

	/**
	 * Starts or pauses automatic fetching.
	 *
	 * @return void
	 */
	public function set_active() {
		$active = (bool) $this->post( 'active' );
		update_option( 'sar_zar_active', $active ? 1 : 0, false );
		if ( $active ) {
			wp_clear_scheduled_hook( Sar_Cron::TICK );
			wp_schedule_event( time() + 5, Sar_Cron::SCHEDULE, Sar_Cron::TICK );
			$this->plugin->fetcher()->fetch( array(), true );
		} else {
			wp_clear_scheduled_hook( Sar_Cron::TICK );
		}
		$this->back( sanitize_key( (string) $this->post( 'return_tab' ) ) ? sanitize_key( (string) $this->post( 'return_tab' ) ) : 'dashboard', $active ? 'fetch_started' : 'fetch_paused' );
	}

	/**
	 * Onboarding: stores the Cafe Bazaar token (optional) and starts fetching.
	 *
	 * @return void
	 */
	public function quick_start() {
		$token = trim( (string) $this->post( 'token' ) );
		if ( '' !== $token ) {
			$conns = $this->plugin->connections();
			if ( null === $conns->get( 'cafebazaar' ) ) {
				$conns->add_preset( 'cafebazaar', $token );
			} else {
				$conn            = $conns->get( 'cafebazaar' );
				$conn['secret']  = $token;
				$conn['enabled'] = 1;
				$conns->save( $conn );
			}
		}
		update_option( 'sar_zar_active', 1, false );
		wp_clear_scheduled_hook( Sar_Cron::TICK );
		wp_schedule_event( time() + 5, Sar_Cron::SCHEDULE, Sar_Cron::TICK );
		$this->plugin->fetcher()->fetch( array(), true );
		$this->back( 'dashboard', 'fetch_started' );
	}

	/**
	 * Downloads a JSON export (no secrets).
	 *
	 * @return void
	 */
	public function export() {
		$data = Sar_Importer::export( $this->plugin );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=sar-zar-settings-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Imports a JSON export.
	 *
	 * @return void
	 */
	public function import() {
		$json = (string) $this->post( 'json' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked in dispatch().
		$tmp = isset( $_FILES['file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['file']['tmp_name'] ) ) : '';
		// phpcs:enable
		if ( '' === trim( $json ) && '' !== $tmp && is_uploaded_file( $tmp ) ) {
			$json = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading an uploaded local file.
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			$this->back( 'tools', 'import_invalid' );
		}
		Sar_Importer::import( $this->plugin, $data );
		$this->back( 'tools', 'import_done' );
	}

	/**
	 * Imports settings from the Navasan plugin.
	 *
	 * @return void
	 */
	public function import_navasan() {
		$count = Sar_Importer::import_navasan();
		$this->back( 'tools', $count > 0 ? 'navasan_done' : 'navasan_none' );
	}

	/**
	 * Clears the MCP call log.
	 *
	 * @return void
	 */
	public function clear_log() {
		$this->plugin->log()->clear();
		$this->back( 'logs', 'log_cleared' );
	}
}
