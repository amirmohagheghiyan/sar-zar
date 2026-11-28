<?php
/**
 * Real HTTP transport (curl) for live integration tests.
 *
 * @package SarZar
 */

/**
 * Minimal curl transport.
 */
class Sar_Test_Curl_Transport implements Sar_Mcp_Transport {

	/**
	 * Real POST.
	 *
	 * @param string               $url     URL.
	 * @param array<string,string> $headers Headers.
	 * @param string               $body    Body.
	 * @param float                $timeout Timeout.
	 * @return array{code:int,headers:array<string,string>,body:string,error:string}
	 */
	public function post( $url, array $headers, $body, $timeout ) {
		$out = array();
		foreach ( $headers as $k => $v ) {
			$out[] = $k . ': ' . $v;
		}
		$response_headers = array();
		$ch               = curl_init( $url );
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_POST           => true,
				CURLOPT_POSTFIELDS     => $body,
				CURLOPT_HTTPHEADER     => $out,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT        => (int) ceil( $timeout ),
				CURLOPT_HEADERFUNCTION => static function ( $ch, $line ) use ( &$response_headers ) {
					$pos = strpos( $line, ':' );
					if ( false !== $pos ) {
						$response_headers[ strtolower( trim( substr( $line, 0, $pos ) ) ) ] = trim( substr( $line, $pos + 1 ) );
					}
					return strlen( $line );
				},
			)
		);
		$ca = getenv( 'SAR_ZAR_TEST_CAINFO' );
		if ( $ca && is_readable( $ca ) ) {
			curl_setopt( $ch, CURLOPT_CAINFO, $ca );
		}
		$result = curl_exec( $ch );
		$error  = false === $result ? curl_error( $ch ) : '';
		$code   = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
		return array(
			'code'    => false === $result ? 0 : $code,
			'headers' => $response_headers,
			'body'    => false === $result ? '' : (string) $result,
			'error'   => $error,
		);
	}
}
