<?php
/**
 * Hebrew names for the product categories (1.9.13).
 *
 * On the live site the Hebrew names stayed on the old WPML Hebrew categories, so the Hebrew
 * site showed "Fruit" instead of "פירות" (menu, rail, category pages, breadcrumbs). Once, the
 * English categories get the old site's Hebrew names in the Hebrew name field (Products ›
 * Categories › Hebrew name). A Hebrew name already filled in is kept.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * The English category with this slug. WPML let a Hebrew category share its English twin's
 * slug ("vegetables", "cold-drinks"), so the one whose name has no Hebrew letters is taken.
 *
 * @param string $slug English slug.
 */
function shevach_theme_english_category( string $slug ): ?WP_Term {
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'slug'       => $slug,
			'hide_empty' => false,
		)
	);
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		if ( $term instanceof WP_Term && ! preg_match( '/\p{Hebrew}/u', $term->name ) ) {
			return $term;
		}
	}
	return null;
}

/**
 * Fill the empty Hebrew names. Returns how many were filled.
 */
function shevach_theme_fill_category_names(): int {
	$names  = require SHEVACH_THEME_DIR . '/import/category-names-he.php';
	$key    = class_exists( '\\Shevach\\Core\\I18n\\Content' ) ? \Shevach\Core\I18n\Content::TERM_NAME : '_shevach_he_name';
	$filled = 0;
	foreach ( $names as $slug => $name ) {
		$term = shevach_theme_english_category( (string) $slug );
		if ( ! $term || '' !== trim( (string) get_term_meta( $term->term_id, $key, true ) ) ) {
			continue;
		}
		update_term_meta( $term->term_id, $key, $name );
		++$filled;
	}
	if ( $filled ) {
		shevach_theme_flush_category_tree();
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
	}
	return $filled;
}

/**
 * Run it once, for someone who manages the site (or WP-CLI).
 */
function shevach_theme_adopt_category_names(): void {
	if ( get_option( 'shevach_theme_category_names_he' ) ) {
		return;
	}
	$cli = defined( 'WP_CLI' ) && WP_CLI;
	if ( ! $cli && ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	update_option( 'shevach_theme_category_names_he', time(), false );
	shevach_theme_fill_category_names();
}
add_action( 'after_switch_theme', 'shevach_theme_adopt_category_names', 30 );
add_action( 'admin_init', 'shevach_theme_adopt_category_names' );
