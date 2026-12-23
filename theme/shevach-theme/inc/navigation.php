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

	// The store's own "Categories menu" (Appearance > Menus), as on the old site; without one,
	// every category with products.
	$tree = shevach_theme_menu_tree();
	if ( null !== $tree ) {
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
 * Category tree from the menu in the "Categories menu" location (two levels, in the menu's
 * order), or null when no menu is there.
 *
 * A category item takes its icon and picture from the category. On the Hebrew site without
 * its own menu, category items show the Hebrew category name ("Shop All ..." items say so
 * in Hebrew).
 *
 * @return array<int, array<string, mixed>>|null
 */
function shevach_theme_menu_tree(): ?array {
	$location  = shevach_theme_menu_location( 'categories' );
	$locations = get_nav_menu_locations();
	if ( empty( $locations[ $location ] ) || ! wp_get_nav_menu_object( (int) $locations[ $location ] ) ) {
		return null;
	}
	$items = wp_get_nav_menu_items( (int) $locations[ $location ], array( 'update_post_term_cache' => false ) );
	if ( ! $items ) {
		return null;
	}
	$borrowed = 'en' !== shevach_theme_lang() && 'categories' === $location;

	$nodes  = array();
	$parent = array();
	foreach ( $items as $item ) {
		$node = array(
			'id'    => (int) $item->ID,
			'name'  => html_entity_decode( wp_strip_all_tags( (string) $item->title ), ENT_QUOTES, 'UTF-8' ),
			'url'   => (string) $item->url,
			'icon'  => 0,
			'thumb' => 0,
		);
		if ( 'taxonomy' === $item->type && 'product_cat' === $item->object ) {
			$term = get_term( (int) $item->object_id, 'product_cat' );
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$url           = get_term_link( $term );
			$node['url']   = is_wp_error( $url ) ? $node['url'] : $url;
			$node['icon']  = (int) get_term_meta( $term->term_id, '_shevach_rail_icon', true );
			$node['thumb'] = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
			if ( $borrowed ) {
				$name         = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
				$node['name'] = preg_match( '/^\s*shop\s+all\b/i', $node['name'] )
					/* translators: %s: category name. */
					? sprintf( __( 'Shop All %s', 'shevach-theme' ), $name )
					: $name;
			}
		} elseif ( 'post_type' === $item->type ) {
			$url         = get_permalink( (int) $item->object_id );
			$node['url'] = $url ? $url : $node['url'];
		}
		if ( '' === $node['url'] || '' === $node['name'] ) {
			continue;
		}
		$nodes[ $node['id'] ]  = $node;
		$parent[ $node['id'] ] = (int) $item->menu_item_parent;
	}

	// Deeper levels go under their top-level item.
	$top  = static function ( int $id ) use ( $parent, $nodes ): int {
		$seen = array();
		while ( ! empty( $parent[ $id ] ) && isset( $nodes[ $parent[ $id ] ] ) && ! isset( $seen[ $id ] ) ) {
			$seen[ $id ] = true;
			$id          = $parent[ $id ];
		}
		return $id;
	};
	$tree = array();
	foreach ( $nodes as $id => $node ) {
		if ( $top( $id ) === $id ) {
			$tree[ $id ] = $node + array( 'children' => array() );
		}
	}
	foreach ( $nodes as $id => $node ) {
		$root = $top( $id );
		if ( $root !== $id && isset( $tree[ $root ] ) ) {
			unset( $node['icon'] );
			$tree[ $root ]['children'][] = $node;
		}
	}
	// As on the old site: a group opens with "Shop All ..." (its own category), unless the
	// menu already has a link to it there.
	foreach ( $tree as $id => $item ) {
		if ( ! $item['children'] || '' === $item['url'] || in_array( $item['url'], array_column( $item['children'], 'url' ), true ) ) {
			continue;
		}
		array_unshift(
			$tree[ $id ]['children'],
			array(
				'id'    => 0,
				/* translators: %s: category name. */
				'name'  => sprintf( __( 'Shop All %s', 'shevach-theme' ), $item['name'] ),
				'url'   => $item['url'],
				'thumb' => $item['thumb'],
			)
		);
	}
	return $tree ? array_values( $tree ) : null;
}

/**
 * The old site's "All Categories" menu: top-level category slug => its items (category slugs;
 * "*" is the "Shop All ..." link to the top-level category itself).
 *
 * @return array<string, string[]>
 */
function shevach_theme_old_categories_menu(): array {
	return array(
		'fruit'                => array( '*', 'fresh-fruit-fruit', 'fresh-fruit', 'dried-fruit', 'frozen-fruit', 'fruit-platters' ),
		'vegetables'           => array( '*', 'fresh-vegetables', 'cut-vegetables', 'frozen-vegetables', 'vegetable-platters' ),
		'shabbos'              => array( '*', 'challahs-breads', 'shabbos-dips', 'magazines' ),
		'platters'             => array( '*', 'fruit-platters', 'vegetable-platters' ),
		'baking-pantry-basics' => array( '*', 'sauces-spices', 'canned-food', 'cereals-snacks', 'baking', 'oils-cooking-sprays', 'cooking-ingredients', 'grains-breads', 'cold-drinks', 'fresh-fruits-and-nuts', 'household-plasticware' ),
		'dairy-eggs'           => array(),
		'deli-meat'            => array(),
		'acai-sushi-salads'    => array(),
		'freezer'              => array(),
	);
}

/**
 * Build the old site's categories menu as a WordPress menu ("Shevach categories (EN)",
 * editable in Appearance > Menus). Categories that no longer exist are left out.
 *
 * @return int Menu ID, or 0.
 */
function shevach_theme_build_categories_menu(): int {
	$name = 'Shevach categories (EN)';
	$menu = wp_get_nav_menu_object( $name );
	if ( $menu ) {
		return (int) $menu->term_id;
	}
	$id = wp_create_nav_menu( $name );
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	$add = static function ( WP_Term $term, int $under, string $title = '' ) use ( $id ): int {
		$item = wp_update_nav_menu_item(
			$id,
			0,
			array(
				'menu-item-object-id' => (int) $term->term_id,
				'menu-item-object'    => 'product_cat',
				'menu-item-type'      => 'taxonomy',
				'menu-item-parent-id' => $under,
				'menu-item-title'     => $title,
				'menu-item-status'    => 'publish',
			)
		);
		return is_wp_error( $item ) ? 0 : (int) $item;
	};
	foreach ( shevach_theme_old_categories_menu() as $slug => $children ) {
		$top = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $top instanceof WP_Term ) {
			continue;
		}
		$top_item = $add( $top, 0 );
		if ( ! $top_item ) {
			continue;
		}
		foreach ( $children as $child ) {
			if ( '*' === $child ) {
				// The English menu's own words (the Hebrew site shows its own, see shevach_theme_menu_tree()).
				$add( $top, $top_item, 'Shop All ' . html_entity_decode( $top->name, ENT_QUOTES, 'UTF-8' ) );
				continue;
			}
			$term = get_term_by( 'slug', $child, 'product_cat' );
			if ( $term instanceof WP_Term ) {
				$add( $term, $top_item );
			}
		}
	}
	return (int) $id;
}

