<?php
/**
 * Page template.
 *
 * A featured image becomes the decorative artwork in the page corner (the About page look).
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) :
	the_post();
	$shevach_art  = has_post_thumbnail();
	$shevach_lang = shevach_theme_content_lang( get_the_ID() );
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'page-content container' . ( $shevach_art ? ' page-content--art' : '' ) ); ?>>
		<div class="page-content__box">
			<?php // The old site showed no heading on the cart and on the login page: kept for screen readers only. ?>
			<h1 class="page-title<?php echo ( function_exists( 'is_cart' ) && ( is_cart() || ( is_account_page() && ! is_user_logged_in() ) ) ) ? ' screen-reader-text' : ''; ?>"><?php the_title(); ?></h1>
			<div class="entry-content"<?php echo $shevach_lang; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr(). ?>>
				<?php the_content(); ?>
			</div>
		</div>
		<?php
		if ( $shevach_art ) {
			the_post_thumbnail(
				'large',
				array(
					'class'   => 'page-content__art',
					'alt'     => '',
					'loading' => 'lazy',
					'sizes'   => '(max-width: 767px) 100vw, 34vw',
				)
			);
		}
		?>
	</article>
	<?php
endwhile;
get_footer();
