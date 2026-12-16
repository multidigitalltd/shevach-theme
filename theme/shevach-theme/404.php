<?php
/**
 * Not found.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="container">
	<h1><?php esc_html_e( 'Page not found', 'shevach-theme' ); ?></h1>
	<p><?php esc_html_e( 'The page you were looking for does not exist.', 'shevach-theme' ); ?></p>
	<a class="btn" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to home', 'shevach-theme' ); ?></a>
</div>
<?php
get_footer();
