<?php
/**
 * Price feeds repository.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for price feeds. A feed has an ordered list of sources (MCP tool + mapping, or manual value).
 */
class Sar_Feeds {

	const OPTION       = 'sar_zar_feeds';
	const MIN_INTERVAL = 30;

	/**
	 * Request cache.
	 *
	 * @var array<string,array<string,mixed>>|null
	 */
	private $cache;

	/**
	 * Translated labels of the default feeds.
	 *
	 * @return array<string,string>
	 */
	public static function default_labels() {
		return array(
			'gold18'     => __( '18k gold (per gram)', 'sar-zar' ),
			'gold24'     => __( '24k gold (per gram)', 'sar-zar' ),
			'mesghal'    => __( 'Gold mesghal', 'sar-zar' ),
			'coin_emami' => __( 'Emami coin', 'sar-zar' ),
			'coin_bahar' => __( 'Bahar Azadi coin', 'sar-zar' ),
			'usd'        => __( 'US dollar', 'sar-zar' ),
		);
	}

	/**
	 * Default feeds: Cafe Bazaar TGJU as primary source, Arzbin as fallback.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function defaults() {
		$map   = array(
			'gold18'     => array( 'geram18', 'GOLD_GRAM', 1 ),
			'gold24'     => array( 'geram24', 'GOLD_GRAM', 24 / 18 ),
			'mesghal'    => array( 'mesghal', 'GOLD_MISGHAL', 1 ),
			'coin_emami' => array( 'sekee', 'EMAMI', 1 ),
			'coin_bahar' => array( 'sekeb', 'AZADI', 1 ),
			'usd'        => array( 'price_dollar_rl', 'USD', 1 ),
		);
		$feeds = array();
		foreach ( $map as $key => $row ) {
			list( $symbol, $arzbin_code, $multiplier ) = $row;
			$fallback_tool                             = 'usd' === $key ? 'get_latest_fiat_rates' : 'get_latest_gold_rates';
			$fallback_arg                              = 'usd' === $key ? 'codes' : 'types';

			$feeds[ $key ] = self::normalize(
				array(
					'key'      => $key,
					'label'    => '',
					'interval' => 60,
					'sources'  => array(
						array(
							'type'       => 'mcp',
							'connection' => 'cafebazaar',
							'tool'       => 'get_quotes',
							'args'       => array( 'symbols' => array( $symbol ) ),
							'batch_arg'  => 'symbols',
							'paths'      => array(
								'value'          => 'quotes[symbol=' . $symbol . '].toman.price',
								'high'           => 'quotes[symbol=' . $symbol . '].toman.high',
								'low'            => 'quotes[symbol=' . $symbol . '].toman.low',
								'change'         => 'quotes[symbol=' . $symbol . '].toman.change',
								'change_percent' => 'quotes[symbol=' . $symbol . '].change_percent',
								'updated_at'     => 'quotes[symbol=' . $symbol . '].updated_at',
								'is_stale'       => 'quotes[symbol=' . $symbol . '].is_stale',
							),
							'unit'       => 'toman',
							'multiplier' => 1,
						),
						array(
							'type'       => 'mcp',
							'connection' => 'arzbin',
							'tool'       => $fallback_tool,
							'args'       => array( $fallback_arg => array( $arzbin_code ) ),
							'batch_arg'  => $fallback_arg,
							'paths'      => array(
								'value' => 'data[code=' . $arzbin_code . '].sell',
							),
							'unit'       => 'toman',
							'multiplier' => $multiplier,
						),
					),
				)
			);
		}
		return $feeds;
	}

	/**
	 * Fills missing keys of a feed.
	 *
	 * @param array<string,mixed> $feed Feed.
	 * @return array<string,mixed>
	 */
	public static function normalize( array $feed ) {
		$feed    = array_merge(
			array(
				'key'             => '',
				'label'           => '',
				'enabled'         => 1,
				'interval'        => 60,
				'decimals'        => 0,
				'kind'            => 'currency',
				'manual_override' => 0,
				'manual_value'    => '',
				'manual_time'     => 0,
				'sources'         => array(),
			),
			$feed
		);
		$sources = array();
		foreach ( (array) $feed['sources'] as $source ) {
			if ( is_array( $source ) ) {
				$sources[] = self::normalize_source( $source );
			}
		}
		$feed['sources'] = $sources;
		return $feed;
	}

