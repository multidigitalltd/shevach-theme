<?php
/**
 * Seed the LOCAL dev site from the public Store API dump (never run on staging/live).
 *
 * Usage: wp eval-file tools/seed/seed.php DATA_DIR --allow-root
 *
 * @package Shevach\Tools
 */

// phpcs:disable -- Dev-only CLI script.

if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() ) {
	exit( "Local environment only.\n" );
}

$data = rtrim( $args[0] ?? '', '/' );
$load = static fn( string $f ) => json_decode( file_get_contents( "$data/$f" ), true );
$map  = json_decode( file_get_contents( __DIR__ . '/he-map.json' ), true );
$heb  = static fn( string $s ): bool => (bool) preg_match( '/[\x{0590}-\x{05FF}]/u', $s );

require_once ABSPATH . 'wp-admin/includes/image.php';
wp_defer_term_counting( true );

// --- Site settings -------------------------------------------------------
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'woocommerce_currency', 'ILS' );
update_option( 'woocommerce_currency_pos', 'right_space' );
update_option( 'woocommerce_price_num_decimals', 0 );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'blogname', 'Shevach' );

// --- Pages -----------------------------------------------------------------
$he_pages = array();
foreach ( $load( 'pages_he.json' ) as $p ) {
	$he_pages[ rawurldecode( $p['slug'] ) ] = html_entity_decode( $p['title']['rendered'] );
}
$page_ids = array();
foreach ( $load( 'pages_en.json' ) as $p ) {
	$slug   = $p['slug'];
	$exists = get_page_by_path( $slug );
	$id     = $exists ? $exists->ID : wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_name'   => $slug,
			'post_title'  => html_entity_decode( $p['title']['rendered'] ),
		)
	);
	$page_ids[ $slug ] = $id;
	$he_slug           = $map['page'][ $slug ] ?? '';
	if ( $he_slug ) {
		update_post_meta( $id, '_shevach_he_slug', sanitize_title( $he_slug ) );
		$title = $he_pages[ $he_slug ] ?? '';
		if ( $title && $heb( $title ) ) {
			update_post_meta( $id, '_shevach_he_title', $title );
		}
	}
}
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $page_ids['home-vegetables-2'] ?? 0 );
// As on the live site: "Blog" is the posts page (empty: the site has no posts).
update_option( 'page_for_posts', $page_ids['ideas-for-breakfest'] ?? 0 );
update_option( 'woocommerce_shop_page_id', $page_ids['shop'] ?? 0 );
update_option( 'woocommerce_cart_page_id', $page_ids['cart-2'] ?? 0 );
update_option( 'woocommerce_checkout_page_id', $page_ids['checkout'] ?? 0 );
update_option( 'woocommerce_myaccount_page_id', $page_ids['my-account'] ?? 0 );
WP_CLI::log( 'pages: ' . count( $page_ids ) );

// --- Categories --------------------------------------------------------------
$he_cats = array();
foreach ( $load( 'product_cat_he.json' ) as $c ) {
	$he_cats[ rawurldecode( $c['slug'] ) ] = html_entity_decode( $c['name'] );
}
$cats    = $load( 'product_cat_en.json' );
$by_id   = array_column( $cats, null, 'id' );
$term_of = array();
$ensure  = function ( array $c ) use ( &$ensure, &$term_of, $by_id, $map, $he_cats, $heb ) {
	if ( isset( $term_of[ $c['id'] ] ) ) {
		return $term_of[ $c['id'] ];
	}
	$parent = $c['parent'] && isset( $by_id[ $c['parent'] ] ) ? $ensure( $by_id[ $c['parent'] ] ) : 0;
	$found  = get_term_by( 'slug', $c['slug'], 'product_cat' );
	$tid    = $found ? $found->term_id : wp_insert_term( html_entity_decode( $c['name'] ), 'product_cat', array( 'slug' => $c['slug'], 'parent' => $parent ) )['term_id'];
	$he     = $map['product_cat'][ $c['slug'] ] ?? '';
	if ( $he ) {
		update_term_meta( $tid, '_shevach_he_slug', sanitize_title( $he ) );
		if ( isset( $he_cats[ $he ] ) && $heb( $he_cats[ $he ] ) ) {
			update_term_meta( $tid, '_shevach_he_name', $he_cats[ $he ] );
		}
	}
	return $term_of[ $c['id'] ] = $tid;
};
foreach ( $cats as $c ) {
	$ensure( $c );
}
WP_CLI::log( 'categories: ' . count( $term_of ) );

// --- Attribute -------------------------------------------------------------
if ( ! taxonomy_exists( 'pa_sizes' ) ) {
	wc_create_attribute( array( 'name' => 'Sizes', 'slug' => 'sizes', 'type' => 'select' ) );
	register_taxonomy( 'pa_sizes', array( 'product' ) );
}

