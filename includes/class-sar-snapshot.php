<?php
/**
 * Static price snapshot (uploads/sar-zar/prices.json).
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes the public price payload to a static JSON file after every fetch, so the
 * live script can poll a static file instead of booting WordPress on every request.
 */
class Sar_Snapshot {

	const DIR           = 'sar-zar';
	const FILE          = 'prices.json';
	const STATUS_OPTION = 'sar_zar_snapshot';

	/**
	 * Plugin.
	 *
	 * @var Sar_Plugin
	 */
	private $plugin;

	/**
	 * Filesystem override (tests).
	 *
	 * @var object|null
	 */
	private $filesystem;

	/**
	 * Whether a write is queued for shutdown.
	 *
	 * @var bool
	 */
	private $queued = false;

	/**
	 * Constructor.
	 *
	 * @param Sar_Plugin  $plugin     Plugin.
	 * @param object|null $filesystem Object with put_contents/move/exists/mkdir/delete/is_writable (WP_Filesystem_Base API).
	 */
	public function __construct( Sar_Plugin $plugin, $filesystem = null ) {
		$this->plugin     = $plugin;
		$this->filesystem = $filesystem;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'sar_zar/fetch_completed', array( $this, 'queue' ) );
		add_action( 'sar_zar/feeds_saved', array( $this, 'queue' ) );
		add_action( 'update_option_' . Sar_Settings::OPTION, array( $this, 'queue' ) );
	}

	/**
	 * Queues one write at shutdown (several triggers in one request write once).
	 *
	 * @return void
	 */
	public function queue() {
		if ( $this->queued ) {
			return;
		}
		$this->queued = true;
		add_action( 'shutdown', array( $this, 'flush' ) );
	}

	/**
	 * Shutdown callback.
	 *
	 * @return void
	 */
	public function flush() {
		$this->write();
	}

	/**
	 * Public reading of one feed, including the display helpers used by the live script.
	 *
	 * @param string $key Feed key.
	 * @return array<string,mixed>|null
	 */
	public function reading( $key ) {
		$reading = $this->plugin->store()->reading( $key );
		if ( null === $reading ) {
			return null;
		}
		$feeds               = $this->plugin->feeds();
		$feed                = $feeds->get( $key );
		$reading['label']    = $feeds->label( $key );
		$reading['kind']     = $feed ? (string) $feed['kind'] : 'currency';
		$reading['decimals'] = $feed ? (int) $feed['decimals'] : 0;
		$reading['fresh']    = Sar_Render::is_fresh( array( $key ) );
		return $reading;
	}

	/**
	 * The public price payload (same shape as GET /sar-zar/v1/prices). No secrets, no connection URLs.
	 *
	 * @param string[] $keys Feed keys (empty = all enabled feeds).
	 * @return array{prices:array<string,array<string,mixed>|null>,interval:int,unit:string}
	 */
	public function payload( array $keys = array() ) {
		$feeds    = $this->plugin->feeds();
		$keys     = empty( $keys ) ? array_keys( $feeds->enabled() ) : $keys;
		$prices   = array();
		$interval = 0;
		foreach ( $keys as $key ) {
			$feed = $feeds->get( $key );
			if ( ! $feed || empty( $feed['enabled'] ) ) {
				continue;
			}
			$interval       = 0 === $interval ? (int) $feed['interval'] : min( $interval, (int) $feed['interval'] );
			$prices[ $key ] = $this->reading( $key );
		}
		return array(
			'prices'   => $prices,
			'interval' => max( Sar_Feeds::MIN_INTERVAL, $interval ? $interval : 60 ),
			'unit'     => 'toman',
		);
	}

	/**
	 * Upload directory info for the snapshot (per site on multisite).
	 *
	 * @return array{dir:string,url:string}|null
	 */
	public static function location() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return null;
		}
		return array(
			'dir' => trailingslashit( $uploads['basedir'] ) . self::DIR,
			'url' => set_url_scheme( trailingslashit( $uploads['baseurl'] ) . self::DIR . '/' . self::FILE ),
		);
	}

	/**
	 * Filesystem to write with: direct access only (atomic rename needs it).
	 *
	 * @return object|null
	 */
	private function filesystem() {
		if ( null !== $this->filesystem ) {
			return $this->filesystem;
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( 'direct' !== get_filesystem_method( array(), WP_CONTENT_DIR ) ) {
			return null;
		}
		if ( ! WP_Filesystem() ) {
			return null;
		}
		global $wp_filesystem;
		return is_object( $wp_filesystem ) ? $wp_filesystem : null;
	}

	/**
	 * Writes prices.json atomically (temp file + rename) and an empty index.html.
	 *
	 * @return bool
	 */
	public function write() {
		$location = self::location();
		$fs       = $location ? $this->filesystem() : null;
		if ( ! $location || ! $fs ) {
			$this->status( false, 'not_writable' );
			return false;
		}
		$dir = $location['dir'];
		if ( ! $fs->exists( $dir ) && ! $fs->mkdir( $dir, defined( 'FS_CHMOD_DIR' ) ? FS_CHMOD_DIR : false ) ) {
			$this->status( false, 'not_writable' );
			return false;
		}
		if ( ! $fs->exists( $dir . '/index.html' ) ) {
			$fs->put_contents( $dir . '/index.html', '', defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : false );
		}

		$payload              = $this->payload();
		$payload['generated'] = time();
		$json                 = (string) wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$tmp                  = $dir . '/.' . self::FILE . '.' . wp_rand( 100000, 999999 ) . '.tmp';

		if ( ! $fs->put_contents( $tmp, $json, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : false ) ) {
			$this->status( false, 'not_writable' );
			return false;
		}
		if ( ! $fs->move( $tmp, $dir . '/' . self::FILE, true ) ) {
			$fs->delete( $tmp );
			$this->status( false, 'not_writable' );
			return false;
		}
		$this->status( true, '' );
		return true;
	}

	/**
	 * Records the last write result (only on change, to avoid an option write per fetch).
	 *
	 * @param bool   $ok    Success.
	 * @param string $error Error code.
	 * @return void
	 */
	private function status( $ok, $error ) {
		$prev = get_option( self::STATUS_OPTION, array() );
		$prev = is_array( $prev ) ? $prev : array();
		$new  = array(
			'ok'    => $ok ? 1 : 0,
			'error' => $error,
		);
		if ( ! isset( $prev['ok'], $prev['error'] ) || (int) $prev['ok'] !== $new['ok'] || $prev['error'] !== $new['error'] ) {
			update_option( self::STATUS_OPTION, $new, false );
		}
	}

	/**
	 * Whether the last write failed (read-only filesystem etc.).
	 *
	 * @return bool
	 */
	public static function has_failed() {
		$status = get_option( self::STATUS_OPTION, array() );
		return is_array( $status ) && isset( $status['ok'] ) && ! $status['ok'];
	}

	/**
	 * Public URL of the snapshot, or empty when it cannot be used.
	 *
	 * @return string
	 */
	public static function url() {
		if ( self::has_failed() ) {
			return '';
		}
		$location = self::location();
		return $location ? $location['url'] : '';
	}

	/**
	 * Removes the snapshot folder (uninstall).
	 *
	 * @return void
	 */
	public static function delete_files() {
		$location = self::location();
		if ( ! $location ) {
			return;
		}
		foreach ( array( self::FILE, 'index.html' ) as $file ) {
			wp_delete_file( $location['dir'] . '/' . $file );
		}
		if ( is_dir( $location['dir'] ) ) {
			@rmdir( $location['dir'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- best-effort cleanup of an empty folder.
		}
	}
}
