<?php
/**
 * Connections repository tests: secrets, presets, mcpfarsi auth help.
 *
 * @package SarZar
 */

/**
 * Covers Sar_Connections.
 */
class ConnectionsTest extends Sar_Test_Case {

	/**
	 * Builds a repository on a scripted transport.
	 *
	 * @param Sar_Test_Fake_Transport $transport Transport.
	 * @return Sar_Connections
	 */
	private function repo( Sar_Test_Fake_Transport $transport ) {
		return new Sar_Connections( new Sar_Crypto( 'k' ), new Sar_Mcp_Log(), $transport );
	}

	/**
	 * The mcpfarsi router answers 401 without a key (recorded fixture): a clear message and a dashboard link.
	 */
	public function test_mcpfarsi_401_has_clear_message_and_link() {
		$transport = new Sar_Test_Fake_Transport();
		$repo      = $this->repo( $transport );
		$id        = $repo->save(
			array(
				'id'        => 'mcpfarsi',
				'name'      => 'mcpfarsi',
				'preset'    => 'mcpfarsi',
				'url'       => 'https://mcp.mcpfarsi.ir/mcp',
				'auth_type' => 'bearer',
				'secret'    => 'wrong-key',
				'enabled'   => 1,
			)
		);
		$this->assertSame( 'mcpfarsi', $id );
		$transport->push( 401, (string) file_get_contents( SAR_ZAR_DIR . 'tests/fixtures/mcpfarsi-unauthorized.json' ), array( 'Content-Type' => 'application/json; charset=utf-8' ) );

		try {
			$repo->test( 'mcpfarsi' );
			$this->fail( 'Expected an auth error.' );
		} catch ( Sar_Mcp_Exception $e ) {
			$this->assertSame( Sar_Mcp_Exception::AUTH, $e->get_kind() );
			$this->assertSame( Sar_Connections::mcpfarsi_key_message(), $repo->describe_error( 'mcpfarsi', $e ) );
		}
		$this->assertSame( 'https://mcpfarsi.ir/dashboard', $repo->auth_help_url( 'mcpfarsi' ) );
		$this->assertSame( Sar_Connections::mcpfarsi_key_message(), $repo->status( 'mcpfarsi' )['error'] );
		$this->assertSame( 'Bearer wrong-key', $transport->requests[0]['headers']['Authorization'] );
	}

	/**
	 * Other presets keep the generic message and have no help link.
	 */
	public function test_other_presets_use_generic_auth_message() {
		$repo = $this->repo( new Sar_Test_Fake_Transport() );
		$repo->save(
			array(
				'id'        => 'cafebazaar',
				'name'      => 'Cafe Bazaar',
				'preset'    => 'cafebazaar',
				'url'       => 'https://mcp.cafebazaar.ir/mcp/tgju',
				'auth_type' => 'bearer',
				'enabled'   => 1,
			)
		);
		$e = Sar_Mcp_Exception::make( Sar_Mcp_Exception::AUTH, 'HTTP 401', 401 );
		$this->assertSame( $e->describe(), $repo->describe_error( 'cafebazaar', $e ) );
		$this->assertSame( '', $repo->auth_help_url( 'cafebazaar' ) );
	}

	/**
	 * Secrets are encrypted, masked, kept when the field is empty and never exported.
	 */
	public function test_secret_handling() {
		$repo = $this->repo( new Sar_Test_Fake_Transport() );
		$repo->save(
			array(
				'id'        => 'x',
				'name'      => 'X',
				'url'       => 'https://example.test/mcp',
				'auth_type' => 'bearer',
				'secret'    => 'super-secret-token-1234',
				'enabled'   => 1,
			)
		);
		$stored = self::$options[ Sar_Connections::OPTION ]['x']['secret'];
		$this->assertStringNotContainsString( 'super-secret', $stored );
		$this->assertSame( '••••••••1234', $repo->masked_secret( $repo->get( 'x' ) ) );

		$repo->save(
			array(
				'id'        => 'x',
				'name'      => 'X2',
				'url'       => 'https://example.test/mcp',
				'auth_type' => 'bearer',
				'secret'    => '',
				'enabled'   => 1,
			)
		);
		$this->assertSame( '••••••••1234', $repo->masked_secret( $repo->get( 'x' ) ) );
		$this->assertStringNotContainsString( 'super-secret', (string) json_encode( $repo->export() ) );
		$this->assertStringNotContainsString( 'super-secret', (string) json_encode( $repo->public_view( $repo->get( 'x' ) ) ) );
	}
}
