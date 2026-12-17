<?php
/**
 * Test fixture: turn the local site into a WPML-style site, the way the live store is.
 *
 * Every English post/page/product/variation and every category/tag/attribute value gets a
 * separate Hebrew copy (Hebrew text from the built-in meta, or a made-up Hebrew title),
 * linked in {prefix}icl_translations; the built-in Hebrew meta is then removed. Also builds
 * a Hebrew menu copy, a review and an order line on Hebrew copies, an English product filed
 * under a Hebrew category copy, a Hebrew-only page and the attribute name in String
 * Translation. Writes what the migration must give back to a JSON file.
 *
 * LOCAL ONLY. Usage: wp eval-file tools/migration/make-wpml-fixture.php <expected.json>
 *
 * @package Shevach
 */

// phpcs:disable -- Dev-only test script.

use Shevach\Core\I18n\Attributes;
use Shevach\Core\I18n\Content;
use Shevach\Core\I18n\Slugs;

if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() && ! str_contains( home_url(), 'localhost' ) ) {
	WP_CLI::error( 'Local sites only.' );
}
$out = $args[0] ?? '';
if ( '' === $out ) {
	WP_CLI::error( 'Usage: wp eval-file make-wpml-fixture.php <expected.json>' );
}

global $wpdb;
$p = $wpdb->prefix;
$charset = $wpdb->get_charset_collate();
$wpdb->query( "DROP TABLE IF EXISTS {$p}icl_translations, {$p}icl_strings, {$p}icl_string_translations" );
$wpdb->query( "CREATE TABLE {$p}icl_translations ( translation_id bigint(20) NOT NULL AUTO_INCREMENT, element_type varchar(60) NOT NULL DEFAULT 'post_post', element_id bigint(20) DEFAULT NULL, trid bigint(20) NOT NULL, language_code varchar(7) NOT NULL, source_language_code varchar(7) DEFAULT NULL, PRIMARY KEY (translation_id), UNIQUE KEY el_type_id (element_type, element_id), KEY trid (trid) ) {$charset}" );
$wpdb->query( "CREATE TABLE {$p}icl_strings ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, language varchar(7) NOT NULL, context varchar(160) NOT NULL, name varchar(160) NOT NULL, value longtext NOT NULL, status tinyint(4) NOT NULL, PRIMARY KEY (id) ) {$charset}" );
$wpdb->query( "CREATE TABLE {$p}icl_string_translations ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, string_id bigint(20) unsigned NOT NULL, language varchar(10) NOT NULL, status tinyint(4) NOT NULL, value longtext, PRIMARY KEY (id) ) {$charset}" );

$trid = 0;
$pair = static function ( string $type, int $en, int $he ) use ( &$trid, $wpdb, $p ): void {
	++$trid;
	$wpdb->insert( "{$p}icl_translations", array( 'element_type' => $type, 'element_id' => $en, 'trid' => $trid, 'language_code' => 'en', 'source_language_code' => null ) );
	$wpdb->insert( "{$p}icl_translations", array( 'element_type' => $type, 'element_id' => $he, 'trid' => $trid, 'language_code' => 'he', 'source_language_code' => 'en' ) );
};

$post_keys = array( Content::META_TITLE, Content::META_CONTENT, Content::META_EXCERPT, Slugs::POST_META, Content::META_SEO_TITLE, Content::META_SEO_DESC );
$term_keys = array( Content::TERM_NAME, Content::TERM_DESC, Slugs::TERM_META );
$expected  = array( 'posts' => array(), 'terms' => array(), 'copies' => array(), 'term_copies' => array() );

// ---- Terms (first: product copies are filed under English terms, like on live).
$term_map = array();
foreach ( Content::taxonomies() as $taxonomy ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		continue;
	}
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT t.term_id, t.name, t.slug, tt.term_taxonomy_id, tt.description, tt.parent FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s", $taxonomy ) );
	foreach ( $rows as $row ) {
		$meta = array();
		foreach ( $term_keys as $key ) {
			$meta[ $key ] = (string) get_term_meta( $row->term_id, $key, true );
		}
		$wpdb->insert( $wpdb->terms, array( 'name' => '' !== $meta[ Content::TERM_NAME ] ? $meta[ Content::TERM_NAME ] : $row->name, 'slug' => '' !== $meta[ Slugs::TERM_META ] ? $meta[ Slugs::TERM_META ] : $row->slug, 'term_group' => 0 ) );
		$he_id = (int) $wpdb->insert_id;
		$wpdb->insert( $wpdb->term_taxonomy, array( 'term_id' => $he_id, 'taxonomy' => $taxonomy, 'description' => '' !== $meta[ Content::TERM_DESC ] ? $meta[ Content::TERM_DESC ] : $row->description, 'parent' => 0, 'count' => 0 ) );
		$he_tt = (int) $wpdb->insert_id;
		foreach ( get_term_meta( $row->term_id ) as $key => $values ) {
			if ( ! str_starts_with( $key, '_shevach_' ) ) {
				foreach ( $values as $value ) {
					add_term_meta( $he_id, $key, maybe_unserialize( $value ) );
				}
			}
		}
		$term_map[ (int) $row->term_id ] = array( $he_id, (int) $row->parent, $taxonomy );
		$pair( 'tax_' . $taxonomy, (int) $row->term_taxonomy_id, $he_tt );
		$expected['terms'][ $row->term_id ] = $meta;
		$expected['term_copies'][]          = $he_id;
		foreach ( $term_keys as $key ) {
			delete_term_meta( $row->term_id, $key );
		}
	}
}
foreach ( $term_map as $en_id => [ $he_id, $parent, $taxonomy ] ) {
	if ( $parent && isset( $term_map[ $parent ] ) ) {
		$wpdb->update( $wpdb->term_taxonomy, array( 'parent' => $term_map[ $parent ][0] ), array( 'term_id' => $he_id, 'taxonomy' => $taxonomy ) );
	}
}

