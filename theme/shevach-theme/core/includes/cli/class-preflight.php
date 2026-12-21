<?php
/**
 * WP-CLI: launch readiness check (`wp shevach preflight`).
 *
 * Read-only. Checks the server, the plugins that must be on or off, the WooCommerce pages,
 * menus, settings, the accessibility statement, the WPML migration and search-engine
 * visibility, and prints PASS / WARN / FAIL per line. Exits with an error on any FAIL.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Cli;

use Shevach\Core\Content\Accessibility;
use Shevach\Core\Content\Redirects;
use Shevach\Core\I18n\Shipping;
use Shevach\Core\Settings;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Launch readiness check.
 */
final class Preflight {

	/**
	 * Result rows.
	 *
	 * @var array<int, array{status: string, area: string, check: string, detail: string}>
	 */
	private array $rows = array();

	/**
	 * Check that the site is ready to go live with the new theme.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table (default), csv or json.
	 *
	 * [--strict]
	 * : Also fail on warnings.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shevach preflight
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function __invoke( $args, $assoc_args ): void {
		$production = 'production' === wp_get_environment_type();

		$this->server( $production );
		$this->plugins();
		$this->store();
		$this->content();
		$this->settings();
		$this->languages();
		$this->visibility( $production );

		$format = (string) ( $assoc_args['format'] ?? 'table' );
		WP_CLI\Utils\format_items( $format, $this->rows, array( 'status', 'area', 'check', 'detail' ) );

		$count = array_count_values( array_column( $this->rows, 'status' ) );
		$fails = (int) ( $count['FAIL'] ?? 0 );
		$warns = (int) ( $count['WARN'] ?? 0 );
		$line  = sprintf( '%d passed, %d warnings, %d failed (environment: %s).', (int) ( $count['PASS'] ?? 0 ), $warns, $fails, wp_get_environment_type() );
		if ( $fails || ( $warns && WP_CLI\Utils\get_flag_value( $assoc_args, 'strict', false ) ) ) {
			WP_CLI::error( $line );
		}
		WP_CLI::success( $line );
	}

	/**
	 * PHP, WordPress, WooCommerce, debug output, caches, HTTPS.
	 *
	 * @param bool $production Production environment.
	 */
	private function server( bool $production ): void {
		$this->add( version_compare( PHP_VERSION, '8.3', '>=' ) ? 'PASS' : 'FAIL', 'server', 'PHP 8.3+ (standard)', PHP_VERSION );
		$this->add( version_compare( get_bloginfo( 'version' ), '6.6', '>=' ) ? 'PASS' : 'FAIL', 'server', 'WordPress 6.6+', get_bloginfo( 'version' ) );
		$wc = defined( 'WC_VERSION' ) ? WC_VERSION : '';
		$this->add( '' !== $wc && version_compare( $wc, '9.0', '>=' ) ? 'PASS' : 'FAIL', 'server', 'WooCommerce 9.0+ active', '' !== $wc ? $wc : 'not active' );

		$display = defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY );
		$this->add( $display ? ( $production ? 'FAIL' : 'WARN' ) : 'PASS', 'server', 'PHP errors not shown to visitors', $display ? 'WP_DEBUG_DISPLAY is on' : 'off' );

