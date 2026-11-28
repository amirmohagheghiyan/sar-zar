<?php
/**
 * WooCommerce product pricing.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Computes product prices from weight × live gold rate (+ wage, profit, tax, extras),
 * and filters price getters in live mode.
 */
class Sar_Wc_Pricing {

	/**
	 * Singleton.
	 *
	 * @var Sar_Wc_Pricing|null
	 */
	private static $instance;

	/**
	 * Per-request cache of breakdowns.
	 *
	 * @var array<int,array<string,float>|null>
	 */
	private $cache = array();

	/**
	 * Guard against recursion while reading prices.
	 *
	 * @var bool
	 */
	private $computing = false;

	/**
	 * Instance.
	 *
	 * @return Sar_Wc_Pricing
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Clears the request cache.
	 *
	 * @return void
	 */
	public function flush() {
		$this->cache = array();
	}

	/**
	 * Hooks for live mode and cart lock.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'sar_zar/price_updated', array( $this, 'flush' ) );
		if ( ! Sar_Wc_Settings::get( 'enabled' ) ) {
			return;
		}
		if ( 'live' === Sar_Wc_Settings::get( 'mode' ) ) {
			foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_get_regular_price', 'woocommerce_product_variation_get_price', 'woocommerce_product_variation_get_regular_price' ) as $hook ) {
				add_filter( $hook, array( $this, 'filter_price' ), 20, 2 );
			}
			add_filter( 'woocommerce_variation_prices_price', array( $this, 'filter_variation_price' ), 20, 3 );
			add_filter( 'woocommerce_variation_prices_regular_price', array( $this, 'filter_variation_price' ), 20, 3 );
			add_filter( 'woocommerce_get_variation_prices_hash', array( $this, 'variation_hash' ), 20, 3 );
		}
		if ( (int) Sar_Wc_Settings::get( 'price_lock_minutes' ) > 0 ) {
			add_filter( 'woocommerce_add_cart_item_data', array( $this, 'lock_price' ), 20, 3 );
			add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_locks' ), 20 );
		}
	}

	/**
	 * Store unit.
	 *
	 * @param bool $detect_only Ignore the setting and detect from the currency.
	 * @return string toman|rial|hezar_toman|hezar_rial
	 */
	public static function store_unit( $detect_only = false ) {
		$setting = (string) Sar_Wc_Settings::get( 'currency' );
		if ( ! $detect_only && 'auto' !== $setting ) {
			return $setting;
		}
		$currency = function_exists( 'get_woocommerce_currency' ) ? strtoupper( (string) get_woocommerce_currency() ) : 'IRT';
		switch ( $currency ) {
			case 'IRR':
				return 'rial';
			case 'IRHR':
				return 'hezar_rial';
			case 'IRHT':
				return 'hezar_toman';
			default:
				return 'toman';
		}
	}

	/**
	 * Translated label of a store unit.
	 *
	 * @param string $unit Unit.
	 * @return string
	 */
	public static function unit_label( $unit ) {
		$labels = array(
			'toman'       => __( 'Toman', 'sar-zar' ),
			'rial'        => __( 'Rial', 'sar-zar' ),
			'hezar_toman' => __( 'Thousand Toman', 'sar-zar' ),
			'hezar_rial'  => __( 'Thousand Rial', 'sar-zar' ),
		);
		return isset( $labels[ $unit ] ) ? $labels[ $unit ] : $unit;
	}

	/**
	 * Converts Toman to the store currency.
	 *
	 * @param float  $toman Amount in Toman.
	 * @param string $unit  Store unit.
	 * @return float
	 */
	public static function to_store( $toman, $unit = '' ) {
		$unit    = '' === $unit ? self::store_unit() : $unit;
		$factors = array(
			'toman'       => 1,
			'rial'        => 10,
			'hezar_toman' => 0.001,
			'hezar_rial'  => 0.01,
		);
		$factor  = isset( $factors[ $unit ] ) ? $factors[ $unit ] : 1;
		$value   = (float) $toman * $factor;
		return $factor < 1 ? round( $value, 3 ) : round( $value );
	}

