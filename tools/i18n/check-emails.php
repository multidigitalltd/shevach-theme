<?php
/**
 * LOCAL CHECK (wp eval-file): customer emails follow the order language.
 *
 * Creates test orders, sends their emails (sent mail is captured, nothing leaves), and
 * records the language, direction, links and a translated string while each email renders.
 * Run twice by tools/test-emails.sh: as WP-CLI (front-end context) and as an admin screen.
 * Deletes the orders it made.
 *
 * @package Shevach\Core
 */

use Shevach\Core\I18n\Emails;
use Shevach\Core\I18n\Language;

defined( 'ABSPATH' ) || exit;

$context = in_array( 'admin', $args ?? array(), true ) ? 'admin' : 'cli';
if ( 'admin' === $context ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';
	set_current_screen( 'woocommerce_page_wc-orders' );
	wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 ) );
}

$fail  = 0;
$check = static function ( bool $ok, string $label ) use ( &$fail, $context ): void {
	if ( ! $ok ) {
		++$fail;
	}
	WP_CLI::log( ( $ok ? 'PASS' : 'FAIL' ) . "  [{$context}] {$label}" );
};

// The language of the store's emails (Settings > Shevach): English for checks 1-10, as before
// that setting existed; Hebrew, the default, for check 11.
$store_lang = 'en';
add_filter(
	'option_shevach_core_settings',
	static function ( $value ) use ( &$store_lang ) {
		$value                = is_array( $value ) ? $value : array();
		$value['store_email'] = $store_lang;
		return $value;
	}
);

// What each email looked like while it was rendered, and what was sent.
$seen = array();
add_action(
	'woocommerce_email_header',
	static function ( $heading, $email = null ) use ( &$seen ): void {
		if ( $email instanceof WC_Email ) {
			$seen[] = array(
				'id'      => $email->id,
				'locale'  => get_locale(),
				'rtl'     => is_rtl(),
				'lang'    => Language::current(),
				'account' => wc_get_page_permalink( 'myaccount' ),
				'string'  => __( 'Customer language:', 'shevach-core' ),
				'items'   => $email->object instanceof WC_Order ? array_values( array_map( static fn( $i ) => $i->get_name(), $email->object->get_items() ) ) : array(),
			);
		}
	},
	10,
	2
);
$sent = array();
add_filter(
	'pre_wp_mail',
	static function ( $short, $atts ) use ( &$sent ) {
		$sent[] = $atts;
		return true;
	},
	1,
	2
);
// Send every email now (no background queue), and make sure the ones we check are on.
add_filter( 'woocommerce_defer_transactional_emails', '__return_false' );
foreach ( array( 'new_order', 'customer_processing_order', 'customer_completed_order', 'customer_note', 'customer_review_request' ) as $id ) {
	add_filter( "woocommerce_email_enabled_{$id}", '__return_true' );
}

$product = wc_get_products( array( 'status' => 'publish', 'type' => 'simple', 'limit' => 1 ) )[0] ?? null;
$made    = array();
$order   = static function ( array $meta ) use ( $product, &$made ): WC_Order {
	$o = wc_create_order();
	if ( $product ) {
		$o->add_product( $product, 1 );
	}
	$o->set_billing_email( 'customer-' . wp_generate_password( 6, false ) . '@example.com' );
	$o->set_billing_first_name( 'Test' );
	foreach ( $meta as $key => $value ) {
		$o->update_meta_data( $key, $value );
	}
	$o->calculate_totals();
	$o->save();
	$made[] = $o->get_id();
	return $o;
};
$by_id = static function ( array $list, string $id ): ?array {
	foreach ( $list as $item ) {
		if ( $item['id'] === $id ) {
			return $item;
		}
	}
	return null;
};
$he_root  = home_url( '/' ) . 'he/';
$site_loc = get_option( 'WPLANG' ) ? get_option( 'WPLANG' ) : 'en_US';

