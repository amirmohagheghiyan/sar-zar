<?php
/**
 * Classic widget.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * "Sar-Zar Prices" widget: a price table or a single price.
 */
class Sar_Widget extends WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'sar_zar_prices',
			__( 'Sar-Zar Prices', 'sar-zar' ),
			array(
				'description'                 => __( 'Live gold, coin and currency prices.', 'sar-zar' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Front end.
	 *
	 * @param array<string,mixed> $args     Sidebar args.
	 * @param array<string,mixed> $instance Settings.
	 * @return void
	 */
	public function widget( $args, $instance ) {
		$instance = wp_parse_args( (array) $instance, $this->defaults() );
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		if ( '' !== $instance['title'] ) {
			echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $instance['title'], $instance, $this->id_base ) ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
		}
		if ( 'single' === $instance['mode'] ) {
			$feeds = Sar_Render::feed_list( $instance['feeds'] );
			echo Sar_Render::price( array( 'feed' => $feeds ? $feeds[0] : 'gold18' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sar_Render escapes.
		} else {
			$table = Sar_Render::table(
				array(
					'feeds'   => $instance['feeds'],
					'columns' => $instance['columns'],
				)
			);
			echo $table; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sar_Render escapes.
		}
		Sar_Assets::enqueue_style();
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
	}

	/**
	 * Defaults.
	 *
	 * @return array<string,string>
	 */
	private function defaults() {
		return array(
			'title'   => __( 'Gold prices', 'sar-zar' ),
			'mode'    => 'table',
			'feeds'   => 'gold18,gold24,coin_emami,usd',
			'columns' => 'name,value,change',
		);
	}

	/**
	 * Settings form.
	 *
	 * @param array<string,mixed> $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$instance = wp_parse_args( (array) $instance, $this->defaults() );
		$fields   = array(
			'title'   => __( 'Title', 'sar-zar' ),
			'feeds'   => __( 'Feeds (comma separated keys)', 'sar-zar' ),
			'columns' => __( 'Columns', 'sar-zar' ),
		);
		foreach ( $fields as $key => $label ) {
			printf(
				'<p><label for="%1$s">%2$s</label><input class="widefat" id="%1$s" name="%3$s" type="text" value="%4$s" /></p>',
				esc_attr( $this->get_field_id( $key ) ),
				esc_html( $label ),
				esc_attr( $this->get_field_name( $key ) ),
				esc_attr( (string) $instance[ $key ] )
			);
		}
		printf(
			'<p><label for="%1$s">%2$s</label> <select id="%1$s" name="%3$s"><option value="table"%4$s>%5$s</option><option value="single"%6$s>%7$s</option></select></p>',
			esc_attr( $this->get_field_id( 'mode' ) ),
			esc_html__( 'Display', 'sar-zar' ),
			esc_attr( $this->get_field_name( 'mode' ) ),
			selected( $instance['mode'], 'table', false ),
			esc_html__( 'Table', 'sar-zar' ),
			selected( $instance['mode'], 'single', false ),
			esc_html__( 'Single price (first feed)', 'sar-zar' )
		);
		return '';
	}

	/**
	 * Saves settings.
	 *
	 * @param array<string,mixed> $new_instance New.
	 * @param array<string,mixed> $old_instance Old.
	 * @return array<string,string>
	 */
	public function update( $new_instance, $old_instance ) {
		unset( $old_instance );
		return array(
			'title'   => sanitize_text_field( isset( $new_instance['title'] ) ? (string) $new_instance['title'] : '' ),
			'mode'    => isset( $new_instance['mode'] ) && 'single' === $new_instance['mode'] ? 'single' : 'table',
			'feeds'   => implode( ',', array_filter( array_map( 'sanitize_key', explode( ',', isset( $new_instance['feeds'] ) ? (string) $new_instance['feeds'] : '' ) ) ) ),
			'columns' => implode( ',', array_filter( array_map( 'sanitize_key', explode( ',', isset( $new_instance['columns'] ) ? (string) $new_instance['columns'] : '' ) ) ) ),
		);
	}
}