	/**
	 * Converts the WooCommerce weight to grams.
	 *
	 * @param float  $weight Weight.
	 * @param string $unit   kg|g|lbs|oz.
	 * @return float
	 */
	public static function to_grams( $weight, $unit ) {
		switch ( strtolower( (string) $unit ) ) {
			case 'kg':
				return (float) $weight * 1000;
			case 'lbs':
				return (float) $weight * 453.59237;
			case 'oz':
				return (float) $weight * 28.349523125;
			default:
				return (float) $weight;
		}
	}

	/**
	 * Reads product meta, falling back to the parent for variations.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $key     Meta key.
	 * @return string
	 */
	private function meta( $product, $key ) {
		if ( '' === $key ) {
			return '';
		}
		$value = $product->get_meta( $key, true, 'edit' );
		if ( ( '' === $value || null === $value ) && $product->get_parent_id() ) {
			$value = get_post_meta( $product->get_parent_id(), $key, true );
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Reads an attribute value (variation attribute first, then the product/parent attribute).
	 *
	 * @param WC_Product $product   Product.
	 * @param string     $attribute Attribute name (e.g. pa_عیار-طلا).
	 * @return string
	 */
	private function attribute( $product, $attribute ) {
		if ( '' === $attribute ) {
			return '';
		}
		$value = $product->get_attribute( $attribute );
		if ( '' === $value && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
			$value  = $parent ? $parent->get_attribute( $attribute ) : '';
		}
		$value = (string) $value;
		// Multiple terms are joined by ", "; use the first.
		$parts = explode( ',', $value );
		return trim( (string) $parts[0] );
	}

	/**
	 * Whether Sar-Zar pricing applies to the product.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	public function is_enabled( $product ) {
		$flag = (string) $product->get_meta( '_sar_zar_enabled', true, 'edit' );
		if ( '' === $flag && $product->get_parent_id() ) {
			$flag = (string) get_post_meta( $product->get_parent_id(), '_sar_zar_enabled', true );
		}
		if ( 'yes' === $flag ) {
			return true;
		}
		if ( 'no' === $flag ) {
			return false;
		}
		return 'all' === Sar_Wc_Settings::get( 'scope' );
	}

	/**
	 * Resolves all formula inputs of a product.
	 *
	 * @param WC_Product          $product   Product.
	 * @param array<string,mixed> $overrides Unsaved overrides (weight, karat, wage, profit, extra).
	 * @return array<string,mixed>
	 */
	public function inputs( $product, array $overrides = array() ) {
		$s = Sar_Wc_Settings::all();

		// Weight in grams.
		$weight = isset( $overrides['weight'] ) && '' !== (string) $overrides['weight'] ? Sar_Mapper::to_number( (string) $overrides['weight'] ) : Sar_Mapper::to_number( $this->meta( $product, '_sar_zar_weight' ) );
		if ( null === $weight ) {
			if ( 'meta' === $s['weight_source'] ) {
				$weight = Sar_Mapper::to_number( $this->meta( $product, (string) $s['weight_meta'] ) );
			} else {
				$raw    = Sar_Mapper::to_number( (string) $product->get_weight() );
				$weight = null === $raw ? null : self::to_grams( $raw, (string) get_option( 'woocommerce_weight_unit', 'g' ) );
			}
		}

		// Karat.
		$karat = isset( $overrides['karat'] ) && '' !== (string) $overrides['karat'] ? Sar_Pricing::parse_karat( $overrides['karat'] ) : Sar_Pricing::parse_karat( $this->meta( $product, '_sar_zar_karat' ) );
		if ( null === $karat ) {
			if ( 'attribute' === $s['karat_source'] ) {
				$karat = Sar_Pricing::parse_karat( $this->attribute( $product, (string) $s['karat_attribute'] ) );
			} elseif ( 'meta' === $s['karat_source'] ) {
				$karat = Sar_Pricing::parse_karat( $this->meta( $product, (string) $s['karat_meta'] ) );
			}
		}
		if ( null === $karat ) {
			$karat = (float) $s['default_karat'];
		}

		// Wage %.
		$wage = isset( $overrides['wage'] ) && '' !== (string) $overrides['wage'] ? Sar_Mapper::to_number( (string) $overrides['wage'] ) : Sar_Mapper::to_number( $this->meta( $product, '_sar_zar_wage' ) );
		if ( null === $wage ) {
			if ( 'meta' === $s['wage_source'] && '' !== $s['wage_meta'] ) {
				$wage = Sar_Mapper::to_number( $this->meta( $product, (string) $s['wage_meta'] ) );
			} elseif ( 'attribute' === $s['wage_source'] ) {
				$wage = Sar_Mapper::to_number( $this->attribute( $product, (string) $s['wage_attribute'] ) );
			}
		}
		if ( null === $wage ) {
			$wage = (float) $s['default_wage'];
		}

		// Profit %: product, then category, then default.
		$profit = isset( $overrides['profit'] ) && '' !== (string) $overrides['profit'] ? Sar_Mapper::to_number( (string) $overrides['profit'] ) : Sar_Mapper::to_number( $this->meta( $product, '_sar_zar_profit' ) );
		if ( null === $profit ) {
			$profit = $this->category_profit( $product );
		}
		if ( null === $profit ) {
			$profit = (float) $s['default_profit'];
		}

		// Extras in Toman.
		$extra = isset( $overrides['extra'] ) && '' !== (string) $overrides['extra'] ? Sar_Mapper::to_number( (string) $overrides['extra'] ) : Sar_Mapper::to_number( $this->meta( $product, '_sar_zar_extra' ) );
		$extra = null === $extra ? 0.0 : $extra;
		if ( ! empty( $s['extras_enabled'] ) && '' !== $s['extras_meta'] ) {
			$more  = Sar_Mapper::to_number( $this->meta( $product, (string) $s['extras_meta'] ) );
			$extra = $extra + ( null === $more ? 0.0 : $more );
		}

		return array(
			'weight' => null === $weight ? null : (float) $weight,
			'karat'  => (float) $karat,
			'wage'   => (float) $wage,
			'profit' => (float) $profit,
			'extra'  => (float) $extra,
		);
	}

	/**
	 * Profit % from the product categories (term meta sar_zar_profit), highest wins.
	 *
	 * @param WC_Product $product Product.
	 * @return float|null
	 */
	private function category_profit( $product ) {
		$id    = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$terms = get_the_terms( $id, 'product_cat' );
		$best  = null;
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$value = Sar_Mapper::to_number( (string) get_term_meta( $term->term_id, 'sar_zar_profit', true ) );
				if ( null !== $value && ( null === $best || $value > $best ) ) {
					$best = $value;
				}
			}
		}
		return $best;
	}

