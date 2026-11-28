<?php
/**
 * Jalali (Solar Hijri) calendar conversion in pure PHP.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gregorian <-> Jalali conversion and formatting. No external library.
 */
class Sar_Jalali {

	/**
	 * Converts a Gregorian date to Jalali.
	 *
	 * @param int $gy Year.
	 * @param int $gm Month (1-12).
	 * @param int $gd Day.
	 * @return int[] array( jy, jm, jd )
	 */
	public static function from_gregorian( $gy, $gm, $gd ) {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy    = (int) $gy;
		$gm    = (int) $gm;
		$gd    = (int) $gd;
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + intdiv( $gy2 + 3, 4 ) - intdiv( $gy2 + 99, 100 ) + intdiv( $gy2 + 399, 400 ) + $gd + $g_d_m[ $gm - 1 ];
		$jy    = -1595 + ( 33 * intdiv( $days, 12053 ) );
		$days %= 12053;
		$jy   += 4 * intdiv( $days, 1461 );
		$days %= 1461;
		if ( $days > 365 ) {
			$jy += intdiv( $days - 1, 365 );
			--$days;
			$days %= 365;
		}
		if ( $days < 186 ) {
			$jm = 1 + intdiv( $days, 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + intdiv( $days - 186, 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}
		return array( $jy, $jm, $jd );
	}

	/**
	 * Converts a Jalali date to Gregorian.
	 *
	 * @param int $jy Year.
	 * @param int $jm Month (1-12).
	 * @param int $jd Day.
	 * @return int[] array( gy, gm, gd )
	 */
	public static function to_gregorian( $jy, $jm, $jd ) {
		$jy   = (int) $jy + 1595;
		$jm   = (int) $jm;
		$jd   = (int) $jd;
		$days = -355668 + ( 365 * $jy ) + ( intdiv( $jy, 33 ) * 8 ) + intdiv( ( $jy % 33 ) + 3, 4 ) + $jd + ( ( $jm < 7 ) ? ( $jm - 1 ) * 31 : ( ( $jm - 7 ) * 30 ) + 186 );
		$gy   = 400 * intdiv( $days, 146097 );
		$days = $days % 146097;
		if ( $days > 36524 ) {
			--$days;
			$gy  += 100 * intdiv( $days, 36524 );
			$days = $days % 36524;
			if ( $days >= 365 ) {
				++$days;
			}
		}
		$gy  += 4 * intdiv( $days, 1461 );
		$days = $days % 1461;
		if ( $days > 365 ) {
			$gy += intdiv( $days - 1, 365 );
			--$days;
			$days %= 365;
		}
		$gd    = $days + 1;
		$leap  = ( 0 === $gy % 4 && 0 !== $gy % 100 ) || ( 0 === $gy % 400 );
		$month = array( 0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 );
		$gm    = 0;
		while ( $gm < 13 && $gd > $month[ $gm ] ) {
			$gd -= $month[ $gm ];
			++$gm;
		}
		return array( $gy, $gm, $gd );
	}

	/**
	 * Translated Jalali month names.
	 *
	 * @return string[] 1-indexed.
	 */
	public static function month_names() {
		return array(
			1  => _x( 'Farvardin', 'Jalali month', 'sar-zar' ),
			2  => _x( 'Ordibehesht', 'Jalali month', 'sar-zar' ),
			3  => _x( 'Khordad', 'Jalali month', 'sar-zar' ),
			4  => _x( 'Tir', 'Jalali month', 'sar-zar' ),
			5  => _x( 'Mordad', 'Jalali month', 'sar-zar' ),
			6  => _x( 'Shahrivar', 'Jalali month', 'sar-zar' ),
			7  => _x( 'Mehr', 'Jalali month', 'sar-zar' ),
			8  => _x( 'Aban', 'Jalali month', 'sar-zar' ),
			9  => _x( 'Azar', 'Jalali month', 'sar-zar' ),
			10 => _x( 'Dey', 'Jalali month', 'sar-zar' ),
			11 => _x( 'Bahman', 'Jalali month', 'sar-zar' ),
			12 => _x( 'Esfand', 'Jalali month', 'sar-zar' ),
		);
	}

	/**
	 * Formats a timestamp in the Jalali calendar.
	 *
	 * Supported tokens: Y y m n d j F H G i s.
	 *
	 * @param string       $format   Format.
	 * @param int          $ts       Unix timestamp.
	 * @param DateTimeZone $timezone Timezone.
	 * @return string
	 */
	public static function format( $format, $ts, DateTimeZone $timezone ) {
		$date                 = ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $timezone );
		list( $jy, $jm, $jd ) = self::from_gregorian( (int) $date->format( 'Y' ), (int) $date->format( 'n' ), (int) $date->format( 'j' ) );

		$out    = '';
		$length = strlen( $format );
		for ( $i = 0; $i < $length; $i++ ) {
			$c = $format[ $i ];
			switch ( $c ) {
				case 'Y':
					$out .= $jy;
					break;
				case 'y':
					$out .= substr( (string) $jy, -2 );
					break;
				case 'm':
					$out .= str_pad( (string) $jm, 2, '0', STR_PAD_LEFT );
					break;
				case 'n':
					$out .= $jm;
					break;
				case 'd':
					$out .= str_pad( (string) $jd, 2, '0', STR_PAD_LEFT );
					break;
				case 'j':
					$out .= $jd;
					break;
				case 'F':
					$names = self::month_names();
					$out  .= $names[ $jm ];
					break;
				case 'H':
				case 'G':
				case 'i':
				case 's':
					$out .= $date->format( $c );
					break;
				case '\\':
					++$i;
					$out .= $i < $length ? $format[ $i ] : '';
					break;
				default:
					$out .= $c;
			}
		}
		return $out;
	}
}
