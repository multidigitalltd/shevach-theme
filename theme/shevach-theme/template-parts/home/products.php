<?php
/**
 * Product carousels by category.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WooCommerce' ) ) {
	return;
}

foreach ( shevach_theme_home_items( 'products' ) as $shevach_i => $shevach_row ) {
	$shevach_term = ! empty( $shevach_row['term'] ) ? get_term( (int) $shevach_row['term'], 'product_cat' ) : null;
	if ( ! $shevach_term instanceof WP_Term ) {
		continue;
	}
	$shevach_ids = shevach_theme_category_product_ids( (int) $shevach_term->term_id, (int) ( $shevach_row['count'] ? $shevach_row['count'] : 10 ) );
	if ( ! $shevach_ids ) {
		continue;
	}
	$shevach_title = shevach_theme_text( $shevach_row, 'title' );
	$shevach_title = $shevach_title ? $shevach_title : $shevach_term->name;
	$shevach_hid   = 'products-title-' . $shevach_i;
	?>
	<section class="product-rail container" aria-labelledby="<?php echo esc_attr( $shevach_hid ); ?>" data-carousel>
		<div class="section-head">
			<?php shevach_theme_section_heading( $shevach_title, $shevach_hid ); ?>
			<a class="section-head__more" href="<?php echo esc_url( (string) get_term_link( $shevach_term ) ); ?>">
				<?php esc_html_e( 'All Products', 'shevach-theme' ); ?>
				<span class="screen-reader-text">
					<?php
					/* translators: %s: category name */
					printf( esc_html__( 'in %s', 'shevach-theme' ), esc_html( $shevach_title ) );
					?>
				</span>
				<span aria-hidden="true">&gt;</span>
			</a>
		</div>
		<ul class="product-rail__track products-row" role="list" data-carousel-track>
			<?php
			foreach ( $shevach_ids as $shevach_id ) {
				$shevach_product = wc_get_product( $shevach_id );
				if ( $shevach_product ) {
					echo '<li data-carousel-item>';
					get_template_part( 'template-parts/product-card', null, array( 'product' => $shevach_product ) );
					echo '</li>';
				}
			}
			?>
		</ul>
		<div class="carousel-progress" aria-hidden="true"><span data-carousel-progress></span></div>
	</section>
	<?php
}
