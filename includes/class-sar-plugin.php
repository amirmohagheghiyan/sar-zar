<?php
/**
 * Service container and loader.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates services lazily and wires hooks.
 */
final class Sar_Plugin {

	/**
	 * Singleton.
	 *
	 * @var Sar_Plugin|null
	 */
	private static $instance;

	/**
	 * Services.
	 *
	 * @var array<string,object>
	 */
	private $services = array();

	/**
	 * Booted flag.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Instance.
	 *
	 * @return Sar_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boots the plugin (plugins_loaded).
	 *
	 * @return void
	 */
	public static function boot() {
		self::instance()->init();
	}

	/**
	 * Lazily creates a service.
	 *
	 * @param string   $id      Service id.
	 * @param callable $factory Factory.
	 * @return object
	 */
	private function service( $id, $factory ) {
		if ( ! isset( $this->services[ $id ] ) ) {
			$this->services[ $id ] = call_user_func( $factory );
		}
		return $this->services[ $id ];
	}

	/**
	 * Crypto.
	 *
	 * @return Sar_Crypto
	 */
	public function crypto() {
		return $this->service(
			'crypto',
			static function () {
				return new Sar_Crypto();
			}
		);
	}

	/**
	 * Log.
	 *
	 * @return Sar_Mcp_Log
	 */
	public function log() {
		return $this->service(
			'log',
			static function () {
				return new Sar_Mcp_Log();
			}
		);
	}

	/**
	 * Connections.
	 *
	 * @return Sar_Connections
	 */
	public function connections() {
		$self = $this;
		return $this->service(
			'connections',
			static function () use ( $self ) {
				return new Sar_Connections( $self->crypto(), $self->log(), new Sar_Mcp_Wp_Transport() );
			}
		);
	}

	/**
	 * Feeds.
	 *
	 * @return Sar_Feeds
	 */
	public function feeds() {
		return $this->service(
			'feeds',
			static function () {
				return new Sar_Feeds();
			}
		);
	}

	/**
	 * Store.
	 *
	 * @return Sar_Store
	 */
	public function store() {
		return $this->service(
			'store',
			static function () {
				return new Sar_Store();
			}
		);
	}

	/**
	 * Static price snapshot.
	 *
	 * @return Sar_Snapshot
	 */
	public function snapshot() {
		$self = $this;
		return $this->service(
			'snapshot',
			static function () use ( $self ) {
				return new Sar_Snapshot( $self );
			}
		);
	}

	/**
	 * Fetcher.
	 *
	 * @return Sar_Fetcher
	 */
	public function fetcher() {
		$self = $this;
		return $this->service(
			'fetcher',
			static function () use ( $self ) {
				return new Sar_Fetcher( $self->feeds(), $self->connections(), $self->store() );
			}
		);
	}

	/**
	 * Wires hooks.
	 *
	 * @return void
	 */
	public function init() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		Sar_Installer::maybe_upgrade();

		( new Sar_Cron() )->register();
		$this->snapshot()->register();
		( new Sar_Rest( $this ) )->register();
		( new Sar_Shortcodes() )->register();
		( new Sar_Assets() )->register();
		( new Sar_Block() )->register();
		( new Sar_Site_Health( $this ) )->register();

		add_action( 'widgets_init', array( $this, 'register_widget' ) );
		add_action( 'elementor/init', array( 'Sar_Elementor', 'boot' ) );

		if ( is_admin() ) {
			( new Sar_Admin( $this ) )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'sar-zar', new Sar_Cli( $this ) );
		}

		if ( class_exists( 'WooCommerce' ) ) {
			( new Sar_Wc() )->register();
		}

		/**
		 * Fires after Sar-Zar has wired its hooks.
		 *
		 * @param Sar_Plugin $plugin Plugin instance.
		 */
		do_action( 'sar_zar/loaded', $this );
	}

	/**
	 * Loads bundled translations (languages/sar-zar-{locale}.mo).
	 *
	 * @return void
	 */
	public function load_textdomain() {
		$locale  = determine_locale();
		$bundled = SAR_ZAR_DIR . 'languages/sar-zar-' . $locale . '.mo';
		// Language packs from translate.wordpress.org (WP_LANG_DIR) win; the bundled file is the fallback.
		if ( is_readable( $bundled ) && ! is_readable( WP_LANG_DIR . '/plugins/sar-zar-' . $locale . '.mo' ) ) {
			load_textdomain( 'sar-zar', $bundled, $locale );
		}
	}

	/**
	 * Registers the classic widget.
	 *
	 * @return void
	 */
	public function register_widget() {
		register_widget( 'Sar_Widget' );
	}
}
