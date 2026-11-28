<?php
/**
 * WooCommerce pricing settings (readable without WooCommerce).
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, sanitizes and renders the `sar_zar_wc` option.
 */
class Sar_Wc_Settings {

	const OPTION = 'sar_zar_wc';

	/**
	 * Request cache.
	 *
	 * @var array<string,mixed>|null
	 */
	private static $cache;

	/**
	 * Defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'enabled'            => 0,
			'mode'               => 'stored',
			'scope'              => 'enabled',
			'feed'               => 'gold18',
			'base_karat'         => 18,
			'karat_feeds'        => '',
			'weight_source'      => 'wc',
			'weight_meta'        => '',
			'karat_source'       => 'default',
			'karat_attribute'    => 'pa_عیار-طلا',
			'karat_meta'         => '',
			'default_karat'      => 18,
			'wage_enabled'       => 0,
			'wage_source'        => 'meta',
			'wage_attribute'     => '',
			'wage_meta'          => '',
			'default_wage'       => 0,
			'profit_enabled'     => 0,
			'default_profit'     => 0,
			'tax_enabled'        => 0,
			'tax_pct'            => 9,
			'extras_enabled'     => 0,
			'extras_meta'        => '',
			'rounding_step'      => 10000,
			'rounding_dir'       => 'up',
			'threshold_pct'      => 0.5,
			'min_gap_minutes'    => 10,
			'quiet_hours'        => '',
			'batch_size'         => 50,
			'price_lock_minutes' => 0,
			'currency'           => 'auto',
		);
	}

	/**
	 * All settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Saves settings.
	 *
	 * @param array<string,mixed> $raw Raw (unslashed) values.
	 * @return void
	 */
	public static function update( array $raw ) {
		update_option( self::OPTION, self::sanitize( $raw ), false );
		self::$cache = null;
	}

	/**
	 * Clears the cache.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache = null;
	}

	/**
	 * Float from (possibly Persian) input.
	 *
	 * @param array<string,mixed> $raw     Raw.
	 * @param string              $key     Key.
	 * @param float               $min     Min.
	 * @param float               $max     Max.
	 * @param float               $default_value Default.
	 * @return float
	 */
	private static function float_range( array $raw, $key, $min, $max, $default_value ) {
		$n = isset( $raw[ $key ] ) ? Sar_Mapper::to_number( (string) $raw[ $key ] ) : null;
		if ( null === $n ) {
			return (float) $default_value;
		}
		return max( $min, min( $max, $n ) );
	}

