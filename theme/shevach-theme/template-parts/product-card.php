<?php
/**
 * Product card (homepage rails, related products, shop grids).
 *
 * Args: product (WC_Product), button (bool, default true), heading (h2|h3, default h3),
 *       eager (bool: above-the-fold image, default false), priority (bool: fetchpriority high).
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_product = $args['product'] ?? null;
if ( ! $shevach_product instanceof WC_Product ) {
	return;
}
$shevach_url      = $shevach_product->get_permalink();
$shevach_name     = $shevach_product->get_name();
$shevach_in_stock = $shevach_product->is_in_stock();
$shevach_button   = $args['button'] ?? true;
$shevach_heading  = 'h2' === ( $args['heading'] ?? 'h3' ) ? 'h2' : 'h3';
$shevach_eager    = ! empty( $args['eager'] );
$shevach_priority = ! empty( $args['priority'] );
?>
<article class="product-card<?php echo $shevach_in_stock ? '' : ' is-out-of-stock'; ?>">
	<a class="product-card__media" href="<?php echo esc_url( $shevach_url ); ?>" tabindex="-1" aria-hidden="true">
		<?php
		echo $shevach_product->get_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce escapes.
			'woocommerce_thumbnail',
			array(
				'class'         => 'product-card__img',
				'alt'           => '',
				'loading'       => $shevach_eager ? 'eager' : 'lazy',
				'fetchpriority' => $shevach_priority ? 'high' : 'auto',
				'sizes'         => '(max-width: 767px) 45vw, 232px',
			)
		);
		?>
	</a>
	<?php
	/**
	 * Over the bottom of the image: the kashrut logos (Shevach Core).
	 *
	 * @param WC_Product $product Product.
	 */
	do_action( 'shevach_product_card_kashrut', $shevach_product );

	shevach_theme_product_labels( $shevach_product, 'card' );

	/**
	 * Card actions (wishlist button etc.), added by Shevach Core.
	 *
	 * @param WC_Product $product Product.
	 */
	do_action( 'shevach_product_card_actions', $shevach_product );
	?>
	<div class="product-card__body">
		<<?php echo tag_escape( $shevach_heading ); ?> class="product-card__title"><a href="<?php echo esc_url( $shevach_url ); ?>"><?php echo esc_html( $shevach_name ); ?></a></<?php echo tag_escape( $shevach_heading ); ?>>
		<div class="product-card__price"><?php echo wp_kses_post( $shevach_product->get_price_html() ); ?></div>
		<?php
		// The add to cart button: simple products add at once, products with options open a chooser.
		if ( $shevach_button ) {
			if ( $shevach_in_stock && $shevach_product->is_purchasable() && $shevach_product->is_type( 'simple' ) ) {
				printf(
					'<a class="product-card__btn" href="%1$s" rel="nofollow" data-product-id="%2$d">%3$s<span class="screen-reader-text">: %4$s</span></a>',
					// Not add_to_cart_url(): it copies the request's query string (utm tags and the
					// like) into a page that gets cached. Without JavaScript this adds the product
					// and opens its page.
					esc_url( add_query_arg( 'add-to-cart', $shevach_product->get_id(), $shevach_url ) ),
					(int) $shevach_product->get_id(),
					esc_html__( 'Add to cart', 'shevach-theme' ),
					esc_html( $shevach_name )
				);
			} elseif ( $shevach_in_stock && $shevach_product->is_purchasable() && $shevach_product->is_type( 'variable' ) ) {
				// Like the old site: "Add to cart" on every card. The options open in a small dialog
				// (side-cart.js); without JavaScript the link opens the product page.
				$shevach_defaults = array_filter( array_map( 'strval', $shevach_product->get_default_attributes() ) );
				printf(
					'<a class="product-card__btn" href="%1$s" data-choose="%2$d"%3$s aria-haspopup="dialog">%4$s<span class="screen-reader-text">: %5$s</span></a>',
					esc_url( $shevach_url ),
					(int) $shevach_product->get_id(),
					$shevach_defaults ? ' data-defaults="' . esc_attr( (string) wp_json_encode( $shevach_defaults ) ) . '"' : '',
					esc_html__( 'Add to cart', 'shevach-theme' ),
					esc_html( $shevach_name )
				);
			} else {
				printf(
					'<a class="product-card__btn product-card__btn--more" href="%1$s">%2$s<span class="screen-reader-text">: %3$s</span></a>',
					esc_url( $shevach_url ),
					esc_html( $shevach_in_stock && ! $shevach_product->is_type( 'variable' ) ? __( 'Select options', 'shevach-theme' ) : __( 'Read more', 'shevach-theme' ) ),
					esc_html( $shevach_name )
				);
			}
		}
		?>
	</div>
</article>