// 1. Hebrew order: customer emails in Hebrew, the store's email in the site language.
$o    = $order( array( Emails::META => 'he' ) );
$seen = array();
$o->update_status( 'processing' );
$cust  = $by_id( $seen, 'customer_processing_order' );
$admin = $by_id( $seen, 'new_order' );
$check( null !== $cust && 'he_IL' === $cust['locale'], 'Hebrew order: processing email in he_IL' );
$check( null !== $cust && $cust['rtl'], 'Hebrew order: email is right-to-left' );
$check( null !== $cust && 'he' === $cust['lang'], 'Hebrew order: language engine in Hebrew while rendering' );
$check( null !== $cust && str_starts_with( (string) $cust['account'], $he_root ), 'Hebrew order: account link under /he/' );
$check( null !== $cust && 'שפת הלקוח:' === $cust['string'], 'Hebrew order: plugin strings translated' );
$check( null !== $admin && 'he_IL' !== $admin['locale'] && 'en' === $admin['lang'], 'Hebrew order: store email stays in the site language' );
$check( null !== $admin && ! str_starts_with( (string) $admin['account'], $he_root ), 'Hebrew order: store email links stay English' );

$seen = array();
$o->update_status( 'completed' );
$done = $by_id( $seen, 'customer_completed_order' );
$check( null !== $done && 'he_IL' === $done['locale'], 'Hebrew order: completed email in he_IL' );

$seen = array();
$o->add_order_note( 'Your order is on its way.', 1 );
$note = $by_id( $seen, 'customer_note' );
$check( null !== $note && 'he_IL' === $note['locale'], 'Hebrew order: customer note email in he_IL' );

// 2. Resend from the order screen.
$seen = array();
do_action( 'woocommerce_before_resend_order_emails', $o, 'customer_invoice' );
WC()->mailer()->customer_invoice( $o );
do_action( 'woocommerce_after_resend_order_email', $o, 'customer_invoice' );
$inv = $by_id( $seen, 'customer_invoice' );
$check( null !== $inv && 'he_IL' === $inv['locale'], 'Hebrew order: resent invoice in he_IL' );

// 3. English order.
$o    = $order( array( Emails::META => 'en' ) );
$seen = array();
$o->update_status( 'processing' );
$cust = $by_id( $seen, 'customer_processing_order' );
$check( null !== $cust && 'he_IL' !== $cust['locale'] && ! $cust['rtl'] && 'en' === $cust['lang'], 'English order: processing email in English, left-to-right' );
$check( null !== $cust && ! str_starts_with( (string) $cust['account'], $he_root ), 'English order: account link without /he/' );

// 4. Order from before the migration (WPML's meta).
$o    = $order( array( 'wpml_language' => 'he' ) );
$seen = array();
$o->update_status( 'processing' );
$cust = $by_id( $seen, 'customer_processing_order' );
$check( null !== $cust && 'he_IL' === $cust['locale'], 'WPML-era Hebrew order: processing email in he_IL' );

// 5. Order with no language: WooCommerce's default (no switch by us).
$o    = $order( array() );
$seen = array();
$o->update_status( 'processing' );
$cust = $by_id( $seen, 'customer_processing_order' );
$check( null !== $cust && 'he_IL' !== $cust['locale'], 'order without a language: default email language' );

// 6. Emails not about an order follow the page that sent them (switch_to stands in for a
// request to /he/). WooCommerce alone would send them in the site language.
$user_id = wp_insert_user(
	array(
		'user_login' => 'email-check-' . wp_generate_password( 6, false ),
		'user_email' => 'account-' . wp_generate_password( 6, false ) . '@example.com',
		'user_pass'  => wp_generate_password(),
		'role'       => 'customer',
	)
);
$user    = get_userdata( $user_id );
$mails   = WC()->mailer()->get_emails();
$account = static function () use ( $mails, $user, &$seen ): array {
	$seen = array();
	$mails['WC_Email_Customer_New_Account']->trigger( $user->ID, '', false );
	$mails['WC_Email_Customer_Reset_Password']->trigger( $user->user_login, 'test-key' );
	return $seen;
};
foreach ( array( 'he', 'en' ) as $page ) {
	Language::switch_to( $page );
	$list = $account();
	Language::restore();
	foreach ( array( 'customer_new_account' => 'new account', 'customer_reset_password' => 'password reset' ) as $id => $name ) {
		$item = $by_id( $list, $id );
		$want = 'he' === $page;
		$check( null !== $item && $want === ( 'he_IL' === $item['locale'] ) && $want === $item['rtl'], "{$name} email from a " . ( $want ? 'Hebrew' : 'English' ) . ' page: in ' . ( $want ? 'Hebrew' : 'English' ) );
	}
}
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $user_id );

