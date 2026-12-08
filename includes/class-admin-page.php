<?php
/**
 * Admin pages.
 *
 * @package Drovne\CartRecovery
 */

namespace Drovne\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's own menu with one page per section. Forms post to admin-post.php, where each handler
 * checks the capability and its own nonce, then redirects back with a message.
 */
final class Admin_Page {

	public const SLUG = 'drovne-cart-recovery-and-order-preparation-for-woocommerce';

	/**
	 * Periods of the overview, in days.
	 */
	private const PERIODS = array( 7, 30, 90 );

	/**
	 * Rows per page of the cart list.
	 */
	private const PER_PAGE = 30;

	/**
	 * Screen hooks returned by add_menu_page() and add_submenu_page().
	 *
	 * @var string[]
	 */
	private static array $hooks = array();

	/**
	 * Registers admin hooks.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_drovne_crl_settings_save', array( self::class, 'settings_save' ) );
		add_action( 'admin_post_drovne_crl_stop_reminders', array( self::class, 'stop_reminders' ) );
		if ( class_exists( WooCommerce\Editor::class ) ) {
			WooCommerce\Editor::register();
		}
	}

	/**
	 * Returns the capability needed to use the pages.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to use the admin pages.
		 *
		 * @param string $capability Capability name.
		 */
		return (string) apply_filters( 'drovne_crl_admin_capability', 'manage_options' );
	}

	/**
	 * Pages of the menu: slug suffix => title.
	 *
	 * @return array<string,string>
	 */
	private static function pages(): array {
		return array(
			''          => __( 'Overview', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'-carts'    => __( 'Carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'-edit'     => __( 'Prepare a cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'-settings' => __( 'Settings', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
		);
	}

	/**
	 * Adds the menu and its pages.
	 */
	public static function add_menu(): void {
		$capability = self::capability();

		self::$hooks[] = (string) add_menu_page(
			__( 'Cart Recovery', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			__( 'Cart Recovery', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			$capability,
			self::SLUG,
			array( self::class, 'render' ),
			'dashicons-cart',
			56
		);

		foreach ( self::pages() as $suffix => $title ) {
			self::$hooks[] = (string) add_submenu_page( self::SLUG, $title, $title, $capability, self::SLUG . $suffix, array( self::class, 'render' ) );
		}
	}

	/**
	 * Address of a page.
	 *
	 * @param string              $suffix Page slug suffix, such as "-carts".
	 * @param array<string,mixed> $args   Extra query arguments.
	 */
	public static function url( string $suffix = '', array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG . $suffix ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * WooCommerce settings page of the reminder email.
	 */
	public static function email_settings_url(): string {
		return admin_url( 'admin.php?page=wc-settings&tab=email&section=' . strtolower( WooCommerce\Reminders::EMAIL_KEY ) );
	}

	/**
	 * Loads the stylesheet on the plugin pages only.
	 *
	 * @param string $hook_suffix Current admin screen.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, self::$hooks, true ) ) {
			return;
		}

		wp_enqueue_style( 'drovne-crl-admin', plugins_url( 'assets/css/admin.css', DROVNE_CRL_FILE ), array(), DROVNE_CRL_VERSION );
		if ( '-edit' === self::current() && function_exists( 'WC' ) ) {
			WooCommerce\Editor::enqueue();
		}
	}

	/**
	 * The page being shown, as a slug suffix.
	 */
	private static function current(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of the page to show.
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::SLUG;
		$suffix = substr( $page, strlen( self::SLUG ) );

		return array_key_exists( $suffix, self::pages() ) ? $suffix : '';
	}

	/**
	 * Prints the current page.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
		}

		$current = self::current();
		$pages   = self::pages();
		?>
		<div class="wrap drovne-crl-app">
			<h1 class="screen-reader-text"><?php echo esc_html( $pages[ $current ] ); ?></h1>
			<header class="drovne-crl-header">
				<div class="drovne-crl-brand">
					<?php Ui::mark(); ?>
					<div>
						<p class="drovne-crl-title"><?php esc_html_e( 'Cart Recovery', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
						<p><?php esc_html_e( 'Carts customers left behind, and carts you prepare for them.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
					</div>
				</div>
				<nav class="drovne-crl-nav" aria-label="<?php esc_attr_e( 'Cart Recovery sections', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?>">
					<?php foreach ( $pages as $suffix => $title ) : ?>
						<a href="<?php echo esc_url( self::url( $suffix ) ); ?>" <?php echo $suffix === $current ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $title ); ?></a>
					<?php endforeach; ?>
				</nav>
			</header>
			<hr class="wp-header-end" />
			<?php
			self::notice();
			if ( '-carts' === $current ) {
				self::render_carts();
			} elseif ( '-edit' === $current ) {
				WooCommerce\Editor::render();
			} elseif ( '-settings' === $current ) {
				self::render_settings();
			} else {
				self::render_overview();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Prints the message of the last action.
	 */
	private static function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A fixed message key from our own redirect.
		$key = isset( $_GET['drovne_crl_notice'] ) ? sanitize_key( wp_unslash( $_GET['drovne_crl_notice'] ) ) : '';

		$messages = array(
			'settings_saved'     => __( 'Settings saved.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'prepared_saved'     => __( 'Cart saved as a draft. Copy the link or send it by email.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'prepared_sent'      => __( 'Cart sent to the customer by email.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'product_added'      => __( 'Product added.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'prepared_cancelled' => __( 'Cart cancelled. Its link no longer works.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'converted'          => __( 'Here is a prepared cart with the same customer and products. The original cart gets no more reminders.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
			'reminders_stopped'  => __( 'Reminders stopped for this email. They start again only if the customer ticks the box again at checkout.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
		);

		if ( isset( $messages[ $key ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $messages[ $key ] ) );
		}
	}

	/**
	 * Prints the overview.
	 */
	private static function render_overview(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of the period to show.
		$period   = isset( $_GET['period'] ) ? absint( $_GET['period'] ) : 30;
		$period   = in_array( $period, self::PERIODS, true ) ? $period : 30;
		$stats    = Carts::stats( $period );
		$settings = Settings::all();
		$recent   = Carts::page( '', '', '', 1, 5 );
		$rate     = $stats['abandoned_period'] > 0 ? min( 100, (int) round( 100 * $stats['recovered'] / $stats['abandoned_period'] ) ) : null;
		?>
		<div class="drovne-crl-section-head">
			<h2><?php esc_html_e( 'Right now', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
		</div>
		<div class="drovne-crl-stats">
			<?php
			Ui::stat( __( 'In progress', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['active'] ), __( 'Carts with a known email, still being filled', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
			Ui::stat( __( 'Abandoned', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['abandoned'] ), __( 'Left idle past the waiting time', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $stats['abandoned'] > 0 ? 'alert' : '' );
			Ui::stat( __( 'Reminders allowed', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['with_consent'] ), __( 'Open carts whose customer gave consent', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
			Ui::stat( __( 'Value still open', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), Ui::money( $stats['value_open_minor'] ), __( 'In progress and abandoned carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
			Ui::stat( __( 'Prepared, waiting', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['prepared_waiting'] ), __( 'Sent or opened, not ordered yet', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
			?>
		</div>

		<div class="drovne-crl-section-head drovne-crl-head-row">
			<h2>
				<?php
				/* translators: %s: number of days. */
				echo esc_html( sprintf( __( 'Last %s days', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $period ) ) );
				?>
			</h2>
			<nav class="drovne-crl-segmented" aria-label="<?php esc_attr_e( 'Period', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?>">
				<?php foreach ( self::PERIODS as $days ) : ?>
					<a href="<?php echo esc_url( self::url( '', array( 'period' => $days ) ) ); ?>" <?php echo $days === $period ? 'aria-current="true"' : ''; ?>>
						<?php
						/* translators: %s: number of days. */
						echo esc_html( sprintf( __( '%s days', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $days ) ) );
						?>
					</a>
				<?php endforeach; ?>
			</nav>
		</div>
		<div class="drovne-crl-stats">
			<?php
			Ui::stat( __( 'Became abandoned', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['abandoned_period'] ), __( 'Carts left idle in the period', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
			Ui::stat( __( 'Recovered', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['recovered'] ), __( 'Orders placed after a reminder link', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $stats['recovered'] > 0 ? 'good' : '' );
			Ui::stat( __( 'Recovery rate', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), null === $rate ? '—' : $rate . '%', __( 'Recovered out of those abandoned', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), null !== $rate && $rate > 0 ? 'good' : '' );
			Ui::stat( __( 'Recovered revenue', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), Ui::money( $stats['recovered_minor'] ), __( 'Total of the recovered orders', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $stats['recovered_minor'] > 0 ? 'good' : '' );
			Ui::stat( __( 'Reminders sent', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['emails_recent'] ), __( 'Emails that went out', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
			Ui::stat( __( 'Prepared, ordered', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), Ui::money( $stats['prepared_minor'] ), sprintf( /* translators: %s: number of orders. */ _n( '%s order from carts you prepared', '%s orders from carts you prepared', $stats['prepared_ordered'], 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['prepared_ordered'] ) ), $stats['prepared_ordered'] > 0 ? 'good' : '' );
			?>
		</div>

		<div class="drovne-crl-columns">
			<section class="drovne-crl-card">
				<div class="drovne-crl-card-head">
					<h2><?php esc_html_e( 'How the shop is set up', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Change these in Settings.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
				</div>
				<div class="drovne-crl-card-body">
					<ul class="drovne-crl-checklist">
						<li>
							<?php Ui::pill( $settings['capture_enabled'] ? __( 'On', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : __( 'Off', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $settings['capture_enabled'] ? 'good' : 'bad' ); ?>
							<span><?php esc_html_e( 'Saving carts once the customer gives an email at checkout, or is logged in.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
						</li>
						<li>
							<?php Ui::pill( $settings['require_consent'] ? __( 'Asked', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : __( 'Not asked', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $settings['require_consent'] ? 'good' : '' ); ?>
							<span>
								<?php
								echo esc_html(
									$settings['require_consent']
										? __( 'Customers see an unticked box under the email field and choose whether they want reminders.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
										: __( 'No consent box is shown at checkout.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
								);
								?>
							</span>
						</li>
						<li>
							<?php
							$email = WooCommerce\Reminders::email();
							$on    = $email && $email->is_enabled() && $settings['reminder_steps'] > 0;
							Ui::pill( $on ? __( 'Sending', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : __( 'Off', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $on ? 'good' : 'bad' );
							?>
							<span>
								<?php
								echo esc_html(
									$on
										/* translators: %s: number of reminder emails, 1 to 3. */
										? sprintf( _n( 'Up to %s reminder email for each abandoned cart.', 'Up to %s reminder emails for each abandoned cart.', $settings['reminder_steps'], 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $settings['reminder_steps'] ) )
										: __( 'No reminder emails are sent. Turn them on in Settings and in WooCommerce > Settings > Emails.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
								);
								?>
							</span>
						</li>
						<li>
							<?php Ui::pill( __( 'Timing', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) ); ?>
							<span>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: minutes, 2: days, 3: days. */
										__( 'Abandoned after %1$s minutes without changes, recoverable for %2$s days, deleted after %3$s days.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
										number_format_i18n( $settings['idle_minutes'] ),
										number_format_i18n( $settings['link_days'] ),
										number_format_i18n( $settings['retention_days'] )
									)
								);
								?>
							</span>
						</li>
						<li>
							<?php Ui::pill( __( 'Private', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) ); ?>
							<span><?php esc_html_e( 'Carts stay in your database. Nothing is sent to an outside service.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
						</li>
					</ul>
				</div>
			</section>
			<section class="drovne-crl-card">
				<div class="drovne-crl-card-head drovne-crl-head-row">
					<div>
						<h2><?php esc_html_e( 'Latest carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
						<p>
							<?php
							/* translators: 1: number of carts, 2: number of days. */
							echo esc_html( sprintf( _n( '%1$s cart saved in the last %2$s days.', '%1$s carts saved in the last %2$s days.', $stats['captured_recent'], 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $stats['captured_recent'] ), number_format_i18n( $period ) ) );
							?>
						</p>
					</div>
					<a class="drovne-crl-btn" href="<?php echo esc_url( self::url( '-carts' ) ); ?>"><?php esc_html_e( 'All carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></a>
				</div>
				<?php self::cart_table( $recent['rows'], false ); ?>
			</section>

		</div>
		<?php
	}

	/**
	 * Prints the cart list with its filters.
	 */
	private static function render_carts(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of the cart to show.
		$detail = isset( $_GET['cart'] ) ? absint( $_GET['cart'] ) : 0;
		if ( $detail > 0 && class_exists( WooCommerce\Cart_View::class ) ) {
			WooCommerce\Cart_View::render( $detail );
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filters, search and page only choose what to show.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$origin = isset( $_GET['origin'] ) ? sanitize_key( wp_unslash( $_GET['origin'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$status = in_array( $status, Carts::statuses(), true ) ? $status : '';
		$origin = in_array( $origin, array( Carts::ORIGIN_ABANDONED, Carts::ORIGIN_PREPARED ), true ) ? $origin : '';
		$list   = Carts::page( $origin, $status, $search, $page, self::PER_PAGE );
		$pages  = (int) ceil( $list['total'] / self::PER_PAGE );
		?>
		<section class="drovne-crl-card">
			<div class="drovne-crl-card-head drovne-crl-head-row">
				<div>
					<h2><?php esc_html_e( 'Carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
					<p>
						<?php
						/* translators: %s: number of carts. */
						echo esc_html( sprintf( _n( '%s cart matches.', '%s carts match.', $list['total'], 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), number_format_i18n( $list['total'] ) ) );
						?>
					</p>
				</div>
				<form method="get" class="drovne-crl-inline" role="search">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG . '-carts' ); ?>" />
					<label class="screen-reader-text" for="drovne-crl-origin"><?php esc_html_e( 'Origin', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
					<select id="drovne-crl-origin" name="origin">
						<option value=""><?php esc_html_e( 'Any origin', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></option>
						<?php foreach ( array( Carts::ORIGIN_ABANDONED, Carts::ORIGIN_PREPARED ) as $key ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $origin, $key ); ?>><?php echo esc_html( Ui::origin_label( $key ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="screen-reader-text" for="drovne-crl-status"><?php esc_html_e( 'Status', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
					<select id="drovne-crl-status" name="status">
						<option value=""><?php esc_html_e( 'Any status', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></option>
						<?php foreach ( Carts::statuses() as $key ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( Ui::status_label( $key ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<label class="screen-reader-text" for="drovne-crl-search"><?php esc_html_e( 'Search by email', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
					<input type="search" id="drovne-crl-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Email', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?>" />
					<button type="submit" class="drovne-crl-btn"><?php esc_html_e( 'Filter', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
				</form>
			</div>
			<?php self::cart_table( $list['rows'], '' !== $status || '' !== $origin || '' !== $search ); ?>
			<?php if ( $pages > 1 ) : ?>
				<nav class="drovne-crl-pages" aria-label="<?php esc_attr_e( 'Cart pages', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?>">
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'current'   => $page,
								'total'     => $pages,
								'prev_text' => __( 'Previous', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
								'next_text' => __( 'Next', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
							)
						)
					);
					?>
				</nav>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Prints a table of carts.
	 *
	 * @param list<array<string,mixed>> $rows     Carts.
	 * @param bool                      $filtered Whether filters are active, for the empty message.
	 */
	private static function cart_table( array $rows, bool $filtered ): void {
		$stopped = Optouts::filter( array_map( static fn( array $row ): string => (string) $row['email'], $rows ) );
		?>
		<div class="drovne-crl-scroll">
			<table class="drovne-crl-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Customer', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Origin', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
						<th scope="col" class="is-num"><?php esc_html_e( 'Items', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
						<th scope="col" class="is-num"><?php esc_html_e( 'Value', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Reminders', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last activity', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $rows ) : ?>
						<tr>
							<td colspan="8" class="is-empty-row">
								<span class="drovne-crl-empty-title"><?php echo $filtered ? esc_html__( 'No cart matches these filters.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : esc_html__( 'No saved carts yet.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
								<?php if ( ! $filtered ) : ?>
									<span class="drovne-crl-muted"><?php esc_html_e( 'A cart appears here as soon as a customer with items in the cart types an email at checkout, or is logged in.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td>
								<a class="drovne-crl-row-link" href="<?php echo esc_url( WooCommerce\Cart_View::url( (int) $row['id'] ) ); ?>"><?php echo esc_html( '' !== (string) $row['email'] ? (string) $row['email'] : '#' . (int) $row['id'] ); ?></a>
								<?php if ( '' !== $row['first_name'] ) : ?>
									<span class="drovne-crl-sub"><?php echo esc_html( (string) $row['first_name'] ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( Ui::origin_label( (string) $row['origin'] ) ); ?></td>
							<td><?php Ui::pill( Ui::status_label( (string) $row['status'] ), Ui::status_tone( (string) $row['status'] ) ); ?></td>
							<td class="is-num"><?php echo esc_html( number_format_i18n( (int) $row['item_count'] ) ); ?></td>
							<td class="is-num"><?php echo esc_html( Ui::money( (int) $row['total_minor'], (string) $row['currency'] ) ); ?></td>
							<td>
								<?php
								if ( Carts::ORIGIN_PREPARED === $row['origin'] ) {
									echo '<span class="drovne-crl-muted">&mdash;</span>';
								} elseif ( in_array( (string) $row['email'], $stopped, true ) ) {
									Ui::pill( __( 'Stopped', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), 'bad' );
								} elseif ( $row['consent_at'] ) {
									Ui::pill( __( 'Allowed', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), 'good' );
									// Only a cart that can still get reminders offers to stop them.
									if ( in_array( $row['status'], Carts::OPEN_STATUSES, true ) ) {
										?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="drovne-crl-row-actions">
											<input type="hidden" name="action" value="drovne_crl_stop_reminders" />
											<input type="hidden" name="cart" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
											<?php wp_nonce_field( 'drovne_crl_stop_reminders_' . $row['id'] ); ?>
											<button type="submit" class="drovne-crl-btn is-small"><?php esc_html_e( 'Stop reminders', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
										</form>
										<?php
									}
								} else {
									Ui::pill( __( 'Not allowed', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) );
								}
								?>
							</td>
							<td><?php echo esc_html( Ui::ago( (string) $row['last_activity_at'] ) ); ?></td>
							<td class="drovne-crl-row-end"><?php self::row_action( $row ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Prints the action of a row: edit a prepared cart, or prepare one from a cart of the shop.
	 *
	 * @param array<string,mixed> $row Cart.
	 */
	private static function row_action( array $row ): void {
		if ( Carts::ORIGIN_PREPARED === $row['origin'] ) {
			printf(
				'<a class="drovne-crl-btn is-small" href="%1$s">%2$s</a>',
				esc_url( WooCommerce\Editor::url( (int) $row['id'] ) ),
				in_array( $row['status'], Carts::PREPARED_OPEN, true ) ? esc_html__( 'Edit', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ) : esc_html__( 'View', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
			);
			return;
		}
		if ( ! in_array( $row['status'], array_merge( Carts::OPEN_STATUSES, array( Carts::STATUS_EXPIRED ) ), true ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="drovne-crl-row-actions">
			<input type="hidden" name="action" value="drovne_crl_convert" />
			<input type="hidden" name="cart" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
			<?php wp_nonce_field( 'drovne_crl_convert_' . $row['id'] ); ?>
			<button type="submit" class="drovne-crl-btn is-small"><?php esc_html_e( 'Prepare from this', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Prints the settings form.
	 */
	private static function render_settings(): void {
		$settings = Settings::all();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="drovne_crl_settings_save" />
			<?php wp_nonce_field( 'drovne_crl_settings_save' ); ?>

			<section class="drovne-crl-card">
				<div class="drovne-crl-card-head">
					<h2><?php esc_html_e( 'Saving carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Which carts the plugin keeps, and what customers see at checkout.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
				</div>
				<div class="drovne-crl-card-body">
					<?php
					Ui::switch_row(
						'capture_enabled',
						$settings['capture_enabled'],
						__( 'Save carts', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'A cart is saved once the customer is logged in or types an email at checkout. Carts without an email are never stored.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'Save carts with an email', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
					);
					Ui::switch_row(
						'require_consent',
						$settings['require_consent'],
						__( 'Ask for consent', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'Shows an unticked box under the email field on both checkouts. Reminders go only to customers who tick it, and the time they did is recorded. Whether you need consent depends on the law that applies to your shop.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'Show the consent box', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
					);
					?>
					<div class="drovne-crl-setting">
						<div>
							<label class="drovne-crl-setting-title" for="drovne-crl-consent-label"><?php esc_html_e( 'Text of the box', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
							<span class="drovne-crl-help"><?php esc_html_e( 'Say plainly what the customer agrees to. Leave it empty to use the default text, which follows the site language.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
						</div>
						<div>
							<input type="text" id="drovne-crl-consent-label" name="settings[consent_label]" class="drovne-crl-wide" maxlength="<?php echo esc_attr( (string) Settings::LABEL_LENGTH ); ?>" value="<?php echo esc_attr( $settings['consent_label'] ); ?>" placeholder="<?php echo esc_attr( Settings::default_consent_label() ); ?>" />
						</div>
					</div>
				</div>
			</section>

			<section class="drovne-crl-card">
				<div class="drovne-crl-card-head drovne-crl-head-row">
					<div>
						<h2><?php esc_html_e( 'Reminder emails', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
						<p><?php esc_html_e( 'Sent only for abandoned carts, with a link that puts the products back in the cart. Each step waits for the previous one; an order or a stop request ends the sequence.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
					</div>
					<a class="drovne-crl-btn" href="<?php echo esc_url( self::email_settings_url() ); ?>"><?php esc_html_e( 'Edit the email text', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></a>
				</div>
				<div class="drovne-crl-card-body">
					<?php
					Ui::number_row(
						'reminder_steps',
						$settings['reminder_steps'],
						0,
						Settings::MAX_STEPS,
						__( 'Number of reminders', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'From 0 to 3. With 0 no reminder is sent and carts are only saved.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'emails', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
					);
					for ( $step = 1; $step <= Settings::MAX_STEPS; $step++ ) {
						Ui::number_row(
							'reminder_' . $step . '_hours',
							$settings[ 'reminder_' . $step . '_hours' ],
							Settings::MIN_HOURS,
							Settings::MAX_HOURS,
							/* translators: %d: reminder number, 1 to 3. */
							sprintf( __( 'Reminder %d', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), $step ),
							__( 'Hours after the last change to the cart. A reminder never goes out before the cart counts as abandoned.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
							__( 'hours', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
						);
					}
					Ui::number_row(
						'reminder_discount_step',
						$settings['reminder_discount_step'],
						0,
						Settings::MAX_STEPS,
						__( 'Discount from reminder', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'The reminder that first offers a discount, and every one after it. 0 offers none. The link applies the coupon by itself; it is limited to the customer\'s email and to one use, and ends with the link.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'onwards', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
					);
					?>
					<div class="drovne-crl-setting">
						<div>
							<label class="drovne-crl-setting-title" for="drovne-crl-reminder-discount-amount"><?php esc_html_e( 'Discount', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
							<span class="drovne-crl-help"><?php esc_html_e( 'A percentage of the products, or a fixed amount off the cart.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></span>
						</div>
						<div class="drovne-crl-inline">
							<input type="number" id="drovne-crl-reminder-discount-amount" name="settings[reminder_discount_amount]" class="drovne-crl-short" min="0" step="0.01" value="<?php echo esc_attr( (string) $settings['reminder_discount_amount'] ); ?>" />
							<label class="screen-reader-text" for="drovne-crl-reminder-discount-type"><?php esc_html_e( 'Discount type', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></label>
							<select id="drovne-crl-reminder-discount-type" name="settings[reminder_discount_type]">
								<option value="percent" <?php selected( $settings['reminder_discount_type'], 'percent' ); ?>><?php esc_html_e( '% of the products', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></option>
								<option value="fixed_cart" <?php selected( $settings['reminder_discount_type'], 'fixed_cart' ); ?>><?php echo esc_html( sprintf( /* translators: %s: currency symbol. */ __( '%s off the cart', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ) ); ?></option>
							</select>
						</div>
					</div>
				</div>
			</section>

			<section class="drovne-crl-card">
				<div class="drovne-crl-card-head">
					<h2><?php esc_html_e( 'Timing', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'When a cart counts as abandoned, how long it can be recovered, and when it is deleted. A background job checks every 5 minutes.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
				</div>
				<div class="drovne-crl-card-body">
					<?php
					Ui::number_row(
						'idle_minutes',
						$settings['idle_minutes'],
						Settings::MIN_IDLE_MINUTES,
						Settings::MAX_IDLE_MINUTES,
						__( 'Abandoned after', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'Minutes without any change to the cart. If the customer comes back, the cart is in progress again.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'minutes', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
					);
					Ui::number_row(
						'link_days',
						$settings['link_days'],
						Settings::MIN_DAYS,
						Settings::MAX_DAYS,
						__( 'Recoverable for', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'Days after the last change. Then the abandoned cart expires and no reminder goes out for it.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'days', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
					);
					Ui::number_row(
						'retention_days',
						$settings['retention_days'],
						Settings::MIN_DAYS,
						Settings::MAX_DAYS,
						__( 'Deleted after', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'Days after the last change, whatever the status. Orders are not touched: the plugin only deletes its own copy of the cart.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'days', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
					);
					?>
				</div>
			</section>

			<section class="drovne-crl-card">
				<div class="drovne-crl-card-head">
					<h2><?php esc_html_e( 'Data', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Saved carts can be exported and erased from Tools > Export Personal Data and Erase Personal Data.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></p>
				</div>
				<div class="drovne-crl-card-body">
					<?php
					Ui::switch_row(
						'delete_data_on_uninstall',
						$settings['delete_data_on_uninstall'],
						__( 'Data on uninstall', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'Leave this off to keep saved carts and settings if you uninstall the plugin and install it again later.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ),
						__( 'Delete everything on uninstall', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' )
					);
					?>
				</div>
				<div class="drovne-crl-actions">
					<button type="submit" class="drovne-crl-btn is-primary"><?php esc_html_e( 'Save settings', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ); ?></button>
				</div>
			</section>
		</form>
		<?php
	}

	/**
	 * Saves the settings form.
	 */
	public static function settings_save(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'drovne_crl_settings_save' );

		$raw   = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings::sanitize() keeps only known keys and sanitizes each one.
		$input = array();
		foreach ( array( 'capture_enabled', 'require_consent', 'consent_label', 'idle_minutes', 'link_days', 'retention_days', 'reminder_steps', 'reminder_1_hours', 'reminder_2_hours', 'reminder_3_hours', 'reminder_discount_step', 'reminder_discount_type', 'reminder_discount_amount', 'delete_data_on_uninstall' ) as $key ) {
			if ( isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ) {
				$input[ $key ] = sanitize_text_field( (string) $raw[ $key ] );
			}
		}
		Settings::save( $input );

		wp_safe_redirect( self::url( '-settings', array( 'drovne_crl_notice' => 'settings_saved' ) ) );
		exit;
	}

	/**
	 * Puts the email of a cart on the opt-out list, as when the customer asks the shop to stop.
	 */
	public static function stop_reminders(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'drovne-cart-recovery-and-order-preparation-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$id = isset( $_POST['cart'] ) ? absint( $_POST['cart'] ) : 0;
		check_admin_referer( 'drovne_crl_stop_reminders_' . $id );

		$cart = Carts::get( $id );
		if ( $cart && '' !== $cart['email'] ) {
			Optouts::add( (string) $cart['email'] );
		}

		wp_safe_redirect( self::url( '-carts', array( 'drovne_crl_notice' => 'reminders_stopped' ) ) );
		exit;
	}
}
