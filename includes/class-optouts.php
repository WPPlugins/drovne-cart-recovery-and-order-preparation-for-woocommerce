<?php
/**
 * Email addresses that asked for no reminders.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps a hash of each address, so the choice is honoured even after the carts are deleted or erased,
 * without keeping the address itself.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table has no WordPress API.
 */
final class Optouts {

	/**
	 * Hash stored for an email.
	 *
	 * @param string $email Email.
	 */
	public static function hash( string $email ): string {
		return hash( 'sha256', 'drovne-crl|' . strtolower( trim( $email ) ) );
	}

	/**
	 * Records that an email wants no reminders, and removes the consent from its carts.
	 *
	 * @param string $email Email.
	 */
	public static function add( string $email ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare( 'INSERT IGNORE INTO %i (email_hash, created_at) VALUES (%s, %s)', Schema::table( 'optouts' ), self::hash( $email ), Carts::now() )
		);

		foreach ( Carts::withdraw_consent( strtolower( trim( $email ) ) ) as $cart_id ) {
			Carts::add_event( $cart_id, Carts::EVENT_UNSUBSCRIBED );
		}
	}

	/**
	 * Removes an email from the list: the customer gave consent again.
	 *
	 * @param string $email Email.
	 */
	public static function remove( string $email ): void {
		global $wpdb;

		$wpdb->delete( Schema::table( 'optouts' ), array( 'email_hash' => self::hash( $email ) ), array( '%s' ) );
	}

	/**
	 * When an email joined the list.
	 *
	 * @param string $email Email.
	 * @return int|null Unix time, null when the email is not on the list.
	 */
	public static function since( string $email ): ?int {
		global $wpdb;

		$time = $wpdb->get_var( $wpdb->prepare( 'SELECT created_at FROM %i WHERE email_hash = %s', Schema::table( 'optouts' ), self::hash( $email ) ) );
		$unix = is_string( $time ) ? strtotime( $time . ' UTC' ) : false;

		return false === $unix ? null : $unix;
	}

	/**
	 * Whether an email is on the list.
	 *
	 * @param string $email Email.
	 */
	public static function has( string $email ): bool {
		return (bool) self::filter( array( $email ) );
	}

	/**
	 * The emails of a list that are on the opt-out list.
	 *
	 * @param string[] $emails Emails.
	 * @return string[]
	 */
	public static function filter( array $emails ): array {
		global $wpdb;

		$emails = array_values( array_unique( array_filter( $emails ) ) );
		if ( ! $emails ) {
			return array();
		}

		// One primary key lookup per address: lists are a page long.
		$found = array();
		foreach ( $emails as $email ) {
			$hit = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE email_hash = %s', Schema::table( 'optouts' ), self::hash( $email ) ) );
			if ( $hit ) {
				$found[] = $email;
			}
		}

		return $found;
	}
}
