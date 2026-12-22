<?php
/**
 * Shevach Core bootstrap (built into the theme, see core/boot.php).
 *
 * @package Shevach\Core
 */

namespace Shevach\Core;

use Shevach\Core\Account\Google_Login;
use Shevach\Core\Contact\Form as Contact_Form;
use Shevach\Core\Content\Accessibility;
use Shevach\Core\Content\Redirects;
use Shevach\Core\I18n\Admin as I18n_Admin;
use Shevach\Core\I18n\Attributes;
use Shevach\Core\I18n\Emails;
use Shevach\Core\I18n\Content;
use Shevach\Core\I18n\Language;
use Shevach\Core\I18n\Links;
use Shevach\Core\I18n\Router;
use Shevach\Core\I18n\Seo;
use Shevach\Core\I18n\Shipping;
use Shevach\Core\I18n\Slugs;
use Shevach\Core\Search\Search;
use Shevach\Core\Store\Checkout;
use Shevach\Core\Store\Closed;
use Shevach\Core\Store\Delivery_Abilities;
use Shevach\Core\Store\Fields;
use Shevach\Core\Store\Slots;
use Shevach\Core\Store\Kashrut;
use Shevach\Core\Store\Labels;
use Shevach\Core\Store\Lists;
use Shevach\Core\Store\Order_Abilities;
use Shevach\Core\Store\Product_Abilities;
use Shevach\Core\Store\Order_Tools;
use Shevach\Core\Store\Whatsapp;
use Shevach\Core\Wishlist\Wishlist;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin modules together.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Get the plugin instance.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register all hooks. Runs when the theme loads (core/boot.php).
	 */
	public function boot(): void {
		Language::register();
		Router::register();
		Links::register();
		Slugs::register();
		Content::register();
		Attributes::register();
		Emails::register();
		Shipping::register();
		Seo::register();
		Contact_Form::register();
		Accessibility::register();
		Redirects::register();
		Search::register();
		Wishlist::register();
		Checkout::register();
		Closed::register();
		Fields::register();
		Slots::register();
		Delivery_Abilities::register();
		Kashrut::register();
		Labels::register();
		Lists::register();
		Order_Tools::register();
		Order_Abilities::register();
		Product_Abilities::register();
		Whatsapp::register();
		Google_Login::register();

		if ( is_admin() ) {
			Settings::register();
			I18n_Admin::register();
			Migration\Screen::register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'shevach wpml', Migration\Wpml::class );
			\WP_CLI::add_command( 'shevach preflight', Cli\Preflight::class );
		}

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( 'init', array( self::class, 'refresh_rules' ), 99 );
	}

	/**
	 * Load the engine's translations (languages/core/{locale}.mo in the theme).
	 */
	public function load_textdomain(): void {
		load_theme_textdomain( 'shevach-core', SHEVACH_THEME_DIR . '/languages/core' );
	}

	/**
	 * The rewrite rules follow the theme's version: an update uploaded as a zip never runs
	 * the activation hook, and a version may bring an address of its own (My lists, 1.7.0).
	 */
	public static function refresh_rules(): void {
		if ( get_option( 'shevach_rules_version' ) === SHEVACH_THEME_VERSION ) {
			return;
		}
		update_option( 'shevach_rules_version', SHEVACH_THEME_VERSION, true );
		flush_rewrite_rules( false );
	}

	/**
	 * Theme activated: add the language rewrite rules.
	 */
	public static function activate(): void {
		flush_rewrite_rules();
	}

	/**
	 * Theme switched away: remove the language rewrite rules.
	 */
	public static function deactivate(): void {
		remove_filter( 'rewrite_rules_array', array( Router::class, 'add_language_rules' ) );
		flush_rewrite_rules();
	}
}
