<?php
/**
 * Routing for language-prefixed URLs.
 *
 * Every rewrite rule gets a copy prefixed with the language segment (he/...), so
 * WordPress resolves /he/product/apple/ exactly like /product/apple/.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrite rules, query var and access gate.
 */
final class Router {

	public const QUERY_VAR = 'shevach_lang';

	/**
	 * Hook routing.
	 */
	public static function register(): void {
		add_filter( 'rewrite_rules_array', array( self::class, 'add_language_rules' ), 999 );
		add_filter( 'query_vars', array( self::class, 'add_query_var' ) );
		add_filter( 'request', array( self::class, 'strip_query_var' ), 1 );
		add_action( 'template_redirect', array( self::class, 'gate' ), 0 );
		add_filter( 'redirect_canonical', array( self::class, 'keep_prefix_on_canonical' ) );
	}

	/**
	 * Duplicate all rewrite rules under each language prefix.
	 *
	 * @param array<string, string> $rules Rewrite rules.
	 * @return array<string, string>
	 */
	public static function add_language_rules( $rules ): array {
		$rules    = is_array( $rules ) ? $rules : array();
		$prefixed = array();
		foreach ( Language::LANGS as $code => $lang ) {
			if ( '' === $lang['prefix'] ) {
				continue;
			}
			$prefix = preg_quote( $lang['prefix'], '#' );
			$arg    = self::QUERY_VAR . '=' . $code;

			$prefixed[ $prefix . '/?$' ] = 'index.php?' . $arg;
			foreach ( $rules as $regex => $query ) {
				$regex = ltrim( (string) $regex, '^' );
				$query = (string) $query;
				$sep   = str_contains( $query, '?' ) ? '&' : '?';

				$prefixed[ $prefix . '/' . $regex ] = $query . $sep . $arg;
			}
		}
		return $prefixed + $rules;
	}

	/**
	 * Make the language a known query var so rules can carry it.
	 *
	 * @param array<int, string> $vars Public query vars.
	 * @return array<int, string>
	 */
	public static function add_query_var( $vars ): array {
		$vars   = is_array( $vars ) ? $vars : array();
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Remove the language from the main query so /he/ is still the front page.
	 *
	 * The language itself is read from the URL by Language.
	 *
	 * @param array<string, mixed> $query_vars Parsed query vars.
	 * @return array<string, mixed>
	 */
	public static function strip_query_var( $query_vars ): array {
		$query_vars = is_array( $query_vars ) ? $query_vars : array();
		unset( $query_vars[ self::QUERY_VAR ] );
		return $query_vars;
	}

	/**
	 * Send visitors of a closed language to the default-language page.
	 */
	public static function gate(): void {
		$requested = Language::requested();
		if ( Language::is_default( $requested ) || Language::is_available( $requested ) ) {
			self::redirect_lang_param( $requested );
			return;
		}
		nocache_headers();
		wp_safe_redirect( Links::current_url_in( Language::DEFAULT_LANG, true, true ), 302, 'Shevach' );
		exit;
	}

	/**
	 * Pages are addressed by path (/he/...): "?lang=" is only for AJAX and REST requests.
	 * A page asked for with it moves to its real address, so the same Hebrew page never
	 * lives at an English URL as well (duplicate content, mixed caches).
	 *
	 * @param string $lang Requested language (already checked to be servable).
	 */
	private static function redirect_lang_param( string $lang ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only language hint.
		if ( ! isset( $_GET['lang'] ) || wp_doing_ajax() || isset( $_GET['wc-ajax'] ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return;
		}
		wp_safe_redirect( Links::current_url_in( $lang, true, true ), 301, 'Shevach' );
		exit;
	}

	/**
	 * Keep canonical redirects inside the current language.
	 *
	 * Links already carry the prefix through the home_url filter, so this only
	 * guards against a redirect that would drop it.
	 *
	 * @param string|false $redirect_url Target URL.
	 * @return string|false
	 */
	public static function keep_prefix_on_canonical( $redirect_url ) {
		if ( ! is_string( $redirect_url ) || Language::is_default( Language::current() ) ) {
			return $redirect_url;
		}
		return Links::localize_url( $redirect_url, Language::current() );
	}
}
