<?php
/**
 * Shop, product category/tag and product search archive.
 *
 * Layout as on the live site: title with icon + breadcrumb, a side column (category
 * navigation here, empty on the live site), sorting above a 4-column grid, pagination.
 *
 * @package Shevach\Theme
 * @version 8.6.0
 */

defined( 'ABSPATH' ) || exit;

get_header( 'shop' );

/** This action is documented in woocommerce/templates/archive-product.php */
do_action( 'woocommerce_before_main_content' );

$shevach_nav   = shevach_theme_archive_nav();
$shevach_paged = max( 1, (int) get_query_var( 'paged' ) );
?>
<header class="archive-header">
	<?php
	shevach_theme_section_heading( (string) woocommerce_page_title( false ), 'archive-title', 'h1' );
	woocommerce_breadcrumb();
	if ( 1 === $shevach_paged && is_product_taxonomy() ) {
		$shevach_description = term_description();
		if ( $shevach_description ) {
			echo '<div class="archive-header__description entry-content">' . wc_format_content( wp_kses_post( $shevach_description ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kses-filtered above.
		}
	}
	/** This action is documented in woocommerce/templates/archive-product.php */
	do_action( 'woocommerce_shop_loop_header' );
	?>
</header>

<div class="shop-layout">
	<?php if ( $shevach_nav['items'] ) : ?>
		<nav class="shop-nav" aria-labelledby="shop-nav-title">
			<h2 class="shop-nav__title" id="shop-nav-title">
				<a href="<?php echo esc_url( $shevach_nav['url'] ); ?>"><?php echo esc_html( $shevach_nav['title'] ); ?></a>
			</h2>
			<ul class="shop-nav__list" role="list">
				<?php foreach ( $shevach_nav['items'] as $shevach_item ) : ?>
					<li>
						<a class="shop-nav__link" href="<?php echo esc_url( $shevach_item['url'] ); ?>"<?php echo $shevach_item['current'] ? ' aria-current="page"' : ''; ?>>
							<?php echo esc_html( $shevach_item['name'] ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>
	<?php endif; ?>

	<div class="shop-main">
		<?php
		if ( woocommerce_product_loop() ) {
			/** This action is documented in woocommerce/templates/archive-product.php */
			do_action( 'woocommerce_before_shop_loop' );

			echo '<div class="shop-toolbar">';
			woocommerce_catalog_ordering();
			echo '</div>';

			woocommerce_product_loop_start();
			if ( wc_get_loop_prop( 'total' ) ) {
				while ( have_posts() ) {
					the_post();
					/** This action is documented in woocommerce/templates/archive-product.php */
					do_action( 'woocommerce_shop_loop' );
					wc_get_template_part( 'content', 'product' );
				}
			}
			woocommerce_product_loop_end();

			/** This action is documented in woocommerce/templates/archive-product.php */
			do_action( 'woocommerce_after_shop_loop' );
		} else {
			/** This action is documented in woocommerce/templates/archive-product.php */
			do_action( 'woocommerce_no_products_found' );
		}
		?>
	</div>
</div>
<?php
/** This action is documented in woocommerce/templates/archive-product.php */
do_action( 'woocommerce_after_main_content' );

get_footer( 'shop' );
