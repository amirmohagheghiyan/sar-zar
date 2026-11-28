<?php
/**
 * MCP connections repository.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for MCP connections, presets, tool discovery and client creation.
 */
class Sar_Connections {

	const OPTION        = 'sar_zar_connections';
	const STATUS_OPTION = 'sar_zar_connection_status';
	const TOOLS_TTL     = 12 * HOUR_IN_SECONDS;

	/**
	 * Crypto service.
	 *
	 * @var Sar_Crypto
	 */
	private $crypto;

	/**
	 * Logger.
	 *
	 * @var Sar_Mcp_Log
	 */
	private $log;

	/**
	 * Transport.
	 *
	 * @var Sar_Mcp_Transport
	 */
	private $transport;

	/**
	 * Request cache.
	 *
	 * @var array<string,array<string,mixed>>|null
	 */
	private $cache;

	/**
	 * Constructor.
	 *
	 * @param Sar_Crypto        $crypto    Crypto.
	 * @param Sar_Mcp_Log       $log       Logger.
	 * @param Sar_Mcp_Transport $transport Transport.
	 */
	public function __construct( Sar_Crypto $crypto, Sar_Mcp_Log $log, Sar_Mcp_Transport $transport ) {
		$this->crypto    = $crypto;
		$this->log       = $log;
		$this->transport = $transport;
	}

