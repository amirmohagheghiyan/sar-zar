<?php
/**
 * Current values and price history.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores the current (last good) value of each feed in an autoloaded option
 * and every accepted value in the `{prefix}sar_zar_history` table.
 */
class Sar_Store {

	const OPTION = 'sar_zar_values';

	/**
	 * Request cache.
	 *
	 * @var array<string,array<string,mixed>>|null
	 */
	private $cache;

	/**
	 * History table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sar_zar_history';
	}

	/**
	 * All stored states.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = is_array( $stored ) ? $stored : array();
		}
		return $this->cache;
	}

	/**
	 * Raw state of a feed.
	 *
	 * @param string $key Feed key.
	 * @return array<string,mixed>
	 */
	public function state( $key ) {
		$all = $this->all();
		return array_merge(
			array(
				'value'          => null,
				'high'           => null,
				'low'            => null,
				'change'         => null,
				'change_percent' => null,
				'updated_at'     => 0,
				'fetched_at'     => 0,
				'checked_at'     => 0,
				'stale'          => false,
				'source'         => '',
				'source_index'   => -1,
				'errors'         => array(),
				'fail_since'     => 0,
				'pending'        => null,
			),
			isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? $all[ $key ] : array()
		);
	}

	/**
	 * Saves the state of a feed.
	 *
	 * @param string              $key   Feed key.
	 * @param array<string,mixed> $state State.
	 * @return void
	 */
	public function set_state( $key, array $state ) {
		$all         = $this->all();
		$all[ $key ] = $state;
		update_option( self::OPTION, $all, true );
		$this->cache = $all;
	}

	/**
	 * Removes states of feeds that no longer exist.
	 *
	 * @param string[] $keys Existing feed keys.
	 * @return void
	 */
	public function prune_states( array $keys ) {
		$all  = $this->all();
		$keep = array_intersect_key( $all, array_flip( $keys ) );
		if ( count( $keep ) !== count( $all ) ) {
			update_option( self::OPTION, $keep, true );
			$this->cache = $keep;
		}
	}

	/**
	 * Clears the request cache.
	 *
	 * @return void
	 */
	public function flush_cache() {
		$this->cache = null;
	}

	/**
	 * Public reading of a feed (no connection URLs or secrets).
	 *
	 * @param string $key Feed key.
	 * @return array<string,mixed>|null Null when the feed has no value yet.
	 */
	public function reading( $key ) {
		$state = $this->state( $key );
		if ( null === $state['value'] ) {
			return null;
		}
		$reading = array(
			'feed'           => (string) $key,
			'value'          => $state['value'],
			'high'           => $state['high'],
			'low'            => $state['low'],
			'change'         => $state['change'],
			'change_percent' => $state['change_percent'],
			'unit'           => 'toman',
			'updated'        => $state['updated_at'] ? gmdate( 'c', (int) $state['updated_at'] ) : null,
			'updated_ts'     => (int) $state['updated_at'],
			'fetched_at'     => $state['fetched_at'] ? gmdate( 'c', (int) $state['fetched_at'] ) : null,
			'fetched_ts'     => (int) $state['fetched_at'],
			'stale'          => (bool) $state['stale'],
			'source'         => self::public_source( (string) $state['source'] ),
		);

		/**
		 * Filters a feed reading before it is displayed or returned by the REST API.
		 *
		 * @param array  $reading Reading (value in Toman).
		 * @param string $key     Feed key.
		 */
		return apply_filters( 'sar_zar/feed_value', $reading, $key );
	}

	/**
	 * Public source label: "manual" or the connection preset name.
	 *
	 * @param string $source Connection id or "manual".
	 * @return string
	 */
	private static function public_source( $source ) {
		return '' === $source ? '' : sanitize_key( $source );
	}

	/**
	 * Inserts a history row.
	 *
	 * @param string              $key     Feed key.
	 * @param array<string,mixed> $reading Accepted reading.
	 * @param string              $source  Source connection id.
	 * @return void
	 */
	public function add_history( $key, array $reading, $source ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			self::table(),
			array(
				'feed_key'          => substr( (string) $key, 0, 64 ),
				'value_toman'       => (float) $reading['value'],
				'high'              => null === $reading['high'] ? null : (float) $reading['high'],
				'low'               => null === $reading['low'] ? null : (float) $reading['low'],
				'change_pct'        => null === $reading['change_percent'] ? null : (float) $reading['change_percent'],
				'source_connection' => substr( (string) $source, 0, 64 ),
				'fetched_at'        => gmdate( 'Y-m-d H:i:s' ),
				'updated_at'        => empty( $reading['updated_at'] ) ? null : gmdate( 'Y-m-d H:i:s', (int) $reading['updated_at'] ),
			),
			array( '%s', '%f', '%f', '%f', '%f', '%s', '%s', '%s' )
		);
	}

	/**
	 * History rows of a feed since N days ago, oldest first.
	 *
	 * @param string $key   Feed key.
	 * @param int    $days  Days.
	 * @param int    $limit Max rows.
	 * @return array<int,array{t:int,v:float}>
	 */
	public function history( $key, $days = 7, $limit = 2000 ) {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, results are cached below.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT fetched_at, value_toman FROM %i WHERE feed_key = %s AND fetched_at >= %s ORDER BY fetched_at ASC LIMIT %d',
				$table,
				$key,
				$since,
				max( 1, (int) $limit )
			),
			ARRAY_A
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				't' => (int) strtotime( $row['fetched_at'] . ' UTC' ),
				'v' => (float) $row['value_toman'],
			);
		}
		return $out;
	}

	/**
	 * Down-samples a series to at most N points (keeps last point of each bucket).
	 *
	 * @param array<int,array{t:int,v:float}> $points Points.
	 * @param int                             $max    Max points.
	 * @return array<int,array{t:int,v:float}>
	 */
	public static function downsample( array $points, $max = 120 ) {
		$count = count( $points );
		if ( $count <= $max || $max < 2 ) {
			return $points;
		}
		$out    = array();
		$bucket = $count / $max;
		for ( $i = 0; $i < $max; $i++ ) {
			$index = (int) min( $count - 1, floor( ( $i + 1 ) * $bucket ) - 1 );
			$out[] = $points[ $index ];
		}
		return $out;
	}

	/**
	 * Recent history rows across feeds (admin log).
	 *
	 * @param int $limit Max rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function recent_history( $limit = 50 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin-only report.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', self::table(), max( 1, (int) $limit ) ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Deletes rows older than the retention period.
	 *
	 * @param int $days Retention in days.
	 * @return int Deleted rows.
	 */
	public function prune_history( $days ) {
		global $wpdb;
		$before = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $days ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table maintenance.
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE fetched_at < %s', self::table(), $before ) );
		return (int) $deleted;
	}
}
