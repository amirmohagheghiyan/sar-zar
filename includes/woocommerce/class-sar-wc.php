<?php
/**
 * WooCommerce module bootstrap.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the WooCommerce pricing module (only when WooCommerce is active).
 */
class Sar_Wc {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		Sar_Wc_Pricing::instance()->register();
		Sar_Wc_Recalc::instance()->register();
		( new Sar_Wc_Orders() )->register();
		if ( is_admin() ) {
			( new Sar_Wc_Product_Fields() )->register();
		}
	}
}
