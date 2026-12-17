<?php
/**
 * Language-aware URLs.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the language prefix to front-end links and builds switcher URLs.
 */
final class Links {

	/**
	 * Paths that must never carry a language prefix.
	 */
	private const EXCLUDED = '#^/?(wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-content|wp-includes)#';

	/**
	 * Hook link filters.
	 */
	public static function register(): void {
		add_filter( 'home_url', array( self::class, 'filter_home_url' ), 10, 2 );
		add_filter( 'woocommerce_ajax_get_endpoint', array( self::class, 'filter_wc_ajax_endpoint' ) );
		// Pagination links copy the request's query string: keep tracking tags out (see is_tracking_param()).
		add_filter( 'get_pagenum_link', array( self::class, 'strip_tracking' ) );
	}

	/**
	 * Remove tracking tags from a URL's query string.
	 *
	 * @param string $url URL.
	 */
	public static function strip_tracking( $url ): string {
		$url   = (string) $url;
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		if ( '' === $query ) {
			return $url;
		}
		$remove = array_values( array_filter( self::query_names( $query ), array( self::class, 'is_tracking_param' ) ) );
		return $remove ? remove_query_arg( $remove, $url ) : $url;
	}

	/**
	 * Tracking tags present in the current request (for forms that copy the query string).
	 *
	 * @return array<int, string>
	 */
	public static function request_tracking_params(): array {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only names are compared.
		$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
		return array_values( array_filter( self::query_names( $query ), array( self::class, 'is_tracking_param' ) ) );
	}

