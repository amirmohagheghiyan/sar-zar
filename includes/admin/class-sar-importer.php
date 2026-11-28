<?php
/**
 * Settings export / import.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * JSON export/import of connections, feeds and settings (never includes secrets).
 */
class Sar_Importer {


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
}
