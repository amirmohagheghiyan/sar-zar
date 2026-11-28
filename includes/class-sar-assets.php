<?php
/**
 * Front-end assets.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers styles/scripts and enqueues them only when a Sar-Zar element is rendered.
 */
class Sar_Assets {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'admin_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'enqueue_block_assets', array( $this, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_early' ), 20 );
	}

	/**
	 * Asset URL helper (prefers minified builds).
	 *
	 * @param string $path Relative path without extension, e.g. "js/sar-zar-live".
	 * @param string $ext  js|css.
	 * @return string
	 */
	public static function url( $path, $ext ) {
		$min = SAR_ZAR_DIR . 'assets/' . $path . '.min.' . $ext;
		if ( ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && file_exists( $min ) ) {
			return SAR_ZAR_URL . 'assets/' . $path . '.min.' . $ext;
		}
		return SAR_ZAR_URL . 'assets/' . $path . '.' . $ext;
	}

	/**
	 * Registers assets.
	 *
	 * @return void
	 */
	public function register_assets() {
		if ( wp_style_is( 'sar-zar', 'registered' ) ) {
			return;
		}
		// The stylesheet uses logical properties, so the same file serves LTR and RTL.
		wp_register_style( 'sar-zar', self::url( 'css/sar-zar', 'css' ), array(), SAR_ZAR_VERSION );

		wp_register_script(
			'sar-zar-live',
			self::url( 'js/sar-zar-live', 'js' ),
			array( 'wp-i18n' ),
			SAR_ZAR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_set_script_translations( 'sar-zar-live', 'sar-zar', SAR_ZAR_DIR . 'languages' );

		wp_register_script(
			'sar-zar-calculator',
			self::url( 'js/sar-zar-calculator', 'js' ),
			array(),
			SAR_ZAR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Enqueues the stylesheet early when the current post contains Sar-Zar content.
	 *
	 * @return void
	 */
	public function maybe_enqueue_early() {
		$post = get_post();
		if ( $post instanceof WP_Post && ( false !== strpos( $post->post_content, '[sar_zar_' ) || false !== strpos( $post->post_content, 'wp:sar-zar/' ) ) ) {
			self::enqueue_style();
		}
	}

	/**
	 * Enqueues the stylesheet.
	 *
	 * @return void
	 */
	public static function enqueue_style() {
		if ( ! wp_style_is( 'sar-zar', 'registered' ) ) {
			( new self() )->register_assets();
		}
		wp_enqueue_style( 'sar-zar' );
	}

	/**
	 * Enqueues the live updater with its config (once).
	 *
	 * @return void
	 */
	public static function enqueue_live() {
		self::enqueue_style();
		if ( wp_script_is( 'sar-zar-live', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script( 'sar-zar-live' );
		$fa     = 'fa' === Sar_Format::resolve_digits();
		$config = array(
			'url'       => esc_url_raw( rest_url( 'sar-zar/v1/prices' ) ),
			'sep'       => array(
				'fa' => Sar_Format::resolve_separator( 'fa' ),
				'en' => Sar_Format::resolve_separator( 'en' ),
			),
			'units'     => array(
				'toman' => __( 'Toman', 'sar-zar' ),
				'rial'  => __( 'Rial', 'sar-zar' ),
			),
			'highlight' => (bool) Sar_Settings::get( 'highlight' ),
			'tzOffset'  => Sar_Format::timezone()->getOffset( new DateTimeImmutable( 'now' ) ),
			'digits'    => $fa ? 'fa' : 'en',
			'calendar'  => Sar_Format::resolve_calendar(),
			'months'    => array_values( Sar_Jalali::month_names() ),
		);
		wp_add_inline_script( 'sar-zar-live', 'window.sarZarLive=' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Enqueues the calculator script.
	 *
	 * @return void
	 */
	public static function enqueue_calculator() {
		self::enqueue_style();
		wp_enqueue_script( 'sar-zar-calculator' );
	}
}
