<?php
/**
 * Empty cart (live: grey cart icon, heading, short text, "Return To Shop").
 *
 * WooCommerce's notice (wc_empty_cart_message) is replaced by the heading below;
 * other callbacks on woocommerce_cart_is_empty still run.
 *
 * @package Shevach\Theme
 * @version 7.0.1
 */

defined( 'ABSPATH' ) || exit;

remove_action( 'woocommerce_cart_is_empty', 'wc_empty_cart_message', 10 );
?>
<div class="cart-empty-state">
	<?php echo shevach_theme_icon( 'cart', 130, 'cart-empty-state__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<h2 class="cart-empty-state__title cart-empty"><?php esc_html_e( 'Your cart is currently empty.', 'shevach-theme' ); ?></h2>
	<?php do_action( 'woocommerce_cart_is_empty' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook. ?>
	<p class="cart-empty-state__text"><?php esc_html_e( 'Before you proceed to checkout, add some products to your cart. You will find plenty of fresh products in our shop.', 'shevach-theme' ); ?></p>
	<?php if ( wc_get_page_id( 'shop' ) > 0 ) : ?>
		<p class="return-to-shop">
			<a class="button wc-backward" href="<?php echo esc_url( apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook. ?>">
				<?php echo esc_html( apply_filters( 'woocommerce_return_to_shop_text', __( 'Return to shop', 'shevach-theme' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook. ?>
			</a>
		</p>
	<?php endif; ?>
</div>
