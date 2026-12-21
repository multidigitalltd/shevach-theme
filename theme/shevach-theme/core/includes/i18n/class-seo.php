<?php
/**
 * SEO for the two languages: hreflang, Yoast titles/descriptions, noindex for closed languages.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

use Shevach\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * SEO integration.
 */
final class Seo {

	/**
	 * Hook SEO output.
	 */
	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'print_hreflang' ), 2 );
		add_filter( 'wp_robots', array( self::class, 'noindex_closed_language' ) );

		// Yoast SEO.
		add_filter( 'wpseo_title', array( self::class, 'filter_seo_title' ) );
		add_filter( 'wpseo_opengraph_title', array( self::class, 'filter_seo_title' ) );
		add_filter( 'wpseo_metadesc', array( self::class, 'filter_seo_desc' ) );
		add_filter( 'wpseo_opengraph_desc', array( self::class, 'filter_seo_desc' ) );
		add_filter( 'wpseo_locale', array( self::class, 'filter_seo_locale' ) );
	}

	/**
	 * Print alternate-language links when Hebrew is public.
	 */
	public static function print_hreflang(): void {
		if ( ! Settings::he_public() || is_404() || is_search() ) {
			return;
		}
		foreach ( Language::LANGS as $code => $lang ) {
			printf(
				'<link rel="alternate" hreflang="%1$s" href="%2$s" />' . "\n",
				esc_attr( $lang['hreflang'] ),
				esc_url( Links::current_url_in( $code, false ) )
			);
		}
		printf(
			'<link rel="alternate" hreflang="x-default" href="%s" />' . "\n",
			esc_url( Links::current_url_in( Language::DEFAULT_LANG, false ) )
		);
	}

	/**
	 * Keep a closed language out of search engines (relevant during preview).
	 *
	 * @param array<string, mixed> $robots Robots directives.
	 * @return array<string, mixed>
	 */
	public static function noindex_closed_language( $robots ): array {
		$robots = is_array( $robots ) ? $robots : array();
		if ( Language::is_he() && ! Settings::he_public() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/**
	 * ID of the queried singular object, if any.
	 */
	private static function queried_post_id(): int {
		return is_singular() ? (int) get_queried_object_id() : 0;
	}

	/**
	 * Filter: SEO title.
	 *
	 * @param string $title Title.
	 */
	public static function filter_seo_title( $title ): string {
		if ( ! Language::is_he() ) {
			return (string) $title;
		}
		$value = Content::post_value( self::queried_post_id(), Content::META_SEO_TITLE );
		return null !== $value ? wp_strip_all_tags( $value ) : (string) $title;
	}

	/**
	 * Filter: SEO description.
	 *
	 * @param string $desc Description.
	 */
	public static function filter_seo_desc( $desc ): string {
		if ( ! Language::is_he() ) {
			return (string) $desc;
		}
		$value = Content::post_value( self::queried_post_id(), Content::META_SEO_DESC );
		return null !== $value ? wp_strip_all_tags( $value ) : (string) $desc;
	}

	/**
	 * Filter: Open Graph locale.
	 *
	 * @param string $locale Locale.
	 */
	public static function filter_seo_locale( $locale ): string {
		return Language::is_frontend() ? Language::data()['locale'] : (string) $locale;
	}
}
