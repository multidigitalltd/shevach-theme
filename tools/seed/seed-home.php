<?php
/**
 * Seed the LOCAL dev site with the live homepage content, header/footer data and menus.
 *
 * Images must already be in wp-content/uploads at their live paths (see docs/dev-setup.md).
 * Usage: wp eval-file tools/seed/seed-home.php --allow-root
 *
 * @package Shevach\Tools
 */

// phpcs:disable -- Dev-only CLI script.

if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() ) {
	exit( "Local environment only.\n" );
}

require_once ABSPATH . 'wp-admin/includes/image.php';

/** Register an uploads file as an attachment (idempotent). */
$att = static function ( string $rel ): int {
	$uploads = wp_get_upload_dir();
	$file    = $uploads['basedir'] . '/' . $rel;
	if ( ! file_exists( $file ) ) {
		WP_CLI::warning( "missing $rel" );
		return 0;
	}
	$found = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'meta_key'    => '_wp_attached_file',
			'meta_value'  => $rel,
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	$type = wp_check_filetype( $file, array_merge( get_allowed_mime_types(), array( 'svg' => 'image/svg+xml' ) ) );
	$id   = wp_insert_attachment(
		array(
			'post_mime_type' => $type['type'],
			'post_title'     => pathinfo( $file, PATHINFO_FILENAME ),
			'post_status'    => 'inherit',
		),
		$file
	);
	if ( 'image/svg+xml' !== $type['type'] ) {
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	}
	return (int) $id;
};
$term = static fn( string $path ): int => (int) ( get_term_by( 'slug', basename( $path ), 'product_cat' )->term_id ?? 0 );

// --- Business details (plugin settings) -----------------------------------------
$settings = (array) get_option( 'shevach_core_settings', array() );
update_option(
	'shevach_core_settings',
	array_merge(
		$settings,
		array(
			'phone'      => '02-5811286',
			'email'      => 'shevachfruitstore358@gmail.com',
			'address_en' => '5 Ma’avor HaMitla St., Jerusalem',
			'address_he' => 'מעבר המיתלה 5, ירושלים',
			'map_url'    => 'https://waze.com/ul?q=5%20Ma%E2%80%99avor%20HaMitla%20St.,%20Jerusalem&z=10&navigate=yes',
			'whatsapp'   => '972556894771',
		)
	)
);
$privacy = get_page_by_path( 'privacy-policy' );
if ( $privacy ) {
	wp_update_post( array( 'ID' => $privacy->ID, 'post_status' => 'publish' ) );
	update_option( 'wp_page_for_privacy_policy', $privacy->ID );
}
update_option( 'woocommerce_price_num_decimals', 2 );

// --- Logo ------------------------------------------------------------------------
set_theme_mod( 'custom_logo', $att( '2024/11/Asset-3-1.svg' ) );

// --- Rail icons + category order (live order) -------------------------------------
$rail = array(
	'fruit'                => '2026/11/icon-fruit.svg',
	'vegetables'           => '2026/11/icon-vegetables.svg',
	'shabbos'              => '2026/11/icon-shabbos.svg',
	'platters'             => '2026/11/icon-platters.svg',
	'baking-pantry-basics' => '2026/11/icon-pantry.svg',
	'dairy-eggs'           => '2026/11/icon-dairy.svg',
	'deli-meat'            => '2026/11/icon-deli.svg',
	'acai-sushi-salads'    => '2026/11/icon-acai.svg',
	'freezer'              => '2026/12/icon-freezer.svg',
);
$order = 0;
foreach ( $rail as $slug => $icon ) {
	$id = $term( $slug );
	if ( $id ) {
		update_term_meta( $id, '_shevach_rail_icon', $att( $icon ) );
		update_term_meta( $id, 'order', ++$order );
	}
}
$he_names = array( 'sale' => 'מבצעים' );
foreach ( array( 'sale', 'uncategorized' ) as $slug ) {
	if ( $id = $term( $slug ) ) {
		update_term_meta( $id, 'order', ++$order );
	}
}

// --- Menus ---------------------------------------------------------------------
$menu = static function ( string $name, array $pages ): int {
	$existing = wp_get_nav_menu_object( $name );
	if ( $existing ) {
		wp_delete_nav_menu( $existing->term_id );
	}
	$id = wp_create_nav_menu( $name );
	foreach ( $pages as $slug => $title ) {
		$page = get_page_by_path( $slug );
		if ( $page ) {
			wp_update_nav_menu_item(
				$id,
				0,
				array(
					'menu-item-object-id' => $page->ID,
					'menu-item-object'    => 'page',
					'menu-item-type'      => 'post_type',
					'menu-item-title'     => $title,
					'menu-item-status'    => 'publish',
				)
			);
		}
	}
	return $id;
};
$locations           = (array) get_theme_mod( 'nav_menu_locations', array() );
$locations['top']    = $menu( 'Top EN', array( 'about-us' => 'About Us', 'contact-us' => 'Contact Us' ) );
$locations['top_he'] = $menu( 'Top HE', array( 'about-us' => 'אודות', 'delivery' => 'משלוחים', 'contact-us' => 'צרו קשר' ) );
set_theme_mod( 'nav_menu_locations', $locations );

// --- Homepage ------------------------------------------------------------------
// The same data the theme imports on activation (theme/shevach-theme/import/home.php).
$build = require get_template_directory() . '/import/home.php';
$home  = $build( $att, $term );

update_option( 'shevach_home', shevach_theme_sanitize_home( $home ), true );
shevach_theme_flush_category_tree();
WP_CLI::success( 'Homepage, menus, rail icons and business details seeded.' );