/**
 * Once: when the "Categories menu" location is empty, put the old site's categories menu
 * there (built if needed), so the rail and the categories menu keep its order and grouping.
 * A menu chosen there by hand is kept.
 */
function shevach_theme_adopt_categories_menu(): void {
	if ( get_option( 'shevach_theme_categories_menu_built' ) ) {
		return;
	}
	$cli = defined( 'WP_CLI' ) && WP_CLI;
	if ( ! $cli && ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	update_option( 'shevach_theme_categories_menu_built', time(), false );
	$locations = get_nav_menu_locations();
	if ( ! empty( $locations['categories'] ) && wp_get_nav_menu_object( (int) $locations['categories'] ) ) {
		return;
	}
	$menu = shevach_theme_build_categories_menu();
	if ( $menu ) {
		$locations['categories'] = $menu;
		set_theme_mod( 'nav_menu_locations', $locations );
		shevach_theme_flush_category_tree();
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
	}
}
add_action( 'after_switch_theme', 'shevach_theme_adopt_categories_menu', 30 );
add_action( 'admin_init', 'shevach_theme_adopt_categories_menu' );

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
// Menus: editing the categories menu or changing which menu is in its location.
foreach ( array( 'wp_update_nav_menu', 'wp_delete_nav_menu', 'wp_update_nav_menu_item', 'customize_save_after', 'update_option_theme_mods_' . get_option( 'stylesheet' ) ) as $shevach_hook ) {
	add_action( $shevach_hook, 'shevach_theme_flush_category_tree' );
}
add_action(
	'before_delete_post',
	static function ( $post_id ) {
		if ( 'nav_menu_item' === get_post_type( $post_id ) ) {
			shevach_theme_flush_category_tree();
		}
	}
);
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