		$this->add( wp_using_ext_object_cache() ? 'PASS' : 'WARN', 'server', 'Persistent object cache (Redis)', wp_using_ext_object_cache() ? 'on' : 'off: transients and caches go to the database' );
		$lscache = defined( 'LSCWP_V' ) || in_array( 'litespeed-cache/litespeed-cache.php', (array) get_option( 'active_plugins', array() ), true );
		$this->add( $lscache ? 'PASS' : 'WARN', 'server', 'LiteSpeed Cache active', $lscache ? 'on' : 'off' );
		$https = str_starts_with( home_url(), 'https://' );
		$this->add( $https ? 'PASS' : ( $production ? 'FAIL' : 'WARN' ), 'server', 'Site address uses HTTPS', home_url() );
		$cron = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$this->add( 'PASS', 'server', 'WP-Cron', $cron ? 'run by the server (DISABLE_WP_CRON)' : 'run on page views' );
	}

	/**
	 * Theme, this plugin, plugins that must be on or off.
	 */
	private function plugins(): void {
		$theme = wp_get_theme();
		$this->add( 'shevach-theme' === $theme->get_stylesheet() ? 'PASS' : 'FAIL', 'plugins', 'Active theme is shevach-theme', $theme->get_stylesheet() );
		$old_plugin = is_dir( WP_PLUGIN_DIR . '/shevach-core' );
		$this->add( $old_plugin ? 'WARN' : 'PASS', 'plugins', 'No separate Shevach Core plugin (it is built into the theme)', $old_plugin ? 'wp-content/plugins/shevach-core is still there: an admin screen removes it' : '' );

		/**
		 * Plugins replaced by the theme and Shevach Core: must be inactive (slug prefixes).
		 *
		 * @param array<string, string> $replaced Plugin folder prefix => what replaces it.
		 */
		$replaced = (array) apply_filters(
			'shevach_preflight_replaced_plugins',
			array(
				'sitepress-multilingual-cms' => 'built-in languages',
				'woocommerce-multilingual'   => 'built-in languages',
				'wpml-'                      => 'built-in languages',
				'elementor'                  => 'theme templates',
				'woodmart'                   => 'theme',
				'js_composer'                => 'theme templates',
				'userway'                    => 'accessible theme + statement',
			)
		);
		$active   = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$still = array();
		foreach ( $active as $file ) {
			foreach ( $replaced as $prefix => $by ) {
				if ( str_starts_with( (string) $file, (string) $prefix ) ) {
					$still[] = dirname( (string) $file ) . " ({$by})";
				}
			}
		}
		$this->add( $still ? 'FAIL' : 'PASS', 'plugins', 'Replaced plugins are off', $still ? implode( ', ', $still ) : 'none active' );
		$yoast = defined( 'WPSEO_VERSION' );
		$this->add( $yoast ? 'PASS' : 'WARN', 'plugins', 'Yoast SEO active (titles, descriptions, OG, schema, sitemap)', $yoast ? WPSEO_VERSION : 'off' );
	}

	/**
	 * WooCommerce pages and store basics.
	 */
	private function store(): void {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return;
		}
		foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $page ) {
			$id     = wc_get_page_id( $page );
			$status = $id > 0 ? get_post_status( $id ) : false;
			$level  = 'terms' === $page ? 'WARN' : 'FAIL';
			$this->add( 'publish' === $status ? 'PASS' : $level, 'store', "WooCommerce {$page} page", $id > 0 ? "#{$id} {$status}" : 'not set' );
		}
		$this->add( 'ILS' === get_woocommerce_currency() ? 'PASS' : 'WARN', 'store', 'Currency', get_woocommerce_currency() );
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) : array();
		$this->add( $gateways ? 'PASS' : 'FAIL', 'store', 'Payment methods available', $gateways ? implode( ', ', $gateways ) : 'none' );
	}

	/**
	 * Legal pages, contact page, menus, leftovers of the page builder.
	 */
	private function content(): void {
		$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
		$this->add( $privacy && 'publish' === get_post_status( $privacy ) ? 'PASS' : 'FAIL', 'content', 'Privacy policy page set and published', $privacy ? "#{$privacy}" : 'not set' );

		$statement = $this->pages_with( '[' . Accessibility::SHORTCODE );
		$this->add( $statement ? 'PASS' : 'FAIL', 'content', 'Accessibility statement page (IS 5568)', $statement ? '#' . implode( ', #', $statement ) : 'no published page has [' . Accessibility::SHORTCODE . ']' );

		$templates = array(
			'page-templates/contact.php'    => 'Contact page uses the "Contact page" template',
			'page-templates/promotions.php' => 'Promotions page uses the "Promotions" template (products on sale + Sale category)',
			'page-templates/delivery.php'   => 'Delivery page uses the "Delivery" template (areas + prices from the shipping settings)',
		);
		foreach ( $templates as $template => $check ) {
			$page = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off CLI check.
					'meta_value'     => $template, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-off CLI check.
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'no_found_rows'  => true,
				)
			);
			$this->add( $page ? 'PASS' : 'WARN', 'content', $check, $page ? '#' . $page[0] : 'none (wp shevach-theme import)' );
		}

		$retired = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'meta_key'       => Redirects::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- one-off CLI check.
				'fields'         => 'ids',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
			)
		);
		$broken  = array_filter( $retired, static fn( $id ) => ! Redirects::target( (int) $id ) );
		$this->add( $broken ? 'WARN' : 'PASS', 'content', 'Retired pages redirect to a published page (301)', $broken ? 'no published target, or the target redirects too: #' . implode( ', #', $broken ) : count( $retired ) . ' redirects' );

		$areas = count( Settings::lines( 'delivery_areas' ) );
		$this->add( $areas ? 'PASS' : 'WARN', 'content', 'Delivery areas listed (Settings > Shevach)', $areas ? $areas . ' areas' : 'none: the delivery page shows no area list' );

		if ( class_exists( 'WC_Shipping_Zones' ) ) {
			$untitled = array();
			$zones    = \WC_Shipping_Zones::get_zones();
			$zones[]  = array( 'zone_id' => 0 );
			foreach ( $zones as $zone ) {
				foreach ( \WC_Shipping_Zones::get_zone( (int) $zone['zone_id'] )->get_shipping_methods( true ) as $method ) {
					if ( in_array( $method->id, array( 'flat_rate', 'free_shipping', 'local_pickup' ), true ) && '' === trim( (string) $method->get_option( Shipping::FIELD, '' ) ) ) {
						$untitled[] = $method->get_title();
					}
				}
			}
			$this->add( $untitled ? 'WARN' : 'PASS', 'content', 'Shipping methods have a Hebrew title', $untitled ? 'missing: ' . implode( ', ', $untitled ) . ' (WooCommerce > Settings > Shipping)' : 'all' );
		}

		$locations = (array) get_nav_menu_locations();
		$missing   = array();
		foreach ( array_keys( get_registered_nav_menus() ) as $location ) {
			if ( empty( $locations[ $location ] ) || ! wp_get_nav_menu_object( (int) $locations[ $location ] ) ) {
				$missing[] = $location;
			}
		}
		$this->add( $missing ? 'WARN' : 'PASS', 'content', 'Menus assigned to every location', $missing ? 'missing: ' . implode( ', ', $missing ) : count( $locations ) . ' locations' );

		$builder = $this->pages_with( 'elementor-' );
		$this->add( $builder ? 'WARN' : 'PASS', 'content', 'No page-builder markup left in published pages', $builder ? 'pages #' . implode( ', #', $builder ) . ' (wp shevach-theme import, or rewrite)' : 'none' );
	}

	/**
	 * Shevach settings the visitor sees.
	 */
	private function settings(): void {
		$need  = array(
			'phone'        => 'Phone',
			'email'        => 'Public email',
			'address_en'   => 'Address (English)',
			'address_he'   => 'Address (Hebrew)',
			'hours_en'     => 'Opening hours (English)',
			'hours_he'     => 'Opening hours (Hebrew)',
			'a11y_name'    => 'Accessibility coordinator name',
			'a11y_updated' => 'Accessibility statement date',
		);
		$empty = array();
		foreach ( $need as $key => $label ) {
			if ( '' === trim( (string) Settings::get( $key ) ) ) {
				$empty[] = $label;
			}
		}
		$this->add( $empty ? 'WARN' : 'PASS', 'settings', 'Settings > Shevach filled in', $empty ? 'empty: ' . implode( ', ', $empty ) : 'all set' );
		$home = get_option( 'shevach_home', array() );
		$this->add( is_array( $home ) && $home ? 'PASS' : 'WARN', 'settings', 'Homepage options saved', is_array( $home ) && $home ? count( $home ) . ' fields' : 'not saved (defaults shown)' );
	}

	/**
	 * Hebrew: public or not, translation coverage, WPML migration state.
	 */
	private function languages(): void {
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the WPML table name only; values are prepared.
		global $wpdb;
		$public = Settings::he_public();
		$this->add( 'PASS', 'languages', 'Hebrew site', $public ? 'public' : 'closed (admins can preview)' );

		// WooCommerce's own text on the Hebrew site and in Hebrew customer emails.
		$wc_he = file_exists( WP_LANG_DIR . '/plugins/woocommerce-he_IL.mo' ) || file_exists( WP_LANG_DIR . '/plugins/woocommerce-he_IL.l10n.php' );
		$this->add( $wc_he ? 'PASS' : 'WARN', 'languages', 'WooCommerce Hebrew translation installed', $wc_he ? 'yes' : 'missing: WooCommerce text stays English on /he/ and in Hebrew emails (Dashboard > Updates > Translations)' );

		$products = (int) wp_count_posts( 'product' )->publish;
		$missing  = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type = 'product' AND p.post_status = 'publish' AND ( m.meta_value IS NULL OR m.meta_value = '' )",
				'_shevach_he_title'
			)
		);
		$level    = $missing && $public ? 'WARN' : 'PASS';
		$this->add( $level, 'languages', 'Products with a Hebrew name', sprintf( '%d of %d', $products - $missing, $products ) );

		$table = $wpdb->prefix . 'icl_translations';
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->add( 'PASS', 'languages', 'WPML data', 'none' );
			return;
		}
		$pending = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} s JOIN {$table} t ON t.trid = s.trid AND t.language_code = 'he' AND t.element_type = s.element_type
				JOIN {$wpdb->posts} p ON p.ID = t.element_id
				WHERE s.language_code = 'en' AND s.element_type IN ('post_product', 'post_page', 'post_post', 'post_product_variation')
				AND p.post_status NOT IN ('trash', 'auto-draft') AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = s.element_id AND m.meta_key = %s
				)",
				'_shevach_wpml_he_id'
			)
		);
		$copies  = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT COUNT(*) FROM {$table} t JOIN {$wpdb->posts} p ON p.ID = t.element_id
			JOIN {$table} s ON s.trid = t.trid AND s.language_code = 'en' AND s.element_type = t.element_type
			WHERE t.language_code = 'he' AND t.element_type IN ('post_product', 'post_page', 'post_post', 'post_product_variation')
			AND p.post_status NOT IN ('trash', 'auto-draft')"
		);
		$this->add( $pending ? 'FAIL' : 'PASS', 'languages', 'WPML translations migrated', $pending ? "{$pending} not migrated: wp shevach wpml migrate" : 'all' );
		$this->add( $copies ? 'FAIL' : 'PASS', 'languages', 'WPML Hebrew copies retired', $copies ? "{$copies} still published: wp shevach wpml cleanup" : 'none left' );
		// phpcs:enable
	}

	/**
	 * Search engines: open on production, closed elsewhere.
	 *
	 * @param bool $production Production environment.
	 */
	private function visibility( bool $production ): void {
		$open = '1' === (string) get_option( 'blog_public' );
		if ( $production ) {
			$this->add( $open ? 'PASS' : 'FAIL', 'seo', 'Search engines allowed (production)', $open ? 'yes' : 'Settings > Reading blocks them' );
		} else {
			$this->add( $open ? 'WARN' : 'PASS', 'seo', 'Search engines blocked (not production)', $open ? 'staging is indexable' : 'blocked' );
		}
		$structure = (string) get_option( 'permalink_structure' );
		$this->add( '' !== $structure ? 'PASS' : 'FAIL', 'seo', 'Pretty permalinks', '' !== $structure ? $structure : 'plain (?p=)' );
	}

	/**
	 * Published pages whose content contains a string.
	 *
	 * @param string $needle Text.
	 * @return array<int, int> Page IDs.
	 */
	private function pages_with( string $needle ): array {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID LIMIT 20",
					'%' . $wpdb->esc_like( $needle ) . '%'
				)
			)
		);
	}

	/**
	 * Add a result row.
	 *
	 * @param string $status PASS, WARN or FAIL.
	 * @param string $area   Area.
	 * @param string $check  What is checked.
	 * @param string $detail Found value.
	 */
	private function add( string $status, string $area, string $check, string $detail ): void {
		$this->rows[] = array(
			'status' => $status,
			'area'   => $area,
			'check'  => $check,
			'detail' => $detail,
		);
	}
}
