<?php
/**
 * Checkout rules that lived in Code Snippets on the live site (snippets 15, 128 and 129):
 *
 * - Neighborhoods: Jerusalem neighborhoods as Israel's "states", with the same codes, so the
 *   shipping zones and the saved addresses and orders keep working. The field is required and
 *   named "Neighborhood"; the postcode is optional (the snippet filled a fake 0000000 instead).
 * - Minimum order: from Settings > Shevach, checked on the cart, the checkout and the order.
 * - Store pickup: a "Home delivery / Store pickup" choice above the address. Pickup hides the
 *   address fields; the server accepts a pickup order without an address only when the chosen
 *   rate really is local pickup for the whole cart.
 *
 * Each rule stands down while its snippet is still active, so turning the snippet off in Code
 * Snippets is the switch: nothing runs twice.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use Shevach\Core\I18n\Language;
use Shevach\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout rules.
 */
final class Checkout {

	/**
	 * Default neighborhood list: code | English | Hebrew. The codes and English names are the
	 * live snippet's; the shipping zones on the live site use these codes.
	 */
	public const NEIGHBORHOODS = "IL_CUSTOM24 | Ma'alot Dafna | מעלות דפנה\n"
		. "IL_CUSTOM23 | Ramat Eshkol | רמת אשכול\n"
		. "IL_CUSTOM34 | Arzei HaBira | ארזי הבירה\n"
		. "IL_CUSTOM17 | Ezrat Torah | עזרת תורה\n"
		. "IL_CUSTOM31 | Matersdorf | מטרסדורף\n"
		. "IL_CUSTOM20 | Ramat Shlomo | רמת שלמה\n"
		. "IL_CUSTOM19 | Romema | רוממה\n"
		. "IL_CUSTOM21 | Sanhedria | סנהדריה\n"
		. "IL_CUSTOM22 | Sanhedria Murchevet | סנהדריה המורחבת\n"
		. "IL_CUSTOM25 | Shmuel HaNavi | שמואל הנביא\n"
		. "IL_CUSTOM18 | Sorotzkin | סורוצקין\n"
		. "IL_CUSTOM5 | Baka | בקעה\n"
		. "IL_CUSTOM32 | Bar Ilan Area | אזור בר אילן\n"
		. "IL_CUSTOM15 | Bayit VeGan | בית וגן\n"
		. "IL_CUSTOM8 | Beit HaKerem | בית הכרם\n"
		. "IL_CUSTOM26 | Bucharim | הבוכרים\n"
		. "IL_CUSTOM38 | French Hill | הגבעה הצרפתית\n"
		. "IL_CUSTOM4 | German Colony | המושבה הגרמנית\n"
		. "IL_CUSTOM28 | Geula | גאולה\n"
		. "IL_CUSTOM33 | Givat Moshe | גבעת משה\n"
		. "IL_CUSTOM11 | Givat Shaul | גבעת שאול\n"
		. "IL_CUSTOM14 | Har Nof | הר נוף\n"
		. "IL_CUSTOM6 | Katamon | קטמון\n"
		. "IL_CUSTOM30 | Kerem Avraham | כרם אברהם\n"
		. "IL_CUSTOM12 | Malha | מלחה\n"
		. "IL_CUSTOM29 | Meah Shearim | מאה שערים\n"
		. "IL_CUSTOM16 | Mekor Baruch | מקור ברוך\n"
		. "IL_CUSTOM7 | Nachlaot | נחלאות\n"
		. "IL_CUSTOM39 | Ramot | רמות\n"
		. "IL_CUSTOM2 | Rehavia | רחביה\n"
		. "IL_CUSTOM1223 | School | School\n"
		. "IL_CUSTOM35 | Shikun Chabad | שיכון חב\"ד\n"
		. "IL_CUSTOM3 | Talbiya | טלביה\n"
		. "IL_CUSTOM27 | Zichron Moshe | זכרון משה\n"
		. "IL_CUSTOM43 | Arnona | ארנונה\n"
		. "IL_CUSTOM45 | Beit Safafa | בית צפפה\n"
		. "IL_CUSTOM40 | East Talpiot | תלפיות מזרח\n"
		. "IL_CUSTOM13 | Gilo | גילה\n"
		. "IL_CUSTOM41 | Har Homa | הר חומה\n"
		. "IL_CUSTOM9 | Kiryat HaYovel | קריית היובל\n"
		. "IL_CUSTOM10 | Kiryat Menachem | קריית מנחם\n"
		. "IL_CUSTOM47 | Mamila | ממילא\n"
		. "IL_CUSTOM36 | Neve Yaakov | נווה יעקב\n"
		. "IL_CUSTOM37 | Pisgat Ze'ev | פסגת זאב\n"
		. "IL_CUSTOM42 | Talpiot | תלפיות\n"
		. "IL_CUSTOM46 | Giv'at Ze'ev | גבעת זאב\n"
		. 'IL_CUSTOM44 | Givat HaMatos | גבעת המטוס';

