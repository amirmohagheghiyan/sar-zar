<?php
/**
 * Stored-mode recalculation in Action Scheduler batches.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes computed prices into products (simple and variable) in batches.
 */
class Sar_Wc_Recalc {

	const HOOK          = 'sar_zar_wc_recalc_batch';
	const STATUS_OPTION = 'sar_zar_wc_recalc';
	const RATE_OPTION   = 'sar_zar_wc_last_rate';
	const GROUP         = 'sar-zar';
	const DEFERRED      = 'sar_zar_wc_recalc_deferred';

	/**
	 * Singleton.
	 *
	 * @var Sar_Wc_Recalc|null
	 */
	private static $instance;

	/**
	 * Instance.
	 *
	 * @return Sar_Wc_Recalc
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( self::HOOK, array( $this, 'handle_batch' ), 10, 1 );
		add_action( 'sar_zar/price_updated', array( $this, 'on_price_updated' ), 20, 3 );
		add_action( self::DEFERRED, array( $this, 'run_deferred' ) );
	}

	/**
	 * Parses quiet hours such as "01:00-07:00" (may wrap past midnight).
	 *
	 * @param string $text Text.
	 * @return int[]|null array( start minute, end minute ) or null when empty/invalid.
	 */
	public static function parse_quiet_hours( $text ) {
		$text = trim( Sar_Format::to_latin_digits( (string) $text ) );
		if ( ! preg_match( '/^(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})$/', $text, $m ) ) {
			return null;
		}
		$start = (int) $m[1] * 60 + (int) $m[2];
		$end   = (int) $m[3] * 60 + (int) $m[4];
		if ( $start > 1439 || $end > 1440 || $start === $end ) {
			return null;
		}
		return array( $start, $end );
	}

	/**
	 * Earliest time a recalculation may start, honouring the minimum gap and quiet hours.
	 *
	 * @param int          $now         Now.
	 * @param int          $last_start  Start time of the previous run (0 = never).
	 * @param int          $gap_minutes Minimum gap in minutes.
	 * @param string       $quiet       Quiet hours ("HH:MM-HH:MM" or empty).
	 * @param DateTimeZone $tz          Site timezone.
	 * @return int Timestamp (equal to $now when allowed right away).
	 */
	public static function next_allowed_time( $now, $last_start, $gap_minutes, $quiet, DateTimeZone $tz ) {
		$at = max( (int) $now, (int) $last_start > 0 ? (int) $last_start + max( 0, (int) $gap_minutes ) * MINUTE_IN_SECONDS : 0 );
		$q  = self::parse_quiet_hours( $quiet );
		if ( null === $q ) {
			return $at;
		}
		$local               = ( new DateTimeImmutable( '@' . $at ) )->setTimezone( $tz );
		$minute              = (int) $local->format( 'G' ) * 60 + (int) $local->format( 'i' );
		list( $start, $end ) = $q;
		$inside              = $start < $end ? ( $minute >= $start && $minute < $end ) : ( $minute >= $start || $minute < $end );
		if ( ! $inside ) {
			return $at;
		}
		$wait = ( $end - $minute + 1440 ) % 1440;
		return $at + $wait * MINUTE_IN_SECONDS - (int) $local->format( 's' );
	}

	/**
	 * Deferred recalculation (after the minimum gap or quiet hours).
	 *
	 * @return void
	 */
	public function run_deferred() {
		if ( Sar_Wc_Settings::get( 'enabled' ) && 'stored' === Sar_Wc_Settings::get( 'mode' ) ) {
			$this->start( 'rate' );
		}
	}

	/**
	 * Current status.
	 *
	 * @return array<string,mixed>
	 */
	public function status() {
		$status = get_option( self::STATUS_OPTION, array() );
		return array_merge(
			array(
				'state'    => 'idle',
				'total'    => 0,
				'done'     => 0,
				'updated'  => 0,
				'skipped'  => array(),
				'started'  => 0,
				'finished' => 0,
				'reason'   => '',
			),
			is_array( $status ) ? $status : array()
		);
	}

	/**
	 * Saves status.
	 *
	 * @param array<string,mixed> $status Status.
	 * @return void
	 */
	private function save_status( array $status ) {
		update_option( self::STATUS_OPTION, $status, false );
	}

