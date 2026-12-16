<?php
/**
 * Sticky add-to-cart bar (live site): appears when the main button scrolls out of view.
 *
 * It repeats the main form's action, so its button triggers that form (product.js);
 * for a variable product with no choice yet it brings the options into view instead.
 * Hidden without JS.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

global $product;
if ( ! $product instanceof WC_Product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
	return;
}
$shevach_variable = $product->is_type( 'variable' );
?>
<div class="sticky-atc" data-sticky-atc hidden>
	<div class="sticky-atc__inner container">
		<div class="sticky-atc__product">
			<?php
			echo $product->get_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce escapes.
				'woocommerce_gallery_thumbnail',
				array(
					'class'   => 'sticky-atc__img',
					'alt'     => '',
					'loading' => 'lazy',
				)
			);
			?>
			<p class="sticky-atc__name"><?php echo esc_html( $product->get_name() ); ?></p>
		</div>
		<div class="sticky-atc__actions">
			<p class="sticky-atc__price" data-sticky-price><?php echo wp_kses_post( $product->get_price_html() ); ?></p>
			<button type="button" class="sticky-atc__btn" data-sticky-button
				<?php if ( $shevach_variable ) : ?>
					data-label-choose="<?php esc_attr_e( 'Select options', 'shevach-theme' ); ?>"
					data-label-add="<?php echo esc_attr( $product->single_add_to_cart_text() ); ?>"
				<?php endif; ?>>
				<?php echo esc_html( $shevach_variable ? __( 'Select options', 'shevach-theme' ) : $product->single_add_to_cart_text() ); ?>
			</button>
			<?php
			/**
			 * Extra sticky bar actions (wishlist button, phase 4).
			 *
			 * @param WC_Product $product Product.
			 */
			do_action( 'shevach_sticky_bar_actions', $product );
			?>
		</div>
	</div>
</div>
