<?php
/**
 * Homepage content (Appearance > Homepage): schema, storage and getters.
 *
 * Everything on the homepage is editable without a page builder. Texts are stored per
 * language (`{field}_en` / `{field}_he`); Hebrew falls back to English when empty.
 * Stored in one small option (a few KB). It is autoloaded because the footer image and the
 * section heading icon are used on every page, so it costs no extra query.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

const SHEVACH_THEME_HOME_OPTION = 'shevach_home';

/**
 * Homepage schema: group => [ label, fields, items? ].
 *
 * Field types: text, textarea, url, color, number, image (attachment ID), term (product_cat ID).
 * "i18n" fields are stored once per language.
 *
 * @return array<string, array<string, mixed>>
 */
function shevach_theme_home_schema(): array {
	$banner = array(
		'title'  => array( 'text', __( 'Title', 'shevach-theme' ), true ),
		'text'   => array( 'textarea', __( 'Text', 'shevach-theme' ), true ),
		'button' => array( 'text', __( 'Button text', 'shevach-theme' ), true ),
		'term'   => array( 'term', __( 'Link to category', 'shevach-theme' ) ),
		'url'    => array( 'url', __( 'Or link to URL', 'shevach-theme' ) ),
		'image'  => array( 'image', __( 'Image', 'shevach-theme' ) ),
		'bg'     => array( 'color', __( 'Background color', 'shevach-theme' ) ),
		'color'  => array( 'color', __( 'Text color', 'shevach-theme' ) ),
	);

	$popular_fields = array(
		'term'  => array( 'term', __( 'Category (title and link)', 'shevach-theme' ) ),
		'image' => array( 'image', __( 'Image', 'shevach-theme' ) ),
		'bg'    => array( 'color', __( 'Image background color', 'shevach-theme' ) ),
	);
	for ( $i = 1; $i <= 6; $i++ ) {
		/* translators: %d: link number */
		$popular_fields[ 'link' . $i ] = array( 'term', sprintf( __( 'Link %d', 'shevach-theme' ), $i ) );
	}

	return array(
		'general'    => array(
			'label'  => __( 'General', 'shevach-theme' ),
			'fields' => array(
				'heading_icon' => array( 'image', __( 'Section heading icon', 'shevach-theme' ) ),
				'footer_image' => array( 'image', __( 'Footer image', 'shevach-theme' ) ),
			),
		),
		'hero'       => array(
			'label' => __( 'Main slider', 'shevach-theme' ),
			'items' => array(
				'count'  => 4,
				'label'  => __( 'Slide', 'shevach-theme' ),
				'fields' => $banner,
			),
		),
		'promos'     => array(
			'label' => __( 'Side banners', 'shevach-theme' ),
			'items' => array(
				'count'  => 2,
				'label'  => __( 'Banner', 'shevach-theme' ),
				'fields' => $banner,
			),
		),
		'marquee'    => array(
			'label' => __( 'Scrolling strip', 'shevach-theme' ),
			'items' => array(
				'count'  => 5,
				'label'  => __( 'Item', 'shevach-theme' ),
				'fields' => array(
					'text' => array( 'text', __( 'Text', 'shevach-theme' ), true ),
					'icon' => array( 'image', __( 'Icon', 'shevach-theme' ) ),
				),
			),
		),
		'popular'    => array(
			'label'  => __( 'Popular categories', 'shevach-theme' ),
			'fields' => array(
				'title' => array( 'text', __( 'Section title', 'shevach-theme' ), true ),
			),
			'items'  => array(
				'count'  => 2,
				'label'  => __( 'Card', 'shevach-theme' ),
				'fields' => $popular_fields,
			),
		),
		'products'   => array(
			'label' => __( 'Product carousels', 'shevach-theme' ),
			'items' => array(
				'count'  => 4,
				'label'  => __( 'Carousel', 'shevach-theme' ),
				'fields' => array(
					'term'  => array( 'term', __( 'Category', 'shevach-theme' ) ),
					'title' => array( 'text', __( 'Title (empty = category name)', 'shevach-theme' ), true ),
					'count' => array( 'number', __( 'Number of products', 'shevach-theme' ) ),
				),
			),
		),
		'difference' => array(
			'label'  => __( 'Our difference', 'shevach-theme' ),
			'fields' => array(
				'title' => array( 'text', __( 'Section title', 'shevach-theme' ), true ),
				'bg'    => array( 'image', __( 'Background shape', 'shevach-theme' ) ),
			),
			'items'  => array(
				'count'  => 4,
				'label'  => __( 'Card', 'shevach-theme' ),
				'fields' => array(
					'title' => array( 'text', __( 'Title', 'shevach-theme' ), true ),
					'text'  => array( 'textarea', __( 'Text', 'shevach-theme' ), true ),
					'icon'  => array( 'image', __( 'Icon', 'shevach-theme' ) ),
				),
			),
		),
		'videos'     => array(
			'label'  => __( 'Videos', 'shevach-theme' ),
			'fields' => array(
				'title' => array( 'text', __( 'Section title', 'shevach-theme' ), true ),
			),
			'items'  => array(
				'count'  => 6,
				'label'  => __( 'Video', 'shevach-theme' ),
				'fields' => array(
					'youtube' => array( 'url', __( 'YouTube link', 'shevach-theme' ) ),
					'title'   => array( 'text', __( 'Video title (for screen readers)', 'shevach-theme' ), true ),
					'bg'      => array( 'color', __( 'Card color', 'shevach-theme' ) ),
				),
			),
		),
		'hechsher'   => array(
			'label'  => __( 'Hechsher', 'shevach-theme' ),
			'fields' => array(
				'title' => array( 'text', __( 'Title', 'shevach-theme' ), true ),
				'text'  => array( 'textarea', __( 'Text', 'shevach-theme' ), true ),
			),
			'items'  => array(
				'count'  => 4,
				'label'  => __( 'Logo', 'shevach-theme' ),
				'fields' => array(
					'image' => array( 'image', __( 'Logo', 'shevach-theme' ) ),
					'alt'   => array( 'text', __( 'Logo name (alt text)', 'shevach-theme' ), true ),
				),
			),
		),
	);
}

