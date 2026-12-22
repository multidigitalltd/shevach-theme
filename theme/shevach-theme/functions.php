<?php
/**
 * Theme bootstrap.
 *
 * Everything is in the theme: the store features and the English/Hebrew engine (Shevach
 * Core, core/), then presentation (inc/). No companion plugin.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

define( 'SHEVACH_THEME_VERSION', '1.9.14' );
define( 'SHEVACH_THEME_DIR', get_template_directory() );
define( 'SHEVACH_THEME_URI', get_template_directory_uri() );

// First: the language engine must be running before anything is translated.
require SHEVACH_THEME_DIR . '/core/boot.php';

require SHEVACH_THEME_DIR . '/inc/helpers.php';
require SHEVACH_THEME_DIR . '/inc/setup.php';
require SHEVACH_THEME_DIR . '/inc/assets.php';
require SHEVACH_THEME_DIR . '/inc/template-tags.php';
require SHEVACH_THEME_DIR . '/inc/home-options.php';
require SHEVACH_THEME_DIR . '/inc/navigation.php';
require SHEVACH_THEME_DIR . '/inc/a11y.php';
require SHEVACH_THEME_DIR . '/inc/import.php';

if ( is_admin() ) {
	require SHEVACH_THEME_DIR . '/inc/admin/home-page.php';
	require SHEVACH_THEME_DIR . '/inc/admin/term-fields.php';
}

if ( class_exists( 'WooCommerce' ) ) {
	require SHEVACH_THEME_DIR . '/inc/woocommerce.php';
	require SHEVACH_THEME_DIR . '/inc/category-names.php';
}
