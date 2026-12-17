<?php
/**
 * Test: Hebrew attribute names (admin field, nonce, capability).
 * LOCAL ONLY. Usage: wp eval-file tools/migration/check-attributes.php
 *
 * @package Shevach
 */

// phpcs:disable -- Dev-only test script.

use Shevach\Core\I18n\Attributes;

$before = Attributes::labels();
$fail   = 0;
$check  = static function ( bool $ok, string $name ) use ( &$fail ): void {
	WP_CLI::log( ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name );
	$fail += $ok ? 0 : 1;
};
$attr = current( wc_get_attribute_taxonomies() );
Attributes::set( 'pa_' . $attr->attribute_name, 'גדלים' );

wp_set_current_user( 1 );
$_GET['edit'] = $attr->attribute_id;
ob_start();
Attributes::render_edit();
$check( str_contains( (string) ob_get_clean(), 'value="גדלים"' ), 'edit screen shows the Hebrew name' );

$_POST['shevach_he_attribute']       = wp_create_nonce( 'shevach_he_attribute' );
$_POST['shevach_he_attribute_label'] = 'מידות';
Attributes::save( $attr->attribute_id, array( 'attribute_name' => $attr->attribute_name ) );
$check( 'מידות' === ( Attributes::labels()[ $attr->attribute_name ] ?? '' ), 'saved from the screen' );

$_POST['shevach_he_attribute']       = 'bad';
$_POST['shevach_he_attribute_label'] = 'x';
Attributes::save( $attr->attribute_id, array( 'attribute_name' => $attr->attribute_name ) );
$check( 'מידות' === ( Attributes::labels()[ $attr->attribute_name ] ?? '' ), 'bad nonce ignored' );

wp_set_current_user( 0 );
$_POST['shevach_he_attribute'] = wp_create_nonce( 'shevach_he_attribute' );
Attributes::save( $attr->attribute_id, array( 'attribute_name' => $attr->attribute_name ) );
$check( 'מידות' === ( Attributes::labels()[ $attr->attribute_name ] ?? '' ), 'no permission ignored' );

$check( wc_attribute_label( 'pa_' . $attr->attribute_name ) === $attr->attribute_label, 'English label unchanged' );
update_option( Attributes::OPTION, $before );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
