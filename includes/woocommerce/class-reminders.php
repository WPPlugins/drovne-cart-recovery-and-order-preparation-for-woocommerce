<?php
/**
 * Reminder emails for abandoned carts.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Optouts;
use Drovne\CartRecovery\Plugin;
use Drovne\CartRecovery\Settings;
use Drovne\CartRecovery\WooCommerce\Emails\Reminder_Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sweep finds the carts due for a reminder step and queues one job per cart; each job checks
 * the cart again before sending, because the customer may have ordered or opted out in between.
 */
final class Reminders {

	public const SEND  = 'drovne_crl_send_reminder';
	public const BATCH = 50;

	/**
	 * Key of the email in WooCommerce's list.
	 */
	public const EMAIL_KEY = 'Drovne_CRL_Cart_Reminder';

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( self::SEND, array( self::class, 'send' ), 10, 2 );
		add_filter( 'woocommerce_email_classes', array( self::class, 'add_email' ) );
		add_filter( 'woocommerce_email_headers', array( self::class, 'headers' ), 10, 3 );
	}

	/**
	 * Adds the email to WooCommerce.
	 *
	 * @param array<string,\WC_Email> $emails Emails.
	 * @return array<string,\WC_Email>
	 */
	public static function add_email( $emails ) {
		$emails[ self::EMAIL_KEY ]            = new Reminder_Email();
		$emails[ Emails\Prepared_Email::KEY ] = new Emails\Prepared_Email();

		return $emails;
	}

	/**
	 * The email instance WooCommerce keeps.
	 */
	public static function email(): ?Reminder_Email {
		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ self::EMAIL_KEY ] ?? null;

		return $email instanceof Reminder_Email ? $email : null;
	}

	/**
	 * Adds the one-click unsubscribe headers of RFC 8058 to the reminder.
	 *
	 * @param string $headers  Headers.
	 * @param string $email_id Email ID.
	 * @param mixed  $data     Email object: the cart row, as an object, for the reminder.
	 */
	public static function headers( $headers, $email_id, $data ): string {
		if ( Reminder_Email::ID !== $email_id || ! is_object( $data ) || empty( $data->id ) ) {
			return (string) $headers;
		}

		return (string) $headers
			. 'List-Unsubscribe: <' . esc_url_raw( Links::stop_url( (int) $data->id ) ) . ">\r\n"
			. "List-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n";
	}

	/**
	 * Queues the reminders that are due. Called by the sweep.
	 *
	 * @param int $now Current Unix time.
	 */
	public static function queue( int $now ): void {
		$settings = Settings::all();
		$email    = self::email();
		if ( ! $email || ! $email->is_enabled() ) {
			return;
		}

		for ( $step = 1; $step <= $settings['reminder_steps']; $step++ ) {
			$before = gmdate( 'Y-m-d H:i:s', $now - (int) $settings[ 'reminder_' . $step . '_hours' ] * HOUR_IN_SECONDS );
			foreach ( Carts::due_for_reminder( $step, $before, $settings['require_consent'], self::BATCH ) as $cart_id ) {
				as_enqueue_async_action( self::SEND, array( $cart_id, $step ), Plugin::ACTION_GROUP, true );
			}
		}
	}

	/**
	 * Sends one reminder, after checking the cart again.
	 *
	 * @param int $cart_id Cart ID.
	 * @param int $step    Reminder step, from 1.
	 */
	public static function send( $cart_id, $step ): void {
		$cart_id = (int) $cart_id;
		$step    = (int) $step;
		$cart    = Carts::get( $cart_id );
		if ( ! $cart || ! self::eligible( $cart, $step ) ) {
			return;
		}

		$discount_from = Settings::all()['reminder_discount_step'];
		if ( $discount_from > 0 && $step >= $discount_from ) {
			Coupons::for_reminder( $cart );
			$cart = Carts::get( $cart_id ) ?? $cart;
		}

		$email = self::email();
		if ( $email && $email->send_for_cart( $cart, $step ) ) {
			Carts::add_event( $cart_id, Carts::EVENT_EMAIL_SENT, $step );
		}
	}

	/**
	 * Whether a cart may receive a reminder step now.
	 *
	 * @param array<string,mixed> $cart Cart row.
	 * @param int                 $step Step.
	 */
	public static function eligible( array $cart, int $step ): bool {
		$settings = Settings::all();

		if ( Carts::ORIGIN_ABANDONED !== $cart['origin'] || Carts::STATUS_ABANDONED !== $cart['status'] ) {
			return false;
		}
		if ( $step < 1 || $step > $settings['reminder_steps'] || '' === (string) $cart['email'] ) {
			return false;
		}
		if ( $settings['require_consent'] && empty( $cart['consent_at'] ) ) {
			return false;
		}
		if ( Carts::last_reminder_step( (int) $cart['id'] ) !== $step - 1 ) {
			return false;
		}

		return ! Optouts::has( (string) $cart['email'] );
	}
}
