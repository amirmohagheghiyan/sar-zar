<?php
/**
 * Gold price formula (shared by WooCommerce pricing and the calculator).
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Iranian gold union formula:
 *   gold   = weight × rate_k
 *   wage   = gold × wage%
 *   profit = (gold + wage) × profit%
 *   tax    = (wage + profit) × tax%
 *   final  = gold + wage + profit + tax + extra, then rounded to a step.
 */
class Sar_Pricing {

	/**
	 * Rounds to a step in a direction.
	 *
	 * @param float|int $value     Value.
	 * @param float|int $step      Step (<= 0 disables rounding, only rounds to integer).
	 * @param string    $direction up|down|nearest.
	 * @return float
	 */
	public static function round_to_step( $value, $step, $direction = 'up' ) {
		$value = (float) $value;
		$step  = (float) $step;
		if ( $step <= 0 ) {
			return round( $value );
		}
		// Guard against float noise such as 236290000.00000003 / 10000.
		$ratio = round( $value / $step, 6 );
		switch ( $direction ) {
			case 'down':
				$units = floor( $ratio );
				break;
			case 'nearest':
				$units = round( $ratio );
				break;
			default:
				$units = ceil( $ratio );
		}
		return $units * $step;
	}

	/**
	 * Price per gram of karat K from the base karat rate.
	 *
	 * @param float|int $base_rate  Rate of the base karat (Toman per gram).
	 * @param float     $karat      Karat.
	 * @param float     $base_karat Base karat (default 18).
	 * @return float
	 */
	public static function rate_for_karat( $base_rate, $karat, $base_karat = 18.0 ) {
		$base_karat = (float) $base_karat > 0 ? (float) $base_karat : 18.0;
		return (float) $base_rate * (float) $karat / $base_karat;
	}

	/**
	 * Parses a karat value: "18", "۱۸", "18 عیار", "21K", "750" (fineness) → 18.
	 *
	 * @param mixed $raw Raw value.
	 * @return float|null
	 */
	public static function parse_karat( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return null;
		}
		$text = Sar_Format::to_latin_digits( (string) $raw );
		$text = str_replace( array( '٫', '/' ), '.', $text );
		if ( ! preg_match( '/(\d+(?:\.\d+)?)/', $text, $m ) ) {
			return null;
		}
		$n = (float) $m[1];
		if ( $n >= 100 && $n <= 1000 ) {
			$n = $n * 24 / 1000;
		}
		if ( $n <= 0 || $n > 24 ) {
			return null;
		}
		return round( $n, 3 );
	}

	/**
	 * Calculates a full breakdown.
	 *
	 * @param array<string,mixed> $in weight, rate (per gram for the karat), wage_pct, profit_pct, tax_pct,
	 *                                extra, wage_enabled, profit_enabled, tax_enabled, rounding_step, rounding_dir.
	 * @return array<string,float>
	 */
	public static function calculate( array $in ) {
		$in = array_merge(
			array(
				'weight'         => 0,
				'rate'           => 0,
				'karat'          => 18,
				'wage_pct'       => 0,
				'profit_pct'     => 0,
				'tax_pct'        => 9,
				'extra'          => 0,
				'wage_enabled'   => false,
				'profit_enabled' => false,
				'tax_enabled'    => false,
				'rounding_step'  => 0,
				'rounding_dir'   => 'up',
			),
			$in
		);

		$weight = max( 0.0, (float) $in['weight'] );
		$rate   = max( 0.0, (float) $in['rate'] );
		$gold   = $weight * $rate;
		$wage   = $in['wage_enabled'] ? $gold * (float) $in['wage_pct'] / 100 : 0.0;
		$profit = $in['profit_enabled'] ? ( $gold + $wage ) * (float) $in['profit_pct'] / 100 : 0.0;
		$tax    = $in['tax_enabled'] ? ( $wage + $profit ) * (float) $in['tax_pct'] / 100 : 0.0;
		$extra  = max( 0.0, (float) $in['extra'] );
		$sub    = $gold + $wage + $profit + $tax + $extra;
		$total  = $sub > 0 ? self::round_to_step( $sub, (float) $in['rounding_step'], (string) $in['rounding_dir'] ) : 0.0;

		return array(
			'weight'   => $weight,
			'karat'    => (float) $in['karat'],
			'rate'     => $rate,
			'gold'     => $gold,
			'wage'     => $wage,
			'profit'   => $profit,
			'tax'      => $tax,
			'extra'    => $extra,
			'subtotal' => $sub,
			'total'    => $total,
		);
	}
}
