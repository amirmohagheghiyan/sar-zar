<?php
/**
 * Elementor widget "Sar-Zar Price/Table".
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows a single price, a change or a price table.
 */
class Sar_Elementor_Widget extends \Elementor\Widget_Base {

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'sar_zar_price';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Sar-Zar Price/Table', 'sar-zar' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-price-table';
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Keywords.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'gold', 'price', 'toman', 'sar-zar' );
	}

	/**
	 * Style dependencies.
	 *
	 * @return string[]
	 */
	public function get_style_depends() {
		return array( 'sar-zar' );
	}

	/**
	 * Shared option lists.
	 *
	 * @return array<string,array<int|string,string>>
	 */
	private function options() {
		return array(
			'field'  => array(
				'value'          => __( 'Price', 'sar-zar' ),
				'high'           => __( 'High', 'sar-zar' ),
				'low'            => __( 'Low', 'sar-zar' ),
				'change'         => __( 'Change', 'sar-zar' ),
				'change_percent' => __( 'Change %', 'sar-zar' ),
				'updated'        => __( 'Updated', 'sar-zar' ),
			),
			'unit'   => array(
				''      => __( 'Default', 'sar-zar' ),
				'toman' => __( 'Toman', 'sar-zar' ),
				'rial'  => __( 'Rial', 'sar-zar' ),
			),
			'digits' => array(
				''   => __( 'Default', 'sar-zar' ),
				'fa' => __( 'Persian digits', 'sar-zar' ),
				'en' => __( 'English digits', 'sar-zar' ),
			),
			'live'   => array(
				''  => __( 'Default', 'sar-zar' ),
				'1' => __( 'On', 'sar-zar' ),
				'0' => __( 'Off', 'sar-zar' ),
			),
		);
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$o = $this->options();
		$this->start_controls_section( 'sar_content', array( 'label' => __( 'Content', 'sar-zar' ) ) );
		$this->add_control(
			'mode',
			array(
				'label'   => __( 'Display', 'sar-zar' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'price',
				'options' => array(
					'price'  => __( 'Single price', 'sar-zar' ),
					'change' => __( 'Change', 'sar-zar' ),
					'table'  => __( 'Table', 'sar-zar' ),
				),
			)
		);
		$this->add_control(
			'feed',
			array(
				'label'     => __( 'Feed', 'sar-zar' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'gold18',
				'options'   => Sar_Elementor::feed_options(),
				'condition' => array( 'mode!' => 'table' ),
			)
		);
		$this->add_control(
			'field',
			array(
				'label'     => __( 'Field', 'sar-zar' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'value',
				'options'   => $o['field'],
				'condition' => array( 'mode' => 'price' ),
			)
		);
		$this->add_control(
			'feeds',
			array(
				'label'       => __( 'Feeds (comma separated keys)', 'sar-zar' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => 'gold18,gold24,mesghal,coin_emami,usd',
				'condition'   => array( 'mode' => 'table' ),
				'label_block' => true,
			)
		);
		$this->add_control(
			'columns',
			array(
				'label'     => __( 'Columns', 'sar-zar' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => 'name,value,change,updated',
				'condition' => array( 'mode' => 'table' ),
			)
		);
		foreach ( array( 'unit', 'digits', 'live' ) as $key ) {
			$labels = array(
				'unit'   => __( 'Unit', 'sar-zar' ),
				'digits' => __( 'Digits', 'sar-zar' ),
				'live'   => __( 'Live updates', 'sar-zar' ),
			);
			$this->add_control(
				$key,
				array(
					'label'   => $labels[ $key ],
					'type'    => \Elementor\Controls_Manager::SELECT,
					'default' => '',
					'options' => $o[ $key ],
				)
			);
		}
		$this->end_controls_section();

		$this->start_controls_section(
			'sar_style',
			array(
				'label' => __( 'Style', 'sar-zar' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'color',
			array(
				'label'     => __( 'Text color', 'sar-zar' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .sar-price, {{WRAPPER}} .sar-table' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'typography',
				'selector' => '{{WRAPPER}} .sar-price, {{WRAPPER}} .sar-table',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render() {
		$s       = $this->get_settings_for_display();
		$editing = class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode();
		$common  = array(
			'unit'   => (string) $s['unit'],
			'digits' => (string) $s['digits'],
			'live'   => $editing ? '0' : (string) $s['live'],
		);
		if ( 'table' === $s['mode'] ) {
			$html = Sar_Render::table(
				$common + array(
					'feeds'   => (string) $s['feeds'],
					'columns' => (string) $s['columns'],
				)
			);
		} elseif ( 'change' === $s['mode'] ) {
			$html = Sar_Render::change( $common + array( 'feed' => (string) $s['feed'] ) );
		} else {
			$html = Sar_Render::price(
				$common + array(
					'feed'  => (string) $s['feed'],
					'field' => (string) $s['field'],
				)
			);
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sar_Render escapes every part.
	}
}
