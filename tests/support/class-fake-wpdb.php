<?php
/**
 * Fake $wpdb for fetcher tests (mutex + history inserts).
 *
 * @package SarZar
 */

/**
 * Implements just enough of wpdb.
 */
class Sar_Test_Fake_Wpdb {

	/**
	 * Prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Options table.
	 *
	 * @var string
	 */
	public $options = 'wp_options';

	/**
	 * History rows.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $history = array();

	/**
	 * Lock value.
	 *
	 * @var string|null
	 */
	public $lock = null;

	/**
	 * Prepare (naive).
	 *
	 * @param string $query Query.
	 * @param mixed  ...$args Args.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		return $query . ' ' . json_encode( $args );
	}

	/**
	 * Query.
	 *
	 * @param string $query Query.
	 * @return int
	 */
	public function query( $query ) {
		if ( 0 === strpos( $query, 'INSERT IGNORE' ) ) {
			if ( null !== $this->lock ) {
				return 0;
			}
			$this->lock = (string) time();
			return 1;
		}
		if ( 0 === strpos( $query, 'DELETE' ) ) {
			$this->lock = null;
			return 1;
		}
		if ( 0 === strpos( $query, 'UPDATE' ) ) {
			$this->lock = (string) time();
			return 1;
		}
		return 0;
	}

	/**
	 * Get var.
	 *
	 * @return string|null
	 */
	public function get_var() {
		return $this->lock;
	}

	/**
	 * Insert.
	 *
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Data.
	 * @return int
	 */
	public function insert( $table, $data ) {
		$this->history[] = $data;
		return 1;
	}
}
