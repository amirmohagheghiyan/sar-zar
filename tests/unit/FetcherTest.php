<?php
/**
 * Fetcher tests: batching, fallback chain, sanity, stale handling.
 *
 * @package SarZar
 */

use Brain\Monkey\Actions;

/**
 * Runs the real fetch pipeline against a scripted MCP transport.
 */
class FetcherTest extends Sar_Test_Case {

	/**
	 * Transport.
	 *
	 * @var Sar_Test_Fake_Transport
	 */
	private $transport;

	/**
	 * Connections.
	 *
	 * @var Sar_Connections
	 */
	private $connections;

	/**
	 * Fetcher.
	 *
	 * @var Sar_Fetcher
	 */
	private $fetcher;

	/**
	 * Store.
	 *
	 * @var Sar_Store
	 */
	private $store;

	/**
	 * Set up: two connections, default feeds, initialized sessions.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['wpdb']   = new Sar_Test_Fake_Wpdb();
		$this->transport   = new Sar_Test_Fake_Transport();
		$crypto            = new Sar_Crypto( 'k' );
		$this->connections = new Sar_Connections( $crypto, new Sar_Mcp_Log(), $this->transport );
		self::$options[ Sar_Connections::OPTION ] = array(
			'cafebazaar' => array(
				'id'        => 'cafebazaar',
				'name'      => 'Cafe Bazaar',
				'url'       => 'https://mcp.cafebazaar.ir/mcp/tgju',
				'auth_type' => 'bearer',
				'secret'    => $crypto->encrypt( 'TOKEN-XYZ', 'openssl' ),
				'enabled'   => 1,
			),
			'arzbin'     => array(
				'id'        => 'arzbin',
				'name'      => 'Arzbin',
				'url'       => 'https://hub.arzbin.com/mcp',
				'auth_type' => 'none',
				'enabled'   => 1,
			),
		);
		self::$options[ Sar_Feeds::OPTION ] = Sar_Feeds::defaults();
		self::$options['sar_zar_active']    = 1;
		// Recorded fixtures are older than the default 30-minute max age.
		self::$options[ Sar_Settings::OPTION ] = array(
			'max_age'         => 30 * DAY_IN_SECONDS,
			'weekend_max_age' => 30 * DAY_IN_SECONDS,
		);
		Sar_Settings::flush_cache();
		foreach ( array( 'cafebazaar', 'arzbin' ) as $id ) {
			self::$transients[ 'sar_zar_mcp_' . $id ] = array(
				'protocol' => '2025-06-18',
				'session'  => '',
				'init_at'  => time(),
			);
		}
		$feeds         = new Sar_Feeds();
		$this->store   = new Sar_Store();
		$this->fetcher = new Sar_Fetcher( $feeds, $this->connections, $this->store );
	}

	/**
	 * Tear down.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * Primary source: all six feeds share one get_quotes call (batched symbols).
	 */
	public function test_primary_batched_into_one_call() {
		$this->transport->push_fixture( 'cafebazaar-get-quotes.json' );
		Actions\expectDone( 'sar_zar/price_updated' )->times( 6 );

		$report = $this->fetcher->fetch( array(), true );

		$this->assertCount( 1, $this->transport->requests );
		$args = $this->transport->requests[0]['body']['params']['arguments'];
		$this->assertSame( array( 'geram18', 'geram24', 'mesghal', 'sekee', 'sekeb', 'price_dollar_rl' ), $args['symbols'] );
		$this->assertSame( 'Bearer TOKEN-XYZ', $this->transport->requests[0]['headers']['Authorization'] );
		$this->assertTrue( $report['gold18']['ok'] );
		$this->assertSame( 'cafebazaar', $report['gold18']['source'] );
		$this->assertSame( 26376600, $this->store->state( 'gold18' )['value'] );
		$this->assertSame( 296700, $this->store->state( 'usd' )['value'] );
		$this->assertCount( 6, $GLOBALS['wpdb']->history );
		$reading = $this->store->reading( 'gold18' );
		$this->assertSame( 'toman', $reading['unit'] );
		$this->assertFalse( $reading['stale'] );
	}

	/**
	 * Disabled primary connection switches to the Arzbin fallback.
	 */
	public function test_disabled_primary_uses_fallback() {
		$this->connections->set_enabled( 'cafebazaar', false );
		$this->transport->push_fixture( 'arzbin-get-latest-gold-rates.sse' )->push_fixture( 'arzbin-get-latest-fiat-rates.sse' );

		$report = $this->fetcher->fetch( array(), true );

		$this->assertCount( 2, $this->transport->requests );
		$this->assertSame( 'https://hub.arzbin.com/mcp', $this->transport->requests[0]['url'] );
		$this->assertArrayNotHasKey( 'Authorization', $this->transport->requests[0]['headers'] );
		$this->assertTrue( $report['gold18']['ok'] );
		$this->assertSame( 'arzbin', $report['gold18']['source'] );
		$this->assertSame( 26340089, $this->store->state( 'gold18' )['value'] );
		$this->assertSame( (int) round( 26340089 * 24 / 18 ), $this->store->state( 'gold24' )['value'] );
		$this->assertSame( 297800, $this->store->state( 'usd' )['value'] );
		$this->assertSame( 1, $this->store->state( 'gold18' )['source_index'] );
	}

