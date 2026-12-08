<?php
/**
 * Coupons generated for one cart.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Settings;
use WC_Coupon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Real WooCommerce coupons, made through the coupon API: limited to the cart's email, one use,
 * expiring with the cart's link. WooCommerce itself enforces those limits at checkout.
 */
final class Coupons {

	public const TYPES     = array( 'percent', 'fixed_cart' );
	public const META_CART = '_drovne_crl_cart';
	public const PREFIX    = 'CR-';

	/**
	 * Creates, changes or removes the discount of a prepared cart.
	 *
	 * @param int    $cart_id Prepared cart ID.
	 * @param string $type    percent, fixed_cart, or empty for no discount.
	 * @param mixed  $amount  Amount as typed.
	 * @return string Empty on success, else the problem.
	 */
	public static function sync_prepared( int $cart_id, string $type, $amount ): string {
		$cart   = Carts::get( $cart_id );
		$amount = is_scalar( $amount ) ? (float) wc_format_decimal( (string) $amount ) : 0.0;
		if ( ! $cart ) {
			return '';
		}

		if ( '' === $type || $amount <= 0 ) {
			self::remove( $cart );
			return '';
		}
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return __( 'Choose a percentage or a fixed amount for the discount.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}
		if ( 'percent' === $type && $amount > 100 ) {
			return __( 'A percentage discount can be at most 100.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}
		if ( '' === (string) $cart['email'] ) {
			return __( 'Add the customer\'s email address before adding a discount: the coupon is limited to it.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}

		$expires = $cart['expires_at'] ? strtotime( (string) $cart['expires_at'] . ' UTC' ) : false;
		self::upsert( $cart, $type, $amount, false === $expires ? null : $expires );

		return '';
	}

	/**
	 * Makes the reminder coupon of an abandoned cart, once. It expires with the cart's link.
	 *
	 * @param array<string,mixed> $cart Cart row.
	 * @return string Coupon code, empty when there is no reminder discount.
	 */
	public static function for_reminder( array $cart ): string {
		if ( '' !== (string) $cart['coupon_code'] && self::find( (string) $cart['coupon_code'] ) ) {
			return (string) $cart['coupon_code'];
		}

		$settings = Settings::all();
		if ( $settings['reminder_discount_amount'] <= 0 || '' === (string) $cart['email'] ) {
			return '';
		}

		$last = strtotime( (string) $cart['last_activity_at'] . ' UTC' );

		return self::upsert(
			$cart,
			$settings['reminder_discount_type'],
			$settings['reminder_discount_amount'],
			false === $last ? null : $last + $settings['link_days'] * DAY_IN_SECONDS
		);
	}

	/**
	 * Discount of a cart as type and amount, for forms and emails.
	 *
	 * @param array<string,mixed> $cart Cart row.
	 * @return array{type: string, amount: float, label: string}|null
	 */
	public static function details( array $cart ): ?array {
		$coupon = '' === (string) $cart['coupon_code'] ? null : self::find( (string) $cart['coupon_code'] );
		if ( ! $coupon ) {
			return null;
		}

		$type   = (string) $coupon->get_discount_type();
		$amount = (float) $coupon->get_amount();

		return array(
			'type'   => $type,
			'amount' => $amount,
			'label'  => 'percent' === $type
				/* translators: %s: percentage, such as 10. */
				? sprintf( __( '%s%% off', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), wc_format_localized_decimal( (string) $amount ) )
				/* translators: %s: amount with currency, such as €5.00. */
				: sprintf( __( '%s off', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) ),
		);
	}

	/**
	 * Applies the cart's coupon to the session cart, when it has one.
	 *
	 * @param array<string,mixed> $cart Cart row.
	 */
	public static function apply( array $cart ): void {
		$code = (string) $cart['coupon_code'];
		// @phpstan-ignore booleanNot.alwaysFalse (The cart is null outside the storefront.)
		if ( '' === $code || ! WC()->cart || WC()->cart->has_discount( $code ) || ! self::find( $code ) ) {
			return;
		}

		WC()->cart->apply_coupon( $code );
	}

	/**
	 * Deletes the unused coupons of carts that are being deleted.
	 *
	 * @param int[] $cart_ids Cart IDs.
	 */
	public static function forget( array $cart_ids ): void {
		foreach ( $cart_ids as $cart_id ) {
			$cart = Carts::get( (int) $cart_id );
			if ( $cart ) {
				self::remove( $cart );
			}
		}
	}

	/**
	 * Removes the coupon of a cart. A coupon already used stays, as part of the order's record.
	 *
	 * @param array<string,mixed> $cart Cart row.
	 */
	private static function remove( array $cart ): void {
		$code = (string) $cart['coupon_code'];
		if ( '' === $code ) {
			return;
		}

		$coupon = self::find( $code );
		if ( $coupon && 0 === $coupon->get_usage_count() ) {
			$coupon->delete( true );
		}
		Carts::set_coupon( (int) $cart['id'], '' );
	}

	/**
	 * Creates or updates the coupon of a cart.
	 *
	 * @param array<string,mixed> $cart    Cart row.
	 * @param string              $type    percent or fixed_cart.
	 * @param float               $amount  Amount.
	 * @param int|null            $expires Unix time the coupon ends, null for none.
	 * @return string Coupon code.
	 */
	private static function upsert( array $cart, string $type, float $amount, ?int $expires ): string {
		$coupon = '' === (string) $cart['coupon_code'] ? null : self::find( (string) $cart['coupon_code'] );
		if ( ! $coupon ) {
			$coupon = new WC_Coupon();
			$coupon->set_code( self::new_code() );
		}

		$coupon->set_discount_type( $type );
		$coupon->set_amount( $amount );
		$coupon->set_email_restrictions( array( strtolower( (string) $cart['email'] ) ) );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_individual_use( false );
		$coupon->set_date_expires( $expires );
		/* translators: %d: cart number. */
		$coupon->set_description( sprintf( __( 'Made by DROVNE Cart Recovery and Order Preparation for cart #%d. Limited to the customer\'s email and to one use.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), (int) $cart['id'] ) );
		$coupon->update_meta_data( self::META_CART, (string) $cart['id'] );
		$coupon->save();

		Carts::set_coupon( (int) $cart['id'], $coupon->get_code() );

		return $coupon->get_code();
	}

	/**
	 * A coupon by code, when it exists.
	 *
	 * @param string $code Code.
	 */
	private static function find( string $code ): ?WC_Coupon {
		$id = wc_get_coupon_id_by_code( $code );

		return $id > 0 ? new WC_Coupon( $id ) : null;
	}

	/**
	 * A code nobody uses yet, easy to read: no 0/O or 1/I.
	 */
	private static function new_code(): string {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$code = self::PREFIX;
			for ( $i = 0; $i < 8; $i++ ) {
				$code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
			}
		} while ( wc_get_coupon_id_by_code( $code ) > 0 );

		return $code;
	}
}
