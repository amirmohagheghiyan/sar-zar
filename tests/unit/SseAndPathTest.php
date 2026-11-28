<?php
/**
 * SSE parser, JSON path and mapper tests.
 *
 * @package SarZar
 */

/**
 * Covers parsing helpers.
 */
class SseAndPathTest extends Sar_Test_Case {

	/**
	 * SSE: multi-line data, comments, other ids.
	 */
	public function test_sse_find_response() {
		$body = ": keep-alive\r\n\r\nevent: message\r\nid: 1\r\ndata: {\"jsonrpc\":\"2.0\",\"method\":\"notifications/progress\"}\r\n\r\n"
			. "event: message\ndata: {\"jsonrpc\":\"2.0\",\n data: \"id\":7,\"result\":{\"ok\":true}}\n\n";
		$body = str_replace( "\n data: ", "\ndata: ", $body );
		$msg  = Sar_Mcp_Sse::find_response( $body, 7 );
		$this->assertSame( array( 'ok' => true ), $msg['result'] );
		$this->assertNull( Sar_Mcp_Sse::find_response( $body, 8 ) );
	}

	/**
	 * Data provider for paths.
	 *
	 * @return array<string,array{0:string,1:mixed}>
	 */
	public function path_provider() {
		return array(
			'filter selector'     => array( 'quotes[symbol=geram18].toman.price', 26376600 ),
			'quoted filter'       => array( 'quotes[symbol="sekee"].price', 2685450000 ),
			'index'               => array( 'quotes[1].symbol', 'geram24' ),
			'negative index'      => array( 'quotes[-1].symbol', 'price_dollar_rl' ),
			'dollar prefix'       => array( '$.quotes[0].is_stale', false ),
			'missing'             => array( 'quotes[symbol=nope].price', null ),
			'case-insensitive'    => array( 'quotes[symbol=GERAM18].change_percent', 2.24 ),
			'bracket key'         => array( '["quotes"][0]["symbol"]', 'geram18' ),
		);
	}

	/**
	 * JSON path resolution against the real fixture.
	 *
	 * @dataProvider path_provider
	 * @param string $path     Path.
	 * @param mixed  $expected Expected.
	 */
	public function test_json_path( $path, $expected ) {
		$data = json_decode( (string) file_get_contents( SAR_ZAR_DIR . 'tests/fixtures/cafebazaar-get-quotes.json' ), true );
		$this->assertSame( $expected, Sar_Json_Path::get( $data['result']['structuredContent'], $path ) );
	}

	/**
	 * Invalid syntax.
	 */
	public function test_invalid_paths() {
		$this->assertFalse( Sar_Json_Path::is_valid( 'a[0' ) );
		$this->assertFalse( Sar_Json_Path::is_valid( '' ) );
		$this->assertTrue( Sar_Json_Path::is_valid( 'data[code=GOLD_GRAM].sell' ) );
	}

	/**
	 * Mapper: Toman path, Rial auto-detect, multiplier, stale flag, timestamp.
	 */
	public function test_mapper_cafebazaar() {
		$data    = json_decode( (string) file_get_contents( SAR_ZAR_DIR . 'tests/fixtures/cafebazaar-get-quotes.json' ), true )['result']['structuredContent'];
		$reading = Sar_Mapper::extract(
			$data,
			array(
				'paths' => array(
					'value'          => 'quotes[symbol=geram18].price',
					'high'           => 'quotes[symbol=geram18].high',
					'change_percent' => 'quotes[symbol=geram18].change_percent',
					'updated_at'     => 'quotes[symbol=geram18].updated_at',
					'is_stale'       => 'quotes[symbol=geram18].is_stale',
				),
				'unit'  => 'auto',
			)
		);
		$this->assertSame( '', $reading['error'] );
		$this->assertSame( 'rial', $reading['unit'] );
		$this->assertSame( 26376600, $reading['value'] );
		$this->assertSame( 26398900, $reading['high'] );
		$this->assertSame( 2.24, $reading['change_percent'] );
		$this->assertFalse( $reading['is_stale'] );
		$this->assertSame( strtotime( '2026-11-28T13:07:54+03:30' ), $reading['updated_at'] );

		$toman = Sar_Mapper::extract( $data, array( 'paths' => array( 'value' => 'quotes[symbol=geram18].toman.price' ), 'unit' => 'auto' ) );
		$this->assertSame( 'toman', $toman['unit'] );
		$this->assertSame( 26376600, $toman['value'] );

		$per_gram = Sar_Mapper::extract( $data, array( 'paths' => array( 'value' => 'quotes[symbol=mesghal].toman.price' ), 'unit' => 'toman', 'multiplier' => Sar_Feeds::parse_multiplier( '1/4.608' ) ) );
		$this->assertSame( (int) round( 114263000 / 4.608 ), $per_gram['value'] );
	}

	/**
	 * Mapper with the Arzbin fixture (Toman, string-free numbers).
	 */
	public function test_mapper_arzbin() {
		$events  = Sar_Mcp_Sse::parse_messages( (string) file_get_contents( SAR_ZAR_DIR . 'tests/fixtures/arzbin-get-latest-gold-rates.sse' ) );
		$parsed  = Sar_Mcp_Client::parse_tool_result( $events[0]['result'] );
		$reading = Sar_Mapper::extract( $parsed['data'], array( 'paths' => array( 'value' => 'data[code=GOLD_GRAM].sell' ), 'unit' => 'toman' ) );
		$this->assertSame( 26340089, $reading['value'] );
	}

	/**
	 * Mapper errors and number parsing.
	 */
	public function test_mapper_errors_and_numbers() {
		$this->assertSame( 'not_found', Sar_Mapper::extract( array( 'a' => 1 ), array( 'paths' => array( 'value' => 'b' ) ) )['error'] );
		$this->assertSame( 'not_numeric', Sar_Mapper::extract( array( 'a' => 'x' ), array( 'paths' => array( 'value' => 'a' ) ) )['error'] );
		$this->assertSame( 'missing_path', Sar_Mapper::extract( array(), array() )['error'] );
		$this->assertSame( 26376600.0, Sar_Mapper::to_number( '۲۶٬۳۷۶٬۶۰۰' ) );
		$this->assertSame( 1234.5, Sar_Mapper::to_number( '1,234.5' ) );
		$this->assertSame( 1700000000, Sar_Mapper::to_timestamp( 1700000000000 ) );
		$this->assertNull( Sar_Mapper::to_number( null ) );
	}
}
