<?php
/**
 * Storage of saved carts.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the plugin's cart tables. Every query uses the plugin's own tables only.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables have no WordPress API; rows change on every cart update, so a cache would only be stale.
 */
final class Carts {

	public const ORIGIN_ABANDONED = 'abandoned';
	public const ORIGIN_PREPARED  = 'prepared';

	public const STATUS_ACTIVE    = 'active';
	public const STATUS_ABANDONED = 'abandoned';
	public const STATUS_DRAFT     = 'draft';
	public const STATUS_SENT      = 'sent';
	public const STATUS_RESTORED  = 'restored';
	public const STATUS_ORDERED   = 'ordered';
	public const STATUS_EXPIRED   = 'expired';
	public const STATUS_CANCELLED = 'cancelled';

	public const EVENT_CAPTURED     = 'captured';
	public const EVENT_ABANDONED    = 'abandoned';
	public const EVENT_EXPIRED      = 'expired';
	public const EVENT_RESTORED     = 'restored';
	public const EVENT_EMAIL_SENT   = 'email_sent';
	public const EVENT_ORDERED      = 'ordered';
	public const EVENT_UNSUBSCRIBED = 'unsubscribed';
	public const EVENT_CREATED      = 'created';
	public const EVENT_SENT         = 'sent';
	public const EVENT_CONVERTED    = 'converted';

	/**
	 * Statuses of a cart from the shop that can still be recovered.
	 */
	public const OPEN_STATUSES = array( self::STATUS_ACTIVE, self::STATUS_ABANDONED );

	/**
	 * Statuses of a prepared cart that the customer can still open.
	 */
	public const PREPARED_OPEN = array( self::STATUS_DRAFT, self::STATUS_SENT, self::STATUS_RESTORED );

	/**
	 * Current time in UTC, as stored.
	 */
	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Statuses in display order.
	 *
	 * @return string[]
	 */
	public static function statuses(): array {
		return array(
			self::STATUS_ACTIVE,
			self::STATUS_ABANDONED,
			self::STATUS_DRAFT,
			self::STATUS_SENT,
			self::STATUS_RESTORED,
			self::STATUS_ORDERED,
			self::STATUS_EXPIRED,
			self::STATUS_CANCELLED,
		);
	}

