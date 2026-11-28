<?php
/**
 * WP-CLI commands.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage Sar-Zar live prices from the command line.
 */
class Sar_Cli {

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
	 * Shows the current value, source and age of every feed.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp sar-zar status
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string,string> $assoc_args Assoc.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		unset( $args );
		$rows = array();
		foreach ( $this->plugin->feeds()->all() as $key => $feed ) {
			$state  = $this->plugin->store()->state( $key );
			$rows[] = array(
				'feed'    => $key,
				'label'   => $this->plugin->feeds()->label( $key ),
				'value'   => null === $state['value'] ? '' : $state['value'],
				'source'  => $state['source'],
				'updated' => $state['updated_at'] ? gmdate( 'c', (int) $state['updated_at'] ) : '',
				'age_s'   => $state['fetched_at'] ? time() - (int) $state['fetched_at'] : '',
				'stale'   => $state['stale'] ? 'yes' : 'no',
				'error'   => empty( $state['errors'] ) ? '' : (string) reset( $state['errors'] ),
			);
		}
		WP_CLI::log( Sar_Fetcher::is_active() ? __( 'Fetching is on.', 'sar-zar' ) : __( 'Fetching is paused. Start it in the admin or with: wp option update sar_zar_active 1', 'sar-zar' ) );
		WP_CLI\Utils\format_items( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table', $rows, array( 'feed', 'label', 'value', 'source', 'updated', 'age_s', 'stale', 'error' ) );
	}

