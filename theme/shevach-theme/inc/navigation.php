<?php
/**
 * Category navigation data (rail, off-canvas menu), cached per language.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product category tree (two levels) for the current language.
 *
 * Cached in a transient per language; flushed whenever a category or its meta changes.
 *
 * @return array<int, array{id: int, name: string, url: string, icon: int, thumb: int, children: array<int, array{id: int, name: string, url: string, thumb: int}>}>
 */
function shevach_theme_category_tree(): array {
	if ( ! taxonomy_exists( 'product_cat' ) ) {
		return array();
	}
	$key     = 'shevach_cat_tree_' . shevach_theme_lang();
	$version = md5( home_url( '/' ) . SHEVACH_THEME_VERSION );
	$cache   = get_transient( $key );
	if ( is_array( $cache ) && ( $cache['v'] ?? '' ) === $version ) {
		return shevach_theme_prime_tree_images( $cache['tree'] );
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => true,
			'menu_order' => 'ASC',
			'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}

	$by_parent = array();
	foreach ( $terms as $term ) {
		$by_parent[ (int) $term->parent ][] = $term;
	}
	$node = static function ( WP_Term $term ): array {
		$url = get_term_link( $term );
		return array(
			'id'    => (int) $term->term_id,
			'name'  => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'url'   => is_wp_error( $url ) ? '' : $url,
			'icon'  => (int) get_term_meta( $term->term_id, '_shevach_rail_icon', true ),
			'thumb' => (int) get_term_meta( $term->term_id, 'thumbnail_id', true ),
		);
	};

	$tree = array();
	foreach ( $by_parent[0] ?? array() as $top ) {
		$item             = $node( $top );
		$item['children'] = array_map( $node, $by_parent[ (int) $top->term_id ] ?? array() );
		$tree[]           = $item;
	}

	set_transient(
		$key,
		array(
			'v'    => $version,
			'tree' => $tree,
		),
		DAY_IN_SECONDS
	);
	return shevach_theme_prime_tree_images( $tree );
}

/**
 * Load all icons and thumbnails of the category tree at once (rail + off-canvas menu).
 *
 * @param array<int, array<string, mixed>> $tree Category tree.
 * @return array<int, array<string, mixed>> The same tree.
 */
function shevach_theme_prime_tree_images( array $tree ): array {
	static $done = array();
	$key         = shevach_theme_lang();
	if ( empty( $done[ $key ] ) ) {
		$done[ $key ] = true;
		$ids          = array();
		foreach ( $tree as $item ) {
			$ids[] = $item['icon'] ?? 0;
			$ids[] = $item['thumb'] ?? 0;
			foreach ( $item['children'] ?? array() as $child ) {
				$ids[] = $child['thumb'] ?? 0;
			}
		}
		shevach_theme_prime_images( $ids );
	}
	return $tree;
}

/**
 * Top-level categories that have a rail icon.
 *
 * @return array<int, array<string, mixed>>
 */
function shevach_theme_rail_items(): array {
	return array_values(
		array_filter(
			shevach_theme_category_tree(),
			static function ( $item ) {
				return $item['icon'] > 0;
			}
		)
	);
}

/**
 * Flush the cached category trees.
 */
function shevach_theme_flush_category_tree(): void {
	foreach ( array( 'en', 'he' ) as $lang ) {
		delete_transient( 'shevach_cat_tree_' . $lang );
	}
}
foreach ( array( 'created_product_cat', 'edited_product_cat', 'delete_product_cat' ) as $shevach_hook ) {
	add_action( $shevach_hook, 'shevach_theme_flush_category_tree' );
}
foreach ( array( 'added_term_meta', 'updated_term_meta', 'deleted_term_meta' ) as $shevach_hook ) {
	add_action( $shevach_hook, 'shevach_theme_flush_category_tree' );
}
// Empty categories are hidden, so adding, publishing, trashing or deleting products can
// change the tree too.
foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_trash_product', 'woocommerce_delete_product', 'untrashed_post' ) as $shevach_hook ) {
	add_action( $shevach_hook, 'shevach_theme_flush_category_tree' );
}
// Category counts are recalculated after any of the above (and on status changes).
add_action(
	'edited_term_taxonomy',
	static function ( $term_id, $taxonomy = '' ) {
		if ( 'product_cat' === $taxonomy ) {
			shevach_theme_flush_category_tree();
		}
	},
	10,
	2
);
