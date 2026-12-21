<?php
/**
 * Wishlist: heart buttons on product cards and pages, and a wishlist page.
 *
 * The list lives in a first-party cookie (product IDs only, no personal data), so every
 * catalogue page stays fully cacheable (LiteSpeed, Cloudflare): buttons are rendered in
 * their neutral state and the script marks the saved ones. Only the wishlist page reads
 * the cookie on the server, and it is sent with no-cache headers.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Wishlist;

use Shevach\Core\Settings;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Wishlist.
 */
final class Wishlist {

	/**
	 * Cookie name (shared with assets/js/wishlist.js).
	 */
	public const COOKIE = 'shevach_wishlist';

	/**
	 * Most products kept in the list.
	 */
	public const MAX = 100;

	/**
	 * Shortcode tag.
	 */
	public const SHORTCODE = 'shevach_wishlist';

	/**
	 * Whether a button was printed on this request (the script loads only then).
	 *
	 * @var bool
	 */
	private static bool $used = false;

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
	}

	/**
	 * Hooks that need WooCommerce and the settings.
	 */
	public static function init(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! self::page_id() ) {
			return;
		}
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_filter( 'shevach_wishlist_url', array( self::class, 'url' ) );
		add_filter( 'the_content', array( self::class, 'ensure_shortcode' ), 9 );
		add_action( 'template_redirect', array( self::class, 'no_cache' ), 1 );

		add_action( 'shevach_product_card_actions', array( self::class, 'card_button' ) );
		add_action( 'shevach_sticky_bar_actions', array( self::class, 'icon_button' ) );
		add_action( 'woocommerce_after_add_to_cart_form', array( self::class, 'text_button' ) );

		add_action( 'wp_enqueue_scripts', array( self::class, 'register_script' ) );
		add_action( 'wp_footer', array( self::class, 'enqueue_script' ), 5 );
	}

	/**
	 * The wishlist page ID (0 = feature off).
	 */
	public static function page_id(): int {
		$id = (int) Settings::get( 'wishlist_page' );
		return ( $id && 'publish' === get_post_status( $id ) ) ? $id : 0;
	}

	/**
	 * Wishlist page URL in the current language.
	 */
	public static function url(): string {
		$id = self::page_id();
		return $id ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Product IDs saved in the visitor's cookie (sanitized, newest first).
	 *
	 * @return int[]
	 */
	public static function ids(): array {
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- the page reading it is not cached.
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( '' === $raw ) {
			return array();
		}
		$ids = array_unique( array_filter( array_map( 'absint', explode( ',', $raw ) ) ) );
		return array_slice( array_values( $ids ), 0, self::MAX );
	}

	/**
	 * The wishlist page depends on the cookie: never cache it (WordPress, LiteSpeed, proxies).
	 */
	public static function no_cache(): void {
		if ( ! is_page( self::page_id() ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- cache plugins' shared convention.
		}
		do_action( 'litespeed_control_set_nocache', 'shevach wishlist' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
		nocache_headers();
		header( 'X-Robots-Tag: noindex', false );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
	}

	/**
	 * Show the list on the wishlist page even when the editor forgot the shortcode.
	 *
	 * @param string $content Post content.
	 */
	public static function ensure_shortcode( $content ): string {
		$content = (string) $content;
		if ( is_page( self::page_id() ) && in_the_loop() && is_main_query() && ! has_shortcode( $content, self::SHORTCODE ) ) {
			$content .= "\n[" . self::SHORTCODE . ']';
		}
		return $content;
	}

	/**
	 * [shevach_wishlist]: the saved products as a regular WooCommerce loop, so the theme's
	 * product card is used.
	 */
	public static function shortcode(): string {
		$ids      = self::ids();
		$products = array();
		if ( $ids ) {
			$products = wc_get_products(
				array(
					'include'    => $ids,
					'status'     => 'publish',
					'visibility' => 'visible',
					'limit'      => self::MAX,
					'orderby'    => 'post__in',
				)
			);
		}

		$shop  = wc_get_page_permalink( 'shop' );
		$empty = sprintf(
			'<div class="wishlist-empty" data-wishlist-empty%1$s><p>%2$s</p><p><a class="button" href="%3$s">%4$s</a></p></div>',
			$products ? ' hidden' : '',
			esc_html__( 'Your wishlist is empty. Tap the heart on a product to save it here.', 'shevach-core' ),
			esc_url( $shop ),
			esc_html__( 'Return to shop', 'shevach-core' )
		);
		if ( ! $products ) {
			return $empty;
		}

		self::$used = true;
		ob_start();
		echo '<div class="woocommerce wishlist" data-wishlist-page>';
		wc_set_loop_prop( 'name', 'shevach_wishlist' );
		wc_set_loop_prop( 'is_shortcode', true );
		wc_set_loop_prop( 'show_buttons', true );
		wc_set_loop_prop( 'total', count( $products ) );
		woocommerce_product_loop_start();
		foreach ( $products as $product ) {
			$GLOBALS['product'] = $product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- standard Woo loop.
			$GLOBALS['post']    = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- standard Woo loop.
			setup_postdata( $GLOBALS['post'] );
			wc_get_template_part( 'content', 'product' );
		}
		woocommerce_product_loop_end();
		wp_reset_postdata();
		wc_reset_loop();
		echo '</div>';
		echo $empty; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		return (string) ob_get_clean();
	}

	/**
	 * Heart button on product cards.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function card_button( $product ): void {
		self::button( $product, 'wishlist-btn wishlist-btn--card', false );
	}

	/**
	 * Heart button in the sticky add-to-cart bar.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function icon_button( $product ): void {
		self::button( $product, 'wishlist-btn wishlist-btn--icon', false );
	}

	/**
	 * "Add to wishlist" under the product page's add-to-cart form.
	 */
	public static function text_button(): void {
		global $product;
		self::button( $product, 'wishlist-btn wishlist-btn--text', true );
	}

	/**
	 * Print a toggle button. The label stays constant ("Add X to wishlist") and
	 * aria-pressed carries the state, so screen readers announce "pressed".
	 *
	 * @param mixed  $product   Product.
	 * @param string $classes   CSS classes.
	 * @param bool   $show_text Show the label next to the icon.
	 */
	private static function button( $product, string $classes, bool $show_text ): void {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		self::$used = true;
		$label      = sprintf(
			/* translators: %s: product name */
			__( 'Add %s to wishlist', 'shevach-core' ),
			$product->get_name()
		);
		if ( $show_text ) {
			// Visible text first, so the accessible name starts with what sighted users see (WCAG 2.5.3).
			$name_attr = '';
			$text      = '<span class="wishlist-btn__text">' . esc_html__( 'Add to wishlist', 'shevach-core' ) . '</span><span class="screen-reader-text">: ' . esc_html( $product->get_name() ) . '</span>';
		} else {
			$name_attr = ' aria-label="' . esc_attr( $label ) . '"';
			$text      = '';
		}
		printf(
			'<button type="button" class="%1$s" data-wishlist="%2$d" aria-pressed="false"%3$s><svg class="wishlist-btn__icon" width="20" height="20" aria-hidden="true" focusable="false"><use href="#shevach-heart"></use></svg>%4$s</button>',
			esc_attr( $classes ),
			(int) $product->get_id(),
			$name_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			$text // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		);
	}

	/**
	 * Register the (tiny, dependency-free) script.
	 */
	public static function register_script(): void {
		wp_register_script(
			'shevach-wishlist',
			SHEVACH_CORE_URL . 'assets/js/wishlist.js',
			array(),
			SHEVACH_CORE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Load the script only on pages that printed a wishlist button.
	 */
	public static function enqueue_script(): void {
		if ( ! self::$used ) {
			return;
		}
		// One shared icon for every button (keeps long product grids light).
		echo '<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><symbol id="shevach-heart" viewBox="0 0 24 24"><path d="M12 20s-7.5-4.6-8.9-9.2C2.2 7.6 4.3 4.5 7.6 4.5c1.9 0 3.4 1.1 4.4 2.6 1-1.5 2.5-2.6 4.4-2.6 3.3 0 5.4 3.1 4.5 6.3C19.5 15.4 12 20 12 20z"/></symbol></svg>';
		wp_enqueue_script( 'shevach-wishlist' );
		wp_add_inline_script(
			'shevach-wishlist',
			'window.shevachWishlist=' . wp_json_encode(
				array(
					'cookie' => self::COOKIE,
					'max'    => self::MAX,
					'path'   => '/',
					'added'  => /* translators: %s: product name */ __( '%s was added to your wishlist.', 'shevach-core' ),
					'gone'   => /* translators: %s: product name */ __( '%s was removed from your wishlist.', 'shevach-core' ),
				)
			) . ';',
			'before'
		);
	}
}
