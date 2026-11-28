<?php
/**
 * Saves the rate and breakdown on order items.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores the pricing breakdown on each order line for accounting and shows it in the order admin.
 */
class Sar_Wc_Orders {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'save_item_meta' ), 20, 4 );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'show_item_meta' ), 20, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hidden_meta' ) );
	}

	/**
	 * Saves the breakdown on the order item.
	 *
	 * @param WC_Order_Item_Product $item          Item.
	 * @param string                $cart_item_key Cart key.
	 * @param array<string,mixed>   $values        Cart item.
	 * @param WC_Order              $order         Order.
	 * @return void
	 */
	public function save_item_meta( $item, $cart_item_key, $values, $order ) {
		unset( $cart_item_key, $order );
		if ( empty( $values['data'] ) || ! $values['data'] instanceof WC_Product ) {
			return;
		}
		$breakdown = Sar_Wc_Pricing::instance()->breakdown( $values['data'] );
		if ( null === $breakdown ) {
			return;
		}
		$keep = array( 'weight', 'karat', 'rate', 'gold', 'wage', 'profit', 'tax', 'extra', 'total', 'wage_pct', 'profit_pct', 'tax_pct', 'feed', 'store_unit', 'store_price' );
		$data = array_intersect_key( $breakdown, array_flip( $keep ) );
		if ( ! empty( $values['sar_zar_lock'] ) ) {
			$data['locked_price'] = (float) $values['sar_zar_lock']['price'];
		}
		$data['time'] = time();
		$item->add_meta_data( '_sar_zar_rate', $breakdown['rate'], true );
		$item->add_meta_data( '_sar_zar_breakdown', $data, true );
	}

	/**
	 * Shows the breakdown under the item in the order admin.
	 *
	 * @param int                $item_id Item id.
	 * @param WC_Order_Item|null $item    Item.
	 * @param WC_Product|null    $product Product.
	 * @return void
	 */
	public function show_item_meta( $item_id, $item, $product ) {
		unset( $item_id, $product );
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return;
		}
		$data = $item->get_meta( '_sar_zar_breakdown', true );
		if ( ! is_array( $data ) || empty( $data['rate'] ) ) {
			return;
		}
		$money = static function ( $toman ) {
			return Sar_Format::price(
				(float) $toman,
				array(
					'unit'  => 'toman',
					'label' => true,
				)
			);
		};
		echo '<div class="sar-order-breakdown"><strong>' . esc_html__( 'Sar-Zar pricing', 'sar-zar' ) . '</strong>: ';
		echo esc_html(
			sprintf(
				/* translators: 1: weight in grams, 2: karat, 3: rate per gram, 4: gold value, 5: wage, 6: profit, 7: tax, 8: total, 9: date. */
				__( '%1$s g, %2$s karat, rate %3$s/g – gold %4$s, wage %5$s, profit %6$s, tax %7$s, total %8$s (%9$s)', 'sar-zar' ),
				Sar_Format::number( (float) $data['weight'], array( 'decimals' => 3 ) ),
				Sar_Format::number( (float) $data['karat'], array( 'decimals' => 1 ) ),
				$money( $data['rate'] ),
				$money( $data['gold'] ),
				$money( $data['wage'] ),
				$money( $data['profit'] ),
				$money( $data['tax'] ),
				$money( $data['total'] ),
				isset( $data['time'] ) ? Sar_Format::date( (int) $data['time'], 'datetime' ) : ''
			)
		);
		echo '</div>';
	}

	/**
	 * Hides raw meta keys.
	 *
	 * @param string[] $keys Keys.
	 * @return string[]
	 */
	public function hidden_meta( $keys ) {
		$keys[] = '_sar_zar_rate';
		$keys[] = '_sar_zar_breakdown';
		return $keys;
	}
}
