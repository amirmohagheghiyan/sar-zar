<?php
/**
 * Front-end renderers shared by shortcodes, blocks, widgets and Elementor.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns escaped HTML for every display surface.
 */
class Sar_Render {

	const FIELDS = array( 'value', 'high', 'low', 'change', 'change_percent', 'updated' );

	/**
	 * Plugin.
	 *
	 * @return Sar_Plugin
	 */
	private static function plugin() {
		return Sar_Plugin::instance();
	}

	/**
	 * Whether live mode is on for the given attribute.
	 *
	 * @param mixed $live Attribute value ('', '1', '0', 'yes', 'no').
	 * @return bool
	 */
	public static function is_live( $live ) {
		if ( '' === $live || null === $live ) {
			return (bool) Sar_Settings::get( 'live_updates' );
		}
		return in_array( strtolower( (string) $live ), array( '1', 'yes', 'true', 'on' ), true );
	}

	/**
	 * Normalized unit attribute.
	 *
	 * @param mixed $unit Unit.
	 * @return string
	 */
	private static function unit( $unit ) {
		$unit = strtolower( (string) $unit );
		return in_array( $unit, array( 'toman', 'rial' ), true ) ? $unit : (string) Sar_Settings::get( 'unit' );
	}

	/**
	 * Normalized digits attribute.
	 *
	 * @param mixed $digits Digits.
	 * @return string fa|en
	 */
	private static function digits( $digits ) {
		return Sar_Format::resolve_digits( in_array( (string) $digits, array( 'fa', 'en' ), true ) ? (string) $digits : '' );
	}

