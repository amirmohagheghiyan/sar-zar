<?php
/**
 * Number and date formatting.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Formats prices (Persian/Latin digits, separators, Toman/Rial) and dates (Jalali/Gregorian).
 */
class Sar_Format {

	const PERSIAN_DIGITS = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
	const ARABIC_DIGITS  = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
	const LATIN_DIGITS   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

	/**
	 * Converts Latin digits to Persian digits (and "." to "٫" inside numbers).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function to_persian_digits( $text ) {
		return str_replace( self::LATIN_DIGITS, self::PERSIAN_DIGITS, (string) $text );
	}

	/**
	 * Converts digits to Persian when the resolved digit style is Persian.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function to_persian_digits_if( $text ) {
		return 'fa' === self::resolve_digits() ? self::to_persian_digits( $text ) : (string) $text;
	}

	/**
	 * Converts Persian and Arabic-Indic digits to Latin digits.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function to_latin_digits( $text ) {
		$text = str_replace( self::PERSIAN_DIGITS, self::LATIN_DIGITS, (string) $text );
		return str_replace( self::ARABIC_DIGITS, self::LATIN_DIGITS, $text );
	}

	/**
	 * Resolves the digit style.
	 *
	 * @param string $digits fa|en|auto|''.
	 * @return string fa|en
	 */
	public static function resolve_digits( $digits = '' ) {
		$digits = (string) $digits;
		if ( '' === $digits || 'auto' === $digits ) {
			$digits = (string) Sar_Settings::get( 'digits' );
		}
		if ( 'fa' === $digits || 'en' === $digits ) {
			return $digits;
		}
		return Sar_Settings::is_persian_locale() ? 'fa' : 'en';
	}

	/**
	 * Resolves the thousands separator.
	 *
	 * @param string $digits    fa|en.
	 * @param string $separator Separator setting.
	 * @return string
	 */
	public static function resolve_separator( $digits, $separator = '' ) {
		$separator = '' === (string) $separator ? (string) Sar_Settings::get( 'separator' ) : (string) $separator;
		switch ( $separator ) {
			case 'comma':
				return ',';
			case 'arabic':
				return '٬';
			case 'dot':
				return '.';
			case 'space':
				return "\xE2\x80\xAF";
			case 'none':
				return '';
		}
		return 'fa' === $digits ? '٬' : ',';
	}

	/**
	 * Resolves the calendar.
	 *
	 * @param string $calendar jalali|gregorian|auto|''.
	 * @return string jalali|gregorian
	 */
	public static function resolve_calendar( $calendar = '' ) {
		$calendar = (string) $calendar;
		if ( '' === $calendar || 'auto' === $calendar ) {
			$calendar = (string) Sar_Settings::get( 'calendar' );
		}
		if ( 'jalali' === $calendar || 'gregorian' === $calendar ) {
			return $calendar;
		}
		return Sar_Settings::is_persian_locale() ? 'jalali' : 'gregorian';
	}

	/**
	 * Converts a Toman amount to the display unit.
	 *
	 * @param float|int $toman Amount in Toman.
	 * @param string    $unit  toman|rial|none.
	 * @return float|int
	 */
	public static function convert_unit( $toman, $unit ) {
		return 'rial' === $unit ? $toman * 10 : $toman;
	}

