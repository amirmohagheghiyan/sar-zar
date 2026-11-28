<?php
/**
 * Admin bootstrap: menu, assets, notices, plugin links.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the Sar-Zar admin screens.
 */
class Sar_Admin {

	const SLUG = 'sar-zar';

	/**
	 * Plugin.
	 *
	 * @var Sar_Plugin
	 */
	private $plugin;

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 *
	 * @param Sar_Plugin $plugin Plugin.
	 */
	public function __construct( Sar_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_filter( 'plugin_action_links_' . SAR_ZAR_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		( new Sar_Admin_Actions( $this->plugin ) )->register();
	}

	/**
	 * Tab definitions.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		return array(
			'dashboard'   => __( 'Dashboard', 'sar-zar' ),
			'connections' => __( 'Connections', 'sar-zar' ),
			'feeds'       => __( 'Prices', 'sar-zar' ),
			'woocommerce' => __( 'WooCommerce', 'sar-zar' ),
			'display'     => __( 'Display', 'sar-zar' ),
			'logs'        => __( 'Reports', 'sar-zar' ),
			'tools'       => __( 'Tools', 'sar-zar' ),
			'help'        => __( 'Help', 'sar-zar' ),
		);
	}

	/**
	 * Admin URL of a tab.
	 *
	 * @param string              $tab  Tab.
	 * @param array<string,mixed> $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = 'dashboard', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Registers the menu.
	 *
	 * @return void
	 */
	public function menu() {
		$icon       = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M3 13h14l-2 4H5zM5 8h10l-1.6 3.6H6.6zM7.4 3h5.2l-1.2 3.4H8.6z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- inline SVG menu icon.
		$this->hook = (string) add_menu_page(
			__( 'Sar-Zar', 'sar-zar' ),
			__( 'Sar-Zar', 'sar-zar' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			$icon,
			56
		);
		foreach ( self::tabs() as $tab => $label ) {
			add_submenu_page(
				self::SLUG,
				$label,
				$label,
				'woocommerce' === $tab ? 'manage_woocommerce' : 'manage_options',
				'dashboard' === $tab ? self::SLUG : self::SLUG . '&tab=' . $tab,
				'dashboard' === $tab ? array( $this, 'render' ) : '__return_null'
			);
		}
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	public static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'dashboard';
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'sar-zar' ) );
		}
		( new Sar_Admin_Pages( $this->plugin ) )->render( self::current_tab() );
	}

	/**
	 * Enqueues admin assets on the Sar-Zar page.
	 *
	 * @param string $hook Hook suffix.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'sar-zar-admin', Sar_Assets::url( 'css/admin', 'css' ), array(), SAR_ZAR_VERSION );
		wp_enqueue_style( 'sar-zar' );
		wp_enqueue_script( 'sar-zar-admin', Sar_Assets::url( 'js/admin', 'js' ), array( 'wp-api-fetch', 'wp-i18n' ), SAR_ZAR_VERSION, true );
		wp_set_script_translations( 'sar-zar-admin', 'sar-zar', SAR_ZAR_DIR . 'languages' );
		$connections = array();
		foreach ( $this->plugin->connections()->all() as $id => $conn ) {
			$connections[] = array(
				'id'      => $id,
				'name'    => $conn['name'],
				'enabled' => (int) $conn['enabled'],
			);
		}
		wp_add_inline_script(
			'sar-zar-admin',
			'window.sarZarAdmin=' . wp_json_encode(
				array(
					'connections' => $connections,
					'digits'      => Sar_Format::resolve_digits(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Admin notices: onboarding and stale prices.
	 *
	 * @return void
	 */
	public function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		$ours   = $screen && $screen->id === $this->hook;

		if ( ! Sar_Fetcher::is_active() && ( $ours || get_transient( 'sar_zar_activated' ) ) ) {
			if ( ! $ours ) {
				printf(
					'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
					esc_html__( 'Sar-Zar is installed. Connect a price source and start fetching live prices.', 'sar-zar' ),
					esc_url( self::url() ),
					esc_html__( 'Open Sar-Zar', 'sar-zar' )
				);
			}
			return;
		}
		if ( ! Sar_Fetcher::is_active() ) {
			return;
		}

		$threshold = (int) Sar_Settings::get( 'stale_notice_after' );
		$stale     = array();
		foreach ( $this->plugin->feeds()->enabled() as $key => $feed ) {
			$state = $this->plugin->store()->state( $key );
			if ( ! empty( $feed['manual_override'] ) ) {
				continue;
			}
			if ( ! empty( $state['fail_since'] ) && ( time() - (int) $state['fail_since'] ) > $threshold ) {
				$stale[] = $this->plugin->feeds()->label( $key );
			}
		}
		if ( ! empty( $stale ) ) {
			printf(
				'<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'Sar-Zar:', 'sar-zar' ),
				/* translators: %s: comma separated list of price feeds. */
				esc_html( sprintf( __( 'These prices could not be updated for a while and the last good value is being shown: %s.', 'sar-zar' ), implode( '، ', $stale ) ) ),
				esc_url( self::url() ),
				esc_html__( 'See details', 'sar-zar' )
			);
		}
	}

	/**
	 * Plugin action links (Settings, Help).
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'sar-zar' ) . '</a>',
			'<a href="' . esc_url( self::url( 'help' ) ) . '">' . esc_html__( 'Help', 'sar-zar' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Row meta links (Documentation, GitHub).
	 *
	 * @param string[] $meta Meta links.
	 * @param string   $file Plugin file.
	 * @return string[]
	 */
	public function row_meta( $meta, $file ) {
		if ( SAR_ZAR_BASENAME === $file ) {
			$meta[] = '<a href="' . esc_url( 'https://github.com/amirmohagheghiyan/sar-zar#readme' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'sar-zar' ) . '</a>';
			$meta[] = '<a href="' . esc_url( 'https://github.com/amirmohagheghiyan/sar-zar' ) . '" target="_blank" rel="noopener">' . esc_html__( 'GitHub', 'sar-zar' ) . '</a>';
		}
		return $meta;
	}
}