	/**
	 * Sanitizes settings.
	 *
	 * @param array<string,mixed> $raw Raw.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $raw ) {
		$d   = self::defaults();
		$out = array();
		foreach ( array( 'enabled', 'wage_enabled', 'profit_enabled', 'tax_enabled', 'extras_enabled' ) as $flag ) {
			$out[ $flag ] = empty( $raw[ $flag ] ) ? 0 : 1;
		}
		$out['mode']          = Sar_Settings::choice( $raw, 'mode', array( 'stored', 'live' ), $d['mode'] );
		$out['scope']         = Sar_Settings::choice( $raw, 'scope', array( 'enabled', 'all' ), $d['scope'] );
		$out['feed']          = isset( $raw['feed'] ) && '' !== sanitize_key( (string) $raw['feed'] ) ? sanitize_key( (string) $raw['feed'] ) : $d['feed'];
		$out['base_karat']    = self::float_range( $raw, 'base_karat', 1, 24, 18 );
		$out['weight_source'] = Sar_Settings::choice( $raw, 'weight_source', array( 'wc', 'meta' ), $d['weight_source'] );
		$out['karat_source']  = Sar_Settings::choice( $raw, 'karat_source', array( 'attribute', 'meta', 'default' ), $d['karat_source'] );
		$out['wage_source']   = Sar_Settings::choice( $raw, 'wage_source', array( 'meta', 'attribute', 'default' ), $d['wage_source'] );
		$out['rounding_dir']  = Sar_Settings::choice( $raw, 'rounding_dir', array( 'up', 'down', 'nearest' ), $d['rounding_dir'] );
		$out['currency']      = Sar_Settings::choice( $raw, 'currency', array( 'auto', 'toman', 'rial', 'hezar_toman', 'hezar_rial' ), $d['currency'] );

		foreach ( array( 'weight_meta', 'karat_meta', 'wage_meta', 'extras_meta' ) as $meta ) {
			$out[ $meta ] = isset( $raw[ $meta ] ) ? substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $raw[ $meta ] ), 0, 64 ) : '';
		}
		foreach ( array( 'karat_attribute', 'wage_attribute' ) as $attr ) {
			$out[ $attr ] = isset( $raw[ $attr ] ) ? substr( sanitize_title( (string) $raw[ $attr ] ), 0, 64 ) : '';
			if ( '' !== $out[ $attr ] ) {
				$out[ $attr ] = rawurldecode( $out[ $attr ] );
			}
		}

		$out['default_karat']      = self::float_range( $raw, 'default_karat', 1, 24, 18 );
		$out['default_wage']       = self::float_range( $raw, 'default_wage', 0, 1000, 0 );
		$out['default_profit']     = self::float_range( $raw, 'default_profit', 0, 1000, 0 );
		$out['tax_pct']            = self::float_range( $raw, 'tax_pct', 0, 100, 9 );
		$out['rounding_step']      = self::float_range( $raw, 'rounding_step', 0, 1e12, 10000 );
		$out['threshold_pct']      = self::float_range( $raw, 'threshold_pct', 0, 100, 0.5 );
		$out['min_gap_minutes']    = (int) self::float_range( $raw, 'min_gap_minutes', 0, 1440, 10 );
		$quiet                     = isset( $raw['quiet_hours'] ) ? sanitize_text_field( (string) $raw['quiet_hours'] ) : '';
		$out['quiet_hours']        = null === Sar_Wc_Recalc::parse_quiet_hours( $quiet ) ? '' : Sar_Format::to_latin_digits( $quiet );
		$out['batch_size']         = (int) self::float_range( $raw, 'batch_size', 5, 500, 50 );
		$out['price_lock_minutes'] = (int) self::float_range( $raw, 'price_lock_minutes', 0, 1440, 0 );

		$pairs = array();
		$text  = isset( $raw['karat_feeds'] ) ? Sar_Format::to_latin_digits( (string) $raw['karat_feeds'] ) : '';
		foreach ( preg_split( '/[\r\n,]+/', $text ) as $line ) {
			if ( preg_match( '/^\s*(\d+(?:\.\d+)?)\s*[:=]\s*([a-z0-9_\-]+)\s*$/', strtolower( $line ), $m ) ) {
				$pairs[] = ( (float) $m[1] + 0 ) . ':' . $m[2];
			}
		}
		$out['karat_feeds'] = implode( "\n", $pairs );
		return $out;
	}

	/**
	 * Karat => feed map.
	 *
	 * @return array<string,string>
	 */
	public static function karat_feed_map() {
		$map = array();
		foreach ( explode( "\n", (string) self::get( 'karat_feeds' ) ) as $line ) {
			$parts = explode( ':', $line );
			if ( 2 === count( $parts ) ) {
				$map[ (string) (float) $parts[0] ] = $parts[1];
			}
		}
		return $map;
	}