	/**
	 * An HTTP error on the primary falls back too, and the error is kept.
	 */
	public function test_primary_error_falls_back() {
		$this->transport->push( 401, '{"error":"unauthorized"}', array( 'Content-Type' => 'application/json' ) )
			->push_fixture( 'arzbin-get-latest-gold-rates.sse' )
			->push_fixture( 'arzbin-get-latest-fiat-rates.sse' );
		$report = $this->fetcher->fetch( array(), true );
		$this->assertSame( 'arzbin', $report['coin_emami']['source'] );
		$this->assertNotEmpty( $report['coin_emami']['errors'] );
		$this->assertStringNotContainsString( 'TOKEN-XYZ', implode( ' ', $report['coin_emami']['errors'] ) );
	}

	/**
	 * Every source failing keeps the last good value and marks it stale.
	 */
	public function test_all_fail_keeps_last_good_value_stale() {
		$this->transport->push_fixture( 'cafebazaar-get-quotes.json' );
		$this->fetcher->fetch( array( 'gold18' ), true );

		$this->transport->push( 500, 'x' )->push( 500, 'x' )->push( 500, 'x' )->push( 500, 'x' );
		Actions\expectDone( 'sar_zar/fetch_failed' )->once();
		$report = $this->fetcher->fetch( array( 'gold18' ), true );

		$this->assertFalse( $report['gold18']['ok'] );
		$state = $this->store->state( 'gold18' );
		$this->assertSame( 26376600, $state['value'] );
		$this->assertTrue( $state['stale'] );
		$this->assertGreaterThan( 0, $state['fail_since'] );
		$this->assertTrue( $this->store->reading( 'gold18' )['stale'] );
	}

	/**
	 * A stale-flagged primary is skipped.
	 */
	public function test_stale_flag_skips_source() {
		$body = (string) file_get_contents( SAR_ZAR_DIR . 'tests/fixtures/cafebazaar-get-quotes.json' );
		$body = str_replace( '"is_stale": false', '"is_stale": true', $body );
		$body = preg_replace( '/"id"\s*:\s*\d+/', '"id":"__ID__"', $body, 1 );
		$this->transport->push( 200, $body, array( 'Content-Type' => 'application/json' ) )->push_fixture( 'arzbin-get-latest-gold-rates.sse' );
		$report = $this->fetcher->fetch( array( 'gold18' ), true );
		$this->assertSame( 'arzbin', $report['gold18']['source'] );
	}

	/**
	 * A source older than the maximum age is skipped.
	 */
	public function test_too_old_source_is_skipped() {
		self::$options[ Sar_Settings::OPTION ] = array(
			'max_age'         => 60,
			'weekend_max_age' => 60,
		);
		Sar_Settings::flush_cache();
		$this->transport->push_fixture( 'cafebazaar-get-quotes.json' )->push_fixture( 'arzbin-get-latest-gold-rates.sse' );
		$report = $this->fetcher->fetch( array( 'gold18' ), true );
		$this->assertSame( 'arzbin', $report['gold18']['source'] );
		$this->assertStringContainsString( 'older than', implode( ' ', $report['gold18']['errors'] ) );
	}

	/**
	 * Manual override never calls the network.
	 */
	public function test_manual_override() {
		$feeds                                         = self::$options[ Sar_Feeds::OPTION ];
		$feeds['gold18']['manual_override']            = 1;
		$feeds['gold18']['manual_value']               = '25000000';
		self::$options[ Sar_Feeds::OPTION ]            = $feeds;
		$this->fetcher                                 = new Sar_Fetcher( new Sar_Feeds(), $this->connections, $this->store );
		$report                                        = $this->fetcher->fetch( array( 'gold18' ), true );
		$this->assertCount( 0, $this->transport->requests );
		$this->assertSame( 'manual', $report['gold18']['source'] );
		$this->assertSame( 25000000, $this->store->state( 'gold18' )['value'] );
	}

	/**
	 * Intervals are honoured without force; the lock prevents a stampede.
	 */
	public function test_interval_and_lock() {
		$this->transport->push_fixture( 'cafebazaar-get-quotes.json' );
		$this->fetcher->fetch( array(), true );
		$this->assertSame( array(), $this->fetcher->fetch( array(), false ) );

		$GLOBALS['wpdb']->lock = (string) time();
		$this->assertArrayHasKey( '_locked', $this->fetcher->fetch( array(), true ) );
	}

	/**
	 * Quota errors start a back-off and are reported.
	 */
	public function test_quota_backoff() {
		$this->transport->push( 429, 'quota', array( 'Retry-After' => '600' ) )
			->push_fixture( 'arzbin-get-latest-gold-rates.sse' )
			->push_fixture( 'arzbin-get-latest-fiat-rates.sse' );
		$this->fetcher->fetch( array(), true );
		$this->assertGreaterThan( 500, $this->connections->backoff_remaining( 'cafebazaar' ) );
	}
}
