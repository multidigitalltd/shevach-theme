<?php
/**
 * Up-sells as a carousel.
 *
 * @package Shevach\Theme
 * @version 9.6.0
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $upsells ) ) {
	return;
}
/** This filter is documented in woocommerce/templates/single-product/up-sells.php */
$shevach_heading = apply_filters( 'woocommerce_product_upsells_products_heading', __( 'You may also like', 'shevach-theme' ) );
get_template_part(
	'template-parts/product-rail',
	null,
	array(
		'title'    => wp_specialchars_decode( (string) $shevach_heading ),
		'id'       => 'upsells-title',
		'products' => $upsells,
		'class'    => 'upsells',
	)
);
