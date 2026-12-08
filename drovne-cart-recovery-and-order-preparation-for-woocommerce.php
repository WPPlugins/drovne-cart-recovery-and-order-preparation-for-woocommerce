<?php
/**
 * Plugin Name: DROVNE Cart Recovery and Order Preparation for WooCommerce
 * Description: Saves the carts customers leave behind and lets the shop prepare carts for them, both reopened with a link.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: DROVNE
 * Author URI: https://profiles.wordpress.org/drovne/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: drovne-cart-recovery-and-order-preparation-for-woocommerce
 * Domain Path: /languages
 * WC requires at least: 11.0
 * WC tested up to: 11.3
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DROVNE_CRL_VERSION', '0.1.0' );
define( 'DROVNE_CRL_FILE', __FILE__ );

spl_autoload_register(
	static function ( string $class_name ): void {
		$namespace_prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $namespace_prefix ) ) {
			return;
		}

		$parts = explode( '\\', strtolower( substr( $class_name, strlen( $namespace_prefix ) ) ) );
		$class = str_replace( '_', '-', (string) array_pop( $parts ) );
		$path  = __DIR__ . '/includes/' . ( $parts ? implode( '/', $parts ) . '/' : '' ) . 'class-' . $class . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( Schema::class, 'maybe_upgrade' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );
