<?php
/**
 * Shevach Core, built into the theme: the English/Hebrew engine and the store features
 * (side cart data, wishlist, labels, WhatsApp, contact form, redirects, emails, WPML
 * migration, preflight). Loaded first thing in functions.php.
 *
 * Until 1.0.0 this was a separate plugin. If that plugin is still active it has already
 * loaded the same classes for this request: it runs this one request, then is turned off
 * (silently, so its deactivation does not drop the language rewrite rules) and its folder
 * removed on the next admin screen. From the next request on, the theme's copy runs.
 *
 * WordPress sets up the locale before it loads the theme, so a Hebrew request is switched
 * to Hebrew right after the engine registers (I18n\Language::adopt_request_locale()).
 *
 * @package Shevach\Core
 */

defined( 'ABSPATH' ) || exit;

const SHEVACH_CORE_PLUGIN = 'shevach-core/shevach-core.php';

/**
 * Turn the old Shevach Core plugin off: the theme carries the same code now.
 *
 * Silent (no deactivation hook), so the language rewrite rules stay in place; the theme's
 * copy keeps them from the next request on.
 */
function shevach_core_retire_plugin(): void {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	if ( is_plugin_active( SHEVACH_CORE_PLUGIN ) ) {
		deactivate_plugins( SHEVACH_CORE_PLUGIN, true );
	}
}

/**
 * Delete the old plugin's folder once it is off (an admin screen, a later request than the
 * one that turned it off, so no request is still loading files from it). Its data (settings,
 * order languages, wishlists) is in the database and stays.
 */
function shevach_core_remove_plugin_folder(): void {
	$dir = WP_PLUGIN_DIR . '/shevach-core';
	if ( ! is_dir( $dir ) || is_link( $dir ) || ! current_user_can( 'delete_plugins' ) ) {
		return;
	}
	if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( is_plugin_active( SHEVACH_CORE_PLUGIN ) || 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) || ! WP_Filesystem() ) {
		return;
	}
	global $wp_filesystem;
	$wp_filesystem->delete( $dir, true );
	wp_clean_plugins_cache();
}

if ( defined( 'SHEVACH_CORE_VERSION' ) ) {
	// The old plugin is active and already running this request.
	add_action( 'init', 'shevach_core_retire_plugin', 1 );
	return;
}

define( 'SHEVACH_CORE_VERSION', SHEVACH_THEME_VERSION );
define( 'SHEVACH_CORE_DIR', SHEVACH_THEME_DIR . '/core/' );
define( 'SHEVACH_CORE_URL', SHEVACH_THEME_URI . '/core/' );

spl_autoload_register(
	/**
	 * PSR-4-like autoloader mapping Shevach\Core\Foo\Bar_Baz to core/includes/foo/class-bar-baz.php.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	static function ( $class_name ) {
		$prefix = 'Shevach\\Core\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$class = array_pop( $parts );
		$dir   = $parts ? strtolower( implode( '/', $parts ) ) . '/' : '';
		$file  = SHEVACH_CORE_DIR . 'includes/' . $dir . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

require SHEVACH_CORE_DIR . 'includes/functions.php';

Shevach\Core\Plugin::instance()->boot();
Shevach\Core\I18n\Language::adopt_request_locale();

add_action( 'after_switch_theme', array( Shevach\Core\Plugin::class, 'activate' ) );
add_action( 'switch_theme', array( Shevach\Core\Plugin::class, 'deactivate' ) );
add_action( 'admin_init', 'shevach_core_remove_plugin_folder' );