	/**
	 * Returns one cart.
	 *
	 * @param int $id Cart ID.
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'carts' ), $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Returns the newest open cart of a registered customer, from the shop.
	 *
	 * @param int $user_id User ID.
	 * @return int Cart ID, 0 when there is none.
	 */
	public static function open_for_user( int $user_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE user_id = %d AND origin = %s AND status IN (%s, %s) ORDER BY id DESC LIMIT 1',
				Schema::table( 'carts' ),
				$user_id,
				self::ORIGIN_ABANDONED,
				self::STATUS_ACTIVE,
				self::STATUS_ABANDONED
			)
		);
	}

	/**
	 * Events of a cart, oldest first.
	 *
	 * @param int $id Cart ID.
	 * @return list<array<string,mixed>>
	 */
	public static function events( int $id ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT type, step, created_at FROM %i WHERE cart_id = %d ORDER BY id', Schema::table( 'events' ), $id ), ARRAY_A );

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Returns one line.
	 *
	 * @param int $id Line ID.
	 * @return array<string,mixed>|null
	 */
	public static function line( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'cart_items' ), $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Stores the coupon code generated for a cart, or clears it.
	 *
	 * @param int    $id   Cart ID.
	 * @param string $code Coupon code, empty to clear.
	 */
	public static function set_coupon( int $id, string $code ): void {
		global $wpdb;

		$wpdb->update( Schema::table( 'carts' ), array( 'coupon_code' => $code ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
	}

	/**
	 * Returns the lines of a cart.
	 *
	 * @param int $id Cart ID.
	 * @return list<array<string,mixed>>
	 */
	public static function lines( int $id ): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE cart_id = %d ORDER BY id', Schema::table( 'cart_items' ), $id ), ARRAY_A );

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Creates a captured cart or updates it, with its lines.
	 *
	 * @param int                       $id    Existing cart ID, or 0.
	 * @param array<string,mixed>       $data  Columns of the cart row.
	 * @param list<array<string,mixed>> $lines Lines: product_id, variation_id, quantity, attributes.
	 * @return int Cart ID, 0 on failure.
	 */
	public static function save_captured( int $id, array $data, array $lines ): int {
		global $wpdb;

		$now                      = self::now();
		$data['updated_at']       = $now;
		$data['last_activity_at'] = $now;

		if ( $id > 0 ) {
			$updated = $wpdb->update( Schema::table( 'carts' ), $data, array( 'id' => $id ) );
			if ( false === $updated ) {
				Logger::error( 'Could not update a captured cart.', array( 'cart_id' => $id ) );
				return 0;
			}
		} else {
			$data['origin']     = self::ORIGIN_ABANDONED;
			$data['status']     = self::STATUS_ACTIVE;
			$data['created_at'] = $now;
			if ( false === $wpdb->insert( Schema::table( 'carts' ), $data ) ) {
				Logger::error( 'Could not save a captured cart.' );
				return 0;
			}
			$id = (int) $wpdb->insert_id;
			self::add_event( $id, self::EVENT_CAPTURED );
		}

		self::replace_lines( $id, $lines );

		return $id;
	}

	/**
	 * Creates or updates a cart prepared by the shop, with its lines.
	 *
	 * @param int                       $id    Existing prepared cart ID, or 0.
	 * @param array<string,mixed>       $data  Columns of the cart row.
	 * @param list<array<string,mixed>> $lines Lines: product_id, variation_id, quantity, attributes.
	 * @return int Cart ID, 0 on failure.
	 */
	public static function save_prepared( int $id, array $data, array $lines ): int {
		global $wpdb;

		$now                      = self::now();
		$data['updated_at']       = $now;
		$data['last_activity_at'] = $now;

		if ( $id > 0 ) {
			if ( false === $wpdb->update( Schema::table( 'carts' ), $data, array( 'id' => $id ) ) ) {
				Logger::error( 'Could not update a prepared cart.', array( 'cart_id' => $id ) );
				return 0;
			}
		} else {
			$data['origin']     = self::ORIGIN_PREPARED;
			$data['status']     = self::STATUS_DRAFT;
			$data['created_at'] = $now;
			if ( false === $wpdb->insert( Schema::table( 'carts' ), $data ) ) {
				Logger::error( 'Could not save a prepared cart.' );
				return 0;
			}
			$id = (int) $wpdb->insert_id;
			self::add_event( $id, self::EVENT_CREATED );
		}

		self::replace_lines( $id, $lines );

		return $id;
	}

	/**
	 * Changes the status of a cart.
	 *
	 * @param int    $id     Cart ID.
	 * @param string $status New status.
	 */
	public static function set_status( int $id, string $status ): void {
		global $wpdb;

		/**
		 * Fires before a cart changes status, so caches of open carts can be dropped.
		 *
		 * @param int    $id     Cart ID.
		 * @param string $status New status.
		 */
		do_action( 'drovne_crl_cart_status', $id, $status );

		$wpdb->update(
			Schema::table( 'carts' ),
			array(
				'status'           => $status,
				'updated_at'       => self::now(),
				'last_activity_at' => self::now(),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Prepared carts still open whose expiry has passed.
	 *
	 * @param string $now   UTC time.
	 * @param int    $limit Rows.
	 * @return array<int,string> Cart ID => status.
	 */
	public static function expired_prepared( string $now, int $limit ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, status FROM %i WHERE origin = %s AND status IN (%s, %s, %s) AND expires_at IS NOT NULL AND expires_at < %s LIMIT %d',
				Schema::table( 'carts' ),
				self::ORIGIN_PREPARED,
				self::STATUS_DRAFT,
				self::STATUS_SENT,
				self::STATUS_RESTORED,
				$now,
				$limit
			),
			ARRAY_A
		);

		$found = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$found[ (int) $row['id'] ] = (string) $row['status'];
		}

		return $found;
	}

	/**
	 * The newest prepared cart sent to a customer and still open.
	 *
	 * @param int    $user_id User ID.
	 * @param string $email   Account or billing email.
	 * @return int Cart ID, 0 when there is none.
	 */
	public static function prepared_for( int $user_id, string $email ): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE origin = %s AND status = %s AND ( user_id = %d OR email = %s )
					AND ( expires_at IS NULL OR expires_at > %s ) ORDER BY id DESC LIMIT 1',
				Schema::table( 'carts' ),
				self::ORIGIN_PREPARED,
				self::STATUS_SENT,
				$user_id,
				strtolower( $email ),
				self::now()
			)
		);
	}

	/**
	 * Replaces the lines of a cart.
	 *
	 * @param int                       $id    Cart ID.
	 * @param list<array<string,mixed>> $lines Lines.
	 */
	private static function replace_lines( int $id, array $lines ): void {
		global $wpdb;

		$table = Schema::table( 'cart_items' );
		$wpdb->delete( $table, array( 'cart_id' => $id ), array( '%d' ) );

		foreach ( $lines as $line ) {
			$wpdb->insert(
				$table,
				array(
					'cart_id'            => $id,
					'product_id'         => (int) $line['product_id'],
					'variation_id'       => (int) $line['variation_id'],
					'quantity'           => (int) $line['quantity'],
					'attributes'         => $line['attributes'] ? (string) wp_json_encode( $line['attributes'] ) : null,
					'agreed_price_minor' => isset( $line['agreed_price_minor'] ) ? (int) $line['agreed_price_minor'] : null,
				),
				array( '%d', '%d', '%d', '%d', '%s', '%d' )
			);
		}
	}

	/**
	 * Records an event of a cart.
	 *
	 * @param int    $id   Cart ID.
	 * @param string $type Event type.
	 * @param int    $step Reminder step, 0 when not a reminder.
	 */
	public static function add_event( int $id, string $type, int $step = 0 ): void {
		global $wpdb;

		$wpdb->insert(
			Schema::table( 'events' ),
			array(
				'cart_id'    => $id,
				'type'       => $type,
				'step'       => $step,
				'created_at' => self::now(),
			),
			array( '%d', '%s', '%d', '%s' )
		);
	}

	/**
	 * Makes a cart from the shop active again, as when the customer comes back.
	 *
	 * @param int $id Cart ID.
	 */
	public static function reopen( int $id ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, last_activity_at = %s, updated_at = %s WHERE id = %d AND status IN (%s, %s)',
				Schema::table( 'carts' ),
				self::STATUS_ACTIVE,
				self::now(),
				self::now(),
				$id,
				self::STATUS_ACTIVE,
				self::STATUS_ABANDONED
			)
		);
	}

	/**
	 * Marks a cart as completed by an order.
	 *
	 * @param int      $id          Cart ID.
	 * @param int      $order_id    Order ID.
	 * @param int|null $total_minor Order total in minor units, kept as the value of the cart.
	 * @param int|null $item_count  Number of items in the order.
	 */
	public static function mark_ordered( int $id, int $order_id, ?int $total_minor = null, ?int $item_count = null ): void {
		global $wpdb;

		$data = array(
			'status'     => self::STATUS_ORDERED,
			'order_id'   => $order_id,
			'updated_at' => self::now(),
		);
		if ( null !== $total_minor ) {
			$data['total_minor'] = $total_minor;
		}
		if ( null !== $item_count ) {
			$data['item_count'] = $item_count;
		}

		$updated = $wpdb->update( Schema::table( 'carts' ), $data, array( 'id' => $id ) );

		if ( $updated ) {
			self::add_event( $id, self::EVENT_ORDERED );
		}
	}

	/**
	 * IDs of carts from the shop in a status whose last activity is older than a time.
	 *
	 * @param string $status Status.
	 * @param string $before UTC time.
	 * @param int    $limit  Rows.
	 * @return int[]
	 */
	public static function idle_ids( string $status, string $before, int $limit ): array {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE origin = %s AND status = %s AND last_activity_at < %s ORDER BY last_activity_at LIMIT %d',
				Schema::table( 'carts' ),
				self::ORIGIN_ABANDONED,
				$status,
				$before,
				$limit
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * IDs of carts of any origin and status whose last activity is older than a time.
	 *
	 * Status changes made by the plugin do not count as activity, so they do not delay the deletion.
	 *
	 * @param string $before UTC time.
	 * @param int    $limit  Rows.
	 * @return int[]
	 */
	public static function stale_ids( string $before, int $limit ): array {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare( 'SELECT id FROM %i WHERE last_activity_at < %s ORDER BY last_activity_at LIMIT %d', Schema::table( 'carts' ), $before, $limit )
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Moves carts to a status, when they are still in the expected one, and records the event.
	 *
	 * @param int[]  $ids   Cart IDs.
	 * @param string $from  Expected current status.
	 * @param string $to    New status.
	 * @param string $event Event type.
	 */
	public static function move( array $ids, string $from, string $to, string $event ): void {
		global $wpdb;

		foreach ( $ids as $id ) {
			// The condition on the status keeps a cart the customer just reopened out of the change.
			$changed = $wpdb->update(
				Schema::table( 'carts' ),
				array(
					'status'     => $to,
					'updated_at' => self::now(),
				),
				array(
					'id'     => (int) $id,
					'status' => $from,
				),
				array( '%s', '%s' ),
				array( '%d', '%s' )
			);
			if ( $changed ) {
				self::add_event( (int) $id, $event );
			}
		}
	}

	/**
	 * Abandoned carts due for a reminder step: idle since a time, with the previous step sent and not this one.
	 *
	 * @param int    $step            Step, from 1.
	 * @param string $before          UTC time the last activity must be older than.
	 * @param bool   $require_consent Only carts with consent.
	 * @param int    $limit           Rows.
	 * @return int[]
	 */
	public static function due_for_reminder( int $step, string $before, bool $require_consent, int $limit ): array {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT c.id FROM %i c
				WHERE c.origin = %s AND c.status = %s AND c.last_activity_at < %s AND c.email <> %s
					AND ( %d = 0 OR c.consent_at IS NOT NULL )
					AND ( SELECT COALESCE( MAX( e.step ), 0 ) FROM %i e WHERE e.cart_id = c.id AND e.type = %s ) = %d
				ORDER BY c.last_activity_at
				LIMIT %d',
				Schema::table( 'carts' ),
				self::ORIGIN_ABANDONED,
				self::STATUS_ABANDONED,
				$before,
				'',
				$require_consent ? 1 : 0,
				Schema::table( 'events' ),
				self::EVENT_EMAIL_SENT,
				$step - 1,
				$limit
			)
		);

		return array_map( 'intval', $ids );
	}

	/**
	 * Highest reminder step already sent for a cart, 0 for none.
	 *
	 * @param int $id Cart ID.
	 */
	public static function last_reminder_step( int $id ): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COALESCE( MAX( step ), 0 ) FROM %i WHERE cart_id = %d AND type = %s', Schema::table( 'events' ), $id, self::EVENT_EMAIL_SENT )
		);
	}

	/**
	 * Closes the open carts of an email with an order placed by any path.
	 *
	 * @param string   $email       Billing email.
	 * @param int      $order_id    Order ID.
	 * @param int|null $total_minor Order total in minor units.
	 */
	public static function close_by_email( string $email, int $order_id, ?int $total_minor = null ): void {
		global $wpdb;

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE email = %s AND origin = %s AND status IN (%s, %s)',
				Schema::table( 'carts' ),
				$email,
				self::ORIGIN_ABANDONED,
				self::STATUS_ACTIVE,
				self::STATUS_ABANDONED
			)
		);
		foreach ( $ids as $id ) {
			self::mark_ordered( (int) $id, $order_id, $total_minor );
		}
	}

	/**
	 * Removes the reminder consent from every cart of an email.
	 *
	 * @param string $email Email.
	 * @return int[] IDs of the carts that had it.
	 */
	public static function withdraw_consent( string $email ): array {
		global $wpdb;

		$ids = array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s AND consent_at IS NOT NULL', Schema::table( 'carts' ), $email ) )
		);
		foreach ( $ids as $id ) {
			$wpdb->update( Schema::table( 'carts' ), array( 'consent_at' => null ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		}

		return $ids;
	}

	/**
	 * Deletes carts with their lines and events.
	 *
	 * @param int[] $ids Cart IDs.
	 */
	public static function delete( array $ids ): void {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return;
		}

		foreach ( $ids as $id ) {
			$wpdb->delete( Schema::table( 'cart_items' ), array( 'cart_id' => $id ), array( '%d' ) );
			$wpdb->delete( Schema::table( 'events' ), array( 'cart_id' => $id ), array( '%d' ) );
			$wpdb->delete( Schema::table( 'carts' ), array( 'id' => $id ), array( '%d' ) );
		}
	}

	/**
	 * Returns the carts of an email address, oldest first.
	 *
	 * @param string $email  Email address.
	 * @param int    $limit  Rows.
	 * @param int    $offset First row.
	 * @return list<array<string,mixed>>
	 */
	public static function by_email( string $email, int $limit, int $offset = 0 ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id LIMIT %d OFFSET %d', Schema::table( 'carts' ), $email, $limit, $offset ),
			ARRAY_A
		);

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Returns one page of carts for the admin list.
	 *
	 * @param string $origin   Origin filter, empty for all.
	 * @param string $status   Status filter, empty for all.
	 * @param string $search   Part of an email address.
	 * @param int    $page     Page number from 1.
	 * @param int    $per_page Rows per page.
	 * @return array{rows: list<array<string,mixed>>, total: int}
	 */
	public static function page( string $origin, string $status, string $search, int $page, int $per_page ): array {
		global $wpdb;

		$like  = '' === $search ? '' : '%' . $wpdb->esc_like( $search ) . '%';
		$table = Schema::table( 'carts' );

		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE (%s = '' OR origin = %s) AND (%s = '' OR status = %s) AND (%s = '' OR email LIKE %s)",
				$table,
				$origin,
				$origin,
				$status,
				$status,
				$like,
				$like
			)
		);

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE (%s = '' OR origin = %s) AND (%s = '' OR status = %s) AND (%s = '' OR email LIKE %s) ORDER BY last_activity_at DESC, id DESC LIMIT %d OFFSET %d",
				$table,
				$origin,
				$origin,
				$status,
				$status,
				$like,
				$like,
				$per_page,
				( max( 1, $page ) - 1 ) * $per_page
			),
			ARRAY_A
		);

		return array(
			'rows'  => is_array( $rows ) ? array_values( $rows ) : array(),
			'total' => $total,
		);
	}

	/**
	 * Figures for the overview.
	 *
	 * @param int $days Window for the recent figures.
	 * @return array{abandoned_period: int, prepared_waiting: int, prepared_ordered: int, prepared_minor: int, recovered: int, recovered_minor: int, emails_recent: int, active: int, abandoned: int, ordered: int, with_consent: int, captured_recent: int, value_open_minor: int}
	 */
	public static function stats( int $days ): array {
		global $wpdb;

		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT
					SUM(status = %s) AS active,
					SUM(status = %s) AS abandoned,
					SUM(status = %s) AS ordered,
					SUM(consent_at IS NOT NULL AND status IN (%s, %s)) AS with_consent,
					SUM(created_at >= %s) AS captured_recent,
					SUM(IF(status IN (%s, %s), total_minor, 0)) AS value_open_minor
				FROM %i WHERE origin = %s',
				self::STATUS_ACTIVE,
				self::STATUS_ABANDONED,
				self::STATUS_ORDERED,
				self::STATUS_ACTIVE,
				self::STATUS_ABANDONED,
				$since,
				self::STATUS_ACTIVE,
				self::STATUS_ABANDONED,
				Schema::table( 'carts' ),
				self::ORIGIN_ABANDONED
			),
			ARRAY_A
		);
		$row   = is_array( $row ) ? $row : array();

		// Recovered: ordered in the period, after the customer came back through a reminder link.
		$recovered        = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COUNT(*) AS carts, COALESCE( SUM( c.total_minor ), 0 ) AS minor FROM %i c
				WHERE c.origin = %s AND c.status = %s
					AND EXISTS ( SELECT 1 FROM %i e WHERE e.cart_id = c.id AND e.type = %s )
					AND EXISTS ( SELECT 1 FROM %i o WHERE o.cart_id = c.id AND o.type = %s AND o.created_at >= %s )',
				Schema::table( 'carts' ),
				self::ORIGIN_ABANDONED,
				self::STATUS_ORDERED,
				Schema::table( 'events' ),
				self::EVENT_RESTORED,
				Schema::table( 'events' ),
				self::EVENT_ORDERED,
				$since
			),
			ARRAY_A
		);
		$abandoned_period = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT( DISTINCT cart_id ) FROM %i WHERE type = %s AND created_at >= %s', Schema::table( 'events' ), self::EVENT_ABANDONED, $since )
		);
		$emails           = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE type = %s AND created_at >= %s', Schema::table( 'events' ), self::EVENT_EMAIL_SENT, $since )
		);

		$prepared = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT SUM( c.status IN (%s, %s) ) AS waiting,
					SUM( c.status = %s AND EXISTS ( SELECT 1 FROM %i o WHERE o.cart_id = c.id AND o.type = %s AND o.created_at >= %s ) ) AS ordered,
					COALESCE( SUM( IF( c.status = %s AND EXISTS ( SELECT 1 FROM %i p WHERE p.cart_id = c.id AND p.type = %s AND p.created_at >= %s ), c.total_minor, 0 ) ), 0 ) AS minor
				FROM %i c WHERE c.origin = %s',
				self::STATUS_SENT,
				self::STATUS_RESTORED,
				self::STATUS_ORDERED,
				Schema::table( 'events' ),
				self::EVENT_ORDERED,
				$since,
				self::STATUS_ORDERED,
				Schema::table( 'events' ),
				self::EVENT_ORDERED,
				$since,
				Schema::table( 'carts' ),
				self::ORIGIN_PREPARED
			),
			ARRAY_A
		);

		return array(
			'prepared_waiting' => (int) ( $prepared['waiting'] ?? 0 ),
			'prepared_ordered' => (int) ( $prepared['ordered'] ?? 0 ),
			'prepared_minor'   => (int) ( $prepared['minor'] ?? 0 ),
			'abandoned_period' => $abandoned_period,
			'recovered'        => (int) ( $recovered['carts'] ?? 0 ),
			'recovered_minor'  => (int) ( $recovered['minor'] ?? 0 ),
			'emails_recent'    => $emails,
			'active'           => (int) ( $row['active'] ?? 0 ),
			'abandoned'        => (int) ( $row['abandoned'] ?? 0 ),
			'ordered'          => (int) ( $row['ordered'] ?? 0 ),
			'with_consent'     => (int) ( $row['with_consent'] ?? 0 ),
			'captured_recent'  => (int) ( $row['captured_recent'] ?? 0 ),
			'value_open_minor' => (int) ( $row['value_open_minor'] ?? 0 ),
		);
	}
}
