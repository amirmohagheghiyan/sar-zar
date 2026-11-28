<?php
/**
 * Uninstall: removes data only when "remove data on uninstall" is enabled.
 *
 * @package SarZar
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$sar_zar_settings = get_option( 'sar_zar_settings', array() );
if ( ! is_array( $sar_zar_settings ) || empty( $sar_zar_settings['remove_data'] ) ) {
	return;
}

foreach ( array( 'sar_zar_settings', 'sar_zar_connections', 'sar_zar_connection_status', 'sar_zar_feeds', 'sar_zar_values', 'sar_zar_log', 'sar_zar_active', 'sar_zar_db_version', 'sar_zar_last_tick', 'sar_zar_wc', 'sar_zar_wc_recalc', 'sar_zar_wc_last_rate', 'sar_zar_fetch_lock' ) as $sar_zar_option ) {
	delete_option( $sar_zar_option );
}

global $wpdb;
// Transients: sessions, tool caches, back-off timers.
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_sar\\_zar\\_%' OR option_name LIKE '\\_transient\\_timeout\\_sar\\_zar\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sar_zar_history' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall cleanup.
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_sar\\_zar\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup.
$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key = 'sar_zar_profit'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup.

foreach ( array( 'sar_zar_tick', 'sar_zar_daily', 'sar_zar_ondemand' ) as $sar_zar_hook ) {
	wp_clear_scheduled_hook( $sar_zar_hook );
}
