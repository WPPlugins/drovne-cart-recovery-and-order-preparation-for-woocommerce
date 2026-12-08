<?php
/**
 * Plugin bootstrap.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the plugin into WordPress.
 */
final class Plugin {

	/**
	 * Action Scheduler group of every job of the plugin.
	 */
	public const ACTION_GROUP = 'drovne-cart-recovery-and-order-preparation-for-woocommerce';

	/**
	 * Registers hooks. Only the code each request type needs is loaded.
	 */
	public static function boot(): void {
		// Before WooCommerce's own init work, so the checkout field label is translated when it is registered.
		add_action( 'init', array( self::class, 'load_translations' ), -1 );
		add_action( 'admin_init', array( Schema::class, 'maybe_upgrade' ) );

		if ( is_admin() ) {
			Admin_Page::register();
		}

		if ( function_exists( 'WC' ) ) {
			WooCommerce\Module::register();
		}
	}

	/**
	 * Loads the bundled translations.
	 *
	 * Language packs from translate.wordpress.org in WP_LANG_DIR win over the bundled file.
	 */
	public static function load_translations(): void {
		$locale = determine_locale();
		if ( is_readable( WP_LANG_DIR . '/plugins/drovne-cart-recovery-and-order-preparation-for-woocommerce-' . $locale . '.mo' ) ) {
			return;
		}

		load_textdomain( 'drovne-cart-recovery-and-order-preparation-for-woocommerce', dirname( DROVNE_CRL_FILE ) . '/languages/drovne-cart-recovery-and-order-preparation-for-woocommerce-' . $locale . '.mo', $locale );
	}

	/**
	 * Stops scheduled work. Data stays until uninstall.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::ACTION_GROUP );
		}
	}
}
