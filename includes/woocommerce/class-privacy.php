<?php
/**
 * WordPress privacy tools.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports and erases saved carts through Tools > Export and Erase Personal Data.
 */
final class Privacy {

	private const PER_PAGE = 20;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'add_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'add_eraser' ) );
		add_action( 'admin_init', array( self::class, 'add_policy_text' ) );
	}

	/**
	 * Suggests text for the site's privacy policy.
	 */
	public static function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'DROVNE Cart Recovery and Order Preparation for WooCommerce', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			wp_kses_post(
				wpautop(
					__( 'When you enter your email address at checkout, we save a copy of your cart with that address, your first name and whether you asked for reminders, so we can help you finish the order. The copy is deleted when you empty your cart, on request, and in any case after the period set by the shop. If you ask us to stop reminders, we keep a one-way code made from your address, not the address itself, so we can respect that choice. This plugin does not send any of this to third parties.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
				)
			)
		);
	}

	/**
	 * Adds the exporter.
	 *
	 * @param array<string,mixed> $exporters Registered exporters.
	 * @return array<string,mixed>
	 */
	public static function add_exporter( $exporters ) {
		$exporters['drovne-cart-recovery-and-order-preparation-for-woocommerce'] = array(
			'exporter_friendly_name' => __( 'Saved carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param array<string,mixed> $erasers Registered erasers.
	 * @return array<string,mixed>
	 */
	public static function add_eraser( $erasers ) {
		$erasers['drovne-cart-recovery-and-order-preparation-for-woocommerce'] = array(
			'eraser_friendly_name' => __( 'Saved carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Exports the saved carts of an email address.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number.
	 * @return array{data: list<array<string,mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		$page  = max( 1, (int) $page );
		$carts = Carts::by_email( strtolower( (string) $email ), self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE );
		$data  = array();

		foreach ( $carts as $cart ) {
			$products = array();
			foreach ( Carts::lines( (int) $cart['id'] ) as $line ) {
				$product    = wc_get_product( (int) ( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] ) );
				$products[] = sprintf( '%s × %d', $product ? $product->get_name() : '#' . $line['product_id'], (int) $line['quantity'] );
			}

			$data[] = array(
				'group_id'    => 'drovne-cart-recovery-and-order-preparation-for-woocommerce',
				'group_label' => __( 'Saved carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
				'item_id'     => 'drovne-crl-cart-' . $cart['id'],
				'data'        => array(
					array(
						'name'  => __( 'Email', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						'value' => $cart['email'],
					),
					array(
						'name'  => __( 'First name', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						'value' => $cart['first_name'],
					),
					array(
						'name'  => __( 'Products', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						'value' => implode( ', ', $products ),
					),
					array(
						'name'  => __( 'Reminder consent given (UTC)', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						'value' => $cart['consent_at'] ? $cart['consent_at'] : __( 'No', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
					),
					array(
						'name'  => __( 'Saved on (UTC)', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						'value' => $cart['created_at'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $carts ) < self::PER_PAGE,
		);
	}

	/**
	 * Erases the saved carts of an email address. Rows are deleted, so each call reads the first page again.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page number, unused because the rows are removed.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		unset( $page );
		$carts = Carts::by_email( strtolower( (string) $email ), self::PER_PAGE );
		Carts::delete( array_map( static fn( array $cart ): int => (int) $cart['id'], $carts ) );

		return array(
			'items_removed'  => (bool) $carts,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $carts ) < self::PER_PAGE,
		);
	}
}
