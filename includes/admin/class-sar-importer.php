<?php
/**
 * Export / import and migration from the Navasan plugin.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * JSON export/import (never includes secrets) and a best-effort importer for
 * the `one_navasan_settings` option of the "Navasan-API plugin for WordPress".
 */
class Sar_Importer {

	const NAVASAN_OPTION = 'one_navasan_settings';

	/**
	 * Builds an export array.
	 *
	 * @param Sar_Plugin $plugin Plugin.
	 * @return array<string,mixed>
	 */
	public static function export( Sar_Plugin $plugin ) {
		return array(
			'plugin'      => 'sar-zar',
			'version'     => SAR_ZAR_VERSION,
			'exported'    => gmdate( 'c' ),
			'settings'    => Sar_Settings::all(),
			'woocommerce' => Sar_Wc_Settings::all(),
			'connections' => $plugin->connections()->export(),
			'feeds'       => $plugin->feeds()->export(),
		);
	}

	/**
	 * Imports an export array.
	 *
	 * @param Sar_Plugin          $plugin Plugin.
	 * @param array<string,mixed> $data   Data.
	 * @return bool
	 */
	public static function import( Sar_Plugin $plugin, array $data ) {
		if ( ! isset( $data['plugin'] ) || 'sar-zar' !== $data['plugin'] ) {
			return false;
		}
		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			Sar_Settings::update( $data['settings'] );
		}
		if ( isset( $data['woocommerce'] ) && is_array( $data['woocommerce'] ) ) {
			Sar_Wc_Settings::update( $data['woocommerce'] );
		}
		if ( isset( $data['connections'] ) && is_array( $data['connections'] ) ) {
			$plugin->connections()->import( $data['connections'] );
		}
		if ( isset( $data['feeds'] ) && is_array( $data['feeds'] ) ) {
			$plugin->feeds()->replace_all( $data['feeds'] );
		}
		return true;
	}

	/**
	 * Flattens a nested array to "a.b.c" => scalar.
	 *
	 * @param array<mixed> $data   Data.
	 * @param string       $prefix Prefix.
	 * @return array<string,scalar>
	 */
	private static function flatten( array $data, $prefix = '' ) {
		$out = array();
		foreach ( $data as $key => $value ) {
			$name = '' === $prefix ? (string) $key : $prefix . '.' . $key;
			if ( is_array( $value ) ) {
				$out = array_merge( $out, self::flatten( $value, $name ) );
			} elseif ( is_scalar( $value ) ) {
				$out[ strtolower( $name ) ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Maps Navasan keys to Sar-Zar WooCommerce settings by name patterns.
	 *
	 * The exact schema of that plugin is not public, so keys are matched by
	 * meaning (round, wage/ojrat, tax/maliat, profit/sood, weight, karat/ayar).
	 *
	 * @return array<string,array{0:string,1:mixed}> Sar-Zar key => array( source key, value ).
	 */
	public static function navasan_map() {
		$raw = get_option( self::NAVASAN_OPTION, null );
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : maybe_unserialize( $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$flat     = self::flatten( $raw );
		$patterns = array(
			'rounding_step'   => '/round(ing)?(_|\.)?(step|value|amount|to)?$|rond/',
			'default_wage'    => '/(wage|ojrat|ojrat_percent|labor|making)/',
			'tax_pct'         => '/(tax|maliat|vat)/',
			'default_profit'  => '/(profit|sood|benefit)/',
			'weight_meta'     => '/weight.*(meta|key|field)/',
			'karat_attribute' => '/(karat|carat|ayar|eyar).*(attr|attribute|tax)/',
			'karat_meta'      => '/(karat|carat|ayar|eyar).*(meta|key|field)/',
			'default_karat'   => '/(karat|carat|ayar|eyar)(_|\.)?(default)?$/',
		);
		$found    = array();
		foreach ( $patterns as $target => $regex ) {
			foreach ( $flat as $key => $value ) {
				if ( '' === (string) $value || ! preg_match( $regex, $key ) ) {
					continue;
				}
				if ( in_array( $target, array( 'rounding_step', 'default_wage', 'tax_pct', 'default_profit', 'default_karat' ), true ) && ! is_numeric( Sar_Format::to_latin_digits( (string) $value ) ) ) {
					continue;
				}
				$found[ $target ] = array( $key, $value );
				break;
			}
		}
		return $found;
	}

	/**
	 * Human-readable preview of what would be imported.
	 *
	 * @return array<string,string>
	 */
	public static function navasan_preview() {
		$labels = array(
			'rounding_step'   => __( 'Rounding step', 'sar-zar' ),
			'default_wage'    => __( 'Default wage %', 'sar-zar' ),
			'tax_pct'         => __( 'Tax %', 'sar-zar' ),
			'default_profit'  => __( 'Default profit %', 'sar-zar' ),
			'weight_meta'     => __( 'Weight meta key', 'sar-zar' ),
			'karat_attribute' => __( 'Karat attribute', 'sar-zar' ),
			'karat_meta'      => __( 'Karat meta key', 'sar-zar' ),
			'default_karat'   => __( 'Default karat', 'sar-zar' ),
		);
		$out    = array();
		foreach ( self::navasan_map() as $target => $row ) {
			$out[ $labels[ $target ] ] = (string) $row[1] . ' (' . $row[0] . ')';
		}
		return $out;
	}

	/**
	 * Imports the matched Navasan settings into the WooCommerce settings.
	 *
	 * @return int Number of imported values.
	 */
	public static function import_navasan() {
		$map = self::navasan_map();
		if ( empty( $map ) ) {
			return 0;
		}
		$values = array();
		foreach ( $map as $target => $row ) {
			$values[ $target ] = $row[1];
		}
		if ( isset( $values['default_wage'] ) ) {
			$values['wage_enabled'] = 1;
		}
		if ( isset( $values['default_profit'] ) ) {
			$values['profit_enabled'] = 1;
		}
		if ( isset( $values['tax_pct'] ) ) {
			$values['tax_enabled'] = 1;
		}
		if ( isset( $values['weight_meta'] ) ) {
			$values['weight_source'] = 'meta';
		}
		if ( isset( $values['karat_attribute'] ) ) {
			$values['karat_source'] = 'attribute';
		} elseif ( isset( $values['karat_meta'] ) ) {
			$values['karat_source'] = 'meta';
		}
		$current = Sar_Wc_Settings::all();
		Sar_Wc_Settings::update( array_merge( $current, $values ) );
		return count( $map );
	}
}