	/**
	 * Fills missing keys of a source.
	 *
	 * @param array<string,mixed> $source Source.
	 * @return array<string,mixed>
	 */
	public static function normalize_source( array $source ) {
		$source          = array_merge(
			array(
				'type'       => 'mcp',
				'enabled'    => 1,
				'connection' => '',
				'tool'       => '',
				'args'       => array(),
				'batch_arg'  => '',
				'paths'      => array(),
				'unit'       => 'auto',
				'multiplier' => 1,
				'value'      => '',
				'time'       => 0,
			),
			$source
		);
		$source['paths'] = array_merge( array_fill_keys( Sar_Mapper::FIELDS, '' ), (array) $source['paths'] );
		$source['args']  = is_array( $source['args'] ) ? $source['args'] : array();
		return $source;
	}

	/**
	 * All feeds keyed by feed key.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, null );
			$stored      = is_array( $stored ) ? $stored : array();
			$this->cache = array();
			foreach ( $stored as $key => $feed ) {
				if ( is_array( $feed ) ) {
					$feed['key']                  = (string) $key;
					$this->cache[ (string) $key ] = self::normalize( $feed );
				}
			}
		}
		return $this->cache;
	}

	/**
	 * Enabled feeds.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function enabled() {
		return array_filter(
			$this->all(),
			static function ( $feed ) {
				return ! empty( $feed['enabled'] );
			}
		);
	}

	/**
	 * One feed.
	 *
	 * @param string $key Key.
	 * @return array<string,mixed>|null
	 */
	public function get( $key ) {
		$all = $this->all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Display label of a feed.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public function label( $key ) {
		$feed = $this->get( $key );
		if ( $feed && '' !== (string) $feed['label'] ) {
			return (string) $feed['label'];
		}
		$defaults = self::default_labels();
		return isset( $defaults[ $key ] ) ? $defaults[ $key ] : (string) $key;
	}

	/**
	 * Replaces all feeds.
	 *
	 * @param array<string,array<string,mixed>> $feeds Feeds.
	 * @return void
	 */
	public function replace_all( array $feeds ) {
		$clean = array();
		foreach ( $feeds as $key => $feed ) {
			$feed['key'] = sanitize_key( (string) $key );
			$sanitized   = self::sanitize( $feed );
			if ( ! is_wp_error( $sanitized ) ) {
				$clean[ $sanitized['key'] ] = $sanitized;
			}
		}
		update_option( self::OPTION, $clean, false );
		$this->cache = null;
		do_action( 'sar_zar/feeds_saved' );
	}

	/**
	 * Creates or updates one feed.
	 *
	 * @param array<string,mixed> $raw         Raw (unslashed) feed data.
	 * @param string              $original_key Previous key when renaming.
	 * @return string|WP_Error Feed key.
	 */
	public function save( array $raw, $original_key = '' ) {
		$feed = self::sanitize( $raw );
		if ( is_wp_error( $feed ) ) {
			return $feed;
		}
		$all = $this->all();
		if ( '' !== $original_key && $original_key !== $feed['key'] ) {
			if ( isset( $all[ $feed['key'] ] ) ) {
				return new WP_Error( 'sar_zar_invalid', __( 'A feed with this key already exists.', 'sar-zar' ) );
			}
			unset( $all[ $original_key ] );
		}
		$all[ $feed['key'] ] = $feed;
		update_option( self::OPTION, $all, false );
		$this->cache = null;
		do_action( 'sar_zar/feeds_saved' );
		return $feed['key'];
	}

	/**
	 * Deletes a feed.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	public function delete( $key ) {
		$all = $this->all();
		unset( $all[ $key ] );
		update_option( self::OPTION, $all, false );
		$this->cache = null;
		do_action( 'sar_zar/feeds_saved' );
	}

	/**
	 * Sanitizes a feed.
	 *
	 * @param array<string,mixed> $raw Raw (unslashed) data.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function sanitize( array $raw ) {
		$key = isset( $raw['key'] ) ? sanitize_key( (string) $raw['key'] ) : '';
		if ( '' === $key ) {
			return new WP_Error( 'sar_zar_invalid', __( 'The feed key may only contain lowercase letters, numbers, dashes and underscores.', 'sar-zar' ) );
		}
		$interval = self::parse_interval( $raw );

		$feed = array(
			'key'             => $key,
			'label'           => isset( $raw['label'] ) ? sanitize_text_field( (string) $raw['label'] ) : '',
			'enabled'         => empty( $raw['enabled'] ) ? 0 : 1,
			'interval'        => $interval,
			'decimals'        => Sar_Settings::int_range( $raw, 'decimals', 0, 6, 0 ),
			'kind'            => isset( $raw['kind'] ) && 'number' === $raw['kind'] ? 'number' : 'currency',
			'manual_override' => empty( $raw['manual_override'] ) ? 0 : 1,
			'manual_value'    => self::clean_number( isset( $raw['manual_value'] ) ? $raw['manual_value'] : '' ),
			'manual_time'     => isset( $raw['manual_time'] ) ? absint( $raw['manual_time'] ) : 0,
			'sources'         => array(),
		);
		if ( $feed['manual_override'] && '' !== $feed['manual_value'] && empty( $feed['manual_time'] ) ) {
			$feed['manual_time'] = time();
		}

		$sources = isset( $raw['sources'] ) && is_array( $raw['sources'] ) ? $raw['sources'] : array();
		foreach ( $sources as $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			$clean = self::sanitize_source( $source );
			if ( null !== $clean ) {
				$feed['sources'][] = $clean;
			}
		}
		return $feed;
	}

	/**
	 * Reads an interval given in seconds or minutes.
	 *
	 * @param array<string,mixed> $raw Raw.
	 * @return int Seconds (>= 30).
	 */
	public static function parse_interval( array $raw ) {
		$value = isset( $raw['interval'] ) ? (float) Sar_Format::to_latin_digits( (string) $raw['interval'] ) : 60;
		$unit  = isset( $raw['interval_unit'] ) && 'minutes' === $raw['interval_unit'] ? 60 : 1;
		$secs  = (int) round( $value * $unit );
		return max( self::MIN_INTERVAL, min( DAY_IN_SECONDS, $secs ) );
	}

	/**
	 * Sanitizes a source.
	 *
	 * @param array<string,mixed> $raw Raw source.
	 * @return array<string,mixed>|null
	 */
	public static function sanitize_source( array $raw ) {
		$type = isset( $raw['type'] ) && 'manual' === $raw['type'] ? 'manual' : 'mcp';
		if ( 'manual' === $type ) {
			$value = self::clean_number( isset( $raw['value'] ) ? $raw['value'] : '' );
			if ( '' === $value ) {
				return null;
			}
			return self::normalize_source(
				array(
					'type'    => 'manual',
					'enabled' => empty( $raw['enabled'] ) ? 0 : 1,
					'value'   => $value,
					'time'    => ! empty( $raw['time'] ) ? absint( $raw['time'] ) : time(),
					'unit'    => 'toman',
				)
			);
		}

		$connection = isset( $raw['connection'] ) ? sanitize_key( (string) $raw['connection'] ) : '';
		$tool       = isset( $raw['tool'] ) ? substr( preg_replace( '/[^A-Za-z0-9_.\-\/:]/', '', (string) $raw['tool'] ), 0, 128 ) : '';
		if ( '' === $connection || '' === $tool ) {
			return null;
		}

		$args = array();
		if ( isset( $raw['args'] ) ) {
			if ( is_array( $raw['args'] ) ) {
				$args = $raw['args'];
			} else {
				$decoded = json_decode( (string) $raw['args'], true );
				$args    = is_array( $decoded ) ? $decoded : array();
			}
		}
		$args = self::sanitize_args( $args );

		$paths     = array();
		$raw_paths = isset( $raw['paths'] ) && is_array( $raw['paths'] ) ? $raw['paths'] : array();
		foreach ( Sar_Mapper::FIELDS as $field ) {
			$path            = isset( $raw_paths[ $field ] ) ? trim( sanitize_text_field( (string) $raw_paths[ $field ] ) ) : '';
			$paths[ $field ] = ( '' === $path || Sar_Json_Path::is_valid( $path ) ) ? $path : '';
		}

		$unit = isset( $raw['unit'] ) ? sanitize_key( (string) $raw['unit'] ) : 'auto';
		$unit = in_array( $unit, array( 'toman', 'rial', 'auto', 'none' ), true ) ? $unit : 'auto';

		$multiplier = isset( $raw['multiplier'] ) ? self::parse_multiplier( (string) $raw['multiplier'] ) : 1.0;

		return self::normalize_source(
			array(
				'type'       => 'mcp',
				'enabled'    => empty( $raw['enabled'] ) ? 0 : 1,
				'connection' => $connection,
				'tool'       => $tool,
				'args'       => $args,
				'batch_arg'  => isset( $raw['batch_arg'] ) ? sanitize_key( (string) $raw['batch_arg'] ) : '',
				'paths'      => $paths,
				'unit'       => $unit,
				'multiplier' => $multiplier,
			)
		);
	}

	/**
	 * Parses a multiplier such as "1.5", "1/4.608" or "24/18".
	 *
	 * @param string $text Text.
	 * @return float
	 */
	public static function parse_multiplier( $text ) {
		$text = trim( str_replace( array( '×', 'x', 'X', ' ' ), '', Sar_Format::to_latin_digits( $text ) ) );
		if ( preg_match( '#^(\d+(?:\.\d+)?)/(\d+(?:\.\d+)?)$#', $text, $m ) && (float) $m[2] > 0 ) {
			return (float) $m[1] / (float) $m[2];
		}
		return is_numeric( $text ) && (float) $text > 0 ? (float) $text : 1.0;
	}

	/**
	 * Recursively sanitizes tool arguments (scalars and arrays only).
	 *
	 * @param array<mixed> $args Args.
	 * @param int          $depth Depth.
	 * @return array<mixed>
	 */
	public static function sanitize_args( array $args, $depth = 0 ) {
		$out = array();
		if ( $depth > 5 ) {
			return $out;
		}
		foreach ( $args as $k => $v ) {
			$k = is_int( $k ) ? $k : substr( preg_replace( '/[^A-Za-z0-9_\-.]/', '', (string) $k ), 0, 64 );
			if ( '' === $k ) {
				continue;
			}
			if ( is_array( $v ) ) {
				$out[ $k ] = self::sanitize_args( $v, $depth + 1 );
			} elseif ( is_bool( $v ) || is_int( $v ) || is_float( $v ) || null === $v ) {
				$out[ $k ] = $v;
			} else {
				$out[ $k ] = sanitize_text_field( (string) $v );
			}
		}
		return $out;
	}

	/**
	 * Normalizes a typed number ("۲۶٬۰۰۰٬۰۰۰" → "26000000").
	 *
	 * @param mixed $raw Raw.
	 * @return string Empty when invalid.
	 */
	public static function clean_number( $raw ) {
		$number = Sar_Mapper::to_number( is_scalar( $raw ) ? (string) $raw : '' );
		if ( null === $number || $number <= 0 ) {
			return '';
		}
		return (string) ( floor( $number ) === $number ? (int) $number : $number );
	}

	/**
	 * Smallest feed interval (drives the cron schedule).
	 *
	 * @return int
	 */
	public function min_interval() {
		$min = 0;
		foreach ( $this->enabled() as $feed ) {
			if ( ! empty( $feed['manual_override'] ) ) {
				continue;
			}
			$min = 0 === $min ? (int) $feed['interval'] : min( $min, (int) $feed['interval'] );
		}
		return 0 === $min ? 300 : max( self::MIN_INTERVAL, $min );
	}

	/**
	 * Export representation.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function export() {
		return $this->all();
	}
}
