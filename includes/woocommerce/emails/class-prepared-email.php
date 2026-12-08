<?php
/**
 * The email that delivers a prepared cart.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce\Emails;

use Drovne\CartRecovery\WooCommerce\Links;
use WC_Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sent when the manager clicks "Send by email". It answers the customer's own request, so it carries
 * no reminder sequence; its text can be edited under WooCommerce > Settings > Emails.
 */
final class Prepared_Email extends WC_Email {

	public const ID  = 'drovne_crl_prepared_cart';
	public const KEY = 'Drovne_CRL_Prepared_Cart';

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
		$this->title          = __( 'Prepared cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		$this->description    = __( 'Sent by DROVNE Cart Recovery and Order Preparation when you prepare a cart for a customer and click "Save and send by email".', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
		$this->template_base  = dirname( DROVNE_CRL_FILE ) . '/includes/templates/';
		$this->template_html  = 'emails/drovne-prepared-cart.php';
		$this->template_plain = 'emails/plain/drovne-prepared-cart.php';
		$this->placeholders   = array(
			'{customer_first_name}' => '',
		);

		parent::__construct();
	}

	/**
	 * Default subject.
	 */
	public function get_default_subject() {
		return __( '{site_title} prepared a cart for you', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}

	/**
	 * Default heading.
	 */
	public function get_default_heading() {
		return __( 'Your cart is ready', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}

	/**
	 * Default text under the products.
	 */
	public function get_default_additional_content() {
		return __( 'You can change quantities or add other products before you pay. Reply to this email if you have a question.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}

	/**
	 * Sends the email for a prepared cart.
	 *
	 * @param array<string,mixed> $cart Cart row.
	 * @return bool Whether the email went out.
	 */
	public function send_for_cart( array $cart ): bool {
		$this->setup_locale();

		$this->object                                = (object) $cart;
		$this->recipient                             = (string) $cart['email'];
		$this->placeholders['{customer_first_name}'] = (string) $cart['first_name'];
		$this->lines                                 = Reminder_Email::lines( (int) $cart['id'] );

		$sent = $this->lines ? $this->send_notification() : false;

		$this->restore_locale();

		return $sent;
	}

	/**
	 * Arguments of both templates.
	 *
	 * @param bool $plain Plain text.
	 * @return array<string,mixed>
	 */
	private function template_args( bool $plain ): array {
		$cart    = is_object( $this->object ) ? (array) $this->object : array();
		$expires = isset( $cart['expires_at'] ) && is_string( $cart['expires_at'] ) ? strtotime( $cart['expires_at'] . ' UTC' ) : false;

		return array(
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'first_name'         => (string) ( $cart['first_name'] ?? '' ),
			'note'               => (string) ( $cart['note'] ?? '' ),
			// The email preview of WooCommerce has no cart: it shows a sample line.
			'lines'              => $this->lines ? $this->lines : array(
				array(
					'name'     => __( 'Sample product', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
					'quantity' => 1,
					'price'    => wc_price( 10 ),
					'image'    => '',
				),
			),
			'restore_url'        => Links::restore_url( (int) ( $cart['id'] ?? 0 ) ),
			'coupon'             => isset( $cart['coupon_code'] ) ? Reminder_Email::coupon_args( $cart ) : null,
			'expires'            => false === $expires ? '' : wp_date( (string) get_option( 'date_format' ), $expires ),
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
