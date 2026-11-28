<?php
/**
 * v1.1 performance features: static snapshot, ETag normalisation, recalculation scheduling.
 *
 * @package SarZar
 */

use Brain\Monkey\Functions;

/**
 * Native-filesystem stand-in for WP_Filesystem_Direct that records calls.
 */
class Sar_Test_Recording_Fs {

	/**
	 * Calls made.
	 *
	 * @var array<int,array<int,string>>
	 */
	public $calls = array();

	/**
	 * Exists.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public function exists( $path ) {
		return file_exists( $path );
	}

	/**
	 * Mkdir.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public function mkdir( $path ) {
		$this->calls[] = array( 'mkdir', $path );
		return mkdir( $path, 0777, true );
	}

	/**
	 * Put contents.
	 *
	 * @param string $path    Path.
	 * @param string $content Content.
	 * @return bool
	 */
	public function put_contents( $path, $content ) {
		$this->calls[] = array( 'put', $path );
		return false !== file_put_contents( $path, $content );
	}

	/**
	 * Move (atomic rename).
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 * @return bool
	 */
	public function move( $from, $to ) {
		$this->calls[] = array( 'move', $from, $to );
		return rename( $from, $to );
	}

	/**
	 * Delete.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public function delete( $path ) {
		return @unlink( $path ); // phpcs:ignore
	}
}

/**
 * Tests.
 */
class PerformanceTest extends Sar_Test_Case {

	/**
	 * Temp uploads dir.
	 *
	 * @var string
	 */
	private $uploads;

	/**
	 * Set up a plugin state with two feeds, values and a connection with a secret.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->uploads = sys_get_temp_dir() . '/sar-zar-test-' . uniqid();
		mkdir( $this->uploads );
		$uploads = $this->uploads;
		Functions\stubs(
			array(
				'wp_upload_dir'  => static function () use ( $uploads ) {
					return array(
						'basedir' => $uploads,
						'baseurl' => 'https://shop.example/wp-content/uploads',
						'error'   => false,
					);
				},
				'trailingslashit' => static function ( $s ) {
					return rtrim( $s, '/\\' ) . '/';
				},
				'set_url_scheme' => static function ( $url ) {
					return $url;
				},
			)
		);
		$crypto = new Sar_Crypto();
		self::$options[ Sar_Feeds::OPTION ]       = Sar_Feeds::defaults();
		self::$options[ Sar_Connections::OPTION ] = array(
			'cafebazaar' => array(
				'id'        => 'cafebazaar',
				'name'      => 'Cafe Bazaar',
				'url'       => 'https://mcp.cafebazaar.ir/mcp/tgju',
				'auth_type' => 'bearer',
				'secret'    => $crypto->encrypt( 'TOP-SECRET-TOKEN', 'openssl' ),
			),
		);
		self::$options[ Sar_Store::OPTION ]       = array(
			'gold18' => array(
				'value'          => 26432200,
				'change_percent' => 2.46,
				'updated_at'     => time() - 30,
				'fetched_at'     => time() - 10,
				'source'         => 'cafebazaar',
			),
		);
	}

	/**
	 * Clean up.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( (array) glob( $this->uploads . '/sar-zar/{,.}*', GLOB_BRACE ) as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		@rmdir( $this->uploads . '/sar-zar' ); // phpcs:ignore
		@rmdir( $this->uploads ); // phpcs:ignore
		parent::tearDown();
	}

	/**
	 * Fresh plugin instance (services read the stubbed options).
	 *
	 * @return Sar_Plugin
	 */
	private function plugin() {
		$ref = new ReflectionProperty( 'Sar_Plugin', 'instance' );
		$ref->setAccessible( true );
		$ref->setValue( null, null );
		return Sar_Plugin::instance();
	}

	/**
	 * Atomic write: content goes to a temp file first, then is renamed onto prices.json.
	 */
	public function test_snapshot_is_written_atomically() {
		$fs       = new Sar_Test_Recording_Fs();
		$snapshot = new Sar_Snapshot( $this->plugin(), $fs );
		$this->assertTrue( $snapshot->write() );

		$final = $this->uploads . '/sar-zar/prices.json';
		$this->assertFileExists( $final );
		$this->assertFileExists( $this->uploads . '/sar-zar/index.html' );
		$move = array_values(
			array_filter(
				$fs->calls,
				static function ( $c ) {
					return 'move' === $c[0];
				}
			)
		);
		$this->assertCount( 1, $move );
		$this->assertSame( $final, $move[0][2] );
		$this->assertStringEndsWith( '.tmp', $move[0][1] );
		$this->assertNotContains( array( 'put', $final ), $fs->calls, 'prices.json must never be written in place' );
		$this->assertSame( array(), glob( $this->uploads . '/sar-zar/*.tmp' ) );
		$this->assertSame( array( 'ok' => 1, 'error' => '' ), self::$options[ Sar_Snapshot::STATUS_OPTION ] );
	}

