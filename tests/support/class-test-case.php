<?php
/**
 * Base test case with WordPress function stubs.
 *
 * @package SarZar
 */

use Brain\Monkey;
use Brain\Monkey\Functions;

/**
 * Sets up Brain Monkey and an in-memory options/transients store.
 */
abstract class Sar_Test_Case extends PHPUnit\Framework\TestCase {

	/**
	 * In-memory options.
	 *
	 * @var array<string,mixed>
	 */
	public static $options = array();

	/**
	 * In-memory transients.
	 *
	 * @var array<string,mixed>
	 */
	public static $transients = array();

	/**
	 * Locale returned by determine_locale().
	 *
	 * @var string
	 */
	public static $locale = 'en_US';

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		self::$options    = array();
		self::$transients = array();
		self::$locale     = 'en_US';
		Sar_Settings::flush_cache();
		Sar_Wc_Settings::flush_cache();

		Functions\stubTranslationFunctions();
		Functions\stubEscapeFunctions();
		Functions\stubs(
			array(
				'wp_json_encode'      => static function ( $data, $flags = 0 ) {
					return json_encode( $data, $flags );
				},
				'wp_rand'             => static function ( $min = 0, $max = 0 ) {
					return wp_rand_stub( $min, $max );
				},
				'sanitize_key'        => static function ( $key ) {
					return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
				},
				'sanitize_text_field' => static function ( $text ) {
					return trim( preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_tags_stub( (string) $text ) ) );
				},
				'sanitize_textarea_field' => static function ( $text ) {
					return trim( wp_strip_tags_stub( (string) $text ) );
				},
				'sanitize_title'      => static function ( $text ) {
					return strtolower( preg_replace( '/[^A-Za-z0-9\-]+/', '-', (string) $text ) );
				},
				'sanitize_html_class' => static function ( $c ) {
					return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $c );
				},
				'absint'              => static function ( $n ) {
					return abs( (int) $n );
				},
				'esc_url_raw'         => static function ( $url ) {
					return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '';
				},
				'wp_http_validate_url' => static function ( $url ) {
					return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : false;
				},
				'wp_unslash'          => static function ( $v ) {
					return $v;
				},
				'is_wp_error'         => static function ( $v ) {
					return $v instanceof WP_Error;
				},
				'determine_locale'    => static function () {
					return self::$locale;
				},
				'get_locale'          => static function () {
					return self::$locale;
				},
				'wp_timezone'         => static function () {
					return new DateTimeZone( 'Asia/Tehran' );
				},
				'wp_salt'             => static function () {
					return 'unit-test-salt-unit-test-salt-unit-test-salt';
				},
				'get_option'          => static function ( $name, $default_value = false ) {
					return array_key_exists( $name, self::$options ) ? self::$options[ $name ] : $default_value;
				},
				'update_option'       => static function ( $name, $value ) {
					self::$options[ $name ] = $value;
					return true;
				},
				'add_option'          => static function ( $name, $value = '' ) {
					if ( array_key_exists( $name, self::$options ) ) {
						return false;
					}
					self::$options[ $name ] = $value;
					return true;
				},
				'delete_option'       => static function ( $name ) {
					unset( self::$options[ $name ] );
					return true;
				},
				'get_transient'       => static function ( $name ) {
					return array_key_exists( $name, self::$transients ) ? self::$transients[ $name ] : false;
				},
				'set_transient'       => static function ( $name, $value ) {
					self::$transients[ $name ] = $value;
					return true;
				},
				'delete_transient'    => static function ( $name ) {
					unset( self::$transients[ $name ] );
					return true;
				},
				'wp_cache_delete'     => '__return_true',
				'wp_list_pluck'       => static function ( $list, $field ) {
					return array_map(
						static function ( $item ) use ( $field ) {
							return is_array( $item ) ? $item[ $field ] : $item->$field;
						},
						$list
					);
				},
				'add_action'          => '__return_true',
				'wp_unique_id'        => static function ( $prefix = '' ) {
					static $n = 0;
					return $prefix . ( ++$n );
				},
			)
		);
	}

	/**
	 * Tear down.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}
}

/**
 * Deterministic wp_rand replacement.
 *
 * @param int $min Min.
 * @param int $max Max.
 * @return int
 */
function wp_rand_stub( $min, $max ) {
	return (int) $min;
}

/**
 * strip_tags replacement.
 *
 * @param string $text Text.
 * @return string
 */
function wp_strip_tags_stub( $text ) {
	return preg_replace( '/<[^>]*>/', '', $text );
}

if ( ! function_exists( '__return_true' ) ) {
	/**
	 * Always true.
	 *
	 * @return bool
	 */
	function __return_true() {
		return true;
	}
}
