<?php
/**
 * Product in a loop: the theme's product card (no button on archives, like the live site;
 * loops that set the "show_buttons" loop prop, such as the wishlist, get one).
 *
 * @package Shevach\Theme
 * @version 9.4.0
 */

defined( 'ABSPATH' ) || exit;

global $product;

if ( ! is_a( $product, WC_Product::class ) || ! $product->is_visible() ) {
	return;
}
?>
<li <?php wc_product_class( 'products__item', $product ); ?>>
	<?php
	// wc_product_class() advanced the loop index: the first row loads eagerly (LCP), the rest lazily.
	$shevach_index = (int) wc_get_loop_prop( 'loop' );
	$shevach_top   = ! wc_get_loop_prop( 'is_shortcode' ) && 1 === max( 1, (int) get_query_var( 'paged' ) );
	get_template_part(
		'template-parts/product-card',
		null,
		array(
			'product'  => $product,
			'button'   => (bool) wc_get_loop_prop( 'show_buttons' ),
			'heading'  => 'h2',
			'eager'    => $shevach_top && $shevach_index <= 4,
			'priority' => $shevach_top && $shevach_index <= 2,
		)
	);
	?>
</li>
