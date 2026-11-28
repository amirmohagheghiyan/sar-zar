<?php
/**
 * MCP call log (ring buffer).
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the last N MCP calls in a non-autoloaded option. Never stores secrets.
 */
class Sar_Mcp_Log {

	const OPTION = 'sar_zar_log';
	const MAX    = 200;

	/**
	 * Pending entries written at shutdown.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $pending = array();

	/**
	 * Whether the shutdown flush is registered.
	 *
	 * @var bool
	 */
	private $hooked = false;

	/**
	 * Adds an entry.
	 *
	 * @param string $connection Connection id.
	 * @param string $label      Method or tool name.
	 * @param int    $duration   Duration in ms.
	 * @param int    $status     HTTP status (0 = transport error).
	 * @param string $error      Error text, empty on success.
	 * @return void
	 */
	public function add( $connection, $label, $duration, $status, $error ) {
		$this->pending[] = array(
			'time'       => time(),
			'connection' => sanitize_key( $connection ),
			'tool'       => substr( sanitize_text_field( $label ), 0, 100 ),
			'ms'         => (int) $duration,
			'status'     => (int) $status,
			'error'      => substr( sanitize_text_field( $error ), 0, 300 ),
		);
		if ( ! $this->hooked ) {
			$this->hooked = true;
			add_action( 'shutdown', array( $this, 'flush' ) );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$this->flush();
		}
	}

	/**
	 * Writes pending entries.
	 *
	 * @return void
	 */
	public function flush() {
		if ( empty( $this->pending ) ) {
			return;
		}
		$entries       = array_merge( $this->all(), $this->pending );
		$this->pending = array();
		if ( count( $entries ) > self::MAX ) {
			$entries = array_slice( $entries, -self::MAX );
		}
		update_option( self::OPTION, $entries, false );
	}

	/**
	 * All entries, oldest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all() {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	/**
	 * Most recent entries first.
	 *
	 * @param int $limit Max entries.
	 * @return array<int,array<string,mixed>>
	 */
	public function recent( $limit = 50 ) {
		$this->flush();
		return array_slice( array_reverse( $this->all() ), 0, max( 1, (int) $limit ) );
	}

	/**
	 * Clears the log.
	 *
	 * @return void
	 */
	public function clear() {
		$this->pending = array();
		delete_option( self::OPTION );
	}
}