// --- Products --------------------------------------------------------------
$he_by_img = array();
foreach ( $load( 'store_products_he.json' ) as $p ) {
	if ( $p['images'] ) {
		$he_by_img[ $p['images'][0]['id'] ] = $p;
	}
}
$img_dir  = "$data/images";
$attach   = function ( array $img, int $parent ) use ( $img_dir ): int {
	$files = glob( "$img_dir/{$img['id']}.*" );
	if ( ! $files ) {
		return 0;
	}
	$found = get_posts( array( 'post_type' => 'attachment', 'meta_key' => '_seed_src', 'meta_value' => $img['id'], 'fields' => 'ids', 'numberposts' => 1 ) );
	if ( $found ) {
		return $found[0];
	}
	$upload = wp_upload_bits( sanitize_file_name( $img['id'] . '-' . sanitize_title( $img['name'] ) ) . '.' . pathinfo( $files[0], PATHINFO_EXTENSION ), null, file_get_contents( $files[0] ) );
	if ( ! empty( $upload['error'] ) ) {
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => wp_check_filetype( $upload['file'] )['type'],
			'post_title'     => html_entity_decode( $img['name'] ),
			'post_status'    => 'inherit',
		),
		$upload['file'],
		$parent
	);
	update_post_meta( $id, '_wp_attachment_image_alt', html_entity_decode( $img['alt'] ?: $img['name'] ) );
	update_post_meta( $id, '_seed_src', $img['id'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	return $id;
};

$cat_ids_by_slug = array();
foreach ( $cats as $c ) {
	$cat_ids_by_slug[ $c['slug'] ] = $term_of[ $c['id'] ];
}

$count = 0;
foreach ( $load( 'store_products_en.json' ) as $p ) {
	if ( get_page_by_path( $p['slug'], OBJECT, 'product' ) ) {
		continue;
	}
	$is_var  = 'variable' === $p['type'];
	$product = $is_var ? new WC_Product_Variable() : new WC_Product_Simple();
	$product->set_name( html_entity_decode( $p['name'] ) );
	$product->set_slug( $p['slug'] );
	$product->set_status( 'publish' );
	$product->set_description( $p['description'] );
	$product->set_short_description( $p['short_description'] );
	$product->set_stock_status( $p['is_in_stock'] ? 'instock' : 'outofstock' );
	$product->set_category_ids( array_values( array_filter( array_map( static fn( $c ) => $cat_ids_by_slug[ $c['slug'] ] ?? 0, $p['categories'] ) ) ) );
	$price = (string) ( (int) $p['prices']['regular_price'] / 100 );
	if ( ! $is_var ) {
		$product->set_regular_price( $price );
	}
	$pid = $product->save();

	$gallery = array();
	foreach ( $p['images'] as $i => $img ) {
		$aid = $attach( $img, $pid );
		if ( $aid && 0 === $i ) {
			$product->set_image_id( $aid );
		} elseif ( $aid ) {
			$gallery[] = $aid;
		}
	}
	$product->set_gallery_image_ids( $gallery );

	if ( $is_var ) {
		$slugs = array();
		foreach ( $p['attributes'][0]['terms'] ?? array() as $t ) {
			if ( ! term_exists( $t['slug'], 'pa_sizes' ) ) {
				wp_insert_term( $t['name'], 'pa_sizes', array( 'slug' => $t['slug'] ) );
			}
			$slugs[] = $t['slug'];
		}
		$attr = new WC_Product_Attribute();
		$attr->set_id( wc_attribute_taxonomy_id_by_name( 'pa_sizes' ) );
		$attr->set_name( 'pa_sizes' );
		$attr->set_options( array_map( static fn( $s ) => get_term_by( 'slug', $s, 'pa_sizes' )->term_id, $slugs ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$product->set_attributes( array( $attr ) );
		$product->save();
		$range = $p['prices']['price_range'] ?? null;
		foreach ( $p['variations'] as $n => $v ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $pid );
			$variation->set_attributes( array( 'pa_sizes' => $v['attributes'][0]['value'] ) );
			$amount = $range ? ( 0 === $n ? $range['min_amount'] : $range['max_amount'] ) : $p['prices']['regular_price'];
			$variation->set_regular_price( (string) ( (int) $amount / 100 ) );
			$variation->set_stock_status( 'instock' );
			$variation->save();
		}
		WC_Product_Variable::sync( $pid );
	}
	$product->save();

	$he = $p['images'] ? ( $he_by_img[ $p['images'][0]['id'] ] ?? null ) : null;
	if ( $he && $heb( $he['name'] ) ) {
		update_post_meta( $pid, '_shevach_he_title', html_entity_decode( $he['name'] ) );
		if ( $he['slug'] !== $p['slug'] ) {
			update_post_meta( $pid, '_shevach_he_slug', $he['slug'] );
		}
	}
	if ( 0 === ++$count % 50 ) {
		WP_CLI::log( "products: $count" );
	}
}
wp_defer_term_counting( false );
flush_rewrite_rules();
WP_CLI::success( "Seeded $count products." );
