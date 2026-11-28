<?php
/**
 * Cron scheduling.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the custom schedule and the recurring fetch/prune events.
 */
class Sar_Cron {

	const TICK     = 'sar_zar_tick';
	const DAILY    = 'sar_zar_daily';
	const ONDEMAND = 'sar_zar_ondemand';
	const SCHEDULE = 'sar_zar_interval';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- interval is admin-defined, minimum 30 seconds.
		add_action( self::TICK, array( $this, 'tick' ) );
		add_action( self::ONDEMAND, array( $this, 'tick' ) );
		add_action( self::DAILY, array( $this, 'daily' ) );
		add_action( 'sar_zar/feeds_saved', array( $this, 'reschedule' ) );
		add_action( 'init', array( $this, 'ensure_scheduled' ), 20 );
	}

	/**
	 * Tick interval in seconds.
	 *
	 * @return int
	 */
	public static function interval() {
		$interval = Sar_Plugin::instance()->feeds()->min_interval();
		return max( Sar_Feeds::MIN_INTERVAL, (int) $interval );
	}

	/**
	 * Adds the custom schedule.
	 *
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public function schedules( $schedules ) {
		$interval                    = self::interval();
		$schedules[ self::SCHEDULE ] = array(
			'interval' => $interval,
			/* translators: %d: number of seconds. */
			'display'  => sprintf( __( 'Sar-Zar: every %d seconds', 'sar-zar' ), $interval ),
		);
		return $schedules;
	}

	/**
	 * Makes sure the events exist (and match the current interval).
	 *
	 * @return void
	 */
	public function ensure_scheduled() {
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
		if ( ! Sar_Fetcher::is_active() ) {
			if ( wp_next_scheduled( self::TICK ) ) {
				wp_clear_scheduled_hook( self::TICK );
			}
			return;
		}
		$event = function_exists( 'wp_get_scheduled_event' ) ? wp_get_scheduled_event( self::TICK ) : false;
		if ( ! $event ) {
			wp_schedule_event( time() + 5, self::SCHEDULE, self::TICK );
		} elseif ( isset( $event->interval ) && self::interval() !== (int) $event->interval ) {
			$this->reschedule();
		}
	}

	/**
	 * Re-creates the tick event after feed changes.
	 *
	 * @return void
	 */
	public function reschedule() {
		wp_clear_scheduled_hook( self::TICK );
		if ( Sar_Fetcher::is_active() ) {
			wp_schedule_event( time() + 5, self::SCHEDULE, self::TICK );
		}
	}

	/**
	 * Fetch due feeds.
	 *
	 * @return void
	 */
	public function tick() {
		delete_transient( 'sar_zar_ondemand_queued' );
		update_option( 'sar_zar_last_tick', time(), false );
		Sar_Plugin::instance()->fetcher()->run_due();
	}

	/**
	 * Daily maintenance.
	 *
	 * @return void
	 */
	public function daily() {
		$plugin = Sar_Plugin::instance();
		$plugin->store()->prune_history( (int) Sar_Settings::get( 'retention_days' ) );
		$plugin->store()->prune_states( array_keys( $plugin->feeds()->all() ) );
	}

	/**
	 * Removes all events.
	 *
	 * @return void
	 */
	public static function clear() {
		wp_clear_scheduled_hook( self::TICK );
		wp_clear_scheduled_hook( self::DAILY );
		wp_clear_scheduled_hook( self::ONDEMAND );
	}
}
