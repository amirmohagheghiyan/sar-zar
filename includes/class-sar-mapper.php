<?php
/**
 * Maps tool output to feed values.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Extracts value/high/low/change/... from decoded tool data using JSON paths,
 * converts units to Toman and applies the multiplier.
 */
class Sar_Mapper {

	const FIELDS = array( 'value', 'high', 'low', 'change', 'change_percent', 'updated_at', 'is_stale' );

	/**
	 * Extracts a feed reading.
	 *
	 * @param mixed               $data    Decoded tool data.
	 * @param array<string,mixed> $mapping Keys: paths (array field => path), unit (toman|rial|auto|none), multiplier (float).
	 * @return array{value:float|int|null,high:float|int|null,low:float|int|null,change:float|int|null,change_percent:float|null,updated_at:int|null,is_stale:bool|null,unit:string,error:string}
	 */
	public static function extract( $data, array $mapping ) {
		$paths      = isset( $mapping['paths'] ) && is_array( $mapping['paths'] ) ? $mapping['paths'] : array();
		$unit       = isset( $mapping['unit'] ) ? (string) $mapping['unit'] : 'auto';
		$multiplier = isset( $mapping['multiplier'] ) && is_numeric( $mapping['multiplier'] ) && (float) $mapping['multiplier'] > 0 ? (float) $mapping['multiplier'] : 1.0;

		$out = array(
			'value'          => null,
			'high'           => null,
			'low'            => null,
			'change'         => null,
			'change_percent' => null,
			'updated_at'     => null,
			'is_stale'       => null,
			'unit'           => $unit,
			'error'          => '',
		);

		$value_path = isset( $paths['value'] ) ? trim( (string) $paths['value'] ) : '';
		if ( '' === $value_path ) {
			$out['error'] = 'missing_path';
			return $out;
		}
		if ( ! Sar_Json_Path::is_valid( $value_path ) ) {
			$out['error'] = 'invalid_path';
			return $out;
		}

		$raw = Sar_Json_Path::get( $data, $value_path, $found );
		if ( ! $found ) {
			$out['error'] = 'not_found';
			return $out;
		}
		$number = self::to_number( $raw );
		if ( null === $number ) {
			$out['error'] = 'not_numeric';
			return $out;
		}

		if ( 'auto' === $unit ) {
			$unit = self::detect_unit( $data, $value_path );
		}
		$out['unit'] = $unit;

		$out['value'] = self::convert( $number, $unit, $multiplier );
		foreach ( array( 'high', 'low', 'change' ) as $field ) {
			$n = self::read_number( $data, $paths, $field );
			if ( null !== $n ) {
				$out[ $field ] = self::convert( $n, $unit, $multiplier );
			}
		}
		$pct = self::read_number( $data, $paths, 'change_percent' );
		if ( null !== $pct ) {
			$out['change_percent'] = round( $pct, 4 );
		}

		if ( ! empty( $paths['updated_at'] ) ) {
			$out['updated_at'] = self::to_timestamp( Sar_Json_Path::get( $data, (string) $paths['updated_at'] ) );
		}
		if ( ! empty( $paths['is_stale'] ) ) {
			$stale = Sar_Json_Path::get( $data, (string) $paths['is_stale'], $has_stale );
			if ( $has_stale ) {
				$out['is_stale'] = self::to_bool( $stale );
			}
		}

		return $out;
	}

	/**
	 * Reads an optional numeric field.
	 *
	 * @param mixed                $data  Data.
	 * @param array<string,string> $paths Paths.
	 * @param string               $field Field.
	 * @return float|null
	 */
	private static function read_number( $data, array $paths, $field ) {
		if ( empty( $paths[ $field ] ) ) {
			return null;
		}
		return self::to_number( Sar_Json_Path::get( $data, (string) $paths[ $field ] ) );
	}

	/**
	 * Guesses the unit from response hints.
	 *
	 * @param mixed  $data Data.
	 * @param string $path Value path.
	 * @return string toman|rial
	 */
	public static function detect_unit( $data, $path ) {
		$segments = Sar_Json_Path::parse( $path );
		if ( is_array( $segments ) ) {
			foreach ( $segments as $segment ) {
				if ( 'key' === $segment[0] ) {
					$name = strtolower( (string) $segment[1] );
					if ( 'toman' === $name || 'irt' === $name ) {
						return 'toman';
					}
					if ( 'rial' === $name || 'irr' === $name ) {
						return 'rial';
					}
				}
			}
		}
		$parent = Sar_Json_Path::get_parent( $data, $path );
		if ( is_array( $parent ) ) {
			foreach ( array( 'unit', 'currency', 'unit_code' ) as $key ) {
				if ( isset( $parent[ $key ] ) && is_string( $parent[ $key ] ) ) {
					$hint = strtolower( trim( $parent[ $key ] ) );
					if ( in_array( $hint, array( 'irr', 'rial', 'rials', 'ریال' ), true ) ) {
						return 'rial';
					}
					if ( in_array( $hint, array( 'irt', 'toman', 'tomans', 'تومان' ), true ) ) {
						return 'toman';
					}
				}
			}
		}
		return 'toman';
	}

	/**
	 * Converts a number to the internal unit.
	 *
	 * @param float  $number     Number.
	 * @param string $unit       toman|rial|none.
	 * @param float  $multiplier Multiplier.
	 * @return float|int
	 */
	public static function convert( $number, $unit, $multiplier ) {
		$value = (float) $number * (float) $multiplier;
		if ( 'none' === $unit ) {
			return round( $value, 4 );
		}
		if ( 'rial' === $unit ) {
			$value = $value / 10;
		}
		return (int) round( $value );
	}

	/**
	 * Parses numbers from JSON values, including "1,234", "۱٬۲۳۴" and "12.5".
	 *
	 * @param mixed $raw Raw value.
	 * @return float|null
	 */
	public static function to_number( $raw ) {
		if ( is_int( $raw ) || is_float( $raw ) ) {
			return is_finite( (float) $raw ) ? (float) $raw : null;
		}
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$text = trim( Sar_Format::to_latin_digits( $raw ) );
		$text = str_replace( array( ',', '٬', '،', ' ', "\xC2\xA0", '_' ), '', $text );
		$text = str_replace( '٫', '.', $text );
		if ( '' === $text || ! is_numeric( $text ) ) {
			return null;
		}
		return (float) $text;
	}

	/**
	 * Parses timestamps (ISO 8601, epoch seconds or milliseconds).
	 *
	 * @param mixed $raw Raw value.
	 * @return int|null
	 */
	public static function to_timestamp( $raw ) {
		if ( is_int( $raw ) || is_float( $raw ) || ( is_string( $raw ) && preg_match( '/^\d{9,14}$/', $raw ) ) ) {
			$n = (float) $raw;
			if ( $n > 1e12 ) {
				$n = $n / 1000;
			}
			return $n > 0 ? (int) $n : null;
		}
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return null;
		}
		try {
			$date = new DateTimeImmutable( trim( $raw ), new DateTimeZone( 'UTC' ) );
			return $date->getTimestamp();
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Parses booleans.
	 *
	 * @param mixed $raw Raw value.
	 * @return bool
	 */
	public static function to_bool( $raw ) {
		if ( is_string( $raw ) ) {
			return in_array( strtolower( trim( $raw ) ), array( '1', 'true', 'yes', 'stale' ), true );
		}
		return (bool) $raw;
	}
}
