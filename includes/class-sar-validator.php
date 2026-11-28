<?php
/**
 * Freshness and sanity checks.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pure validation logic used by the fetcher (unit tested).
 */
class Sar_Validator {

	/**
	 * Market timezone.
	 */
	const MARKET_TZ = 'Asia/Tehran';

	/**
	 * Whether the given moment falls in a market closure (weekend or holiday),
	 * including the morning after a closure (before 11:00 Tehran time).
	 *
	 * @param int      $now           Timestamp.
	 * @param int[]    $weekend_days  0 = Sunday … 6 = Saturday.
	 * @param string[] $holidays      Dates as Y-m-d (Gregorian) or 14xx/mm/dd (Jalali).
	 * @return bool
	 */
	public static function is_market_closed( $now, array $weekend_days, array $holidays ) {
		$tz    = new DateTimeZone( self::MARKET_TZ );
		$today = ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $tz );
		if ( self::is_closed_day( $today, $weekend_days, $holidays ) ) {
			return true;
		}
		if ( (int) $today->format( 'G' ) < 11 ) {
			return self::is_closed_day( $today->modify( '-1 day' ), $weekend_days, $holidays );
		}
		return false;
	}

	/**
	 * Whether a day is a weekend day or holiday.
	 *
	 * @param DateTimeImmutable $day          Day.
	 * @param int[]             $weekend_days Weekend days.
	 * @param string[]          $holidays     Holidays.
	 * @return bool
	 */
	private static function is_closed_day( DateTimeImmutable $day, array $weekend_days, array $holidays ) {
		if ( in_array( (int) $day->format( 'w' ), array_map( 'intval', $weekend_days ), true ) ) {
			return true;
		}
		$gregorian = $day->format( 'Y-m-d' );
		foreach ( $holidays as $holiday ) {
			if ( self::normalize_date( $holiday ) === $gregorian ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Converts a Gregorian or Jalali date string to Y-m-d (Gregorian).
	 *
	 * @param string $date Date.
	 * @return string
	 */
	public static function normalize_date( $date ) {
		$date = trim( Sar_Format::to_latin_digits( (string) $date ) );
		if ( ! preg_match( '#^(\d{4})[-/](\d{1,2})[-/](\d{1,2})$#', $date, $m ) ) {
			return '';
		}
		$y  = (int) $m[1];
		$mo = (int) $m[2];
		$d  = (int) $m[3];
		if ( $y < 1700 ) {
			list( $y, $mo, $d ) = Sar_Jalali::to_gregorian( $y, $mo, $d );
		}
		return sprintf( '%04d-%02d-%02d', $y, $mo, $d );
	}

	/**
	 * Max allowed age of `updated_at` right now.
	 *
	 * @param array<string,mixed> $settings Settings (max_age, weekend_max_age, weekend_days, holidays).
	 * @param int                 $now      Timestamp.
	 * @return int
	 */
	public static function max_age( array $settings, $now ) {
		$holidays = array_filter( array_map( 'trim', explode( "\n", (string) ( isset( $settings['holidays'] ) ? $settings['holidays'] : '' ) ) ) );
		$days     = isset( $settings['weekend_days'] ) ? (array) $settings['weekend_days'] : array( 5 );
		$normal   = isset( $settings['max_age'] ) ? (int) $settings['max_age'] : 1800;
		$weekend  = isset( $settings['weekend_max_age'] ) ? (int) $settings['weekend_max_age'] : 259200;
		return self::is_market_closed( $now, $days, $holidays ) ? max( $normal, $weekend ) : $normal;
	}

	/**
	 * Validates a reading.
	 *
	 * @param array<string,mixed>      $reading  Mapper output (value, updated_at, is_stale…).
	 * @param float|int|null           $last     Last good value.
	 * @param array<string,mixed>|null $pending  Pending outlier: value, count.
	 * @param array<string,mixed>      $opts     max_age (int), sanity_pct (float), now (int), check_age (bool).
	 * @return array{ok:bool,reason:string,pending:array<string,mixed>|null}
	 */
	public static function check( array $reading, $last, $pending, array $opts ) {
		$now     = isset( $opts['now'] ) ? (int) $opts['now'] : time();
		$max_age = isset( $opts['max_age'] ) ? (int) $opts['max_age'] : 1800;
		$pct     = isset( $opts['sanity_pct'] ) ? (float) $opts['sanity_pct'] : 15.0;
		$value   = isset( $reading['value'] ) ? $reading['value'] : null;

		if ( null === $value || ! is_numeric( $value ) ) {
			return self::fail( 'no_value', $pending );
		}
		if ( (float) $value <= 0 ) {
			return self::fail( 'not_positive', $pending );
		}
		if ( true === ( isset( $reading['is_stale'] ) ? $reading['is_stale'] : null ) ) {
			return self::fail( 'stale_flag', $pending );
		}
		if ( ( ! isset( $opts['check_age'] ) || $opts['check_age'] ) && ! empty( $reading['updated_at'] ) && ( $now - (int) $reading['updated_at'] ) > $max_age ) {
			return self::fail( 'too_old', $pending );
		}

		if ( $pct > 0 && null !== $last && is_numeric( $last ) && (float) $last > 0 ) {
			$diff = abs( (float) $value - (float) $last ) / (float) $last * 100;
			if ( $diff > $pct ) {
				$confirmed = is_array( $pending ) && ! empty( $pending['value'] )
					&& abs( (float) $value - (float) $pending['value'] ) / (float) $pending['value'] * 100 <= 2.0;
				if ( ! $confirmed ) {
					return array(
						'ok'      => false,
						'reason'  => 'sanity',
						'pending' => array(
							'value' => $value,
							'count' => 1,
							'time'  => $now,
						),
					);
				}
			}
		}

		return array(
			'ok'      => true,
			'reason'  => '',
			'pending' => null,
		);
	}

	/**
	 * Failure helper.
	 *
	 * @param string                   $reason  Reason.
	 * @param array<string,mixed>|null $pending Pending outlier (kept).
	 * @return array{ok:bool,reason:string,pending:array<string,mixed>|null}
	 */
	private static function fail( $reason, $pending ) {
		return array(
			'ok'      => false,
			'reason'  => $reason,
			'pending' => $pending,
		);
	}

	/**
	 * Translated reason text.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function describe( $reason ) {
		switch ( $reason ) {
			case 'no_value':
				return __( 'No numeric value was found at the mapped path.', 'sar-zar' );
			case 'not_positive':
				return __( 'The value is zero or negative.', 'sar-zar' );
			case 'stale_flag':
				return __( 'The source marked the price as stale.', 'sar-zar' );
			case 'too_old':
				return __( 'The price is older than the allowed maximum age.', 'sar-zar' );
			case 'sanity':
				return __( 'The price jumped more than the allowed percentage; waiting for a second confirmation.', 'sar-zar' );
			case 'not_found':
				return __( 'The mapped path was not found in the response.', 'sar-zar' );
			case 'not_numeric':
				return __( 'The value at the mapped path is not a number.', 'sar-zar' );
			case 'missing_path':
			case 'invalid_path':
				return __( 'The value path is missing or invalid.', 'sar-zar' );
			case 'disabled':
				return __( 'The connection is disabled.', 'sar-zar' );
			case 'missing_connection':
				return __( 'The connection does not exist.', 'sar-zar' );
		}
		return (string) $reason;
	}
}