// ---- Posts, pages, products, then variations under the product copies.
$post_map = array();
$copy_post = static function ( WP_Post $en, array $over ) use ( $wpdb ): int {
	$row = $en->to_array();
	unset( $row['ID'], $row['ancestors'], $row['page_template'], $row['post_category'], $row['tags_input'], $row['filter'] );
	$row          = array_merge( $row, $over );
	$row['guid']  = home_url( '/?p=he-' . wp_generate_password( 8, false ) );
	$wpdb->insert( $wpdb->posts, $row );
	$he_id = (int) $wpdb->insert_id;
	foreach ( get_post_meta( $en->ID ) as $key => $values ) {
		if ( str_starts_with( $key, '_shevach_' ) || '_edit_lock' === $key ) {
			continue;
		}
		foreach ( $values as $value ) {
			add_post_meta( $he_id, $key, wp_slash( maybe_unserialize( $value ) ) );
		}
	}
	return $he_id;
};
$n = 0;
foreach ( array( 'post', 'page', 'product' ) as $type ) {
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','private','pending','future') ORDER BY ID", $type ) );
	foreach ( $ids as $id ) {
		$en   = get_post( (int) $id );
		$meta = array();
		foreach ( $post_keys as $key ) {
			$meta[ $key ] = (string) get_post_meta( $en->ID, $key, true );
		}
		// Products have little Hebrew text locally: make some up, as on live.
		if ( 'product' === $type && '' === $meta[ Content::META_TITLE ] ) {
			$meta[ Content::META_TITLE ] = 'מוצר ' . $en->post_title;
			if ( 0 === ( ++$n % 50 ) ) {
				$meta[ Slugs::POST_META ] = Slugs::normalize( 'מוצר-' . $en->ID ); // Some products have their own Hebrew slug.
			}
		}
		$he_id = $copy_post(
			$en,
			array(
				'post_title'   => '' !== $meta[ Content::META_TITLE ] ? $meta[ Content::META_TITLE ] : $en->post_title,
				'post_content' => '' !== $meta[ Content::META_CONTENT ] ? $meta[ Content::META_CONTENT ] : $en->post_content,
				'post_excerpt' => '' !== $meta[ Content::META_EXCERPT ] ? $meta[ Content::META_EXCERPT ] : $en->post_excerpt,
				'post_name'    => '' !== $meta[ Slugs::POST_META ] ? $meta[ Slugs::POST_META ] : $en->post_name,
			)
		);
		if ( '' !== $meta[ Content::META_SEO_TITLE ] ) {
			update_post_meta( $he_id, '_yoast_wpseo_title', $meta[ Content::META_SEO_TITLE ] );
		}
		if ( '' !== $meta[ Content::META_SEO_DESC ] ) {
			update_post_meta( $he_id, '_yoast_wpseo_metadesc', $meta[ Content::META_SEO_DESC ] );
		}
		// Product copies are filed under the English categories (as 1,053 of 1,056 are on live).
		foreach ( get_object_taxonomies( $en->post_type ) as $taxonomy ) {
			$terms = wp_get_object_terms( $en->ID, $taxonomy, array( 'fields' => 'ids' ) );
			if ( $terms && ! is_wp_error( $terms ) ) {
				wp_set_object_terms( $he_id, $terms, $taxonomy );
			}
		}
		$post_map[ $en->ID ]              = $he_id;
		$expected['posts'][ $en->ID ]     = $meta;
		$expected['copies'][]             = $he_id;
		$pair( 'post_' . $type, $en->ID, $he_id );
		foreach ( $post_keys as $key ) {
			delete_post_meta( $en->ID, $key );
		}
	}
}
foreach ( $post_map as $en_id => $he_id ) {
	$parent = (int) get_post_field( 'post_parent', $en_id );
	if ( $parent && isset( $post_map[ $parent ] ) ) {
		$wpdb->update( $wpdb->posts, array( 'post_parent' => $post_map[ $parent ] ), array( 'ID' => $he_id ) );
	}
}
$variations = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product_variation' AND post_status IN ('publish','private') ORDER BY ID" );
foreach ( $variations as $id ) {
	$en = get_post( (int) $id );
	if ( ! isset( $post_map[ $en->post_parent ] ) ) {
		continue;
	}
	$he_id                 = $copy_post( $en, array( 'post_parent' => $post_map[ $en->post_parent ] ) );
	$post_map[ $en->ID ]   = $he_id;
	$expected['copies'][]  = $he_id;
	$pair( 'post_product_variation', $en->ID, $he_id );
}

