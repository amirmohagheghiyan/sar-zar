<?php
/**
 * Public template functions.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'sar_zar_get_reading' ) ) {
	/**
	 * Full reading of a feed (value in Toman), or null when no value exists yet.
	 *
	 * @param string $feed Feed key, e.g. "gold18".
	 * @return array<string,mixed>|null
	 */
	function sar_zar_get_reading( $feed ) {
		return Sar_Plugin::instance()->store()->reading( sanitize_key( (string) $feed ) );
	}
}

if ( ! function_exists( 'sar_zar_get_price' ) ) {
	/**
	 * Raw number of a feed field.
	 *
	 * @param string $feed  Feed key, e.g. "gold18".
	 * @param string $field value|high|low|change|change_percent|updated.
	 * @param string $unit  toman|rial (ignored for change_percent and updated).
	 * @return float|int|null Number, timestamp for "updated", or null when unavailable.
	 */
	function sar_zar_get_price( $feed, $field = 'value', $unit = 'toman' ) {
		$reading = sar_zar_get_reading( $feed );
		if ( null === $reading ) {
			return null;
		}
		if ( 'updated' === $field ) {
			return $reading['updated_ts'] ? (int) $reading['updated_ts'] : null;
		}
		if ( ! in_array( $field, array( 'value', 'high', 'low', 'change', 'change_percent' ), true ) || null === $reading[ $field ] ) {
			return null;
		}
		if ( 'change_percent' === $field ) {
			return (float) $reading[ $field ];
		}
		return Sar_Format::convert_unit( $reading[ $field ], 'rial' === $unit ? 'rial' : 'toman' );
	}
}

if ( ! function_exists( 'sar_zar_the_price' ) ) {
	/**
	 * Echoes a formatted feed field (escaped).
	 *
	 * @param string              $feed  Feed key.
	 * @param string              $field Field.
	 * @param string              $unit  toman|rial.
	 * @param array<string,mixed> $args  Extra shortcode-style attributes (digits, decimals, suffix …).
	 * @return void
	 */
	function sar_zar_the_price( $feed, $field = 'value', $unit = 'toman', array $args = array() ) {
		$args = array_merge(
			$args,
			array(
				'feed'  => $feed,
				'field' => $field,
				'unit'  => $unit,
				'live'  => isset( $args['live'] ) ? $args['live'] : '0',
			)
		);
		echo Sar_Render::price( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sar_Render escapes every part.
	}
}