/**
 * Saved homepage data.
 *
 * @return array<string, array<string, mixed>>
 */
function shevach_theme_home(): array {
	static $data = null;
	if ( null === $data ) {
		$data = get_option( SHEVACH_THEME_HOME_OPTION, array() );
		$data = is_array( $data ) ? $data : array();
	}
	return $data;
}

/**
 * One group (with its "items" list).
 *
 * @param string $group Group key.
 * @return array<string, mixed>
 */
function shevach_theme_home_group( string $group ): array {
	$data = shevach_theme_home();
	return isset( $data[ $group ] ) && is_array( $data[ $group ] ) ? $data[ $group ] : array();
}

/**
 * Load every image and category the homepage uses in a few queries, before it prints.
 */
function shevach_theme_prime_home(): void {
	$images = array();
	$terms  = array();
	foreach ( shevach_theme_home_schema() as $group => $def ) {
		$data = shevach_theme_home_group( $group );
		$rows = array( array( $def['fields'] ?? array(), array( $data ) ) );
		if ( isset( $def['items']['fields'] ) ) {
			$rows[] = array( $def['items']['fields'], shevach_theme_home_items( $group ) );
		}
		foreach ( $rows as list( $fields, $values ) ) {
			foreach ( $fields as $key => $field ) {
				foreach ( $values as $value ) {
					if ( 'image' === $field[0] ) {
						$images[] = $value[ $key ] ?? 0;
					} elseif ( 'term' === $field[0] ) {
						$terms[] = (int) ( $value[ $key ] ?? 0 );
					}
				}
			}
		}
	}
	shevach_theme_prime_images( $images );
	$terms = array_values( array_unique( array_filter( $terms ) ) );
	if ( $terms ) {
		_prime_term_caches( $terms, true );
	}
}

/**
 * Non-empty items of a group.
 *
 * An item counts when any field other than colors/numbers is filled.
 *
 * @param string $group Group key.
 * @return array<int, array<string, mixed>>
 */
function shevach_theme_home_items( string $group ): array {
	$items = shevach_theme_home_group( $group )['items'] ?? array();
	return array_values(
		array_filter(
			is_array( $items ) ? $items : array(),
			static function ( $item ) {
				if ( ! is_array( $item ) ) {
					return false;
				}
				unset( $item['bg'], $item['color'], $item['count'] );
				return (bool) array_filter( $item );
			}
		)
	);
}

/**
 * Text field in the current language (Hebrew falls back to English).
 *
 * @param array<string, mixed> $row Group or item.
 * @param string               $key Field key.
 */
function shevach_theme_text( array $row, string $key ): string {
	$en = (string) ( $row[ $key . '_en' ] ?? '' );
	$he = (string) ( $row[ $key . '_he' ] ?? '' );
	return ( 'he' === shevach_theme_lang() && '' !== trim( $he ) ) ? $he : $en;
}

/**
 * Link of a banner/card: category link (language aware) or custom URL.
 *
 * @param array<string, mixed> $row Item.
 */
function shevach_theme_item_link( array $row ): string {
	if ( ! empty( $row['term'] ) ) {
		$link = get_term_link( (int) $row['term'], 'product_cat' );
		if ( ! is_wp_error( $link ) ) {
			return $link;
		}
	}
	return (string) ( $row['url'] ?? '' );
}