	/**
	 * Translated status line.
	 *
	 * @param array<string,mixed> $status Status.
	 * @return string
	 */
	public static function describe_status( array $status ) {
		if ( 'running' === $status['state'] ) {
			/* translators: 1: processed products, 2: total products. */
			return Sar_Format::to_persian_digits_if( sprintf( __( 'Recalculating… %1$d of %2$d products processed.', 'sar-zar' ), (int) $status['done'], (int) $status['total'] ) );
		}
		if ( 'done' === $status['state'] ) {
			return Sar_Format::to_persian_digits_if(
				sprintf(
					/* translators: 1: updated products, 2: skipped products, 3: date, 4: duration. */
					__( 'Last run: %1$d products updated, %2$d skipped (%3$s, took %4$s).', 'sar-zar' ),
					(int) $status['updated'],
					count( (array) $status['skipped'] ),
					Sar_Format::date( (int) $status['finished'], 'datetime' ),
					Sar_Format::duration( max( 0, (int) $status['finished'] - (int) $status['started'] ) )
				)
			);
		}
		return __( 'No recalculation has run yet.', 'sar-zar' );
	}

	/**
	 * Triggers a recalculation when a relevant rate moved more than the threshold.
	 *
	 * @param string         $key Feed key.
	 * @param float|int      $new_value New value.
	 * @param float|int|null $old Old value.
	 * @return void
	 */
	public function on_price_updated( $key, $new_value, $old ) {
		unset( $old );
		if ( ! Sar_Wc_Settings::get( 'enabled' ) || 'stored' !== Sar_Wc_Settings::get( 'mode' ) ) {
			return;
		}
		$feeds = array_merge( array( (string) Sar_Wc_Settings::get( 'feed' ) ), array_values( Sar_Wc_Settings::karat_feed_map() ) );
		if ( ! in_array( $key, $feeds, true ) ) {
			return;
		}
		$last  = get_option( self::RATE_OPTION, array() );
		$last  = is_array( $last ) ? $last : array();
		$prev  = isset( $last[ $key ] ) ? (float) $last[ $key ] : 0.0;
		$limit = (float) Sar_Wc_Settings::get( 'threshold_pct' );
		if ( $prev > 0 && abs( (float) $new_value - $prev ) / $prev * 100 < $limit ) {
			return;
		}
		$status = $this->status();
		$at     = self::next_allowed_time( time(), (int) $status['started'], (int) Sar_Wc_Settings::get( 'min_gap_minutes' ), (string) Sar_Wc_Settings::get( 'quiet_hours' ), Sar_Format::timezone() );
		if ( $at > time() ) {
			if ( ! wp_next_scheduled( self::DEFERRED ) ) {
				wp_schedule_single_event( $at, self::DEFERRED );
			}
			return;
		}
		$this->start( 'rate' );
	}

	/**
	 * Product ids in scope (simple and variable parents).
	 *
	 * @param int $limit  Limit (-1 = all).
	 * @param int $offset Offset.
	 * @return int[]
	 */
	public function product_ids( $limit = -1, $offset = 0 ) {
		$args = array(
			'type'    => array( 'simple', 'variable' ),
			'status'  => array( 'publish', 'private', 'draft', 'pending' ),
			'limit'   => (int) $limit,
			'offset'  => (int) $offset,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'ids',
		);
		if ( 'enabled' === Sar_Wc_Settings::get( 'scope' ) ) {
			$args['meta_key']   = '_sar_zar_enabled'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- batched admin task.
			$args['meta_value'] = 'yes'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- batched admin task.
		}
		return array_map( 'intval', (array) wc_get_products( $args ) );
	}

