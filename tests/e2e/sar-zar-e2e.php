<?php
/**
 * Plugin Name: Sar-Zar E2E helper
 * Description: Test-only must-use plugin mounted by tests/e2e/run.mjs. Never ship this file.
 *
 * Exposes /wp-json/sar-zar-e2e/v1/{step} guarded by the SAR_ZAR_E2E_KEY constant (random per run).
 *
 * @package SarZar
 */

// phpcs:disable -- test helper.

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'sar-zar-e2e/v1',
			'/(?P<step>[a-z_]+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function ( WP_REST_Request $request ) {
					return defined( 'SAR_ZAR_E2E_KEY' ) && hash_equals( (string) SAR_ZAR_E2E_KEY, (string) $request->get_header( 'x_sar_e2e' ) );
				},
				'callback'            => 'sar_zar_e2e_dispatch',
			)
		);
	}
);

// Optional REST blocking for the static-snapshot test, and a hit counter for the public prices route.
add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/sar-zar/v1/prices' ) ) {
			update_option( 'sar_zar_e2e_rest_hits', (int) get_option( 'sar_zar_e2e_rest_hits', 0 ) + 1, false );
			if ( get_option( 'sar_zar_e2e_block_rest' ) ) {
				return new WP_Error( 'blocked', 'REST blocked by e2e', array( 'status' => 503 ) );
			}
		}
		return $result;
	},
	10,
	3
);

/**
 * Runs an e2e step as the admin user.
 *
 * @param WP_REST_Request $request Request.
 * @return array<string,mixed>
 */
function sar_zar_e2e_dispatch( WP_REST_Request $request ) {
	wp_set_current_user( 1 );
	$plugin = Sar_Plugin::instance();
	$body   = (array) $request->get_json_params();
	switch ( $request->get_param( 'step' ) ) {
		case 'setup':
			$conn            = $plugin->connections()->get( 'cafebazaar' );
			$conn['secret']  = (string) $body['token'];
			$conn['enabled'] = 1;
			$plugin->connections()->save( $conn );
			update_option( 'sar_zar_active', 1, false );
			update_option( 'woocommerce_weight_unit', 'g' );
			update_option( 'woocommerce_coming_soon', 'no' );
			update_option( 'sar_zar_e2e_block_rest', 0, false );
			update_option( 'woocommerce_currency', 'IRT' );
			Sar_Wc_Settings::update(
				array_merge(
					Sar_Wc_Settings::all(),
					array(
						'enabled'       => 1,
						'mode'          => 'stored',
						'scope'         => 'enabled',
						'feed'          => 'gold18',
						'rounding_step' => 10000,
						'rounding_dir'  => 'up',
						'karat_source'  => 'default',
						'default_karat' => 18,
					)
				)
			);
			$report = $plugin->fetcher()->fetch( array(), true );
			return array(
				'report' => $report,
				'conn'   => $plugin->connections()->public_view( $plugin->connections()->get( 'cafebazaar' ) ),
			);

		case 'product':
			$product = new WC_Product_Simple();
			$product->set_name( 'Sar-Zar test ring' );
			$product->set_status( 'publish' );
			$product->set_weight( '1.22' );
			$product->set_regular_price( '1' );
			$product->update_meta_data( '_sar_zar_enabled', 'yes' );
			$product->update_meta_data( '_sar_zar_karat', '18' );
			$id = $product->save();
			Sar_Wc_Recalc::instance()->apply( wc_get_product( $id ) );
			$product = wc_get_product( $id );
			$rate    = (float) $plugin->store()->reading( 'gold18' )['value'];
			return array(
				'id'        => $id,
				'price'     => $product->get_price(),
				'regular'   => $product->get_regular_price(),
				'rate'      => $rate,
				'expected'  => (string) ( ceil( round( 1.22 * $rate / 10000, 6 ) ) * 10000 ),
				'permalink' => get_permalink( $id ),
				'breakdown' => do_shortcode( '[sar_zar_product_breakdown id="' . $id . '"]' ),
			);

		case 'page':
			$codes   = array(
				'[sar_zar_price feed="gold18" live="0"]',
				'[sar_zar_price feed="gold18" live="1"]',
				'[sar_zar_price feed="coin_emami" unit="rial" digits="en" live="0"]',
				'[sar_zar_change feed="gold18" live="0"]',
				'[sar_zar_updated feed="gold18" format="datetime" live="0"]',
				'[sar_zar_table feeds="gold18,gold24,mesghal,coin_emami,usd" live="0"]',
				'[sar_zar_ticker feeds="gold18,coin_emami,usd"]',
				'[sar_zar_chart feed="gold18" days="7"]',
				'[sar_zar_calculator feed="gold18"]',
				'[sar_zar_status]',
			);
			$page_id = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Sar-Zar shortcodes',
					'post_content' => implode( "\n\n", $codes ) . "\n\n<!-- wp:sar-zar/price {\"feed\":\"usd\"} /-->\n\n<!-- wp:sar-zar/table /-->",
				)
			);
			$html = array();
			foreach ( $codes as $code ) {
				$html[ $code ] = do_shortcode( $code );
			}
			return array(
				'page_id'  => $page_id,
				'url'      => get_permalink( $page_id ),
				'html'     => $html,
			);

		case 'fallback':
			$plugin->connections()->set_enabled( 'cafebazaar', false );
			$report = $plugin->fetcher()->fetch( array(), true );
			$plugin->connections()->set_enabled( 'cafebazaar', true );
			return array( 'report' => $report );

		case 'refetch':
			return array( 'report' => $plugin->fetcher()->fetch( array(), true ) );

		case 'snapshot':
			$location = Sar_Snapshot::location();
			$file     = $location['dir'] . '/prices.json';
			if ( ! empty( $body['delete'] ) ) {
				wp_delete_file( $file );
			}
			if ( isset( $body['block_rest'] ) ) {
				update_option( 'sar_zar_e2e_block_rest', $body['block_rest'] ? 1 : 0, false );
			}
			if ( isset( $body['reset_hits'] ) ) {
				update_option( 'sar_zar_e2e_rest_hits', 0, false );
			}
			return array(
				'exists'    => file_exists( $file ),
				'index'     => file_exists( $location['dir'] . '/index.html' ),
				'url'       => Sar_Snapshot::url(),
				'json'      => file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null,
				'rest_hits' => (int) get_option( 'sar_zar_e2e_rest_hits', 0 ),
			);

		case 'state':
			return array(
				'values'  => get_option( 'sar_zar_values' ),
				'log'     => $plugin->log()->recent( 20 ),
				'history' => count( $plugin->store()->recent_history( 500 ) ),
				'locale'  => get_locale(),
			);
	}
	return array( 'error' => 'unknown step' );
}
