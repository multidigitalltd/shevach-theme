<?php
/**
 * Side cart (live site: the cart opens in a side panel after "Add to cart").
 *
 * A native <dialog>; its script (side-cart.js) loads only when the visitor opens the cart
 * or adds a product, and talks to WooCommerce's Store API. Without JS the cart links and
 * buttons keep working as normal links and forms.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_script = shevach_theme_asset( 'js', 'side-cart' );
if ( ! $shevach_script ) {
	return;
}
$shevach_labels = array(
	'empty'       => __( 'Your cart is empty.', 'shevach-theme' ),
	'loading'     => __( 'Loading your cart…', 'shevach-theme' ),
	'error'       => __( 'Something went wrong. Please try again.', 'shevach-theme' ),
	/* translators: %s: product name */
	'added'       => __( '%s was added to your cart.', 'shevach-theme' ),
	/* translators: %s: product name */
	'removed'     => __( '%s was removed from your cart.', 'shevach-theme' ),
	'updated'     => __( 'Cart updated.', 'shevach-theme' ),
	/* translators: %s: product name */
	'remove'      => __( 'Remove %s', 'shevach-theme' ),
	/* translators: %s: product name */
	'quantity'    => __( 'Quantity of %s', 'shevach-theme' ),
	/* translators: %s: product name */
	'decrease'    => __( 'One less %s', 'shevach-theme' ),
	/* translators: %s: product name */
	'increase'    => __( 'One more %s', 'shevach-theme' ),
	'cartLabel'   => __( 'Cart', 'shevach-theme' ),
	// The options dialog for products with options (cards).
	'close'       => __( 'Close', 'shevach-theme' ),
	'addToCart'   => __( 'Add to cart', 'shevach-theme' ),
	'soldOut'     => __( 'Sold out', 'shevach-theme' ),
	/* translators: %s: option name, such as Size */
	'choose'      => __( 'Please choose %s.', 'shevach-theme' ),
	'unavailable' => __( 'This option is not available right now.', 'shevach-theme' ),
);
?>
<dialog id="side-cart" class="side-cart" aria-labelledby="side-cart-title"
	data-src="<?php echo esc_url( $shevach_script['url'] . '?ver=' . rawurlencode( $shevach_script['ver'] ) ); ?>"
	data-labels="<?php echo esc_attr( (string) wp_json_encode( $shevach_labels ) ); ?>"
	<?php // REST root in the current language (/he/wp-json/ in Hebrew): Store API names and links follow it. ?>
	data-rest="<?php echo esc_url( rest_url() ); ?>"
	<?php
	// The Store API returns totals without tax; add it when the store shows cart prices with tax.
	if ( wc_tax_enabled() && 'incl' === get_option( 'woocommerce_tax_display_cart' ) ) {
		echo ' data-tax-incl';
	}
	?>
	>
	<div class="side-cart__head">
		<h2 class="side-cart__title" id="side-cart-title"><?php esc_html_e( 'Shopping cart', 'shevach-theme' ); ?></h2>
		<button type="button" class="side-cart__close" data-side-cart-close>
			<?php echo shevach_theme_icon( 'close', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Close cart', 'shevach-theme' ); ?></span>
		</button>
	</div>
	<p class="side-cart__notice" data-side-cart-notice role="status" aria-live="polite"></p>
	<div class="side-cart__body" data-side-cart-body></div>
	<div class="side-cart__foot" data-side-cart-foot hidden>
		<p class="side-cart__subtotal">
			<span><?php esc_html_e( 'Subtotal:', 'shevach-theme' ); ?></span>
			<strong data-side-cart-subtotal></strong>
		</p>
		<a class="side-cart__btn side-cart__btn--ghost" href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'View cart', 'shevach-theme' ); ?></a>
		<a class="side-cart__btn" href="<?php echo esc_url( wc_get_checkout_url() ); ?>"><?php esc_html_e( 'Checkout', 'shevach-theme' ); ?></a>
	</div>
	<div class="side-cart__empty" data-side-cart-empty hidden>
		<p><?php esc_html_e( 'Your cart is empty.', 'shevach-theme' ); ?></p>
		<a class="side-cart__btn" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Return to shop', 'shevach-theme' ); ?></a>
	</div>
</dialog>
