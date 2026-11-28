<?php
/**
 * HTTP transport contract used by the MCP client.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minimal HTTP POST transport. Implementations must never log request headers.
 */
interface Sar_Mcp_Transport {

	/**
	 * Sends a POST request.
	 *
	 * @param string               $url     Endpoint URL.
	 * @param array<string,string> $headers Request headers.
	 * @param string               $body    Raw request body.
	 * @param float                $timeout Timeout in seconds.
	 * @return array{code:int,headers:array<string,string>,body:string,error:string} Lower-cased header names.
	 *                                     `error` is a non-empty string on transport failure (code 0).
	 */
	public function post( $url, array $headers, $body, $timeout );
}
