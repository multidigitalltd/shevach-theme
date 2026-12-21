<?php
/**
 * Fallback template (archives, blog, search).
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="container">
	<?php if ( is_home() && ! is_front_page() ) : ?>
		<h1><?php single_post_title(); ?></h1>
	<?php elseif ( is_archive() ) : ?>
		<?php the_archive_title( '<h1>', '</h1>' ); ?>
	<?php elseif ( is_search() ) : ?>
		<h1>
			<?php
			/* translators: %s: search query. */
			printf( esc_html__( 'Search results for: %s', 'shevach-theme' ), esc_html( get_search_query() ) );
			?>
		</h1>
	<?php endif; ?>

	<?php if ( have_posts() ) : ?>
		<?php
		while ( have_posts() ) :
			the_post();
			get_template_part( 'template-parts/content', get_post_type() );
		endwhile;
		the_posts_pagination();
		?>
	<?php else : ?>
		<p><?php esc_html_e( 'Nothing found.', 'shevach-theme' ); ?></p>
	<?php endif; ?>
</div>
<?php
get_footer();
