<?php
/**
 * WooCommerce features.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Connects the WooCommerce features to their hooks.
 */
final class Module {

	/**
	 * Registers hooks.
	 */
	public static function register(): void {
		add_filter( 'drovne_crl_admin_capability', array( self::class, 'admin_capability' ) );

		Consent::register();
		Capture::register();
		Jobs::register();
		Links::register();
		Reminders::register();
		Prepared::register();
		Prices::register();
		Stock::register();
		Privacy::register();
	}

	/**
	 * Shop managers use the pages.
	 */
	public static function admin_capability(): string {
		return 'manage_woocommerce';
	}
}
