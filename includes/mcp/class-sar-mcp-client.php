<?php
/**
 * Streamable HTTP MCP client.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * A small, dependency-free Model Context Protocol client for the Streamable HTTP transport.
 *
 * Supports JSON and SSE replies, Mcp-Session-Id sessions, protocol negotiation,
 * retries on network/5xx errors and explicit auth/quota errors.
 */
class Sar_Mcp_Client {

	/**
	 * Supported protocol versions, newest first.
	 *
	 * @var string[]
	 */
	const PROTOCOL_VERSIONS = array( '2025-06-18', '2025-03-26' );

	/**
	 * How long a successful initialize is trusted for session-less servers (seconds).
	 */
	const INIT_TTL = 3600;

	/**
	 * Connection config: id, url, headers, timeout.
	 *
	 * @var array<string,mixed>
	 */
	private $config;

	/**
	 * HTTP transport.
	 *
	 * @var Sar_Mcp_Transport
	 */
	private $transport;

	/**
	 * Persistent state loader (returns array).
	 *
	 * @var callable|null
	 */
	private $state_get;

	/**
	 * Persistent state saver (receives array).
	 *
	 * @var callable|null
	 */
	private $state_set;

	/**
	 * In-memory state.
	 *
	 * @var array<string,mixed>|null
	 */
	private $state;

	/**
	 * Call logger.
	 *
	 * @var Sar_Mcp_Log|null
	 */
	private $log;

	/**
	 * Sleep function (microseconds), replaceable in tests.
	 *
	 * @var callable
	 */
	private $sleeper;

	/**
	 * JSON-RPC id counter.
	 *
	 * @var int
	 */
	private $next_id = 1;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $config    Keys: id (string), url (string), headers (array), timeout (float), retries (int).
	 * @param Sar_Mcp_Transport   $transport HTTP transport.
	 * @param callable|null       $state_get Returns the persisted state array.
	 * @param callable|null       $state_set Persists the state array.
	 * @param Sar_Mcp_Log|null    $log       Logger.
	 */
	public function __construct( array $config, Sar_Mcp_Transport $transport, $state_get = null, $state_set = null, $log = null ) {
		$this->config    = array_merge(
			array(
				'id'      => '',
				'url'     => '',
				'headers' => array(),
				'timeout' => 8.0,
				'retries' => 1,
			),
			$config
		);
		$this->transport = $transport;
		$this->state_get = $state_get;
		$this->state_set = $state_set;
		$this->log       = $log;
		$this->sleeper   = 'usleep';
	}

	/**
	 * Replaces the sleep function (tests).
	 *
	 * @param callable $sleeper Receives microseconds.
	 * @return void
	 */
	public function set_sleeper( $sleeper ) {
		$this->sleeper = $sleeper;
	}

	/**
	 * Current state.
	 *
	 * @return array<string,mixed>
	 */
	public function get_state() {
		if ( null === $this->state ) {
			$loaded      = $this->state_get ? call_user_func( $this->state_get ) : array();
			$this->state = is_array( $loaded ) ? $loaded : array();
		}
		return $this->state;
	}

	/**
	 * Updates and persists state.
	 *
	 * @param array<string,mixed> $state New state.
	 * @return void
	 */
	private function save_state( array $state ) {
		$this->state = $state;
		if ( $this->state_set ) {
			call_user_func( $this->state_set, $state );
		}
	}

	/**
	 * Forgets the session and initialization.
	 *
	 * @return void
	 */
	public function reset() {
		$this->save_state( array() );
	}

