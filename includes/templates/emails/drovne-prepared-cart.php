<?php
/**
 * Prepared cart email, HTML.
 *
 * A theme can override it by copying it to yourtheme/woocommerce/emails/drovne-prepared-cart.php.
 *
 * @package Drovne\CartRecovery
 *
 * @var string                                                                 $email_heading      Heading.
 * @var string                                                                 $additional_content Text under the products.
 * @var string                                                                 $first_name         Customer's first name, may be empty.
 * @var string                                                                 $note               Message from the shop, may be empty.
 * @var list<array{name: string, quantity: int, price: string, image: string}> $lines              Products.
 * @var string                                                                 $restore_url        Link that opens the cart.
 * @var string                                                                 $expires            Last day of the link, formatted, may be empty.
 * @var array{code: string, label: string}|null $coupon Coupon of the cart.
 * @var \WC_Email                                                              $email              Email object.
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
<p><?php esc_html_e( 'we put these products in a cart for you. Open it, check it, and complete the order when you are ready.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>

<?php if ( '' !== $note ) : ?>
	<div style="margin: 0 0 24px; padding: 12px 16px; border-left: 4px solid #0e7c72; background: #f6f8f9;">
		<?php echo wp_kses_post( wpautop( esc_html( $note ) ) ); ?>
	</div>
<?php endif; ?>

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

<p style="text-align: center; margin: 0 0 12px;">
	<a href="<?php echo esc_url( $restore_url ); ?>" style="display: inline-block; padding: 12px 24px; border-radius: 6px; background: #1b2440; color: #ffffff; font-weight: bold; text-decoration: none;"><?php esc_html_e( 'Open your cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></a>
</p>
<?php if ( '' !== $expires ) : ?>
	<p style="text-align: center; font-size: 12px; color: #7c8a93; margin: 0 0 24px;">
		<?php
		/* translators: %s: date. */
		echo esc_html( sprintf( __( 'The link works until %s.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $expires ) );
		?>
	</p>
<?php endif; ?>

<?php if ( $additional_content ) : ?>
	<p><?php echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) ); ?></p>
<?php endif; ?>

<?php
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook, fired as WooCommerce's templates do.
