<?php
/**
 * Stock held for prepared carts.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A prepared cart with "Reserve stock" adds its quantities to WooCommerce's own count of held stock, through
 * the filter WooCommerce documents on that query. Cart checks, the Store API and the locking query at checkout all
 * read that count, so other customers cannot buy the reserved units. The customer who opened the cart is not
 * held back by their own reservation. Nothing has to be released: a cart that is ordered, cancelled or past its
 * date simply stops counting.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables; the answer changes with every cart, so it is only kept for the request.
 */
final class Stock {

	/**
	 * Reserved quantities by product that manages the stock, for this request.
	 *
	 * @var array<int,array<int,int>>|null Product ID => [ cart ID => quantity ].
	 */
	private static ?array $reserved = null;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_query_for_reserved_stock', array( self::class, 'query' ), 10, 3 );
		add_action( 'drovne_crl_cart_status', array( self::class, 'flush' ) );
	}

	/**
	 * Forgets what was read, after a cart changed.
	 */
	public static function flush(): void {
		self::$reserved = null;
	}

	/**
	 * Adds the reserved quantity of prepared carts to WooCommerce's query.
	 *
	 * @param string $query      WooCommerce's query for held stock.
	 * @param int    $product_id Product that manages the stock.
	 * @param int    $exclude    Order excluded by WooCommerce.
	 */
	public static function query( $query, $product_id, $exclude ): string {
		unset( $exclude );
		$extra = self::reserved_for( (int) $product_id, self::own_cart() );
		if ( $extra <= 0 ) {
			return (string) $query;
		}

		// WooCommerce may append a locking clause to this query, so it stays one SELECT with a FROM.
		return 'SELECT ( ' . trim( (string) $query ) . ' ) + ' . $extra . ' FROM DUAL';
	}

	/**
	 * Quantity of a product held by prepared carts.
	 *
	 * @param int $product_id Product that manages the stock.
	 * @param int $except     Cart whose reservation does not count.
	 */
	public static function reserved_for( int $product_id, int $except = 0 ): int {
		$by_cart = self::all()[ $product_id ] ?? array();
		unset( $by_cart[ $except ] );

		return array_sum( $by_cart );
	}

	/**
	 * Lines of a cart that cannot be reserved because their product does not track stock.
	 *
	 * @param list<array<string,mixed>> $lines Lines.
	 * @return string[] Product names.
	 */
	public static function untracked( array $lines ): array {
		$names = array();
		foreach ( $lines as $line ) {
			$product = wc_get_product( (int) ( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] ) );
			if ( $product && ! $product->managing_stock() ) {
				$names[] = $product->get_name();
			}
		}

		return $names;
	}

	/**
	 * Lines whose quantity is more than what is free to reserve, other holds included.
	 *
	 * @param list<array<string,mixed>> $lines   Lines.
	 * @param int                       $cart_id This cart, whose own reservation does not count.
	 * @return array<string,int> Product name => units free.
	 */
	public static function short( array $lines, int $cart_id ): array {
		$need = array();
		$name = array();
		foreach ( $lines as $line ) {
			$product = wc_get_product( (int) ( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] ) );
			if ( ! $product || ! $product->managing_stock() ) {
				continue;
			}
			$managed          = $product->get_stock_managed_by_id();
			$need[ $managed ] = ( $need[ $managed ] ?? 0 ) + (int) $line['quantity'];
			$name[ $managed ] = $product->get_name();
		}

		$short = array();
		foreach ( $need as $managed => $quantity ) {
			$product = wc_get_product( $managed );
			if ( ! $product || $product->backorders_allowed() ) {
				continue;
			}
			// Stock minus what orders being paid hold, minus other prepared carts. This cart does not count.
			$free = (int) $product->get_stock_quantity() - self::held_by_orders( $product ) - self::reserved_for( $managed, $cart_id );
			if ( $quantity > $free ) {
				$short[ $name[ $managed ] ] = max( 0, $free );
			}
		}

		return $short;
	}

	/**
	 * Stock WooCommerce holds for orders being paid, without the prepared carts.
	 *
	 * @param \WC_Product $product Product that manages the stock.
	 */
	private static function held_by_orders( \WC_Product $product ): int {
		remove_filter( 'woocommerce_query_for_reserved_stock', array( self::class, 'query' ), 10 );
		$held = (int) wc_get_held_stock_quantity( $product );
		add_filter( 'woocommerce_query_for_reserved_stock', array( self::class, 'query' ), 10, 3 );

		return $held;
	}

	/**
	 * The prepared cart this visitor opened, whose reservation is theirs.
	 */
	private static function own_cart(): int {
		// @phpstan-ignore booleanAnd.rightAlwaysTrue (The session is null outside the storefront.)
		return function_exists( 'WC' ) && WC()->session ? (int) WC()->session->get( Prepared::SESSION_PREPARED, 0 ) : 0;
	}

	/**
	 * Reserved quantities of every open prepared cart, read once per request.
	 *
	 * @return array<int,array<int,int>> Product that manages the stock => [ cart ID => quantity ].
	 */
	private static function all(): array {
		global $wpdb;

		if ( null !== self::$reserved ) {
			return self::$reserved;
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.id AS cart_id, i.product_id, i.variation_id, i.quantity FROM %i c JOIN %i i ON i.cart_id = c.id
				WHERE c.origin = %s AND c.reserve_stock = 1 AND c.status IN (%s, %s, %s) AND ( c.expires_at IS NULL OR c.expires_at > %s )',
				Schema::table( 'carts' ),
				Schema::table( 'cart_items' ),
				Carts::ORIGIN_PREPARED,
				Carts::STATUS_DRAFT,
				Carts::STATUS_SENT,
				Carts::STATUS_RESTORED,
				Carts::now()
			),
			ARRAY_A
		);

		$reserved = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$product = wc_get_product( (int) ( $row['variation_id'] ? $row['variation_id'] : $row['product_id'] ) );
			if ( ! $product || ! $product->managing_stock() ) {
				continue;
			}
			$managed                       = $product->get_stock_managed_by_id();
			$cart                          = (int) $row['cart_id'];
			$reserved[ $managed ][ $cart ] = ( $reserved[ $managed ][ $cart ] ?? 0 ) + (int) $row['quantity'];
		}
		self::$reserved = $reserved;

		return $reserved;
	}
}
