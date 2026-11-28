<?php
/**
 * Plugin Name:          Sar-Zar – Live Gold Prices via MCP for WooCommerce
 * Plugin URI:           https://github.com/amirmohagheghiyan/sar-zar
 * Description:          Fetches live gold, coin and currency prices from MCP servers (Cafe Bazaar MCP Hub, mcpfarsi router, Arzbin and iran-mcp), shows them on your site and updates WooCommerce product prices by weight, karat, wage and profit.
 * Version:              1.0.0
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Author:               sardinaweb
 * Author URI:           https://sardinaweb.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          sar-zar
 * Domain Path:          /languages
 * WC requires at least: 8.0
 * WC tested up to:      10.3
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

define( 'SAR_ZAR_VERSION', '1.0.0' );
define( 'SAR_ZAR_FILE', __FILE__ );
define( 'SAR_ZAR_DIR', plugin_dir_path( __FILE__ ) );
define( 'SAR_ZAR_URL', plugin_dir_url( __FILE__ ) );
define( 'SAR_ZAR_BASENAME', plugin_basename( __FILE__ ) );
define( 'SAR_ZAR_DB_VERSION', '1' );

require_once SAR_ZAR_DIR . 'includes/class-sar-autoloader.php';
Sar_Autoloader::register();
require_once SAR_ZAR_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'Sar_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Sar_Installer', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'Sar_Plugin', 'boot' ), 5 );
