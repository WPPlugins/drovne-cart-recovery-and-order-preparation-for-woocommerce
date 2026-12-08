<?php
/**
 * Cart reminder email, plain text.
 *
 * A theme can override it by copying it to yourtheme/woocommerce/emails/plain/drovne-cart-reminder.php.
 *
 * @package Drovne\CartRecovery
 *
 * @var string                                                                 $email_heading      Heading.
 * @var string                                                                 $additional_content Text under the products.
 * @var string                                                                 $first_name         Customer's first name, may be empty.
 * @var list<array{name: string, quantity: int, price: string, image: string}> $lines              Products.
 * @var string                                                                 $restore_url        Link that reopens the cart.
 * @var string                                                                 $stop_url           Link that stops reminders.
 * @var array{code: string, label: string}|null                                 $coupon             Coupon of the cart.
 * @var string                                                                 $reason             Why the customer receives the email.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";

if ( '' !== $first_name ) {
	/* translators: %s: customer's first name. */
	echo esc_html( sprintf( __( 'Hi %s,', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $first_name ) ) . "\n";
} else {
	echo esc_html__( 'Hi,', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) . "\n";
}
echo esc_html__( 'you left these products in your cart. We kept it for you: one click and you are back at the checkout.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) . "\n\n";

foreach ( $lines as $drovne_crl_line ) {
	echo esc_html( $drovne_crl_line['name'] . ' × ' . $drovne_crl_line['quantity'] . ' — ' . html_entity_decode( wp_strip_all_tags( $drovne_crl_line['price'] ), ENT_QUOTES, 'UTF-8' ) ) . "\n";
}

if ( ! empty( $coupon ) ) {
	/* translators: 1: discount, such as "10% off", 2: coupon code. */
	echo esc_html( sprintf( __( '%1$s with code %2$s, already applied when you open your cart.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $coupon['label'], $coupon['code'] ) ) . "\n";
}

echo "\n" . esc_html__( 'Complete your order', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) . ': ' . esc_url( $restore_url ) . "\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}

echo esc_html( $reason ) . "\n";
echo esc_html__( 'Stop these reminders', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) . ': ' . esc_url( $stop_url ) . "\n";