	/**
	 * Starts a recalculation.
	 *
	 * @param string $reason manual|rate|bulk.
	 * @return void
	 */
	public function start( $reason ) {
		$status = $this->status();
		if ( 'running' === $status['state'] && ( time() - (int) $status['started'] ) < 30 * MINUTE_IN_SECONDS ) {
			return; // A run is in progress; it will use the newest rate for the remaining products.
		}
		$total = count( $this->product_ids() );
		$this->save_status(
			array(
				'state'    => 'running',
				'total'    => $total,
				'done'     => 0,
				'updated'  => 0,
				'skipped'  => array(),
				'started'  => time(),
				'finished' => 0,
				'reason'   => sanitize_key( $reason ),
			)
		);
		$this->remember_rates();
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
			as_enqueue_async_action( self::HOOK, array( 0 ), self::GROUP );
		} else {
			$offset = 0;
			while ( null !== $offset ) {
				$offset = $this->run_batch( $offset );
			}
		}
	}

	/**
	 * Stores the rates used for the threshold check.
	 *
	 * @return void
	 */
	private function remember_rates() {
		$store = Sar_Plugin::instance()->store();
		$rates = array();
		foreach ( array_merge( array( (string) Sar_Wc_Settings::get( 'feed' ) ), array_values( Sar_Wc_Settings::karat_feed_map() ) ) as $feed ) {
			$reading = $store->reading( $feed );
			if ( $reading ) {
				$rates[ $feed ] = (float) $reading['value'];
			}
		}
		update_option( self::RATE_OPTION, $rates, false );
	}

	/**
	 * Action Scheduler callback.
	 *
	 * @param int $offset Offset.
	 * @return void
	 */
	public function handle_batch( $offset ) {
		$this->run_batch( (int) $offset );
	}

	/**
	 * Processes one batch.
	 *
	 * @param int $offset Offset.
	 * @return int|null Next offset or null when finished.
	 */
	public function run_batch( $offset ) {
		$offset  = (int) $offset;
		$size    = (int) Sar_Wc_Settings::get( 'batch_size' );
		$ids     = $this->product_ids( $size, $offset );
		$status  = $this->status();
		$pricing = Sar_Wc_Pricing::instance();
		$pricing->flush();

		$changed = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$result = $this->apply( $product );
			if ( $result['updated'] > 0 ) {
				$status['updated'] += $result['updated'];
				$changed[]          = $id;
			}
			if ( $result['skipped'] && count( $status['skipped'] ) < 200 ) {
				$status['skipped'][] = $id;
			}
			++$status['done'];
		}

		Sar_Cache_Purge::purge_posts( $changed );

		if ( count( $ids ) < $size ) {
			$status['state']    = 'done';
			$status['finished'] = time();
			$this->save_status( $status );
			return null;
		}
		$this->save_status( $status );
		$next = $offset + $size;
		if ( function_exists( 'as_enqueue_async_action' ) && doing_action( self::HOOK ) ) {
			as_enqueue_async_action( self::HOOK, array( $next ), self::GROUP );
			return null;
		}
		return $next;
	}

	/**
	 * Applies computed prices to a product (and its variations).
	 *
	 * @param WC_Product $product Product.
	 * @return array{updated:int,skipped:bool}
	 */
	public function apply( $product ) {
		$pricing = Sar_Wc_Pricing::instance();
		$updated = 0;
		$skipped = false;
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( ! $variation ) {
					continue;
				}
				$res      = $this->apply_one( $variation, $pricing );
				$updated += $res ? 1 : 0;
				$skipped  = $skipped || null === $res;
			}
			if ( $updated > 0 ) {
				WC_Product_Variable::sync( $product->get_id() );
				wc_delete_product_transients( $product->get_id() );
			}
		} else {
			$res     = $this->apply_one( $product, $pricing );
			$updated = $res ? 1 : 0;
			$skipped = null === $res;
		}
		return array(
			'updated' => $updated,
			'skipped' => $skipped,
		);
	}

	/**
	 * Applies the price to one simple product or variation.
	 *
	 * @param WC_Product     $product Product.
	 * @param Sar_Wc_Pricing $pricing Pricing.
	 * @return bool|null True when changed, false when unchanged, null when skipped (not priced).
	 */
	private function apply_one( $product, Sar_Wc_Pricing $pricing ) {
		$breakdown = $pricing->breakdown( $product );
		if ( null === $breakdown ) {
			return null;
		}
		$new = (string) $breakdown['store_price'];
		if ( (string) $product->get_regular_price( 'edit' ) === $new ) {
			return false;
		}
		$props = array( 'regular_price' => $new );
		if ( ! $product->is_on_sale( 'edit' ) ) {
			$props['price'] = $new;
		}
		$product->set_props( $props );
		$product->update_meta_data( '_sar_zar_last_rate', $breakdown['rate'] );
		$product->update_meta_data( '_sar_zar_last_update', (string) time() );
		$product->save();
		return true;
	}

	/**
	 * Dry run: what would change for the first N products.
	 *
	 * @param int $limit Limit.
	 * @return array<string,mixed>
	 */
	public function dry_run( $limit = 100 ) {
		$rows    = array();
		$pricing = Sar_Wc_Pricing::instance();
		foreach ( $this->product_ids( $limit, 0 ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$targets = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
			foreach ( $targets as $target ) {
				$breakdown = $pricing->breakdown( $target );
				$rows[]    = array(
					'id'      => $target->get_id(),
					'name'    => wp_strip_all_tags( $target->get_name() ),
					'current' => (string) $target->get_regular_price( 'edit' ),
					'new'     => null === $breakdown ? '' : (string) $breakdown['store_price'],
					'skipped' => null === $breakdown,
				);
			}
		}
		return array( 'rows' => $rows );
	}

	/**
	 * Products in scope without a usable weight.
	 *
	 * @param int $limit Limit.
	 * @return array<int,array{id:int,name:string}>
	 */
	public function missing_weight( $limit = 100 ) {
		$out     = array();
		$pricing = Sar_Wc_Pricing::instance();
		foreach ( $this->product_ids( 500, 0 ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! $pricing->is_enabled( $product ) ) {
				continue;
			}
			$targets = $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_children() ) ) : array( $product );
			foreach ( $targets as $target ) {
				$in = $pricing->inputs( $target );
				if ( null === $in['weight'] || $in['weight'] <= 0 ) {
					$out[] = array(
						'id'   => $product->get_id(),
						'name' => wp_strip_all_tags( $target->get_name() ),
					);
					break;
				}
			}
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}
}
