<?php
/**
 * Current-language detection, locale and text direction.
 *
 * English is the default language and has no URL prefix. Hebrew lives under /he/.
 * Slugs are shared between languages, so /he/product/apple/ is the Hebrew view of
 * /product/apple/. Translated text is stored in meta (see Content).
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

use Shevach\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Language registry and detection.
 */
final class Language {

	public const DEFAULT_LANG = 'en';

	/**
	 * Supported languages.
	 *
	 * @var array<string, array{locale: string, dir: string, label: string, name: string, prefix: string, hreflang: string}>
	 */
	public const LANGS = array(
		'en' => array(
			'locale'   => 'en_US',
			'dir'      => 'ltr',
			'label'    => 'EN',
			'name'     => 'English',
			'prefix'   => '',
			'hreflang' => 'en',
		),
		'he' => array(
			'locale'   => 'he_IL',
			'dir'      => 'rtl',
			'label'    => 'עב',
			'name'     => 'עברית',
			'prefix'   => 'he',
			'hreflang' => 'he',
		),
	);

	/**
	 * Cached current language.
	 *
	 * @var string|null
	 */
	private static ?string $current = null;

	/**
	 * Temporary language override (see run_in()).
	 *
	 * @var string|null
	 */
	private static ?string $override = null;

	/**
	 * Run a callback as if the request were in another language (used to build
	 * the other language's links for the switcher and hreflang).
	 *
	 * @param string   $lang     Language code.
	 * @param callable $callback Callback.
	 * @return mixed Callback result.
	 */
	public static function run_in( string $lang, callable $callback ) {
		$previous       = self::$override;
		self::$override = $lang;
		try {
			return $callback();
		} finally {
			self::$override = $previous;
		}
	}

	/**
	 * Hook locale and direction.
	 */
	public static function register(): void {
		add_filter( 'locale', array( self::class, 'filter_locale' ), 20 );
		add_filter( 'determine_locale', array( self::class, 'filter_locale' ), 20 );
		add_action( 'after_setup_theme', array( self::class, 'apply_direction' ), 1 );
		add_action( 'change_locale', array( self::class, 'apply_direction' ), 20 );
	}

	/**
	 * Whether the request is a front-end view (not an admin screen).
	 */
	public static function is_frontend(): bool {
		return ! is_admin() || wp_doing_ajax();
	}

	/**
	 * The language the visitor asked for, before access rules.
	 */
	public static function requested(): string {
		if ( ! self::is_frontend() ) {
			return self::DEFAULT_LANG;
		}

		// Explicit parameter, used by admin-ajax and other non-prefixed requests.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only language hint.
		if ( isset( $_GET['lang'] ) ) {
			$lang = sanitize_key( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( self::LANGS[ $lang ] ) ) {
				return $lang;
			}
		}

		$path = self::request_path();
		foreach ( self::LANGS as $code => $lang ) {
			if ( '' !== $lang['prefix'] && ( $path === $lang['prefix'] || str_starts_with( $path, $lang['prefix'] . '/' ) ) ) {
				return $code;
			}
		}
		return self::DEFAULT_LANG;
	}

	/**
	 * The language this request is served in.
	 *
	 * Hebrew is served only when it is public or the user may preview it.
	 */
	public static function current(): string {
		if ( null !== self::$override ) {
			return self::$override;
		}
		if ( null !== self::$current ) {
			return self::$current;
		}
		$lang = self::requested();
		if ( self::DEFAULT_LANG !== $lang && ! self::is_available( $lang ) ) {
			$lang = self::DEFAULT_LANG;
		}
		// Cache only once the user can be resolved; before that the answer may change.
		if ( did_action( 'plugins_loaded' ) ) {
			self::$current = $lang;
		}
		return $lang;
	}

	/**
	 * Whether a language may be served to the current user.
	 *
	 * @param string $lang Language code.
	 */
	public static function is_available( string $lang ): bool {
		if ( self::DEFAULT_LANG === $lang ) {
			return true;
		}
		if ( 'he' === $lang && Settings::he_public() ) {
			return true;
		}
		return self::can_preview();
	}

	/**
	 * Whether the current user may preview closed languages.
	 */
	public static function can_preview(): bool {
		if ( ! function_exists( 'wp_get_current_user' ) ) {
			return false;
		}
		/**
		 * Capability needed to preview a language that is not public yet.
		 *
		 * @param string $capability Capability name.
		 */
		$capability = (string) apply_filters( 'shevach_language_preview_capability', 'manage_woocommerce' );
		return current_user_can( $capability );
	}

	/**
	 * Whether the current request is Hebrew.
	 */
	public static function is_he(): bool {
		return 'he' === self::current();
	}

	/**
	 * Whether a language code is the default one.
	 *
	 * @param string $lang Language code.
	 */
	public static function is_default( string $lang ): bool {
		return self::DEFAULT_LANG === $lang;
	}

	/**
	 * Language data.
	 *
	 * @param string|null $lang Language code, current when null.
	 * @return array{locale: string, dir: string, label: string, name: string, prefix: string, hreflang: string}
	 */
	public static function data( ?string $lang = null ): array {
		$lang = $lang ?? self::current();
		return self::LANGS[ $lang ] ?? self::LANGS[ self::DEFAULT_LANG ];
	}

	/**
	 * Request path relative to the site root, without slashes at the ends.
	 */
	public static function request_path(): string {
		// esc_url_raw() keeps percent-encoded (Hebrew) segments; sanitize_text_field() would strip them.
		$uri       = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path      = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home_path = (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH );
		$home_path = trim( $home_path, '/' );
		$path      = trim( rawurldecode( $path ), '/' );
		if ( '' !== $home_path && str_starts_with( $path, $home_path ) ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}
		return $path;
	}

	/**
	 * Serve the front end in the locale of the current language.
	 *
	 * @param string $locale Locale.
	 */
	public static function filter_locale( $locale ): string {
		if ( ! self::is_frontend() ) {
			return (string) $locale;
		}
		return self::data()['locale'];
	}

	/**
	 * Set the text direction even when the core language pack is missing.
	 */
	public static function apply_direction(): void {
		global $wp_locale;
		if ( self::is_frontend() && $wp_locale instanceof \WP_Locale ) {
			$wp_locale->text_direction = self::data()['dir'];
		}
	}
}