	/**
	 * Runs the initialize handshake.
	 *
	 * @return array<string,mixed> Server info: protocol, server_info, instructions, capabilities, session.
	 * @throws Sar_Mcp_Exception On failure.
	 */
	public function initialize() {
		$this->save_state( array() );

		$params = array(
			'protocolVersion' => self::PROTOCOL_VERSIONS[0],
			'capabilities'    => new stdClass(),
			'clientInfo'      => array(
				'name'    => 'sar-zar',
				'title'   => 'Sar-Zar',
				'version' => defined( 'SAR_ZAR_VERSION' ) ? SAR_ZAR_VERSION : 'dev',
			),
		);

		$response = $this->send( 'initialize', $params, false, false );
		$result   = $response['result'];

		$protocol = isset( $result['protocolVersion'] ) ? (string) $result['protocolVersion'] : '';
		if ( ! in_array( $protocol, self::PROTOCOL_VERSIONS, true ) ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::PROTOCOL, 'Unsupported protocol version: ' . ( '' === $protocol ? 'none' : $protocol ) );
			throw $error;
		}

		$session = isset( $response['headers']['mcp-session-id'] ) ? (string) $response['headers']['mcp-session-id'] : '';

		$state = array(
			'protocol'     => $protocol,
			'session'      => $session,
			'init_at'      => time(),
			'server_info'  => isset( $result['serverInfo'] ) && is_array( $result['serverInfo'] ) ? $result['serverInfo'] : array(),
			'instructions' => isset( $result['instructions'] ) ? (string) $result['instructions'] : '',
			'capabilities' => isset( $result['capabilities'] ) && is_array( $result['capabilities'] ) ? $result['capabilities'] : array(),
		);
		$this->save_state( $state );

		// The initialized notification is fire-and-forget; servers answer 202 with no body.
		try {
			$this->send( 'notifications/initialized', null, true, false );
		} catch ( Sar_Mcp_Exception $e ) {
			// A server that rejects the notification but accepted initialize is still usable.
			unset( $e );
		}

