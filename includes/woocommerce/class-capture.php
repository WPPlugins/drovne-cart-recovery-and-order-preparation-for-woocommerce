<?php
/**
 * Saves the carts of customers whose email is known.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Optouts;
use Drovne\CartRecovery\Settings;
use WC_Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Follows the cart in the customer's session and keeps one saved copy of it.
 *
 * The copy is written only when something changed (lines, email, consent), so a page view costs no query.
 * A cart without an email address is never stored.
 */
final class Capture {

	public const SESSION_CART    = 'drovne_crl_cart_id';
	public const SESSION_HASH    = 'drovne_crl_hash';
	public const SESSION_EMAIL   = 'drovne_crl_email';
	public const SESSION_CONSENT = 'drovne_crl_consent_at';

	public const META_CART      = '_drovne_crl_cart';
	public const META_RECOVERED = '_drovne_crl_recovered';

	/**
	 * Guard against writes triggered by our own writes.
	 *
	 * @var bool
	 */
	private static bool $busy = false;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		if ( ! Settings::all()['capture_enabled'] ) {
			return;
		}

		add_action( 'woocommerce_cart_updated', array( self::class, 'capture' ), 20 );
		add_action( 'woocommerce_store_api_cart_update_customer_from_request', array( self::class, 'from_store_api_customer' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_update_draft', array( self::class, 'from_store_api_checkout' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'from_store_api_order' ), 20, 2 );
		add_action( 'woocommerce_checkout_update_order_review', array( self::class, 'from_classic_review' ), 20, 1 );
		add_action( 'woocommerce_checkout_order_created', array( self::class, 'close_with_order' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'close_with_order' ), 20, 1 );
	}

	/**
	 * Block checkout: the contact and address step sent the email.
	 *
	 * @param \WC_Customer $customer Customer updated from the request.
	 */
	public static function from_store_api_customer( $customer ): void {
		self::remember_email( $customer->get_billing_email() );
		self::capture();
	}

	/**
	 * Block checkout: a field changed while no order exists yet.
	 *
	 * @param \WP_REST_Request $request Store API request.
	 * @phpstan-param \WP_REST_Request<array<string,mixed>> $request
	 */
	public static function from_store_api_checkout( $request ): void {
		self::remember_consent( Consent::from_request( $request ) );
		self::capture();
	}

	/**
	 * Block checkout: a field changed while a draft order exists.
	 *
	 * @param WC_Order         $order   Draft order.
	 * @param \WP_REST_Request $request Store API request.
	 * @phpstan-param \WP_REST_Request<array<string,mixed>> $request
	 */
	public static function from_store_api_order( $order, $request ): void {
		self::remember_email( $order->get_billing_email() );
		self::remember_consent( Consent::from_request( $request ) );
		self::capture();
	}

	/**
	 * Classic checkout: the order review refreshed with the form data.
	 *
	 * @param string $post_data Serialized checkout form, as WooCommerce passes it after checking its nonce.
	 */
	public static function from_classic_review( $post_data ): void {
		$data = array();
		parse_str( (string) $post_data, $data );

		self::remember_email( is_string( $data['billing_email'] ?? null ) ? $data['billing_email'] : '' );
		if ( Consent::enabled() ) {
			self::remember_consent( ! empty( $data[ Consent::CLASSIC_FIELD ] ) );
		}
		self::capture();
	}

	/**
	 * Closes the saved cart when the customer places the order.
	 *
	 * @param WC_Order $order The new order.
	 */
	public static function close_with_order( $order ): void {
		$session = self::session();
		if ( ! $session ) {
			return;
		}

		$prepared_id = (int) $session->get( Prepared::SESSION_PREPARED, 0 );
		if ( $prepared_id > 0 ) {
			$prepared = Carts::get( $prepared_id );
			if ( $prepared && in_array( $prepared['status'], Carts::PREPARED_OPEN, true ) ) {
				Carts::mark_ordered( $prepared_id, $order->get_id(), self::minor( (float) $order->get_total() ), (int) $order->get_item_count() );
				$order->update_meta_data( self::META_CART, (string) $prepared_id );
				$order->update_meta_data( Prepared::META_PREPARED, '1' );
				$order->save();
			}
			$session->set( Prepared::SESSION_PREPARED, null );
		}

		$id = (int) $session->get( self::SESSION_CART, 0 );
		if ( $id > 0 ) {
			$cart = Carts::get( $id );
			if ( $cart && in_array( $cart['status'], Carts::OPEN_STATUSES, true ) ) {
				Carts::mark_ordered( $id, $order->get_id(), self::minor( (float) $order->get_total() ), (int) $order->get_item_count() );

				// Attribution, through the order API so it lands in whichever order storage is active.
				$order->update_meta_data( self::META_CART, (string) $id );
				if ( (int) $session->get( Links::SESSION_RESTORED, 0 ) === $id ) {
					$order->update_meta_data( self::META_RECOVERED, '1' );
				}
				$order->save();
			}
		}

		self::forget();
	}

	/**
	 * Runs a change to the session cart without saving each step of it.
	 *
	 * @param callable $change The change.
	 */
	public static function without( callable $change ): void {
		$was        = self::$busy;
		self::$busy = true;
		try {
			$change();
		} finally {
			self::$busy = $was;
		}
	}

	/**
	 * Saves the cart when it changed.
	 */
	public static function capture(): void {
		$session = self::session();
		// @phpstan-ignore booleanNot.alwaysFalse (WooCommerce documents the cart as always set, but it is null outside the storefront.)
		if ( self::$busy || ! $session || ! WC()->cart ) {
			return;
		}
		if ( ! self::storefront_request() ) {
			return;
		}

		if ( self::on_prepared( $session ) ) {
			return;
		}

		self::$busy = true;
		try {
			self::write( $session );
		} finally {
			self::$busy = false;
		}
	}

	/**
	 * Whether the request comes from the shop: a page, a WooCommerce or WordPress AJAX call, or the Store API.
	 *
	 * Other REST requests and admin pages can load the cart too (the WooCommerce admin does), but they are
	 * not the customer shopping, and running at the same time as the shop they could save the cart twice.
	 */
	private static function storefront_request(): bool {
		if ( wp_doing_ajax() ) {
			return true;
		}
		if ( wp_is_serving_rest_request() ) {
			return WC()->is_store_api_request();
		}

		return ! is_admin();
	}

	/**
	 * Whether the customer is working on a prepared cart. Its order closes the prepared cart, so the
	 * session cart is not saved again as an abandoned one. An emptied cart ends that link.
	 *
	 * @param \WC_Session $session Customer session.
	 */
	private static function on_prepared( $session ): bool {
		if ( ! (int) $session->get( Prepared::SESSION_PREPARED, 0 ) ) {
			return false;
		}
		if ( WC()->cart->is_empty() ) {
			$session->set( Prepared::SESSION_PREPARED, null );
			return false;
		}

		return true;
	}

	/**
	 * Compares the cart with the saved copy and writes the difference.
	 *
	 * @param \WC_Session $session Customer session.
	 */
	private static function write( $session ): void {
		$cart  = WC()->cart;
		$id    = (int) $session->get( self::SESSION_CART, 0 );
		$saved = $id > 0 ? Carts::get( $id ) : null;
		$open  = $saved && in_array( $saved['status'], array( Carts::STATUS_ACTIVE, Carts::STATUS_ABANDONED ), true );

		// A new session of a logged-in customer (after login, on another device) continues their open cart.
		$user_id = get_current_user_id();
		if ( ! $open && $user_id > 0 ) {
			$id    = Carts::open_for_user( $user_id );
			$saved = $id > 0 ? Carts::get( $id ) : null;
			$open  = null !== $saved;
		}

		if ( $cart->is_empty() ) {
			// Nothing left to recover: a cart the customer emptied is not kept.
			if ( $open && Carts::STATUS_ACTIVE === $saved['status'] ) {
				Carts::delete( array( $id ) );
			}
			if ( $id > 0 ) {
				self::forget();
			}
			return;
		}

		$email = self::email();
		if ( '' === $email ) {
			return;
		}

		$lines  = self::lines();
		$answer = $session->get( self::SESSION_CONSENT );
		if ( null === $answer ) {
			// No answer in this session (a new one, after logging in): the answer already on the cart stands.
			$consent_at = $open ? $saved['consent_at'] : null;
		} elseif ( (int) $answer > 0 ) {
			$consent_at = gmdate( 'Y-m-d H:i:s', (int) $answer );
			$opted_out  = Optouts::since( $email );
			if ( null !== $opted_out && (int) $answer <= $opted_out ) {
				// The customer stopped reminders after ticking the box: the old tick no longer counts.
				$consent_at = null;
			} elseif ( null !== $opted_out ) {
				// Ticked again after stopping reminders: a new choice.
				Optouts::remove( $email );
			}
		} else {
			$consent_at = null;
		}
		$hash = md5( (string) wp_json_encode( array( $lines, $email, $consent_at, $user_id ) ) );

		if ( $open && $hash === $session->get( self::SESSION_HASH ) ) {
			return;
		}

		$total    = (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax();
		$customer = WC()->customer;

		$data = array(
			'user_id'       => $user_id,
			'email'         => $email,
			// @phpstan-ignore ternary.alwaysTrue (The customer is null outside the storefront.)
			'first_name'    => $customer ? mb_substr( (string) $customer->get_billing_first_name(), 0, 100 ) : '',
			'consent_at'    => $consent_at,
			'contents_hash' => $hash,
			'currency'      => get_woocommerce_currency(),
			'total_minor'   => self::minor( $total ),
			'item_count'    => (int) $cart->get_cart_contents_count(),
		);
		if ( $open ) {
			// The customer came back: the cart is live again and no reminder is due.
			$data['status'] = Carts::STATUS_ACTIVE;
		}

		$saved_id = Carts::save_captured( $open ? $id : 0, $data, $lines );
		if ( $saved_id > 0 ) {
			$session->set( self::SESSION_CART, $saved_id );
			$session->set( self::SESSION_HASH, $hash );
		}
	}

	/**
	 * Amount in minor units of the shop currency.
	 *
	 * @param float $amount Amount.
	 */
	public static function minor( float $amount ): int {
		return (int) round( $amount * ( 10 ** wc_get_price_decimals() ) );
	}

	/**
	 * Lines of the session cart.
	 *
	 * @return list<array{product_id: int, variation_id: int, quantity: int, attributes: array<string,string>}>
	 */
	private static function lines(): array {
		$lines = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$attributes = array();
			foreach ( (array) ( $item['variation'] ?? array() ) as $name => $value ) {
				$attributes[ sanitize_text_field( (string) $name ) ] = sanitize_text_field( (string) $value );
			}

			$lines[] = array(
				'product_id'   => (int) ( $item['product_id'] ?? 0 ),
				'variation_id' => (int) ( $item['variation_id'] ?? 0 ),
				'quantity'     => (int) ( $item['quantity'] ?? 0 ),
				'attributes'   => $attributes,
			);
		}

		return $lines;
	}

	/**
	 * The customer's email: what the checkout sent, else the billing email, else the account email.
	 */
	private static function email(): string {
		$session    = self::session();
		$candidates = array( $session ? (string) $session->get( self::SESSION_EMAIL, '' ) : '' );
		// @phpstan-ignore if.alwaysTrue (The customer is null outside the storefront.)
		if ( WC()->customer ) {
			$candidates[] = (string) WC()->customer->get_billing_email();
		}
		$user = wp_get_current_user();
		if ( $user->exists() ) {
			$candidates[] = (string) $user->user_email;
		}

		foreach ( $candidates as $candidate ) {
			$candidate = sanitize_email( $candidate );
			if ( '' !== $candidate && is_email( $candidate ) && strlen( $candidate ) <= 100 ) {
				return strtolower( $candidate );
			}
		}

		return '';
	}

	/**
	 * Keeps a valid email in the session.
	 *
	 * @param string $email Email from the checkout.
	 */
	private static function remember_email( string $email ): void {
		$session = self::session();
		$email   = sanitize_email( $email );
		if ( $session && '' !== $email && is_email( $email ) ) {
			$session->set( self::SESSION_EMAIL, strtolower( $email ) );
		}
	}

	/**
	 * Keeps the consent answer in the session, with the time it was first given.
	 *
	 * @param bool|null $given Answer, null when the request did not carry it.
	 */
	private static function remember_consent( ?bool $given ): void {
		$session = self::session();
		if ( ! $session || null === $given ) {
			return;
		}

		if ( ! $given ) {
			$session->set( self::SESSION_CONSENT, 0 );
		} elseif ( ! (int) $session->get( self::SESSION_CONSENT, 0 ) ) {
			$session->set( self::SESSION_CONSENT, time() );
		}
	}

	/**
	 * Clears the plugin's session keys.
	 */
	private static function forget(): void {
		$session = self::session();
		if ( ! $session ) {
			return;
		}

		foreach ( array( self::SESSION_CART, self::SESSION_HASH, self::SESSION_EMAIL, self::SESSION_CONSENT, Links::SESSION_RESTORED ) as $key ) {
			$session->set( $key, null );
		}
	}

	/**
	 * The WooCommerce session, when there is one.
	 *
	 * @return \WC_Session|null
	 */
	private static function session() {
		// @phpstan-ignore booleanAnd.rightAlwaysTrue (The session is null outside the storefront.)
		return function_exists( 'WC' ) && WC()->session ? WC()->session : null;
	}
}
