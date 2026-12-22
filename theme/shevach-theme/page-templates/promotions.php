<?php
/**
 * Template Name: Promotions (products on sale)
 *
 * Lists the products with a sale price (kept up to date by WooCommerce, scheduled sales
 * included) and the products in the promotions category (shevach_theme_promotion_ids()):
 * the shop layout, sorting and pagination, with the page title as the heading and the page
 * content, if any, as an introduction. Shows a short message and a link to the shop when
 * there are none. Full width (no filters column); products out of stock are left out.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

// Without WooCommerce (inc/shop.php not loaded) the page shows as a plain page.
if ( ! function_exists( 'shevach_theme_sale_query' ) ) {
	require get_template_directory() . '/page.php';
	return;
}

$shevach_paged = max( 1, (int) get_query_var( 'paged' ) );
$shevach_query = shevach_theme_sale_query( $shevach_paged );

// A page number past the end is "not found", as in the shop.
if ( $shevach_paged > 1 && ! $shevach_query->have_posts() ) {
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	require get_query_template( '404' );
	return;
}

get_header();

/** This action is documented in woocommerce/templates/archive-product.php */
do_action( 'woocommerce_before_main_content' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.

while ( have_posts() ) :
	the_post();
	$shevach_intro = 1 === $shevach_paged ? trim( (string) get_the_content() ) : '';
	?>
	<header class="archive-header">
		<?php
		shevach_theme_section_heading( get_the_title(), 'archive-title', 'h1' );
		woocommerce_breadcrumb();
		if ( '' !== $shevach_intro ) {
			echo '<div class="archive-header__description entry-content"' . shevach_theme_content_lang( get_the_ID() ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr().
			the_content();
			echo '</div>';
		}
		?>
	</header>
	<?php
endwhile;
?>

<div class="shop-layout shop-layout--full">
	<div class="shop-main">
		<?php
		if ( $shevach_query->have_posts() ) {
			shevach_theme_prime_products( wp_list_pluck( $shevach_query->posts, 'ID' ) );
			wc_setup_loop(
				array(
					'name'         => 'promotions',
					'total'        => $shevach_query->found_posts,
					'total_pages'  => $shevach_query->max_num_pages,
					'per_page'     => (int) $shevach_query->get( 'posts_per_page' ),
					'current_page' => $shevach_paged,
				)
			);

			echo '<div class="shop-toolbar">';
			woocommerce_catalog_ordering();
			echo '</div>';

			woocommerce_product_loop_start();
			while ( $shevach_query->have_posts() ) {
				$shevach_query->the_post();
				wc_get_template_part( 'content', 'product' );
			}
			woocommerce_product_loop_end();
			woocommerce_pagination();
			wp_reset_postdata();
			wc_reset_loop();
		} else {
			?>
			<div class="empty-state">
				<h2 class="empty-state__title"><?php esc_html_e( 'There are no promotions right now.', 'shevach-theme' ); ?></h2>
				<p class="empty-state__text"><?php esc_html_e( 'New deals are added all the time. In the meantime, our shop is full of fresh products.', 'shevach-theme' ); ?></p>
				<p><a class="button" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"><?php esc_html_e( 'Return to shop', 'shevach-theme' ); ?></a></p>
			</div>
			<?php
		}
		?>
	</div>
</div>
<?php
/** This action is documented in woocommerce/templates/archive-product.php */
do_action( 'woocommerce_after_main_content' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.

get_footer();