		return $state;
	}

	/**
	 * Initializes when needed. Session-less servers are trusted for INIT_TTL seconds,
	 * so a routine fetch costs a single HTTP call.
	 *
	 * @return void
	 * @throws Sar_Mcp_Exception On failure.
	 */
	public function ensure_initialized() {
		$state = $this->get_state();
		if ( empty( $state['init_at'] ) || empty( $state['protocol'] ) ) {
			$this->initialize();
			return;
		}
		if ( '' === (string) $state['session'] && ( time() - (int) $state['init_at'] ) > self::INIT_TTL ) {
			$this->initialize();
		}
	}

	/**
	 * Lists all tools (follows pagination).
	 *
	 * @return array<int,array<string,mixed>>
	 * @throws Sar_Mcp_Exception On failure.
	 */
	public function list_tools() {
		$tools  = array();
		$cursor = null;
		$pages  = 0;
		do {
			$params   = null === $cursor ? new stdClass() : array( 'cursor' => $cursor );
			$response = $this->request( 'tools/list', $params, 'tools/list' );
			$result   = $response['result'];
			if ( isset( $result['tools'] ) && is_array( $result['tools'] ) ) {
				foreach ( $result['tools'] as $tool ) {
					if ( is_array( $tool ) && isset( $tool['name'] ) ) {
						$tools[] = $tool;
					}
				}
			}
			$cursor = isset( $result['nextCursor'] ) && '' !== (string) $result['nextCursor'] ? (string) $result['nextCursor'] : null;
			++$pages;
		} while ( null !== $cursor && $pages < 20 );

		return $tools;
	}

	/**
	 * Calls a tool.
	 *
	 * @param string              $name      Tool name.
	 * @param array<string,mixed> $arguments Arguments.
	 * @return array{data:mixed,text:string,raw:array<string,mixed>}
	 * @throws Sar_Mcp_Exception On failure, including isError results.
	 */
	public function call_tool( $name, array $arguments = array() ) {
		$params   = array(
			'name'      => (string) $name,
			'arguments' => empty( $arguments ) ? new stdClass() : $arguments,
		);
		$response = $this->request( 'tools/call', $params, (string) $name );
		$parsed   = self::parse_tool_result( $response['result'] );

		if ( ! empty( $response['result']['isError'] ) ) {
			$text  = '' !== $parsed['text'] ? $parsed['text'] : 'isError';
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::TOOL, self::truncate( $text, 300 ) );
			throw $error;
		}
		return $parsed;
	}

	/**
	 * Extracts usable data from a tools/call result.
	 *
	 * Prefers structuredContent, then JSON decoded from text content, else raw text.
	 *
	 * @param array<string,mixed> $result tools/call result.
	 * @return array{data:mixed,text:string,raw:array<string,mixed>}
	 */
	public static function parse_tool_result( array $result ) {
		$texts = array();
		if ( isset( $result['content'] ) && is_array( $result['content'] ) ) {
			foreach ( $result['content'] as $item ) {
				if ( is_array( $item ) && isset( $item['type'], $item['text'] ) && 'text' === $item['type'] ) {
					$texts[] = (string) $item['text'];
				}
			}
		}
		$text = implode( "\n", $texts );

		if ( isset( $result['structuredContent'] ) && ( is_array( $result['structuredContent'] ) || is_object( $result['structuredContent'] ) ) ) {
			return array(
				'data' => json_decode( (string) wp_json_encode( $result['structuredContent'] ), true ),
				'text' => $text,
				'raw'  => $result,
			);
		}

		$decoded = array();
		foreach ( $texts as $chunk ) {
			$value = json_decode( $chunk, true );
			if ( null !== $value || 'null' === trim( $chunk ) ) {
				$decoded[] = $value;
			}
		}
		if ( count( $decoded ) === count( $texts ) && ! empty( $decoded ) ) {
			return array(
				'data' => 1 === count( $decoded ) ? $decoded[0] : $decoded,
				'text' => $text,
				'raw'  => $result,
			);
		}

		return array(
			'data' => $text,
			'text' => $text,
			'raw'  => $result,
		);
	}

	/**
	 * Sends a request after initialization, renewing an expired session once.
	 *
	 * @param string $method JSON-RPC method.
	 * @param mixed  $params Params.
	 * @param string $label  Log label.
	 * @return array{result:array<string,mixed>,headers:array<string,string>}
	 * @throws Sar_Mcp_Exception On failure.
	 */
	private function request( $method, $params, $label ) {
		$this->ensure_initialized();
		try {
			return $this->send( $method, $params, false, true, $label );
		} catch ( Sar_Mcp_Exception $e ) {
			if ( Sar_Mcp_Exception::SESSION !== $e->get_kind() ) {
				throw $e;
			}
			$this->initialize();
			try {
				return $this->send( $method, $params, false, true, $label );
			} catch ( Sar_Mcp_Exception $again ) {
				if ( Sar_Mcp_Exception::SESSION === $again->get_kind() ) {
					$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::SESSION, $again->getMessage(), $again->get_http_status() );
					throw $error;
				}
				throw $again;
			}
		}
	}

	/**
	 * Sends one JSON-RPC message with retry on network/5xx errors.
	 *
	 * @param string      $method          Method.
	 * @param mixed       $params          Params (null to omit).
	 * @param bool        $is_notification Whether no response is expected.
	 * @param bool        $with_session    Whether to send session/protocol headers.
	 * @param string|null $label           Log label.
	 * @return array{result:array<string,mixed>,headers:array<string,string>}
	 * @throws Sar_Mcp_Exception On failure.
	 */
	private function send( $method, $params, $is_notification, $with_session, $label = null ) {
		if ( '' === (string) $this->config['url'] ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::CONFIG, 'Missing endpoint URL' );
			throw $error;
		}

		$attempts = 1 + max( 0, (int) $this->config['retries'] );
		$last     = null;
		for ( $attempt = 1; $attempt <= $attempts; $attempt++ ) {
			try {
				return $this->send_once( $method, $params, $is_notification, $with_session, null === $label ? $method : $label );
			} catch ( Sar_Mcp_Exception $e ) {
				$last = $e;
				if ( ! $e->is_retryable() || $attempt >= $attempts ) {
					throw $e;
				}
				// Jitter: 200–700 ms.
				call_user_func( $this->sleeper, wp_rand( 200, 700 ) * 1000 );
			}
		}
		$error = $last ? $last : Sar_Mcp_Exception::make( Sar_Mcp_Exception::NETWORK, 'Request failed' );
		throw $error;
	}

	/**
	 * Sends one HTTP request and parses the reply.
	 *
	 * @param string $method          Method.
	 * @param mixed  $params          Params.
	 * @param bool   $is_notification Notification flag.
	 * @param bool   $with_session    Session headers flag.
	 * @param string $label           Log label.
	 * @return array{result:array<string,mixed>,headers:array<string,string>}
	 * @throws Sar_Mcp_Exception On failure.
	 */
	private function send_once( $method, $params, $is_notification, $with_session, $label ) {
		$message = array(
			'jsonrpc' => '2.0',
			'method'  => $method,
		);
		$id      = null;
		if ( ! $is_notification ) {
			$id            = $this->next_id++;
			$message['id'] = $id;
		}
		if ( null !== $params ) {
			$message['params'] = $params;
		}

		$headers = array();
		foreach ( (array) $this->config['headers'] as $name => $value ) {
			$headers[ (string) $name ] = (string) $value;
		}
		$headers['Content-Type'] = 'application/json';
		$headers['Accept']       = 'application/json, text/event-stream';

		$state = $this->get_state();
		if ( $with_session || $is_notification ) {
			if ( ! empty( $state['session'] ) ) {
				$headers['Mcp-Session-Id'] = (string) $state['session'];
			}
			if ( ! empty( $state['protocol'] ) ) {
				$headers['MCP-Protocol-Version'] = (string) $state['protocol'];
			}
		}

		$start    = microtime( true );
		$response = $this->transport->post( (string) $this->config['url'], $headers, (string) wp_json_encode( $message ), (float) $this->config['timeout'] );
		$duration = (int) round( ( microtime( true ) - $start ) * 1000 );

		try {
			$parsed = $this->interpret( $response, $id, $is_notification, ! empty( $state['session'] ) );
			$this->log_call( $label, $duration, (int) $response['code'], '' );
			return $parsed;
		} catch ( Sar_Mcp_Exception $e ) {
			$this->log_call( $label, $duration, (int) $response['code'], $e->get_kind() . ': ' . $e->getMessage() );
			throw $e;
		}
	}

	/**
	 * Turns a transport response into a JSON-RPC result or an exception.
	 *
	 * @param array{code:int,headers:array<string,string>,body:string,error:string} $response     Transport response.
	 * @param int|null                                                              $id           Request id.
	 * @param bool                                                                  $notification Notification flag.
	 * @param bool                                                                  $had_session  Whether a session id was sent.
	 * @return array{result:array<string,mixed>,headers:array<string,string>}
	 * @throws Sar_Mcp_Exception On failure.
	 */
	private function interpret( array $response, $id, $notification, $had_session ) {
		$code    = (int) $response['code'];
		$headers = isset( $response['headers'] ) && is_array( $response['headers'] ) ? array_change_key_case( $response['headers'], CASE_LOWER ) : array();
		$body    = (string) $response['body'];

		if ( 0 === $code ) {
			$error = (string) $response['error'];
			$kind  = preg_match( '/ssl|tls|certificate|curl error (35|51|58|59|60|77|80|83|90|91)\b/i', $error ) ? Sar_Mcp_Exception::TLS : Sar_Mcp_Exception::NETWORK;
			$error = Sar_Mcp_Exception::make( $kind, self::truncate( $error, 200 ) );
			throw $error;
		}
		if ( 401 === $code || 403 === $code ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::AUTH, 'HTTP ' . $code, $code );
			throw $error;
		}
		if ( 429 === $code ) {
			$retry = isset( $headers['retry-after'] ) && is_numeric( $headers['retry-after'] ) ? (int) $headers['retry-after'] : 0;
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::QUOTA, 'HTTP 429', 429, $retry );
			throw $error;
		}
		if ( $had_session && ( 404 === $code || ( 400 === $code && false !== stripos( $body, 'session' ) ) ) ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::SESSION, 'HTTP ' . $code, $code );
			throw $error;
		}
		if ( $code >= 400 ) {
			$detail = self::error_detail( $body );
			$error  = Sar_Mcp_Exception::make( Sar_Mcp_Exception::HTTP, '' === $detail ? 'HTTP ' . $code : $detail, $code );
			throw $error;
		}

		if ( $notification ) {
			return array(
				'result'  => array(),
				'headers' => $headers,
			);
		}

		$type    = isset( $headers['content-type'] ) ? strtolower( $headers['content-type'] ) : '';
		$message = null;
		if ( false !== strpos( $type, 'text/event-stream' ) || ( '' === $type && 0 === strpos( ltrim( $body ), 'event:' ) ) || 0 === strpos( ltrim( $body ), 'data:' ) ) {
			$message = Sar_Mcp_Sse::find_response( $body, (int) $id );
		} else {
			$decoded = json_decode( $body, true );
			if ( is_array( $decoded ) && isset( $decoded[0] ) && is_array( $decoded[0] ) ) {
				foreach ( $decoded as $item ) {
					if ( is_array( $item ) && isset( $item['id'] ) && (string) $item['id'] === (string) $id ) {
						$message = $item;
						break;
					}
				}
			} elseif ( is_array( $decoded ) ) {
				$message = $decoded;
			}
		}

		if ( ! is_array( $message ) ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::PROTOCOL, 'No JSON-RPC response found' );
			throw $error;
		}
		if ( isset( $message['error'] ) ) {
			$error = is_array( $message['error'] ) ? $message['error'] : array();
			$text  = isset( $error['message'] ) ? (string) $error['message'] : 'error';
			if ( isset( $error['code'] ) ) {
				$text = '[' . (int) $error['code'] . '] ' . $text;
			}
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::RPC, self::truncate( $text, 300 ) );
			throw $error;
		}
		if ( ! isset( $message['result'] ) || ! is_array( $message['result'] ) ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::PROTOCOL, 'Missing result' );
			throw $error;
		}

		return array(
			'result'  => $message['result'],
			'headers' => $headers,
		);
	}

	/**
	 * Extracts a short error text from a non-2xx body.
	 *
	 * @param string $body Body.
	 * @return string
	 */
	private static function error_detail( $body ) {
		$decoded = json_decode( $body, true );
		if ( is_array( $decoded ) ) {
			if ( isset( $decoded['error']['message'] ) ) {
				return self::truncate( (string) $decoded['error']['message'], 200 );
			}
			if ( isset( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
				return self::truncate( $decoded['error'], 200 );
			}
			if ( isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
				return self::truncate( $decoded['message'], 200 );
			}
		}
		return '';
	}

	/**
	 * Writes a log entry (never includes headers or secrets).
	 *
	 * @param string $label    Method or tool.
	 * @param int    $duration Milliseconds.
	 * @param int    $status   HTTP status.
	 * @param string $error    Error text.
	 * @return void
	 */
	private function log_call( $label, $duration, $status, $error ) {
		if ( $this->log ) {
			$this->log->add( (string) $this->config['id'], $label, $duration, $status, $error );
		}
	}

	/**
	 * Truncates a string safely.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max characters.
	 * @return string
	 */
	private static function truncate( $text, $max ) {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_strlen( $text ) > $max ? mb_substr( $text, 0, $max ) . '…' : $text;
		}
		return strlen( $text ) > $max ? substr( $text, 0, $max ) . '...' : $text;
	}
}
