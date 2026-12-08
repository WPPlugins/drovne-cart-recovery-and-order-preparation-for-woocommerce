<?php
/**
 * Versioned database schema.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades the plugin tables.
 *
 * Money is stored in minor units and times in UTC.
 */
final class Schema {

	public const VERSION = 1;
	public const OPTION  = 'drovne_crl_db_version';

	/**
	 * Short names of the plugin tables.
	 */
	public const TABLES = array( 'carts', 'cart_items', 'events', 'optouts' );

	/**
	 * Returns a prefixed table name.
	 *
	 * @param string $name One of self::TABLES.
	 */
	public static function table( string $name = 'carts' ): string {
		global $wpdb;

		return $wpdb->prefix . 'drovne_crl_' . $name;
	}

	/**
	 * Brings the schema to the current version. Does nothing when it is current or newer.
	 */
	public static function maybe_upgrade(): void {
		$installed = (int) get_option( self::OPTION, 0 );
		if ( $installed >= self::VERSION ) {
			return;
		}

		self::create_tables();

		update_option( self::OPTION, self::VERSION, false );
	}

	/**
	 * Creates or alters the tables to match the current definition.
	 */
	private static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$carts   = self::table( 'carts' );
		$items   = self::table( 'cart_items' );
		$events  = self::table( 'events' );
		$optouts = self::table( 'optouts' );

		dbDelta(
			"CREATE TABLE {$carts} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				origin varchar(16) NOT NULL DEFAULT 'abandoned',
				status varchar(16) NOT NULL DEFAULT 'active',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				email varchar(100) NOT NULL DEFAULT '',
				first_name varchar(100) NOT NULL DEFAULT '',
				consent_at datetime NULL DEFAULT NULL,
				token_hash char(64) NOT NULL DEFAULT '',
				contents_hash char(32) NOT NULL DEFAULT '',
				currency char(3) NOT NULL DEFAULT '',
				total_minor bigint(20) NOT NULL DEFAULT 0,
				item_count int(10) unsigned NOT NULL DEFAULT 0,
				note text NULL,
				coupon_code varchar(100) NOT NULL DEFAULT '',
				reserve_stock tinyint(1) NOT NULL DEFAULT 0,
				expires_at datetime NULL DEFAULT NULL,
				created_by bigint(20) unsigned NOT NULL DEFAULT 0,
				order_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				last_activity_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status_activity (status,last_activity_at),
				KEY origin_status (origin,status),
				KEY email (email),
				KEY user_id (user_id)
			) {$collate};
			CREATE TABLE {$items} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				cart_id bigint(20) unsigned NOT NULL,
				product_id bigint(20) unsigned NOT NULL,
				variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
				quantity int(10) unsigned NOT NULL DEFAULT 1,
				attributes text NULL,
				agreed_price_minor bigint(20) NULL DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY cart_id (cart_id)
			) {$collate};
			CREATE TABLE {$events} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				cart_id bigint(20) unsigned NOT NULL,
				type varchar(20) NOT NULL,
				step tinyint(3) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY cart_id (cart_id),
				KEY type_created (type,created_at)
			) {$collate};
			CREATE TABLE {$optouts} (
				email_hash char(64) NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (email_hash)
			) {$collate};"
		);
	}
}
