<?php
/**
 * Product carousels by category.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WooCommerce' ) ) {
	return;
}

// Product IDs of every carousel first, so all products and images load in a few queries.
$shevach_rails = array();
foreach ( shevach_theme_home_items( 'products' ) as $shevach_i => $shevach_row ) {
	$shevach_term = ! empty( $shevach_row['term'] ) ? get_term( (int) $shevach_row['term'], 'product_cat' ) : null;
	if ( $shevach_term instanceof WP_Term ) {
		$shevach_rails[ $shevach_i ] = array( $shevach_row, $shevach_term, shevach_theme_category_product_ids( (int) $shevach_term->term_id, (int) ( $shevach_row['count'] ? $shevach_row['count'] : 10 ) ) );
	}
}
shevach_theme_prime_products( array_merge( array(), ...array_column( $shevach_rails, 2 ) ) );

foreach ( $shevach_rails as $shevach_i => list( $shevach_row, $shevach_term, $shevach_ids ) ) {
	$shevach_title = shevach_theme_text( $shevach_row, 'title' );
	get_template_part(
		'template-parts/product-rail',
		null,
		array(
			'title'    => $shevach_title ? $shevach_title : $shevach_term->name,
			'id'       => 'products-title-' . $shevach_i,
			'products' => array_filter( array_map( 'wc_get_product', $shevach_ids ) ),
			'more_url' => (string) get_term_link( $shevach_term ),
		)
	);
}
