<?php
/**
 * MCP client tests (recorded fixtures, scripted transport).
 *
 * @package SarZar
 */

/**
 * Covers JSON/SSE replies, sessions, errors and retries.
 */
class McpClientTest extends Sar_Test_Case {

	/**
	 * Transport.
	 *
	 * @var Sar_Test_Fake_Transport
	 */
	private $transport;

	/**
	 * Persisted state.
	 *
	 * @var array<string,mixed>
	 */
	private $state = array();

	/**
	 * Client factory.
	 *
	 * @param array<string,mixed> $config Config.
	 * @return Sar_Mcp_Client
	 */
	private function client( array $config = array() ) {
		$this->transport = $this->transport ? $this->transport : new Sar_Test_Fake_Transport();
		$client          = new Sar_Mcp_Client(
			array_merge(
				array(
					'id'      => 'test',
					'url'     => 'https://mcp.example.test/mcp',
					'headers' => array( 'Authorization' => 'Bearer SECRET-TOKEN' ),
				),
				$config
			),
			$this->transport,
			function () {
				return $this->state;
			},
			function ( $state ) {
				$this->state = $state;
			}
		);
		$client->set_sleeper( static function () {} );
		return $client;
	}

	/**
	 * Initialize + tools/list + tools/call against the Cafe Bazaar fixtures (JSON replies, no session).
	 */
	public function test_json_flow_with_cafebazaar_fixtures() {
		$client = $this->client();
		$this->transport->push_fixture( 'cafebazaar-initialize.json' )
			->push( 202, '' )
			->push_fixture( 'cafebazaar-tools-list.json' )
			->push_fixture( 'cafebazaar-get-quotes.json' );

		$tools = $client->list_tools();
		$this->assertContains( 'get_quotes', array_column( $tools, 'name' ) );
		$this->assertSame( array( 'initialize', 'notifications/initialized', 'tools/list' ), $this->transport->methods() );
		$this->assertSame( '2025-06-18', $this->state['protocol'] );
		$this->assertSame( '', $this->state['session'] );

		$result = $client->call_tool( 'get_quotes', array( 'symbols' => array( 'geram18' ) ) );
		$this->assertSame( 'geram18', $result['data']['quotes'][0]['symbol'] );
		$this->assertSame( 26376600, $result['data']['quotes'][0]['toman']['price'] );

		$last = end( $this->transport->requests );
		$this->assertSame( '2025-06-18', $last['headers']['MCP-Protocol-Version'] );
		$this->assertSame( 'Bearer SECRET-TOKEN', $last['headers']['Authorization'] );
		$this->assertSame( 'application/json, text/event-stream', $last['headers']['Accept'] );
		$this->assertArrayNotHasKey( 'Mcp-Session-Id', $last['headers'] );
	}

	/**
	 * A cached init means one fetch = one HTTP call.
	 */
	public function test_cached_init_skips_initialize() {
		$this->state = array(
			'protocol' => '2025-03-26',
			'session'  => '',
			'init_at'  => time() - 60,
		);
		$client      = $this->client();
		$this->transport->push_fixture( 'cafebazaar-get-quotes.json' );
		$client->call_tool( 'get_quotes', array( 'symbols' => array( 'geram18' ) ) );
		$this->assertSame( array( 'tools/call' ), $this->transport->methods() );
		$this->assertSame( '2025-03-26', $this->transport->requests[0]['headers']['MCP-Protocol-Version'] );
	}

	/**
	 * SSE replies (Arzbin fixtures) are parsed and the matching id is picked.
	 */
	public function test_sse_flow_with_arzbin_fixtures() {
		$client = $this->client( array( 'headers' => array() ) );
		$this->transport->push_fixture( 'arzbin-initialize.sse' )
			->push( 202, '' )
			->push_fixture( 'arzbin-get-latest-gold-rates.sse' );
		$result = $client->call_tool( 'get_latest_gold_rates' );
		$codes  = array_column( $result['data']['data'], 'code' );
		$this->assertContains( 'GOLD_GRAM', $codes );
		$this->assertSame( 'Arzbin.UI', $this->state['server_info']['name'] );
	}

