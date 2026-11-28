<?php
/**
 * Gold formula and rounding tests.
 *
 * @package SarZar
 */

/**
 * Table-driven tests of Sar_Pricing.
 */
class PricingTest extends Sar_Test_Case {

	/**
	 * Rounding cases.
	 *
	 * @return array<string,array{0:float,1:float,2:string,3:float}>
	 */
	public function rounding_provider() {
		return array(
			'spec example up 10k'    => array( 236282507, 10000, 'up', 236290000 ),
			'down 10k'               => array( 236282507, 10000, 'down', 236280000 ),
			'nearest 10k'            => array( 236282507, 10000, 'nearest', 236280000 ),
			'nearest 50k'            => array( 236282507, 50000, 'nearest', 236300000 ),
			'exact stays'            => array( 236290000, 10000, 'up', 236290000 ),
			'float noise'            => array( 236290000.00000003, 10000, 'up', 236290000 ),
			'step 1000'              => array( 32179453, 1000, 'up', 32180000 ),
			'step 0 rounds integer'  => array( 1234.6, 0, 'up', 1235 ),
		);
	}

	/**
	 * Rounding.
	 *
	 * @dataProvider rounding_provider
	 * @param float  $value    Value.
	 * @param float  $step     Step.
	 * @param string $dir      Direction.
	 * @param float  $expected Expected.
	 */
	public function test_round_to_step( $value, $step, $dir, $expected ) {
		$this->assertSame( (float) $expected, Sar_Pricing::round_to_step( $value, $step, $dir ) );
	}

	/**
	 * The definition-of-done case: 1.22 g × gold18, rounded up to 10,000.
	 */
	public function test_weight_times_rate_only() {
		$rate = 26376600;
		$out  = Sar_Pricing::calculate(
			array(
				'weight'        => 1.22,
				'rate'          => $rate,
				'rounding_step' => 10000,
				'rounding_dir'  => 'up',
			)
		);
		$this->assertEqualsWithDelta( 32179452.0, $out['gold'], 0.001 );
		$this->assertSame( 32180000.0, $out['total'] );
		$this->assertSame( (float) ceil( 1.22 * $rate / 10000 ) * 10000, $out['total'] );
	}

	/**
	 * Full union formula.
	 */
	public function test_full_union_formula() {
		$out = Sar_Pricing::calculate(
			array(
				'weight'         => 10,
				'rate'           => 1000000,
				'wage_pct'       => 7,
				'profit_pct'     => 7,
				'tax_pct'        => 9,
				'extra'          => 50000,
				'wage_enabled'   => true,
				'profit_enabled' => true,
				'tax_enabled'    => true,
				'rounding_step'  => 1000,
				'rounding_dir'   => 'up',
			)
		);
		// gold 10,000,000; wage 700,000; profit 749,000; tax (700,000 + 749,000) × 9% = 130,410.
		$this->assertSame( 10000000.0, $out['gold'] );
		$this->assertEqualsWithDelta( 700000.0, $out['wage'], 0.0001 );
		$this->assertEqualsWithDelta( 749000.0, $out['profit'], 0.0001 );
		$this->assertEqualsWithDelta( 130410.0, $out['tax'], 0.0001 );
		$this->assertEqualsWithDelta( 11629410.0, $out['subtotal'], 0.0001 );
		$this->assertSame( 11630000.0, $out['total'] );
	}

	/**
	 * Disabled components are ignored.
	 */
	public function test_components_switch_off() {
		$out = Sar_Pricing::calculate(
			array(
				'weight'     => 2,
				'rate'       => 100,
				'wage_pct'   => 50,
				'profit_pct' => 50,
				'tax_pct'    => 50,
			)
		);
		$this->assertSame( 200.0, $out['total'] );
		$this->assertSame( 0.0, $out['wage'] + $out['profit'] + $out['tax'] );
	}

	/**
	 * Karat parsing and conversion.
	 */
	public function test_karat() {
		$this->assertSame( 18.0, Sar_Pricing::parse_karat( '18' ) );
		$this->assertSame( 18.0, Sar_Pricing::parse_karat( '۱۸ عیار' ) );
		$this->assertSame( 18.0, Sar_Pricing::parse_karat( '750' ) );
		$this->assertSame( 21.0, Sar_Pricing::parse_karat( '21K' ) );
		$this->assertNull( Sar_Pricing::parse_karat( 'gold' ) );
		$this->assertNull( Sar_Pricing::parse_karat( '30' ) );
		$this->assertEqualsWithDelta( 35168800.0, Sar_Pricing::rate_for_karat( 26376600, 24, 18 ), 0.001 );
	}
}