	/**
	 * Renders the WooCommerce tab.
	 *
	 * @param Sar_Admin_Pages $p Page helper.
	 * @return void
	 */
	public static function render_admin( Sar_Admin_Pages $p ) {
		$s     = self::all();
		$feeds = array();
		foreach ( Sar_Plugin::instance()->feeds()->all() as $key => $feed ) {
			$feeds[ $key ] = Sar_Plugin::instance()->feeds()->label( $key ) . ' (' . $key . ')';
		}

		$p->open_form( 'sar_zar_save_wc' );
		echo '<table class="form-table" role="presentation"><tbody>';
		$p->field_row( 'sar-w-enabled', __( 'Automatic pricing', 'sar-zar' ), $p->field_checkbox( 'sar-w-enabled', 'wc[enabled]', ! empty( $s['enabled'] ), __( 'Price products by weight and the live gold rate', 'sar-zar' ) ) );
		$p->field_row(
			'sar-w-mode',
			__( 'Mode', 'sar-zar' ),
			$p->field_select(
				'sar-w-mode',
				'wc[mode]',
				array(
					'stored' => __( 'Stored: write prices to products when the rate changes (recommended)', 'sar-zar' ),
					'live'   => __( 'Live: calculate prices on every page view', 'sar-zar' ),
				),
				$s['mode']
			),
			__( 'Stored mode updates products in background batches and works with every theme, filter and feed plugin.', 'sar-zar' )
		);
		$p->field_row(
			'sar-w-scope',
			__( 'Products', 'sar-zar' ),
			$p->field_select(
				'sar-w-scope',
				'wc[scope]',
				array(
					'enabled' => __( 'Only products where Sar-Zar pricing is turned on', 'sar-zar' ),
					'all'     => __( 'All products with a weight (unless turned off per product)', 'sar-zar' ),
				),
				$s['scope']
			)
		);
		$p->field_row( 'sar-w-feed', __( 'Gold rate feed', 'sar-zar' ), $p->field_select( 'sar-w-feed', 'wc[feed]', $feeds, $s['feed'] ), __( 'Price per gram of the base karat, usually gold18.', 'sar-zar' ) );
		$p->field_row( 'sar-w-basek', __( 'Base karat of the feed', 'sar-zar' ), $p->field_input( 'sar-w-basek', 'wc[base_karat]', $s['base_karat'], 'number', 'min="1" max="24" step="0.1" class="small-text"' ), __( 'Rate for karat K = rate × K ÷ base karat.', 'sar-zar' ) );
		$p->field_row( 'sar-w-kfeeds', __( 'Karat-specific feeds', 'sar-zar' ), '<textarea id="sar-w-kfeeds" name="wc[karat_feeds]" rows="2" class="regular-text code" dir="ltr" placeholder="24:gold24">' . esc_textarea( $s['karat_feeds'] ) . '</textarea>', __( 'Optional, one "karat:feed" per line, e.g. 24:gold24.', 'sar-zar' ) );

		$p->field_row(
			'sar-w-wsrc',
			__( 'Weight source', 'sar-zar' ),
			$p->field_select(
				'sar-w-wsrc',
				'wc[weight_source]',
				array(
					'wc'   => __( 'WooCommerce weight field (converted to grams)', 'sar-zar' ),
					'meta' => __( 'Custom meta key (grams)', 'sar-zar' ),
				),
				$s['weight_source']
			) . ' ' . $p->field_input( 'sar-w-wmeta', 'wc[weight_meta]', $s['weight_meta'], 'text', 'class="regular-text code" dir="ltr" placeholder="_weight_gram" aria-label="' . esc_attr__( 'Weight meta key', 'sar-zar' ) . '"' )
		);
		$p->field_row(
			'sar-w-ksrc',
			__( 'Karat source', 'sar-zar' ),
			$p->field_select(
				'sar-w-ksrc',
				'wc[karat_source]',
				array(
					'default'   => __( 'Default karat', 'sar-zar' ),
					'attribute' => __( 'Product attribute', 'sar-zar' ),
					'meta'      => __( 'Meta key', 'sar-zar' ),
				),
				$s['karat_source']
			) . ' ' . $p->field_input( 'sar-w-kattr', 'wc[karat_attribute]', $s['karat_attribute'], 'text', 'class="regular-text code" placeholder="pa_عیار-طلا" aria-label="' . esc_attr__( 'Karat attribute', 'sar-zar' ) . '"' )
			. ' ' . $p->field_input( 'sar-w-kmeta', 'wc[karat_meta]', $s['karat_meta'], 'text', 'class="regular-text code" dir="ltr" placeholder="_karat" aria-label="' . esc_attr__( 'Karat meta key', 'sar-zar' ) . '"' ),
			__( 'Values like 18, 21, 24, ۱۸ or 750 are understood.', 'sar-zar' )
		);
		$p->field_row( 'sar-w-dkarat', __( 'Default karat', 'sar-zar' ), $p->field_input( 'sar-w-dkarat', 'wc[default_karat]', $s['default_karat'], 'number', 'min="1" max="24" step="0.1" class="small-text"' ) );

		$p->field_row(
			'sar-w-wage',
			__( 'Wage', 'sar-zar' ),
			$p->field_checkbox( 'sar-w-wage', 'wc[wage_enabled]', ! empty( $s['wage_enabled'] ), __( 'Add wage', 'sar-zar' ) ) . '<br />'
			. $p->field_select(
				'sar-w-wagesrc',
				'wc[wage_source]',
				array(
					'meta'      => __( 'Per-product value, else default', 'sar-zar' ),
					'attribute' => __( 'Product attribute, else default', 'sar-zar' ),
					'default'   => __( 'Default for all products', 'sar-zar' ),
				),
				$s['wage_source']
			) . ' ' . $p->field_input( 'sar-w-wageattr', 'wc[wage_attribute]', $s['wage_attribute'], 'text', 'class="regular-text code" placeholder="pa_اجرت" aria-label="' . esc_attr__( 'Wage attribute', 'sar-zar' ) . '"' )
			. ' ' . $p->field_input( 'sar-w-wagemeta', 'wc[wage_meta]', $s['wage_meta'], 'text', 'class="regular-text code" dir="ltr" placeholder="_wage" aria-label="' . esc_attr__( 'Wage meta key', 'sar-zar' ) . '"' )
			. '<br /><label for="sar-w-dwage">' . esc_html__( 'Default wage %', 'sar-zar' ) . '</label> ' . $p->field_input( 'sar-w-dwage', 'wc[default_wage]', $s['default_wage'], 'number', 'min="0" step="0.01" class="small-text"' ),
			__( 'wage = gold value × wage %', 'sar-zar' )
		);
		$p->field_row(
			'sar-w-profit',
			__( 'Profit', 'sar-zar' ),
			$p->field_checkbox( 'sar-w-profit', 'wc[profit_enabled]', ! empty( $s['profit_enabled'] ), __( 'Add profit', 'sar-zar' ) ) . '<br /><label for="sar-w-dprofit">' . esc_html__( 'Default profit %', 'sar-zar' ) . '</label> '
			. $p->field_input( 'sar-w-dprofit', 'wc[default_profit]', $s['default_profit'], 'number', 'min="0" step="0.01" class="small-text"' ),
			__( 'profit = (gold value + wage) × profit %. Can be set per product or per product category.', 'sar-zar' )
		);
		$p->field_row(
			'sar-w-tax',
			__( 'Tax', 'sar-zar' ),
			$p->field_checkbox( 'sar-w-tax', 'wc[tax_enabled]', ! empty( $s['tax_enabled'] ), __( 'Add tax', 'sar-zar' ) ) . '<br /><label for="sar-w-taxpct">' . esc_html__( 'Tax %', 'sar-zar' ) . '</label> '
			. $p->field_input( 'sar-w-taxpct', 'wc[tax_pct]', $s['tax_pct'], 'number', 'min="0" max="100" step="0.01" class="small-text"' ),
			__( 'tax = (wage + profit) × tax % (Iranian gold union formula).', 'sar-zar' )
		);
		$p->field_row(
			'sar-w-extras',
			__( 'Fixed extras', 'sar-zar' ),
			$p->field_checkbox( 'sar-w-extras', 'wc[extras_enabled]', ! empty( $s['extras_enabled'] ), __( 'Add a fixed amount from a meta key (e.g. stone price, Toman)', 'sar-zar' ) ) . '<br />'
			. $p->field_input( 'sar-w-extrasmeta', 'wc[extras_meta]', $s['extras_meta'], 'text', 'class="regular-text code" dir="ltr" placeholder="_stone_price" aria-label="' . esc_attr__( 'Extras meta key', 'sar-zar' ) . '"' ),
			__( 'The per-product "extra amount" field of the Sar-Zar panel is always added.', 'sar-zar' )
		);
		$p->field_row(
			'sar-w-round',
			__( 'Rounding', 'sar-zar' ),
			$p->field_input( 'sar-w-round', 'wc[rounding_step]', $s['rounding_step'], 'number', 'min="0" step="1" class="regular-text"' ) . ' '
			. $p->field_select(
				'sar-w-rounddir',
				'wc[rounding_dir]',
				array(
					'up'      => __( 'Round up', 'sar-zar' ),
					'down'    => __( 'Round down', 'sar-zar' ),
					'nearest' => __( 'Round to nearest', 'sar-zar' ),
				),
				$s['rounding_dir']
			),
			__( 'Step in Toman (e.g. 1000, 10000, 50000). Example: 236,282,507 rounded up to 10,000 = 236,290,000. 0 disables.', 'sar-zar' )
		);
		$p->field_row(
			'sar-w-currency',
			__( 'Store currency', 'sar-zar' ),
			$p->field_select(
				'sar-w-currency',
				'wc[currency]',
				array(
					'auto'        => __( 'Detect automatically', 'sar-zar' ),
					'toman'       => __( 'Toman', 'sar-zar' ),
					'rial'        => __( 'Rial', 'sar-zar' ),
					'hezar_toman' => __( 'Thousand Toman', 'sar-zar' ),
					'hezar_rial'  => __( 'Thousand Rial', 'sar-zar' ),
				),
				$s['currency']
			),
			/* translators: %s: detected unit label. */
			sprintf( __( 'Detected: %s', 'sar-zar' ), class_exists( 'Sar_Wc_Pricing' ) ? Sar_Wc_Pricing::unit_label( Sar_Wc_Pricing::store_unit( true ) ) : '' )
		);
		$p->field_row( 'sar-w-threshold', __( 'Update threshold (%)', 'sar-zar' ), $p->field_input( 'sar-w-threshold', 'wc[threshold_pct]', $s['threshold_pct'], 'number', 'min="0" step="0.01" class="small-text"' ), __( 'Stored mode: products are rewritten only when the rate moved more than this since the last update.', 'sar-zar' ) );
		$p->field_row( 'sar-w-gap', __( 'Minimum gap between recalculations (minutes)', 'sar-zar' ), $p->field_input( 'sar-w-gap', 'wc[min_gap_minutes]', $s['min_gap_minutes'], 'number', 'min="0" max="1440" class="small-text"' ), __( 'A new rate inside this gap is applied when the gap ends, so products are not rewritten many times an hour.', 'sar-zar' ) );
		$p->field_row( 'sar-w-quiet', __( 'Quiet hours', 'sar-zar' ), $p->field_input( 'sar-w-quiet', 'wc[quiet_hours]', $s['quiet_hours'], 'text', 'class="regular-text code" dir="ltr" placeholder="01:00-07:00"' ), __( 'Optional, site time. Recalculations that would start in this window wait until it ends.', 'sar-zar' ) );
		$p->field_row( 'sar-w-batch', __( 'Batch size', 'sar-zar' ), $p->field_input( 'sar-w-batch', 'wc[batch_size]', $s['batch_size'], 'number', 'min="5" max="500" class="small-text"' ) );
		$p->field_row( 'sar-w-lock', __( 'Cart price lock (minutes)', 'sar-zar' ), $p->field_input( 'sar-w-lock', 'wc[price_lock_minutes]', $s['price_lock_minutes'], 'number', 'min="0" max="1440" class="small-text"' ), __( 'Keep the price of an item for this many minutes after it is added to the cart. 0 = off.', 'sar-zar' ) );
		echo '</tbody></table>';
		submit_button( __( 'Save settings', 'sar-zar' ) );
		echo '</form>';

		if ( ! class_exists( 'Sar_Wc_Recalc' ) ) {
			return;
		}
		$status = Sar_Wc_Recalc::instance()->status();
		echo '<section class="sar-card sar-recalc" data-sar-recalc-box=""><h2>' . esc_html__( 'Recalculate prices', 'sar-zar' ) . '</h2>';
		echo '<p class="sar-recalc-status" role="status" aria-live="polite">' . esc_html( Sar_Wc_Recalc::describe_status( $status ) ) . '</p>';
		echo '<progress class="sar-progress" max="' . esc_attr( (string) max( 1, (int) $status['total'] ) ) . '" value="' . esc_attr( (string) (int) $status['done'] ) . '"></progress>';
		echo '<p><button type="button" class="button button-primary" data-sar-recalc="">' . esc_html__( 'Recalculate now', 'sar-zar' ) . '</button> <button type="button" class="button" data-sar-recalc-dry="">' . esc_html__( 'Dry run (first 100)', 'sar-zar' ) . '</button></p>';
		echo '<div class="sar-recalc-result" aria-live="polite"></div></section>';

		$missing = Sar_Wc_Recalc::instance()->missing_weight( 100 );
		echo '<section class="sar-card"><h2>' . esc_html__( 'Products skipped (no weight)', 'sar-zar' ) . '</h2>';
		if ( empty( $missing ) ) {
			echo '<p>' . esc_html__( 'Every product in scope has a weight.', 'sar-zar' ) . '</p>';
		} else {
			echo '<ul class="ul-disc">';
			foreach ( $missing as $row ) {
				echo '<li><a href="' . esc_url( (string) get_edit_post_link( $row['id'] ) ) . '">' . esc_html( $row['name'] ) . '</a> <code>#' . (int) $row['id'] . '</code></li>';
			}
			echo '</ul>';
		}
		echo '</section>';
	}
}