// ---- Special cases.
// 1. A Hebrew-only page.
$only = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'עמוד בעברית בלבד', 'post_name' => 'hebrew-only-fixture' ) );
++$trid;
$wpdb->insert( "{$p}icl_translations", array( 'element_type' => 'post_page', 'element_id' => $only, 'trid' => $trid, 'language_code' => 'he' ) );
$expected['hebrew_only'] = $only;

// 2. A review on a Hebrew product copy.
$products   = array_keys( array_filter( $expected['posts'], static fn( $m, $id ) => 'product' === get_post_type( $id ), ARRAY_FILTER_USE_BOTH ) );
$review_on  = (int) $products[3];
$comment_id = wp_insert_comment( array( 'comment_post_ID' => $post_map[ $review_on ], 'comment_author' => 'Fixture', 'comment_content' => 'Fixture review', 'comment_type' => 'review', 'comment_approved' => 1 ) );
$expected['review'] = array( 'comment' => $comment_id, 'product' => $review_on );

// 3. An English product filed under a Hebrew category copy only.
$cats     = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'ids', 'include' => array_keys( $term_map ) ) );
$filed    = (int) $products[5];
$own      = wp_get_object_terms( $filed, 'product_cat', array( 'fields' => 'ids' ) );
$other    = (int) current( array_diff( $cats, $own ) );
wp_set_object_terms( $filed, array( $term_map[ $other ][0] ), 'product_cat', true );
$expected['filed'] = array( 'product' => $filed, 'term' => $other );

// 4. An order line that names a Hebrew product copy.
$order = wc_create_order();
$order->add_product( wc_get_product( $products[7] ), 1 );
$order->set_status( 'completed' );
$order->save();
foreach ( $order->get_items() as $item_id => $item ) {
	wc_update_order_item_meta( $item_id, '_product_id', $post_map[ $products[7] ] );
}
$expected['order'] = array( 'order' => $order->get_id(), 'product' => (int) $products[7] );

// 5. Menus: the Hebrew menu becomes a WPML copy of the English one; its items link to copies.
$locations = get_theme_mod( 'nav_menu_locations', array() );
if ( ! empty( $locations['top'] ) && ! empty( $locations['top_he'] ) ) {
	$en_tt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = 'nav_menu'", $locations['top'] ) );
	$he_tt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = 'nav_menu'", $locations['top_he'] ) );
	$pair( 'tax_nav_menu', $en_tt, $he_tt );
	$relinked = array();
	foreach ( wp_get_nav_menu_items( $locations['top_he'] ) as $item ) {
		if ( 'post_type' === $item->type && isset( $post_map[ (int) $item->object_id ] ) ) {
			update_post_meta( $item->ID, '_menu_item_object_id', (string) $post_map[ (int) $item->object_id ] );
			$relinked[ $item->ID ] = (int) $item->object_id;
		}
	}
	$expected['menu'] = array( 'location' => 'top_he', 'menu' => (int) $locations['top_he'], 'items' => $relinked );
	unset( $locations['top_he'] );
	set_theme_mod( 'nav_menu_locations', $locations );
}

// 6. The attribute name in String Translation.
foreach ( wc_get_attribute_taxonomies() as $attribute ) {
	$wpdb->insert( "{$p}icl_strings", array( 'language' => 'en', 'context' => 'WordPress', 'name' => 'taxonomy singular name: ' . $attribute->attribute_label, 'value' => $attribute->attribute_label, 'status' => 1 ) );
	$wpdb->insert( "{$p}icl_string_translations", array( 'string_id' => $wpdb->insert_id, 'language' => 'he', 'status' => 10, 'value' => 'גדלים' ) );
	$expected['labels'][ $attribute->attribute_name ] = 'גדלים';
}
delete_option( Attributes::OPTION );

wp_cache_flush();
file_put_contents( $out, wp_json_encode( $expected, JSON_UNESCAPED_UNICODE ) );
WP_CLI::success( sprintf( 'WPML fixture: %d post copies, %d term copies, %d pairs.', count( $expected['copies'] ), count( $expected['term_copies'] ), $trid ) );
