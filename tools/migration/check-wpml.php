<?php
/**
 * Test: compare the site after the WPML migration with what the fixture expects.
 *
 * LOCAL ONLY. Usage: wp eval-file tools/migration/check-wpml.php <expected.json> <migrated|cleaned>
 *
 * @package Shevach
 */

// phpcs:disable -- Dev-only test script.

use Shevach\Core\I18n\Attributes;
use Shevach\Core\I18n\Content;
use Shevach\Core\I18n\Slugs;

$expected = json_decode( (string) file_get_contents( $args[0] ?? '' ), true );
$phase    = $args[1] ?? 'migrated';
if ( ! is_array( $expected ) ) {
	WP_CLI::error( 'Usage: check-wpml.php <expected.json> <migrated|cleaned>' );
}
$pass = 0;
$fail = 0;
$check = static function ( bool $ok, string $name ) use ( &$pass, &$fail ): void {
	if ( $ok ) {
		++$pass;
		return;
	}
	++$fail;
	WP_CLI::log( "FAIL  {$name}" );
};
wp_cache_flush();

if ( 'migrated' === $phase ) {
	$bad = array();
	// A Hebrew value equal to the English one is not stored: the engine falls back to it.
	$post_field = array(
		Content::META_TITLE   => 'post_title',
		Content::META_CONTENT => 'post_content',
		Content::META_EXCERPT => 'post_excerpt',
		Slugs::POST_META      => 'post_name',
	);
	foreach ( $expected['posts'] as $id => $meta ) {
		foreach ( $meta as $key => $value ) {
			$stored = (string) get_post_meta( (int) $id, $key, true );
			if ( '' === $stored && isset( $post_field[ $key ] ) ) {
				$stored = (string) get_post_field( $post_field[ $key ], (int) $id, 'raw' );
				$value  = '' === (string) $value ? $stored : $value;
			}
			if ( $stored !== (string) $value ) {
				$bad[] = "post {$id} {$key}";
			}
		}
	}
	$check( ! $bad, 'post values round-trip (' . count( $expected['posts'] ) . ' posts) ' . implode( ', ', array_slice( $bad, 0, 5 ) ) );
	$bad = array();
	$term_field = array(
		Content::TERM_NAME => 'name',
		Content::TERM_DESC => 'description',
		Slugs::TERM_META   => 'slug',
	);
	foreach ( $expected['terms'] as $id => $meta ) {
		$term = get_term( (int) $id );
		foreach ( $meta as $key => $value ) {
			$stored = (string) get_term_meta( (int) $id, $key, true );
			if ( '' === $stored && $term instanceof WP_Term ) {
				$stored = (string) $term->{$term_field[ $key ]};
				$value  = '' === (string) $value ? $stored : $value;
			}
			if ( $stored !== (string) $value ) {
				$bad[] = "term {$id} {$key}";
			}
		}
	}
	$check( ! $bad, 'term values round-trip (' . count( $expected['terms'] ) . ' terms) ' . implode( ', ', array_slice( $bad, 0, 5 ) ) );
	foreach ( $expected['labels'] ?? array() as $name => $label ) {
		$check( ( Attributes::labels()[ $name ] ?? '' ) === $label, "attribute label {$name}" );
	}
	$review = get_comment( (int) $expected['review']['comment'] );
	$check( $review && (int) $review->comment_post_ID === (int) $expected['review']['product'], 'review moved to the English product' );
	$check( has_term( (int) $expected['filed']['term'], 'product_cat', (int) $expected['filed']['product'] ), 'English product filed under the English category' );
	$order = wc_get_order( (int) $expected['order']['order'] );
	$ids   = array_map( static fn( $item ) => (int) $item->get_product_id(), $order ? array_values( $order->get_items() ) : array() );
	$check( array( (int) $expected['order']['product'] ) === $ids, 'order line names the English product' );
	if ( ! empty( $expected['menu'] ) ) {
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		$check( (int) ( $locations[ $expected['menu']['location'] ] ?? 0 ) === (int) $expected['menu']['menu'], 'Hebrew menu assigned to top_he' );
		$bad = array();
		foreach ( $expected['menu']['items'] as $item => $object ) {
			if ( (int) get_post_meta( (int) $item, '_menu_item_object_id', true ) !== (int) $object ) {
				$bad[] = $item;
			}
		}
		$check( ! $bad, 'Hebrew menu items link to English items' );
	}
} else {
	$left = array_filter( $expected['copies'], static fn( $id ) => 'trash' !== get_post_status( (int) $id ) );
	$check( ! $left, 'post copies in trash (' . count( $expected['copies'] ) . ')' );
	$left = array_filter( $expected['term_copies'], static fn( $id ) => (bool) get_term( (int) $id ) );
	$check( ! $left, 'term copies deleted (' . count( $expected['term_copies'] ) . ')' );
	$check( 'publish' === get_post_status( (int) $expected['hebrew_only'] ), 'Hebrew-only page untouched' );
	$live = array_filter( array_keys( $expected['posts'] ), static fn( $id ) => 'trash' === get_post_status( (int) $id ) );
	$check( ! $live, 'English items untouched' );
	$check( 'publish' !== get_post_status( (int) $expected['review']['product'] ) || (int) get_comments( array( 'post_id' => (int) $expected['review']['product'], 'count' => true ) ) > 0, 'review still on the English product' );
}

WP_CLI::log( "{$phase}: {$pass} passed, {$fail} failed" );
if ( $fail ) {
	WP_CLI::halt( 1 );
}
