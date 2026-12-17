<?php
/**
 * Hardening checks that need PHP access (LOCAL ONLY): unique Hebrew slugs, IPv6 rate-limit
 * unit, site-wide contact cap, tracking-parameter filter.
 * Usage: wp eval-file tools/audit/check-hardening.php
 *
 * @package Shevach
 */

// phpcs:disable -- Dev-only test script.

use Shevach\Core\Contact\Form;
use Shevach\Core\I18n\Links;
use Shevach\Core\I18n\Slugs;

$fail  = 0;
$check = static function ( bool $ok, string $name ) use ( &$fail ): void {
	WP_CLI::log( ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name );
	$fail += $ok ? 0 : 1;
};

// Unique Hebrew slugs.
$about   = get_page_by_path( 'about-us' );
$contact = get_page_by_path( 'contact-us' );
$he      = (string) get_post_meta( $about->ID, Slugs::POST_META, true );
$check( Slugs::unique_post_slug( $he, $about ) === $he, 'a page keeps its own Hebrew slug' );
$check( Slugs::unique_post_slug( $he, $contact ) === $he . '-2', 'another page cannot take it (gets -2)' );
$product = get_post( (int) wc_get_products( array( 'limit' => 1, 'return' => 'ids' ) )[0] );
$check( Slugs::unique_post_slug( $he, $product ) === $he, 'products are a separate URL space' );
$fruit = get_term_by( 'slug', 'fruit', 'product_cat' );
$veg   = get_term_by( 'slug', 'vegetables', 'product_cat' );
$fhe   = (string) get_term_meta( $fruit->term_id, Slugs::TERM_META, true );
$check( Slugs::unique_term_slug( $fhe, $veg->term_id, 'product_cat' ) === $fhe . '-2', 'a category cannot take another one\'s Hebrew slug' );
$check( Slugs::unique_term_slug( 'fruit', $veg->term_id, 'product_cat' ) === 'fruit', 'a native slug whose term has a Hebrew slug is free in Hebrew' );

// Contact rate limit: IPv6 per /64, IPv4 per address.
$network = new ReflectionMethod( Form::class, 'network' );
$check( $network->invoke( null, '2001:db8:1:2::1' ) === $network->invoke( null, '2001:db8:1:2:ffff::9' ), 'IPv6 addresses in one /64 share a counter' );
$check( $network->invoke( null, '2001:db8:1:2::1' ) !== $network->invoke( null, '2001:db8:1:3::1' ), 'different /64s count separately' );
$check( '203.0.113.7' === $network->invoke( null, '203.0.113.7' ), 'IPv4 counts per address' );

// Site-wide cap: one counter per clock hour.
$limit    = new ReflectionMethod( Form::class, 'within_rate_limit' );
$hour_key = 'shevach_cf_all_' . gmdate( 'YmdH' );
$last_key = 'shevach_cf_all_' . gmdate( 'YmdH', time() - HOUR_IN_SECONDS );
set_transient( $hour_key, 50, HOUR_IN_SECONDS );
$check( false === $limit->invoke( null ), 'site-wide cap (50/hour) blocks the next message' );
delete_transient( $hour_key );
set_transient( $last_key, 50, HOUR_IN_SECONDS );
$check( true === $limit->invoke( null ), 'messages from the previous hour do not count' );
delete_transient( $last_key );
delete_transient( $hour_key );

// Tracking parameters.
foreach ( array( 'utm_source', 'utm_campaign', 'gclid', 'fbclid', '_ga' ) as $param ) {
	$check( Links::is_tracking_param( $param ), "{$param} is a tracking tag" );
}
foreach ( array( 'orderby', 's', 'filters', 'min_price', 'paged' ) as $param ) {
	$check( ! Links::is_tracking_param( $param ), "{$param} is kept" );
}

if ( $fail ) {
	WP_CLI::halt( 1 );
}
