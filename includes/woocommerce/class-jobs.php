<?php
/**
 * Background work on saved carts.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

use Drovne\CartRecovery\Carts;
use Drovne\CartRecovery\Plugin;
use Drovne\CartRecovery\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Moves carts along their life cycle through Action Scheduler, never in a customer's request:
 * idle carts become abandoned, old abandoned carts expire, carts past the retention period are deleted.
 * A paid order closes the open carts of its email, whatever path placed it.
 */
final class Jobs {

	public const SWEEP    = 'drovne_crl_sweep';
	public const INTERVAL = 300;
	public const BATCH    = 500;

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_action( self::SWEEP, array( self::class, 'sweep' ) );
		add_action( 'action_scheduler_init', array( self::class, 'ensure_schedule' ) );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'order_status_changed' ), 10, 4 );
	}

	/**
	 * Schedules the recurring sweep when it is missing. Checked only in admin and background requests.
	 */
	public static function ensure_schedule(): void {
		if ( ! is_admin() && ! wp_doing_cron() ) {
			return;
		}

		if ( ! as_has_scheduled_action( self::SWEEP, array(), Plugin::ACTION_GROUP ) ) {
			as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, self::INTERVAL, self::SWEEP, array(), Plugin::ACTION_GROUP, true );
		}
	}

	/**
	 * Runs one pass. When a batch is full, another pass is queued at once.
	 *
	 * @param int|null $now Current Unix time, for tests.
	 */
	public static function sweep( ?int $now = null ): void {
		$now      = $now ?? time();
		$settings = Settings::all();

		$idle = Carts::idle_ids( Carts::STATUS_ACTIVE, gmdate( 'Y-m-d H:i:s', $now - $settings['idle_minutes'] * MINUTE_IN_SECONDS ), self::BATCH );
		Carts::move( $idle, Carts::STATUS_ACTIVE, Carts::STATUS_ABANDONED, Carts::EVENT_ABANDONED );
		$full = count( $idle ) === self::BATCH;

		$old = Carts::idle_ids( Carts::STATUS_ABANDONED, gmdate( 'Y-m-d H:i:s', $now - $settings['link_days'] * DAY_IN_SECONDS ), self::BATCH );
		Carts::move( $old, Carts::STATUS_ABANDONED, Carts::STATUS_EXPIRED, Carts::EVENT_EXPIRED );
		$full = $full || count( $old ) === self::BATCH;

		$stale = Carts::stale_ids( gmdate( 'Y-m-d H:i:s', $now - $settings['retention_days'] * DAY_IN_SECONDS ), self::BATCH );
		Coupons::forget( $stale );
		Carts::delete( $stale );
		$full = $full || count( $stale ) === self::BATCH;

		$full = Prepared::expire( $now ) === self::BATCH || $full;

		Reminders::queue( $now );

		if ( $full ) {
			as_enqueue_async_action( self::SWEEP, array(), Plugin::ACTION_GROUP, true );
		}
	}

	/**
	 * Closes the open carts of the order's email once the order is paid or awaiting payment by the shop.
	 *
	 * @param int       $order_id Order ID.
	 * @param string    $from     Old status.
	 * @param string    $to       New status.
	 * @param \WC_Order $order    The order.
	 */
	public static function order_status_changed( $order_id, $from, $to, $order ): void {
		unset( $from );
		if ( ! in_array( $to, array_merge( wc_get_is_paid_statuses(), array( 'on-hold' ) ), true ) ) {
			return;
		}

		$email = strtolower( (string) $order->get_billing_email() );
		if ( is_email( $email ) ) {
			Carts::close_by_email( $email, (int) $order_id, Capture::minor( (float) $order->get_total() ) );
		}
	}
}