/**
 * Sanitize a color value (hex, rgb/rgba or hsl/hsla). Invalid values become ''.
 *
 * @param mixed $value Raw value.
 */
function shevach_theme_sanitize_color( $value ): string {
	$value = strtolower( trim( (string) $value ) );
	if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $value ) || preg_match( '/^(rgb|hsl)a?\(\s*[0-9.%\s,\/]+\)$/', $value ) ) {
		return $value;
	}
	return '';
}

/**
 * Sanitize one field value by type.
 *
 * @param string $type  Field type.
 * @param mixed  $value Raw value.
 * @return mixed
 */
function shevach_theme_sanitize_field( string $type, $value ) {
	switch ( $type ) {
		case 'textarea':
			return sanitize_textarea_field( (string) $value );
		case 'url':
			return esc_url_raw( (string) $value, array( 'http', 'https' ) );
		case 'color':
			return shevach_theme_sanitize_color( $value );
		case 'number':
			return min( 24, absint( $value ) );
		case 'image':
		case 'term':
			return absint( $value );
		default:
			return sanitize_text_field( (string) $value );
	}
}

/**
 * Sanitize a set of fields.
 *
 * @param array<string, array<int, mixed>> $fields Schema fields.
 * @param mixed                            $input  Raw input.
 * @return array<string, mixed>
 */
function shevach_theme_sanitize_fields( array $fields, $input ): array {
	$input = is_array( $input ) ? $input : array();
	$out   = array();
	foreach ( $fields as $key => $field ) {
		$keys = empty( $field[2] ) ? array( $key ) : array( $key . '_en', $key . '_he' );
		foreach ( $keys as $k ) {
			$out[ $k ] = shevach_theme_sanitize_field( $field[0], $input[ $k ] ?? '' );
		}
	}
	return $out;
}

/**
 * Sanitize the whole homepage option against the schema (unknown keys are dropped).
 *
 * @param mixed $input Raw input.
 * @return array<string, array<string, mixed>>
 */
function shevach_theme_sanitize_home( $input ): array {
	$input = is_array( $input ) ? $input : array();
	$out   = array();
	foreach ( shevach_theme_home_schema() as $group => $def ) {
		$raw           = isset( $input[ $group ] ) && is_array( $input[ $group ] ) ? $input[ $group ] : array();
		$out[ $group ] = shevach_theme_sanitize_fields( $def['fields'] ?? array(), $raw );
		if ( isset( $def['items'] ) ) {
			$out[ $group ]['items'] = array();
			for ( $i = 0; $i < $def['items']['count']; $i++ ) {
				$out[ $group ]['items'][ $i ] = shevach_theme_sanitize_fields( $def['items']['fields'], $raw['items'][ $i ] ?? array() );
			}
		}
	}
	return $out;
}

add_action(
	'init',
	static function () {
		register_setting(
			'shevach_home',
			SHEVACH_THEME_HOME_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => 'shevach_theme_sanitize_home',
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}
);

/**
 * One-time fix (1.9.11): the Fruit card under "Popular Categories" linked to "Nuts & Dried
 * Fruit" (a groceries category); the old site's card linked to "Dried Fruit". Changed only
 * while the link is still the one the import set, so a choice made in Appearance > Homepage
 * is kept.
 */
function shevach_theme_fix_home_dried_fruit(): void {
	if ( get_option( 'shevach_theme_home_dried_fruit' ) ) {
		return;
	}
	$cli = defined( 'WP_CLI' ) && WP_CLI;
	if ( ! $cli && ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	update_option( 'shevach_theme_home_dried_fruit', time(), false );
	$data  = get_option( SHEVACH_THEME_HOME_OPTION );
	$fruit = get_term_by( 'slug', 'fruit', 'product_cat' );
	$nuts  = get_term_by( 'slug', 'fresh-fruits-and-nuts', 'product_cat' );
	$dried = get_term_by( 'slug', 'dried-fruit', 'product_cat' );
	if ( ! is_array( $data ) || empty( $data['popular']['items'] ) || ! is_array( $data['popular']['items'] ) || ! $fruit || ! $nuts || ! $dried ) {
		return;
	}
	$changed = false;
	foreach ( $data['popular']['items'] as $i => $item ) {
		if ( is_array( $item ) && (int) ( $item['term'] ?? 0 ) === (int) $fruit->term_id && (int) ( $item['link3'] ?? 0 ) === (int) $nuts->term_id ) {
			$data['popular']['items'][ $i ]['link3'] = (int) $dried->term_id;
			$changed                                 = true;
		}
	}
	if ( $changed ) {
		update_option( SHEVACH_THEME_HOME_OPTION, $data, true );
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
	}
}
add_action( 'after_switch_theme', 'shevach_theme_fix_home_dried_fruit', 30 );
add_action( 'admin_init', 'shevach_theme_fix_home_dried_fruit' );
