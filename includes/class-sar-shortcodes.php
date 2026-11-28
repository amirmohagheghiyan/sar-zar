<?php
/**
 * Shortcodes.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the [sar_zar_*] shortcodes.
 */
class Sar_Shortcodes {

	/**
	 * Shortcode definitions: tag => array( renderer, defaults ).
	 *
	 * @return array<string,array{0:string,1:array<string,mixed>}>
	 */
	public static function definitions() {
		return array(
			'sar_zar_price'             => array(
				'price',
				array(
					'feed'     => 'gold18',
					'field'    => 'value',
					'unit'     => '',
					'digits'   => '',
					'decimals' => '',
					'prefix'   => '',
					'suffix'   => null,
					'live'     => '',
					'class'    => '',
					'format'   => 'relative',
					'calendar' => '',
				),
			),
			'sar_zar_change'            => array(
				'change',
				array(
					'feed'   => 'gold18',
					'show'   => 'both',
					'arrows' => '1',
					'unit'   => '',
					'digits' => '',
					'live'   => '',
					'class'  => '',
				),
			),
			'sar_zar_updated'           => array(
				'updated',
				array(
					'feed'     => 'gold18',
					'format'   => 'relative',
					'calendar' => '',
					'digits'   => '',
					'live'     => '',
					'class'    => '',
				),
			),
			'sar_zar_table'             => array(
				'table',
				array(
					'feeds'   => 'gold18,gold24,mesghal,coin_emami,usd',
					'columns' => 'name,value,change,updated',
					'title'   => '',
					'unit'    => '',
					'digits'  => '',
					'live'    => '',
					'class'   => '',
				),
			),
			'sar_zar_ticker'            => array(
				'ticker',
				array(
					'feeds'  => '',
					'speed'  => '40',
					'unit'   => '',
					'digits' => '',
					'live'   => '',
					'class'  => '',
				),
			),
			'sar_zar_chart'             => array(
				'chart',
				array(
					'feed'   => 'gold18',
					'days'   => '7',
					'height' => '160',
					'unit'   => '',
					'digits' => '',
					'class'  => '',
				),
			),
			'sar_zar_calculator'        => array(
				'calculator',
				array(
					'feed'   => '',
					'wage'   => '',
					'profit' => '',
					'tax'    => '',
					'karat'  => '',
					'unit'   => '',
					'digits' => '',
					'class'  => '',
				),
			),
			'sar_zar_product_breakdown' => array(
				'product_breakdown',
				array(
					'id'     => '',
					'digits' => '',
					'class'  => '',
				),
			),
			'sar_zar_status'            => array(
				'status',
				array(
					'feeds' => '',
					'class' => '',
				),
			),
		);
	}

	/**
	 * Registers shortcodes.
	 *
	 * @return void
	 */
	public function register() {
		foreach ( array_keys( self::definitions() ) as $tag ) {
			add_shortcode( $tag, array( $this, 'render' ) );
		}
	}

	/**
	 * Generic shortcode callback.
	 *
	 * @param array<string,mixed>|string $atts    Attributes.
	 * @param string|null                $content Content.
	 * @param string                     $tag     Tag.
	 * @return string
	 */
	public function render( $atts, $content = null, $tag = '' ) {
		$definitions = self::definitions();
		if ( ! isset( $definitions[ $tag ] ) ) {
			return '';
		}
		list( $method, $defaults ) = $definitions[ $tag ];
		$atts                      = is_array( $atts ) ? $atts : array();
		$merged                    = shortcode_atts( $defaults, $atts, $tag );
		// Empty-string attributes from the calculator fall back to settings defaults.
		$merged = array_filter(
			$merged,
			static function ( $value ) {
				return null !== $value;
			}
		);
		if ( 'calculator' === $method ) {
			$merged = array_filter(
				$merged,
				static function ( $value ) {
					return '' !== $value;
				}
			);
		}
		Sar_Assets::enqueue_style();
		return call_user_func( array( 'Sar_Render', $method ), $merged );
	}
}
