<?php
/**
 * Elementor integration (loaded only when Elementor is active).
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "Sar-Zar Price/Table" widget and the "Sar-Zar price" dynamic tag.
 */
class Sar_Elementor {

	/**
	 * Boots on elementor/init.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widgets' ) );
		add_action( 'elementor/dynamic_tags/register', array( __CLASS__, 'register_tags' ) );
		add_action( 'elementor/frontend/after_enqueue_styles', array( 'Sar_Assets', 'enqueue_style' ) );
	}

	/**
	 * Feed options for controls.
	 *
	 * @return array<string,string>
	 */
	public static function feed_options() {
		$options = array();
		foreach ( Sar_Plugin::instance()->feeds()->all() as $key => $feed ) {
			$options[ $key ] = Sar_Plugin::instance()->feeds()->label( $key );
		}
		return $options;
	}

	/**
	 * Registers widgets.
	 *
	 * @param object $manager Widgets manager.
	 * @return void
	 */
	public static function register_widgets( $manager ) {
		require_once __DIR__ . '/elementor/class-sar-elementor-widget.php';
		$manager->register( new Sar_Elementor_Widget() );
	}

	/**
	 * Registers dynamic tags.
	 *
	 * @param object $manager Dynamic tags manager.
	 * @return void
	 */
	public static function register_tags( $manager ) {
		require_once __DIR__ . '/elementor/class-sar-elementor-tag.php';
		$manager->register( new Sar_Elementor_Tag() );
	}
}