	/**
	 * The file payload equals the REST payload (plus "generated") and has no secret or connection URL.
	 */
	public function test_snapshot_payload_matches_rest_and_has_no_secrets() {
		$plugin   = $this->plugin();
		$snapshot = new Sar_Snapshot( $plugin, new Sar_Test_Recording_Fs() );
		$snapshot->write();
		$raw  = (string) file_get_contents( $this->uploads . '/sar-zar/prices.json' );
		$file = json_decode( $raw, true );

		$this->assertEqualsWithDelta( time(), $file['generated'], 5 );
		unset( $file['generated'] );
		$rest = json_decode( (string) json_encode( $snapshot->payload() ), true );
		$this->assertSame( $rest, $file );
		$this->assertSame( 26432200, $file['prices']['gold18']['value'] );
		$this->assertSame( 'toman', $file['unit'] );
		$this->assertStringNotContainsString( 'TOP-SECRET-TOKEN', $raw );
		$this->assertStringNotContainsString( 'cafebazaar.ir', $raw );
		$this->assertStringNotContainsString( 'sz2:', $raw );
		$this->assertSame( 'https://shop.example/wp-content/uploads/sar-zar/prices.json', Sar_Snapshot::url() );
	}

	/**
	 * A read-only filesystem is recorded and disables the static URL (REST fallback).
	 */
	public function test_read_only_filesystem_falls_back() {
		$fs = $this->getMockBuilder( 'Sar_Test_Recording_Fs' )->onlyMethods( array( 'put_contents' ) )->getMock();
		$fs->method( 'put_contents' )->willReturn( false );
		$snapshot = new Sar_Snapshot( $this->plugin(), $fs );
		$this->assertFalse( $snapshot->write() );
		$this->assertTrue( Sar_Snapshot::has_failed() );
		$this->assertSame( '', Sar_Snapshot::url() );
	}

	/**
	 * ETag normalisation: weak prefix, quotes and proxy suffixes.
	 *
	 * @return array<string,array{0:string,1:string,2:bool}>
	 */
	public function etag_provider() {
		return array(
			'exact'            => array( '"abc"', '"abc"', true ),
			'nginx gzip'       => array( '"abc-gzip"', '"abc"', true ),
			'weak'             => array( 'W/"abc"', '"abc"', true ),
			'weak + br'        => array( 'W/"abc-br"', '"abc"', true ),
			'list'             => array( '"zzz", W/"abc-gzip"', '"abc"', true ),
			'star'             => array( '*', '"abc"', true ),
			'different'        => array( '"abd-gzip"', '"abc"', false ),
			'empty'            => array( '', '"abc"', false ),
		);
	}

	/**
	 * ETag matching.
	 *
	 * @dataProvider etag_provider
	 * @param string $header   If-None-Match.
	 * @param string $etag     Current ETag.
	 * @param bool   $expected Expected.
	 */
	public function test_etag_matches( $header, $etag, $expected ) {
		$this->assertSame( $expected, Sar_Rest::etag_matches( $header, $etag ) );
	}

	/**
	 * Normaliser output.
	 */
	public function test_normalize_etag() {
		$this->assertSame( 'abc', Sar_Rest::normalize_etag( '"abc-gzip"' ) );
		$this->assertSame( 'abc', Sar_Rest::normalize_etag( 'W/"abc"' ) );
		$this->assertSame( 'abc', Sar_Rest::normalize_etag( ' "abc-zstd" ' ) );
	}

	/**
	 * Minimum gap and quiet hours (including windows that cross midnight).
	 */
	public function test_next_allowed_time() {
		$tz   = new DateTimeZone( 'Asia/Tehran' );
		$noon = ( new DateTimeImmutable( '2026-11-28 12:00:00', $tz ) )->getTimestamp();

		$this->assertSame( $noon, Sar_Wc_Recalc::next_allowed_time( $noon, 0, 10, '', $tz ) );
		$this->assertSame( $noon + 7 * 60, Sar_Wc_Recalc::next_allowed_time( $noon, $noon - 3 * 60, 10, '', $tz ) );
		$this->assertSame( $noon, Sar_Wc_Recalc::next_allowed_time( $noon, $noon - 11 * 60, 10, '', $tz ) );

		$this->assertSame( $noon + 2 * 3600, Sar_Wc_Recalc::next_allowed_time( $noon, 0, 0, '11:00-14:00', $tz ) );
		$this->assertSame( $noon, Sar_Wc_Recalc::next_allowed_time( $noon, 0, 0, '01:00-07:00', $tz ) );

		$late = ( new DateTimeImmutable( '2026-11-28 23:30:00', $tz ) )->getTimestamp();
		$this->assertSame( ( new DateTimeImmutable( '2026-11-29 06:00:00', $tz ) )->getTimestamp(), Sar_Wc_Recalc::next_allowed_time( $late, 0, 0, '23:00-06:00', $tz ) );

		$this->assertNull( Sar_Wc_Recalc::parse_quiet_hours( 'nonsense' ) );
		$this->assertSame( array( 60, 420 ), Sar_Wc_Recalc::parse_quiet_hours( '۰۱:۰۰-۰۷:۰۰' ) );
	}

	/**
	 * The live script tag carries the cache-plugin opt-out attributes.
	 */
	public function test_live_script_attributes() {
		$tag = ( new Sar_Assets() )->live_script_tag( '<script src="x.js" id="sar-zar-live-js"></script>', 'sar-zar-live' );
		$this->assertStringContainsString( 'data-no-defer="1"', $tag );
		$this->assertStringContainsString( 'data-no-optimize="1"', $tag );
		$this->assertStringContainsString( 'data-cfasync="false"', $tag );
		$this->assertMatchesRegularExpression( '/\snowprocket[\s>]/', $tag );
		$this->assertSame( '<script src="y.js"></script>', ( new Sar_Assets() )->live_script_tag( '<script src="y.js"></script>', 'other' ) );
	}
}
