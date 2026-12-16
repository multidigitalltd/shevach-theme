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
