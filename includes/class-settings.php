<?php
/**
 * Plugin settings.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and sanitizes the single settings option. The admin page saves it through admin-post.php.
 */
final class Settings {

	public const OPTION = 'drovne_crl_settings';

	public const MIN_IDLE_MINUTES = 15;
	public const MAX_IDLE_MINUTES = 10080;
	public const MIN_DAYS         = 1;
	public const MAX_DAYS         = 730;
	public const LABEL_LENGTH     = 200;
	public const MAX_STEPS        = 3;
	public const MIN_HOURS        = 1;
	public const MAX_HOURS        = 720;

	/**
	 * Default values. An empty consent label means the translated default, see consent_label().
	 */
	private const DEFAULTS = array(
		'capture_enabled'          => true,
		'require_consent'          => true,
		'consent_label'            => '',
		'idle_minutes'             => 60,
		'link_days'                => 14,
		'retention_days'           => 90,
		'reminder_steps'           => 3,
		'reminder_1_hours'         => 1,
		'reminder_2_hours'         => 24,
		'reminder_3_hours'         => 72,
		'reminder_discount_step'   => 0,
		'reminder_discount_type'   => 'percent',
		'reminder_discount_amount' => 0.0,
		'delete_data_on_uninstall' => false,
	);

	/**
	 * Returns the default consent text.
	 */
	public static function default_consent_label(): string {
		return __( 'Email me a reminder if I leave items in my cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' );
	}

	/**
	 * Text of the consent box: the shop's own, or the translated default.
	 *
	 * Call it at init or later, when translations are loaded.
	 */
	public static function consent_label(): string {
		$label = self::all()['consent_label'];

		return '' !== $label ? $label : self::default_consent_label();
	}

	/**
	 * Returns the current settings with defaults filled in. An empty consent label means the default text.
	 *
	 * @return array{capture_enabled: bool, require_consent: bool, consent_label: string, idle_minutes: int, link_days: int, retention_days: int, reminder_steps: int, reminder_1_hours: int, reminder_2_hours: int, reminder_3_hours: int, reminder_discount_step: int, reminder_discount_type: string, reminder_discount_amount: float, delete_data_on_uninstall: bool}
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );

		return self::sanitize( is_array( $stored ) ? array_merge( self::DEFAULTS, $stored ) : self::DEFAULTS );
	}

	/**
	 * Saves submitted settings. The option is not autoloaded: only the shop and the admin read it.
	 *
	 * @param mixed $input Submitted values.
	 */
	public static function save( $input ): void {
		update_option( self::OPTION, self::sanitize( $input ), false );
	}

	/**
	 * Keeps only the known fields, inside their limits.
	 *
	 * @param mixed $input Submitted values.
	 * @return array{capture_enabled: bool, require_consent: bool, consent_label: string, idle_minutes: int, link_days: int, retention_days: int, reminder_steps: int, reminder_1_hours: int, reminder_2_hours: int, reminder_3_hours: int, reminder_discount_step: int, reminder_discount_type: string, reminder_discount_amount: float, delete_data_on_uninstall: bool}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$label = is_scalar( $input['consent_label'] ?? null ) ? sanitize_text_field( (string) $input['consent_label'] ) : '';

		return array(
			'capture_enabled'          => ! empty( $input['capture_enabled'] ),
			'require_consent'          => ! empty( $input['require_consent'] ),
			'consent_label'            => mb_substr( $label, 0, self::LABEL_LENGTH ),
			'idle_minutes'             => self::clamp( $input['idle_minutes'] ?? null, self::DEFAULTS['idle_minutes'], self::MIN_IDLE_MINUTES, self::MAX_IDLE_MINUTES ),
			'link_days'                => self::clamp( $input['link_days'] ?? null, self::DEFAULTS['link_days'], self::MIN_DAYS, self::MAX_DAYS ),
			'retention_days'           => self::clamp( $input['retention_days'] ?? null, self::DEFAULTS['retention_days'], self::MIN_DAYS, self::MAX_DAYS ),
			'reminder_steps'           => self::clamp( $input['reminder_steps'] ?? null, self::DEFAULTS['reminder_steps'], 0, self::MAX_STEPS ),
			'reminder_1_hours'         => self::clamp( $input['reminder_1_hours'] ?? null, self::DEFAULTS['reminder_1_hours'], self::MIN_HOURS, self::MAX_HOURS ),
			'reminder_2_hours'         => self::clamp( $input['reminder_2_hours'] ?? null, self::DEFAULTS['reminder_2_hours'], self::MIN_HOURS, self::MAX_HOURS ),
			'reminder_3_hours'         => self::clamp( $input['reminder_3_hours'] ?? null, self::DEFAULTS['reminder_3_hours'], self::MIN_HOURS, self::MAX_HOURS ),
			'reminder_discount_step'   => self::clamp( $input['reminder_discount_step'] ?? null, self::DEFAULTS['reminder_discount_step'], 0, self::MAX_STEPS ),
			'reminder_discount_type'   => in_array( $input['reminder_discount_type'] ?? '', array( 'percent', 'fixed_cart' ), true ) ? (string) $input['reminder_discount_type'] : 'percent',
			'reminder_discount_amount' => self::amount( $input['reminder_discount_type'] ?? 'percent', $input['reminder_discount_amount'] ?? null ),
			'delete_data_on_uninstall' => ! empty( $input['delete_data_on_uninstall'] ),
		);
	}

	/**
	 * Discount amount: a positive decimal, at most 100 for a percentage.
	 *
	 * @param mixed $type  Discount type.
	 * @param mixed $value Submitted value.
	 */
	private static function amount( $type, $value ): float {
		$amount = is_scalar( $value ) && is_numeric( str_replace( ',', '.', (string) $value ) ) ? (float) str_replace( ',', '.', (string) $value ) : 0.0;
		$max    = 'fixed_cart' === $type ? 100000.0 : 100.0;

		return round( max( 0.0, min( $max, $amount ) ), 2 );
	}

	/**
	 * Turns a submitted number into an integer inside its range.
	 *
	 * @param mixed $value    Submitted value.
	 * @param int   $fallback Value when the input is not a number.
	 * @param int   $min      Lowest value.
	 * @param int   $max      Highest value.
	 */
	private static function clamp( $value, int $fallback, int $min, int $max ): int {
		if ( ! is_numeric( $value ) ) {
			return $fallback;
		}

		return max( $min, min( $max, (int) $value ) );
	}
}
