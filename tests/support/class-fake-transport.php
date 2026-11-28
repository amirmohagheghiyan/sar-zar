<?php
/**
 * Scripted transport for MCP client tests.
 *
 * @package SarZar
 */

/**
 * Returns queued responses and records requests.
 */
class Sar_Test_Fake_Transport implements Sar_Mcp_Transport {

	/**
	 * Queued responses.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $queue = array();

	/**
	 * Recorded requests.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $requests = array();

	/**
	 * Queues a raw response. "__ID__" in the body is replaced by the request id.
	 *
	 * @param int                  $code    Status.
	 * @param string               $body    Body.
	 * @param array<string,string> $headers Headers.
	 * @param string               $error   Transport error.
	 * @return $this
	 */
	public function push( $code, $body = '', array $headers = array(), $error = '' ) {
		$this->queue[] = array(
			'code'    => $code,
			'headers' => array_change_key_case( $headers, CASE_LOWER ),
			'body'    => $body,
			'error'   => $error,
		);
		return $this;
	}

	/**
	 * Queues a JSON-RPC result.
	 *
	 * @param array<string,mixed>  $result  Result.
	 * @param array<string,string> $headers Headers.
	 * @return $this
	 */
	public function push_result( array $result, array $headers = array() ) {
		return $this->push( 200, '__RESULT__' . json_encode( $result ), array_merge( array( 'Content-Type' => 'application/json' ), $headers ) );
	}

	/**
	 * Queues a fixture file whose JSON-RPC id is rewritten to the request id.
	 *
	 * @param string               $file    Fixture name.
	 * @param array<string,string> $headers Headers.
	 * @return $this
	 */
	public function push_fixture( $file, array $headers = array() ) {
		$body = (string) file_get_contents( SAR_ZAR_DIR . 'tests/fixtures/' . $file );
		$body = preg_replace( '/"id"\s*:\s*\d+/', '"id":"__ID__"', $body, 1 );
		$type = substr( $file, -4 ) === '.sse' ? 'text/event-stream' : 'application/json';
		return $this->push( 200, $body, array_merge( array( 'Content-Type' => $type ), $headers ) );
	}

	/**
	 * Fake POST.
	 *
	 * @param string               $url     URL.
	 * @param array<string,string> $headers Headers.
	 * @param string               $body    Body.
	 * @param float                $timeout Timeout.
	 * @return array{code:int,headers:array<string,string>,body:string,error:string}
	 * @throws RuntimeException When no response is queued.
	 */
	public function post( $url, array $headers, $body, $timeout ) {
		$request          = json_decode( $body, true );
		$this->requests[] = array(
			'url'     => $url,
			'headers' => $headers,
			'body'    => $request,
		);
		if ( empty( $this->queue ) ) {
			throw new RuntimeException( 'No queued response for ' . $body );
		}
		$response = array_shift( $this->queue );
		$id       = isset( $request['id'] ) ? (string) $request['id'] : 'null';
		if ( 0 === strpos( $response['body'], '__RESULT__' ) ) {
			$response['body'] = '{"jsonrpc":"2.0","id":"__ID__","result":' . substr( $response['body'], 10 ) . '}';
		}
		$response['body'] = str_replace( '"__ID__"', $id, $response['body'] );
		return $response;
	}

	/**
	 * Methods sent, in order.
	 *
	 * @return string[]
	 */
	public function methods() {
		return array_map(
			static function ( $r ) {
				return $r['body']['method'];
			},
			$this->requests
		);
	}
}