	/**
	 * Session ids are stored, sent, and renewed once after a 404.
	 */
	public function test_session_is_sent_and_renewed_after_404() {
		$client = $this->client();
		$this->transport->push_result( array( 'protocolVersion' => '2025-03-26', 'capabilities' => array() ), array( 'Mcp-Session-Id' => 'abc' ) )
			->push( 202, '' )
			->push( 404, 'session not found' )
			->push_result( array( 'protocolVersion' => '2025-03-26' ), array( 'Mcp-Session-Id' => 'def' ) )
			->push( 202, '' )
			->push_result( array( 'tools' => array( array( 'name' => 'x' ) ) ) );

		$tools = $client->list_tools();
		$this->assertCount( 1, $tools );
		$this->assertSame( 'abc', $this->transport->requests[1]['headers']['Mcp-Session-Id'] );
		$this->assertSame( 'abc', $this->transport->requests[2]['headers']['Mcp-Session-Id'] );
		$this->assertSame( 'def', $this->transport->requests[5]['headers']['Mcp-Session-Id'] );
		$this->assertSame( 'def', $this->state['session'] );
	}

	/**
	 * Expired-session state forces initialize again.
	 */
	public function test_stale_init_is_renewed() {
		$this->state = array(
			'protocol' => '2025-06-18',
			'session'  => '',
			'init_at'  => time() - 7200,
		);
		$client      = $this->client();
		$this->transport->push_fixture( 'cafebazaar-initialize.json' )->push( 202, '' )->push_fixture( 'cafebazaar-get-quotes.json' );
		$client->call_tool( 'get_quotes', array( 'symbols' => array( 'geram18' ) ) );
		$this->assertSame( array( 'initialize', 'notifications/initialized', 'tools/call' ), $this->transport->methods() );
	}

	/**
	 * Fresh state helper.
	 *
	 * @return void
	 */
	private function ready() {
		$this->state = array(
			'protocol' => '2025-06-18',
			'session'  => '',
			'init_at'  => time(),
		);
	}

