<?php
/**
 * Homepage. Content comes from Appearance > Homepage; empty sections are skipped.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<h1 class="screen-reader-text"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
<?php
foreach ( array( 'banners', 'marquee', 'popular', 'products', 'difference', 'videos', 'hechsher' ) as $shevach_section ) {
	get_template_part( 'template-parts/home/' . $shevach_section );
}
get_footer();
