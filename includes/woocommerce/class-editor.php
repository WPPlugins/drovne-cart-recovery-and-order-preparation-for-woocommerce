<?php
/**
 * The page where the shop prepares a cart.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Admin_Page;
use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Settings;
use Drovne\CartRecovery\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every button posts the whole form, so the page works without a script of its own: adding a product
 * saves the draft and shows it again. Customer and product search use WooCommerce's own fields.
 */
final class Editor {

	public const SUFFIX = '-edit';

	/**
	 * Registers the form handlers.
	 */
	public static function register(): void {
		add_action( 'admin_post_drovne_crl_prepared_save', array( self::class, 'handle_save' ) );
		add_action( 'admin_post_drovne_crl_convert', array( self::class, 'handle_convert' ) );
	}

	/**
	 * Address of the editor.
	 *
	 * @param int                 $id   Prepared cart ID, 0 for a new one.
	 * @param array<string,mixed> $args Extra query arguments.
	 */
	public static function url( int $id = 0, array $args = array() ): string {
		return Admin_Page::url( self::SUFFIX, array_merge( $id > 0 ? array( 'cart' => $id ) : array(), $args ) );
	}

	/**
	 * Loads WooCommerce's search fields and the copy button.
	 */
	public static function enqueue(): void {
		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'drovne-crl-admin', plugins_url( 'assets/js/admin.js', DROVNE_CRL_FILE ), array(), DROVNE_CRL_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'drovne-crl-admin',
			'drovneCrlAdmin',
			array(
				'copied' => __( 'Copied', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			)
		);
	}

	/**
	 * Prints the editor.
	 */
	public static function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of the cart to show.
		$id   = isset( $_GET['cart'] ) ? absint( $_GET['cart'] ) : 0;
		$cart = $id > 0 ? Carts::get( $id ) : null;
		if ( $cart && Carts::ORIGIN_PREPARED !== $cart['origin'] ) {
			$cart = null;
			$id   = 0;
		}
		$open     = ! $cart || in_array( $cart['status'], Carts::PREPARED_OPEN, true );
		$lines    = $cart ? Carts::lines( $id ) : array();
		$settings = Settings::all();
		$user     = $cart && (int) $cart['user_id'] > 0 ? get_userdata( (int) $cart['user_id'] ) : false;
		$expires  = $cart && $cart['expires_at'] ? strtotime( (string) $cart['expires_at'] . ' UTC' ) : false;
		$days     = false !== $expires ? max( 1, (int) ceil( ( $expires - time() ) / DAY_IN_SECONDS ) ) : $settings['link_days'];

		self::errors();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="drovne_crl_prepared_save" />
			<input type="hidden" name="cart" value="<?php echo esc_attr( (string) $id ); ?>" />
			<?php wp_nonce_field( 'drovne_crl_prepared_save' ); ?>

