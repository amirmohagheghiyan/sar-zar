<?php
/**
 * PHPUnit bootstrap (Brain Monkey, no WordPress install needed).
 *
 * @package SarZar
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

define( 'ABSPATH', __DIR__ . '/' );
define( 'SAR_ZAR_VERSION', '0.0.0-test' );
define( 'SAR_ZAR_DIR', dirname( __DIR__ ) . '/' );
define( 'SAR_ZAR_URL', 'https://example.test/wp-content/plugins/sar-zar/' );
define( 'SAR_ZAR_BASENAME', 'sar-zar/sar-zar.php' );
define( 'SAR_ZAR_DB_VERSION', '1' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ARRAY_A', 'ARRAY_A' );

// Load .env.local (git-ignored) for live tests.
$sar_zar_env = dirname( __DIR__ ) . '/.env.local';
if ( is_readable( $sar_zar_env ) ) {
	foreach ( file( $sar_zar_env, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $sar_zar_line ) {
		if ( preg_match( '/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $sar_zar_line, $sar_zar_m ) && false === getenv( $sar_zar_m[1] ) ) {
			putenv( $sar_zar_m[1] . '=' . trim( $sar_zar_m[2], " \"'" ) );
		}
	}
}

require_once SAR_ZAR_DIR . 'includes/class-sar-autoloader.php';
Sar_Autoloader::register();
require_once __DIR__ . '/support/wp-error.php';
require_once __DIR__ . '/support/class-test-case.php';
require_once __DIR__ . '/support/class-fake-transport.php';
require_once __DIR__ . '/support/class-curl-transport.php';
require_once __DIR__ . '/support/class-fake-wpdb.php';
