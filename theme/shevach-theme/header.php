<?php
/**
 * Site header: categories rail (desktop), top bar, main bar, mobile bar.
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
<?php require SHEVACH_THEME_DIR . '/assets/icons/sprite.svg'; ?>
<a class="skip-link" href="#main"><?php esc_html_e( 'Skip to content', 'shevach-theme' ); ?></a>
<div class="site">
	<?php get_template_part( 'template-parts/header/rail' ); ?>
	<div class="site-body">
		<?php do_action( 'shevach_theme_before_header' ); ?>
		<header class="site-header">
			<div class="topbar">
				<div class="container topbar__inner">
					<?php
					shevach_theme_menu(
						'top',
						array(
							'menu_class'           => 'topbar__menu',
							'depth'                => 1,
							'container'            => 'nav',
							'container_aria_label' => __( 'Information', 'shevach-theme' ),
						)
					);
					?>
					<?php shevach_theme_phone_link( 'topbar__phone' ); ?>
				</div>
			</div>
			<div class="mainbar">
				<div class="container mainbar__inner">
					<div class="mainbar__brand"><?php shevach_theme_logo(); ?></div>
					<button type="button" class="mainbar__menu-btn" data-offcanvas-open="categories" aria-haspopup="dialog" aria-controls="offcanvas" aria-expanded="false">
						<?php echo shevach_theme_icon( 'menu', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
						<span class="screen-reader-text"><?php esc_html_e( 'Open menu', 'shevach-theme' ); ?></span>
					</button>
					<button type="button" class="btn btn--lime mainbar__cats" data-offcanvas-open="categories" aria-haspopup="dialog" aria-controls="offcanvas" aria-expanded="false">
						<?php echo shevach_theme_icon( 'menu', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php esc_html_e( 'All Categories', 'shevach-theme' ); ?>
					</button>
					<?php shevach_theme_search_form( 'mainbar__search' ); ?>
					<?php shevach_theme_language_switcher(); ?>
					<?php shevach_theme_header_actions(); ?>
				</div>
			</div>
		</header>
		<main id="main" class="site-main" tabindex="-1">
