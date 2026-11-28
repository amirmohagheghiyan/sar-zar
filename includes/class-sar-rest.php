<?php
/**
 * REST API (namespace sar-zar/v1).
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Public price routes and capability-checked admin routes.
 */
class Sar_Rest {

	const NS = 'sar-zar/v1';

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
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Admin permission (manage_options).
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Pricing permission (manage_woocommerce).
	 *
	 * @return bool
	 */
	public function can_price() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function routes() {
		$id_arg = array(
			'id' => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_key',
			),
		);

		register_rest_route(
			self::NS,
			'/prices',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_prices' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'feeds' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/price/(?P<feed>[a-z0-9_\-]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_price' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'feed' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/admin/connections/(?P<id>[a-z0-9_\-]+)/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test_connection' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => $id_arg,
			)
		);
		register_rest_route(
			self::NS,
			'/admin/connections/(?P<id>[a-z0-9_\-]+)/tools',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_tools' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => $id_arg + array(
					'refresh' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/connections/(?P<id>[a-z0-9_\-]+)/call',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'call_tool' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => $id_arg + array(
					'tool' => array(
						'type'     => 'string',
						'required' => true,
					),
					'args' => array(
						'type'    => array( 'object', 'array', 'string' ),
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'source' => array(
						'type'     => 'object',
						'required' => true,
					),
					'feed'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/refresh',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'refresh' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'feeds' => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/logs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'logs' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'limit' => array(
						'type'    => 'integer',
						'default' => 50,
						'minimum' => 1,
						'maximum' => 200,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/recalc',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'recalc' ),
					'permission_callback' => array( $this, 'can_price' ),
					'args'                => array(
						'dry_run' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'recalc_status' ),
					'permission_callback' => array( $this, 'can_price' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/wc/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'wc_preview' ),
				'permission_callback' => array( $this, 'can_price' ),
				'args'                => array(
					'product_id' => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'overrides'  => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * Public reading with display helpers for the live script.
	 *
	 * @param string $key Feed key.
	 * @return array<string,mixed>|null
	 */
	private function public_reading( $key ) {
		return $this->plugin->snapshot()->reading( $key );
	}

	/**
	 * Normalises an entity tag for comparison: drops the weak prefix, quotes and
	 * compression suffixes that proxies append (nginx "-gzip", "-br" …).
	 *
	 * @param string $etag Entity tag.
	 * @return string
	 */
	public static function normalize_etag( $etag ) {
		$etag = trim( (string) $etag );
		if ( 0 === stripos( $etag, 'W/' ) ) {
			$etag = substr( $etag, 2 );
		}
		$etag = trim( $etag, " \t\"" );
		return (string) preg_replace( '/-(gzip|br|zstd|deflate)$/i', '', $etag );
	}

	/**
	 * Whether an If-None-Match header matches an entity tag.
	 *
	 * @param string $header If-None-Match value (may be a list or "*").
	 * @param string $etag   Current entity tag.
	 * @return bool
	 */
	public static function etag_matches( $header, $etag ) {
		$header = trim( (string) $header );
		if ( '' === $header ) {
			return false;
		}
		if ( '*' === $header ) {
			return true;
		}
		$want = self::normalize_etag( $etag );
		foreach ( explode( ',', $header ) as $candidate ) {
			if ( self::normalize_etag( $candidate ) === $want ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adds caching headers (ETag + short max-age) and answers 304 when unchanged.
	 *
	 * @param WP_REST_Request     $request Request.
	 * @param array<string,mixed> $payload Payload.
	 * @param int                 $interval Feed interval in seconds.
	 * @return WP_REST_Response
	 */
	private function cached_response( WP_REST_Request $request, array $payload, $interval ) {
		$interval = max( Sar_Feeds::MIN_INTERVAL, (int) $interval );
		$etag     = '"' . md5( (string) wp_json_encode( $payload ) ) . '"';
		$hdrs     = array(
			'ETag'          => $etag,
			'Cache-Control' => 'public, max-age=' . min( $interval, 60 ) . ', stale-while-revalidate=' . $interval,
			'Vary'          => 'Accept-Encoding',
		);
		if ( self::etag_matches( (string) $request->get_header( 'if_none_match' ), $etag ) ) {
			$response = new WP_REST_Response( null, 304 );
		} else {
			$response = new WP_REST_Response( $payload, 200 );
		}
		foreach ( $hdrs as $name => $value ) {
			$response->header( $name, $value );
		}
		return $response;
	}

	/**
	 * GET /prices?feeds=a,b
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_prices( WP_REST_Request $request ) {
		$keys = Sar_Render::feed_list( (string) $request->get_param( 'feeds' ) );
		$keys = array_slice( $keys, 0, 30 );
		$this->plugin->fetcher()->maybe_refresh_async( $keys );

		$payload = $this->plugin->snapshot()->payload( $keys );
		return $this->cached_response( $request, $payload, (int) $payload['interval'] );
	}

	/**
	 * GET /price/{feed}
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_price( WP_REST_Request $request ) {
		$key  = (string) $request->get_param( 'feed' );
		$feed = $this->plugin->feeds()->get( $key );
		if ( ! $feed || empty( $feed['enabled'] ) ) {
			return new WP_Error( 'sar_zar_not_found', __( 'Unknown price feed.', 'sar-zar' ), array( 'status' => 404 ) );
		}
		$this->plugin->fetcher()->maybe_refresh_async( array( $key ) );
		$reading = $this->public_reading( $key );
		if ( null === $reading ) {
			return new WP_Error( 'sar_zar_no_value', __( 'This feed has no value yet.', 'sar-zar' ), array( 'status' => 404 ) );
		}
		return $this->cached_response( $request, $reading, (int) $feed['interval'] );
	}

	/**
	 * Converts an MCP exception to WP_Error.
	 *
	 * @param Sar_Mcp_Exception $e  Exception.
	 * @param string            $id Connection id (for preset-specific help).
	 * @return WP_Error
	 */
	private function error( Sar_Mcp_Exception $e, $id = '' ) {
		$conns = $this->plugin->connections();
		return new WP_Error(
			'sar_zar_' . $e->get_kind(),
			'' === $id ? $e->describe() : $conns->describe_error( $id, $e ),
			array(
				'status'   => Sar_Mcp_Exception::CONFIG === $e->get_kind() ? 400 : 502,
				'kind'     => $e->get_kind(),
				'help_url' => '' === $id || Sar_Mcp_Exception::AUTH !== $e->get_kind() ? '' : $conns->auth_help_url( $id ),
			)
		);
	}

	/**
	 * Ensures the connection exists.
	 *
	 * @param string $id Id.
	 * @return WP_Error|null
	 */
	private function missing( $id ) {
		if ( null === $this->plugin->connections()->get( $id ) ) {
			return new WP_Error( 'sar_zar_not_found', __( 'The connection does not exist.', 'sar-zar' ), array( 'status' => 404 ) );
		}
		return null;
	}

	/**
	 * POST /admin/connections/{id}/test
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function test_connection( WP_REST_Request $request ) {
		$id      = (string) $request->get_param( 'id' );
		$missing = $this->missing( $id );
		if ( $missing ) {
			return $missing;
		}
		try {
			return rest_ensure_response( $this->plugin->connections()->test( $id ) );
		} catch ( Sar_Mcp_Exception $e ) {
			return $this->error( $e, $id );
		}
	}

	/**
	 * GET /admin/connections/{id}/tools
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_tools( WP_REST_Request $request ) {
		$id      = (string) $request->get_param( 'id' );
		$missing = $this->missing( $id );
		if ( $missing ) {
			return $missing;
		}
		try {
			$tools = $this->plugin->connections()->tools( $id, (bool) $request->get_param( 'refresh' ) );
		} catch ( Sar_Mcp_Exception $e ) {
			return $this->error( $e, $id );
		}
		$out = array();
		foreach ( $tools as $tool ) {
			$out[] = array(
				'name'        => (string) $tool['name'],
				'title'       => isset( $tool['title'] ) ? (string) $tool['title'] : '',
				'description' => isset( $tool['description'] ) ? (string) $tool['description'] : '',
				'inputSchema' => isset( $tool['inputSchema'] ) ? $tool['inputSchema'] : new stdClass(),
			);
		}
		return rest_ensure_response( array( 'tools' => $out ) );
	}

	/**
	 * Decodes tool arguments given as object or JSON string.
	 *
	 * @param mixed $raw Raw.
	 * @return array<mixed>|WP_Error
	 */
	private function decode_args( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = '' === trim( $raw ) ? array() : json_decode( $raw, true );
			if ( ! is_array( $raw ) ) {
				return new WP_Error( 'sar_zar_invalid', __( 'The arguments must be a valid JSON object.', 'sar-zar' ), array( 'status' => 400 ) );
			}
		}
		return Sar_Feeds::sanitize_args( is_array( $raw ) ? $raw : array() );
	}

	/**
	 * POST /admin/connections/{id}/call
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function call_tool( WP_REST_Request $request ) {
		$id      = (string) $request->get_param( 'id' );
		$missing = $this->missing( $id );
		if ( $missing ) {
			return $missing;
		}
		$args = $this->decode_args( $request->get_param( 'args' ) );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		$tool = substr( preg_replace( '/[^A-Za-z0-9_.\-\/:]/', '', (string) $request->get_param( 'tool' ) ), 0, 128 );
		try {
			$start  = microtime( true );
			$result = $this->plugin->connections()->call( $id, $tool, $args );
		} catch ( Sar_Mcp_Exception $e ) {
			return $this->error( $e, $id );
		}
		return rest_ensure_response(
			array(
				'data' => $result['data'],
				'raw'  => $result['raw'],
				'ms'   => (int) round( ( microtime( true ) - $start ) * 1000 ),
			)
		);
	}

	/**
	 * POST /admin/preview
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview( WP_REST_Request $request ) {
		$source = $request->get_param( 'source' );
		if ( ! is_array( $source ) ) {
			return new WP_Error( 'sar_zar_invalid', __( 'Invalid source.', 'sar-zar' ), array( 'status' => 400 ) );
		}
		try {
			$result = $this->plugin->fetcher()->preview( $source, (string) $request->get_param( 'feed' ) );
		} catch ( Sar_Mcp_Exception $e ) {
			return $this->error( $e, isset( $source['connection'] ) ? sanitize_key( (string) $source['connection'] ) : '' );
		}
		$reading             = $result['reading'];
		$result['formatted'] = array(
			'value'      => null === $reading['value'] ? '' : Sar_Format::price(
				$reading['value'],
				array(
					'label' => true,
					'unit'  => 'toman',
				)
			),
			'updated_at' => empty( $reading['updated_at'] ) ? '' : Sar_Format::date( (int) $reading['updated_at'], 'datetime' ),
			'unit'       => (string) $reading['unit'],
		);
		return rest_ensure_response( $result );
	}

	/**
	 * POST /admin/refresh
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function refresh( WP_REST_Request $request ) {
		$feeds  = array_map( 'sanitize_key', (array) $request->get_param( 'feeds' ) );
		$report = $this->plugin->fetcher()->fetch( array_filter( $feeds ), true );
		if ( isset( $report['_locked'] ) ) {
			return rest_ensure_response(
				array(
					'locked'  => true,
					'message' => __( 'Another fetch is running. Please try again in a few seconds.', 'sar-zar' ),
				)
			);
		}
		$out = array();
		foreach ( $report as $key => $row ) {
			$out[ $key ] = array(
				'ok'        => $row['ok'],
				'source'    => $row['source'],
				'formatted' => null === $row['value'] ? '' : Sar_Format::price(
					$row['value'],
					array(
						'label' => true,
						'unit'  => 'toman',
					)
				),
				'errors'    => $row['errors'],
			);
		}
		return rest_ensure_response( array( 'report' => $out ) );
	}

	/**
	 * GET /admin/logs
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function logs( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'entries' => $this->plugin->log()->recent( (int) $request->get_param( 'limit' ) ) ) );
	}

	/**
	 * POST /admin/recalc
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function recalc( WP_REST_Request $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'sar_zar_no_wc', __( 'WooCommerce is not active.', 'sar-zar' ), array( 'status' => 400 ) );
		}
		if ( $request->get_param( 'dry_run' ) ) {
			return rest_ensure_response( Sar_Wc_Recalc::instance()->dry_run( 100 ) );
		}
		Sar_Wc_Recalc::instance()->start( 'manual' );
		return rest_ensure_response( Sar_Wc_Recalc::instance()->status() );
	}

	/**
	 * GET /admin/recalc
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function recalc_status() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'sar_zar_no_wc', __( 'WooCommerce is not active.', 'sar-zar' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( Sar_Wc_Recalc::instance()->status() );
	}

	/**
	 * POST /admin/wc/preview
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function wc_preview( WP_REST_Request $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'sar_zar_no_wc', __( 'WooCommerce is not active.', 'sar-zar' ), array( 'status' => 400 ) );
		}
		$overrides = $request->get_param( 'overrides' );
		$result    = Sar_Wc_Pricing::instance()->preview( (int) $request->get_param( 'product_id' ), is_array( $overrides ) ? $overrides : array() );
		return rest_ensure_response( $result );
	}
}
