<?php
/**
 * Live tests against real MCP servers.
 *
 * Cafe Bazaar runs only when SAR_ZAR_TEST_CAFEBAZAAR_TOKEN is set (e.g. in the git-ignored .env.local).
 * Arzbin (no auth) runs only when SAR_ZAR_TEST_LIVE=1, so CI stays offline by default.
 *
 * @package SarZar
 */

/**
 * End-to-end client checks over the network.
 */
class LiveMcpTest extends Sar_Test_Case {

	/**
	 * Client factory.
	 *
	 * @param string               $url     URL.
	 * @param array<string,string> $headers Headers.
	 * @return Sar_Mcp_Client
	 */
	private function client( $url, array $headers = array() ) {
		$state = array();
		return new Sar_Mcp_Client(
			array(
				'id'      => 'live',
				'url'     => $url,
				'headers' => $headers,
				'timeout' => 20,
			),
			new Sar_Test_Curl_Transport(),
			static function () use ( &$state ) {
				return $state;
			},
			static function ( $s ) use ( &$state ) {
				$state = $s;
			}
		);
	}

	/**
	 * Cafe Bazaar MCP Hub – TGJU.
	 */
	public function test_cafebazaar_live() {
		$token = getenv( 'SAR_ZAR_TEST_CAFEBAZAAR_TOKEN' );
		if ( ! $token ) {
			$this->markTestSkipped( 'SAR_ZAR_TEST_CAFEBAZAAR_TOKEN is not set.' );
		}
		$client = $this->client( 'https://mcp.cafebazaar.ir/mcp/tgju', array( 'Authorization' => 'Bearer ' . $token ) );
		$state  = $client->initialize();
		$this->assertContains( $state['protocol'], Sar_Mcp_Client::PROTOCOL_VERSIONS );

		$tools = array_column( $client->list_tools(), 'name' );
		foreach ( array( 'find_instruments', 'get_quotes', 'get_price_history' ) as $tool ) {
			$this->assertContains( $tool, $tools );
		}

		$result  = $client->call_tool( 'get_quotes', array( 'symbols' => array( 'geram18', 'geram24', 'sekee' ) ) );
		$reading = Sar_Mapper::extract( $result['data'], array( 'paths' => array( 'value' => 'quotes[symbol=geram18].toman.price' ), 'unit' => 'auto' ) );
		$this->assertSame( '', $reading['error'] );
		$this->assertGreaterThan( 1000000, $reading['value'] );

		try {
			$client->call_tool( 'get_quotes', array( 'codes' => array( 'geram18' ) ) );
			$this->fail( 'Wrong argument should fail.' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->assertContains( $e->get_kind(), array( Sar_Mcp_Exception::TOOL, Sar_Mcp_Exception::RPC ) );
		}
	}

	/**
	 * Bad token gives an auth error.
	 */
	public function test_cafebazaar_bad_token() {
		if ( ! getenv( 'SAR_ZAR_TEST_CAFEBAZAAR_TOKEN' ) ) {
			$this->markTestSkipped( 'SAR_ZAR_TEST_CAFEBAZAAR_TOKEN is not set.' );
		}
		$client = $this->client( 'https://mcp.cafebazaar.ir/mcp/tgju', array( 'Authorization' => 'Bearer invalid' ) );
		try {
			$client->initialize();
			$this->fail( 'Expected an auth error.' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->assertSame( Sar_Mcp_Exception::AUTH, $e->get_kind() );
		}
	}

	/**
	 * mcpfarsi.ir router: runs only with SAR_ZAR_TEST_MCPFARSI_KEY. Tool names are namespaced and
	 * depend on the servers enabled in the dashboard, so only the handshake and tools/list are asserted.
	 */
	public function test_mcpfarsi_live() {
		$key = getenv( 'SAR_ZAR_TEST_MCPFARSI_KEY' );
		if ( ! $key ) {
			$this->markTestSkipped( 'SAR_ZAR_TEST_MCPFARSI_KEY is not set.' );
		}
		$client = $this->client( 'https://mcp.mcpfarsi.ir/mcp', array( 'Authorization' => 'Bearer ' . $key ) );
		$state  = $client->initialize();
		$this->assertContains( $state['protocol'], Sar_Mcp_Client::PROTOCOL_VERSIONS );
		$this->assertIsArray( $client->list_tools() );
	}

	/**
	 * Arzbin (no auth, SSE replies).
	 */
	public function test_arzbin_live() {
		if ( '1' !== getenv( 'SAR_ZAR_TEST_LIVE' ) && ! getenv( 'SAR_ZAR_TEST_CAFEBAZAAR_TOKEN' ) ) {
			$this->markTestSkipped( 'Set SAR_ZAR_TEST_LIVE=1 to run Arzbin live tests.' );
		}
		$client = $this->client( 'https://hub.arzbin.com/mcp' );
		$client->initialize();
		$tools = array_column( $client->list_tools(), 'name' );
		$this->assertContains( 'get_latest_gold_rates', $tools );
		$result  = $client->call_tool( 'get_latest_gold_rates', array( 'types' => array( 'GOLD_GRAM' ) ) );
		$reading = Sar_Mapper::extract( $result['data'], array( 'paths' => array( 'value' => 'data[code=GOLD_GRAM].sell' ), 'unit' => 'toman' ) );
		$this->assertGreaterThan( 1000000, $reading['value'] );
	}
}
