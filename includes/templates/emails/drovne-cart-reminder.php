<?php
/**
 * Cart reminder email, HTML.
 *
 * A theme can override it by copying it to yourtheme/woocommerce/emails/drovne-cart-reminder.php.
 *
 * @package Drovne\CartRecovery
 *
 * @var string                                                                     $email_heading      Heading.
 * @var string                                                                     $additional_content Text under the products.
 * @var string                                                                     $first_name         Customer's first name, may be empty.
 * @var list<array{name: string, quantity: int, price: string, image: string}>     $lines              Products.
 * @var string                                                                     $restore_url        Link that reopens the cart.
 * @var string                                                                     $stop_url           Link that stops reminders.
 * @var string                                                                     $reason             Why the customer receives the email.
 * @var array{code: string, label: string}|null $coupon Coupon of the cart.
 * @var \WC_Email                                                                  $email              Email object.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook, fired as WooCommerce's templates do.
?>

<p>
	<?php
	if ( '' !== $first_name ) {
		/* translators: %s: customer's first name. */
		echo esc_html( sprintf( __( 'Hi %s,', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $first_name ) );
	} else {
		esc_html_e( 'Hi,', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}
	?>
</p>
<p><?php esc_html_e( 'you left these products in your cart. We kept it for you: one click and you are back at the checkout.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>

<table cellspacing="0" cellpadding="6" border="1" style="width: 100%; border-collapse: collapse; margin: 0 0 24px;">
	<thead>
		<tr>
			<th scope="col" style="text-align: left;"><?php esc_html_e( 'Product', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
			<th scope="col" style="text-align: center;"><?php esc_html_e( 'Quantity', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
			<th scope="col" style="text-align: right;"><?php esc_html_e( 'Price', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $lines as $drovne_crl_line ) : ?>
			<tr>
				<td style="text-align: left; vertical-align: middle;">
					<?php if ( '' !== $drovne_crl_line['image'] ) : ?>
						<img src="<?php echo esc_url( $drovne_crl_line['image'] ); ?>" alt="" width="48" height="48" style="vertical-align: middle; margin-right: 10px; border-radius: 4px;" />
					<?php endif; ?>
					<?php echo esc_html( $drovne_crl_line['name'] ); ?>
				</td>
				<td style="text-align: center; vertical-align: middle;"><?php echo esc_html( (string) $drovne_crl_line['quantity'] ); ?></td>
				<td style="text-align: right; vertical-align: middle;"><?php echo wp_kses_post( $drovne_crl_line['price'] ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

<?php if ( ! empty( $coupon ) ) : ?>
	<p style="text-align: center; margin: 0 0 16px; padding: 12px; border: 2px dashed #0e7c72; border-radius: 6px;">
		<?php
		/* translators: 1: discount, such as "10% off", 2: coupon code. */
		echo esc_html( sprintf( __( '%1$s with code %2$s, already applied when you open your cart.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $coupon['label'], $coupon['code'] ) );
		?>
	</p>
<?php endif; ?>

<p style="text-align: center; margin: 0 0 24px;">
	<a href="<?php echo esc_url( $restore_url ); ?>" style="display: inline-block; padding: 12px 24px; border-radius: 6px; background: #1b2440; color: #ffffff; font-weight: bold; text-decoration: none;"><?php esc_html_e( 'Complete your order', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></a>
</p>

<?php if ( $additional_content ) : ?>
	<p><?php echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) ); ?></p>
<?php endif; ?>

<p style="font-size: 12px; color: #7c8a93;">
	<?php echo esc_html( $reason ); ?>
	<a href="<?php echo esc_url( $stop_url ); ?>" style="color: #7c8a93;"><?php esc_html_e( 'Stop these reminders', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></a>
</p>

<?php
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook, fired as WooCommerce's templates do.
