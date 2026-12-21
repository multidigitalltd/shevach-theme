<?php
/**
 * LOCAL seed for phase 6: business details used by the contact page and the accessibility
 * statement (taken from the live site's public pages), then the clean page content.
 *
 * Usage: wp eval-file tools/seed/seed-content.php --allow-root
 *
 * @package Shevach\Tools
 */

// phpcs:disable -- Dev-only CLI script.

if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() ) {
	exit( "Local environment only.\n" );
}

$settings = (array) get_option( 'shevach_core_settings', array() );
$settings = array_merge(
	$settings,
	array(
		'mobile'         => '055-6894771',
		'hours_en'       => "Sunday–Thursday: 8:00–20:00\nFriday: 8:00–14:00",
		'hours_he'       => "ראשון–חמישי: 08:00–20:00\nשישי: 08:00–14:00",
		'a11y_updated'   => gmdate( 'Y-m-d' ),
		// From the live statement (26.05.2025). The coordinator's name is still to come from the client.
		'a11y_store_en'  => "Accessible entrance – yes\nAccessible door – yes\nParking nearby – yes\nDisabled parking – yes\nAccessible service counter – yes\nAccessible toilets – no\nHearing loop – no",
		'a11y_store_he'  => "כניסה נגישה – כן\nדלת נגישה – כן\nחניה בקרבת מקום – כן\nחניית נכים – כן\nעמדת שירות נגישה – כן\nשירותי נכים – לא\nלולאת השראה – לא",
		'a11y_except_en' => '',
		'a11y_except_he' => '',
		// The live site's delivery-area list (its /search-adress/ page and the unused popup).
		'delivery_areas' => "רמת אשכול - Ramat Eshkol\nסורצקין - Sorotzkin\nרוממה - Romema\nשערי חסד - Sha'arei Chesed\nרובע - Harova\nטלביה - Talbiyeh\nבקעה - Baka\nרחביה - Rehavia\nהגבעה הצרפתית - Givat HaTzarfatit\nרמת שלמה - Ramat Shlomo\nרמות - Ramot\nבית וגן - Bayit Vegan\nהר נוף - Har Nof\nגבעת שאול - Givat Shaul\nארמון הנציב - Armon Hanatziv\nתלפיות - Talpiot",
	)
);
update_option( 'shevach_core_settings', $settings );
WP_CLI::log( 'Business details and accessibility statement settings saved.' );

// The About artwork: local WordPress blocks outside HTTP, so fetch it with curl once.
$art = 'https://shevachfruitstore.co.il/wp-content/uploads/2026/01/Group-470712-1.png';
if ( ! get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'meta_key' => '_shevach_source_url', 'meta_value' => $art ) ) ) {
	$tmp = get_temp_dir() . 'Group-470712-1.png';
	exec( 'curl -sf -A Mozilla/5.0 -o ' . escapeshellarg( $tmp ) . ' ' . escapeshellarg( $art ), $out, $code );
	if ( 0 === $code ) {
		$id = WP_CLI::runcommand( 'media import ' . escapeshellarg( $tmp ) . ' --porcelain', array( 'return' => true, 'launch' => false ) );
		update_post_meta( (int) $id, '_shevach_source_url', $art );
	} else {
		WP_CLI::warning( 'Could not download the About artwork.' );
	}
}

// Category images (the 404 page carousel shows categories that have one): live Store API, public.
exec( 'curl -sf -A Mozilla/5.0 ' . escapeshellarg( 'https://shevachfruitstore.co.il/wp-json/wc/store/v1/products/categories?per_page=100' ), $json, $code );
$imported = array();
foreach ( 0 === $code ? (array) json_decode( implode( '', $json ), true ) : array() as $cat ) {
	$term = get_term_by( 'slug', $cat['slug'] ?? '', 'product_cat' );
	$src  = $cat['image']['src'] ?? '';
	if ( ! $term || ! $src || (int) get_term_meta( $term->term_id, 'thumbnail_id', true ) ) {
		continue;
	}
	if ( ! isset( $imported[ $src ] ) ) {
		$tmp = get_temp_dir() . 'cat-' . md5( $src ) . '.' . pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_EXTENSION );
		exec( 'curl -sf -A Mozilla/5.0 -o ' . escapeshellarg( $tmp ) . ' ' . escapeshellarg( $src ), $out, $code );
		if ( 0 !== $code ) {
			continue;
		}
		$imported[ $src ] = (int) WP_CLI::runcommand( 'media import ' . escapeshellarg( $tmp ) . ' --porcelain', array( 'return' => true, 'launch' => false ) );
	}
	update_term_meta( $term->term_id, 'thumbnail_id', $imported[ $src ] );
}
WP_CLI::log( count( $imported ) . ' category images imported.' );
if ( function_exists( 'shevach_theme_flush_category_tree' ) ) {
	shevach_theme_flush_category_tree();
}

WP_CLI::runcommand( 'eval-file ' . escapeshellarg( dirname( __DIR__ ) . '/content/apply-pages.php' ), array( 'launch' => false ) );