	/**
	 * Formats a number.
	 *
	 * @param float|int|null      $value Number.
	 * @param array<string,mixed> $args  decimals, digits (fa|en|auto), separator, signed (bool).
	 * @return string
	 */
	public static function number( $value, array $args = array() ) {
		if ( null === $value || ! is_numeric( $value ) ) {
			return '';
		}
		$args = array_merge(
			array(
				'decimals'  => 0,
				'digits'    => '',
				'separator' => '',
				'signed'    => false,
			),
			$args
		);

		$digits   = self::resolve_digits( (string) $args['digits'] );
		$sep      = self::resolve_separator( $digits, (string) $args['separator'] );
		$decimals = max( 0, min( 6, (int) $args['decimals'] ) );
		$decimal  = 'fa' === $digits ? '٫' : '.';
		if ( '.' === $sep && '.' === $decimal ) {
			$decimal = ',';
		}

		$number = (float) $value;
		$sign   = '';
		if ( $number < 0 ) {
			$sign   = '-';
			$number = abs( $number );
		} elseif ( $args['signed'] && $number > 0 ) {
			$sign = '+';
		}
		$text = number_format( $number, $decimals, '.', '' );
		$int  = $text;
		$frac = '';
		if ( false !== strpos( $text, '.' ) ) {
			list( $int, $frac ) = explode( '.', $text );
		}
		$int = (string) preg_replace( '/\B(?=(\d{3})+(?!\d))/', "\x01", $int );
		$out = $sign . $int . ( '' !== $frac ? "\x02" . $frac : '' );
		if ( 'fa' === $digits ) {
			$out = self::to_persian_digits( $out );
		}
		$out = str_replace( array( "\x01", "\x02" ), array( $sep, $decimal ), $out );

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters a formatted number.
			 *
			 * @param string $out   Formatted number.
			 * @param mixed  $value Raw number.
			 * @param array  $args  Formatting arguments.
			 */
			$out = (string) apply_filters( 'sar_zar/format_number', $out, $value, $args );
		}
		return $out;
	}

	/**
	 * Formats a price in Toman for display, optionally with unit label.
	 *
	 * @param float|int|null      $toman Price in Toman.
	 * @param array<string,mixed> $args  unit (toman|rial|none), decimals, digits, separator, label (bool).
	 * @return string
	 */
	public static function price( $toman, array $args = array() ) {
		$unit  = isset( $args['unit'] ) && '' !== $args['unit'] ? (string) $args['unit'] : (string) Sar_Settings::get( 'unit' );
		$text  = self::number( null === $toman ? null : self::convert_unit( $toman, $unit ), $args );
		$label = ! empty( $args['label'] ) ? self::unit_label( $unit ) : '';
		return '' === $label || '' === $text ? $text : $text . ' ' . $label;
	}

	/**
	 * Translated unit label.
	 *
	 * @param string $unit toman|rial.
	 * @return string
	 */
	public static function unit_label( $unit ) {
		if ( 'rial' === $unit ) {
			return __( 'Rial', 'sar-zar' );
		}
		if ( 'toman' === $unit ) {
			return __( 'Toman', 'sar-zar' );
		}
		return '';
	}

	/**
	 * Formats a percentage.
	 *
	 * @param float|null $value  Percent.
	 * @param string     $digits Digits.
	 * @param int        $decimals Decimals.
	 * @return string
	 */
	public static function percent( $value, $digits = '', $decimals = 2 ) {
		if ( null === $value || ! is_numeric( $value ) ) {
			return '';
		}
		$text = self::number(
			$value,
			array(
				'decimals' => $decimals,
				'digits'   => $digits,
				'signed'   => true,
			)
		);
		return $text . ( 'fa' === self::resolve_digits( $digits ) ? '٪' : '%' );
	}

	/**
	 * Site timezone.
	 *
	 * @return DateTimeZone
	 */
	public static function timezone() {
		if ( function_exists( 'wp_timezone' ) ) {
			return wp_timezone();
		}
		return new DateTimeZone( 'UTC' );
	}

	/**
	 * Formats a timestamp.
	 *
	 * @param int|null $ts       Unix timestamp.
	 * @param string   $format   relative|time|date|datetime.
	 * @param string   $calendar jalali|gregorian|auto.
	 * @param string   $digits   fa|en|auto.
	 * @return string
	 */
	public static function date( $ts, $format = 'datetime', $calendar = '', $digits = '' ) {
		if ( empty( $ts ) ) {
			return '';
		}
		$ts     = (int) $ts;
		$digits = self::resolve_digits( $digits );
		if ( 'relative' === $format ) {
			$out = self::relative( $ts );
		} else {
			$pattern  = 'time' === $format ? 'H:i' : ( 'date' === $format ? 'Y/m/d' : 'Y/m/d H:i' );
			$calendar = self::resolve_calendar( $calendar );
			if ( 'jalali' === $calendar ) {
				$out = Sar_Jalali::format( $pattern, $ts, self::timezone() );
			} else {
				$out = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( self::timezone() )->format( $pattern );
			}
		}
		return 'fa' === $digits ? self::to_persian_digits( $out ) : self::to_latin_digits( $out );
	}

	/**
	 * Relative time ("3 minutes ago").
	 *
	 * @param int      $ts  Timestamp.
	 * @param int|null $now Now (tests).
	 * @return string
	 */
	public static function relative( $ts, $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$diff = max( 0, $now - (int) $ts );
		if ( $diff < 45 ) {
			return __( 'just now', 'sar-zar' );
		}
		if ( $diff < HOUR_IN_SECONDS ) {
			$n = max( 1, (int) round( $diff / MINUTE_IN_SECONDS ) );
			/* translators: %d: number of minutes. */
			return sprintf( _n( '%d minute ago', '%d minutes ago', $n, 'sar-zar' ), $n );
		}
		if ( $diff < DAY_IN_SECONDS ) {
			$n = max( 1, (int) round( $diff / HOUR_IN_SECONDS ) );
			/* translators: %d: number of hours. */
			return sprintf( _n( '%d hour ago', '%d hours ago', $n, 'sar-zar' ), $n );
		}
		$n = max( 1, (int) round( $diff / DAY_IN_SECONDS ) );
		/* translators: %d: number of days. */
		return sprintf( _n( '%d day ago', '%d days ago', $n, 'sar-zar' ), $n );
	}

	/**
	 * Formats a duration in seconds ("90 s", "5 min").
	 *
	 * @param int $seconds Seconds.
	 * @return string
	 */
	public static function duration( $seconds ) {
		$seconds = (int) $seconds;
		if ( $seconds < 120 ) {
			/* translators: %d: number of seconds. */
			$out = sprintf( _n( '%d second', '%d seconds', $seconds, 'sar-zar' ), $seconds );
		} elseif ( $seconds < 2 * HOUR_IN_SECONDS ) {
			$n = (int) round( $seconds / MINUTE_IN_SECONDS );
			/* translators: %d: number of minutes. */
			$out = sprintf( _n( '%d minute', '%d minutes', $n, 'sar-zar' ), $n );
		} else {
			$n = (int) round( $seconds / HOUR_IN_SECONDS );
			/* translators: %d: number of hours. */
			$out = sprintf( _n( '%d hour', '%d hours', $n, 'sar-zar' ), $n );
		}
		return 'fa' === self::resolve_digits() ? self::to_persian_digits( $out ) : $out;
	}
}