	/**
	 * Built-in presets.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function presets() {
		return array(
			'cafebazaar' => array(
				'name'         => __( 'Cafe Bazaar MCP Hub – TGJU', 'sar-zar' ),
				'url'          => 'https://mcp.cafebazaar.ir/mcp/tgju',
				'url_template' => 'https://mcp.cafebazaar.ir/mcp/{id}',
				'auth_type'    => 'bearer',
				'timeout'      => 8,
				'help'         => __( 'Create a token on the Cafe Bazaar MCP Hub and paste it here. You can also use any other server of the hub by its id.', 'sar-zar' ),
				'link'         => 'https://mcp.cafebazaar.ir/servers/tgju',
			),
			'mcpfarsi'   => array(
				'name'         => __( 'mcpfarsi.ir router', 'sar-zar' ),
				'url'          => 'https://mcp.mcpfarsi.ir/mcp',
				'url_template' => '',
				'auth_type'    => 'bearer',
				'timeout'      => 10,
				'help'         => __( 'Create an API key in your mcpfarsi.ir dashboard and enable the price servers you need (for example tgju or iran-gold). The free tier is limited, so use long intervals.', 'sar-zar' ),
				'link'         => 'https://mcpfarsi.ir/dashboard',
			),
			'arzbin'     => array(
				'name'         => __( 'Arzbin', 'sar-zar' ),
				'url'          => 'https://hub.arzbin.com/mcp',
				'url_template' => '',
				'auth_type'    => 'none',
				'timeout'      => 8,
				'help'         => __( 'Official Arzbin MCP server. No token is needed. Prices are in Toman.', 'sar-zar' ),
				'link'         => 'https://www.arzbin.com/',
			),
			'custom'     => array(
				'name'         => __( 'Custom MCP server', 'sar-zar' ),
				'url'          => '',
				'url_template' => '',
				'auth_type'    => 'none',
				'timeout'      => 8,
				'help'         => __( 'Any MCP server reachable over Streamable HTTP, for example a self-hosted iran-mcp server behind an HTTP bridge.', 'sar-zar' ),
				'link'         => 'https://github.com/sepehr071/iran-mcp',
			),
		);
	}

	/**
	 * All connections keyed by id (secrets stay encrypted).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = array();
			if ( is_array( $stored ) ) {
				foreach ( $stored as $id => $conn ) {
					if ( is_array( $conn ) ) {
						$this->cache[ (string) $id ] = $this->normalize( $conn, (string) $id );
					}
				}
			}
		}
		return $this->cache;
	}

	/**
	 * One connection.
	 *
	 * @param string $id Id.
	 * @return array<string,mixed>|null
	 */
	public function get( $id ) {
		$all = $this->all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * Fills missing keys.
	 *
	 * @param array<string,mixed> $conn Connection.
	 * @param string              $id   Id.
	 * @return array<string,mixed>
	 */
	private function normalize( array $conn, $id ) {
		return array_merge(
			array(
				'id'          => $id,
				'name'        => $id,
				'preset'      => 'custom',
				'url'         => '',
				'auth_type'   => 'none',
				'secret'      => '',
				'header_name' => '',
				'headers_enc' => '',
				'timeout'     => 8,
				'enabled'     => 1,
				'notes'       => '',
				'batch_limit' => 25,
			),
			$conn,
			array( 'id' => $id )
		);
	}

	/**
	 * Persists connections.
	 *
	 * @param array<string,array<string,mixed>> $all Connections.
	 * @return void
	 */
	private function persist( array $all ) {
		update_option( self::OPTION, $all, false );
		$this->cache = null;
	}

	/**
	 * Creates or updates a connection from raw (unsanitized, already unslashed) input.
	 *
	 * Empty secret input keeps the stored secret; "clear_secret" removes it.
	 *
	 * @param array<string,mixed> $raw Raw input.
	 * @return string|WP_Error Connection id.
	 */
	public function save( array $raw ) {
		$all      = $this->all();
		$id       = isset( $raw['id'] ) ? sanitize_key( (string) $raw['id'] ) : '';
		$existing = '' !== $id && isset( $all[ $id ] ) ? $all[ $id ] : null;

		$name = isset( $raw['name'] ) ? sanitize_text_field( (string) $raw['name'] ) : '';
		$url  = isset( $raw['url'] ) ? esc_url_raw( trim( (string) $raw['url'] ), array( 'https', 'http' ) ) : '';
		if ( '' === $name ) {
			return new WP_Error( 'sar_zar_invalid', __( 'Please enter a name for the connection.', 'sar-zar' ) );
		}
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			return new WP_Error( 'sar_zar_invalid', __( 'Please enter a valid endpoint URL (https://…).', 'sar-zar' ) );
		}

		if ( null === $existing ) {
			$base = '' !== $id ? $id : sanitize_key( isset( $raw['preset'] ) && 'custom' !== $raw['preset'] ? (string) $raw['preset'] : sanitize_title( $name ) );
			$base = '' === $base ? 'connection' : substr( $base, 0, 40 );
			$id   = $base;
			$n    = 2;
			while ( isset( $all[ $id ] ) ) {
				$id = $base . '-' . $n;
				++$n;
			}
			$existing = $this->normalize( array(), $id );
		}

		$auth = isset( $raw['auth_type'] ) ? sanitize_key( (string) $raw['auth_type'] ) : 'none';
		$auth = in_array( $auth, array( 'none', 'bearer', 'header' ), true ) ? $auth : 'none';

		$conn                = $existing;
		$conn['name']        = $name;
		$conn['url']         = $url;
		$conn['auth_type']   = $auth;
		$conn['preset']      = isset( $raw['preset'] ) && array_key_exists( (string) $raw['preset'], self::presets() ) ? (string) $raw['preset'] : $existing['preset'];
		$conn['header_name'] = isset( $raw['header_name'] ) ? preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $raw['header_name'] ) : '';
		$conn['timeout']     = Sar_Settings::int_range( $raw, 'timeout', 2, 60, 8 );
		$conn['batch_limit'] = Sar_Settings::int_range( $raw, 'batch_limit', 1, 100, 25 );
		$conn['enabled']     = empty( $raw['enabled'] ) ? 0 : 1;
		$conn['notes']       = isset( $raw['notes'] ) ? sanitize_textarea_field( (string) $raw['notes'] ) : '';

		$secret = isset( $raw['secret'] ) ? trim( (string) $raw['secret'] ) : '';
		if ( ! empty( $raw['clear_secret'] ) || 'none' === $auth ) {
			$conn['secret'] = '';
		} elseif ( '' !== $secret ) {
			$conn['secret'] = $this->crypto->encrypt( preg_replace( '/[\r\n]+/', '', $secret ) );
		}

