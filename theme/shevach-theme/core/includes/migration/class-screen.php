<?php
/**
 * Tools > Hebrew site: move the Hebrew from WPML and open the Hebrew site with one button.
 *
 * The same steps as the launch runbook's commands (wp shevach wpml ...), in two requests:
 * 1. Turn WPML off (the migration cannot run while WPML is loaded: it filters queries).
 * 2. Copy the Hebrew values onto the English items (nothing WPML reads), import pages not
 *    imported yet, verify that every Hebrew address stays the same. If that fails, WPML is
 *    turned back on and the site is as it was; the screen lists the problems.
 *    Then move the references (menu items, reviews, category links, order lines), verify,
 *    retire the WPML Hebrew copies (posts to the trash, terms deleted, a JSON backup first),
 *    verify again, check no copy is left, open the Hebrew site, flush caches.
 * The steps are safe to run again.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Migration;

use Shevach\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen for the WPML migration.
 */
final class Screen {

	public const PAGE   = 'shevach-hebrew';
	public const ACTION = 'shevach_wpml_transfer';

	/** Last run's lines and outcome (not autoloaded). */
	public const RESULT = 'shevach_wpml_transfer_result';

	/** WPML plugins turned off by step 1, turned back on if step 2 stops early. */
	private const TURNED_OFF = 'shevach_wpml_turned_off';

	/**
	 * Set once a run moved references or retired copies: from then on no run (this or a
	 * later retry) turns WPML back on, since WPML would show the site half moved.
	 */
	private const COMMITTED = 'shevach_wpml_committed';

	/** One transfer at a time (a second click, or a reload while it runs). */
	private const LOCK = 'shevach_wpml_transfer';

	/** The lock outlives any run. */
	private const LOCK_TTL = 30 * MINUTE_IN_SECONDS;

	/**
	 * Where the running step is: null = not running, false = before retiring, true = after.
	 *
	 * @var bool|null
	 */
	private static ?bool $stage = null;

	/**
	 * Hook in (admin only).
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Tools > Hebrew site.
	 */
	public static function menu(): void {
		add_management_page(
			__( 'Hebrew site', 'shevach-core' ),
			__( 'Hebrew site', 'shevach-core' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'render' )
		);
	}

