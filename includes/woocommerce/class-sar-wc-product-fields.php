<?php
/**
 * Product edit panel, list column, bulk action and category profit field.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI for per-product Sar-Zar pricing.
 */
class Sar_Wc_Product_Fields {

	const FIELDS = array( 'weight', 'karat', 'wage', 'profit', 'extra' );

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'variation_fields' ), 20, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 20, 2 );
		add_filter( 'manage_edit-product_columns', array( $this, 'column' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'column_content' ), 20, 2 );
		add_filter( 'bulk_actions-edit-product', array( $this, 'bulk_action' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( $this, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
		add_action( 'product_cat_add_form_fields', array( $this, 'cat_add_field' ) );
		add_action( 'product_cat_edit_form_fields', array( $this, 'cat_edit_field' ) );
		add_action( 'created_product_cat', array( $this, 'save_cat' ) );
		add_action( 'edited_product_cat', array( $this, 'save_cat' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	/**
	 * Enqueues the panel script on product screens.
	 *
	 * @param string $hook Hook.
	 * @return void
	 */
	public function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->id || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_script( 'sar-zar-product', Sar_Assets::url( 'js/admin-product', 'js' ), array( 'wp-api-fetch', 'wp-i18n' ), SAR_ZAR_VERSION, true );
		wp_set_script_translations( 'sar-zar-product', 'sar-zar', SAR_ZAR_DIR . 'languages' );
		wp_enqueue_style( 'sar-zar-admin', Sar_Assets::url( 'css/admin', 'css' ), array(), SAR_ZAR_VERSION );
	}

	/**
	 * Adds the "Sar-Zar" product data tab.
	 *
	 * @param array<string,array<string,mixed>> $tabs Tabs.
	 * @return array<string,array<string,mixed>>
	 */
	public function tab( $tabs ) {
		$tabs['sar_zar'] = array(
			'label'    => __( 'Sar-Zar', 'sar-zar' ),
			'target'   => 'sar_zar_product_data',
			'class'    => array(),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * Labels of the override fields.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private function labels() {
		return array(
			'weight' => array( __( 'Weight (grams)', 'sar-zar' ), __( 'Leave empty to use the product weight.', 'sar-zar' ) ),
			'karat'  => array( __( 'Karat', 'sar-zar' ), __( 'Leave empty to use the attribute/default karat.', 'sar-zar' ) ),
			'wage'   => array( __( 'Wage %', 'sar-zar' ), __( 'Leave empty to use the default wage.', 'sar-zar' ) ),
			'profit' => array( __( 'Profit %', 'sar-zar' ), __( 'Leave empty to use the category/default profit.', 'sar-zar' ) ),
			'extra'  => array( __( 'Extra amount (Toman)', 'sar-zar' ), __( 'Fixed amount added to the price, e.g. stones.', 'sar-zar' ) ),
		);
	}

	/**
	 * Renders the panel.
	 *
	 * @return void
	 */
	public function panel() {
		global $post;
		$product = $post ? wc_get_product( $post->ID ) : null;
		echo '<div id="sar_zar_product_data" class="panel woocommerce_options_panel hidden" data-sar-product="' . esc_attr( (string) ( $post ? $post->ID : 0 ) ) . '">';
		echo '<div class="options_group">';
		woocommerce_wp_select(
			array(
				'id'          => '_sar_zar_enabled',
				'label'       => __( 'Automatic pricing', 'sar-zar' ),
				'options'     => array(
					''    => 'all' === Sar_Wc_Settings::get( 'scope' ) ? __( 'Default (on when the product has a weight)', 'sar-zar' ) : __( 'Default (off)', 'sar-zar' ),
					'yes' => __( 'On', 'sar-zar' ),
					'no'  => __( 'Off', 'sar-zar' ),
				),
				'value'       => $product ? (string) $product->get_meta( '_sar_zar_enabled', true, 'edit' ) : '',
				'desc_tip'    => true,
				'description' => __( 'Price this product from weight × live gold rate.', 'sar-zar' ),
			)
		);
		foreach ( $this->labels() as $field => $label ) {
			woocommerce_wp_text_input(
				array(
					'id'                => '_sar_zar_' . $field,
					'label'             => $label[0],
					'value'             => $product ? (string) $product->get_meta( '_sar_zar_' . $field, true, 'edit' ) : '',
					'desc_tip'          => true,
					'description'       => $label[1],
					'custom_attributes' => array(
						'inputmode'         => 'decimal',
						'data-sar-override' => $field,
					),
				)
			);
		}
		echo '</div><div class="options_group sar-product-preview"><p class="form-field"><strong>' . esc_html__( 'Price preview', 'sar-zar' ) . '</strong></p><div class="sar-product-breakdown" aria-live="polite"><p>' . esc_html__( 'Loading…', 'sar-zar' ) . '</p></div>';
		if ( ! Sar_Wc_Settings::get( 'enabled' ) ) {
			echo '<p class="description">' . esc_html__( 'Automatic pricing is turned off in Sar-Zar → WooCommerce; this is only a preview.', 'sar-zar' ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * Saves the panel (nonce verified by WooCommerce before this hook).
	 *
	 * @param WC_Product $product Product.
	 * @return void
	 */
	public function save_product( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies woocommerce_meta_nonce before woocommerce_admin_process_product_object.
		$flag = isset( $_POST['_sar_zar_enabled'] ) ? sanitize_key( wp_unslash( $_POST['_sar_zar_enabled'] ) ) : '';
		$product->update_meta_data( '_sar_zar_enabled', in_array( $flag, array( 'yes', 'no' ), true ) ? $flag : '' );
		foreach ( self::FIELDS as $field ) {
			$raw = isset( $_POST[ '_sar_zar_' . $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ '_sar_zar_' . $field ] ) ) : '';
			$this->store_number( $product, $field, $raw );
		}
		// phpcs:enable
		if ( Sar_Wc_Settings::get( 'enabled' ) && 'stored' === Sar_Wc_Settings::get( 'mode' ) && ! $product->is_type( 'variable' ) ) {
			$breakdown = Sar_Wc_Pricing::instance()->breakdown( $product );
			if ( null !== $breakdown ) {
				$product->set_regular_price( (string) $breakdown['store_price'] );
			}
		}
	}

	/**
	 * Stores a normalized number meta (empty removes it).
	 *
	 * @param WC_Product $product Product.
	 * @param string     $field   Field.
	 * @param string     $raw     Raw.
	 * @return void
	 */
	private function store_number( $product, $field, $raw ) {
		$number = Sar_Mapper::to_number( $raw );
		if ( 'karat' === $field && '' !== $raw ) {
			$number = Sar_Pricing::parse_karat( $raw );
		}
		if ( null === $number || $number < 0 ) {
			$product->delete_meta_data( '_sar_zar_' . $field );
		} else {
			$product->update_meta_data( '_sar_zar_' . $field, (string) $number );
		}
	}

	/**
	 * Variation fields (weight and karat overrides).
	 *
	 * @param int     $loop           Index.
	 * @param array   $variation_data Data.
	 * @param WP_Post $variation      Variation post.
	 * @return void
	 */
	public function variation_fields( $loop, $variation_data, $variation ) {
		unset( $variation_data );
		$labels = $this->labels();
		foreach ( array( 'weight', 'karat', 'wage' ) as $i => $field ) {
			woocommerce_wp_text_input(
				array(
					'id'            => '_sar_zar_' . $field . '_' . $loop,
					'name'          => '_sar_zar_' . $field . '[' . $loop . ']',
					/* translators: %s: field label. */
					'label'         => sprintf( __( 'Sar-Zar: %s', 'sar-zar' ), $labels[ $field ][0] ),
					'value'         => (string) get_post_meta( $variation->ID, '_sar_zar_' . $field, true ),
					'wrapper_class' => 'form-row ' . ( 0 === $i % 2 ? 'form-row-first' : 'form-row-last' ),
					'desc_tip'      => true,
					'description'   => $labels[ $field ][1],
				)
			);
		}
	}

	/**
	 * Saves variation overrides (nonce verified by WooCommerce's save-variations AJAX).
	 *
	 * @param int $variation_id Variation id.
	 * @param int $i            Index.
	 * @return void
	 */
	public function save_variation( $variation_id, $i ) {
		$variation = wc_get_product( $variation_id );
		if ( ! $variation ) {
			return;
		}
		foreach ( array( 'weight', 'karat', 'wage' ) as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checks the save-variations nonce.
			$raw = isset( $_POST[ '_sar_zar_' . $field ][ $i ] ) ? sanitize_text_field( wp_unslash( $_POST[ '_sar_zar_' . $field ][ $i ] ) ) : '';
			$this->store_number( $variation, $field, $raw );
		}
		$variation->save();
	}

	/**
	 * Adds the list column.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public function column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'price' === $key ) {
				$out['sar_zar'] = __( 'Sar-Zar', 'sar-zar' );
			}
		}
		if ( ! isset( $out['sar_zar'] ) ) {
			$out['sar_zar'] = __( 'Sar-Zar', 'sar-zar' );
		}
		return $out;
	}

	/**
	 * List column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post id.
	 * @return void
	 */
	public function column_content( $column, $post_id ) {
		if ( 'sar_zar' !== $column ) {
			return;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}
		$pricing = Sar_Wc_Pricing::instance();
		$on      = $pricing->is_enabled( $product );
		$target  = $product;
		if ( $product->is_type( 'variable' ) ) {
			$children = $product->get_children();
			$first    = $children ? wc_get_product( $children[0] ) : null;
			$target   = $first ? $first : $product;
		}
		$in = $pricing->inputs( $target );
		echo '<span class="sar-chip ' . ( $on ? 'sar-chip-ok' : 'sar-chip-off' ) . '">' . esc_html( $on ? __( 'Auto', 'sar-zar' ) : __( 'Off', 'sar-zar' ) ) . '</span><br />';
		if ( null === $in['weight'] ) {
			echo '<small>' . esc_html__( 'No weight', 'sar-zar' ) . '</small>';
		} else {
			/* translators: 1: weight in grams, 2: karat. */
			echo '<small>' . esc_html( sprintf( __( '%1$s g · %2$s k', 'sar-zar' ), Sar_Format::number( $in['weight'], array( 'decimals' => 3 ) ), Sar_Format::number( $in['karat'], array( 'decimals' => 1 ) ) ) ) . '</small>';
		}
	}

	/**
	 * Adds the bulk action.
	 *
	 * @param array<string,string> $actions Actions.
	 * @return array<string,string>
	 */
	public function bulk_action( $actions ) {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			$actions['sar_zar_recalc'] = __( 'Recalculate with Sar-Zar', 'sar-zar' );
		}
		return $actions;
	}

	/**
	 * Handles the bulk action (core verifies the bulk-posts nonce).
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $ids      Post ids.
	 * @return string
	 */
	public function handle_bulk( $redirect, $action, $ids ) {
		if ( 'sar_zar_recalc' !== $action || ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect;
		}
		$count = 0;
		foreach ( array_slice( array_map( 'intval', (array) $ids ), 0, 200 ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$res    = Sar_Wc_Recalc::instance()->apply( $product );
				$count += $res['updated'];
			}
		}
		return add_query_arg( 'sar_zar_recalced', $count, $redirect );
	}

	/**
	 * Bulk result notice.
	 *
	 * @return void
	 */
	public function bulk_notice() {
		if ( ! isset( $_GET['sar_zar_recalced'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			return;
		}
		$count = absint( $_GET['sar_zar_recalced'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		/* translators: %d: number of updated prices. */
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( Sar_Format::to_persian_digits_if( sprintf( _n( 'Sar-Zar updated %d price.', 'Sar-Zar updated %d prices.', $count, 'sar-zar' ), $count ) ) ) . '</p></div>';
	}

	/**
	 * Category profit field (add screen).
	 *
	 * @return void
	 */
	public function cat_add_field() {
		wp_nonce_field( 'sar_zar_cat', 'sar_zar_cat_nonce' );
		echo '<div class="form-field"><label for="sar_zar_profit">' . esc_html__( 'Sar-Zar profit %', 'sar-zar' ) . '</label><input type="text" inputmode="decimal" name="sar_zar_profit" id="sar_zar_profit" value="" /><p>' . esc_html__( 'Profit percentage for products in this category (overrides the default).', 'sar-zar' ) . '</p></div>';
	}

	/**
	 * Category profit field (edit screen).
	 *
	 * @param WP_Term $term Term.
	 * @return void
	 */
	public function cat_edit_field( $term ) {
		$value = (string) get_term_meta( $term->term_id, 'sar_zar_profit', true );
		echo '<tr class="form-field"><th scope="row"><label for="sar_zar_profit">' . esc_html__( 'Sar-Zar profit %', 'sar-zar' ) . '</label></th><td>';
		wp_nonce_field( 'sar_zar_cat', 'sar_zar_cat_nonce' );
		echo '<input type="text" inputmode="decimal" name="sar_zar_profit" id="sar_zar_profit" value="' . esc_attr( $value ) . '" /><p class="description">' . esc_html__( 'Profit percentage for products in this category (overrides the default).', 'sar-zar' ) . '</p></td></tr>';
	}

	/**
	 * Saves the category field.
	 *
	 * @param int $term_id Term id.
	 * @return void
	 */
	public function save_cat( $term_id ) {
		if ( ! isset( $_POST['sar_zar_cat_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sar_zar_cat_nonce'] ) ), 'sar_zar_cat' ) || ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		$raw    = isset( $_POST['sar_zar_profit'] ) ? sanitize_text_field( wp_unslash( $_POST['sar_zar_profit'] ) ) : '';
		$number = Sar_Mapper::to_number( $raw );
		if ( null === $number ) {
			delete_term_meta( $term_id, 'sar_zar_profit' );
		} else {
			update_term_meta( $term_id, 'sar_zar_profit', (string) $number );
		}
	}
}
