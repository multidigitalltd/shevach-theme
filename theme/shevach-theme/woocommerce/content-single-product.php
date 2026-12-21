<?php
/**
 * Single product: gallery and summary side by side, then description, up-sells, related.
 *
 * @package Shevach\Theme
 * @version 3.6.0
 */

defined( 'ABSPATH' ) || exit;

global $product;

/** This action is documented in woocommerce/templates/content-single-product.php */
do_action( 'woocommerce_before_single_product' );

if ( post_password_required() ) {
	echo get_the_password_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup.
	return;
}
?>
<div id="product-<?php the_ID(); ?>" <?php wc_product_class( 'product-page', $product ); ?>>
	<div class="product-top">
		<?php
		/** This action is documented in woocommerce/templates/content-single-product.php */
		do_action( 'woocommerce_before_single_product_summary' );
		?>
		<div class="summary entry-summary">
			<?php
			/** This action is documented in woocommerce/templates/content-single-product.php */
			do_action( 'woocommerce_single_product_summary' );
			?>
		</div>
	</div>
	<?php
	/** This action is documented in woocommerce/templates/content-single-product.php */
	do_action( 'woocommerce_after_single_product_summary' );
	?>
</div>
<?php
/** This action is documented in woocommerce/templates/content-single-product.php */
do_action( 'woocommerce_after_single_product' );
