<?php
/**
 * Helpers that bridge to the Shevach Core plugin, with safe fallbacks.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Current language code.
 */
function shevach_theme_lang(): string {
	return function_exists( 'shevach_lang' ) ? shevach_lang() : 'en';
}

/**
 * Theme menu location for the current language.
 *
 * Hebrew uses "{location}_he" when a menu is assigned there, else the English one.
 *
 * @param string $location Base location.
 */
function shevach_theme_menu_location( string $location ): string {
	if ( 'en' !== shevach_theme_lang() ) {
		$localized = $location . '_' . shevach_theme_lang();
		if ( has_nav_menu( $localized ) ) {
			return $localized;
		}
	}
	return $location;
}

/**
 * Inline SVG icon from the theme sprite.
 *
 * @param string $name  Icon id in assets/icons.svg.
 * @param int    $size  Size in px.
 * @param string $extra Extra class.
 */
function shevach_theme_icon( string $name, int $size = 24, string $extra = '' ): string {
	return sprintf(
		'<svg class="icon icon-%1$s %2$s" width="%3$d" height="%3$d" aria-hidden="true" focusable="false"><use href="#i-%1$s"></use></svg>',
		esc_attr( $name ),
		esc_attr( $extra ),
		absint( $size )
	);
}

/**
 * The lang/dir attributes for content written in another language than the page
 * (e.g. a Hebrew-only legal text on the English site), or ''.
 *
 * @param int $post_id Post ID.
 */
function shevach_theme_content_lang( int $post_id ): string {
	$lang = sanitize_key( (string) get_post_meta( $post_id, '_shevach_content_lang', true ) );
	if ( '' === $lang || shevach_theme_lang() === $lang ) {
		return '';
	}
	$rtl = in_array( $lang, array( 'he', 'ar' ), true );
	return ' lang="' . esc_attr( $lang ) . '" dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '"';
}

/**
 * One delivery area line ("רמת אשכול - Ramat Eshkol"), escaped, with the part in the other
 * language marked with lang and dir, so screen readers read each name in its own language.
 *
 * @param string $area Area line from the settings.
 */
function shevach_theme_delivery_area( string $area ): string {
	$parts = array_map( 'trim', explode( ' - ', $area, 2 ) );
	$page  = shevach_theme_lang();
	$out   = array();
	foreach ( $parts as $part ) {
		$lang  = preg_match( '/\p{Hebrew}/u', $part ) ? 'he' : 'en';
		$out[] = $lang === $page ? esc_html( $part ) : sprintf( '<span lang="%1$s" dir="%2$s">%3$s</span>', $lang, 'he' === $lang ? 'rtl' : 'ltr', esc_html( $part ) );
	}
	return implode( ' - ', $out );
}
