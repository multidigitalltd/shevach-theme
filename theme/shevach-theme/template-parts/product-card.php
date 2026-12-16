<?php
/**
 * Product card (homepage rails now; shop grids in phase 3).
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
?>
<article class="product-card<?php echo $shevach_in_stock ? '' : ' is-out-of-stock'; ?>">
	<a class="product-card__media" href="<?php echo esc_url( $shevach_url ); ?>" tabindex="-1" aria-hidden="true">
		<?php
		echo $shevach_product->get_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce escapes.
			'woocommerce_thumbnail',
			array(
				'class'   => 'product-card__img',
				'alt'     => '',
				'loading' => 'lazy',
				'sizes'   => '(max-width: 767px) 45vw, 232px',
			)
		);
		?>
	</a>
	<?php if ( ! $shevach_in_stock ) : ?>
		<span class="product-card__badge"><?php esc_html_e( 'Sold out', 'shevach-theme' ); ?></span>
	<?php endif; ?>
	<?php
	/**
	 * Card actions (wishlist button etc.), added by Shevach Core.
	 *
	 * @param WC_Product $product Product.
	 */
	do_action( 'shevach_product_card_actions', $shevach_product );
	?>
	<div class="product-card__body">
		<h3 class="product-card__title"><a href="<?php echo esc_url( $shevach_url ); ?>"><?php echo esc_html( $shevach_name ); ?></a></h3>
		<div class="product-card__price"><?php echo wp_kses_post( $shevach_product->get_price_html() ); ?></div>
		<?php
		if ( $shevach_in_stock && $shevach_product->is_purchasable() && $shevach_product->is_type( 'simple' ) ) {
			printf(
				'<a class="product-card__btn" href="%1$s" rel="nofollow" data-product-id="%2$d">%3$s<span class="screen-reader-text">: %4$s</span></a>',
				esc_url( $shevach_product->add_to_cart_url() ),
				(int) $shevach_product->get_id(),
				esc_html__( 'Add to cart', 'shevach-theme' ),
				esc_html( $shevach_name )
			);
		} else {
			printf(
				'<a class="product-card__btn product-card__btn--more" href="%1$s">%2$s<span class="screen-reader-text">: %3$s</span></a>',
				esc_url( $shevach_url ),
				esc_html( $shevach_in_stock ? __( 'Select options', 'shevach-theme' ) : __( 'Read more', 'shevach-theme' ) ),
				esc_html( $shevach_name )
			);
		}
		?>
	</div>
</article>
