<?php
/**
 * WordPress HTTP API transport.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends MCP requests through wp_remote_post().
 */
class Sar_Mcp_Wp_Transport implements Sar_Mcp_Transport {

	/**
	 * {@inheritDoc}
	 *
	 * @param string               $url     Endpoint URL.
	 * @param array<string,string> $headers Request headers.
	 * @param string               $body    Raw request body.
	 * @param float                $timeout Timeout in seconds.
	 * @return array{code:int,headers:array<string,string>,body:string,error:string}
	 */
	public function post( $url, array $headers, $body, $timeout ) {
		$args = array(
			'method'      => 'POST',
			'timeout'     => (float) $timeout,
			'redirection' => 2,
			'headers'     => $headers,
			'body'        => $body,
			'user-agent'  => 'Sar-Zar/' . SAR_ZAR_VERSION . '; WordPress',
			'sslverify'   => true,
		);

		/**
		 * Filters the wp_remote_post() arguments of every MCP request.
		 *
		 * @param array  $args HTTP API arguments.
		 * @param string $url  Endpoint URL.
		 */
		$args = apply_filters( 'sar_zar/mcp_request_args', $args, $url );

		$response = wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'code'    => 0,
				'headers' => array(),
				'body'    => '',
				'error'   => $response->get_error_message(),
			);
		}

		$headers_out = array();
		$raw_headers = wp_remote_retrieve_headers( $response );
		if ( is_object( $raw_headers ) && method_exists( $raw_headers, 'getAll' ) ) {
			$raw_headers = $raw_headers->getAll();
		}
		if ( is_array( $raw_headers ) ) {
			foreach ( $raw_headers as $name => $value ) {
				$headers_out[ strtolower( (string) $name ) ] = is_array( $value ) ? (string) end( $value ) : (string) $value;
			}
		}

		return array(
			'code'    => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => $headers_out,
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'error'   => '',
		);
	}
}
