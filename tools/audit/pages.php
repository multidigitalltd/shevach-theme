<?php
/**
 * The pages the runtime audit visits: one of each page type, in English and Hebrew.
 * LOCAL ONLY. Usage: wp eval-file tools/audit/pages.php > pages.json
 *
 * @package Shevach
 */

// phpcs:disable -- Dev-only audit helper.

use Shevach\Core\I18n\Language;

$by_slug = static fn( string $slug ): int => (int) ( get_page_by_path( $slug )->ID ?? 0 );

// A top category with sub-categories and more than one page of products.
$cats = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => 1 ) );
$cat  = $cats[0] ?? null;
$subs = $cat ? get_terms( array( 'taxonomy' => 'product_cat', 'parent' => $cat->term_id, 'hide_empty' => true, 'number' => 1 ) ) : array();
$simple   = wc_get_products( array( 'type' => 'simple', 'status' => 'publish', 'limit' => 1, 'stock_status' => 'instock', 'return' => 'ids' ) );
$variable = wc_get_products( array( 'type' => 'variable', 'status' => 'publish', 'limit' => 1, 'return' => 'ids' ) );

$list = array(
	array( 'home', 'public', static fn() => home_url( '/' ) ),
	array( 'shop', 'public', static fn() => get_permalink( wc_get_page_id( 'shop' ) ) ),
	array( 'category', 'public', static fn() => $cat ? get_term_link( $cat ) : '' ),
	array( 'category page 2', 'public', static fn() => $cat ? trailingslashit( get_term_link( $cat ) ) . 'page/2/' : '' ),
	array( 'sub-category', 'public', static fn() => $subs ? get_term_link( $subs[0] ) : '' ),
	array( 'product (simple)', 'public', static fn() => $simple ? get_permalink( $simple[0] ) : '' ),
	array( 'product (variable)', 'public', static fn() => $variable ? get_permalink( $variable[0] ) : '' ),
	array( 'search', 'public', static fn() => add_query_arg( array( 's' => 'apple', 'post_type' => 'product' ), home_url( '/' ) ) ),
	array( 'about', 'public', static fn() => get_permalink( $by_slug( 'about-us' ) ) ),
	array( 'contact', 'public', static fn() => get_permalink( $by_slug( 'contact-us' ) ) ),
	array( 'accessibility', 'public', static fn() => get_permalink( $by_slug( 'accessibility' ) ) ),
	array( 'privacy', 'public', static fn() => get_permalink( (int) get_option( 'wp_page_for_privacy_policy' ) ?: $by_slug( 'privacy-policy' ) ) ),
	array( 'promotions', 'public', static fn() => function_exists( 'shevach_theme_promotions_page' ) && shevach_theme_promotions_page() ? get_permalink( shevach_theme_promotions_page() ) : '' ),
	array( 'delivery', 'public', static fn() => function_exists( 'shevach_theme_delivery_page' ) && shevach_theme_delivery_page() ? get_permalink( shevach_theme_delivery_page() ) : '' ),
	array( '404', '404', static fn() => home_url( '/no-such-page-audit/' ) ),
	array( 'cart (empty)', 'cart', static fn() => wc_get_cart_url() ),
	array( 'cart (with product)', 'cart', static fn() => wc_get_cart_url(), $simple[0] ?? 0 ),
	array( 'checkout (with product)', 'checkout', static fn() => wc_get_checkout_url(), $simple[0] ?? 0 ),
	array( 'my account (login)', 'account', static fn() => get_permalink( wc_get_page_id( 'myaccount' ) ) ),
);

$out = array();
foreach ( array( 'en', 'he' ) as $lang ) {
	foreach ( $list as $row ) {
		$url = Language::run_in( $lang, $row[2] );
		if ( ! is_string( $url ) || '' === $url ) {
			continue;
		}
		if ( 'he' === $lang && '404' === $row[1] ) {
			$url = home_url( '/he/no-such-page-audit/' );
		}
		$page = array(
			'name' => $row[0],
			'url'  => $url,
			'kind' => $row[1],
			'lang' => $lang,
		);
		if ( ! empty( $row[3] ) ) {
			$page['addToCart'] = (int) $row[3];
		}
		$out[] = $page;
	}
}
echo wp_json_encode( $out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );
