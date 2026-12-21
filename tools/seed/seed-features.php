<?php
/**
 * Local/staging seed for the phase 4 store features: a wishlist page (with its Hebrew
 * title and slug) and a sample product label. Safe to run again.
 *
 * Usage: wp eval-file tools/seed/seed-features.php
 *
 * @package Shevach\Core
 */

defined( 'WP_CLI' ) || exit;

$shevach_page = get_page_by_path( 'wishlist' );
$shevach_id   = $shevach_page ? $shevach_page->ID : wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Wishlist',
		'post_name'    => 'wishlist',
		'post_content' => '[shevach_wishlist]',
	)
);
update_post_meta( $shevach_id, '_shevach_he_title', 'רשימת משאלות' );
// Stored like the admin screen stores it (encoded), so /he/<slug>/ resolves.
update_post_meta( $shevach_id, '_shevach_he_slug', sanitize_title( 'רשימת-משאלות' ) );

$shevach_settings                  = (array) get_option( 'shevach_core_settings', array() );
$shevach_settings['wishlist_page'] = (int) $shevach_id;
update_option( 'shevach_core_settings', $shevach_settings );

$shevach_product = get_page_by_path( 'jacquet-burger-buns', OBJECT, 'product' );
if ( $shevach_product ) {
	update_post_meta( $shevach_product->ID, '_shevach_label_en', 'New' );
	update_post_meta( $shevach_product->ID, '_shevach_label_he', 'חדש' );
	update_post_meta( $shevach_product->ID, '_shevach_label_color', 'green' );
}
WP_CLI::success( "Wishlist page {$shevach_id}; sample label on jacquet-burger-buns." );
