<?php
/**
 * Reminder consent at checkout.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Settings;
use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds an unticked consent box under the email on both checkouts.
 *
 * The block checkout registers it as an additional checkout field in the contact step. The classic checkout
 * adds the same box to the billing fields and stores it under the same order meta key, '1' or '0', as the
 * additional fields API does for a checkbox.
 */
final class Consent {

	public const FIELD_ID      = 'drovne-cart-recovery-and-order-preparation-for-woocommerce/reminder-consent';
	public const META_KEY      = '_wc_other/' . self::FIELD_ID;
	public const CLASSIC_FIELD = 'drovne_crl_reminder_consent';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		$settings = Settings::all();
		if ( ! $settings['capture_enabled'] ) {
			return;
		}

		add_filter( 'woocommerce_checkout_fields', array( self::class, 'add_classic_field' ) );

		if ( $settings['require_consent'] ) {
			add_action( 'woocommerce_init', array( self::class, 'register_block_field' ) );
			add_action( 'woocommerce_checkout_create_order', array( self::class, 'save_classic_field' ), 10, 2 );
		}
	}

	/**
	 * Whether the box is shown.
	 */
	public static function enabled(): bool {
		$settings = Settings::all();

		return $settings['capture_enabled'] && $settings['require_consent'];
	}

	/**
	 * Registers the box through the additional checkout fields API.
	 */
	public static function register_block_field(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::FIELD_ID,
				'label'    => Settings::consent_label(),
				'location' => 'contact',
				'type'     => 'checkbox',
				'required' => false,
			)
		);
	}

	/**
	 * Classic checkout: the email and the box refresh the order review when they change, so the
	 * plugin learns them before the order is placed without a script of its own.
	 *
	 * @param array<string,array<string,mixed>> $fields Checkout fields.
	 * @return array<string,array<string,mixed>>
	 */
	public static function add_classic_field( $fields ) {
		if ( isset( $fields['billing']['billing_email'] ) ) {
			$classes                                     = (array) ( $fields['billing']['billing_email']['class'] ?? array() );
			$classes[]                                   = 'update_totals_on_change';
			$fields['billing']['billing_email']['class'] = array_values( array_unique( $classes ) );
		}

		if ( ! self::enabled() ) {
			return $fields;
		}

		$priority = (int) ( $fields['billing']['billing_email']['priority'] ?? 110 );

		$fields['billing'][ self::CLASSIC_FIELD ] = array(
			'type'     => 'checkbox',
			'label'    => Settings::consent_label(),
			'required' => false,
			'class'    => array( 'form-row-wide', 'update_totals_on_change' ),
			'priority' => $priority + 1,
		);

		return $fields;
	}

	/**
	 * Saves the classic checkout answer. WooCommerce has verified the nonce and passes the posted data.
	 *
	 * @param WC_Order            $order Order being created.
	 * @param array<string,mixed> $data  Posted checkout data.
	 */
	public static function save_classic_field( $order, $data ): void {
		if ( array_key_exists( self::CLASSIC_FIELD, $data ) ) {
			$order->update_meta_data( self::META_KEY, empty( $data[ self::CLASSIC_FIELD ] ) ? '0' : '1' );
		}
	}

	/**
	 * Reads the answer from a Store API request, when the request carries it.
	 *
	 * @param \WP_REST_Request $request Store API request.
	 * @phpstan-param \WP_REST_Request<array<string,mixed>> $request
	 * @return bool|null Null when the request does not carry the field.
	 */
	public static function from_request( $request ): ?bool {
		$fields = $request->get_param( 'additional_fields' );
		if ( ! is_array( $fields ) || ! array_key_exists( self::FIELD_ID, $fields ) ) {
			return null;
		}

		$value = $fields[ self::FIELD_ID ];

		return is_bool( $value ) ? $value : filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}
}