	/**
	 * Active WPML plugins (main plugin and add-ons).
	 *
	 * @return string[] Plugin files.
	 */
	public static function wpml_plugins(): array {
		$prefixes = array( 'sitepress-multilingual-cms/', 'woocommerce-multilingual/', 'wpml-', 'wp-seo-multilingual/' );
		return array_values(
			array_filter(
				(array) get_option( 'active_plugins', array() ),
				static function ( $file ) use ( $prefixes ) {
					foreach ( $prefixes as $prefix ) {
						if ( str_starts_with( (string) $file, $prefix ) ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}

	/**
	 * Whether a transfer is running now.
	 */
	public static function running(): bool {
		$since = (int) get_option( self::LOCK . '.lock' );
		return $since > 0 && $since > time() - self::LOCK_TTL;
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$summary = ( new Wpml() )->summary();
		$wpml    = self::wpml_plugins();
		$result  = get_option( self::RESULT );
		$open    = Settings::he_public();
		$done    = $summary['tables'] && $summary['pairs'] > 0 && $summary['migrated'] === $summary['pairs'] && 0 === $summary['copies'];
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Hebrew site', 'shevach-core' ); ?></h1>

			<?php if ( self::running() ) : ?>
				<div class="notice notice-warning"><p><strong><?php esc_html_e( 'The transfer is running. It can take several minutes; reload this page to see when it is done. Do not click again.', 'shevach-core' ); ?></strong></p></div>
			<?php elseif ( is_array( $result ) && ! empty( $result['lines'] ) ) : ?>
				<div class="notice <?php echo ! empty( $result['ok'] ) ? 'notice-success' : 'notice-error'; ?>">
					<p><strong>
						<?php
						if ( ! empty( $result['ok'] ) ) {
							esc_html_e( 'The Hebrew site is open.', 'shevach-core' );
						} elseif ( empty( $result['retired'] ) ) {
							esc_html_e( 'The transfer stopped before anything was removed, and WPML is on again: the site is as it was. The problems are listed below.', 'shevach-core' );
						} else {
							esc_html_e( 'The transfer stopped after changes WPML cannot take back (reviews, menus and order lines moved to the English items). WPML stays off and the Hebrew site stays closed. Fix the problems listed below and click again, or restore the backup.', 'shevach-core' );
						}
						?>
					</strong></p>
					<details>
						<summary><?php esc_html_e( 'Details', 'shevach-core' ); ?></summary>
						<ul>
							<?php foreach ( (array) $result['lines'] as $line ) : ?>
								<li><?php echo esc_html( ( 'log' === $line[0] ? '' : strtoupper( $line[0] ) . ': ' ) . $line[1] ); ?></li>
							<?php endforeach; ?>
						</ul>
					</details>
				</div>
			<?php endif; ?>

			<table class="widefat striped" style="max-width:48rem">
				<tbody>
					<tr><th scope="row"><?php esc_html_e( 'Hebrew site', 'shevach-core' ); ?></th><td><?php echo $open ? esc_html__( 'Open', 'shevach-core' ) : esc_html__( 'Closed (/he/ addresses show the English site)', 'shevach-core' ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'WPML', 'shevach-core' ); ?></th><td><?php echo $wpml ? esc_html( implode( ', ', $wpml ) ) : esc_html__( 'Off', 'shevach-core' ); ?></td></tr>
					<?php if ( $summary['tables'] ) : ?>
						<tr><th scope="row"><?php esc_html_e( 'Translated items in WPML', 'shevach-core' ); ?></th><td><?php echo esc_html( (string) $summary['pairs'] ); ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'Moved into the theme', 'shevach-core' ); ?></th><td><?php echo esc_html( (string) $summary['migrated'] ); ?></td></tr>
						<tr><th scope="row"><?php esc_html_e( 'WPML Hebrew copies still in place', 'shevach-core' ); ?></th><td><?php echo esc_html( (string) $summary['copies'] ); ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $summary['tables'] && ! $done && ! self::running() ) : ?>
				<h2><?php esc_html_e( 'Move the Hebrew from WPML and open the Hebrew site', 'shevach-core' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'WPML is turned off.', 'shevach-core' ); ?></li>
					<li><?php esc_html_e( 'The Hebrew names, texts, addresses and SEO of products, categories and pages are copied onto the English items; orders keep their language.', 'shevach-core' ); ?></li>
					<li><?php esc_html_e( 'Every Hebrew address is checked to stay the same. If anything is off, the transfer stops here and WPML is turned back on.', 'shevach-core' ); ?></li>
					<li><?php esc_html_e( 'Reviews, menu items, category links and order lines move from the Hebrew copies to the English items.', 'shevach-core' ); ?></li>
					<li><?php esc_html_e( 'The WPML Hebrew copies are retired: products and pages to the trash, categories deleted, with a backup file of both.', 'shevach-core' ); ?></li>
					<li><?php esc_html_e( 'The Hebrew site is opened.', 'shevach-core' ); ?></li>
				</ol>
				<p><?php esc_html_e( 'It can take several minutes. If the browser shows a time-out, the transfer keeps running on the server: wait a few minutes and reload this page.', 'shevach-core' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
					<input type="hidden" name="step" value="start" />
					<?php wp_nonce_field( self::ACTION ); ?>
					<p>
						<label><input type="checkbox" name="backup_taken" value="1" required /> <?php esc_html_e( 'I took a full backup of the site (database and files) just now.', 'shevach-core' ); ?></label>
					</p>
					<?php submit_button( __( 'Move the Hebrew and open the Hebrew site', 'shevach-core' ), 'primary', 'submit', false ); ?>
				</form>
			<?php elseif ( ! $open ) : ?>
				<p><?php esc_html_e( 'There is no WPML data left to move. The Hebrew site can be opened in Settings > Shevach.', 'shevach-core' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The button: step 1 turns WPML off, step 2 runs in the next request without it.
	 */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'shevach-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$step = isset( $_REQUEST['step'] ) ? sanitize_key( wp_unslash( $_REQUEST['step'] ) ) : '';
		$back = admin_url( 'tools.php?page=' . self::PAGE );
		if ( self::running() ) {
			wp_safe_redirect( $back );
			exit;
		}

		if ( 'start' === $step ) {
			if ( empty( $_POST['backup_taken'] ) ) {
				wp_safe_redirect( $back );
				exit;
			}
			delete_option( self::RESULT );
			$wpml = self::wpml_plugins();
			if ( $wpml ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				update_option( self::TURNED_OFF, $wpml, false );
				deactivate_plugins( $wpml );
			}
			wp_safe_redirect(
				add_query_arg(
					array(
						'action'   => self::ACTION,
						'step'     => 'run',
						'_wpnonce' => wp_create_nonce( self::ACTION ),
					),
					admin_url( 'admin-post.php' )
				)
			);
			exit;
		}

		if ( 'run' === $step ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			if ( ! \WP_Upgrader::create_lock( self::LOCK, self::LOCK_TTL ) ) {
				wp_safe_redirect( $back );
				exit;
			}
			// A fatal error (memory, time) skips the code below: record it and release the lock then.
			register_shutdown_function( array( self::class, 'shutdown' ) );
			self::finish( self::run() );
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Store the outcome for the screen and release the lock.
	 *
	 * @param array{ok: bool, retired: bool, lines: array} $outcome Outcome.
	 */
	private static function finish( array $outcome ): void {
		update_option( self::RESULT, $outcome + array( 'time' => time() ), false );
		\WP_Upgrader::release_lock( self::LOCK );
	}

	/**
	 * After a fatal error in step 2: turn WPML back on if nothing was retired, record the error.
	 */
	public static function shutdown(): void {
		if ( null === self::$stage ) {
			return; // Finished normally.
		}
		$retired     = self::$stage;
		self::$stage = null;
		$error       = error_get_last();
		$lines       = Output::release();
		$lines[]     = array( 'error', __( 'The transfer stopped unexpectedly (server error):', 'shevach-core' ) . ' ' . ( $error['message'] ?? '' ) );
		if ( ! $retired ) {
			self::restore_wpml();
		}
		self::finish(
			array(
				'ok'      => false,
				'retired' => $retired,
				'lines'   => $lines,
			)
		);
	}

	/**
	 * Turn back on the WPML plugins step 1 turned off.
	 */
	private static function restore_wpml(): void {
		$off = (array) get_option( self::TURNED_OFF, array() );
		if ( $off ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			activate_plugins( $off );
			delete_option( self::TURNED_OFF );
		}
	}

	/**
	 * Step 2. Public for the test (tools/test-hebrew-button.sh).
	 *
	 * @return array{ok: bool, retired: bool, lines: array}
	 */
	public static function run(): array {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a long one-time step.
		}
		ignore_user_abort( true );
		Output::capture();
		$wpml        = new Wpml();
		self::$stage = (bool) get_option( self::COMMITTED );
		try {
			// The cleanup's backup is written later: make sure it can be, while nothing changed yet.
			if ( ! wp_is_writable( WP_CONTENT_DIR ) ) {
				Output::error( __( 'The backup file cannot be written (wp-content is not writable). Nothing was changed.', 'shevach-core' ) );
			}
			// Values only: WPML reads none of them, so it can be turned back on as it was.
			$wpml->migrate( array(), array( 'values-only' => true ) );
			if ( function_exists( 'shevach_theme_import_run' ) ) {
				// Pages not imported yet; fills only what is empty, never replaces the client's text.
				shevach_theme_import_run( false );
			}
			$wpml->verify( array(), array( 'skip-references' => true ) );
			// From here WPML cannot take the site back: reviews, menu items, category links
			// and order lines move to the English items, then the copies are retired.
			self::$stage = true;
			update_option( self::COMMITTED, 1, false );
			$wpml->migrate( array(), array( 'orders' => true ) );
			$wpml->verify( array(), array() );
			$wpml->cleanup(
				array(),
				array(
					'yes'              => true,
					'allow-production' => true,
				)
			);
			$wpml->verify( array(), array() );
			$left = $wpml->summary()['copies'];
			if ( $left > 0 ) {
				/* translators: %d: number of Hebrew copies */
				Output::error( sprintf( __( '%d WPML Hebrew copies could not be removed (see the warnings above). The Hebrew site stays closed.', 'shevach-core' ), $left ) );
			}

			$settings              = (array) get_option( Settings::OPTION, array() );
			$settings['he_public'] = true;
			update_option( Settings::OPTION, $settings );
			delete_option( self::TURNED_OFF );
			flush_rewrite_rules();
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
			Output::success( __( 'The Hebrew site is open.', 'shevach-core' ) );
			self::$stage = null;
			return array(
				'ok'      => true,
				'retired' => true,
				'lines'   => Output::release(),
			);
		} catch ( \Throwable $e ) {
			$retired     = (bool) self::$stage;
			self::$stage = null;
			$lines       = Output::release();
			if ( ! $e instanceof Failed ) {
				$lines[] = array( 'error', $e->getMessage() );
			}
			// Before anything was retired the site can go back to WPML as it was.
			if ( ! $retired ) {
				self::restore_wpml();
			}
			return array(
				'ok'      => false,
				'retired' => $retired,
				'lines'   => $lines,
			);
		}
	}
}
