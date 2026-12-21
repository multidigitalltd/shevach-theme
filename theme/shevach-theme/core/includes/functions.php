<?php
/**
 * Public API for themes and templates.
 *
 * Themes should guard calls with function_exists() so they keep working without the plugin.
 *
 * @package Shevach\Core
 */

use Shevach\Core\Contact\Form;
use Shevach\Core\I18n\Language;
use Shevach\Core\Settings;
use Shevach\Core\I18n\Links;

defined( 'ABSPATH' ) || exit;

/**
 * Current language code ('en' or 'he').
 */
function shevach_lang(): string {
	return Language::current();
}

/**
 * Whether the current request is in Hebrew.
 */
function shevach_is_he(): bool {
	return Language::is_he();
}

/**
 * Pick the string for the current language.
 *
 * For short theme-option texts that are stored per language (e.g. banners).
 *
 * @param string $en English text.
 * @param string $he Hebrew text (falls back to English when empty).
 */
function shevach_pick( string $en, string $he ): string {
	return ( Language::is_he() && '' !== trim( $he ) ) ? $he : $en;
}

/**
 * URL of the current page in another language.
 *
 * @param string $lang Language code.
 */
function shevach_lang_url( string $lang ): string {
	return Links::current_url_in( $lang );
}

/**
 * Tracking tags (utm_*, gclid...) in the current request: forms that copy the query string
 * leave them out, so a cached page never carries one visitor's campaign to everyone.
 *
 * @return array<int, string>
 */
function shevach_request_tracking_params(): array {
	return Links::request_tracking_params();
}

/**
 * Items for a language switcher.
 *
 * @return array<int, array{code: string, label: string, name: string, url: string, current: bool, hreflang: string}>
 */
function shevach_language_switcher_items(): array {
	return Links::switcher_items();
}

/**
 * Business detail from Settings > Shevach (phone, email, address, map_url, whatsapp).
 *
 * "address" returns the address in the current language.
 *
 * @param string $key Detail key.
 */
function shevach_site_info( string $key ): string {
	if ( 'address' === $key ) {
		return shevach_pick( (string) Settings::get( 'address_en' ), (string) Settings::get( 'address_he' ) );
	}
	return (string) Settings::get( $key );
}

/**
 * Opening hours in the page language, one row per line (Hebrew falls back to English).
 *
 * @return array<int, string>
 */
function shevach_opening_hours(): array {
	$he = Language::is_he() ? Settings::lines( 'hours_he' ) : array();
	return $he ? $he : Settings::lines( 'hours_en' );
}

/**
 * Delivery areas from Settings > Shevach, one per line, as entered (both names on one line).
 *
 * @return array<int, string>
 */
function shevach_delivery_areas(): array {
	return Settings::lines( 'delivery_areas' );
}

/**
 * A shipping method's title in the current language (its "Title (Hebrew)" on Hebrew pages).
 *
 * @param WC_Shipping_Method $method Method instance.
 */
function shevach_shipping_method_title( WC_Shipping_Method $method ): string {
	return \Shevach\Core\I18n\Shipping::title( $method );
}

/**
 * Contact form HTML (escaped).
 *
 * @param array<string, mixed> $args Options, see Form::render().
 */
function shevach_contact_form( array $args = array() ): string {
	return Form::render( $args );
}

/**
 * Live search suggestions endpoint for the current language.
 */
function shevach_search_endpoint(): string {
	return \Shevach\Core\Search\Search::endpoint();
}

/**
 * Labels for a product (custom label, "-x%" sale, "Sold out"), in display order.
 *
 * @param WC_Product $product Product.
 * @return array<int, array{type: string, text: string, color: string}>
 */
function shevach_product_labels( WC_Product $product ): array {
	return \Shevach\Core\Store\Labels::for_product( $product );
}

/**
 * Whether the current page is the wishlist page.
 */
function shevach_is_wishlist(): bool {
	$id = \Shevach\Core\Wishlist\Wishlist::page_id();
	return $id && is_page( $id );
}
