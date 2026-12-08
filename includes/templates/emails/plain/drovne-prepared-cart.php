<?php
/**
 * Prepared cart email, plain text.
 *
 * A theme can override it by copying it to yourtheme/woocommerce/emails/plain/drovne-prepared-cart.php.
 *
 * @package Drovne\CartRecovery
 *
 * @var string                                                                 $email_heading      Heading.
 * @var string                                                                 $additional_content Text under the products.
 * @var string                                                                 $first_name         Customer's first name, may be empty.
 * @var string                                                                 $note               Message from the shop, may be empty.
 * @var list<array{name: string, quantity: int, price: string, image: string}> $lines              Products.
 * @var string                                                                 $restore_url        Link that opens the cart.
 * @var array{code: string, label: string}|null                                 $coupon             Coupon of the cart.
 * @var string                                                                 $expires            Last day of the link, formatted, may be empty.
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
echo esc_html__( 'we put these products in a cart for you. Open it, check it, and complete the order when you are ready.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) . "\n\n";

if ( '' !== $note ) {
	echo esc_html( $note ) . "\n\n";
}

foreach ( $lines as $drovne_crl_line ) {
	echo esc_html( $drovne_crl_line['name'] . ' × ' . $drovne_crl_line['quantity'] . ' — ' . html_entity_decode( wp_strip_all_tags( $drovne_crl_line['price'] ), ENT_QUOTES, 'UTF-8' ) ) . "\n";
}

if ( ! empty( $coupon ) ) {
	/* translators: 1: discount, such as "10% off", 2: coupon code. */
	echo esc_html( sprintf( __( '%1$s with code %2$s, already applied when you open your cart.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $coupon['label'], $coupon['code'] ) ) . "\n";
}

echo "\n" . esc_html__( 'Open your cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) . ': ' . esc_url( $restore_url ) . "\n";
if ( '' !== $expires ) {
	/* translators: %s: date. */
	echo esc_html( sprintf( __( 'The link works until %s.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $expires ) ) . "\n";
}
echo "\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}
