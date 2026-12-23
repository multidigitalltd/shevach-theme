<?php
/**
 * "Closed for orders": a switch (Settings › Shevach, or the WhatsApp bot) that stops new orders
 * for a while. Browsing, the cart and paying for an existing order (a payment link) still work;
 * placing a new order does not, on the checkout page or through WooCommerce's Store API. A bar
 * on every page says so, with the reopening time when one is set (then it reopens by itself).
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use DateTimeImmutable;
use Shevach\Core\I18n\Language;
use Shevach\Core\Settings;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Closed for orders.
 */
final class Closed {

	/**
	 * The setting keys and their defaults.
	 */
	public const DEFAULTS = array(
		'orders_closed'       => false,
		'orders_closed_until' => '',
		'orders_closed_en'    => '',
		'orders_closed_he'    => '',
	);

	/**
	 * Cron event at the reopening time: purge the cached pages that still show the bar.
	 */
	public const REOPEN_HOOK = 'shevach_orders_reopen';

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_action( 'shevach_theme_before_header', array( self::class, 'banner' ) );
		add_action( 'woocommerce_before_checkout_form', array( self::class, 'checkout_notice' ), 4 );
		add_action( 'woocommerce_checkout_process', array( self::class, 'refuse' ), 1 );
		add_filter( 'woocommerce_order_button_html', array( self::class, 'button' ), 99 );
		add_filter( 'rest_pre_dispatch', array( self::class, 'store_api' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'admin_notice' ) );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'changed' ), 10, 2 );
		add_action( self::REOPEN_HOOK, array( self::class, 'purge' ) );
	}

	/**
	 * A reminder on every admin screen while the store is closed.
	 */
	public static function admin_notice(): void {
		if ( ! self::is_closed() || ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		$until = self::until();
		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Closed for orders:', 'shevach-core' ),
			esc_html( null !== $until ? sprintf( /* translators: %s: date and time. */ __( 'new orders are stopped until %s.', 'shevach-core' ), wp_date( 'j.n.Y H:i', $until->getTimestamp() ) ) : __( 'new orders are stopped.', 'shevach-core' ) ),
			esc_url( admin_url( 'admin.php?page=' . Settings::PAGE ) ),
			esc_html__( 'Change', 'shevach-core' )
		);
	}

	/**
	 * When the switch changes, cached pages must change too (the bar, the checkout): purge the
	 * page caches that may be on the site.
	 *
	 * @param mixed $before Settings before.
	 * @param mixed $after  Settings after.
	 */
	public static function changed( $before, $after ): void {
		$before = is_array( $before ) ? $before : array();
		$after  = is_array( $after ) ? $after : array();
		foreach ( array_keys( self::DEFAULTS ) as $key ) {
			if ( ( $before[ $key ] ?? null ) !== ( $after[ $key ] ?? null ) ) {
				self::purge();
				self::schedule( $after );
				return;
			}
		}
	}

	/**
	 * Pages cached while the store is closed show the bar: purge them again at the reopening
	 * time, when the store opens by itself.
	 *
	 * @param array<string, mixed> $settings The new settings.
	 */
	private static function schedule( array $settings ): void {
		wp_clear_scheduled_hook( self::REOPEN_HOOK );
		$value = (string) ( $settings['orders_closed_until'] ?? '' );
		$until = '' !== $value ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, wp_timezone() ) : false;
		if ( ! empty( $settings['orders_closed'] ) && $until && $until->getTimestamp() > time() ) {
			wp_schedule_single_event( $until->getTimestamp() + 1, self::REOPEN_HOOK );
		}
	}

	/**
	 * Purge the page caches.
	 */
	public static function purge(): void {
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		do_action( 'w3tc_flush_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- W3 Total Cache's own hook.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		do_action( 'shevach_orders_closed_changed' );
	}

	/**
	 * Sanitize the four keys (Settings::sanitize). A key missing from the input keeps its value.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$has = array_key_exists( 'orders_closed_en', $input );
		$get = static fn( string $key ) => $has || array_key_exists( $key, $input ) ? ( $input[ $key ] ?? '' ) : Settings::get( $key );
		return array(
			'orders_closed'       => (bool) $get( 'orders_closed' ),
			'orders_closed_until' => self::until_value( (string) $get( 'orders_closed_until' ) ),
			'orders_closed_en'    => mb_substr( sanitize_text_field( (string) $get( 'orders_closed_en' ) ), 0, 300 ),
			'orders_closed_he'    => mb_substr( sanitize_text_field( (string) $get( 'orders_closed_he' ) ), 0, 300 ),
		);
	}

	/**
	 * A reopening time as stored ("Y-m-d H:i", site time), or '' (a date-time input sends a "T").
	 *
	 * @param string $value Raw value.
	 */
	public static function until_value( string $value ): string {
		$value = str_replace( 'T', ' ', trim( $value ) );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$value .= ' 00:00';
		}
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})/', $value, $m ) ) {
			return '';
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $m[1] . ' ' . $m[2], wp_timezone() );
		return $date && $date->format( 'Y-m-d H:i' ) === $m[1] . ' ' . $m[2] ? $m[1] . ' ' . $m[2] : '';
	}

	/**
	 * Whether new orders are stopped now (the switch is on and the reopening time, if any, is
	 * still ahead).
	 */
	public static function is_closed(): bool {
		if ( ! Settings::get( 'orders_closed' ) ) {
			return false;
		}
		$until = self::until();
		return null === $until || new DateTimeImmutable( 'now', wp_timezone() ) < $until;
	}

	/**
	 * The reopening time, or null.
	 */
	public static function until(): ?DateTimeImmutable {
		$value = (string) Settings::get( 'orders_closed_until' );
		if ( '' === $value ) {
			return null;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, wp_timezone() );
		return $date ? $date : null;
	}

	/**
	 * The message in a language: the store's own words, else the default, with the reopening time.
	 *
	 * @param string|null $lang "en" or "he" (default: the page's).
	 */
	public static function message( ?string $lang = null ): string {
		$lang = $lang ?? ( Language::is_he() ? 'he' : 'en' );
		$own  = trim( (string) Settings::get( 'he' === $lang ? 'orders_closed_he' : 'orders_closed_en' ) );
		if ( '' !== $own ) {
			return $own;
		}
		$until = self::until();
		if ( 'he' === $lang ) {
			return null === $until
				? 'אנחנו לא מקבלים הזמנות חדשות כרגע. אפשר לגלוש ולמלא את הסל.'
				: sprintf( 'אנחנו לא מקבלים הזמנות חדשות כרגע. ההזמנות ייפתחו שוב ב-%s.', wp_date( 'j.n.Y, H:i', $until->getTimestamp() ) );
		}
		return null === $until
			? 'We are not taking new orders right now. You can still browse and fill your cart.'
			: sprintf( 'We are not taking new orders right now. Orders open again on %s.', wp_date( 'j.n.Y, H:i', $until->getTimestamp() ) );
	}

	/**
	 * The bar at the top of every page.
	 */
	public static function banner(): void {
		if ( is_admin() || ! self::is_closed() ) {
			return;
		}
		printf( '<div class="shevach-closed" role="status"><p class="shevach-closed__text">%s</p></div>', esc_html( self::message() ) );
	}

	/**
	 * The message at the top of the checkout.
	 */
	public static function checkout_notice(): void {
		if ( self::is_closed() && function_exists( 'wc_print_notice' ) ) {
			wc_print_notice( esc_html( self::message() ), 'notice' );
		}
	}

	/**
	 * No new order while closed (the checkout form, whatever the page showed).
	 */
	public static function refuse(): void {
		if ( self::is_closed() ) {
			wc_add_notice( esc_html( self::message() ), 'error' );
		}
	}

	/**
	 * The "Place order" button: a note instead, while closed.
	 *
	 * @param string $html Button.
	 */
	public static function button( $html ): string {
		if ( ! self::is_closed() ) {
			return (string) $html;
		}
		return '<p class="shevach-closed__checkout">' . esc_html( self::message() ) . '</p>';
	}

	/**
	 * The Store API's checkout (blocks, apps): refused while closed.
	 *
	 * @param mixed           $result  Response so far.
	 * @param mixed           $server  Server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function store_api( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof WP_REST_Request || 'POST' !== $request->get_method() ) {
			return $result;
		}
		if ( ! preg_match( '#^/wc/store(/v\d+)?/checkout/?$#', $request->get_route() ) || ! self::is_closed() ) {
			return $result;
		}
		return new WP_Error( 'shevach_orders_closed', self::message( 'en' ), array( 'status' => 403 ) );
	}

	/**
	 * Settings rows (Settings › Shevach).
	 *
	 * @param string $option Option name.
	 */
	public static function render_settings( string $option ): void {
		$until = (string) Settings::get( 'orders_closed_until' );
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Closed for orders', 'shevach-core' ); ?></th>
			<td>
				<label for="shevach-orders-closed">
					<input type="checkbox" id="shevach-orders-closed" name="<?php echo esc_attr( $option . '[orders_closed]' ); ?>" value="1" <?php checked( (bool) Settings::get( 'orders_closed' ) ); ?> />
					<?php esc_html_e( 'Stop new orders (browsing, the cart and payment links still work)', 'shevach-core' ); ?>
				</label>
				<?php if ( self::is_closed() ) : ?>
					<p class="description"><strong><?php esc_html_e( 'Closed now.', 'shevach-core' ); ?></strong></p>
				<?php elseif ( Settings::get( 'orders_closed' ) ) : ?>
					<p class="description"><?php esc_html_e( 'Open again: the reopening time has passed.', 'shevach-core' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="shevach-orders-closed-until"><?php esc_html_e( 'Open again at (optional)', 'shevach-core' ); ?></label></th>
			<td>
				<input type="datetime-local" id="shevach-orders-closed-until" name="<?php echo esc_attr( $option . '[orders_closed_until]' ); ?>" value="<?php echo esc_attr( '' !== $until ? str_replace( ' ', 'T', $until ) : '' ); ?>" />
				<p class="description"><?php esc_html_e( 'Site time. Empty: closed until the switch is turned off.', 'shevach-core' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="shevach-orders-closed-en"><?php esc_html_e( 'Message (English, optional)', 'shevach-core' ); ?></label></th>
			<td><input class="large-text" type="text" id="shevach-orders-closed-en" name="<?php echo esc_attr( $option . '[orders_closed_en]' ); ?>" value="<?php echo esc_attr( (string) Settings::get( 'orders_closed_en' ) ); ?>" placeholder="<?php echo esc_attr( self::message( 'en' ) ); ?>" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="shevach-orders-closed-he"><?php esc_html_e( 'Message (Hebrew, optional)', 'shevach-core' ); ?></label></th>
			<td><input class="large-text" type="text" dir="rtl" id="shevach-orders-closed-he" name="<?php echo esc_attr( $option . '[orders_closed_he]' ); ?>" value="<?php echo esc_attr( (string) Settings::get( 'orders_closed_he' ) ); ?>" placeholder="<?php echo esc_attr( self::message( 'he' ) ); ?>" /></td>
		</tr>
		<?php
	}
}
