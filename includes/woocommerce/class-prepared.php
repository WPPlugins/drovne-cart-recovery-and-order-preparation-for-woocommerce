<?php
/**
 * Carts prepared by the shop for a customer.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds, sends and converts prepared carts. The admin page only collects input and shows the result.
 */
final class Prepared {

	public const NOTE_LENGTH = 2000;
	public const MAX_LINES   = 100;
	public const MAX_QTY     = 9999;

	/**
	 * Session key of the prepared cart the customer opened through its link.
	 */
	public const SESSION_PREPARED = 'drovne_crl_prepared';

	/**
	 * Order meta: the order completed a prepared cart.
	 */
	public const META_PREPARED = '_drovne_crl_prepared';

	/**
	 * Session key: the logged-in customer was already told about a prepared cart in this session.
	 */
	private const SESSION_TOLD = 'drovne_crl_prepared_told';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'tell_customer' ), 20 );
		add_action( 'woocommerce_account_dashboard', array( self::class, 'account_notice' ) );
	}

	/**
	 * Saves a prepared cart from the editor's input.
	 *
	 * @param int                 $id    Prepared cart ID, 0 for a new one.
	 * @param array<string,mixed> $input Raw input: email, first_name, customer_id, note, expires_days, lines, add_product, add_qty.
	 * @param int                 $by    Manager user ID.
	 * @return array{id: int, errors: list<string>}
	 */
	public static function save( int $id, array $input, int $by ): array {
		$errors = array();
		$cart   = $id > 0 ? Carts::get( $id ) : null;
		if ( $id > 0 && ( ! $cart || Carts::ORIGIN_PREPARED !== $cart['origin'] ) ) {
			return array(
				'id'     => 0,
				'errors' => array( __( 'This prepared cart no longer exists.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) ),
			);
		}
		if ( $cart && ! in_array( $cart['status'], Carts::PREPARED_OPEN, true ) ) {
			return array(
				'id'     => $id,
				'errors' => array( __( 'This cart was already ordered, has expired or was cancelled, so it can no longer change.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) ),
			);
		}

		// Customer: an account, an email, or both. The typed email wins over the account's.
		$user_id = absint( $input['customer_id'] ?? 0 );
		$user    = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			$user_id = 0;
		}
		$email = strtolower( sanitize_email( (string) ( $input['email'] ?? '' ) ) );
		if ( '' === $email && $user ) {
			$billing = (string) get_user_meta( $user_id, 'billing_email', true );
			$email   = strtolower( is_email( $billing ) ? $billing : (string) $user->user_email );
		}
		if ( '' === $email || ! is_email( $email ) || strlen( $email ) > 100 ) {
			$errors[] = __( 'Enter the customer\'s email address, or choose a registered customer.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}
		$first_name = mb_substr( sanitize_text_field( (string) ( $input['first_name'] ?? '' ) ), 0, 100 );
		if ( '' === $first_name && $user ) {
			$first_name = mb_substr( (string) get_user_meta( $user_id, 'billing_first_name', true ), 0, 100 );
		}

		$lines   = self::lines_from_input( is_array( $input['lines'] ?? null ) ? $input['lines'] : array(), $errors );
		$product = absint( $input['add_product'] ?? 0 );
		if ( $product > 0 ) {
			$added = self::line_for( $product, max( 1, min( self::MAX_QTY, absint( $input['add_qty'] ?? 1 ) ) ) );
			if ( is_string( $added ) ) {
				$errors[] = $added;
			} else {
				$lines = self::merge( $lines, $added );
			}
		}
		$lines = array_slice( $lines, 0, self::MAX_LINES );

		$days = max( Settings::MIN_DAYS, min( Settings::MAX_DAYS, absint( $input['expires_days'] ?? Settings::all()['link_days'] ) ) );
		$note = mb_substr( sanitize_textarea_field( (string) ( $input['note'] ?? '' ) ), 0, self::NOTE_LENGTH );

		$data = array(
			'user_id'     => $user_id,
			'email'       => $email,
			'first_name'  => $first_name,
			'note'        => $note,
			'currency'    => get_woocommerce_currency(),
			'total_minor' => self::total_minor( $lines ),
			'item_count'  => array_sum( array_column( $lines, 'quantity' ) ),
			'expires_at'  => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ),
		);
		if ( ! $cart ) {
			$data['created_by'] = $by;
		}

		// Stock: reserved only when every tracked product has enough free units.
		if ( array_key_exists( 'reserve_stock', $input ) ) {
			$reserve = ! empty( $input['reserve_stock'] );
			if ( $reserve ) {
				foreach ( Stock::short( $lines, $id ) as $name => $free ) {
					$errors[] = sprintf(
						/* translators: 1: product name, 2: units free. */
						__( 'Only %2$d of "%1$s" are free to reserve, so nothing was reserved. Lower the quantity or leave the reservation off.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						$name,
						$free
					);
					$reserve = false;
				}
			}
			$data['reserve_stock'] = $reserve ? 1 : 0;
		}

		// A cart with a bad email is still kept as a draft, so the manager does not lose the products.
		if ( '' === $email || ! is_email( $email ) || strlen( $email ) > 100 ) {
			$data['email'] = '';
		}
		$saved = Carts::save_prepared( $id, $data, $lines );
		Stock::flush();
		if ( 0 === $saved ) {
			$errors[] = __( 'The cart could not be saved. Try again.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		} elseif ( array_key_exists( 'discount_type', $input ) ) {
			$problem = Coupons::sync_prepared( $saved, sanitize_key( (string) $input['discount_type'] ), $input['discount_amount'] ?? 0 );
			if ( '' !== $problem ) {
				$errors[] = $problem;
			}
		}

		return array(
			'id'     => $saved,
			'errors' => array_values( $errors ),
		);
	}

	/**
	 * Sends the prepared cart by email and marks it as sent.
	 *
	 * @param int $id Prepared cart ID.
	 * @return string Empty on success, else the reason.
	 */
	public static function send( int $id ): string {
		$cart = Carts::get( $id );
		if ( ! $cart || Carts::ORIGIN_PREPARED !== $cart['origin'] || ! in_array( $cart['status'], Carts::PREPARED_OPEN, true ) ) {
			return __( 'This cart can no longer be sent.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}
		if ( '' === $cart['email'] ) {
			return __( 'Add the customer\'s email address before sending.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}
		if ( ! Carts::lines( $id ) ) {
			return __( 'Add at least one product before sending.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}

		$email = self::email();
		if ( ! $email || ! $email->is_enabled() ) {
			return __( 'The "Prepared cart" email is turned off in WooCommerce > Settings > Emails. Turn it on, or copy the link and send it yourself.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}
		if ( ! $email->send_for_cart( $cart ) ) {
			return __( 'The email could not be sent. Check that your site can send email, or copy the link and send it yourself.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}

		if ( Carts::STATUS_DRAFT === $cart['status'] ) {
			Carts::set_status( $id, Carts::STATUS_SENT );
		}
		Carts::add_event( $id, Carts::EVENT_SENT );

		return '';
	}

	/**
	 * Marks a draft as sent when the manager shares the link by other means.
	 *
	 * @param int $id Prepared cart ID.
	 */
	public static function mark_shared( int $id ): void {
		$cart = Carts::get( $id );
		if ( $cart && Carts::ORIGIN_PREPARED === $cart['origin'] && Carts::STATUS_DRAFT === $cart['status'] && Carts::lines( $id ) ) {
			Carts::set_status( $id, Carts::STATUS_SENT );
			Carts::add_event( $id, Carts::EVENT_SENT );
		}
	}

	/**
	 * Turns a cart from the shop into a prepared draft with the same customer and products.
	 * The original stops: no more reminders for it.
	 *
	 * @param int $id Cart from the shop.
	 * @param int $by Manager user ID.
	 * @return int New prepared cart ID, 0 when the cart cannot be converted.
	 */
	public static function convert( int $id, int $by ): int {
		$cart = Carts::get( $id );
		if ( ! $cart || Carts::ORIGIN_ABANDONED !== $cart['origin'] || ! in_array( $cart['status'], array_merge( Carts::OPEN_STATUSES, array( Carts::STATUS_EXPIRED ) ), true ) ) {
			return 0;
		}

		$lines = array();
		foreach ( Carts::lines( $id ) as $line ) {
			$attributes = json_decode( (string) $line['attributes'], true );
			$lines[]    = array(
				'product_id'         => (int) $line['product_id'],
				'variation_id'       => (int) $line['variation_id'],
				'quantity'           => (int) $line['quantity'],
				'attributes'         => is_array( $attributes ) ? $attributes : array(),
				'agreed_price_minor' => null,
			);
		}

		$new = Carts::save_prepared(
			0,
			array(
				'user_id'     => (int) $cart['user_id'],
				'email'       => (string) $cart['email'],
				'first_name'  => (string) $cart['first_name'],
				'currency'    => (string) $cart['currency'],
				'total_minor' => self::total_minor( $lines ),
				'item_count'  => array_sum( array_column( $lines, 'quantity' ) ),
				'expires_at'  => gmdate( 'Y-m-d H:i:s', time() + Settings::all()['link_days'] * DAY_IN_SECONDS ),
				'created_by'  => $by,
			),
			$lines
		);

		if ( $new > 0 ) {
			Carts::set_status( $id, Carts::STATUS_CANCELLED );
			Carts::add_event( $id, Carts::EVENT_CONVERTED );
		}

		return $new;
	}

	/**
	 * Cancels a prepared cart: its link stops working.
	 *
	 * @param int $id Prepared cart ID.
	 */
	public static function cancel( int $id ): void {
		$cart = Carts::get( $id );
		if ( $cart && Carts::ORIGIN_PREPARED === $cart['origin'] && in_array( $cart['status'], Carts::PREPARED_OPEN, true ) ) {
			Carts::set_status( $id, Carts::STATUS_CANCELLED );
		}
	}

	/**
	 * Expires prepared carts past their date. Called by the sweep.
	 *
	 * @param int $now Current Unix time.
	 * @return int Carts handled.
	 */
	public static function expire( int $now ): int {
		$found = Carts::expired_prepared( gmdate( 'Y-m-d H:i:s', $now ), Jobs::BATCH );
		foreach ( $found as $id => $status ) {
			Carts::move( array( $id ), $status, Carts::STATUS_EXPIRED, Carts::EVENT_EXPIRED );
		}

		return count( $found );
	}

	/**
	 * Logged-in customers see once per session that a cart is waiting for them.
	 */
	public static function tell_customer(): void {
		// @phpstan-ignore booleanNot.alwaysFalse (The session is null outside the storefront.)
		if ( ! is_user_logged_in() || is_admin() || ! function_exists( 'WC' ) || ! WC()->session || wp_doing_ajax() ) {
			return;
		}
		if ( WC()->session->get( self::SESSION_TOLD ) || WC()->session->get( self::SESSION_PREPARED ) ) {
			return;
		}

		WC()->session->set( self::SESSION_TOLD, 1 );
		$user = wp_get_current_user();
		$id   = Carts::prepared_for( $user->ID, (string) $user->user_email );
		if ( $id > 0 ) {
			wc_add_notice( self::notice_text( $id ), 'notice' );
		}
	}

	/**
	 * The same message on the My Account dashboard, every time.
	 */
	public static function account_notice(): void {
		$user = wp_get_current_user();
		$id   = Carts::prepared_for( $user->ID, (string) $user->user_email );
		if ( $id > 0 ) {
			wc_print_notice( self::notice_text( $id ), 'notice' );
		}
	}

	/**
	 * Message with the link of a prepared cart.
	 *
	 * @param int $id Prepared cart ID.
	 */
	private static function notice_text( int $id ): string {
		return sprintf(
			/* translators: %s: link that opens the prepared cart. */
			__( 'We prepared a cart for you. <a href="%s" class="button">Open it</a>', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			esc_url( Links::restore_url( $id ) )
		);
	}

	/**
	 * The prepared cart email instance WooCommerce keeps.
	 */
	public static function email(): ?Emails\Prepared_Email {
		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ Emails\Prepared_Email::KEY ] ?? null;

		return $email instanceof Emails\Prepared_Email ? $email : null;
	}

	/**
	 * Reads the lines of the editor: kept quantities, removed lines dropped.
	 *
	 * @param array<mixed> $rows   Raw rows.
	 * @param string[]     $errors Problems found, added to.
	 * @return list<array{product_id: int, variation_id: int, quantity: int, attributes: array<string,string>, agreed_price_minor: int|null}>
	 */
	private static function lines_from_input( array $rows, array &$errors ): array {
		$lines = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! empty( $row['remove'] ) ) {
				continue;
			}
			$quantity = min( self::MAX_QTY, absint( $row['quantity'] ?? 0 ) );
			$item     = absint( $row['item'] ?? 0 );
			if ( $quantity < 1 || $item < 1 ) {
				continue;
			}
			$line = self::line_for( $item, $quantity );
			if ( is_array( $line ) ) {
				$price = self::price( $row['price'] ?? '' );
				if ( false === $price ) {
					$errors[] = __( 'An agreed price must be a number of zero or more. That line keeps the shop price.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
				} else {
					$line['agreed_price_minor'] = $price;
				}
				$lines = self::merge( $lines, $line );
			}
		}

		return $lines;
	}

	/**
	 * A line for a product or a variation.
	 *
	 * @param int $item     Product or variation ID.
	 * @param int $quantity Quantity.
	 * @return array{product_id: int, variation_id: int, quantity: int, attributes: array<string,string>, agreed_price_minor: int|null}|string The line, or why it cannot be added.
	 */
	private static function line_for( int $item, int $quantity ) {
		$product = wc_get_product( $item );
		if ( ! $product || ! $product->is_purchasable() ) {
			return __( 'That product cannot be bought right now, so it was not added.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}
		if ( $product->is_type( 'variable' ) || $product->is_type( 'grouped' ) || $product->is_type( 'external' ) ) {
			return __( 'Choose one exact variation, not the main product.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		}

		if ( $product instanceof \WC_Product_Variation ) {
			$attributes = array();
			foreach ( $product->get_variation_attributes() as $name => $value ) {
				if ( '' === (string) $value ) {
					return __( 'This variation leaves an option open (for example "any size"). Choose a variation with every option set.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
				}
				$attributes[ (string) $name ] = (string) $value;
			}

			return array(
				'product_id'         => $product->get_parent_id(),
				'variation_id'       => $product->get_id(),
				'quantity'           => $quantity,
				'attributes'         => $attributes,
				'agreed_price_minor' => null,
			);
		}

		return array(
			'product_id'         => $product->get_id(),
			'variation_id'       => 0,
			'quantity'           => $quantity,
			'attributes'         => array(),
			'agreed_price_minor' => null,
		);
	}

	/**
	 * Reads an agreed unit price as typed, with a dot or a comma.
	 *
	 * @param mixed $value Typed value.
	 * @return int|null|false Minor units, null for "shop price", false when it is not a valid price.
	 */
	private static function price( $value ) {
		$text = is_scalar( $value ) ? trim( str_replace( ',', '.', (string) $value ) ) : '';
		if ( '' === $text ) {
			return null;
		}
		if ( ! preg_match( '/^\d{1,9}(\.\d+)?$/', $text ) ) {
			return false;
		}

		return Capture::minor( (float) $text );
	}

	/**
	 * Adds a line, or its quantity to the same product already in the list.
	 *
	 * @param list<array{product_id: int, variation_id: int, quantity: int, attributes: array<string,string>, agreed_price_minor: int|null}> $lines Lines.
	 * @param array{product_id: int, variation_id: int, quantity: int, attributes: array<string,string>, agreed_price_minor: int|null}       $line  New line.
	 * @return list<array{product_id: int, variation_id: int, quantity: int, attributes: array<string,string>, agreed_price_minor: int|null}>
	 */
	private static function merge( array $lines, array $line ): array {
		foreach ( $lines as $index => $existing ) {
			if ( $existing['product_id'] === $line['product_id'] && $existing['variation_id'] === $line['variation_id'] ) {
				$lines[ $index ]['quantity'] = min( self::MAX_QTY, $existing['quantity'] + $line['quantity'] );
				if ( null === $existing['agreed_price_minor'] ) {
					$lines[ $index ]['agreed_price_minor'] = $line['agreed_price_minor'];
				}
				return $lines;
			}
		}
		$lines[] = $line;

		return $lines;
	}

	/**
	 * Value of lines at today's shop prices, with tax as the shop displays it.
	 *
	 * @param list<array<string,mixed>> $lines Lines.
	 */
	private static function total_minor( array $lines ): int {
		$total = 0.0;
		foreach ( $lines as $line ) {
			$product = wc_get_product( (int) ( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] ) );
			if ( $product ) {
				$args = array( 'qty' => (int) $line['quantity'] );
				if ( null !== ( $line['agreed_price_minor'] ?? null ) ) {
					$args['price'] = (int) $line['agreed_price_minor'] / ( 10 ** wc_get_price_decimals() );
				}
				$total += (float) wc_get_price_to_display( $product, $args );
			}
		}

		return Capture::minor( $total );
	}
}
