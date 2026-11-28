<?php
/**
 * Gutenberg blocks (server-side rendered).
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "Sar-Zar Price" and "Sar-Zar Table" blocks.
 */
class Sar_Block {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Registers the editor script and the blocks.
	 *
	 * @return void
	 */
	public function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'sar-zar-blocks',
			Sar_Assets::url( 'js/blocks', 'js' ),
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			SAR_ZAR_VERSION,
			true
		);
		wp_set_script_translations( 'sar-zar-blocks', 'sar-zar', SAR_ZAR_DIR . 'languages' );
		if ( ! wp_style_is( 'sar-zar', 'registered' ) ) {
			( new Sar_Assets() )->register_assets();
		}
		$feeds = array();
		foreach ( Sar_Plugin::instance()->feeds()->all() as $key => $feed ) {
			$feeds[] = array(
				'value' => $key,
				'label' => Sar_Plugin::instance()->feeds()->label( $key ),
			);
		}
		wp_add_inline_script( 'sar-zar-blocks', 'window.sarZarBlocks=' . wp_json_encode( array( 'feeds' => $feeds ) ) . ';', 'before' );

		register_block_type( SAR_ZAR_DIR . 'blocks/price', array( 'render_callback' => array( $this, 'render_price' ) ) );
		register_block_type( SAR_ZAR_DIR . 'blocks/table', array( 'render_callback' => array( $this, 'render_table' ) ) );
	}

	/**
	 * Whether we render inside the editor preview (ServerSideRender).
	 *
	 * @return bool
	 */
	private function is_editor_preview() {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * Price block.
	 *
	 * @param array<string,mixed> $attributes Attributes.
	 * @return string
	 */
	public function render_price( $attributes ) {
		$atts = array(
			'feed'   => isset( $attributes['feed'] ) ? (string) $attributes['feed'] : 'gold18',
			'field'  => isset( $attributes['field'] ) ? (string) $attributes['field'] : 'value',
			'unit'   => isset( $attributes['unit'] ) ? (string) $attributes['unit'] : '',
			'digits' => isset( $attributes['digits'] ) ? (string) $attributes['digits'] : '',
			'live'   => $this->is_editor_preview() ? '0' : ( isset( $attributes['live'] ) ? (string) $attributes['live'] : '' ),
			'prefix' => isset( $attributes['prefix'] ) ? (string) $attributes['prefix'] : '',
			'format' => isset( $attributes['format'] ) ? (string) $attributes['format'] : 'relative',
		);
		if ( isset( $attributes['showUnit'] ) && ! $attributes['showUnit'] ) {
			$atts['suffix'] = '';
		}
		Sar_Assets::enqueue_style();
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'sar-block-price' ) ) . '>' . Sar_Render::price( $atts ) . '</div>';
	}

	/**
	 * Table block.
	 *
	 * @param array<string,mixed> $attributes Attributes.
	 * @return string
	 */
	public function render_table( $attributes ) {
		$atts = array(
			'feeds'   => isset( $attributes['feeds'] ) ? (string) $attributes['feeds'] : '',
			'columns' => isset( $attributes['columns'] ) ? (string) $attributes['columns'] : 'name,value,change,updated',
			'title'   => isset( $attributes['title'] ) ? (string) $attributes['title'] : '',
			'unit'    => isset( $attributes['unit'] ) ? (string) $attributes['unit'] : '',
			'digits'  => isset( $attributes['digits'] ) ? (string) $attributes['digits'] : '',
			'live'    => $this->is_editor_preview() ? '0' : ( isset( $attributes['live'] ) ? (string) $attributes['live'] : '' ),
		);
		Sar_Assets::enqueue_style();
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'sar-block-table' ) ) . '>' . Sar_Render::table( $atts ) . '</div>';
	}
}