	/**
	 * Rate per gram for a karat (Toman).
	 *
	 * @param float $karat Karat.
	 * @return array{rate:float,feed:string}|null
	 */
	public function rate_for( $karat ) {
		$plugin = Sar_Plugin::instance();
		$map    = Sar_Wc_Settings::karat_feed_map();
		$key    = (string) (float) $karat;
		if ( isset( $map[ $key ] ) ) {
			$reading = $plugin->store()->reading( $map[ $key ] );
			if ( $reading && $reading['value'] > 0 ) {
				return array(
					'rate' => (float) $reading['value'],
					'feed' => $map[ $key ],
				);
			}
		}
		$feed    = (string) Sar_Wc_Settings::get( 'feed' );
		$reading = $plugin->store()->reading( $feed );
		if ( ! $reading || $reading['value'] <= 0 ) {
			return null;
		}
		return array(
			'rate' => Sar_Pricing::rate_for_karat( (float) $reading['value'], (float) $karat, (float) Sar_Wc_Settings::get( 'base_karat' ) ),
			'feed' => $feed,
		);
	}

	/**
	 * Full price breakdown for a product (Toman), or null when not priced by Sar-Zar.
	 *
	 * @param WC_Product          $product   Product.
	 * @param array<string,mixed> $overrides Unsaved overrides (preview).
	 * @param bool                $force     Ignore the enabled flag (preview).
	 * @return array<string,mixed>|null
	 */
	public function breakdown( $product, array $overrides = array(), $force = false ) {
		if ( ! $product || $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) || $product->is_type( 'external' ) ) {
			return null;
		}
		$id        = (int) $product->get_id();
		$cacheable = empty( $overrides ) && ! $force;
		if ( $cacheable && array_key_exists( $id, $this->cache ) ) {
			return $this->cache[ $id ];
		}
		$result = null;
		if ( ( $force || ( Sar_Wc_Settings::get( 'enabled' ) && $this->is_enabled( $product ) ) ) ) {
			$in = $this->inputs( $product, $overrides );
			if ( null !== $in['weight'] && $in['weight'] > 0 ) {
				$rate = $this->rate_for( $in['karat'] );
				if ( null !== $rate ) {
					$s      = Sar_Wc_Settings::all();
					$result = Sar_Pricing::calculate(
						array(
							'weight'         => $in['weight'],
							'rate'           => $rate['rate'],
							'karat'          => $in['karat'],
							'wage_pct'       => $in['wage'],
							'profit_pct'     => $in['profit'],
							'tax_pct'        => (float) $s['tax_pct'],
							'extra'          => $in['extra'],
							'wage_enabled'   => ! empty( $s['wage_enabled'] ),
							'profit_enabled' => ! empty( $s['profit_enabled'] ),
							'tax_enabled'    => ! empty( $s['tax_enabled'] ),
							'rounding_step'  => (float) $s['rounding_step'],
							'rounding_dir'   => (string) $s['rounding_dir'],
						)
					);

					$result['wage_pct']    = ! empty( $s['wage_enabled'] ) ? $in['wage'] : 0;
					$result['profit_pct']  = ! empty( $s['profit_enabled'] ) ? $in['profit'] : 0;
					$result['tax_pct']     = ! empty( $s['tax_enabled'] ) ? (float) $s['tax_pct'] : 0;
					$result['feed']        = $rate['feed'];
					$result['store_unit']  = self::store_unit();
					$result['store_price'] = self::to_store( $result['total'], $result['store_unit'] );

					/**
					 * Filters a computed product price breakdown (amounts in Toman, store_price in store currency).
					 *
					 * @param array      $result  Breakdown.
					 * @param WC_Product $product Product.
					 */
					$result = apply_filters( 'sar_zar/product_price', $result, $product );
				}
			}
		}
		if ( $cacheable ) {
			$this->cache[ $id ] = $result;
		}
		return $result;
	}

	/**
	 * Live mode: price getters.
	 *
	 * @param mixed      $price   Price.
	 * @param WC_Product $product Product.
	 * @return mixed
	 */
	public function filter_price( $price, $product ) {
		if ( $this->computing || ! $product instanceof WC_Product ) {
			return $price;
		}
		if ( 'woocommerce_product_get_price' === current_filter() || 'woocommerce_product_variation_get_price' === current_filter() ) {
			// Keep an active sale price.
			$this->computing = true;
			$on_sale         = $product->is_on_sale( 'edit' );
			$this->computing = false;
			if ( $on_sale ) {
				return $price;
			}
		}
		$this->computing = true;
		$breakdown       = $this->breakdown( $product );
		$this->computing = false;
		return null === $breakdown ? $price : $breakdown['store_price'];
	}

	/**
	 * Live mode: cached variation price arrays.
	 *
	 * @param mixed      $price     Price.
	 * @param WC_Product $variation Variation.
	 * @param WC_Product $parent_product Parent.
	 * @return mixed
	 */
	public function filter_variation_price( $price, $variation, $parent_product ) {
		unset( $parent_product );
		if ( ! $variation instanceof WC_Product ) {
			return $price;
		}
		if ( 'woocommerce_variation_prices_price' === current_filter() && $variation->is_on_sale( 'edit' ) ) {
			return $price;
		}
		$breakdown = $this->breakdown( $variation );
		return null === $breakdown ? $price : $breakdown['store_price'];
	}

	/**
	 * Live mode: include the rates in the variation price cache hash.
	 *
	 * @param array<mixed> $hash       Hash parts.
	 * @param WC_Product   $product    Product.
	 * @param bool         $for_display For display.
	 * @return array<mixed>
	 */
	public function variation_hash( $hash, $product, $for_display ) {
		unset( $product, $for_display );
		$store   = Sar_Plugin::instance()->store();
		$reading = $store->reading( (string) Sar_Wc_Settings::get( 'feed' ) );
		$hash[]  = 'sar-zar-' . ( $reading ? $reading['value'] : 0 ) . '-' . md5( (string) wp_json_encode( Sar_Wc_Settings::all() ) );
		return $hash;
	}

	/**
	 * Cart lock: remember the price when an item is added.
	 *
	 * @param array<string,mixed> $data         Cart item data.
	 * @param int                 $product_id   Product id.
	 * @param int                 $variation_id Variation id.
	 * @return array<string,mixed>
	 */
	public function lock_price( $data, $product_id, $variation_id ) {
		$product = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( $product ) {
			$breakdown = $this->breakdown( $product );
			if ( null !== $breakdown ) {
				$data['sar_zar_lock'] = array(
					'price' => $breakdown['store_price'],
					'until' => time() + 60 * (int) Sar_Wc_Settings::get( 'price_lock_minutes' ),
				);
			}
		}
		return $data;
	}

	/**
	 * Cart lock: apply locked prices that have not expired.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return void
	 */
	public function apply_locks( $cart ) {
		if ( ! $cart instanceof WC_Cart ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['sar_zar_lock'] ) || ! isset( $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			if ( (int) $item['sar_zar_lock']['until'] >= time() ) {
				$item['data']->set_price( (string) $item['sar_zar_lock']['price'] );
			} else {
				unset( $cart->cart_contents[ $key ]['sar_zar_lock'] );
			}
		}
	}

	/**
	 * Admin preview (REST): breakdown with formatted amounts.
	 *
	 * @param int                 $product_id Product id.
	 * @param array<string,mixed> $overrides  Overrides.
	 * @return array<string,mixed>
	 */
	public function preview( $product_id, array $overrides ) {
		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			$product = new WC_Product_Simple();
		}
		$clean = array();
		foreach ( array( 'weight', 'karat', 'wage', 'profit', 'extra' ) as $key ) {
			$clean[ $key ] = isset( $overrides[ $key ] ) ? sanitize_text_field( (string) $overrides[ $key ] ) : '';
		}
		$in        = $this->inputs( $product, $clean );
		$breakdown = $this->breakdown( $product, $clean, true );
		if ( null === $breakdown ) {
			return array(
				'ok'      => false,
				'message' => null === $in['weight'] ? __( 'Enter a weight to see the price.', 'sar-zar' ) : __( 'The gold rate is not available yet.', 'sar-zar' ),
			);
		}
		$unit = $breakdown['store_unit'];
		$fmt  = static function ( $toman ) use ( $unit ) {
			return Sar_Format::number( self::to_store( $toman, $unit ), array( 'decimals' => in_array( $unit, array( 'hezar_toman', 'hezar_rial' ), true ) ? 3 : 0 ) ) . ' ' . self::unit_label( $unit );
		};
		$rows = array(
			__( 'Weight', 'sar-zar' )               => Sar_Format::number( $breakdown['weight'], array( 'decimals' => 3 ) ) . ' ' . __( 'grams', 'sar-zar' ),
			__( 'Karat', 'sar-zar' )                => Sar_Format::number( $breakdown['karat'], array( 'decimals' => 1 ) ),
			__( 'Rate per gram', 'sar-zar' )        => $fmt( $breakdown['rate'] ),
			__( 'Gold value', 'sar-zar' )           => $fmt( $breakdown['gold'] ),
			__( 'Wage', 'sar-zar' )                 => $fmt( $breakdown['wage'] ),
			__( 'Profit', 'sar-zar' )               => $fmt( $breakdown['profit'] ),
			__( 'Tax', 'sar-zar' )                  => $fmt( $breakdown['tax'] ),
			__( 'Extras (stones etc.)', 'sar-zar' ) => $fmt( $breakdown['extra'] ),
			__( 'Final price', 'sar-zar' )          => $fmt( $breakdown['total'] ),
		);
		return array(
			'ok'          => true,
			'rows'        => $rows,
			'store_price' => $breakdown['store_price'],
			'enabled'     => (bool) Sar_Wc_Settings::get( 'enabled' ),
		);
	}
}
