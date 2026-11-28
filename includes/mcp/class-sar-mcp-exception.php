<?php
/**
 * MCP error type.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exception raised by the MCP client. The message is technical (never contains secrets);
 * use Sar_Mcp_Exception::describe() for a translated, admin-facing text.
 */
class Sar_Mcp_Exception extends Exception {

	const NETWORK  = 'network';
	const TLS      = 'tls';
	const AUTH     = 'auth';
	const QUOTA    = 'quota';
	const HTTP     = 'http';
	const PROTOCOL = 'protocol';
	const RPC      = 'rpc';
	const TOOL     = 'tool';
	const SESSION  = 'session';
	const CONFIG   = 'config';

	/**
	 * Error category.
	 *
	 * @var string
	 */
	private $kind;

	/**
	 * HTTP status code, 0 when unknown.
	 *
	 * @var int
	 */
	private $http_status;

	/**
	 * Seconds to wait before retrying (from Retry-After), 0 when unknown.
	 *
	 * @var int
	 */
	private $retry_after;

	/**
	 * Constructor.
	 *
	 * @param string $kind        One of the class constants.
	 * @param string $message     Technical message.
	 * @param int    $http_status HTTP status.
	 * @param int    $retry_after Retry-After seconds.
	 */
	public function __construct( $kind, $message, $http_status = 0, $retry_after = 0 ) {
		parent::__construct( $message, $http_status );
		$this->kind        = (string) $kind;
		$this->http_status = (int) $http_status;
		$this->retry_after = (int) $retry_after;
	}

	/**
	 * Factory (keeps call sites short).
	 *
	 * @param string $kind        One of the class constants.
	 * @param string $message     Technical message (never shown unescaped).
	 * @param int    $http_status HTTP status.
	 * @param int    $retry_after Retry-After seconds.
	 * @return Sar_Mcp_Exception
	 */
	public static function make( $kind, $message, $http_status = 0, $retry_after = 0 ) {
		return new self( $kind, $message, $http_status, $retry_after );
	}

	/**
	 * Error category.
	 *
	 * @return string
	 */
	public function get_kind() {
		return $this->kind;
	}

	/**
	 * HTTP status.
	 *
	 * @return int
	 */
	public function get_http_status() {
		return $this->http_status;
	}

	/**
	 * Retry-After seconds.
	 *
	 * @return int
	 */
	public function get_retry_after() {
		return $this->retry_after;
	}

	/**
	 * Whether the error is worth one retry (network / 5xx).
	 *
	 * @return bool
	 */
	public function is_retryable() {
		return self::NETWORK === $this->kind || ( self::HTTP === $this->kind && $this->http_status >= 500 );
	}

	/**
	 * Translated, admin-facing description.
	 *
	 * @return string
	 */
	public function describe() {
		switch ( $this->kind ) {
			case self::AUTH:
				$label = __( 'Authentication failed: the token is missing, wrong or expired.', 'sar-zar' );
				break;
			case self::QUOTA:
				$label = __( 'Quota exceeded or rate limited (HTTP 429). Fetching is paused for a while; use a longer interval.', 'sar-zar' );
				break;
			case self::TLS:
				$label = __( 'Secure connection (TLS/SSL) to the server failed.', 'sar-zar' );
				break;
			case self::NETWORK:
				$label = __( 'The server could not be reached (network error or timeout).', 'sar-zar' );
				break;
			case self::HTTP:
				/* translators: %d: HTTP status code. */
				$label = sprintf( __( 'The server answered with HTTP status %d.', 'sar-zar' ), $this->http_status );
				break;
			case self::PROTOCOL:
				$label = __( 'The server reply is not a valid MCP response.', 'sar-zar' );
				break;
			case self::RPC:
				$label = __( 'The MCP server returned an error.', 'sar-zar' );
				break;
			case self::TOOL:
				$label = __( 'The tool reported an error.', 'sar-zar' );
				break;
			case self::SESSION:
				$label = __( 'The MCP session expired and could not be renewed.', 'sar-zar' );
				break;
			default:
				$label = __( 'The connection settings are incomplete.', 'sar-zar' );
		}
		$detail = trim( $this->getMessage() );
		return '' === $detail ? $label : $label . ' (' . $detail . ')';
	}
}