// 7. A Hebrew checkout (switch_to stands in for the request to /he/): the customer's email in
// Hebrew, the store's "New order" still in the site language (WooCommerce alone would use Hebrew).
Language::switch_to( 'he' );
$o    = $order( array( Emails::META => 'he' ) );
$seen = array();
$o->update_status( 'processing' );
Language::restore();
$cust  = $by_id( $seen, 'customer_processing_order' );
$admin = $by_id( $seen, 'new_order' );
$check( null !== $cust && 'he_IL' === $cust['locale'], 'Hebrew checkout: customer email in he_IL' );
$check( null !== $admin && 'he_IL' !== $admin['locale'] && 'en' === $admin['lang'] && ! $admin['rtl'], 'Hebrew checkout: store email in the site language, left-to-right' );
$check( null !== $admin && ! str_starts_with( (string) $admin['account'], $he_root ), 'Hebrew checkout: store email links stay English' );
$check( 'en' === Language::current() && ! is_rtl(), 'Hebrew checkout: language restored after the emails' );

// 8. The review request (WooCommerce sends it days later, from the scheduler): in the order's language.
if ( isset( WC()->mailer()->get_emails()['WC_Email_Customer_Review_Request'] ) ) {
	$o = $order( array( Emails::META => 'he' ) );
	$o->update_status( 'completed' );
	$seen = array();
	do_action( 'woocommerce_send_review_request', $o->get_id() );
	$item = $by_id( $seen, 'customer_review_request' );
	$check( null !== $item && 'he_IL' === $item['locale'] && $item['rtl'], 'Hebrew order: review request email in he_IL' );
} else {
	WP_CLI::log( 'NOTE  no review request email in this WooCommerce version' );
}

// 9. Nested switches (Hebrew, then English inside it): back in Hebrew after the inner restore.
Language::switch_to( 'he' );
Language::switch_to( 'en' );
Language::restore();
$check( 'שפת הלקוח:' === __( 'Customer language:', 'shevach-core' ) && is_rtl(), 'nested switch: Hebrew strings and direction come back' );
Language::restore();

// 11. The store's emails in Hebrew (the default): Hebrew text and the products' Hebrew names,
// the store's own field first; the customer's email and the saved order keep their names.
$store_lang = 'he';
if ( $product ) {
	$en_name = $product->get_name();
	update_post_meta( $product->get_id(), '_shevach_he_title', 'שם בדיקה בעברית' );
	$o    = $order( array( Emails::META => 'en' ) );
	$seen = array();
	$o->update_status( 'processing' );
	$admin = $by_id( $seen, 'new_order' );
	$cust  = $by_id( $seen, 'customer_processing_order' );
	$check( null !== $admin && 'he_IL' === $admin['locale'] && 'he' === $admin['lang'] && $admin['rtl'], 'store email in Hebrew, right-to-left (English order)' );
	$check( null !== $admin && array( 'שם בדיקה בעברית' ) === $admin['items'], 'store email: the product\'s Hebrew name' );
	$check( null !== $cust && 'he_IL' !== $cust['locale'] && array( $en_name ) === $cust['items'], 'English customer email keeps the English name' );
	$check( $en_name === current( wc_get_order( $o->get_id() )->get_items() )->get_name(), 'saved order keeps its name' );
	update_post_meta( $product->get_id(), 'shv_name_he', 'שם מהשדה של החנות' );
	$o    = $order( array( Emails::META => 'he' ) );
	$seen = array();
	$o->update_status( 'processing' );
	$admin = $by_id( $seen, 'new_order' );
	$check( null !== $admin && array( 'שם מהשדה של החנות' ) === $admin['items'], 'store email: the store\'s own Hebrew field first' );
	delete_post_meta( $product->get_id(), 'shv_name_he' );
	delete_post_meta( $product->get_id(), '_shevach_he_title' );
}
$store_lang = 'en';

// 10. Everything is back to normal afterwards.
$check( 'he_IL' !== get_locale() && ! is_locale_switched(), 'locale restored after the emails' );
$check( 'en' === Language::current() && ! is_rtl(), 'language and direction restored after the emails' );
$check( ! str_starts_with( wc_get_page_permalink( 'myaccount' ), $he_root ), 'links restored after the emails' );
$check( count( $sent ) >= 8, 'emails were sent (' . count( $sent ) . ')' );

foreach ( $made as $id ) {
	$o = wc_get_order( $id );
	if ( $o ) {
		$o->delete( true );
	}
}

WP_CLI::log( 'DONE' ); // tools/test-emails.sh: the run reached its end.
if ( $fail ) {
	WP_CLI::halt( 1 );
}
