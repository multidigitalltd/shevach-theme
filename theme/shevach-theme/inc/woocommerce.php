<?php
/**
 * WooCommerce integration: our own styles replace WooCommerce's general CSS.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

// WooCommerce's layout/general CSS is replaced by the theme bundles; keep only what we restyle.
add_filter(
	'woocommerce_enqueue_styles',
	static function ( $styles ) {
		unset( $styles['woocommerce-layout'], $styles['woocommerce-smallscreen'], $styles['woocommerce-general'] );
		return $styles;
	}
);

/*
 * WooCommerce's jQuery scripts (add-to-cart, blockUI, cookie, woocommerce.js) are only
 * needed on store pages. Elsewhere they would pull render-blocking jQuery into <head>.
 * The theme's product cards add to cart with a plain link (no JS required).
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) {
			return;
		}
		foreach ( array( 'woocommerce', 'wc-add-to-cart', 'jquery-blockui', 'js-cookie', 'wc-cart-fragments' ) as $handle ) {
			wp_dequeue_script( $handle );
		}
	},
	99
);

// Prices like the live site: "50 ₪" and "14.90 ₪".
add_filter( 'woocommerce_price_trim_zeros', '__return_true' );

// No sidebars in this design.
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );

// Main content wrappers.
remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
add_action(
	'woocommerce_before_main_content',
	static function () {
		echo '<div class="container">';
	},
	10
);
add_action(
	'woocommerce_after_main_content',
	static function () {
		echo '</div>';
	},
	10
);

/**
 * IDs of visible products in a category, in catalog order. Cached for an hour and
 * flushed when products change.
 *
 * @param int $term_id Product category.
 * @param int $limit   Max products.
 * @return int[]
 */
function shevach_theme_category_product_ids( int $term_id, int $limit ): array {
	$version = (string) get_option( 'shevach_products_version', '1' );
	$key     = 'shevach_cat_products_' . $term_id . '_' . $limit;
	$cache   = get_transient( $key );
	if ( is_array( $cache ) && ( $cache['v'] ?? '' ) === $version ) {
		return $cache['ids'];
	}
	$term = get_term( $term_id, 'product_cat' );
	if ( ! $term instanceof WP_Term ) {
		return array();
	}
	$ids = wc_get_products(
		array(
			'status'     => 'publish',
			'visibility' => 'catalog',
			'category'   => array( $term->slug ),
			'limit'      => $limit,
			'orderby'    => array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
			),
			'return'     => 'ids',
		)
	);
	$ids = array_map( 'intval', (array) $ids );
	set_transient(
		$key,
		array(
			'v'   => $version,
			'ids' => $ids,
		),
		HOUR_IN_SECONDS
	);
	return $ids;
}

/**
 * Invalidate the cached product lists (one cheap option write).
 */
function shevach_theme_bump_products_version(): void {
	update_option( 'shevach_products_version', (string) time(), true );
}
add_action( 'woocommerce_update_product', 'shevach_theme_bump_products_version' );
add_action( 'woocommerce_new_product', 'shevach_theme_bump_products_version' );
add_action( 'woocommerce_delete_product', 'shevach_theme_bump_products_version' );
add_action( 'woocommerce_trash_product', 'shevach_theme_bump_products_version' );
