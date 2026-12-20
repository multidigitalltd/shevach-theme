<?php
/**
 * Plugin Name:       Shevach Core
 * Description:       Site functionality for Shevach Fruit Store: built-in English/Hebrew engine and store features. Theme-independent.
 * Version:           0.12.0
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Author:            Multi Digital
 * Text Domain:       shevach-core
 * Domain Path:       /languages
 * WC requires at least: 9.0
 *
 * @package Shevach\Core
 */

defined( 'ABSPATH' ) || exit;

define( 'SHEVACH_CORE_VERSION', '0.12.0' );
define( 'SHEVACH_CORE_FILE', __FILE__ );
define( 'SHEVACH_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHEVACH_CORE_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	/**
	 * PSR-4-like autoloader mapping Shevach\Core\Foo\Bar_Baz to includes/foo/class-bar-baz.php.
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

// The language must be known before WordPress parses the request and loads translations.
Shevach\Core\Plugin::instance()->boot();

register_activation_hook( __FILE__, array( Shevach\Core\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Shevach\Core\Plugin::class, 'deactivate' ) );
