<?php
/**
 * Shared interface pieces.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small components of the admin pages. Each one escapes its own output.
 */
final class Ui {

	/**
	 * Prints a figure card.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $note  Line under the value.
	 * @param string $tone  Empty, good or alert.
	 */
	public static function stat( string $label, string $value, string $note = '', string $tone = '' ): void {
		?>
		<div class="drovne-crl-stat<?php echo '' !== $tone ? ' is-' . esc_attr( $tone ) : ''; ?>">
			<span class="drovne-crl-stat-label"><?php echo esc_html( $label ); ?></span>
			<span class="drovne-crl-stat-value"><?php echo esc_html( $value ); ?></span>
			<?php if ( '' !== $note ) : ?>
				<span class="drovne-crl-stat-note"><?php echo esc_html( $note ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Prints a pill.
	 *
	 * @param string $label Text.
	 * @param string $tone  good, bad, busy or empty.
	 */
	public static function pill( string $label, string $tone = '' ): void {
		echo '<span class="drovne-crl-pill' . ( '' === $tone ? '' : ' is-' . esc_attr( $tone ) ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Prints a setting row with a switch.
	 *
	 * @param string $name    Field name inside the settings array.
	 * @param bool   $checked Current value.
	 * @param string $title   Title.
	 * @param string $help    Help text.
	 * @param string $label   Text next to the switch.
	 */
	public static function switch_row( string $name, bool $checked, string $title, string $help, string $label ): void {
		$id = 'drovne-crl-' . str_replace( '_', '-', $name );
		?>
		<div class="drovne-crl-setting">
			<div>
				<span class="drovne-crl-setting-title" id="<?php echo esc_attr( $id . '-title' ); ?>"><?php echo esc_html( $title ); ?></span>
				<span class="drovne-crl-help"><?php echo esc_html( $help ); ?></span>
			</div>
			<div>
				<label class="drovne-crl-switch">
					<input type="hidden" name="<?php echo esc_attr( 'settings[' . $name . ']' ); ?>" value="0" />
					<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( 'settings[' . $name . ']' ); ?>" value="1" aria-describedby="<?php echo esc_attr( $id . '-title' ); ?>" <?php checked( $checked ); ?> />
					<span><?php echo esc_html( $label ); ?></span>
				</label>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints a setting row with a number and its unit.
	 *
	 * @param string $name  Field name inside the settings array.
	 * @param int    $value Current value.
	 * @param int    $min   Lowest value.
	 * @param int    $max   Highest value.
	 * @param string $title Title.
	 * @param string $help  Help text.
	 * @param string $unit  Unit shown after the field.
	 */
	public static function number_row( string $name, int $value, int $min, int $max, string $title, string $help, string $unit ): void {
		$id = 'drovne-crl-' . str_replace( '_', '-', $name );
		?>
		<div class="drovne-crl-setting">
			<div>
				<label class="drovne-crl-setting-title" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label>
				<span class="drovne-crl-help" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_html( $help ); ?></span>
			</div>
			<div class="drovne-crl-inline">
				<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( 'settings[' . $name . ']' ); ?>" class="drovne-crl-short" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" step="1" required value="<?php echo esc_attr( (string) $value ); ?>" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>" />
				<span class="drovne-crl-unit"><?php echo esc_html( $unit ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Human label of a cart status.
	 *
	 * @param string $status Status key.
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			Carts::STATUS_ACTIVE    => _x( 'In progress', 'status of one cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::STATUS_ABANDONED => _x( 'Abandoned', 'status of one cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::STATUS_DRAFT     => _x( 'Draft', 'status of one cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::STATUS_SENT      => _x( 'Sent', 'status of one cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::STATUS_RESTORED  => _x( 'Reopened', 'status of one cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::STATUS_ORDERED   => _x( 'Ordered', 'status of one cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::STATUS_EXPIRED   => _x( 'Expired', 'status of one cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			Carts::STATUS_CANCELLED => _x( 'Cancelled', 'status of one cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
		);

		return $labels[ $status ] ?? $status;
	}

	/**
	 * Pill tone of a cart status.
	 *
	 * @param string $status Status key.
	 */
	public static function status_tone( string $status ): string {
		$tones = array(
			Carts::STATUS_ACTIVE    => 'busy',
			Carts::STATUS_ABANDONED => 'bad',
			Carts::STATUS_RESTORED  => 'busy',
			Carts::STATUS_ORDERED   => 'good',
		);

		return $tones[ $status ] ?? '';
	}

	/**
	 * Human label of a cart origin.
	 *
	 * @param string $origin Origin key.
	 */
	public static function origin_label( string $origin ): string {
		return Carts::ORIGIN_PREPARED === $origin ? __( 'Prepared', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : __( 'From the shop', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}

	/**
	 * Formats an amount in minor units as plain text.
	 *
	 * @param int    $minor    Amount in minor units.
	 * @param string $currency Currency code, empty for the shop currency.
	 */
	public static function money( int $minor, string $currency = '' ): string {
		$decimals = wc_get_price_decimals();
		$html     = wc_price(
			$minor / ( 10 ** $decimals ),
			array( 'currency' => '' !== $currency ? $currency : get_woocommerce_currency() )
		);

		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Formats a stored UTC time as "5 minutes ago".
	 *
	 * @param string $utc Time as stored.
	 */
	public static function ago( string $utc ): string {
		$time = strtotime( $utc . ' UTC' );
		if ( false === $time ) {
			return '';
		}

		/* translators: %s: a span of time, such as "5 minutes". */
		return sprintf( __( '%s ago', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), human_time_diff( $time ) );
	}

	/**
	 * Prints the plugin's mark: a cart passed along by an arrow.
	 */
	public static function mark(): void {
		?>
		<svg width="36" height="36" viewBox="0 0 36 36" aria-hidden="true" focusable="false">
			<rect width="36" height="36" rx="9" fill="#fff" fill-opacity="0.12" />
			<g transform="translate(18 18) scale(0.82) translate(-17.5 -18.75)" fill="none" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3">
				<path d="M5.5 8.5H9L12 22" stroke="#fff" />
				<path d="M10 13H29.5L27.3 22H12Z" stroke="#fff" />
				<path d="M15.4 17.5H25M22.1 14.6L25 17.5L22.1 20.4" stroke="#5fd3c4" />
			</g>
			<g transform="translate(18 18) scale(0.82) translate(-17.5 -18.75)" fill="#fff">
				<circle cx="14.6" cy="27" r="1.9" />
				<circle cx="25" cy="27" r="1.9" />
			</g>
		</svg>
		<?php
	}
}