	/**
	 * Builds an HTML attribute string.
	 *
	 * @param array<string,mixed> $attrs Attributes (null values skipped).
	 * @return string
	 */
	public static function attrs( array $attrs ) {
		$out = '';
		foreach ( $attrs as $name => $value ) {
			if ( null === $value || false === $value ) {
				continue;
			}
			$out .= ' ' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
		return $out;
	}

	/**
	 * Formats one field of a reading (plain text, not escaped).
	 *
	 * @param array<string,mixed>|null $reading Reading.
	 * @param string                   $field   Field.
	 * @param array<string,mixed>      $opts    unit, digits, decimals, format, calendar.
	 * @return string
	 */
	public static function format_field( $reading, $field, array $opts ) {
		if ( null === $reading ) {
			return '';
		}
		$digits = self::digits( isset( $opts['digits'] ) ? $opts['digits'] : '' );
		if ( 'updated' === $field ) {
			$ts = ! empty( $reading['updated_ts'] ) ? (int) $reading['updated_ts'] : (int) $reading['fetched_ts'];
			return Sar_Format::date( $ts, isset( $opts['format'] ) ? (string) $opts['format'] : 'relative', isset( $opts['calendar'] ) ? (string) $opts['calendar'] : '', $digits );
		}
		if ( 'change_percent' === $field ) {
			return Sar_Format::percent( $reading['change_percent'], $digits );
		}
		$value = isset( $reading[ $field ] ) ? $reading[ $field ] : null;
		if ( null === $value ) {
			return '';
		}
		$feed     = self::plugin()->feeds()->get( (string) $reading['feed'] );
		$is_money = ! $feed || 'number' !== $feed['kind'];
		$decimals = isset( $opts['decimals'] ) && '' !== $opts['decimals'] ? (int) $opts['decimals'] : ( $feed ? (int) $feed['decimals'] : 0 );
		$number   = $is_money ? Sar_Format::convert_unit( $value, self::unit( isset( $opts['unit'] ) ? $opts['unit'] : '' ) ) : $value;
		return Sar_Format::number(
			$number,
			array(
				'decimals' => $decimals,
				'digits'   => $digits,
				'signed'   => 'change' === $field,
			)
		);
	}

	/**
	 * Skeleton placeholder.
	 *
	 * @return string
	 */
	private static function skeleton() {
		return '<span class="sar-skeleton" aria-hidden="true"></span><span class="sar-sr">' . esc_html__( 'Loading price…', 'sar-zar' ) . '</span>';
	}

	/**
	 * Price element ([sar_zar_price]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function price( array $atts ) {
		$atts  = array_merge(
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
			$atts
		);
		$feed  = sanitize_key( (string) $atts['feed'] );
		$field = in_array( $atts['field'], self::FIELDS, true ) ? (string) $atts['field'] : 'value';
		$unit  = self::unit( $atts['unit'] );
		$live  = self::is_live( $atts['live'] );

		$reading = self::plugin()->store()->reading( $feed );
		$text    = self::format_field( $reading, $field, $atts );

		$suffix = $atts['suffix'];
		if ( null === $suffix ) {
			$feed_conf = self::plugin()->feeds()->get( $feed );
			$is_money  = ! $feed_conf || 'number' !== $feed_conf['kind'];
			$suffix    = in_array( $field, array( 'value', 'high', 'low', 'change' ), true ) && $is_money ? Sar_Format::unit_label( $unit ) : '';
		}

		$classes = array( 'sar-price', 'sar-field-' . str_replace( '_', '-', $field ) );
		if ( $reading && ! empty( $reading['stale'] ) ) {
			$classes[] = 'sar-is-stale';
		}
		if ( 'change' === $field || 'change_percent' === $field ) {
			$classes[] = self::direction_class( $reading );
		}

		$inner = '' === $text ? '<span class="sar-empty" aria-label="' . esc_attr__( 'Not available', 'sar-zar' ) . '">—</span>' : esc_html( $text );
		$busy  = null;
		if ( $live ) {
			Sar_Assets::enqueue_live();
			$classes[] = 'sar-live';
			if ( Sar_Settings::get( 'loader' ) ) {
				$classes[] = 'sar-is-loading';
				$inner     = self::skeleton();
				$busy      = 'true';
			}
		}
		$classes = array_merge( $classes, self::extra_classes( $atts['class'] ) );

		$attrs = array(
			'class'             => implode( ' ', array_unique( array_filter( $classes ) ) ),
			'data-sar-price'    => $live ? $feed : null,
			'data-sar-field'    => $live ? $field : null,
			'data-sar-unit'     => $live ? $unit : null,
			'data-sar-digits'   => $live ? self::digits( $atts['digits'] ) : null,
			'data-sar-decimals' => $live && '' !== $atts['decimals'] ? (int) $atts['decimals'] : null,
			'data-sar-format'   => $live && 'updated' === $field ? sanitize_key( (string) $atts['format'] ) : null,
			'data-sar-calendar' => $live && 'updated' === $field ? Sar_Format::resolve_calendar( (string) $atts['calendar'] ) : null,
			'aria-busy'         => $busy,
		);

		$html  = '<span' . self::attrs( $attrs ) . '>';
		$html .= '' !== (string) $atts['prefix'] ? '<span class="sar-prefix">' . esc_html( (string) $atts['prefix'] ) . '</span>' : '';
		$html .= '<span class="sar-value">' . $inner . '</span>';
		$html .= '' !== (string) $suffix ? '<span class="sar-suffix">' . esc_html( ' ' . (string) $suffix ) . '</span>' : '';
		$html .= '</span>';
		return $html;
	}

	/**
	 * Direction class from a reading.
	 *
	 * @param array<string,mixed>|null $reading Reading.
	 * @return string
	 */
	private static function direction_class( $reading ) {
		if ( ! $reading ) {
			return 'sar-flat';
		}
		$n = null !== $reading['change'] ? (float) $reading['change'] : ( null !== $reading['change_percent'] ? (float) $reading['change_percent'] : 0.0 );
		return $n > 0 ? 'sar-up' : ( $n < 0 ? 'sar-down' : 'sar-flat' );
	}

	/**
	 * Sanitized extra classes.
	 *
	 * @param mixed $classes Class attribute.
	 * @return string[]
	 */
	private static function extra_classes( $classes ) {
		return array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $classes ) ) );
	}

	/**
	 * Change element ([sar_zar_change]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function change( array $atts ) {
		$atts    = array_merge(
			array(
				'feed'   => 'gold18',
				'show'   => 'both',
				'arrows' => '1',
				'unit'   => '',
				'digits' => '',
				'live'   => '',
				'class'  => '',
			),
			$atts
		);
		$feed    = sanitize_key( (string) $atts['feed'] );
		$show    = in_array( $atts['show'], array( 'both', 'value', 'percent' ), true ) ? (string) $atts['show'] : 'both';
		$arrows  = ! in_array( strtolower( (string) $atts['arrows'] ), array( '0', 'no', 'false' ), true );
		$live    = self::is_live( $atts['live'] );
		$reading = self::plugin()->store()->reading( $feed );
		$dir     = self::direction_class( $reading );

		$parts = array();
		if ( 'percent' !== $show ) {
			$parts[] = self::price(
				array(
					'feed'   => $feed,
					'field'  => 'change',
					'unit'   => $atts['unit'],
					'digits' => $atts['digits'],
					'live'   => $live ? '1' : '0',
					'suffix' => '',
				)
			);
		}
		if ( 'value' !== $show ) {
			$pct     = self::price(
				array(
					'feed'   => $feed,
					'field'  => 'change_percent',
					'digits' => $atts['digits'],
					'live'   => $live ? '1' : '0',
				)
			);
			$parts[] = 'both' === $show ? '<span class="sar-paren">(</span>' . $pct . '<span class="sar-paren">)</span>' : $pct;
		}

		$arrow = '';
		if ( $arrows ) {
			$arrow = '<span class="sar-arrow" aria-hidden="true"></span><span class="sar-sr sar-dir-text">' . esc_html( 'sar-up' === $dir ? __( 'Up', 'sar-zar' ) : ( 'sar-down' === $dir ? __( 'Down', 'sar-zar' ) : __( 'No change', 'sar-zar' ) ) ) . '</span>';
		}
		$classes = array_merge( array( 'sar-change', $dir, $arrows ? 'sar-has-arrows' : '' ), self::extra_classes( $atts['class'] ) );
		return '<span' . self::attrs(
			array(
				'class'           => implode( ' ', array_filter( $classes ) ),
				'data-sar-change' => $live ? $feed : null,
			)
		) . '>' . $arrow . implode( ' ', $parts ) . '</span>';
	}

	/**
	 * Updated element ([sar_zar_updated]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function updated( array $atts ) {
		$atts           = array_merge(
			array(
				'feed'     => 'gold18',
				'format'   => 'relative',
				'calendar' => '',
				'digits'   => '',
				'live'     => '',
				'class'    => '',
			),
			$atts
		);
		$atts['format'] = in_array( $atts['format'], array( 'relative', 'time', 'date', 'datetime' ), true ) ? $atts['format'] : 'relative';
		return self::price(
			array(
				'feed'     => $atts['feed'],
				'field'    => 'updated',
				'format'   => $atts['format'],
				'calendar' => $atts['calendar'],
				'digits'   => $atts['digits'],
				'live'     => $atts['live'],
				'class'    => trim( 'sar-updated ' . $atts['class'] ),
				'suffix'   => '',
			)
		);
	}

	/**
	 * Feed keys from a comma list (defaults to all enabled feeds).
	 *
	 * @param mixed $keys_csv Comma separated keys.
	 * @return string[]
	 */
	public static function feed_list( $keys_csv ) {
		$keys = array_filter( array_map( 'sanitize_key', explode( ',', (string) $keys_csv ) ) );
		if ( empty( $keys ) ) {
			$keys = array_keys( self::plugin()->feeds()->enabled() );
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Table ([sar_zar_table]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function table( array $atts ) {
		$atts    = array_merge(
			array(
				'feeds'   => 'gold18,gold24,mesghal,coin_emami,usd',
				'columns' => 'name,value,change,updated',
				'title'   => '',
				'unit'    => '',
				'digits'  => '',
				'live'    => '',
				'class'   => '',
			),
			$atts
		);
		$feeds   = self::feed_list( $atts['feeds'] );
		$allowed = array( 'name', 'value', 'high', 'low', 'change', 'updated' );
		$columns = array_values( array_intersect( array_map( 'trim', explode( ',', (string) $atts['columns'] ) ), $allowed ) );
		if ( empty( $columns ) ) {
			$columns = array( 'name', 'value', 'change', 'updated' );
		}
		$unit    = self::unit( $atts['unit'] );
		$heading = array(
			'name'    => __( 'Item', 'sar-zar' ),
			/* translators: %s: unit label, e.g. Toman. */
			'value'   => sprintf( __( 'Price (%s)', 'sar-zar' ), Sar_Format::unit_label( $unit ) ),
			'high'    => __( 'High', 'sar-zar' ),
			'low'     => __( 'Low', 'sar-zar' ),
			'change'  => __( 'Change', 'sar-zar' ),
			'updated' => __( 'Updated', 'sar-zar' ),
		);

		$html = '<div class="' . esc_attr( implode( ' ', array_merge( array( 'sar-table-wrap' ), self::extra_classes( $atts['class'] ) ) ) ) . '"><table class="sar-table">';
		if ( '' !== (string) $atts['title'] ) {
			$html .= '<caption>' . esc_html( (string) $atts['title'] ) . '</caption>';
		}
		$html .= '<thead><tr>';
		foreach ( $columns as $col ) {
			$html .= '<th scope="col" class="sar-col-' . esc_attr( $col ) . '">' . esc_html( $heading[ $col ] ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $feeds as $feed ) {
			$html .= '<tr data-sar-row="' . esc_attr( $feed ) . '">';
			foreach ( $columns as $col ) {
				if ( 'name' === $col ) {
					$html .= '<th scope="row" class="sar-col-name">' . esc_html( self::plugin()->feeds()->label( $feed ) ) . '</th>';
					continue;
				}
				$cell  = 'change' === $col
					? self::change(
						array(
							'feed'   => $feed,
							'show'   => 'percent',
							'digits' => $atts['digits'],
							'live'   => $atts['live'],
						)
					)
					: self::price(
						array(
							'feed'   => $feed,
							'field'  => 'updated' === $col ? 'updated' : $col,
							'unit'   => $unit,
							'digits' => $atts['digits'],
							'live'   => $atts['live'],
							'suffix' => '',
							'format' => 'time',
						)
					);
				$html .= '<td class="sar-col-' . esc_attr( $col ) . '">' . $cell . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table></div>';
		return $html;
	}

	/**
	 * Ticker ([sar_zar_ticker]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function ticker( array $atts ) {
		$atts  = array_merge(
			array(
				'feeds'  => '',
				'speed'  => '40',
				'unit'   => '',
				'digits' => '',
				'live'   => '',
				'class'  => '',
			),
			$atts
		);
		$feeds = self::feed_list( $atts['feeds'] );
		$speed = max( 5, min( 600, (int) $atts['speed'] ) );

		$items = '';
		foreach ( $feeds as $feed ) {
			$items .= '<li class="sar-ticker-item"><span class="sar-ticker-name">' . esc_html( self::plugin()->feeds()->label( $feed ) ) . '</span> '
				. self::price(
					array(
						'feed'   => $feed,
						'unit'   => $atts['unit'],
						'digits' => $atts['digits'],
						'live'   => $atts['live'],
					)
				)
				. ' ' . self::change(
					array(
						'feed'   => $feed,
						'show'   => 'percent',
						'digits' => $atts['digits'],
						'live'   => $atts['live'],
					)
				) . '</li>';
		}
		Sar_Assets::enqueue_style();
		$classes = array_merge( array( 'sar-ticker' ), self::extra_classes( $atts['class'] ) );
		return '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" role="region" aria-label="' . esc_attr__( 'Live prices', 'sar-zar' ) . '" style="--sar-ticker-duration:' . esc_attr( (string) $speed ) . 's" tabindex="0">'
			. '<div class="sar-ticker-track"><ul class="sar-ticker-list">' . $items . '</ul>'
			. '<ul class="sar-ticker-list sar-ticker-clone" aria-hidden="true">' . $items . '</ul></div></div>';
	}

	/**
	 * SVG line chart from the history table ([sar_zar_chart]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function chart( array $atts ) {
		$atts   = array_merge(
			array(
				'feed'   => 'gold18',
				'days'   => '7',
				'height' => '160',
				'unit'   => '',
				'digits' => '',
				'class'  => '',
			),
			$atts
		);
		$feed   = sanitize_key( (string) $atts['feed'] );
		$days   = max( 1, min( 365, (int) $atts['days'] ) );
		$points = Sar_Store::downsample( self::plugin()->store()->history( $feed, $days ), 160 );
		$label  = self::plugin()->feeds()->label( $feed );
		Sar_Assets::enqueue_style();

		/* translators: 1: feed label, 2: number of days. */
		$title = sprintf( _n( '%1$s – last %2$d day', '%1$s – last %2$d days', $days, 'sar-zar' ), $label, $days );
		$wrap  = '<figure class="' . esc_attr( implode( ' ', array_merge( array( 'sar-chart' ), self::extra_classes( $atts['class'] ) ) ) ) . '">';
		if ( count( $points ) < 2 ) {
			return $wrap . '<figcaption>' . esc_html( $title ) . '</figcaption><p class="sar-chart-empty">' . esc_html__( 'Not enough history yet. The chart fills up as prices are fetched.', 'sar-zar' ) . '</p></figure>';
		}
		return $wrap . self::svg_chart( $points, $title, (int) $atts['height'], self::unit( $atts['unit'] ), self::digits( $atts['digits'] ) ) . '<figcaption>' . esc_html( $title ) . '</figcaption></figure>';
	}

	/**
	 * Builds the SVG markup of a line chart.
	 *
	 * @param array<int,array{t:int,v:float}> $points Points.
	 * @param string                          $title  Accessible title.
	 * @param int                             $height Height.
	 * @param string                          $unit   Unit.
	 * @param string                          $digits Digits.
	 * @return string
	 */
	public static function svg_chart( array $points, $title, $height = 160, $unit = 'toman', $digits = 'en' ) {
		$width  = 600;
		$height = max( 40, min( 600, (int) $height ) );
		$pad    = 6;
		$values = wp_list_pluck( $points, 'v' );
		$min    = min( $values );
		$max    = max( $values );
		$span   = $max - $min > 0 ? $max - $min : 1;
		$first  = $points[0]['t'];
		$tspan  = max( 1, $points[ count( $points ) - 1 ]['t'] - $first );
		$coords = array();
		foreach ( $points as $p ) {
			$x        = $pad + ( $p['t'] - $first ) / $tspan * ( $width - 2 * $pad );
			$y        = $pad + ( 1 - ( $p['v'] - $min ) / $span ) * ( $height - 2 * $pad );
			$coords[] = round( $x, 1 ) . ',' . round( $y, 1 );
		}
		$line = implode( ' ', $coords );
		$area = $pad . ',' . ( $height - $pad ) . ' ' . $line . ' ' . ( $width - $pad ) . ',' . ( $height - $pad );
		$up   = end( $values ) >= reset( $values );
		$fmt  = array( 'digits' => $digits );
		/* translators: 1: lowest price, 2: highest price. */
		$desc = sprintf( __( 'Lowest %1$s, highest %2$s', 'sar-zar' ), Sar_Format::price( $min, $fmt + array( 'unit' => $unit ) ), Sar_Format::price( $max, $fmt + array( 'unit' => $unit ) ) );
		$id   = 'sar-chart-' . wp_unique_id();

		return '<svg class="sar-chart-svg ' . ( $up ? 'sar-up' : 'sar-down' ) . '" viewBox="0 0 ' . $width . ' ' . $height . '" preserveAspectRatio="none" role="img" aria-labelledby="' . esc_attr( $id ) . '-t ' . esc_attr( $id ) . '-d">'
			. '<title id="' . esc_attr( $id ) . '-t">' . esc_html( $title ) . '</title><desc id="' . esc_attr( $id ) . '-d">' . esc_html( $desc ) . '</desc>'
			. '<polygon class="sar-chart-area" points="' . esc_attr( $area ) . '"/>'
			. '<polyline class="sar-chart-line" fill="none" points="' . esc_attr( $line ) . '"/></svg>'
			. '<div class="sar-chart-range"><span>' . esc_html( Sar_Format::price( $min, $fmt + array( 'unit' => $unit ) ) ) . '</span><span>' . esc_html( Sar_Format::price( $max, $fmt + array( 'unit' => $unit ) ) ) . '</span></div>';
	}

	/**
	 * Calculator ([sar_zar_calculator]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function calculator( array $atts ) {
		$wc      = Sar_Wc_Settings::all();
		$atts    = array_merge(
			array(
				'feed'   => (string) $wc['feed'],
				'wage'   => (string) $wc['default_wage'],
				'profit' => (string) $wc['default_profit'],
				'tax'    => (string) $wc['tax_pct'],
				'karat'  => (string) $wc['default_karat'],
				'unit'   => '',
				'digits' => '',
				'class'  => '',
			),
			$atts
		);
		$feed    = sanitize_key( (string) $atts['feed'] );
		$reading = self::plugin()->store()->reading( $feed );
		$unit    = self::unit( $atts['unit'] );
		$digits  = self::digits( $atts['digits'] );
		$id      = 'sar-calc-' . wp_unique_id();
		Sar_Assets::enqueue_calculator();

		$config = array(
			'rate'      => $reading ? (float) $reading['value'] : 0,
			'baseKarat' => (float) $wc['base_karat'],
			'step'      => (float) $wc['rounding_step'],
			'dir'       => (string) $wc['rounding_dir'],
			'unit'      => $unit,
			'digits'    => $digits,
			'sep'       => Sar_Format::resolve_separator( $digits ),
			'label'     => Sar_Format::unit_label( $unit ),
			'feed'      => $feed,
		);

		$field = static function ( $name, $label, $value, $step, $suffix ) use ( $id ) {
			return '<p class="sar-calc-field"><label for="' . esc_attr( $id . '-' . $name ) . '">' . esc_html( $label ) . '</label>'
				. '<input type="number" inputmode="decimal" min="0" step="' . esc_attr( $step ) . '" id="' . esc_attr( $id . '-' . $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" />'
				. ( '' !== $suffix ? '<span class="sar-calc-suffix">' . esc_html( $suffix ) . '</span>' : '' ) . '</p>';
		};

		$html  = '<form class="' . esc_attr( implode( ' ', array_merge( array( 'sar-calculator' ), self::extra_classes( $atts['class'] ) ) ) ) . '" data-sar-calc="' . esc_attr( (string) wp_json_encode( $config ) ) . '" onsubmit="return false">';
		$html .= '<fieldset><legend>' . esc_html__( 'Gold price calculator', 'sar-zar' ) . '</legend>';
		$html .= $field( 'weight', __( 'Weight', 'sar-zar' ), '', '0.001', __( 'grams', 'sar-zar' ) );
		$html .= $field( 'karat', __( 'Karat', 'sar-zar' ), $atts['karat'], '0.1', '' );
		$html .= $field( 'wage', __( 'Wage', 'sar-zar' ), $atts['wage'], '0.1', '%' );
		$html .= $field( 'profit', __( 'Profit', 'sar-zar' ), $atts['profit'], '0.1', '%' );
		$html .= $field( 'tax', __( 'Tax', 'sar-zar' ), $atts['tax'], '0.1', '%' );
		$html .= '</fieldset>';
		$html .= '<p class="sar-calc-rate">' . esc_html__( 'Rate per gram:', 'sar-zar' ) . ' ' . self::price(
			array(
				'feed'   => $feed,
				'unit'   => $unit,
				'digits' => $digits,
				'live'   => '0',
			)
		) . '</p>';
		$html .= '<output class="sar-calc-result" for="' . esc_attr( $id ) . '-weight" aria-live="polite"><span class="sar-calc-label">' . esc_html__( 'Estimated price:', 'sar-zar' ) . '</span> <strong class="sar-calc-total">—</strong></output>';
		$html .= '</form>';
		return $html;
	}

	/**
	 * Product breakdown ([sar_zar_product_breakdown]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function product_breakdown( array $atts ) {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$atts       = array_merge(
			array(
				'id'     => '',
				'digits' => '',
				'class'  => '',
			),
			$atts
		);
		$product_id = absint( $atts['id'] );
		if ( ! $product_id ) {
			$product_id = (int) get_the_ID();
		}
		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return '';
		}
		$breakdown = Sar_Wc_Pricing::instance()->breakdown( $product );
		if ( null === $breakdown ) {
			return '';
		}
		$digits = self::digits( $atts['digits'] );
		$unit   = Sar_Wc_Pricing::store_unit() === 'rial' ? 'rial' : 'toman';
		$money  = static function ( $toman ) use ( $digits, $unit ) {
			return Sar_Format::price(
				$toman,
				array(
					'digits' => $digits,
					'unit'   => $unit,
					'label'  => true,
				)
			);
		};
		$rows   = array(
			array(
				__( 'Weight', 'sar-zar' ),
				Sar_Format::number(
					$breakdown['weight'],
					array(
						'decimals' => 3,
						'digits'   => $digits,
					)
				) . ' ' . __( 'grams', 'sar-zar' ),
			),
			array(
				__( 'Karat', 'sar-zar' ),
				Sar_Format::number(
					$breakdown['karat'],
					array(
						'decimals' => floor( $breakdown['karat'] ) === $breakdown['karat'] ? 0 : 1,
						'digits'   => $digits,
					)
				),
			),
			array( __( 'Rate per gram', 'sar-zar' ), $money( $breakdown['rate'] ) ),
			array( __( 'Gold value', 'sar-zar' ), $money( $breakdown['gold'] ) ),
		);
		if ( $breakdown['wage'] > 0 ) {
			$rows[] = array( __( 'Wage', 'sar-zar' ), $money( $breakdown['wage'] ) );
		}
		if ( $breakdown['profit'] > 0 ) {
			$rows[] = array( __( 'Profit', 'sar-zar' ), $money( $breakdown['profit'] ) );
		}
		if ( $breakdown['tax'] > 0 ) {
			$rows[] = array( __( 'Tax', 'sar-zar' ), $money( $breakdown['tax'] ) );
		}
		if ( $breakdown['extra'] > 0 ) {
			$rows[] = array( __( 'Extras (stones etc.)', 'sar-zar' ), $money( $breakdown['extra'] ) );
		}
		$rows[] = array( __( 'Final price', 'sar-zar' ), $money( $breakdown['total'] ) );

		Sar_Assets::enqueue_style();
		$html = '<table class="' . esc_attr( implode( ' ', array_merge( array( 'sar-breakdown' ), self::extra_classes( $atts['class'] ) ) ) ) . '"><tbody>';
		foreach ( $rows as $i => $row ) {
			$html .= '<tr' . ( count( $rows ) - 1 === $i ? ' class="sar-breakdown-total"' : '' ) . '><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( $row[1] ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	/**
	 * Live/delayed badge ([sar_zar_status]).
	 *
	 * @param array<string,mixed> $atts Attributes.
	 * @return string
	 */
	public static function status( array $atts ) {
		$atts  = array_merge(
			array(
				'feeds' => '',
				'class' => '',
			),
			$atts
		);
		$feeds = self::feed_list( $atts['feeds'] );
		$live  = self::is_fresh( $feeds );
		Sar_Assets::enqueue_style();
		$classes = array_merge( array( 'sar-status', $live ? 'sar-status-live' : 'sar-status-delayed' ), self::extra_classes( $atts['class'] ) );
		return '<span class="' . esc_attr( implode( ' ', $classes ) ) . '" data-sar-status="' . esc_attr( implode( ',', $feeds ) ) . '"><span class="sar-status-dot" aria-hidden="true"></span><span class="sar-status-text">'
			. esc_html( $live ? __( 'Live', 'sar-zar' ) : __( 'Delayed', 'sar-zar' ) ) . '</span></span>';
	}

	/**
	 * Whether all given feeds are fresh (not stale, fetched within 2× interval + 60 s).
	 *
	 * @param string[] $feeds Feed keys.
	 * @return bool
	 */
	public static function is_fresh( array $feeds ) {
		$plugin = self::plugin();
		foreach ( $feeds as $key ) {
			$feed    = $plugin->feeds()->get( $key );
			$reading = $plugin->store()->reading( $key );
			if ( ! $feed || ! $reading || ! empty( $reading['stale'] ) ) {
				return false;
			}
			if ( empty( $feed['manual_override'] ) && ( time() - (int) $reading['fetched_ts'] ) > ( 2 * (int) $feed['interval'] + 60 ) ) {
				return false;
			}
		}
		return ! empty( $feeds );
	}
}
