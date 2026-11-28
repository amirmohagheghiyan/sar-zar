<?php
/**
 * Tiny JSON path engine.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves paths such as `quotes[symbol=geram18].toman.price`, `data[0].sell`
 * or `items["key.with.dots"]` against decoded JSON arrays.
 */
class Sar_Json_Path {

	/**
	 * Parses a path into segments.
	 *
	 * Segment shapes: array('key', name), array('index', int), array('filter', field, value).
	 *
	 * @param string $path Path.
	 * @return array<int,array<int,mixed>>|null Null on syntax error.
	 */
	public static function parse( $path ) {
		$path = trim( (string) $path );
		if ( '' === $path ) {
			return null;
		}
		if ( '$' === $path[0] ) {
			$path = ltrim( substr( $path, 1 ), '.' );
		}

		$segments = array();
		$length   = strlen( $path );
		$i        = 0;
		$buffer   = '';

		while ( $i < $length ) {
			$char = $path[ $i ];
			if ( '.' === $char ) {
				if ( '' !== $buffer ) {
					$segments[] = array( 'key', $buffer );
					$buffer     = '';
				}
				++$i;
				continue;
			}
			if ( '[' === $char ) {
				if ( '' !== $buffer ) {
					$segments[] = array( 'key', $buffer );
					$buffer     = '';
				}
				$close = self::find_close( $path, $i + 1 );
				if ( null === $close ) {
					return null;
				}
				$inner = trim( substr( $path, $i + 1, $close - $i - 1 ) );
				$seg   = self::parse_bracket( $inner );
				if ( null === $seg ) {
					return null;
				}
				$segments[] = $seg;
				$i          = $close + 1;
				continue;
			}
			if ( ']' === $char ) {
				return null;
			}
			$buffer .= $char;
			++$i;
		}
		if ( '' !== $buffer ) {
			$segments[] = array( 'key', $buffer );
		}
		return empty( $segments ) ? null : $segments;
	}

	/**
	 * Finds the closing bracket, honouring quotes.
	 *
	 * @param string $path  Path.
	 * @param int    $start Start offset (after "[").
	 * @return int|null
	 */
	private static function find_close( $path, $start ) {
		$quote  = '';
		$length = strlen( $path );
		for ( $j = $start; $j < $length; $j++ ) {
			$c = $path[ $j ];
			if ( '' !== $quote ) {
				if ( $c === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$quote = $c;
			} elseif ( ']' === $c ) {
				return $j;
			}
		}
		return null;
	}

	/**
	 * Parses the content of a bracket.
	 *
	 * @param string $inner Bracket content.
	 * @return array<int,mixed>|null
	 */
	private static function parse_bracket( $inner ) {
		if ( '' === $inner ) {
			return null;
		}
		if ( preg_match( '/^-?\d+$/', $inner ) ) {
			return array( 'index', (int) $inner );
		}
		$unquoted = self::unquote( $inner );
		if ( null !== $unquoted ) {
			return array( 'key', $unquoted );
		}
		$eq = strpos( $inner, '=' );
		if ( false !== $eq ) {
			$field = trim( substr( $inner, 0, $eq ) );
			$value = trim( substr( $inner, $eq + 1 ) );
			if ( '' !== $field && '=' === substr( $field, -1 ) ) {
				$field = rtrim( $field, '=' );
			}
			if ( '' !== $value && '=' === $value[0] ) {
				$value = ltrim( substr( $value, 1 ) );
			}
			$q = self::unquote( $value );
			if ( '' === $field ) {
				return null;
			}
			return array( 'filter', $field, null === $q ? $value : $q );
		}
		return array( 'key', $inner );
	}

	/**
	 * Removes matching quotes.
	 *
	 * @param string $text Text.
	 * @return string|null Null when not quoted.
	 */
	private static function unquote( $text ) {
		$len = strlen( $text );
		if ( $len >= 2 && ( '"' === $text[0] || "'" === $text[0] ) && $text[ $len - 1 ] === $text[0] ) {
			return substr( $text, 1, -1 );
		}
		return null;
	}

	/**
	 * Resolves a path.
	 *
	 * @param mixed  $data  Decoded JSON.
	 * @param string $path  Path.
	 * @param bool   $found Set to whether the path exists.
	 * @return mixed
	 */
	public static function get( $data, $path, &$found = null ) {
		$found    = false;
		$segments = self::parse( $path );
		if ( null === $segments ) {
			return null;
		}
		$current = $data;
		foreach ( $segments as $segment ) {
			if ( ! is_array( $current ) ) {
				return null;
			}
			switch ( $segment[0] ) {
				case 'key':
					if ( ! array_key_exists( $segment[1], $current ) ) {
						return null;
					}
					$current = $current[ $segment[1] ];
					break;
				case 'index':
					$list  = array_values( $current );
					$index = $segment[1] < 0 ? count( $list ) + $segment[1] : $segment[1];
					if ( ! array_key_exists( $index, $list ) ) {
						return null;
					}
					$current = $list[ $index ];
					break;
				case 'filter':
					$match = null;
					foreach ( $current as $item ) {
						if ( ! is_array( $item ) ) {
							continue;
						}
						$candidate = self::get( $item, $segment[1], $has );
						if ( $has && self::loose_equals( $candidate, $segment[2] ) ) {
							$match = $item;
							break;
						}
					}
					if ( null === $match ) {
						return null;
					}
					$current = $match;
					break;
			}
		}
		$found = true;
		return $current;
	}

	/**
	 * Returns the container that holds the final segment (for unit hints).
	 *
	 * @param mixed  $data Decoded JSON.
	 * @param string $path Path.
	 * @return mixed
	 */
	public static function get_parent( $data, $path ) {
		$segments = self::parse( $path );
		if ( null === $segments || count( $segments ) < 2 ) {
			return is_array( $data ) ? $data : null;
		}
		array_pop( $segments );
		return self::get( $data, self::build( $segments ) );
	}

	/**
	 * Builds a path string from segments.
	 *
	 * @param array<int,array<int,mixed>> $segments Segments.
	 * @return string
	 */
	public static function build( array $segments ) {
		$out = '';
		foreach ( $segments as $segment ) {
			if ( 'index' === $segment[0] ) {
				$out .= '[' . (int) $segment[1] . ']';
			} elseif ( 'filter' === $segment[0] ) {
				$out .= '[' . $segment[1] . '=' . $segment[2] . ']';
			} elseif ( preg_match( '/^[^.\[\]"\']+$/', (string) $segment[1] ) ) {
				$out .= ( '' === $out ? '' : '.' ) . $segment[1];
			} else {
				$out .= '["' . str_replace( '"', '', (string) $segment[1] ) . '"]';
			}
		}
		return $out;
	}

	/**
	 * Case-insensitive scalar comparison.
	 *
	 * @param mixed  $a Value from data.
	 * @param string $b Value from path.
	 * @return bool
	 */
	private static function loose_equals( $a, $b ) {
		if ( is_bool( $a ) ) {
			$a = $a ? 'true' : 'false';
		}
		if ( ! is_scalar( $a ) ) {
			return false;
		}
		return strtolower( (string) $a ) === strtolower( (string) $b );
	}

	/**
	 * Whether a path is syntactically valid.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_valid( $path ) {
		return null !== self::parse( $path );
	}
}
