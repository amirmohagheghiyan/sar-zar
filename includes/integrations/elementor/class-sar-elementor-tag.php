<?php
/**
 * Elementor dynamic tag "Sar-Zar price".
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Binds a formatted price to any Elementor text field.
 */
class Sar_Elementor_Tag extends \Elementor\Core\DynamicTags\Tag {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'sar-zar-price';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Sar-Zar price', 'sar-zar' );
	}

	/**
	 * Group.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'site';
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY, \Elementor\Modules\DynamicTags\Module::NUMBER_CATEGORY );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->add_control(
			'feed',
			array(
				'label'   => __( 'Feed', 'sar-zar' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'gold18',
				'options' => Sar_Elementor::feed_options(),
			)
		);
		$this->add_control(
			'field',
			array(
				'label'   => __( 'Field', 'sar-zar' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'value',
				'options' => array(
					'value'          => __( 'Price', 'sar-zar' ),
					'high'           => __( 'High', 'sar-zar' ),
					'low'            => __( 'Low', 'sar-zar' ),
					'change'         => __( 'Change', 'sar-zar' ),
					'change_percent' => __( 'Change %', 'sar-zar' ),
					'updated'        => __( 'Updated', 'sar-zar' ),
				),
			)
		);
		$this->add_control(
			'unit',
			array(
				'label'   => __( 'Unit', 'sar-zar' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''      => __( 'Default', 'sar-zar' ),
					'toman' => __( 'Toman', 'sar-zar' ),
					'rial'  => __( 'Rial', 'sar-zar' ),
				),
			)
		);
		$this->add_control(
			'digits',
			array(
				'label'   => __( 'Digits', 'sar-zar' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''   => __( 'Default', 'sar-zar' ),
					'fa' => __( 'Persian digits', 'sar-zar' ),
					'en' => __( 'English digits', 'sar-zar' ),
				),
			)
		);
		$this->add_control(
			'with_unit',
			array(
				'label'   => __( 'Show unit label', 'sar-zar' ),
				'type'    => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);
	}

	/**
	 * Render (plain text).
	 *
	 * @return void
	 */
	public function render() {
		$feed    = sanitize_key( (string) $this->get_settings( 'feed' ) );
		$field   = (string) $this->get_settings( 'field' );
		$reading = Sar_Plugin::instance()->store()->reading( $feed );
		$opts    = array(
			'unit'   => (string) $this->get_settings( 'unit' ),
			'digits' => (string) $this->get_settings( 'digits' ),
		);
		$text    = Sar_Render::format_field( $reading, $field, $opts );
		if ( '' !== $text && 'yes' === $this->get_settings( 'with_unit' ) && in_array( $field, array( 'value', 'high', 'low', 'change' ), true ) ) {
			$unit  = in_array( $opts['unit'], array( 'toman', 'rial' ), true ) ? $opts['unit'] : (string) Sar_Settings::get( 'unit' );
			$text .= ' ' . Sar_Format::unit_label( $unit );
		}
		echo esc_html( '' === $text ? '—' : $text );
	}
}
