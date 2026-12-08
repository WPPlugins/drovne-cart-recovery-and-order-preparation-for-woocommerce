<?php
/**
 * The cart reminder email.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce\Emails;

use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\WooCommerce\Links;
use WC_Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A WooCommerce email, so it uses the shop's email template, can be edited and turned off under
 * WooCommerce > Settings > Emails, and goes out through whatever sends the shop's other emails.
 */
final class Reminder_Email extends WC_Email {

	public const ID = 'drovne_crl_cart_reminder';

	/**
	 * Reminder step being sent, from 1.
	 *
	 * @var int
	 */
	public int $step = 1;

	/**
	 * Lines of the cart, ready for the template.
	 *
	 * @var list<array{name: string, quantity: int, price: string, image: string}>
	 */
	public array $lines = array();

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = self::ID;
		$this->customer_email = true;
		$this->title          = __( 'Cart reminder', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		$this->description    = __( 'Sent by DROVNE Cart Recovery and Order Preparation to customers who left products in their cart and agreed to reminders. The number of reminders and their timing are set in Cart Recovery > Settings.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		$this->template_base  = dirname( DROVNE_CRL_FILE ) . '/includes/templates/';
		$this->template_html  = 'emails/drovne-cart-reminder.php';
		$this->template_plain = 'emails/plain/drovne-cart-reminder.php';
		$this->placeholders   = array(
			'{customer_first_name}' => '',
		);

		parent::__construct();
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( 'You left something in your cart at {site_title}', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( 'Your cart is waiting for you', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}

	/**
	 * Default text under the products.
	 */
	public function get_default_additional_content() {
		return __( 'If you have a question about these products, reply to this email.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}

	/**
	 * Sends the reminder for a cart.
	 *
	 * @param array<string,mixed> $cart Cart row.
	 * @param int                 $step Reminder step, from 1.
	 * @return bool Whether the email went out.
	 */
	public function send_for_cart( array $cart, int $step ): bool {
		$this->setup_locale();

		$this->object                                = (object) $cart;
		$this->step                                  = $step;
		$this->recipient                             = (string) $cart['email'];
		$this->placeholders['{customer_first_name}'] = (string) $cart['first_name'];
		$this->lines                                 = self::lines( (int) $cart['id'] );

		$sent = $this->lines ? $this->send_notification() : false;

		$this->restore_locale();

		return $sent;
	}

	/**
	 * Code and label of the cart's coupon, for the templates.
	 *
	 * @param array<string,mixed> $cart Cart row.
	 * @return array{code: string, label: string}|null
	 */
	public static function coupon_args( array $cart ): ?array {
		$details = \Drovne\CartRecovery\WooCommerce\Coupons::details( $cart );

		return $details ? array(
			'code'  => strtoupper( (string) $cart['coupon_code'] ),
			'label' => $details['label'],
		) : null;
	}

	/**
	 * Products of a cart as the customer will see them. Products no longer sold are left out.
	 *
	 * @param int $cart_id Cart ID.
	 * @return list<array{name: string, quantity: int, price: string, image: string}>
	 */
	public static function lines( int $cart_id ): array {
		$lines = array();
		foreach ( Carts::lines( $cart_id ) as $line ) {
			$product = wc_get_product( (int) ( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] ) );
			if ( ! $product || ! $product->is_purchasable() ) {
				continue;
			}

			$quantity = (int) $line['quantity'];
			$args     = array( 'qty' => $quantity );
			if ( null !== $line['agreed_price_minor'] ) {
				$args['price'] = (int) $line['agreed_price_minor'] / ( 10 ** wc_get_price_decimals() );
			}
			$lines[] = array(
				'name'     => $product->get_name(),
				'quantity' => $quantity,
				'price'    => wc_price( (float) wc_get_price_to_display( $product, $args ) ),
				'image'    => (string) wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_gallery_thumbnail' ),
			);
		}

		return $lines;
	}

	/**
	 * Arguments of both templates.
	 *
	 * @param bool $plain Plain text.
	 * @return array<string,mixed>
	 */
	private function template_args( bool $plain ): array {
		$cart = is_object( $this->object ) ? (array) $this->object : array();

		return array(
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'first_name'         => (string) ( $cart['first_name'] ?? '' ),
			// The email preview of WooCommerce has no cart: it shows a sample line.
			'lines'              => $this->lines ? $this->lines : array(
				array(
					'name'     => __( 'Sample product', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
					'quantity' => 1,
					'price'    => wc_price( 10 ),
					'image'    => '',
				),
			),
			'step'               => $this->step,
			'restore_url'        => Links::restore_url( (int) ( $cart['id'] ?? 0 ) ),
			'stop_url'           => Links::stop_url( (int) ( $cart['id'] ?? 0 ) ),
			'coupon'             => isset( $cart['coupon_code'] ) ? self::coupon_args( $cart ) : null,
			'reason'             => empty( $cart['consent_at'] )
				? __( 'You receive this email because you left products in your cart at our shop.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
				: __( 'You receive this email because you asked for a reminder at checkout.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}

	/**
	 * HTML body.
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * Plain text body.
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}
}
