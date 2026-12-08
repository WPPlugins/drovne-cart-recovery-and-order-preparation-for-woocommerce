<?php
/**
 * Links that reopen a saved cart, and links that stop reminders.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Optouts;
use Drovne\CartRecovery\Schema;
use Drovne\CartRecovery\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A link carries the cart ID and a signature: an HMAC of the cart's random key with the site's secret salt.
 * The signature itself is never stored, so a copy of the database alone cannot rebuild a link, and replacing
 * the key cancels every link of that cart.
 *
 * The link from the email can only do what its owner expects at once: reopen a saved cart into an empty
 * cart. Every other change (replacing or adding to products the visitor already has, stopping reminders)
 * needs a second click on a link that carries a nonce bound to the visitor's own session.
 *
 * phpcs:disable WordPress.Security.NonceVerification.Recommended -- The signed link is read first; nonces are checked in choice_allowed() before anything else changes.
 */
final class Links {

	public const RESTORE_ARG = 'drovne-crl';
	public const STOP_ARG    = 'drovne-crl-stop';
	public const MODE_ARG    = 'drovne-crl-mode';

	/**
	 * Session key of the cart reopened through a link, read when the order is placed.
	 */
	public const SESSION_RESTORED = 'drovne_crl_restored';

	/**
	 * Session key of the random value that binds the choice nonces to one visitor's session.
	 */
	public const SESSION_SECRET = 'drovne_crl_secret';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'handle' ), 5 );
	}

	/**
	 * Address that reopens a cart.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function restore_url( int $cart_id ): string {
		return add_query_arg( self::RESTORE_ARG, $cart_id . '.' . self::signature( $cart_id, 'restore' ), home_url( '/' ) );
	}

	/**
	 * Address that stops reminders for the cart's email.
	 *
	 * @param int $cart_id Cart ID.
	 */
	public static function stop_url( int $cart_id ): string {
		return add_query_arg( self::STOP_ARG, $cart_id . '.' . self::signature( $cart_id, 'stop' ), home_url( '/' ) );
	}

	/**
	 * Signature of a cart for a purpose. Creates the cart's key the first time.
	 *
	 * @param int    $cart_id Cart ID.
	 * @param string $purpose restore or stop.
	 */
	private static function signature( int $cart_id, string $purpose ): string {
		global $wpdb;

		$cart = Carts::get( $cart_id );
		if ( ! $cart ) {
			return '';
		}

		$key = (string) $cart['token_hash'];
		if ( '' === $key ) {
			$key = bin2hex( random_bytes( 32 ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$wpdb->update( Schema::table( 'carts' ), array( 'token_hash' => $key ), array( 'id' => $cart_id ), array( '%s' ), array( '%d' ) );
		}

		return substr( hash_hmac( 'sha256', $purpose . '|' . $cart_id . '|' . $key, wp_salt( 'auth' ) ), 0, 40 );
	}

	/**
	 * Reads and checks a link value: "ID.signature".
	 *
	 * @param mixed  $value   Value from the request.
	 * @param string $purpose restore or stop.
	 * @return array<string,mixed>|null The cart, when the signature matches.
	 */
	public static function verify( $value, string $purpose ): ?array {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{1,19})\.([a-f0-9]{40})$/', $value, $parts ) ) {
			return null;
		}

		$cart = Carts::get( (int) $parts[1] );
		if ( ! $cart || '' === $cart['token_hash'] ) {
			return null;
		}

		return hash_equals( self::signature( (int) $cart['id'], $purpose ), $parts[2] ) ? $cart : null;
	}

	/**
	 * Handles both links on the storefront.
	 */
	public static function handle(): void {
		if ( isset( $_GET[ self::STOP_ARG ] ) ) {
			self::stop( sanitize_text_field( wp_unslash( $_GET[ self::STOP_ARG ] ) ) );
		}
		if ( isset( $_GET[ self::RESTORE_ARG ] ) ) {
			$mode = isset( $_GET[ self::MODE_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::MODE_ARG ] ) ) : '';
			self::restore( sanitize_text_field( wp_unslash( $_GET[ self::RESTORE_ARG ] ) ), $mode );
		}
	}

	/**
	 * Nonce action of a choice for one cart, bound to a random value kept in the visitor's session.
	 * WordPress nonces alone are the same for every visitor who is not logged in.
	 *
	 * @param string $purpose replace, add or stop.
	 * @param int    $cart_id Cart ID.
	 * @param bool   $create  Whether to create the session value when it is missing.
	 * @return string Empty when there is no session value and none was created.
	 */
	private static function choice_action( string $purpose, int $cart_id, bool $create ): string {
		$session = WC()->session;
		// @phpstan-ignore booleanNot.alwaysFalse (The session is null outside the storefront.)
		if ( ! $session ) {
			return '';
		}

		$secret = (string) $session->get( self::SESSION_SECRET, '' );
		if ( '' === $secret && $create ) {
			$secret = bin2hex( random_bytes( 16 ) );
			$session->set( self::SESSION_SECRET, $secret );
			if ( $session instanceof \WC_Session_Handler && ! $session->has_session() ) {
				$session->set_customer_session_cookie( true );
			}
		}

		return '' === $secret ? '' : 'drovne_crl_' . $purpose . '_' . $cart_id . '_' . $secret;
	}

	/**
	 * A signed link plus a nonce for one choice, made for this visitor.
	 *
	 * @param string $url     Signed link.
	 * @param string $purpose replace, add or stop.
	 * @param int    $cart_id Cart ID.
	 */
	private static function choice_url( string $url, string $purpose, int $cart_id ): string {
		$args = array( '_wpnonce' => wp_create_nonce( self::choice_action( $purpose, $cart_id, true ) ) );
		if ( 'stop' !== $purpose ) {
			$args[ self::MODE_ARG ] = $purpose;
		}

		return add_query_arg( $args, $url );
	}

	/**
	 * Whether the request carries a valid nonce for this choice, made in this visitor's session.
	 *
	 * @param string $purpose replace, add or stop.
	 * @param int    $cart_id Cart ID.
	 */
	private static function choice_allowed( string $purpose, int $cart_id ): bool {
		$action = self::choice_action( $purpose, $cart_id, false );
		if ( '' === $action || ! isset( $_GET['_wpnonce'] ) ) {
			return false;
		}

		return false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), $action );
	}

	/**
	 * Stops reminders. The link in the email asks first: a click on it only shows a button, and the button
	 * carries a nonce of the visitor's session. Mail programs use the one-click unsubscribe of RFC 8058 instead,
	 * handled in one_click_stop().
	 *
	 * @param string $value Link value.
	 */
	private static function stop( string $value ): void {
		nocache_headers();
		$cart = self::verify( $value, 'stop' );

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			self::one_click_stop( $cart );
		}

		if ( ! $cart ) {
			wc_add_notice( __( 'This link is not valid. If you keep receiving reminders, reply to the email and we will stop them.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), 'error' );
		} elseif ( self::choice_allowed( 'stop', (int) $cart['id'] ) ) {
			if ( '' !== $cart['email'] ) {
				Optouts::add( (string) $cart['email'] );
			}
			wc_add_notice( __( 'You will not receive more reminders about your cart. If you change your mind, tick the box at checkout again.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), 'success' );
		} else {
			wc_add_notice(
				sprintf(
					/* translators: %s: link that confirms. */
					__( 'Do you want to stop the reminders about your cart? <a href="%s" class="button">Stop reminders</a>', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
					esc_url( self::choice_url( self::stop_url( (int) $cart['id'] ), 'stop', (int) $cart['id'] ) )
				),
				'notice'
			);
		}

		wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
		exit;
	}

	/**
	 * The one-click unsubscribe of RFC 8058: the mail program posts "List-Unsubscribe=One-Click" to the address
	 * in the List-Unsubscribe header, with no cookie and no page in between, so no nonce can exist. The RFC asks
	 * for the address to carry its own secret: here, the signature of the cart.
	 *
	 * @param array<string,mixed>|null $cart Cart of a valid signed link, or null.
	 */
	private static function one_click_stop( ?array $cart ): never {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- RFC 8058 one-click unsubscribe: the signed address is the authorisation, see above.
		$one_click = isset( $_POST['List-Unsubscribe'] ) && 'One-Click' === sanitize_text_field( wp_unslash( $_POST['List-Unsubscribe'] ) );
		if ( $cart && $one_click && '' !== $cart['email'] ) {
			Optouts::add( (string) $cart['email'] );
		}

		status_header( $cart && $one_click ? 200 : 400 );
		exit;
	}

	/**
	 * Reopens a cart in the visitor's session, then sends them to the checkout.
	 *
	 * @param string $value Link value.
	 * @param string $mode  Empty, replace or add.
	 */
	private static function restore( string $value, string $mode ): void {
		nocache_headers();
		$cart = self::verify( $value, 'restore' );
		// Replacing or adding to the products the visitor already has is only done from the buttons this
		// visitor was shown: a link that names a mode without their nonce is treated as the plain link.
		if ( ! in_array( $mode, array( 'replace', 'add' ), true ) || ! $cart || ! self::choice_allowed( $mode, (int) $cart['id'] ) ) {
			$mode = '';
		}

		if ( ! $cart || ! self::reopenable( $cart ) ) {
			wc_add_notice( __( 'This link has expired or is no longer valid. The products may still be in the shop.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), 'error' );
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}

		$id      = (int) $cart['id'];
		$lines   = Carts::lines( $id );
		$wc      = WC()->cart;
		$session = WC()->session;
		// @phpstan-ignore booleanNot.alwaysFalse, booleanNot.alwaysFalse, booleanOr.alwaysFalse (The cart and the session are null outside the storefront.)
		if ( ! $wc || ! $session ) {
			wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
			exit;
		}

		// The visitor already has other products: ask before touching them.
		if ( '' === $mode && ! $wc->is_empty() && ! self::same_lines( $lines ) ) {
			$replace = self::choice_url( self::restore_url( $id ), 'replace', $id );
			$add     = self::choice_url( self::restore_url( $id ), 'add', $id );
			wc_add_notice(
				sprintf(
					/* translators: 1: link that replaces the cart, 2: link that adds to the cart. */
					__( 'Your cart already has other products. <a href="%1$s" class="button">Replace them with the saved cart</a> <a href="%2$s" class="button">Add the saved products</a>', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
					esc_url( $replace ),
					esc_url( $add )
				),
				'notice'
			);
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}

		$missing = 0;
		// The saved copy is rebuilt from the session cart at the end, not at every step of the rebuild.
		$prepared = Carts::ORIGIN_PREPARED === $cart['origin'];
		if ( $prepared ) {
			// Set before the products go in: the cart's own reserved stock and agreed prices belong to this visitor.
			$session->set( Prepared::SESSION_PREPARED, $id );
		}
		Capture::without(
			static function () use ( $wc, $lines, $mode, $id, $prepared, &$missing ): void {
				if ( self::same_lines( $lines ) ) {
					return;
				}
				if ( 'add' !== $mode ) {
					$wc->empty_cart();
				}
				foreach ( $lines as $line ) {
					$attributes = json_decode( (string) $line['attributes'], true );
					$item_data  = $prepared ? Prices::item_data_for( $id, $line ) : array();
					$added      = $wc->add_to_cart( (int) $line['product_id'], (int) $line['quantity'], (int) $line['variation_id'], is_array( $attributes ) ? $attributes : array(), $item_data );
					if ( ! $added ) {
						++$missing;
					}
				}
			}
		);

		// A guest gets the cart's email, which the coupon is limited to. A logged-in customer keeps their own
		// billing email unless it is empty: saving it would change their account.
		$customer = WC()->customer;
		// @phpstan-ignore booleanAnd.leftAlwaysTrue (The customer is null outside the storefront.)
		if ( $customer && '' !== (string) $cart['email'] && ( ! is_user_logged_in() || '' === (string) $customer->get_billing_email() ) ) {
			$customer->set_billing_email( (string) $cart['email'] );
			$customer->save();
		}

		if ( $prepared ) {
			// The prepared cart keeps what the shop proposed; the customer edits the session cart freely.
			$session->set( Prepared::SESSION_PREPARED, $id );
			if ( Carts::STATUS_RESTORED !== $cart['status'] ) {
				Carts::set_status( $id, Carts::STATUS_RESTORED );
			}
			Carts::add_event( $id, Carts::EVENT_RESTORED );
		} else {
			$session->set( Capture::SESSION_CART, $id );
			$session->set( Capture::SESSION_HASH, null );
			$session->set( Capture::SESSION_EMAIL, (string) $cart['email'] );
			$session->set( self::SESSION_RESTORED, $id );
			Carts::reopen( $id );
			Carts::add_event( $id, Carts::EVENT_RESTORED );
			Capture::capture();
		}

		Coupons::apply( $cart );

		if ( $missing > 0 ) {
			wc_add_notice( __( 'Some products of your saved cart are no longer available and were left out.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), 'notice' );
		}
		if ( $prepared && '' !== trim( (string) $cart['note'] ) ) {
			wc_add_notice( esc_html( (string) $cart['note'] ), 'notice' );
		}

		// A prepared cart opens on the cart page, to be checked and changed; a recovered one goes straight to the checkout.
		wp_safe_redirect( $prepared ? wc_get_cart_url() : wc_get_checkout_url() );
		exit;
	}

	/**
	 * Whether a cart can still be reopened by its link.
	 *
	 * @param array<string,mixed> $cart Cart.
	 */
	private static function reopenable( array $cart ): bool {
		if ( Carts::ORIGIN_PREPARED === $cart['origin'] ) {
			$expires = null === $cart['expires_at'] ? false : strtotime( (string) $cart['expires_at'] . ' UTC' );

			return in_array( $cart['status'], Carts::PREPARED_OPEN, true ) && ( false === $expires || $expires > time() );
		}

		if ( ! in_array( $cart['status'], Carts::OPEN_STATUSES, true ) ) {
			return false;
		}

		$last = strtotime( (string) $cart['last_activity_at'] . ' UTC' );

		return false !== $last && $last >= time() - Settings::all()['link_days'] * DAY_IN_SECONDS;
	}

	/**
	 * Whether the session cart already holds exactly these lines.
	 *
	 * @param list<array<string,mixed>> $lines Saved lines.
	 */
	private static function same_lines( array $lines ): bool {
		$want = array();
		foreach ( $lines as $line ) {
			$key          = (int) $line['product_id'] . ':' . (int) $line['variation_id'] . ( null === ( $line['agreed_price_minor'] ?? null ) ? '' : ':' . (int) $line['id'] );
			$want[ $key ] = ( $want[ $key ] ?? 0 ) + (int) $line['quantity'];
		}

		$have = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$key          = (int) ( $item['product_id'] ?? 0 ) . ':' . (int) ( $item['variation_id'] ?? 0 ) . ( empty( $item[ Prices::ITEM_LINE ] ) ? '' : ':' . (int) $item[ Prices::ITEM_LINE ] );
			$have[ $key ] = ( $have[ $key ] ?? 0 ) + (int) ( $item['quantity'] ?? 0 );
		}

		ksort( $want );
		ksort( $have );

		return $want === $have;
	}
}
