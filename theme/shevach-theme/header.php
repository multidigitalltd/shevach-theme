<?php
/**
 * Site header. The full header (categories rail, search, cart) is built in phase 2.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main"><?php esc_html_e( 'Skip to content', 'shevach-theme' ); ?></a>
<div class="site">
	<header class="site-header">
		<div class="container site-header__inner">
			<div class="site-header__brand">
				<?php
				if ( has_custom_logo() ) {
					the_custom_logo();
				} else {
					printf(
						'<a class="site-title" href="%s" rel="home">%s</a>',
						esc_url( home_url( '/' ) ),
						esc_html( get_bloginfo( 'name' ) )
					);
				}
				?>
			</div>
			<?php shevach_theme_language_switcher(); ?>
		</div>
	</header>
	<main id="main" class="site-main" tabindex="-1">