	/**
	 * isError results throw a tool exception with the text.
	 */
	public function test_is_error_throws_tool_exception() {
		$this->ready();
		$client = $this->client();
		$this->transport->push_result(
			array(
				'isError' => true,
				'content' => array(
					array(
						'type' => 'text',
						'text' => "invalid_argument: unexpected keyword 'codes'",
					),
				),
			)
		);
		try {
			$client->call_tool( 'get_quotes', array( 'codes' => array( 'x' ) ) );
			$this->fail( 'Expected exception' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->assertSame( Sar_Mcp_Exception::TOOL, $e->get_kind() );
			$this->assertStringContainsString( 'invalid_argument', $e->getMessage() );
		}
	}

	/**
	 * 401 maps to auth and is not retried; the token never appears in the message.
	 */
	public function test_401_is_auth_error() {
		$this->ready();
		$client = $this->client();
		$this->transport->push( 401, '{"error":"unauthorized"}', array( 'Content-Type' => 'application/json' ) );
		try {
			$client->call_tool( 'get_quotes' );
			$this->fail( 'Expected exception' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->assertSame( Sar_Mcp_Exception::AUTH, $e->get_kind() );
			$this->assertStringNotContainsString( 'SECRET-TOKEN', $e->getMessage() . $e->describe() );
		}
		$this->assertCount( 1, $this->transport->requests );
	}

	/**
	 * 429 maps to quota with Retry-After.
	 */
	public function test_429_is_quota_error_with_retry_after() {
		$this->ready();
		$client = $this->client();
		$this->transport->push( 429, 'slow down', array( 'Retry-After' => '120' ) );
		try {
			$client->call_tool( 'x' );
			$this->fail( 'Expected exception' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->assertSame( Sar_Mcp_Exception::QUOTA, $e->get_kind() );
			$this->assertSame( 120, $e->get_retry_after() );
		}
	}

	/**
	 * 5xx and network errors are retried once.
	 */
	public function test_5xx_is_retried_once() {
		$this->ready();
		$client = $this->client();
		$this->transport->push( 502, 'bad gateway' )->push_result( array( 'structuredContent' => array( 'ok' => 1 ) ) );
		$result = $client->call_tool( 'x' );
		$this->assertSame( array( 'ok' => 1 ), $result['data'] );
		$this->assertCount( 2, $this->transport->requests );

		$this->transport->push( 0, '', array(), 'cURL error 28: timeout' )->push( 0, '', array(), 'cURL error 28: timeout' );
		try {
			$client->call_tool( 'x' );
			$this->fail( 'Expected exception' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->assertSame( Sar_Mcp_Exception::NETWORK, $e->get_kind() );
		}
		$this->assertCount( 4, $this->transport->requests );
	}

	/**
	 * TLS failures are reported as TLS.
	 */
	public function test_tls_error_kind() {
		$this->ready();
		$client = $this->client( array( 'retries' => 0 ) );
		$this->transport->push( 0, '', array(), 'cURL error 60: SSL certificate problem' );
		try {
			$client->call_tool( 'x' );
			$this->fail( 'Expected exception' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->assertSame( Sar_Mcp_Exception::TLS, $e->get_kind() );
		}
	}

	/**
	 * JSON-RPC errors are reported.
	 */
	public function test_rpc_error() {
		$this->ready();
		$client = $this->client();
		$this->transport->push( 200, '{"jsonrpc":"2.0","id":"__ID__","error":{"code":-32601,"message":"Method not found"}}', array( 'Content-Type' => 'application/json' ) );
		$this->expectException( Sar_Mcp_Exception::class );
		$this->expectExceptionMessage( '[-32601] Method not found' );
		$client->call_tool( 'x' );
	}

	/**
	 * Unsupported protocol versions are rejected.
	 */
	public function test_unsupported_protocol() {
		$client = $this->client();
		$this->transport->push_result( array( 'protocolVersion' => '2024-11-05' ) );
		$this->expectException( Sar_Mcp_Exception::class );
		$client->initialize();
	}

	/**
	 * Result parsing: structuredContent, JSON text, raw text.
	 */
	public function test_parse_tool_result_variants() {
		$structured = Sar_Mcp_Client::parse_tool_result( array( 'structuredContent' => array( 'a' => 1 ), 'content' => array( array( 'type' => 'text', 'text' => '{"a":2}' ) ) ) );
		$this->assertSame( array( 'a' => 1 ), $structured['data'] );

		$json = Sar_Mcp_Client::parse_tool_result( array( 'content' => array( array( 'type' => 'text', 'text' => '{"a":2}' ) ) ) );
		$this->assertSame( array( 'a' => 2 ), $json['data'] );

		$text = Sar_Mcp_Client::parse_tool_result( array( 'content' => array( array( 'type' => 'text', 'text' => 'hello' ) ) ) );
		$this->assertSame( 'hello', $text['data'] );
	}

	/**
	 * Pagination with nextCursor.
	 */
	public function test_tools_list_pagination() {
		$this->ready();
		$client = $this->client();
		$this->transport->push_result( array( 'tools' => array( array( 'name' => 'a' ) ), 'nextCursor' => 'p2' ) )
			->push_result( array( 'tools' => array( array( 'name' => 'b' ) ) ) );
		$this->assertSame( array( 'a', 'b' ), array_column( $client->list_tools(), 'name' ) );
		$this->assertSame( 'p2', $this->transport->requests[1]['body']['params']['cursor'] );
	}
}
