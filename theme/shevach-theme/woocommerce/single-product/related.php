<?php
/**
 * Related products as a carousel ("More products you might like").
 *
 * @package Shevach\Theme
 * @version 10.3.0
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $related_products ) ) {
	return;
}
/** This filter is documented in woocommerce/templates/single-product/related.php */
$shevach_heading = apply_filters( 'woocommerce_product_related_products_heading', __( 'More products you might like', 'shevach-theme' ) );
get_template_part(
	'template-parts/product-rail',
	null,
	array(
		'title'    => (string) $shevach_heading,
		'id'       => 'related-title',
		'products' => $related_products,
		'class'    => 'related',
	)
);
