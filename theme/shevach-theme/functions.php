<?php
/**
 * Theme bootstrap.
 *
 * Presentation only. Site features (languages, side cart, labels...) live in the
 * Shevach Core plugin, so they survive a theme change.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

define( 'SHEVACH_THEME_VERSION', '0.10.0' );
define( 'SHEVACH_THEME_DIR', get_template_directory() );
define( 'SHEVACH_THEME_URI', get_template_directory_uri() );

require SHEVACH_THEME_DIR . '/inc/helpers.php';
require SHEVACH_THEME_DIR . '/inc/setup.php';
require SHEVACH_THEME_DIR . '/inc/assets.php';
require SHEVACH_THEME_DIR . '/inc/template-tags.php';
require SHEVACH_THEME_DIR . '/inc/home-options.php';
require SHEVACH_THEME_DIR . '/inc/navigation.php';

if ( is_admin() ) {
	require SHEVACH_THEME_DIR . '/inc/admin/home-page.php';
	require SHEVACH_THEME_DIR . '/inc/admin/term-fields.php';
}

if ( class_exists( 'WooCommerce' ) ) {
	require SHEVACH_THEME_DIR . '/inc/woocommerce.php';
}