	/**
	 * Posted field with the shopper's choice (delivery|pickup).
	 */
	public const MODE_FIELD = 'shevach_delivery_mode';

	/**
	 * Address fields (after billing_ / shipping_) that pickup does not need. Some are the
	 * live site's own checkout fields; billing_city holds the delivery recipient's phone there.
	 */
	private const ADDRESS = array( 'state', 'address_1', 'address_2', 'street_number', 'apt', 'floor', 'entrance', 'elevator', 'city', 'postcode' );

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_states', array( self::class, 'states' ), 20 );
		add_filter( 'woocommerce_get_country_locale', array( self::class, 'country_locale' ), 20 );
		add_filter( 'woocommerce_shipping_calculator_enable_postcode', array( self::class, 'calculator_postcode' ) );
		add_action( 'woocommerce_check_cart_items', array( self::class, 'minimum' ) );
		add_filter( 'option_woocommerce_shipping_cost_requires_address', array( self::class, 'show_rates' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'prepare' ), 9999 );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'verify' ), 9999, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ), 20 );
	}

	/**
	 * Whether the live site's snippet for a rule is still running (Code Snippets).
	 *
	 * @param string $rule neighborhoods|pickup|minimum.
	 */
	public static function snippet_active( string $rule ): bool {
		switch ( $rule ) {
			case 'neighborhoods':
				return function_exists( 'kt_jerusalem_neighborhoods' );
			case 'pickup':
				return class_exists( 'MD_Shevach_Pickup_V1', false );
			case 'minimum':
				return function_exists( 'site_minimum_order_amount' );
		}
		return false;
	}

	/**
	 * The neighborhood list from the settings: code => [ en, he ].
	 *
	 * @return array<string, array{en: string, he: string}>
	 */
	public static function neighborhoods(): array {
		$list = array();
		foreach ( Settings::lines( 'neighborhoods' ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$code  = strtoupper( (string) ( $parts[0] ?? '' ) );
			$en    = (string) ( $parts[1] ?? '' );
			if ( ! preg_match( '/^[A-Z0-9_-]{1,40}$/', $code ) || '' === $en ) {
				continue;
			}
			$he            = (string) ( $parts[2] ?? '' );
			$list[ $code ] = array(
				'en' => $en,
				'he' => '' === $he ? $en : $he,
			);
		}
		return $list;
	}

	/**
	 * Whether the neighborhood rule is ours to run.
	 */
	private static function neighborhoods_on(): bool {
		return ! self::snippet_active( 'neighborhoods' ) && array() !== self::neighborhoods();
	}

	/**
	 * Israel's states: the neighborhoods, named in the current language.
	 *
	 * WooCommerce caches the list per locale, so the name follows the locale.
	 *
	 * @param mixed $states States by country.
	 * @return mixed
	 */
	public static function states( $states ) {
		if ( ! is_array( $states ) || ! self::neighborhoods_on() ) {
			return $states;
		}
		$lang         = str_starts_with( (string) get_locale(), 'he' ) ? 'he' : 'en';
		$states['IL'] = is_array( $states['IL'] ?? null ) ? $states['IL'] : array();
		foreach ( self::neighborhoods() as $code => $names ) {
			$states['IL'][ $code ] = $names[ $lang ];
		}
		return $states;
	}

	/**
	 * Israel's address form: the neighborhood shown and required, the postcode optional.
	 *
	 * @param mixed $locale Address rules by country.
	 * @return mixed
	 */
	public static function country_locale( $locale ) {
		if ( ! is_array( $locale ) || ! self::neighborhoods_on() ) {
			return $locale;
		}
		$il             = is_array( $locale['IL'] ?? null ) ? $locale['IL'] : array();
		$il['state']    = array_merge(
			is_array( $il['state'] ?? null ) ? $il['state'] : array(),
			array(
				'required' => true,
				'hidden'   => false,
				'label'    => __( 'Neighborhood', 'shevach-core' ),
			)
		);
		$il['postcode'] = array_merge( is_array( $il['postcode'] ?? null ) ? $il['postcode'] : array(), array( 'required' => false ) );
		$locale['IL']   = $il;
		return $locale;
	}

	/**
	 * The cart's delivery calculator asks for the neighborhood, not a postcode.
	 *
	 * @param mixed $enabled Whether the calculator shows the postcode.
	 * @return mixed
	 */
	public static function calculator_postcode( $enabled ) {
		return self::neighborhoods_on() ? false : $enabled;
	}

	/**
	 * The minimum order amount (before delivery), 0 when off.
	 */
	public static function minimum_amount(): float {
		return max( 0.0, (float) Settings::get( 'min_order' ) );
	}

	/**
	 * Below the minimum: an error on the cart and the checkout, and the order is refused.
	 */
	public static function minimum(): void {
		$minimum = self::minimum_amount();
		if ( $minimum <= 0 || self::snippet_active( 'minimum' ) || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		// The products as the shopper sees them: before delivery and coupons, as the snippet did.
		$subtotal = round( (float) WC()->cart->get_displayed_subtotal(), wc_get_price_decimals() );
		if ( $subtotal >= $minimum ) {
			return;
		}
		// Plain text: the same message reads correctly in the classic and the block cart.
		$price = static fn( float $amount ): string => html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
		wc_add_notice(
			sprintf(
				/* translators: 1: minimum order amount, 2: current cart subtotal, 3: amount still missing. */
				__( 'The minimum order is %1$s (not including delivery). Your cart comes to %2$s: add %3$s more.', 'shevach-core' ),
				$price( $minimum ),
				$price( $subtotal ),
				$price( $minimum - $subtotal )
			),
			'error'
		);
	}

	/**
	 * Show the delivery rates on the checkout before the address is complete, so pickup can be
	 * chosen first. Only for the checkout page and its requests; no setting is saved.
	 *
	 * @param mixed $value Option value (yes|no).
	 * @return mixed
	 */
	public static function show_rates( $value ) {
		if ( self::snippet_active( 'pickup' ) ) {
			return $value;
		}
		if ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT ) {
			return 'no';
		}
		if ( did_action( 'wp' ) && function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url() && ! is_admin() ) {
			return 'no';
		}
		return $value;
	}

	/**
	 * The chosen local pickup rate (local_pickup:N) when it is the only package's choice.
	 *
	 * @param array<string, mixed> $data Posted checkout data.
	 */
	private static function pickup_id( array $data ): string {
		$ids = $data['shipping_method'] ?? array();
		if ( ! is_array( $ids ) || 1 !== count( $ids ) || ! is_string( $ids[0] ?? null ) ) {
			return '';
		}
		return preg_match( '/^local_pickup:[0-9]+$/D', $ids[0] ) ? $ids[0] : '';
	}

	/**
	 * Pickup order: leave the address out instead of saving blanks over the customer's saved
	 * address. The session still knows the zone for the rate.
	 *
	 * @param mixed $data Posted checkout data.
	 * @return mixed
	 */
	public static function prepare( $data ) {
		if ( ! is_array( $data ) || self::snippet_active( 'pickup' ) || '' === self::pickup_id( $data ) ) {
			return $data;
		}
		foreach ( self::ADDRESS as $suffix ) {
			unset( $data[ 'billing_' . $suffix ], $data[ 'shipping_' . $suffix ] );
		}
		$data['ship_to_different_address'] = false;
		if ( empty( $data['billing_country'] ) ) {
			$data['billing_country'] = 'IL';
		}
		$data['shipping_country'] = $data['billing_country'];
		return $data;
	}

	/**
	 * Only a real local pickup rate for the whole cart may skip the address.
	 *
	 * @param mixed $data   Posted checkout data.
	 * @param mixed $errors Errors.
	 */
	public static function verify( $data, $errors ): void {
		if ( ! is_array( $data ) || ! $errors instanceof \WP_Error || self::snippet_active( 'pickup' ) ) {
			return;
		}
		$id = self::pickup_id( $data );
		// WooCommerce checked the checkout nonce before it validates the order.
		$mode = isset( $_POST[ self::MODE_FIELD ] ) && is_string( $_POST[ self::MODE_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::MODE_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $id && 'pickup' !== $mode ) {
			return;
		}
		$packages = WC()->shipping()->get_packages();
		$chosen   = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		$rate     = $packages[0]['rates'][ $id ] ?? null;
		if ( '' === $id || 'delivery' === $mode || 1 !== count( $packages ) || ( $chosen[0] ?? '' ) !== $id
			|| ! $rate instanceof \WC_Shipping_Rate || 'local_pickup' !== $rate->get_method_id() ) {
			$errors->add( 'shevach_delivery_mode', __( 'Please choose an available delivery method again. For delivery, choose a neighborhood we deliver to.', 'shevach-core' ) );
		}
	}

	/**
	 * The choice's settings and words, for the checkout script.
	 */
	public static function assets(): void {
		if ( self::snippet_active( 'pickup' ) || ! wp_script_is( 'shevach-checkout', 'enqueued' ) ) {
			return;
		}
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() || ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return;
		}
		$he      = 'he' === Language::current();
		$address = (string) Settings::get( $he ? 'address_he' : 'address_en' );
		$config  = array(
			'name'   => self::MODE_FIELD,
			'fields' => self::ADDRESS,
			'words'  => array(
				'legend'   => __( 'Delivery method', 'shevach-core' ),
				'delivery' => __( 'Home delivery', 'shevach-core' ),
				'pickup'   => __( 'Store pickup', 'shevach-core' ),
				'address'  => $address,
				'hint'     => __( 'Choose a neighborhood we deliver to, to see the delivery options.', 'shevach-core' ),
			),
		);
		wp_add_inline_script( 'shevach-checkout', 'window.shevachPickup=' . wp_json_encode( $config ) . ';', 'before' );
	}
}