	/**
	 * Lowercase parameter names of a query string.
	 *
	 * @param string $query Query string.
	 * @return array<int, string>
	 */
	private static function query_names( string $query ): array {
		$names = array();
		foreach ( explode( '&', $query ) as $pair ) {
			$name = strtolower( rawurldecode( (string) strtok( $pair, '=' ) ) );
			if ( '' !== $name ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Carry the language on WooCommerce AJAX calls (?wc-ajax=…).
	 *
	 * WooCommerce builds that endpoint from a relative home URL, which the prefix
	 * filter leaves alone, so checkout, order review and coupons would answer in
	 * English and redirect to the English thank-you page. Language::requested()
	 * reads the lang parameter; access rules still apply.
	 *
	 * @param string $url Endpoint URL.
	 */
	public static function filter_wc_ajax_endpoint( $url ): string {
		$url  = (string) $url;
		$lang = Language::current();
		if ( Language::is_default( $lang ) ) {
			return $url;
		}
		// Appended by hand: add_query_arg() would encode Woo's %%endpoint%% placeholder.
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . 'lang=' . rawurlencode( $lang );
	}

	/**
	 * Prefix front-end URLs with the current language.
	 *
	 * @param string $url  Full URL.
	 * @param string $path Path argument passed to home_url().
	 */
	public static function filter_home_url( $url, $path = '' ): string {
		$url = (string) $url;
		if ( ! Language::is_frontend() ) {
			return $url;
		}
		$lang = Language::current();
		if ( Language::is_default( $lang ) || preg_match( self::EXCLUDED, (string) $path ) ) {
			return $url;
		}
		return self::localize_url( $url, $lang );
	}

	/**
	 * Root URL of the site without any language prefix.
	 */
	public static function site_root(): string {
		return untrailingslashit( (string) get_option( 'home' ) );
	}

	/**
	 * Convert an internal URL to the given language.
	 *
	 * @param string $url  Absolute URL on this site.
	 * @param string $lang Target language.
	 */
	public static function localize_url( string $url, string $lang ): string {
		$root = self::site_root();
		if ( ! str_starts_with( $url, $root ) ) {
			// Allow scheme differences (http vs https).
			$alt = set_url_scheme( $root, (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
			if ( ! str_starts_with( $url, $alt ) ) {
				return $url;
			}
			$root = $alt;
		}

		$rest = substr( $url, strlen( $root ) );
		$rest = self::strip_prefix( $rest );

		$prefix = Language::data( $lang )['prefix'];
		if ( '' === $prefix ) {
			return $root . ( '' === $rest ? '/' : $rest );
		}
		if ( '' === $rest || '/' === $rest ) {
			return $root . '/' . $prefix . '/';
		}
		if ( str_starts_with( $rest, '?' ) || str_starts_with( $rest, '#' ) ) {
			return $root . '/' . $prefix . '/' . $rest;
		}
		return $root . '/' . $prefix . $rest;
	}

	/**
	 * Remove any language prefix from a root-relative path.
	 *
	 * @param string $rest Path (with query) starting at the site root.
	 */
	private static function strip_prefix( string $rest ): string {
		foreach ( Language::LANGS as $lang ) {
			if ( '' === $lang['prefix'] ) {
				continue;
			}
			$p = '/' . $lang['prefix'];
			if ( $rest === $p || str_starts_with( $rest, $p . '/' ) || str_starts_with( $rest, $p . '?' ) || str_starts_with( $rest, $p . '#' ) ) {
				return substr( $rest, strlen( $p ) );
			}
		}
		return $rest;
	}

	/**
	 * The URL of the current page in another language.
	 *
	 * Uses the queried object's own link in that language (Hebrew slugs differ from
	 * English ones); falls back to swapping the prefix on the raw request path.
	 *
	 * @param string $lang          Target language.
	 * @param bool   $with_query    Keep the request's query string (filters, sorting). False for
	 *                              hreflang, which names the page itself.
	 * @param bool   $keep_tracking Keep tracking tags too (redirects: analytics keeps the source).
	 */
	public static function current_url_in( string $lang, bool $with_query = true, bool $keep_tracking = false ): string {
		$url = Language::run_in( $lang, array( self::class, 'queried_object_url' ) );
		if ( is_string( $url ) && '' !== $url ) {
			return $with_query ? self::with_request_query( $url, $keep_tracking ) : $url;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$uri = $with_query ? self::with_request_query( (string) strtok( $uri, '?' ), $keep_tracking ) : (string) strtok( $uri, '?' );

		$home_path = (string) wp_parse_url( self::site_root(), PHP_URL_PATH );
		if ( '' !== $home_path && str_starts_with( $uri, $home_path ) ) {
			$uri = substr( $uri, strlen( $home_path ) );
		}
		return self::localize_url( self::site_root() . '/' . ltrim( $uri, '/' ), $lang );
	}

	/**
	 * Append the current request's query string (without "lang" and tracking tags) to a URL.
	 *
	 * The raw query string is kept as is, so nested parameters such as
	 * filters[color][]=red survive. Callers escape the URL on output.
	 *
	 * Tracking tags (utm_*, gclid, fbclid...) are dropped from links printed in pages: page
	 * caches (LiteSpeed, Cloudflare) leave them out of the cache key, so a link built from them
	 * would be served to everyone. Redirects keep them, so analytics keeps the source.
	 *
	 * @param string $url           Target URL (without query string).
	 * @param bool   $keep_tracking Keep tracking tags (for redirects).
	 */
	public static function with_request_query( string $url, bool $keep_tracking = false ): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Re-encoded by esc_url_raw() below.
		$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
		if ( '' === $query ) {
			return $url;
		}
		$pairs = array_filter(
			explode( '&', $query ),
			static function ( string $pair ) use ( $keep_tracking ): bool {
				$name = strtolower( rawurldecode( (string) strtok( $pair, '=' ) ) );
				return '' !== $pair && 'lang' !== $name && ( $keep_tracking || ! self::is_tracking_param( $name ) );
			}
		);
		if ( ! $pairs ) {
			return $url;
		}
		return esc_url_raw( $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . implode( '&', $pairs ) );
	}

	/**
	 * Whether a query parameter is a campaign / click tracking tag.
	 *
	 * @param string $name Parameter name (lowercase).
	 */
	public static function is_tracking_param( string $name ): bool {
		/**
		 * Tracking parameters never copied into links (prefixes end with "_").
		 *
		 * @param array<int, string> $params Names and prefixes.
		 */
		$params = (array) apply_filters( 'shevach_tracking_params', array( 'utm_', 'gclid', 'gbraid', 'wbraid', 'gad_source', 'fbclid', 'msclkid', 'ttclid', 'twclid', 'li_fat_id', 'mc_cid', 'mc_eid', '_ga', '_gl', '_ke', 'srsltid', 'yclid', 'igshid' ) );
		foreach ( $params as $param ) {
			$param = (string) $param;
			if ( $name === $param || ( str_ends_with( $param, '_' ) && str_starts_with( $name, $param ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Link of the queried object in the current (possibly overridden) language.
	 *
	 * @return string|null Null when the request has no single linkable object.
	 */
	public static function queried_object_url(): ?string {
		if ( ! did_action( 'wp' ) ) {
			return null;
		}
		$url = null;
		if ( is_front_page() ) {
			$url = home_url( '/' );
		} elseif ( function_exists( 'is_shop' ) && is_shop() ) {
			$url = get_permalink( wc_get_page_id( 'shop' ) );
		} elseif ( is_singular() || ( is_home() && get_queried_object_id() ) ) {
			$url = get_permalink( get_queried_object_id() );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			$link = $term instanceof \WP_Term ? get_term_link( $term ) : '';
			$url  = is_string( $link ) ? $link : null;
		}
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		$paged = (int) get_query_var( 'paged' );
		if ( $paged > 1 ) {
			$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
		}
		return $url;
	}

	/**
	 * Data for a language switcher.
	 *
	 * @return array<int, array{code: string, label: string, name: string, url: string, current: bool, hreflang: string}>
	 */
	public static function switcher_items(): array {
		$items = array();
		foreach ( Language::LANGS as $code => $lang ) {
			if ( ! Language::is_available( $code ) ) {
				continue;
			}
			$items[] = array(
				'code'     => $code,
				'label'    => $lang['label'],
				'name'     => $lang['name'],
				'url'      => self::current_url_in( $code ),
				'current'  => Language::current() === $code,
				'hreflang' => $lang['hreflang'],
			);
		}
		return $items;
	}
}
