<?php
/**
 * Class autoloader.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Maps Sar_* class names to files under includes/.
 */
final class Sar_Autoloader {

	/**
	 * Class name => path relative to includes/.
	 *
	 * @var array<string,string>
	 */
	private static $map = array(
		'Sar_Plugin'            => 'class-sar-plugin.php',
		'Sar_Installer'         => 'class-sar-installer.php',
		'Sar_Settings'          => 'class-sar-settings.php',
		'Sar_Crypto'            => 'class-sar-crypto.php',
		'Sar_Mcp_Client'        => 'mcp/class-sar-mcp-client.php',
		'Sar_Mcp_Sse'           => 'mcp/class-sar-mcp-sse.php',
		'Sar_Mcp_Exception'     => 'mcp/class-sar-mcp-exception.php',
		'Sar_Mcp_Transport'     => 'mcp/class-sar-mcp-transport.php',
		'Sar_Mcp_Wp_Transport'  => 'mcp/class-sar-mcp-wp-transport.php',
		'Sar_Mcp_Log'           => 'mcp/class-sar-mcp-log.php',
		'Sar_Json_Path'         => 'class-sar-json-path.php',
		'Sar_Mapper'            => 'class-sar-mapper.php',
		'Sar_Connections'       => 'class-sar-connections.php',
		'Sar_Feeds'             => 'class-sar-feeds.php',
		'Sar_Fetcher'           => 'class-sar-fetcher.php',
		'Sar_Validator'         => 'class-sar-validator.php',
		'Sar_Store'             => 'class-sar-store.php',
		'Sar_Snapshot'          => 'class-sar-snapshot.php',
		'Sar_Cache_Purge'       => 'class-sar-cache-purge.php',
		'Sar_Cron'              => 'class-sar-cron.php',
		'Sar_Format'            => 'class-sar-format.php',
		'Sar_Jalali'            => 'class-sar-jalali.php',
		'Sar_Pricing'           => 'class-sar-pricing.php',
		'Sar_Rest'              => 'class-sar-rest.php',
		'Sar_Render'            => 'class-sar-render.php',
		'Sar_Shortcodes'        => 'class-sar-shortcodes.php',
		'Sar_Assets'            => 'class-sar-assets.php',
		'Sar_Widget'            => 'class-sar-widget.php',
		'Sar_Cli'               => 'class-sar-cli.php',
		'Sar_Site_Health'       => 'class-sar-site-health.php',
		'Sar_Admin'             => 'admin/class-sar-admin.php',
		'Sar_Admin_Actions'     => 'admin/class-sar-admin-actions.php',
		'Sar_Admin_Pages'       => 'admin/class-sar-admin-pages.php',
		'Sar_Importer'          => 'admin/class-sar-importer.php',
		'Sar_Wc'                => 'woocommerce/class-sar-wc.php',
		'Sar_Wc_Settings'       => 'woocommerce/class-sar-wc-settings.php',
		'Sar_Wc_Pricing'        => 'woocommerce/class-sar-wc-pricing.php',
		'Sar_Wc_Product_Fields' => 'woocommerce/class-sar-wc-product-fields.php',
		'Sar_Wc_Recalc'         => 'woocommerce/class-sar-wc-recalc.php',
		'Sar_Wc_Orders'         => 'woocommerce/class-sar-wc-orders.php',
		'Sar_Block'             => 'integrations/class-sar-block.php',
		'Sar_Elementor'         => 'integrations/class-sar-elementor.php',
	);

	/**
	 * Registers the autoloader.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Loads a class file when known.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		if ( isset( self::$map[ $class_name ] ) ) {
			require_once __DIR__ . '/' . self::$map[ $class_name ];
		}
	}
}
