<?php
/**
 * Product carousel section (homepage rails, related products, up-sells).
 *
 * Args: title (string), id (string, heading id), products (WC_Product[]),
 *       more_url (string, optional), more_label (string, optional), class (string, optional).
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_products = array_filter(
	(array) ( $args['products'] ?? array() ),
	static function ( $p ) {
		return $p instanceof WC_Product && $p->is_visible();
	}
);
if ( ! $shevach_products ) {
	return;
}
shevach_theme_prime_images(
	array_map(
		static function ( WC_Product $p ): int {
			return (int) $p->get_image_id();
		},
		$shevach_products
	)
);
$shevach_title = (string) ( $args['title'] ?? '' );
$shevach_hid   = (string) ( $args['id'] ?? 'products-' . wp_unique_id() );
$shevach_more  = (string) ( $args['more_url'] ?? '' );
?>
<section class="product-rail <?php echo esc_attr( (string) ( $args['class'] ?? 'container' ) ); ?>" aria-labelledby="<?php echo esc_attr( $shevach_hid ); ?>" data-carousel>
	<div class="section-head">
		<?php shevach_theme_section_heading( $shevach_title, $shevach_hid ); ?>
		<?php if ( $shevach_more ) : ?>
			<a class="section-head__more" href="<?php echo esc_url( $shevach_more ); ?>">
				<?php echo esc_html( (string) ( $args['more_label'] ?? __( 'All Products', 'shevach-theme' ) ) ); ?>
				<span class="screen-reader-text">
					<?php
					/* translators: %s: section title */
					printf( esc_html__( 'in %s', 'shevach-theme' ), esc_html( $shevach_title ) );
					?>
				</span>
				<span aria-hidden="true">&gt;</span>
			</a>
		<?php endif; ?>
	</div>
	<ul class="product-rail__track products-row" role="list" data-carousel-track>
		<?php foreach ( $shevach_products as $shevach_product ) : ?>
			<li data-carousel-item>
				<?php get_template_part( 'template-parts/product-card', null, array( 'product' => $shevach_product ) ); ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<div class="carousel-progress" aria-hidden="true"><span data-carousel-progress></span></div>
</section>
