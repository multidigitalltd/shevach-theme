<?php
/**
 * LOCAL seed for phase 5: classic cart and checkout (as on the live site), Hebrew titles
 * and slugs for the store pages, Israel-only selling, a sample shipping zone and offline
 * test payments that stand in for PayPlus (which is configured on staging).
 *
 * Usage: wp eval-file tools/seed/seed-checkout.php --allow-root
 *
 * @package Shevach\Tools
 */

// phpcs:disable -- Dev-only CLI script.

if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() ) {
	exit( "Local environment only.\n" );
}

$pages = array(
	'cart'      => array( '[woocommerce_cart]', 'עגלת קניות', 'עגלת-קניות', 'Cart' ),
	'checkout'  => array( '[woocommerce_checkout]', 'תשלום', 'תשלום', 'Checkout' ),
	'myaccount' => array( '[woocommerce_my_account]', 'החשבון שלי', 'החשבון-שלי', 'My account' ),
);
foreach ( $pages as $key => list( $shortcode, $he_title, $he_slug, $title ) ) {
	$id = wc_get_page_id( $key );
	if ( $id <= 0 ) {
		continue;
	}
	// Classic shortcodes, like the live site: PayPlus, Iconic Delivery Slots and the
	// checkout field editor all hook into the classic templates.
	wp_update_post(
		array(
			'ID'           => $id,
			'post_title'   => $title,
			'post_content' => "<!-- wp:shortcode -->\n{$shortcode}\n<!-- /wp:shortcode -->",
		)
	);
	update_post_meta( $id, '_shevach_he_title', $he_title );
	update_post_meta( $id, '_shevach_he_slug', sanitize_title( $he_slug ) );
}

// Israel only.
update_option( 'woocommerce_default_country', 'IL' );
update_option( 'woocommerce_allowed_countries', 'specific' );
update_option( 'woocommerce_specific_allowed_countries', array( 'IL' ) );
update_option( 'woocommerce_ship_to_countries', '' );
update_option( 'woocommerce_store_city', 'Jerusalem' );

// Sample shipping zone (the real methods and delivery slots come from the live site on staging).
$zone_id = 0;
foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
	if ( 'Israel' === $zone['zone_name'] ) {
		$zone_id = (int) $zone['id'];
	}
}
if ( ! $zone_id ) {
	$zone = new WC_Shipping_Zone();
	$zone->set_zone_name( 'Israel' );
	$zone->add_location( 'IL', 'country' );
	$zone->save();
	$zone->add_shipping_method( 'flat_rate' );
	$zone->add_shipping_method( 'local_pickup' );
	$zone_id = $zone->get_id();
	foreach ( $zone->get_shipping_methods() as $method ) {
		$option = $method->get_instance_option_key();
		$values = (array) get_option( $option, array() );
		if ( 'flat_rate' === $method->id ) {
			$values = array_merge( $values, array( 'title' => 'Delivery', 'cost' => '30', 'tax_status' => 'none' ) );
		} else {
			$values = array_merge( $values, array( 'title' => 'Pickup from the store', 'cost' => '0', 'tax_status' => 'none' ) );
		}
		update_option( $option, $values );
	}
}
// Hebrew titles for the two methods (phase 11), also on a zone made by an earlier run.
foreach ( ( new WC_Shipping_Zone( $zone_id ) )->get_shipping_methods() as $method ) {
	$option = $method->get_instance_option_key();
	$values = (array) get_option( $option, array() );
	if ( empty( $values['shevach_title_he'] ) ) {
		$values['shevach_title_he'] = 'flat_rate' === $method->id ? 'משלוח' : 'איסוף עצמי מהחנות';
		update_option( $option, $values );
	}
}

// Offline test payments.
foreach ( array( 'cod', 'bacs' ) as $gateway ) {
	$settings            = (array) get_option( "woocommerce_{$gateway}_settings", array() );
	$settings['enabled'] = 'yes';
	update_option( "woocommerce_{$gateway}_settings", $settings );
}

// Local test coupon for tools/browser/test-checkout.js.
if ( ! wc_get_coupon_id_by_code( 'test10' ) ) {
	$coupon = new WC_Coupon();
	$coupon->set_code( 'test10' );
	$coupon->set_discount_type( 'percent' );
	$coupon->set_amount( 10 );
	$coupon->save();
}

flush_rewrite_rules( false );
WP_CLI::success( "Classic cart/checkout, Israel zone {$zone_id}, COD + bank transfer, coupon test10." );
