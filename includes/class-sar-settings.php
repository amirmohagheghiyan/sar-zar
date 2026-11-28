<?php
/**
 * General settings.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the `sar_zar_settings` option.
 */
class Sar_Settings {

	const OPTION = 'sar_zar_settings';

	/**
	 * Request cache.
	 *
	 * @var array<string,mixed>|null
	 */
	private static $cache;

	/**
	 * Defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'digits'             => 'auto',
			'separator'          => 'auto',
			'calendar'           => 'auto',
			'unit'               => 'toman',
			'live_updates'       => 1,
			'loader'             => 1,
			'highlight'          => 1,
			'live_source'        => 'static',
			'browser_interval'   => 0,
			'ondemand_refresh'   => 1,
			'max_age'            => 1800,
			'weekend_max_age'    => 259200,
			'weekend_days'       => array( 5 ),
			'holidays'           => '',
			'sanity_pct'         => 15,
			'stale_notice_after' => 3600,
			'retention_days'     => 30,
			'timeout'            => 8,
			'remove_data'        => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Saves settings (merged over current values).
	 *
	 * @param array<string,mixed> $values Raw values.
	 * @return void
	 */
	public static function update( array $values ) {
		$clean = self::sanitize( array_merge( self::all(), $values ) );
		update_option( self::OPTION, $clean, true );
		self::$cache = null;
	}

	/**
	 * Clears the request cache.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * Sanitizes a settings array.
	 *
	 * @param array<string,mixed> $raw Raw values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $raw ) {
		$d   = self::defaults();
		$out = array();

		$out['digits']           = self::choice( $raw, 'digits', array( 'auto', 'fa', 'en' ), $d['digits'] );
		$out['separator']        = self::choice( $raw, 'separator', array( 'auto', 'comma', 'arabic', 'dot', 'space', 'none' ), $d['separator'] );
		$out['calendar']         = self::choice( $raw, 'calendar', array( 'auto', 'jalali', 'gregorian' ), $d['calendar'] );
		$out['unit']             = self::choice( $raw, 'unit', array( 'toman', 'rial' ), $d['unit'] );
		$out['live_source']      = self::choice( $raw, 'live_source', array( 'static', 'rest' ), $d['live_source'] );
		$browser                 = self::int_range( $raw, 'browser_interval', 0, DAY_IN_SECONDS, 0 );
		$out['browser_interval'] = 0 === $browser ? 0 : max( Sar_Feeds::MIN_INTERVAL, $browser );

		foreach ( array( 'live_updates', 'loader', 'highlight', 'ondemand_refresh', 'remove_data' ) as $flag ) {
			$out[ $flag ] = empty( $raw[ $flag ] ) ? 0 : 1;
		}

		$out['max_age']            = self::int_range( $raw, 'max_age', 60, 30 * DAY_IN_SECONDS, $d['max_age'] );
		$out['weekend_max_age']    = self::int_range( $raw, 'weekend_max_age', 60, 30 * DAY_IN_SECONDS, $d['weekend_max_age'] );
		$out['sanity_pct']         = self::int_range( $raw, 'sanity_pct', 0, 100, $d['sanity_pct'] );
		$out['stale_notice_after'] = self::int_range( $raw, 'stale_notice_after', 60, 30 * DAY_IN_SECONDS, $d['stale_notice_after'] );
		$out['retention_days']     = self::int_range( $raw, 'retention_days', 1, 3650, $d['retention_days'] );
		$out['timeout']            = self::int_range( $raw, 'timeout', 2, 60, $d['timeout'] );

		$days = isset( $raw['weekend_days'] ) ? (array) $raw['weekend_days'] : array();
		$days = array_values( array_unique( array_filter( array_map( 'intval', $days ), array( __CLASS__, 'is_weekday' ) ) ) );
		sort( $days );
		$out['weekend_days'] = $days;

		$lines = array();
		$text  = isset( $raw['holidays'] ) ? (string) $raw['holidays'] : '';
		foreach ( preg_split( '/[\r\n,]+/', $text ) as $line ) {
			$line = trim( Sar_Format::to_latin_digits( sanitize_text_field( $line ) ) );
			if ( preg_match( '#^\d{4}[-/]\d{1,2}[-/]\d{1,2}$#', $line ) ) {
				$lines[] = $line;
			}
		}
		$out['holidays'] = implode( "\n", array_unique( $lines ) );

		return $out;
	}

	/**
	 * Weekday filter callback.
	 *
	 * @param int $day Day number.
	 * @return bool
	 */
	public static function is_weekday( $day ) {
		return $day >= 0 && $day <= 6;
	}

	/**
	 * Picks an allowed value.
	 *
	 * @param array<string,mixed> $raw     Raw.
	 * @param string              $key     Key.
	 * @param string[]            $allowed Allowed values.
	 * @param string              $default_value Default.
	 * @return string
	 */
	public static function choice( array $raw, $key, array $allowed, $default_value ) {
		$value = isset( $raw[ $key ] ) ? sanitize_key( (string) $raw[ $key ] ) : '';
		return in_array( $value, $allowed, true ) ? $value : $default_value;
	}

	/**
	 * Clamps an integer.
	 *
	 * @param array<string,mixed> $raw     Raw.
	 * @param string              $key     Key.
	 * @param int                 $min     Min.
	 * @param int                 $max     Max.
	 * @param int                 $default_value Default.
	 * @return int
	 */
	public static function int_range( array $raw, $key, $min, $max, $default_value ) {
		if ( ! isset( $raw[ $key ] ) || ! is_numeric( Sar_Format::to_latin_digits( (string) $raw[ $key ] ) ) ) {
			return (int) $default_value;
		}
		$value = (int) Sar_Format::to_latin_digits( (string) $raw[ $key ] );
		return max( $min, min( $max, $value ) );
	}

	/**
	 * Whether the site uses a Persian locale.
	 *
	 * @return bool
	 */
	public static function is_persian_locale() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return 0 === strpos( (string) $locale, 'fa' );
	}
}
