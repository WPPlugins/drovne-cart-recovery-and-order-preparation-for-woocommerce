<?php
/**
 * One cart in detail, with its timeline.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Admin_Page;
use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Optouts;
use Drovne\CartRecovery\Settings;
use Drovne\CartRecovery\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only page: what the cart holds, who it belongs to, and everything that happened to it.
 */
final class Cart_View {

	/**
	 * Address of a cart's page.
	 *
	 * @param int $id Cart ID.
	 */
	public static function url( int $id ): string {
		return Admin_Page::url( '-carts', array( 'cart' => $id ) );
	}

	/**
	 * Prints the page.
	 *
	 * @param int $id Cart ID.
	 */
	public static function render( int $id ): void {
		$cart = Carts::get( $id );
		if ( ! $cart ) {
			echo '<section class="drovne-crl-card"><div class="drovne-crl-card-body"><p>' . esc_html__( 'This cart no longer exists. Carts are deleted after the retention period.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) . '</p></div></section>';
			return;
		}

		$lines    = Carts::lines( $id );
		$events   = Carts::events( $id );
		$prepared = Carts::ORIGIN_PREPARED === $cart['origin'];
		$open     = in_array( $cart['status'], $prepared ? Carts::PREPARED_OPEN : Carts::OPEN_STATUSES, true );
		$order    = (int) $cart['order_id'] > 0 ? wc_get_order( (int) $cart['order_id'] ) : false;
		$order    = $order instanceof \WC_Order ? $order : null;
		$discount = Coupons::details( $cart );
		?>
		<p class="drovne-crl-back"><a href="<?php echo esc_url( Admin_Page::url( '-carts' ) ); ?>">&larr; <?php esc_html_e( 'All carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></a></p>

		<div class="drovne-crl-columns">
			<div>
				<section class="drovne-crl-card">
					<div class="drovne-crl-card-head drovne-crl-head-row">
						<div>
							<h2><?php echo esc_html( '' !== $cart['email'] ? (string) $cart['email'] : __( 'No email yet', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) ); ?></h2>
							<p>
								<?php
								/* translators: 1: cart number, 2: origin, such as "From the shop". */
								echo esc_html( sprintf( __( 'Cart #%1$d · %2$s', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $id, Ui::origin_label( (string) $cart['origin'] ) ) );
								?>
							</p>
						</div>
						<?php Ui::pill( Ui::status_label( (string) $cart['status'] ), Ui::status_tone( (string) $cart['status'] ) ); ?>
					</div>
					<div class="drovne-crl-card-body">
						<dl class="drovne-crl-facts">
							<?php
							self::fact( __( 'First name', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), '' !== $cart['first_name'] ? (string) $cart['first_name'] : '—' );
							self::fact( __( 'Account', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), (int) $cart['user_id'] > 0 ? ( get_userdata( (int) $cart['user_id'] ) ? get_userdata( (int) $cart['user_id'] )->display_name : '#' . $cart['user_id'] ) : __( 'Guest', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
							if ( ! $prepared ) {
								$reminders = Optouts::has( (string) $cart['email'] ) ? __( 'Stopped', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : ( $cart['consent_at'] ? sprintf( /* translators: %s: date and time. */ __( 'Allowed since %s', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), self::when( (string) $cart['consent_at'] ) ) : __( 'Not allowed', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
								self::fact( __( 'Reminders', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $reminders );
							}
							self::fact( __( 'Value', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), Ui::money( (int) $cart['total_minor'], (string) $cart['currency'] ) );
							if ( $discount ) {
								self::fact( __( 'Discount', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $discount['label'] . ' · ' . strtoupper( (string) $cart['coupon_code'] ) );
							}
							if ( $prepared ) {
								self::fact( __( 'Stock', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), (int) $cart['reserve_stock'] ? __( 'Reserved', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : __( 'Not reserved', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
							}
							if ( $cart['expires_at'] ) {
								self::fact( __( 'Link works until', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), self::when( (string) $cart['expires_at'] ) );
							} elseif ( ! $prepared && $open ) {
								$until = strtotime( (string) $cart['last_activity_at'] . ' UTC' ) + Settings::all()['link_days'] * DAY_IN_SECONDS;
								self::fact( __( 'Link works until', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), self::when( gmdate( 'Y-m-d H:i:s', $until ) ) );
							}
							?>
							<?php if ( $order ) : ?>
								<div>
									<dt><?php esc_html_e( 'Order', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></dt>
									<dd><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php echo esc_html( '#' . $order->get_order_number() ); ?></a> · <?php echo esc_html( html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ) ); ?></dd>
								</div>
							<?php endif; ?>
						</dl>
					</div>
					<?php $convertible = ! $prepared && in_array( $cart['status'], array_merge( Carts::OPEN_STATUSES, array( Carts::STATUS_EXPIRED ) ), true ); ?>
					<?php if ( $prepared || $convertible ) : ?>
					<div class="drovne-crl-actions">
						<?php if ( $prepared ) : ?>
							<a class="drovne-crl-btn is-primary" href="<?php echo esc_url( Editor::url( $id ) ); ?>"><?php echo $open ? esc_html__( 'Edit', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : esc_html__( 'View in the editor', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></a>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="drovne_crl_convert" />
								<input type="hidden" name="cart" value="<?php echo esc_attr( (string) $id ); ?>" />
								<?php wp_nonce_field( 'drovne_crl_convert_' . $id ); ?>
								<button type="submit" class="drovne-crl-btn is-primary"><?php esc_html_e( 'Prepare from this', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
					<?php endif; ?>
				</section>

				<section class="drovne-crl-card">
					<div class="drovne-crl-card-head">
						<h2><?php esc_html_e( 'Products', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
						<p><?php echo $order ? esc_html__( 'As saved before the order. The order has the final lines.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : esc_html__( 'As saved for this cart.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
					</div>
					<div class="drovne-crl-scroll">
						<table class="drovne-crl-table">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Product', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
									<th scope="col" class="is-num"><?php esc_html_e( 'Quantity', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
									<th scope="col" class="is-num"><?php esc_html_e( 'Agreed price', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( ! $lines ) : ?>
									<tr><td colspan="3" class="is-empty-row"><span class="drovne-crl-muted"><?php esc_html_e( 'No products.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span></td></tr>
								<?php endif; ?>
								<?php foreach ( $lines as $line ) : ?>
									<?php $product = wc_get_product( (int) ( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] ) ); ?>
									<tr>
										<td>
											<?php if ( $product ) : ?>
												<a href="<?php echo esc_url( (string) get_edit_post_link( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() ) ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
											<?php else : ?>
												<?php echo esc_html( '#' . (int) $line['product_id'] ); ?>
											<?php endif; ?>
										</td>
										<td class="is-num"><?php echo esc_html( number_format_i18n( (int) $line['quantity'] ) ); ?></td>
										<td class="is-num"><?php echo esc_html( null === $line['agreed_price_minor'] ? '—' : Ui::money( (int) $line['agreed_price_minor'], (string) $cart['currency'] ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>
			</div>

			<section class="drovne-crl-card">
				<div class="drovne-crl-card-head">
					<h2><?php esc_html_e( 'Timeline', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Newest first. Times are in the site\'s time zone.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
				</div>
				<div class="drovne-crl-card-body">
					<?php if ( ! $events ) : ?>
						<p class="drovne-crl-muted"><?php esc_html_e( 'Nothing recorded yet.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
					<?php else : ?>
						<ol class="drovne-crl-timeline">
							<?php foreach ( array_reverse( $events ) as $event ) : ?>
								<li class="<?php echo esc_attr( 'is-' . str_replace( '_', '-', (string) $event['type'] ) ); ?>">
									<span class="drovne-crl-timeline-label"><?php echo esc_html( self::event_label( (string) $event['type'], (int) $event['step'] ) ); ?></span>
									<time datetime="<?php echo esc_attr( (string) $event['created_at'] . 'Z' ); ?>"><?php echo esc_html( self::when( (string) $event['created_at'] ) ); ?></time>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Words for an event.
	 *
	 * @param string $type Event type.
	 * @param int    $step Reminder step.
	 */
	public static function event_label( string $type, int $step ): string {
		$labels = array(
			Carts::EVENT_CAPTURED     => __( 'Cart saved', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::EVENT_ABANDONED    => __( 'Left idle: abandoned', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::EVENT_EXPIRED      => _x( 'Expired', 'event in the timeline of a cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::EVENT_RESTORED     => __( 'Opened from the link', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::EVENT_ORDERED      => _x( 'Ordered', 'event in the timeline of a cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::EVENT_UNSUBSCRIBED => __( 'Reminders stopped', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::EVENT_CREATED      => __( 'Prepared by the shop', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::EVENT_SENT         => __( 'Sent to the customer', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::EVENT_CONVERTED    => __( 'Turned into a prepared cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
		);
		if ( Carts::EVENT_EMAIL_SENT === $type ) {
			/* translators: %d: reminder number. */
			return sprintf( __( 'Reminder %d sent', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $step );
		}

		return $labels[ $type ] ?? $type;
	}

	/**
	 * Stored UTC time in the site's format and time zone.
	 *
	 * @param string $utc Time as stored.
	 */
	private static function when( string $utc ): string {
		$time = strtotime( $utc . ' UTC' );

		return false === $time ? '' : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	/**
	 * Prints one fact of the cart.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 */
	private static function fact( string $label, string $value ): void {
		echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
	}
}