		if ( array_key_exists( 'extra_headers', $raw ) ) {
			$text = trim( (string) $raw['extra_headers'] );
			if ( '' === $text && empty( $raw['clear_headers'] ) ) {
				// Empty input keeps the stored headers (they are never echoed back).
				$text = null;
			}
			if ( null !== $text ) {
				$headers             = self::parse_header_lines( $text );
				$conn['headers_enc'] = empty( $headers ) ? '' : $this->crypto->encrypt( (string) wp_json_encode( $headers ) );
			}
		}

		$all[ $id ] = $conn;
		$this->persist( $all );
		$this->forget_runtime( $id );
		return $id;
	}

	/**
	 * Adds a connection from a preset (used by onboarding and the one-click buttons).
	 *
	 * @param string $preset    Preset key.
	 * @param string $secret    Optional secret.
	 * @param string $server_id Optional Cafe Bazaar hub server id.
	 * @return string|WP_Error
	 */
	public function add_preset( $preset, $secret = '', $server_id = '' ) {
		$presets = self::presets();
		if ( ! isset( $presets[ $preset ] ) || 'custom' === $preset ) {
			return new WP_Error( 'sar_zar_invalid', __( 'Unknown preset.', 'sar-zar' ) );
		}
		$p         = $presets[ $preset ];
		$url       = $p['url'];
		$name      = $p['name'];
		$id        = $preset;
		$server_id = sanitize_key( $server_id );
		if ( '' !== $server_id && '' !== $p['url_template'] ) {
			$url = str_replace( '{id}', rawurlencode( $server_id ), $p['url_template'] );
			$id  = $preset . '-' . $server_id;
			/* translators: %s: Cafe Bazaar MCP Hub server id. */
			$name = sprintf( __( 'Cafe Bazaar MCP Hub – %s', 'sar-zar' ), $server_id );
		}
		if ( 'cafebazaar-tgju' === $id ) {
			$id = 'cafebazaar';
		}
		if ( null !== $this->get( $id ) ) {
			$id .= '-' . wp_rand( 100, 999 );
		}
		return $this->save(
			array(
				'id'        => $id,
				'name'      => $name,
				'url'       => $url,
				'preset'    => $preset,
				'auth_type' => $p['auth_type'],
				'secret'    => $secret,
				'timeout'   => $p['timeout'],
				'enabled'   => 1,
			)
		);
	}

	/**
	 * Parses "Name: value" lines.
	 *
	 * @param string $text Text.
	 * @return array<string,string>
	 */
	public static function parse_header_lines( $text ) {
		$headers = array();
		foreach ( preg_split( '/[\r\n]+/', (string) $text ) as $line ) {
			$pos = strpos( $line, ':' );
			if ( false === $pos ) {
				continue;
			}
			$name  = preg_replace( '/[^A-Za-z0-9\-_]/', '', substr( $line, 0, $pos ) );
			$value = trim( str_replace( array( "\r", "\n" ), '', substr( $line, $pos + 1 ) ) );
			$lower = strtolower( (string) $name );
			if ( '' === $name || in_array( $lower, array( 'content-type', 'accept', 'mcp-session-id', 'mcp-protocol-version', 'content-length', 'host' ), true ) ) {
				continue;
			}
			$headers[ $name ] = $value;
		}
		return $headers;
	}

	/**
	 * Deletes a connection.
	 *
	 * @param string $id Id.
	 * @return void
	 */
	public function delete( $id ) {
		$all = $this->all();
		unset( $all[ $id ] );
		$this->persist( $all );
		$this->forget_runtime( $id );
		$status = get_option( self::STATUS_OPTION, array() );
		if ( is_array( $status ) && isset( $status[ $id ] ) ) {
			unset( $status[ $id ] );
			update_option( self::STATUS_OPTION, $status, false );
		}
	}

	/**
	 * Toggles the enabled flag.
	 *
	 * @param string $id      Id.
	 * @param bool   $enabled Enabled.
	 * @return void
	 */
	public function set_enabled( $id, $enabled ) {
		$all = $this->all();
		if ( isset( $all[ $id ] ) ) {
			$all[ $id ]['enabled'] = $enabled ? 1 : 0;
			$this->persist( $all );
		}
	}

	/**
	 * Clears cached session and tools.
	 *
	 * @param string $id Id.
	 * @return void
	 */
	public function forget_runtime( $id ) {
		delete_transient( 'sar_zar_mcp_' . $id );
		delete_transient( 'sar_zar_tools_' . $id );
		delete_transient( 'sar_zar_backoff_' . $id );
	}

	/**
	 * Whether a stored secret exists.
	 *
	 * @param array<string,mixed> $conn Connection.
	 * @return bool
	 */
	public function has_secret( array $conn ) {
		return '' !== (string) $conn['secret'];
	}

	/**
	 * Masked secret for display.
	 *
	 * @param array<string,mixed> $conn Connection.
	 * @return string
	 */
	public function masked_secret( array $conn ) {
		if ( ! $this->has_secret( $conn ) ) {
			return '';
		}
		$plain = $this->crypto->decrypt( (string) $conn['secret'] );
		return '' === $plain ? __( '(cannot be decrypted – please enter it again)', 'sar-zar' ) : Sar_Crypto::mask( $plain );
	}

	/**
	 * Names of the extra headers (values are never shown).
	 *
	 * @param array<string,mixed> $conn Connection.
	 * @return string[]
	 */
	public function extra_header_names( array $conn ) {
		return array_keys( $this->extra_headers( $conn ) );
	}

	/**
	 * Decrypted extra headers.
	 *
	 * @param array<string,mixed> $conn Connection.
	 * @return array<string,string>
	 */
	private function extra_headers( array $conn ) {
		if ( '' === (string) $conn['headers_enc'] ) {
			return array();
		}
		$decoded = json_decode( $this->crypto->decrypt( (string) $conn['headers_enc'] ), true );
		return is_array( $decoded ) ? array_map( 'strval', $decoded ) : array();
	}

	/**
	 * Builds request headers including auth (server side only).
	 *
	 * @param array<string,mixed> $conn Connection.
	 * @return array<string,string>
	 * @throws Sar_Mcp_Exception When the secret is required but missing.
	 */
	private function request_headers( array $conn ) {
		$headers = $this->extra_headers( $conn );
		if ( 'none' !== $conn['auth_type'] ) {
			$secret = $this->crypto->decrypt( (string) $conn['secret'] );
			if ( '' === $secret ) {
				$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::AUTH, 'token missing' );
				throw $error;
			}
			if ( 'bearer' === $conn['auth_type'] ) {
				$headers['Authorization'] = 'Bearer ' . $secret;
			} elseif ( '' !== (string) $conn['header_name'] ) {
				$headers[ (string) $conn['header_name'] ] = $secret;
			} else {
				$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::CONFIG, 'header name missing' );
				throw $error;
			}
		}
		return $headers;
	}

	/**
	 * Creates an MCP client for a connection.
	 *
	 * @param string $id Id.
	 * @return Sar_Mcp_Client
	 * @throws Sar_Mcp_Exception When the connection is unknown or misconfigured.
	 */
	public function client( $id ) {
		$conn = $this->get( $id );
		if ( null === $conn ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::CONFIG, 'unknown connection' );
			throw $error;
		}
		$key = 'sar_zar_mcp_' . $id;
		return new Sar_Mcp_Client(
			array(
				'id'      => $id,
				'url'     => (string) $conn['url'],
				'headers' => $this->request_headers( $conn ),
				'timeout' => (float) $conn['timeout'],
				'retries' => 1,
			),
			$this->transport,
			static function () use ( $key ) {
				$state = get_transient( $key );
				return is_array( $state ) ? $state : array();
			},
			static function ( $state ) use ( $key ) {
				if ( empty( $state ) ) {
					delete_transient( $key );
				} else {
					set_transient( $key, $state, 12 * HOUR_IN_SECONDS );
				}
			},
			$this->log
		);
	}

	/**
	 * Tests a connection: initialize + tools/list.
	 *
	 * @param string $id Id.
	 * @return array<string,mixed>
	 * @throws Sar_Mcp_Exception On failure.
	 */
	public function test( $id ) {
		try {
			$client = $this->client( $id );
			$client->reset();
			$state = $client->initialize();
			$tools = $client->list_tools();
			set_transient( 'sar_zar_tools_' . $id, $tools, self::TOOLS_TTL );
			$this->record_status( $id, true, '' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->record_status( $id, false, $this->describe_error( $id, $e ), $e );
			throw $e;
		}
		return array(
			'server'       => isset( $state['server_info']['name'] ) ? (string) $state['server_info']['name'] : '',
			'title'        => isset( $state['server_info']['title'] ) ? (string) $state['server_info']['title'] : '',
			'version'      => isset( $state['server_info']['version'] ) ? (string) $state['server_info']['version'] : '',
			'protocol'     => (string) $state['protocol'],
			'session'      => '' !== (string) $state['session'],
			'instructions' => (string) $state['instructions'],
			'tool_count'   => count( $tools ),
			'tools'        => wp_list_pluck( $tools, 'name' ),
		);
	}

	/**
	 * Tools of a connection (cached for 12 hours).
	 *
	 * @param string $id      Id.
	 * @param bool   $refresh Bypass the cache.
	 * @return array<int,array<string,mixed>>
	 * @throws Sar_Mcp_Exception On failure.
	 */
	public function tools( $id, $refresh = false ) {
		$key = 'sar_zar_tools_' . $id;
		if ( ! $refresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$tools = $this->client( $id )->list_tools();
		set_transient( $key, $tools, self::TOOLS_TTL );
		return $tools;
	}

	/**
	 * Calls a tool and records the connection status.
	 *
	 * @param string              $id   Id.
	 * @param string              $tool Tool.
	 * @param array<string,mixed> $args Arguments.
	 * @return array{data:mixed,text:string,raw:array<string,mixed>}
	 * @throws Sar_Mcp_Exception On failure.
	 */
	public function call( $id, $tool, array $args ) {
		$until = (int) get_transient( 'sar_zar_backoff_' . $id );
		if ( $until > time() ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::QUOTA, 'backing off', 429, $until - time() );
			throw $error;
		}
		try {
			$result = $this->client( $id )->call_tool( $tool, $args );
			$this->record_status( $id, true, '' );
			return $result;
		} catch ( Sar_Mcp_Exception $e ) {
			if ( Sar_Mcp_Exception::TOOL !== $e->get_kind() ) {
				$this->record_status( $id, false, $this->describe_error( $id, $e ), $e );
			}
			if ( Sar_Mcp_Exception::QUOTA === $e->get_kind() ) {
				$wait = $e->get_retry_after() > 0 ? min( DAY_IN_SECONDS, $e->get_retry_after() ) : 15 * MINUTE_IN_SECONDS;
				set_transient( 'sar_zar_backoff_' . $id, time() + $wait, $wait );
			}
			throw $e;
		}
	}

	/**
	 * Admin-facing error text, with preset-specific help (e.g. the mcpfarsi API key).
	 *
	 * @param string            $id Connection id.
	 * @param Sar_Mcp_Exception $e  Exception.
	 * @return string
	 */
	public function describe_error( $id, Sar_Mcp_Exception $e ) {
		$conn = $this->get( $id );
		if ( $conn && 'mcpfarsi' === $conn['preset'] && Sar_Mcp_Exception::AUTH === $e->get_kind() ) {
			return self::mcpfarsi_key_message();
		}
		return $e->describe();
	}

	/**
	 * Message shown when the mcpfarsi router rejects the request (HTTP 401/403).
	 *
	 * @return string
	 */
	public static function mcpfarsi_key_message() {
		return __( 'An mcpfarsi router API key is required; create one in your mcpfarsi.ir dashboard.', 'sar-zar' );
	}

	/**
	 * Help link for an auth error of the given connection, or empty.
	 *
	 * @param string $id Connection id.
	 * @return string
	 */
	public function auth_help_url( $id ) {
		$conn = $this->get( $id );
		return $conn && 'mcpfarsi' === $conn['preset'] ? 'https://mcpfarsi.ir/dashboard' : '';
	}

	/**
	 * Records the last status of a connection.
	 *
	 * @param string                 $id    Id.
	 * @param bool                   $ok    Success.
	 * @param string                 $error Error text.
	 * @param Sar_Mcp_Exception|null $e     Exception.
	 * @return void
	 */
	public function record_status( $id, $ok, $error, $e = null ) {
		$status = get_option( self::STATUS_OPTION, array() );
		$status = is_array( $status ) ? $status : array();
		$prev   = isset( $status[ $id ] ) && is_array( $status[ $id ] ) ? $status[ $id ] : array();
		if ( $ok && ! empty( $prev['ok'] ) && isset( $prev['time'] ) && ( time() - (int) $prev['time'] ) < 60 ) {
			return; // Avoid an option write on every successful call.
		}
		$status[ $id ] = array(
			'ok'      => $ok ? 1 : 0,
			'time'    => time(),
			'error'   => $ok ? '' : sanitize_text_field( $error ),
			'kind'    => $e ? $e->get_kind() : '',
			'last_ok' => $ok ? time() : ( isset( $prev['last_ok'] ) ? (int) $prev['last_ok'] : 0 ),
		);
		update_option( self::STATUS_OPTION, $status, false );
	}

	/**
	 * Last known status per connection.
	 *
	 * @param string $id Id.
	 * @return array<string,mixed>
	 */
	public function status( $id ) {
		$status = get_option( self::STATUS_OPTION, array() );
		return is_array( $status ) && isset( $status[ $id ] ) && is_array( $status[ $id ] ) ? $status[ $id ] : array();
	}

	/**
	 * Remaining back-off seconds (after HTTP 429).
	 *
	 * @param string $id Id.
	 * @return int
	 */
	public function backoff_remaining( $id ) {
		$until = (int) get_transient( 'sar_zar_backoff_' . $id );
		return max( 0, $until - time() );
	}

	/**
	 * Safe representation for the admin UI (no secrets).
	 *
	 * @param array<string,mixed> $conn Connection.
	 * @return array<string,mixed>
	 */
	public function public_view( array $conn ) {
		return array(
			'id'            => $conn['id'],
			'name'          => $conn['name'],
			'preset'        => $conn['preset'],
			'url'           => $conn['url'],
			'auth_type'     => $conn['auth_type'],
			'has_secret'    => $this->has_secret( $conn ),
			'secret_masked' => $this->masked_secret( $conn ),
			'header_name'   => $conn['header_name'],
			'extra_headers' => $this->extra_header_names( $conn ),
			'timeout'       => (int) $conn['timeout'],
			'batch_limit'   => (int) $conn['batch_limit'],
			'enabled'       => (int) $conn['enabled'],
			'notes'         => $conn['notes'],
		);
	}

	/**
	 * Export representation without secrets.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function export() {
		$out = array();
		foreach ( $this->all() as $id => $conn ) {
			$copy = $conn;
			unset( $copy['secret'], $copy['headers_enc'] );
			$out[ $id ] = $copy;
		}
		return $out;
	}

	/**
	 * Imports connections (secrets are not part of exports and stay untouched).
	 *
	 * @param array<string,mixed> $items Items.
	 * @return int Imported count.
	 */
	public function import( array $items ) {
		$count = 0;
		foreach ( $items as $id => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$item['id'] = sanitize_key( (string) $id );
			unset( $item['secret'], $item['headers_enc'], $item['extra_headers'] );
			$result = $this->save( $item );
			if ( ! is_wp_error( $result ) ) {
				++$count;
			}
		}
		return $count;
	}
}
