<?php
/**
 * Activation, deactivation and schema.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates the history table and default data.
 */
class Sar_Installer {

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_table();
		self::seed();
		update_option( 'sar_zar_db_version', SAR_ZAR_DB_VERSION, false );
		set_transient( 'sar_zar_activated', 1, MINUTE_IN_SECONDS * 5 );
	}

	/**
	 * Deactivation hook.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Sar_Cron::clear();
		wp_clear_scheduled_hook( 'sar_zar_wc_recalc_deferred' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'sar_zar_wc_recalc_batch', array(), 'sar-zar' );
		}
	}

	/**
	 * Upgrades the schema when needed.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$from = (string) get_option( 'sar_zar_db_version', '' );
		if ( SAR_ZAR_DB_VERSION !== $from ) {
			self::create_table();
			self::seed();
			if ( '' !== $from && version_compare( $from, '2', '<' ) ) {
				self::migrate_to_2();
			}
			update_option( 'sar_zar_db_version', SAR_ZAR_DB_VERSION, false );
		}
	}

	/**
	 * 1.1.0: the old 0.2 % recalculation threshold (the previous default) becomes 0.5 %.
	 *
	 * @return void
	 */
	private static function migrate_to_2() {
		$wc = get_option( Sar_Wc_Settings::OPTION, null );
		if ( is_array( $wc ) && isset( $wc['threshold_pct'] ) && abs( (float) $wc['threshold_pct'] - 0.2 ) < 0.0001 ) {
			$wc['threshold_pct'] = 0.5;
			update_option( Sar_Wc_Settings::OPTION, $wc, false );
		}
	}

	/**
	 * Creates or updates the history table.
	 *
	 * @return void
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = Sar_Store::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			feed_key varchar(64) NOT NULL,
			value_toman double NOT NULL,
			high double NULL,
			low double NULL,
			change_pct double NULL,
			source_connection varchar(64) NOT NULL DEFAULT '',
			fetched_at datetime NOT NULL,
			updated_at datetime NULL,
			PRIMARY KEY  (id),
			KEY feed_time (feed_key, fetched_at)
		) {$charset};";
		dbDelta( $sql );
	}

	/**
	 * Adds default connections and feeds on first activation.
	 *
	 * @return void
	 */
	public static function seed() {
		if ( false === get_option( Sar_Connections::OPTION, false ) ) {
			$presets = Sar_Connections::presets();
			$conns   = array();
			foreach ( array( 'cafebazaar', 'arzbin' ) as $key ) {
				$conns[ $key ] = array(
					'id'        => $key,
					'name'      => $presets[ $key ]['name'],
					'preset'    => $key,
					'url'       => $presets[ $key ]['url'],
					'auth_type' => $presets[ $key ]['auth_type'],
					'secret'    => '',
					'timeout'   => $presets[ $key ]['timeout'],
					'enabled'   => 1,
				);
			}
			update_option( Sar_Connections::OPTION, $conns, false );
		}
		if ( false === get_option( Sar_Feeds::OPTION, false ) ) {
			update_option( Sar_Feeds::OPTION, Sar_Feeds::defaults(), false );
		}
		if ( false === get_option( Sar_Settings::OPTION, false ) ) {
			update_option( Sar_Settings::OPTION, Sar_Settings::defaults(), true );
		}
		if ( false === get_option( 'sar_zar_active', false ) ) {
			// Nothing is fetched until the admin turns fetching on (no remote calls without consent).
			add_option( 'sar_zar_active', 0, '', false );
		}
	}
}
