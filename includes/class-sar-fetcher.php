<?php
/**
 * Fetching engine.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fetches due feeds: batches tool calls, walks the fallback chain, validates
 * freshness and sanity, stores accepted values and fires hooks.
 */
class Sar_Fetcher {

	const LOCK_OPTION = 'sar_zar_fetch_lock';
	const LOCK_TTL    = 120;

	/**
	 * Feeds.
	 *
	 * @var Sar_Feeds
	 */
	private $feeds;

	/**
	 * Connections.
	 *
	 * @var Sar_Connections
	 */
	private $connections;

	/**
	 * Store.
	 *
	 * @var Sar_Store
	 */
	private $store;

	/**
	 * Constructor.
	 *
	 * @param Sar_Feeds       $feeds       Feeds.
	 * @param Sar_Connections $connections Connections.
	 * @param Sar_Store       $store       Store.
	 */
	public function __construct( Sar_Feeds $feeds, Sar_Connections $connections, Sar_Store $store ) {
		$this->feeds       = $feeds;
		$this->connections = $connections;
		$this->store       = $store;
	}

	/**
	 * Whether automatic fetching was switched on by the admin.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return (bool) get_option( 'sar_zar_active', false );
	}

	/**
	 * Cron entry point: fetch feeds that are due.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function run_due() {
		if ( ! self::is_active() ) {
			return array();
		}
		return $this->fetch( array(), false );
	}

	/**
	 * Fetches feeds.
	 *
	 * @param string[] $keys  Feed keys (empty = all enabled).
	 * @param bool     $force Ignore intervals.
	 * @return array<string,array<string,mixed>> Per feed: ok, source, value, errors. Key "_locked" when another fetch runs.
	 */
	public function fetch( array $keys = array(), $force = false ) {
		if ( ! $this->acquire_lock() ) {
			return array( '_locked' => array( 'ok' => false ) );
		}
		try {
			return $this->do_fetch( $keys, $force );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Fetch implementation.
	 *
	 * @param string[] $keys  Keys.
	 * @param bool     $force Force.
	 * @return array<string,array<string,mixed>>
	 */
	private function do_fetch( array $keys, $force ) {
		$settings = Sar_Settings::all();
		$now      = time();
		$max_age  = Sar_Validator::max_age( $settings, $now );
		$pct      = (float) $settings['sanity_pct'];
		$this->store->flush_cache();

		$todo = array();
		foreach ( $this->feeds->enabled() as $key => $feed ) {
			if ( ! empty( $keys ) && ! in_array( $key, $keys, true ) ) {
				continue;
			}
			$state = $this->store->state( $key );
			if ( ! $force && ( $now - (int) $state['checked_at'] ) < ( (int) $feed['interval'] - 5 ) ) {
				continue;
			}
			$todo[ $key ] = $feed;
		}

		$report   = array();
		$states   = array();
		$errors   = array();
		$accepted = array();

		// Manual overrides never hit the network.
		foreach ( $todo as $key => $feed ) {
			$states[ $key ] = $this->store->state( $key );
			$errors[ $key ] = array();
			if ( ! empty( $feed['manual_override'] ) && '' !== (string) $feed['manual_value'] ) {
				$reading = $this->manual_reading( $feed['manual_value'], (int) $feed['manual_time'] );
				$this->accept( $key, $states[ $key ], $reading, 'manual', -1, $now, $accepted );
				unset( $todo[ $key ] );
			}
		}

		$rounds = 0;
		foreach ( $todo as $feed ) {
			$rounds = max( $rounds, count( self::enabled_sources( $feed ) ) );
		}

		$call_cache = array();
		for ( $round = 0; $round < $rounds && ! empty( $todo ); $round++ ) {
			$groups = array();
			foreach ( $todo as $key => $feed ) {
				$sources = self::enabled_sources( $feed );
				if ( ! isset( $sources[ $round ] ) ) {
					continue;
				}
				$source = $sources[ $round ];
				if ( 'manual' === $source['type'] ) {
					$reading = $this->manual_reading( $source['value'], (int) $source['time'] );
					$this->accept( $key, $states[ $key ], $reading, 'manual', $round, $now, $accepted );
					unset( $todo[ $key ] );
					continue;
				}
				$conn = $this->connections->get( $source['connection'] );
				if ( null === $conn ) {
					$errors[ $key ][] = $this->error_line( $source, Sar_Validator::describe( 'missing_connection' ) );
					continue;
				}
				if ( empty( $conn['enabled'] ) ) {
					$errors[ $key ][] = $this->error_line( $source, Sar_Validator::describe( 'disabled' ) );
					continue;
				}
				$base      = $source['args'];
				$batch_arg = (string) $source['batch_arg'];
				if ( '' !== $batch_arg ) {
					unset( $base[ $batch_arg ] );
				}
				ksort( $base );
				$group_key = $source['connection'] . '|' . $source['tool'] . '|' . $batch_arg . '|' . wp_json_encode( $base );
				if ( ! isset( $groups[ $group_key ] ) ) {
					$groups[ $group_key ] = array(
						'connection' => $source['connection'],
						'tool'       => $source['tool'],
						'batch_arg'  => $batch_arg,
						'base'       => $base,
						'limit'      => max( 1, (int) $conn['batch_limit'] ),
						'members'    => array(),
					);
				}
				$groups[ $group_key ]['members'][ $key ] = $source;
			}

			foreach ( $groups as $group ) {
				foreach ( $this->plan_calls( $group ) as $call ) {
					$cache_key = $call['connection'] . '|' . $call['tool'] . '|' . wp_json_encode( $call['args'] );
					if ( ! isset( $call_cache[ $cache_key ] ) ) {
						try {
							$result                   = $this->connections->call( $call['connection'], $call['tool'], $call['args'] );
							$call_cache[ $cache_key ] = array(
								'data'  => $result['data'],
								'error' => '',
							);
						} catch ( Sar_Mcp_Exception $e ) {
							$call_cache[ $cache_key ] = array(
								'data'  => null,
								'error' => $this->connections->describe_error( $call['connection'], $e ),
							);
						}
					}
					$outcome = $call_cache[ $cache_key ];
					foreach ( $call['members'] as $key => $source ) {
						if ( '' !== $outcome['error'] ) {
							$errors[ $key ][] = $this->error_line( $source, $outcome['error'] );
							continue;
						}
						$reading = Sar_Mapper::extract( $outcome['data'], $source );
						if ( '' !== $reading['error'] ) {
							$errors[ $key ][] = $this->error_line( $source, Sar_Validator::describe( $reading['error'] ) );
							continue;
						}
						$state                     = $states[ $key ];
						$pending                   = is_array( $state['pending'] ) && isset( $state['pending']['time'] ) && ( $now - (int) $state['pending']['time'] ) < HOUR_IN_SECONDS ? $state['pending'] : null;
						$check                     = Sar_Validator::check(
							$reading,
							$state['value'],
							$pending,
							array(
								'now'        => $now,
								'max_age'    => $max_age,
								'sanity_pct' => 'number' === $todo[ $key ]['kind'] ? 0 : $pct,
							)
						);
						$states[ $key ]['pending'] = $check['pending'];
						if ( ! $check['ok'] ) {
							$errors[ $key ][] = $this->error_line( $source, Sar_Validator::describe( $check['reason'] ) );
							continue;
						}
						$this->accept( $key, $states[ $key ], $reading, (string) $source['connection'], $round, $now, $accepted );
						unset( $todo[ $key ] );
					}
				}
			}
		}

		// Feeds left in $todo failed on every source.
		foreach ( $todo as $key => $feed ) {
			$state               = $states[ $key ];
			$state['stale']      = null !== $state['value'];
			$state['checked_at'] = $now;
			$state['errors']     = array_slice( $errors[ $key ], 0, 5 );
			$state['fail_since'] = $state['fail_since'] ? (int) $state['fail_since'] : $now;
			if ( empty( $state['errors'] ) ) {
				$state['errors'] = array( __( 'No enabled source is configured for this feed.', 'sar-zar' ) );
			}
			$states[ $key ] = $state;
			$report[ $key ] = array(
				'ok'     => false,
				'source' => '',
				'value'  => $state['value'],
				'errors' => $state['errors'],
			);
		}

		foreach ( $accepted as $key => $info ) {
			$states[ $key ] = $info['state'];
			$report[ $key ] = array(
				'ok'     => true,
				'source' => $info['state']['source'],
				'value'  => $info['state']['value'],
				'errors' => $errors[ $key ],
			);
		}

		if ( ! empty( $states ) ) {
			$all = $this->store->all();
			foreach ( $states as $key => $state ) {
				$all[ $key ] = $state;
			}
			update_option( Sar_Store::OPTION, $all, true );
			$this->store->flush_cache();
		}

		foreach ( $accepted as $key => $info ) {
			$this->store->add_history( $key, $info['reading'], $info['state']['source'] );
			if ( (float) $info['old'] !== (float) $info['state']['value'] ) {
				/**
				 * Fires when a feed gets a new value.
				 *
				 * @param string         $key Feed key.
				 * @param float|int      $new New value (Toman).
				 * @param float|int|null $old Previous value.
				 */
				do_action( 'sar_zar/price_updated', $key, $info['state']['value'], $info['old'] );
			}
		}
		foreach ( $report as $key => $row ) {
			if ( ! $row['ok'] ) {
				/**
				 * Fires when every source of a feed failed.
				 *
				 * @param string   $key    Feed key.
				 * @param string[] $errors Error messages.
				 */
				do_action( 'sar_zar/fetch_failed', $key, $row['errors'] );
			}
		}

		/**
		 * Fires after every fetch run (also when nothing changed), e.g. to refresh the static snapshot.
		 *
		 * @param array $report Per-feed report.
		 */
		do_action( 'sar_zar/fetch_completed', $report );

		return $report;
	}

	/**
	 * Splits a group into calls, honouring the connection batch limit.
	 *
	 * @param array<string,mixed> $group Group.
	 * @return array<int,array<string,mixed>>
	 */
	private function plan_calls( array $group ) {
		$calls = array();
		if ( '' === $group['batch_arg'] ) {
			// Without a batch argument every distinct argument set is its own call.
			foreach ( $group['members'] as $key => $source ) {
				$args = $source['args'];
				$sig  = wp_json_encode( $args );
				if ( ! isset( $calls[ $sig ] ) ) {
					$calls[ $sig ] = array(
						'connection' => $group['connection'],
						'tool'       => $group['tool'],
						'args'       => $args,
						'members'    => array(),
					);
				}
				$calls[ $sig ]['members'][ $key ] = $source;
			}
			return array_values( $calls );
		}

		$values   = array();
		$owner    = array();
		$is_array = false;
		foreach ( $group['members'] as $key => $source ) {
			$raw = isset( $source['args'][ $group['batch_arg'] ] ) ? $source['args'][ $group['batch_arg'] ] : array();
			if ( is_array( $raw ) ) {
				$is_array = true;
			}
			foreach ( (array) $raw as $v ) {
				$v = is_scalar( $v ) ? (string) $v : '';
				if ( '' === $v ) {
					continue;
				}
				if ( ! in_array( $v, $values, true ) ) {
					$values[] = $v;
				}
				$owner[ $key ][] = $v;
			}
		}
		if ( ! $is_array && count( $values ) > 1 ) {
			// Scalar batch arguments cannot be merged: one call per value.
			$group['limit'] = 1;
		}
		$chunks = empty( $values ) ? array( array() ) : array_chunk( $values, (int) $group['limit'] );
		foreach ( $chunks as $chunk ) {
			$args = $group['base'];
			if ( ! empty( $chunk ) ) {
				$args[ $group['batch_arg'] ] = $is_array ? $chunk : $chunk[0];
			}
			$members = array();
			foreach ( $group['members'] as $key => $source ) {
				$mine = isset( $owner[ $key ] ) ? $owner[ $key ] : array();
				if ( empty( $mine ) || count( array_intersect( $mine, $chunk ) ) === count( $mine ) ) {
					$members[ $key ] = $source;
				}
			}
			if ( empty( $members ) ) {
				continue;
			}
			$calls[] = array(
				'connection' => $group['connection'],
				'tool'       => $group['tool'],
				'args'       => $args,
				'members'    => $members,
			);
		}
		// Members whose values were split across chunks fall back to their own call.
		$covered = array();
		foreach ( $calls as $call ) {
			$covered = array_merge( $covered, array_keys( $call['members'] ) );
		}
		foreach ( $group['members'] as $key => $source ) {
			if ( ! in_array( $key, $covered, true ) ) {
				$calls[] = array(
					'connection' => $group['connection'],
					'tool'       => $group['tool'],
					'args'       => $source['args'],
					'members'    => array( $key => $source ),
				);
			}
		}
		return $calls;
	}

	/**
	 * Accepts a reading into the (pending) state set.
	 *
	 * @param string                            $key      Feed key.
	 * @param array<string,mixed>               $state    Current state.
	 * @param array<string,mixed>               $reading  Reading.
	 * @param string                            $source   Source id.
	 * @param int                               $index    Source index.
	 * @param int                               $now      Now.
	 * @param array<string,array<string,mixed>> $accepted Accepted list (by reference).
	 * @return void
	 */
	private function accept( $key, array $state, array $reading, $source, $index, $now, array &$accepted ) {
		$old                     = $state['value'];
		$state['value']          = $reading['value'];
		$state['high']           = $reading['high'];
		$state['low']            = $reading['low'];
		$state['change']         = $reading['change'];
		$state['change_percent'] = $reading['change_percent'];
		$state['updated_at']     = ! empty( $reading['updated_at'] ) ? (int) $reading['updated_at'] : $now;
		$state['fetched_at']     = $now;
		$state['checked_at']     = $now;
		$state['stale']          = false;
		$state['source']         = $source;
		$state['source_index']   = $index;
		$state['errors']         = array();
		$state['fail_since']     = 0;
		$state['pending']        = null;
		$accepted[ $key ]        = array(
			'state'   => $state,
			'reading' => $reading,
			'old'     => $old,
		);
	}

	/**
	 * Builds a reading from a manual value.
	 *
	 * @param string|float $value Value.
	 * @param int          $time  Timestamp.
	 * @return array<string,mixed>
	 */
	private function manual_reading( $value, $time ) {
		return array(
			'value'          => (float) $value == (int) $value ? (int) $value : (float) $value, // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- numeric comparison.
			'high'           => null,
			'low'            => null,
			'change'         => null,
			'change_percent' => null,
			'updated_at'     => $time ? $time : time(),
			'is_stale'       => null,
			'unit'           => 'toman',
			'error'          => '',
		);
	}

	/**
	 * Enabled sources of a feed, re-indexed.
	 *
	 * @param array<string,mixed> $feed Feed.
	 * @return array<int,array<string,mixed>>
	 */
	public static function enabled_sources( array $feed ) {
		return array_values(
			array_filter(
				(array) $feed['sources'],
				static function ( $source ) {
					return ! empty( $source['enabled'] );
				}
			)
		);
	}

	/**
	 * Error line prefixed by the source.
	 *
	 * @param array<string,mixed> $source Source.
	 * @param string              $text   Text.
	 * @return string
	 */
	private function error_line( array $source, $text ) {
		$conn  = $this->connections->get( (string) $source['connection'] );
		$label = $conn ? (string) $conn['name'] : (string) $source['connection'];
		return $label . ' → ' . $source['tool'] . ': ' . $text;
	}

	/**
	 * Runs a source once and returns the data, reading and validation (admin preview).
	 *
	 * @param array<string,mixed> $raw_source Raw source.
	 * @param string              $feed_key   Feed key (for the sanity reference).
	 * @return array<string,mixed>
	 * @throws Sar_Mcp_Exception On call failure.
	 */
	public function preview( array $raw_source, $feed_key = '' ) {
		$raw_source['enabled'] = 1;
		$source                = Sar_Feeds::sanitize_source( $raw_source );
		if ( null === $source ) {
			$error = Sar_Mcp_Exception::make( Sar_Mcp_Exception::CONFIG, 'connection and tool are required' );
			throw $error;
		}
		if ( 'manual' === $source['type'] ) {
			$reading = $this->manual_reading( $source['value'], (int) $source['time'] );
			$data    = null;
		} else {
			$result  = $this->connections->call( $source['connection'], $source['tool'], $source['args'] );
			$data    = $result['data'];
			$reading = Sar_Mapper::extract( $data, $source );
		}
		$check = array(
			'ok'     => '' === $reading['error'],
			'reason' => $reading['error'],
		);
		if ( '' === $reading['error'] ) {
			$settings = Sar_Settings::all();
			$state    = '' !== $feed_key ? $this->store->state( $feed_key ) : array( 'value' => null );
			$check    = Sar_Validator::check(
				$reading,
				$state['value'],
				null,
				array(
					'max_age'    => Sar_Validator::max_age( $settings, time() ),
					'sanity_pct' => (float) $settings['sanity_pct'],
				)
			);
		}
		return array(
			'data'    => $data,
			'reading' => $reading,
			'ok'      => (bool) $check['ok'],
			'message' => $check['ok'] ? '' : Sar_Validator::describe( $check['reason'] ),
		);
	}

	/**
	 * Schedules a non-blocking refresh when any requested feed is older than its interval.
	 *
	 * @param string[] $keys Feed keys.
	 * @return bool Whether a refresh was scheduled.
	 */
	public function maybe_refresh_async( array $keys ) {
		if ( ! self::is_active() || ! Sar_Settings::get( 'ondemand_refresh' ) ) {
			return false;
		}
		$now = time();
		$due = false;
		foreach ( $keys as $key ) {
			$feed = $this->feeds->get( $key );
			if ( ! $feed || empty( $feed['enabled'] ) || ! empty( $feed['manual_override'] ) ) {
				continue;
			}
			$state = $this->store->state( $key );
			if ( ( $now - (int) $state['checked_at'] ) > ( (int) $feed['interval'] + 15 ) ) {
				$due = true;
				break;
			}
		}
		if ( ! $due || get_transient( 'sar_zar_ondemand_queued' ) || $this->is_locked() ) {
			return false;
		}
		set_transient( 'sar_zar_ondemand_queued', 1, 30 );
		if ( ! wp_next_scheduled( 'sar_zar_ondemand' ) ) {
			wp_schedule_single_event( $now, 'sar_zar_ondemand' );
		}
		if ( function_exists( 'spawn_cron' ) && ! wp_doing_cron() ) {
			spawn_cron();
		}
		return true;
	}

	/**
	 * Acquires the fetch mutex (atomic INSERT IGNORE on the options table).
	 *
	 * @return bool
	 */
	private function acquire_lock() {
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic mutex, cannot use the options API.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK_OPTION, (string) $now ) );
		if ( $inserted ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read the mutex without the options cache.
		$held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		if ( $held && ( $now - $held ) > self::LOCK_TTL ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- steal an expired mutex atomically.
			$stolen = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, self::LOCK_OPTION, (string) $held ) );
			return (bool) $stolen;
		}
		return false;
	}

	/**
	 * Releases the mutex.
	 *
	 * @return void
	 */
	private function release_lock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- mutex release.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		wp_cache_delete( self::LOCK_OPTION, 'options' );
	}

	/**
	 * Whether a fetch is running.
	 *
	 * @return bool
	 */
	public function is_locked() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read the mutex without the options cache.
		$held = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
		return $held > 0 && ( time() - $held ) <= self::LOCK_TTL;
	}
}
