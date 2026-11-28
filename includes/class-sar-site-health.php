<?php
/**
 * Site Health tests.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds "prices are fresh", "connections reachable" and "cron running" tests.
 */
class Sar_Site_Health {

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
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'site_status_tests', array( $this, 'tests' ) );
	}

	/**
	 * Registers tests.
	 *
	 * @param array<string,mixed> $tests Tests.
	 * @return array<string,mixed>
	 */
	public function tests( $tests ) {
		$tests['direct']['sar_zar_fresh']       = array(
			'label' => __( 'Sar-Zar prices are fresh', 'sar-zar' ),
			'test'  => array( $this, 'test_fresh' ),
		);
		$tests['direct']['sar_zar_connections'] = array(
			'label' => __( 'Sar-Zar connections are reachable', 'sar-zar' ),
			'test'  => array( $this, 'test_connections' ),
		);
		$tests['direct']['sar_zar_snapshot']    = array(
			'label' => __( 'Sar-Zar static price file is writable', 'sar-zar' ),
			'test'  => array( $this, 'test_snapshot' ),
		);
		$tests['direct']['sar_zar_cron']        = array(
			'label' => __( 'Sar-Zar scheduled fetching is running', 'sar-zar' ),
			'test'  => array( $this, 'test_cron' ),
		);
		return $tests;
	}

	/**
	 * Result helper.
	 *
	 * @param string $test        Test id.
	 * @param string $status      good|recommended|critical.
	 * @param string $label       Label.
	 * @param string $description Description (plain text).
	 * @return array<string,mixed>
	 */
	private function result( $test, $status, $label, $description ) {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Sar-Zar', 'sar-zar' ),
				'color' => 'good' === $status ? 'blue' : 'orange',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => 'good' === $status ? '' : '<p><a href="' . esc_url( Sar_Admin::url() ) . '">' . esc_html__( 'Open Sar-Zar', 'sar-zar' ) . '</a></p>',
			'test'        => $test,
		);
	}

	/**
	 * Prices are fresh.
	 *
	 * @return array<string,mixed>
	 */
	public function test_fresh() {
		if ( ! Sar_Fetcher::is_active() ) {
			return $this->result( 'sar_zar_fresh', 'recommended', __( 'Sar-Zar fetching is not started', 'sar-zar' ), __( 'Start fetching on the Sar-Zar dashboard to show live prices.', 'sar-zar' ) );
		}
		$threshold = (int) Sar_Settings::get( 'stale_notice_after' );
		$stale     = array();
		foreach ( $this->plugin->feeds()->enabled() as $key => $feed ) {
			if ( ! empty( $feed['manual_override'] ) ) {
				continue;
			}
			$state = $this->plugin->store()->state( $key );
			if ( null === $state['value'] || ( ! empty( $state['fail_since'] ) && time() - (int) $state['fail_since'] > $threshold ) ) {
				$stale[] = $this->plugin->feeds()->label( $key );
			}
		}
		if ( empty( $stale ) ) {
			return $this->result( 'sar_zar_fresh', 'good', __( 'Sar-Zar prices are fresh', 'sar-zar' ), __( 'Every enabled price feed was updated recently.', 'sar-zar' ) );
		}
		/* translators: %s: list of feeds. */
		return $this->result( 'sar_zar_fresh', 'recommended', __( 'Some Sar-Zar prices are outdated', 'sar-zar' ), sprintf( __( 'These feeds could not be updated and show the last good value: %s.', 'sar-zar' ), implode( '، ', $stale ) ) );
	}

	/**
	 * Connections reachable (last known status, no network call).
	 *
	 * @return array<string,mixed>
	 */
	public function test_connections() {
		$failing = array();
		$conns   = $this->plugin->connections();
		foreach ( $conns->all() as $id => $conn ) {
			if ( empty( $conn['enabled'] ) ) {
				continue;
			}
			$status = $conns->status( $id );
			if ( ! empty( $status ) && empty( $status['ok'] ) ) {
				$failing[] = $conn['name'];
			}
		}
		$weak = 'none' === Sar_Crypto::method();
		if ( empty( $failing ) && ! $weak ) {
			return $this->result( 'sar_zar_connections', 'good', __( 'Sar-Zar connections are reachable', 'sar-zar' ), __( 'No enabled connection reported an error on its last call.', 'sar-zar' ) );
		}
		$text = empty( $failing ) ? '' : sprintf(
			/* translators: %s: list of connections. */
			__( 'The last call failed for: %s. See Sar-Zar → Reports for details.', 'sar-zar' ),
			implode( '، ', $failing )
		);
		if ( $weak ) {
			$text .= ' ' . __( 'Neither libsodium nor OpenSSL is available, so tokens are stored only encoded, not encrypted.', 'sar-zar' );
		}
		return $this->result( 'sar_zar_connections', 'recommended', __( 'A Sar-Zar connection has problems', 'sar-zar' ), trim( $text ) );
	}

	/**
	 * Static snapshot writable.
	 *
	 * @return array<string,mixed>
	 */
	public function test_snapshot() {
		if ( Sar_Snapshot::has_failed() ) {
			return $this->result( 'sar_zar_snapshot', 'recommended', __( 'Sar-Zar cannot write its static price file', 'sar-zar' ), __( 'The folder wp-content/uploads/sar-zar is not writable, so live prices are loaded through the REST API, which starts WordPress on every refresh. Make the uploads folder writable to reduce server load.', 'sar-zar' ) );
		}
		return $this->result( 'sar_zar_snapshot', 'good', __( 'Sar-Zar static price file is writable', 'sar-zar' ), __( 'Live prices are served from a static file without starting WordPress.', 'sar-zar' ) );
	}

	/**
	 * Cron running.
	 *
	 * @return array<string,mixed>
	 */
	public function test_cron() {
		if ( ! Sar_Fetcher::is_active() ) {
			return $this->result( 'sar_zar_cron', 'good', __( 'Sar-Zar scheduled fetching is idle', 'sar-zar' ), __( 'Fetching has not been started, so no schedule is needed.', 'sar-zar' ) );
		}
		$last     = (int) get_option( 'sar_zar_last_tick', 0 );
		$interval = Sar_Cron::interval();
		$next     = wp_next_scheduled( Sar_Cron::TICK );
		if ( $next && $last && ( time() - $last ) < max( 15 * MINUTE_IN_SECONDS, 5 * $interval ) ) {
			return $this->result( 'sar_zar_cron', 'good', __( 'Sar-Zar scheduled fetching is running', 'sar-zar' ), __( 'The fetch event ran recently.', 'sar-zar' ) );
		}
		return $this->result( 'sar_zar_cron', 'recommended', __( 'Sar-Zar scheduled fetching is late', 'sar-zar' ), __( 'The fetch event did not run recently. WP-Cron needs visitors; add a real cron job (see the Sar-Zar dashboard).', 'sar-zar' ) );
	}
}
