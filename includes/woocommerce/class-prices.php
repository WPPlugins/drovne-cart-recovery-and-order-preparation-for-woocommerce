<?php
/**
 * Agreed prices of prepared carts.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The price comes from the database, never from the browser: the cart item carries only the IDs of the
 * prepared cart and of its line, and both must match the prepared cart this session opened through its link.
 * A product removed and added again is a new item without those IDs, so it has the shop price.
 */
final class Prices {

	public const ITEM_CART = 'drovne_crl_cart';
	public const ITEM_LINE = 'drovne_crl_line';

	/**
	 * Order item meta: the line was sold at an agreed price.
	 */
	public const META_AGREED = '_drovne_crl_agreed_price';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_before_calculate_totals', array( self::class, 'apply' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( self::class, 'item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( self::class, 'order_item' ), 10, 3 );
	}

	/**
	 * Cart item data that ties an item to a line with an agreed price.
	 *
	 * @param int                 $cart_id Prepared cart ID.
	 * @param array<string,mixed> $line    Line row.
	 * @return array<string,int>
	 */
	public static function item_data_for( int $cart_id, array $line ): array {
		if ( null === $line['agreed_price_minor'] ) {
			return array();
		}

		return array(
			self::ITEM_CART => $cart_id,
			self::ITEM_LINE => (int) $line['id'],
		);
	}

	/**
	 * Agreed unit price of a cart item, in the shop's price format, or null when it has none.
	 *
	 * @param array<string,mixed> $item Cart item.
	 */
	public static function agreed( array $item ): ?float {
		static $cache = array();

		// @phpstan-ignore booleanNot.alwaysFalse (The session is null outside the storefront.)
		if ( empty( $item[ self::ITEM_LINE ] ) || empty( $item[ self::ITEM_CART ] ) || ! WC()->session ) {
			return null;
		}

		$cart_id = (int) $item[ self::ITEM_CART ];
		$line_id = (int) $item[ self::ITEM_LINE ];
		if ( (int) WC()->session->get( Prepared::SESSION_PREPARED, 0 ) !== $cart_id ) {
			return null;
		}

		if ( ! array_key_exists( $line_id, $cache ) ) {
			$line              = Carts::line( $line_id );
			$cart              = $line ? Carts::get( (int) $line['cart_id'] ) : null;
			$valid             = $line && $cart && (int) $line['cart_id'] === $cart_id
				&& Carts::ORIGIN_PREPARED === $cart['origin']
				&& in_array( $cart['status'], Carts::PREPARED_OPEN, true )
				&& null !== $line['agreed_price_minor'];
			$cache[ $line_id ] = $valid ? $line : null;
		}

		$line = $cache[ $line_id ];
		if ( ! $line ) {
			return null;
		}

		// The item must still be the product of the line.
		$same_product   = (int) ( $item['product_id'] ?? 0 ) === (int) $line['product_id'];
		$same_variation = (int) ( $item['variation_id'] ?? 0 ) === (int) $line['variation_id'];
		if ( ! $same_product || ! $same_variation ) {
			return null;
		}

		return (int) $line['agreed_price_minor'] / ( 10 ** wc_get_price_decimals() );
	}

	/**
	 * Sets the agreed prices before WooCommerce computes the totals.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function apply( $cart ): void {
		foreach ( $cart->get_cart() as $item ) {
			$price = self::agreed( $item );
			if ( null !== $price && isset( $item['data'] ) && $item['data'] instanceof \WC_Product ) {
				$item['data']->set_price( (string) $price );
			}
		}
	}

	/**
	 * Tells the customer which prices were agreed, in the cart and at checkout.
	 *
	 * @param array<int,array<string,string>> $data Item data.
	 * @param array<string,mixed>             $item Cart item.
	 * @return array<int,array<string,string>>
	 */
	public static function item_data( $data, $item ) {
		if ( null !== self::agreed( (array) $item ) ) {
			$data[] = array(
				'key'   => __( 'Price', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
				'value' => __( 'agreed with the shop', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			);
		}

		return $data;
	}

	/**
	 * Marks the order line, so the shop sees it was an agreed price.
	 *
	 * @param \WC_Order_Item_Product $order_item Order line.
	 * @param string                 $key        Cart item key.
	 * @param array<string,mixed>    $item       Cart item.
	 */
	public static function order_item( $order_item, $key, $item ): void {
		unset( $key );
		$price = self::agreed( (array) $item );
		if ( null !== $price ) {
			$order_item->add_meta_data( self::META_AGREED, wc_format_decimal( $price, wc_get_price_decimals() ), true );
		}
	}
}
