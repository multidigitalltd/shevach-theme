<?php
/**
 * Floating "Chat on WhatsApp" button (replaces the Joinchat plugin).
 *
 * A plain link to wa.me: no script, no third-party requests until the visitor taps it.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use Shevach\Core\I18n\Language;
use Shevach\Core\I18n\Links;
use Shevach\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * WhatsApp button.
 */
final class Whatsapp {

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_action( 'after_setup_theme', array( self::class, 'hook' ), 20 );
	}

	/**
	 * Print inside the theme's footer landmark when the theme supports it, else at wp_footer.
	 */
	public static function hook(): void {
		if ( current_theme_supports( 'shevach-whatsapp' ) ) {
			add_action( 'shevach_floating_buttons', array( self::class, 'render' ) );
		} else {
			add_action( 'wp_footer', array( self::class, 'render' ), 30 );
		}
	}

	/**
	 * The wa.me link for the current page, or '' when no number is set.
	 */
	public static function url(): string {
		$number = preg_replace( '/\D+/', '', (string) Settings::get( 'whatsapp' ) );
		if ( ! $number ) {
			return '';
		}
		$title   = self::page_title();
		$message = trim( (string) Settings::get( Language::is_he() ? 'wa_message_he' : 'wa_message_en' ) );
		if ( '' === $message ) {
			$message = '' !== $title
				/* translators: {title} is replaced with the product or page name and {url} with its address; keep both as they are. */
				? __( 'Hello, I am contacting you from the website about {title}', 'shevach-core' )
				: __( 'Hello, I am contacting you from the website', 'shevach-core' );
			$message .= "\n{url}";
		}
		$message = str_replace( array( '{title}', '{url}' ), array( $title, self::page_url() ), $message );
		return 'https://wa.me/' . $number . '?text=' . rawurlencode( $message );
	}

	/**
	 * Name of what the visitor is looking at, in the page language: the product, the page or
	 * post, the category or tag; '' on the homepage, search results and other lists.
	 */
	private static function page_title(): string {
		if ( is_front_page() || is_home() || is_search() || is_404() ) {
			return '';
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			$title = get_the_title( (int) wc_get_page_id( 'shop' ) );
		} elseif ( is_singular() ) {
			$title = get_the_title( get_queried_object_id() );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term  = get_queried_object();
			$title = $term instanceof \WP_Term ? $term->name : '';
		} else {
			$title = '';
		}
		return trim( html_entity_decode( wp_strip_all_tags( (string) $title ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Address of the current page without the query string (cache-safe).
	 */
	private static function page_url(): string {
		$url = Links::current_url_in( Language::current() );
		return (string) strtok( $url, '?#' );
	}

	/**
	 * Print the button.
	 */
	public static function render(): void {
		/**
		 * Whether to show the WhatsApp button on this page.
		 *
		 * @param bool $show Show it.
		 */
		if ( ! apply_filters( 'shevach_whatsapp_show', ! is_admin() ) ) {
			return;
		}
		$url = self::url();
		if ( ! $url ) {
			return;
		}
		$own_markup = current_theme_supports( 'shevach-whatsapp' );
		if ( ! $own_markup ) {
			// Minimal fallback styles; the Shevach theme styles the button itself.
			echo '<style>.wa-float{position:fixed;right:20px;bottom:20px;z-index:90;display:grid;place-items:center;width:56px;height:56px;border-radius:50%;background:#1f7a4d;color:#fff}.wa-float svg{width:30px;height:30px;fill:currentColor}.wa-float .screen-reader-text{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}</style>';
		}
		$link = sprintf(
			'<a class="wa-float" href="%1$s" target="_blank" rel="noopener"><svg viewBox="0 0 32 32" width="30" height="30" aria-hidden="true" focusable="false"><path d="M16 3C8.8 3 3 8.7 3 15.8c0 2.5.7 4.9 2 7L3 29l6.4-2c2 1.1 4.3 1.7 6.6 1.7 7.2 0 13-5.7 13-12.8C29 8.7 23.2 3 16 3zm0 23.4c-2.1 0-4.2-.6-6-1.7l-.4-.3-3.8 1.2 1.2-3.7-.3-.4a10.4 10.4 0 0 1-1.7-5.7C5 9.9 9.9 5.2 16 5.2s11 4.7 11 10.6-4.9 10.6-11 10.6zm6-7.9c-.3-.2-2-1-2.3-1.1-.3-.1-.5-.2-.8.2l-1 1.3c-.2.2-.4.2-.7.1-.3-.2-1.4-.5-2.7-1.6-1-.9-1.7-2-1.9-2.3-.2-.3 0-.5.1-.7l.5-.6.3-.6c.1-.2 0-.4 0-.6l-1-2.5c-.3-.7-.6-.6-.8-.6h-.7c-.2 0-.6.1-.9.4-.3.3-1.2 1.1-1.2 2.8s1.2 3.2 1.4 3.4c.2.2 2.4 3.6 5.8 5 .8.4 1.4.6 1.9.7.8.3 1.5.2 2.1.1.6-.1 2-.8 2.2-1.6.3-.8.3-1.5.2-1.6-.1-.1-.3-.2-.6-.4z"/></svg><span class="screen-reader-text">%2$s</span></a>',
			// Built here from digits and rawurlencode()d text; esc_url() would drop the line break (%0A).
			esc_attr( $url ),
			esc_html__( 'Chat on WhatsApp (opens in a new tab)', 'shevach-core' )
		);
		// Inside the theme's footer landmark, or its own landmark at wp_footer.
		echo $own_markup ? $link : '<aside aria-label="WhatsApp">' . $link . '</aside>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
}
