<?php
/**
 * Not found: a friendly message, search, and a carousel of shop categories.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_cats = array();
foreach ( shevach_theme_category_tree() as $shevach_top ) {
	foreach ( array_merge( array( $shevach_top ), $shevach_top['children'] ) as $shevach_cat ) {
		if ( $shevach_cat['thumb'] && $shevach_cat['url'] ) {
			$shevach_cats[] = $shevach_cat;
		}
	}
}
$shevach_cats = array_slice( $shevach_cats, 0, 12 );

get_header();
?>
<div class="not-found container">
	<h1 class="not-found__title">
		<span class="not-found__oops"><?php esc_html_e( 'Oops!', 'shevach-theme' ); ?></span>
		<span class="not-found__lead"><?php esc_html_e( 'We can’t find what you’re looking for.', 'shevach-theme' ); ?></span>
	</h1>
	<p class="not-found__text"><?php esc_html_e( 'The page may have moved. Search for a product, or pick a category below.', 'shevach-theme' ); ?></p>
	<?php shevach_theme_search_form( 'not-found__search', __( 'Search again', 'shevach-theme' ) ); ?>
	<p><a class="btn" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to home', 'shevach-theme' ); ?></a></p>

	<?php if ( $shevach_cats ) : ?>
		<section class="nf-cats" aria-labelledby="nf-cats-title" data-carousel>
			<h2 class="screen-reader-text" id="nf-cats-title"><?php esc_html_e( 'Shop by category', 'shevach-theme' ); ?></h2>
			<div class="nf-cats__frame">
				<button type="button" class="carousel-arrow carousel-arrow--prev" data-carousel-prev>
					<?php echo shevach_theme_icon( is_rtl() ? 'chevron-right' : 'chevron-left', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Previous categories', 'shevach-theme' ); ?></span>
				</button>
				<ul class="nf-cats__track" role="list" data-carousel-track>
					<?php foreach ( $shevach_cats as $shevach_cat ) : ?>
						<li class="nf-cats__item" data-carousel-item>
							<a class="nf-cats__link" href="<?php echo esc_url( $shevach_cat['url'] ); ?>">
								<?php
								echo shevach_theme_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									$shevach_cat['thumb'],
									'medium',
									array(
										'class'   => 'nf-cats__img',
										'alt'     => '',
										'loading' => 'lazy',
										'sizes'   => '(max-width: 599px) 80vw, 250px',
									)
								);
								?>
								<span class="nf-cats__name"><?php echo esc_html( $shevach_cat['name'] ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<button type="button" class="carousel-arrow carousel-arrow--next" data-carousel-next>
					<?php echo shevach_theme_icon( is_rtl() ? 'chevron-left' : 'chevron-right', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Next categories', 'shevach-theme' ); ?></span>
				</button>
			</div>
			<div class="carousel-progress" aria-hidden="true"><span data-carousel-progress></span></div>
		</section>
	<?php endif; ?>
</div>
<?php
get_footer();
