<?php
/**
 * Product in a loop: the theme's product card, with an add to cart button as on the old
 * site (a loop can turn it off by setting the "show_buttons" loop prop to false).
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
			// The add to cart button on every card, as on the old site on phones (a loop can turn
			// it off with the "show_buttons" loop prop set to false).
			'button'   => false !== wc_get_loop_prop( 'show_buttons', true ),
			'heading'  => 'h2',
			'eager'    => $shevach_top && $shevach_index <= 4,
			'priority' => $shevach_top && $shevach_index <= 2,
		)
	);
	?>
</li>
