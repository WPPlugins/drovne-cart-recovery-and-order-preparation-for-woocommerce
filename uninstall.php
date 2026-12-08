<?php
/**
 * Removes plugin data on uninstall when the shop owner opted in.
 *
 * Values stored on orders stay: they are part of the order record.
 *
 * @package Drovne\CartRecovery
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes the data of the current site if its settings ask for that.
 */
function drovne_crl_uninstall_site(): void {
	global $wpdb;

	$settings = get_option( 'drovne_crl_settings', array() );
	if ( empty( $settings['delete_data_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'carts', 'cart_items', 'events', 'optouts' ) as $drovne_crl_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables has no API.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'drovne_crl_' . $drovne_crl_table ) );
	}

	delete_option( 'drovne_crl_settings' );
	delete_option( 'drovne_crl_db_version' );
}

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $drovne_crl_site_id ) {
		switch_to_blog( $drovne_crl_site_id );
		drovne_crl_uninstall_site();
		restore_current_blog();
	}
} else {
	drovne_crl_uninstall_site();
}
