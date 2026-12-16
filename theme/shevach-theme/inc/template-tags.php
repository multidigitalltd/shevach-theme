<?php
/**
 * Template tags.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Print the language switcher (only languages open to the current user are listed).
 */
function shevach_theme_language_switcher(): void {
	if ( ! function_exists( 'shevach_language_switcher_items' ) ) {
		return;
	}
	$items = shevach_language_switcher_items();
	if ( count( $items ) < 2 ) {
		return;
	}
	echo '<nav class="lang-switch" aria-label="' . esc_attr__( 'Language', 'shevach-theme' ) . '"><ul role="list">';
	foreach ( $items as $item ) {
		printf(
			'<li><a href="%1$s" hreflang="%2$s" lang="%2$s"%3$s><span aria-hidden="true">%4$s</span><span class="screen-reader-text">%5$s</span></a></li>',
			esc_url( $item['url'] ),
			esc_attr( $item['hreflang'] ),
			$item['current'] ? ' aria-current="true"' : '',
			esc_html( $item['label'] ),
			esc_html( $item['name'] )
		);
	}
	echo '</ul></nav>';
}

/**
 * Print a nav menu for a base location, choosing the language twin automatically.
 *
 * @param string               $location Base location.
 * @param array<string, mixed> $args     wp_nav_menu() args.
 */
function shevach_theme_menu( string $location, array $args = array() ): void {
	$location = shevach_theme_menu_location( $location );
	if ( ! has_nav_menu( $location ) ) {
		return;
	}
	wp_nav_menu(
		array_merge(
			array(
				'theme_location' => $location,
				'container'      => false,
				'fallback_cb'    => false,
				'depth'          => 2,
			),
			$args
		)
	);
}