			<div class="drovne-crl-columns is-editor">
				<div>
					<section class="drovne-crl-card">
						<div class="drovne-crl-card-head">
							<h2><?php esc_html_e( 'Customer', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
							<p><?php esc_html_e( 'Choose a registered customer, or just type an email for a guest.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
						</div>
						<div class="drovne-crl-card-body">
							<div class="drovne-crl-field">
								<label for="drovne-crl-customer"><?php esc_html_e( 'Registered customer', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
								<select id="drovne-crl-customer" name="customer_id" class="wc-customer-search drovne-crl-wide" data-placeholder="<?php esc_attr_e( 'Search by name or email', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?>" data-allow_clear="true" <?php disabled( ! $open ); ?>>
									<?php if ( $user ) : ?>
										<option value="<?php echo esc_attr( (string) $user->ID ); ?>" selected="selected"><?php echo esc_html( $user->display_name . ' (' . $user->user_email . ')' ); ?></option>
									<?php endif; ?>
								</select>
								<span class="drovne-crl-help"><?php esc_html_e( 'Optional. A registered customer also sees a notice in the shop when logged in.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
							</div>
							<div class="drovne-crl-field">
								<label for="drovne-crl-email"><?php esc_html_e( 'Email', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
								<input type="email" id="drovne-crl-email" name="email" class="drovne-crl-wide" maxlength="100" value="<?php echo esc_attr( $cart ? (string) $cart['email'] : '' ); ?>" <?php disabled( ! $open ); ?> />
								<span class="drovne-crl-help"><?php esc_html_e( 'Leave it empty to use the email of the registered customer.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
							</div>
							<div class="drovne-crl-field">
								<label for="drovne-crl-first-name"><?php esc_html_e( 'First name', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
								<input type="text" id="drovne-crl-first-name" name="first_name" class="drovne-crl-wide" maxlength="100" value="<?php echo esc_attr( $cart ? (string) $cart['first_name'] : '' ); ?>" <?php disabled( ! $open ); ?> />
							</div>
						</div>
					</section>

					<section class="drovne-crl-card">
						<div class="drovne-crl-card-head">
							<h2><?php esc_html_e( 'Message and link', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
							<p><?php esc_html_e( 'The message appears in the email and on the cart page when the customer opens the link.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
						</div>
						<div class="drovne-crl-card-body">
							<div class="drovne-crl-field">
								<label for="drovne-crl-note"><?php esc_html_e( 'Message to the customer', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
								<textarea id="drovne-crl-note" name="note" rows="4" class="drovne-crl-wide" maxlength="<?php echo esc_attr( (string) Prepared::NOTE_LENGTH ); ?>" <?php disabled( ! $open ); ?>><?php echo esc_textarea( $cart ? (string) $cart['note'] : '' ); ?></textarea>
							</div>
							<div class="drovne-crl-field">
								<label for="drovne-crl-expires"><?php esc_html_e( 'The link works for', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
								<div class="drovne-crl-inline">
									<input type="number" id="drovne-crl-expires" name="expires_days" class="drovne-crl-short" min="<?php echo esc_attr( (string) Settings::MIN_DAYS ); ?>" max="<?php echo esc_attr( (string) Settings::MAX_DAYS ); ?>" value="<?php echo esc_attr( (string) $days ); ?>" <?php disabled( ! $open ); ?> />
									<span class="drovne-crl-unit"><?php esc_html_e( 'days', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
								</div>
							</div>
							<?php if ( $cart ) : ?>
								<div class="drovne-crl-field">
									<label for="drovne-crl-link"><?php esc_html_e( 'Link to the cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
									<div class="drovne-crl-inline drovne-crl-copy">
										<input type="text" id="drovne-crl-link" class="drovne-crl-wide" readonly="readonly" value="<?php echo esc_attr( Links::restore_url( $id ) ); ?>" />
										<button type="button" class="drovne-crl-btn" data-drovne-crl-copy="drovne-crl-link"><?php esc_html_e( 'Copy', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
									</div>
									<span class="drovne-crl-help"><?php esc_html_e( 'Send it on WhatsApp, by text message or in a chat. It works as soon as the cart is saved.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
								</div>
							<?php endif; ?>
						</div>
					</section>

					<?php
					$reserved  = $cart && (int) $cart['reserve_stock'];
					$untracked = $lines ? Stock::untracked( $lines ) : array();
					?>
					<section class="drovne-crl-card">
						<div class="drovne-crl-card-head">
							<h2><?php esc_html_e( 'Stock', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
							<p><?php esc_html_e( 'Reserved products cannot be bought by other customers until the customer orders, the link expires or you cancel the cart.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
						</div>
						<div class="drovne-crl-card-body">
							<label class="drovne-crl-switch">
								<input type="hidden" name="reserve_stock" value="0" />
								<input type="checkbox" name="reserve_stock" value="1" <?php checked( $reserved ); ?> <?php disabled( ! $open ); ?> />
								<span><?php esc_html_e( 'Reserve these products for the customer', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
							</label>
							<?php if ( $reserved && $open ) : ?>
								<p class="drovne-crl-help"><?php Ui::pill( __( 'Reserved', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), 'good' ); ?></p>
							<?php endif; ?>
							<?php if ( $untracked ) : ?>
								<p class="drovne-crl-help">
									<?php
									/* translators: %s: product names. */
									echo esc_html( sprintf( __( 'Stock is not tracked for %s, so these cannot be reserved. Turn on "Manage stock" in the product to reserve it.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), implode( ', ', $untracked ) ) );
									?>
								</p>
							<?php endif; ?>
						</div>
					</section>

					<?php $discount = $cart ? Coupons::details( $cart ) : null; ?>
					<section class="drovne-crl-card">
						<div class="drovne-crl-card-head">
							<h2><?php esc_html_e( 'Discount', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
							<p><?php esc_html_e( 'A WooCommerce coupon only for this customer\'s email, for one order, ending with the link. The link applies it by itself.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
						</div>
						<div class="drovne-crl-card-body">
							<div class="drovne-crl-field">
								<label for="drovne-crl-discount-amount"><?php esc_html_e( 'Amount', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
								<div class="drovne-crl-inline">
									<input type="text" inputmode="decimal" id="drovne-crl-discount-amount" name="discount_amount" class="drovne-crl-short" value="<?php echo esc_attr( $discount ? wc_format_localized_decimal( (string) $discount['amount'] ) : '' ); ?>" <?php disabled( ! $open ); ?> />
									<label class="screen-reader-text" for="drovne-crl-discount-type"><?php esc_html_e( 'Discount type', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
									<select id="drovne-crl-discount-type" name="discount_type" <?php disabled( ! $open ); ?>>
										<option value="" <?php selected( ! $discount ); ?>><?php esc_html_e( 'No discount', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></option>
										<option value="percent" <?php selected( $discount && 'percent' === $discount['type'] ); ?>><?php esc_html_e( '% of the products', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></option>
										<option value="fixed_cart" <?php selected( $discount && 'fixed_cart' === $discount['type'] ); ?>><?php echo esc_html( sprintf( /* translators: %s: currency symbol. */ __( '%s off the cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ) ); ?></option>
									</select>
								</div>
								<?php if ( $discount ) : ?>
									<span class="drovne-crl-help">
										<?php
										/* translators: %s: coupon code. */
										echo esc_html( sprintf( __( 'Coupon code: %s', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), strtoupper( (string) $cart['coupon_code'] ) ) );
										?>
									</span>
								<?php endif; ?>
							</div>
						</div>
					</section>
				</div>

				<section class="drovne-crl-card">
					<div class="drovne-crl-card-head drovne-crl-head-row">
						<div>
							<h2><?php esc_html_e( 'Products', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
							<p><?php esc_html_e( 'Leave the agreed price empty for the shop price of the day. An agreed price follows the line when the customer changes the quantity.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
						</div>
						<?php
						if ( $cart ) {
							Ui::pill( Ui::status_label( (string) $cart['status'] ), Ui::status_tone( (string) $cart['status'] ) );
						}
						?>
					</div>
					<div class="drovne-crl-scroll">
						<table class="drovne-crl-table">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Product', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
									<th scope="col" class="is-num"><?php esc_html_e( 'Shop price', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
									<th scope="col" class="is-num"><?php esc_html_e( 'Agreed price', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
									<th scope="col" class="is-num"><?php esc_html_e( 'Quantity', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
									<th scope="col" class="is-num"><?php esc_html_e( 'Total', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Remove', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( ! $lines ) : ?>
									<tr>
										<td colspan="6" class="is-empty-row">
											<span class="drovne-crl-empty-title"><?php esc_html_e( 'No products yet.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
											<span class="drovne-crl-muted"><?php esc_html_e( 'Search a product below and add it.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
										</td>
									</tr>
								<?php endif; ?>
								<?php foreach ( $lines as $index => $line ) : ?>
									<?php
									$item    = (int) ( $line['variation_id'] ? $line['variation_id'] : $line['product_id'] );
									$product = wc_get_product( $item );
									$price   = $product ? (float) wc_get_price_to_display( $product ) : 0.0;
									$agreed  = null === $line['agreed_price_minor'] ? '' : wc_format_decimal( (int) $line['agreed_price_minor'] / ( 10 ** wc_get_price_decimals() ), wc_get_price_decimals() );
									$unit    = '' === $agreed || ! $product ? $price : (float) wc_get_price_to_display( $product, array( 'price' => (float) $agreed ) );
									?>
									<tr>
										<td>
											<strong><?php echo esc_html( $product ? $product->get_name() : '#' . $item ); ?></strong>
											<?php if ( $product && '' !== $product->get_sku() ) : ?>
												<span class="drovne-crl-sub"><?php echo esc_html( $product->get_sku() ); ?></span>
											<?php endif; ?>
											<?php if ( ! $product || ! $product->is_purchasable() ) : ?>
												<span class="drovne-crl-sub"><?php Ui::pill( __( 'Not for sale', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), 'bad' ); ?></span>
											<?php endif; ?>
											<input type="hidden" name="<?php echo esc_attr( 'lines[' . $index . '][item]' ); ?>" value="<?php echo esc_attr( (string) $item ); ?>" />
										</td>
										<td class="is-num"><?php echo esc_html( Ui::money( Capture::minor( $price ) ) ); ?></td>
										<td class="is-num">
											<label class="screen-reader-text" for="<?php echo esc_attr( 'drovne-crl-price-' . $index ); ?>"><?php esc_html_e( 'Agreed price', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
											<input type="text" inputmode="decimal" id="<?php echo esc_attr( 'drovne-crl-price-' . $index ); ?>" name="<?php echo esc_attr( 'lines[' . $index . '][price]' ); ?>" class="drovne-crl-short" value="<?php echo esc_attr( $agreed ); ?>" placeholder="<?php echo esc_attr( wc_format_localized_price( (string) ( $product ? $product->get_price() : '' ) ) ); ?>" <?php disabled( ! $open ); ?> />
										</td>
										<td class="is-num">
											<label class="screen-reader-text" for="<?php echo esc_attr( 'drovne-crl-qty-' . $index ); ?>"><?php esc_html_e( 'Quantity', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
											<input type="number" id="<?php echo esc_attr( 'drovne-crl-qty-' . $index ); ?>" name="<?php echo esc_attr( 'lines[' . $index . '][quantity]' ); ?>" class="drovne-crl-short" min="1" max="<?php echo esc_attr( (string) Prepared::MAX_QTY ); ?>" value="<?php echo esc_attr( (string) $line['quantity'] ); ?>" <?php disabled( ! $open ); ?> />
										</td>
										<td class="is-num"><?php echo esc_html( Ui::money( Capture::minor( $unit * (int) $line['quantity'] ) ) ); ?></td>
										<td>
											<label class="drovne-crl-check">
												<input type="checkbox" name="<?php echo esc_attr( 'lines[' . $index . '][remove]' ); ?>" value="1" <?php disabled( ! $open ); ?> />
												<span class="screen-reader-text"><?php esc_html_e( 'Remove this product', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
											</label>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
							<?php if ( $lines ) : ?>
								<tfoot>
									<tr>
										<th scope="row" colspan="4"><?php esc_html_e( 'Total before discount', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
										<td class="is-num"><strong><?php echo esc_html( Ui::money( (int) $cart['total_minor'], (string) $cart['currency'] ) ); ?></strong></td>
										<td></td>
									</tr>
								</tfoot>
							<?php endif; ?>
						</table>
					</div>
					<?php if ( $open ) : ?>
						<div class="drovne-crl-card-foot drovne-crl-add-line">
							<label class="screen-reader-text" for="drovne-crl-add-product"><?php esc_html_e( 'Product to add', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
							<select id="drovne-crl-add-product" name="add_product" class="wc-product-search" data-action="woocommerce_json_search_products_and_variations" data-placeholder="<?php esc_attr_e( 'Search a product by name or SKU', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?>" data-allow_clear="true"></select>
							<label class="screen-reader-text" for="drovne-crl-add-qty"><?php esc_html_e( 'Quantity to add', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
							<input type="number" id="drovne-crl-add-qty" name="add_qty" class="drovne-crl-short" min="1" max="<?php echo esc_attr( (string) Prepared::MAX_QTY ); ?>" value="1" />
							<button type="submit" name="do" value="add" class="drovne-crl-btn"><?php esc_html_e( 'Add product', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
						</div>
					<?php endif; ?>
					<div class="drovne-crl-actions">
						<?php if ( $open ) : ?>
							<?php if ( $cart ) : ?>
								<button type="submit" name="do" value="cancel" class="drovne-crl-btn is-danger"><?php esc_html_e( 'Cancel this cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
							<?php endif; ?>
							<button type="submit" name="do" value="save" class="drovne-crl-btn"><?php esc_html_e( 'Save draft', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
							<button type="submit" name="do" value="send" class="drovne-crl-btn is-primary"><?php echo $cart && Carts::STATUS_DRAFT !== $cart['status'] ? esc_html__( 'Save and send again', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : esc_html__( 'Save and send by email', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
						<?php else : ?>
							<span class="drovne-crl-muted"><?php esc_html_e( 'This cart can no longer change.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
						<?php endif; ?>
					</div>
				</section>
			</div>
		</form>
		<?php
	}

	/**
	 * Prints the problems of the last save.
	 */
	private static function errors(): void {
		$key    = 'drovne_crl_editor_' . get_current_user_id();
		$errors = get_transient( $key );
		if ( ! is_array( $errors ) || ! $errors ) {
			return;
		}
		delete_transient( $key );
		foreach ( $errors as $error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( (string) $error ) );
		}
	}

	/**
	 * The editor's fields, each read and sanitized on its own. The caller has checked the nonce.
	 *
	 * @return array<string,mixed>
	 */
	private static function input(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle_save() checks the nonce before calling this.
		$input = array();
		foreach ( array( 'email', 'first_name', 'discount_type', 'discount_amount' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
				$input[ $key ] = sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) );
			}
		}
		if ( isset( $_POST['note'] ) && is_scalar( $_POST['note'] ) ) {
			$input['note'] = sanitize_textarea_field( wp_unslash( (string) $_POST['note'] ) );
		}
		foreach ( array( 'customer_id', 'expires_days', 'add_product', 'add_qty', 'reserve_stock' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				$input[ $key ] = absint( $_POST[ $key ] );
			}
		}

		$input['lines'] = array();
		$rows           = isset( $_POST['lines'] ) && is_array( $_POST['lines'] ) ? wp_unslash( $_POST['lines'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized in the loop below.
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$input['lines'][] = array(
				'item'     => absint( $row['item'] ?? 0 ),
				'quantity' => absint( $row['quantity'] ?? 0 ),
				'price'    => is_scalar( $row['price'] ?? null ) ? sanitize_text_field( (string) $row['price'] ) : '',
				'remove'   => ! empty( $row['remove'] ),
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return $input;
	}

	/**
	 * Saves the editor and runs the button that was pressed.
	 */
	public static function handle_save(): void {
		if ( ! current_user_can( Admin_Page::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'drovne_crl_prepared_save' );

		$id     = isset( $_POST['cart'] ) ? absint( $_POST['cart'] ) : 0;
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : 'save';
		$result = self::run( $id, $do, self::input(), get_current_user_id() );

		if ( $result['errors'] ) {
			set_transient( 'drovne_crl_editor_' . get_current_user_id(), $result['errors'], 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( $result['id'] > 0 ? self::url( $result['id'], array( 'drovne_crl_notice' => $result['notice'] ) ) : self::url() );
		exit;
	}

	/**
	 * What the handler does, without the request: testable on its own.
	 *
	 * @param int                 $id    Prepared cart ID.
	 * @param string              $todo  save, add, send or cancel.
	 * @param array<string,mixed> $input Form input.
	 * @param int                 $by    Manager user ID.
	 * @return array{id: int, errors: list<string>, notice: string}
	 */
	public static function run( int $id, string $todo, array $input, int $by ): array {
		if ( 'cancel' === $todo ) {
			Prepared::cancel( $id );
			return array(
				'id'     => $id,
				'errors' => array(),
				'notice' => 'prepared_cancelled',
			);
		}

		$saved = Prepared::save( $id, $input, $by );
		if ( 'send' === $todo && $saved['id'] > 0 && ! $saved['errors'] ) {
			$problem = Prepared::send( $saved['id'] );
			if ( '' !== $problem ) {
				$saved['errors'][] = $problem;
			} else {
				return array(
					'id'     => $saved['id'],
					'errors' => array(),
					'notice' => 'prepared_sent',
				);
			}
		}

		return array(
			'id'     => $saved['id'],
			'errors' => $saved['errors'],
			'notice' => $saved['errors'] ? '' : ( 'add' === $todo ? 'product_added' : 'prepared_saved' ),
		);
	}

	/**
	 * Turns a cart from the shop into a prepared draft and opens it.
	 */
	public static function handle_convert(): void {
		if ( ! current_user_can( Admin_Page::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$id = isset( $_POST['cart'] ) ? absint( $_POST['cart'] ) : 0;
		check_admin_referer( 'drovne_crl_convert_' . $id );

		$new = Prepared::convert( $id, get_current_user_id() );
		wp_safe_redirect( $new > 0 ? self::url( $new, array( 'drovne_crl_notice' => 'converted' ) ) : Admin_Page::url( '-carts' ) );
		exit;
	}
}