	/**
	 * Fetches prices now (ignores intervals).
	 *
	 * ## OPTIONS
	 *
	 * [--feed=<feed>]
	 * : Only this feed (comma separated list allowed).
	 *
	 * ## EXAMPLES
	 *
	 *     wp sar-zar fetch
	 *     wp sar-zar fetch --feed=gold18
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string,string> $assoc_args Assoc.
	 * @return void
	 */
	public function fetch( $args, $assoc_args ) {
		unset( $args );
		$keys   = isset( $assoc_args['feed'] ) ? array_filter( array_map( 'sanitize_key', explode( ',', $assoc_args['feed'] ) ) ) : array();
		$report = $this->plugin->fetcher()->fetch( $keys, true );
		if ( isset( $report['_locked'] ) ) {
			WP_CLI::error( __( 'Another fetch is running. Please try again in a few seconds.', 'sar-zar' ) );
		}
		$failed = 0;
		foreach ( $report as $key => $row ) {
			if ( $row['ok'] ) {
				/* translators: 1: feed key, 2: value, 3: source. */
				WP_CLI::success( sprintf( __( '%1$s = %2$s (source: %3$s)', 'sar-zar' ), $key, (string) $row['value'], $row['source'] ) );
			} else {
				++$failed;
				/* translators: 1: feed key, 2: errors. */
				WP_CLI::warning( sprintf( __( '%1$s failed: %2$s', 'sar-zar' ), $key, implode( ' | ', $row['errors'] ) ) );
			}
		}
		if ( empty( $report ) ) {
			WP_CLI::warning( __( 'No enabled feed matched.', 'sar-zar' ) );
		}
		if ( $failed > 0 ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Tests a connection (initialize + tools/list).
	 *
	 * ## OPTIONS
	 *
	 * <connection>
	 * : Connection id.
	 *
	 * @param string[] $args Positional.
	 * @return void
	 */
	public function test( $args ) {
		$id = sanitize_key( $args[0] );
		$this->require_connection( $id );
		try {
			$info = $this->plugin->connections()->test( $id );
		} catch ( Sar_Mcp_Exception $e ) {
			WP_CLI::error( $this->plugin->connections()->describe_error( $id, $e ) );
			return;
		}
		/* translators: 1: server name, 2: server version, 3: protocol version, 4: number of tools. */
		WP_CLI::success( sprintf( __( 'Connected to %1$s %2$s (protocol %3$s), %4$d tools.', 'sar-zar' ), $info['title'] ? $info['title'] : $info['server'], $info['version'], $info['protocol'], $info['tool_count'] ) );
	}

	/**
	 * Lists the tools of a connection.
	 *
	 * ## OPTIONS
	 *
	 * <connection>
	 * : Connection id.
	 *
	 * [--refresh]
	 * : Bypass the 12 hour cache.
	 *
	 * [--format=<format>]
	 * : table, json, csv or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string,string> $assoc_args Assoc.
	 * @return void
	 */
	public function tools( $args, $assoc_args ) {
		$id = sanitize_key( $args[0] );
		$this->require_connection( $id );
		try {
			$tools = $this->plugin->connections()->tools( $id, isset( $assoc_args['refresh'] ) );
		} catch ( Sar_Mcp_Exception $e ) {
			WP_CLI::error( $this->plugin->connections()->describe_error( $id, $e ) );
			return;
		}
		$rows = array();
		foreach ( $tools as $tool ) {
			$schema = isset( $tool['inputSchema']['properties'] ) && is_array( $tool['inputSchema']['properties'] ) ? implode( ',', array_keys( $tool['inputSchema']['properties'] ) ) : '';
			$rows[] = array(
				'name'        => $tool['name'],
				'arguments'   => $schema,
				'description' => isset( $tool['description'] ) ? wp_trim_words( (string) $tool['description'], 15 ) : '',
			);
		}
		WP_CLI\Utils\format_items( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table', $rows, array( 'name', 'arguments', 'description' ) );
	}

	/**
	 * Calls a tool and prints the JSON result.
	 *
	 * ## OPTIONS
	 *
	 * <connection>
	 * : Connection id.
	 *
	 * <tool>
	 * : Tool name.
	 *
	 * [--args=<json>]
	 * : Arguments as a JSON object.
	 * ---
	 * default: {}
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp sar-zar call cafebazaar get_quotes --args='{"symbols":["geram18"]}'
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string,string> $assoc_args Assoc.
	 * @return void
	 */
	public function call( $args, $assoc_args ) {
		$id = sanitize_key( $args[0] );
		$this->require_connection( $id );
		$json    = isset( $assoc_args['args'] ) ? (string) $assoc_args['args'] : '{}';
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			WP_CLI::error( __( 'The arguments must be a valid JSON object.', 'sar-zar' ) );
		}
		try {
			$result = $this->plugin->connections()->call( $id, (string) $args[1], $decoded );
		} catch ( Sar_Mcp_Exception $e ) {
			WP_CLI::error( $this->plugin->connections()->describe_error( $id, $e ) );
			return;
		}
		WP_CLI::line( (string) wp_json_encode( $result['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Recalculates WooCommerce product prices.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Show what would change without saving.
	 *
	 * @param string[]             $args       Positional.
	 * @param array<string,string> $assoc_args Assoc.
	 * @return void
	 */
	public function recalc( $args, $assoc_args ) {
		unset( $args );
		if ( ! class_exists( 'WooCommerce' ) ) {
			WP_CLI::error( __( 'WooCommerce is not active.', 'sar-zar' ) );
		}
		if ( isset( $assoc_args['dry-run'] ) ) {
			$result = Sar_Wc_Recalc::instance()->dry_run( 1000 );
			WP_CLI\Utils\format_items( 'table', $result['rows'], array( 'id', 'name', 'current', 'new', 'skipped' ) );
			return;
		}
		$recalc = Sar_Wc_Recalc::instance();
		$total  = count( $recalc->product_ids() );
		update_option(
			Sar_Wc_Recalc::STATUS_OPTION,
			array(
				'state'   => 'running',
				'total'   => $total,
				'done'    => 0,
				'updated' => 0,
				'skipped' => array(),
				'started' => time(),
				'reason'  => 'cli',
			),
			false
		);
		$offset = 0;
		while ( null !== $offset ) {
			$offset = $recalc->run_batch( $offset );
		}
		$status = $recalc->status();
		/* translators: 1: updated products, 2: skipped products. */
		WP_CLI::success( sprintf( __( '%1$d products updated, %2$d skipped.', 'sar-zar' ), (int) $status['updated'], count( (array) $status['skipped'] ) ) );
	}

	/**
	 * Exits when the connection does not exist.
	 *
	 * @param string $id Id.
	 * @return void
	 */
	private function require_connection( $id ) {
		if ( null === $this->plugin->connections()->get( $id ) ) {
			/* translators: %s: connection id. */
			WP_CLI::error( sprintf( __( 'Unknown connection: %s', 'sar-zar' ), $id ) );
		}
	}
}
