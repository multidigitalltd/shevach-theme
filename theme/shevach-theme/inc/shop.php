<?php
/**
 * Shop, category and product page layout (hooks only; markup lives in woocommerce/).
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------
// Archives (shop, categories, tags, product search).
// ---------------------------------------------------------------------------

// Live site: 4 columns, 48 products per page.
add_filter(
	'loop_shop_per_page',
	static function () {
		return 48;
	},
	20
);
add_filter(
	'loop_shop_columns',
	static function () {
		return 4;
	}
);

// The archive template prints its own breadcrumb and title; no result count (live has none).
remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );
remove_action( 'woocommerce_before_shop_loop', 'woocommerce_result_count', 20 );
remove_action( 'woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30 );
remove_action( 'woocommerce_archive_description', 'woocommerce_taxonomy_archive_description', 10 );
remove_action( 'woocommerce_archive_description', 'woocommerce_product_archive_description', 10 );
remove_action( 'woocommerce_shop_loop_header', 'woocommerce_product_taxonomy_archive_header', 10 );

// Sorting options as on the live site (no rating sort).
add_filter(
	'woocommerce_catalog_orderby',
	static function ( $options ) {
		unset( $options['rating'] );
		return $options;
	}
);

// Default sorting is the store's manual order. A product nobody has placed in it yet (order 0,
// such as one added after the products were sorted) goes after the placed ones, so it no
// longer jumps to the top of its category.
add_action(
	'woocommerce_product_query',
	static function ( $query ) {
		if ( str_starts_with( (string) $query->get( 'orderby' ), 'menu_order' ) ) {
			$query->set( 'shevach_placed_first', true );
		}
	}
);
add_filter(
	'posts_clauses',
	static function ( $clauses, $query ) {
		global $wpdb;
		if ( $query instanceof WP_Query && $query->get( 'shevach_placed_first' ) && '' !== (string) $clauses['orderby'] ) {
			$clauses['orderby'] = "{$wpdb->posts}.menu_order = 0 ASC, " . $clauses['orderby'];
		}
		return $clauses;
	},
	10,
	2
);

// Infinite scroll messages for the shop script (shop.js).
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! wp_script_is( 'shevach-shop', 'enqueued' ) ) {
			return;
		}
		$messages = array(
			'more'    => __( 'Load more products', 'shevach-theme' ),
			/* translators: %d: number of products. */
			'loaded'  => __( '%d more products loaded', 'shevach-theme' ),
			'loading' => __( 'Loading products…', 'shevach-theme' ),
		);
		wp_add_inline_script( 'shevach-shop', 'window.shevachShop=' . wp_json_encode( $messages ) . ';', 'before' );
	},
	20
);

// Pagination: arrows instead of text, accessible names.
add_filter(
	'woocommerce_pagination_args',
	static function ( $args ) {
		$args['prev_text'] = shevach_theme_icon( is_rtl() ? 'chevron-right' : 'chevron-left', 18 ) . '<span class="screen-reader-text">' . esc_html__( 'Previous page', 'shevach-theme' ) . '</span>';
		$args['next_text'] = shevach_theme_icon( is_rtl() ? 'chevron-left' : 'chevron-right', 18 ) . '<span class="screen-reader-text">' . esc_html__( 'Next page', 'shevach-theme' ) . '</span>';
		$args['end_size']  = 1;
		$args['mid_size']  = 1;
		return $args;
	}
);

// Breadcrumb: "Home / Category / Product".
add_filter(
	'woocommerce_breadcrumb_defaults',
	static function ( $defaults ) {
		$defaults['delimiter']   = '<span class="breadcrumb__sep" aria-hidden="true">/</span>';
		$defaults['wrap_before'] = '<nav class="breadcrumb" aria-label="' . esc_attr__( 'Breadcrumb', 'shevach-theme' ) . '"><p>';
		$defaults['wrap_after']  = '</p></nav>';
		// Our own string, so the Hebrew site says "דף הבית" without WooCommerce's language pack.
		$defaults['home'] = __( 'Home', 'shevach-theme' );
		return $defaults;
	}
);

/**
 * Sub-categories for the archive side navigation.
 *
 * On a category: its children (or its siblings when it has none). On the shop: top level.
 *
 * @return array{title: string, url: string, items: array<int, array{name: string, url: string, count: int, current: bool}>}
 */
function shevach_theme_archive_nav(): array {
	$current = is_product_category() ? get_queried_object() : null;
	$parent  = 0;
	$title   = __( 'Categories', 'shevach-theme' );
	$url     = (string) wc_get_page_permalink( 'shop' );
	if ( $current instanceof WP_Term ) {
		$has_children = (bool) get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => $current->term_id,
				'hide_empty' => true,
				'fields'     => 'ids',
				'number'     => 1,
			)
		);
		$parent       = $has_children ? (int) $current->term_id : (int) $current->parent;
		if ( $parent ) {
			$parent_term = get_term( $parent, 'product_cat' );
			if ( $parent_term instanceof WP_Term ) {
				$title = $parent_term->name;
				$url   = (string) get_term_link( $parent_term );
			}
		}
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'parent'     => $parent,
			'hide_empty' => true,
			'menu_order' => 'ASC',
			'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
		)
	);
	$items = array();
	foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
		$items[] = array(
			'name'    => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
			'url'     => (string) get_term_link( $term ),
			'count'   => (int) $term->count,
			'current' => $current instanceof WP_Term && $current->term_id === $term->term_id,
		);
	}
	return array(
		'title' => html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ),
		'url'   => $url,
		'items' => $items,
	);
}

// ---------------------------------------------------------------------------
// Promotions page (page-templates/promotions.php).
// ---------------------------------------------------------------------------

/**
 * Products on the promotions page: those with a sale price (WooCommerce, scheduled sales
 * included) and those in the promotions category. The live store marks its promotions with
 * the "Sale" category (slug "sale") and regular prices, so both are needed. The category is
 * the theme setting "shevach_promotions_category" (a slug; empty = sale prices only).
 *
 * @return array<int, int>
 */
function shevach_theme_promotion_ids(): array {
	$ids  = array_map( 'intval', wc_get_product_ids_on_sale() );
	$slug = sanitize_title( (string) get_theme_mod( 'shevach_promotions_category', 'sale' ) );
	$term = '' !== $slug ? get_term_by( 'slug', $slug, 'product_cat' ) : false;
	if ( $term instanceof WP_Term ) {
		$in_term = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- IDs only, one category.
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_tax_query -- one category.
					array(
						'taxonomy' => 'product_cat',
						'field'    => 'term_id',
						'terms'    => $term->term_id,
					),
				),
			)
		);
		$ids     = array_merge( $ids, array_map( 'intval', $in_term ) );
	}
	return array_values( array_unique( $ids ) );
}

/**
 * One page of the promotions, with the shop's visibility rules, sorting and page size.
 *
 * @param int $paged Page number.
 */
function shevach_theme_sale_query( int $paged ): WP_Query {
	$ids      = shevach_theme_promotion_ids();
	$ordering = WC()->query->get_catalog_ordering_args();
	$query    = new WP_Query(
		array(
			'post_type'            => 'product',
			'post_status'          => 'publish',
			'post__in'             => $ids ? $ids : array( 0 ),
			'ignore_sticky_posts'  => true,
			'posts_per_page'       => (int) apply_filters( 'loop_shop_per_page', wc_get_default_products_per_row() * wc_get_default_product_rows_per_page() ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
			'paged'                => $paged,
			'orderby'              => $ordering['orderby'],
			'order'                => $ordering['order'],
			'shevach_placed_first' => str_starts_with( (string) $ordering['orderby'], 'menu_order' ),
			'meta_key'             => $ordering['meta_key'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- empty except for WooCommerce's own sorts.
			'tax_query'            => shevach_theme_sale_tax_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_tax_query -- catalog visibility, as in the shop, and in stock.
		)
	);
	// Price and popularity sorting add query filters; take them off again.
	WC()->query->remove_ordering_args();
	return $query;
}

/**
 * The promotions' tax query: the shop's (catalog visibility), and only products in stock (a
 * deal nobody can buy is not one).
 *
 * @return array<int|string, mixed>
 */
function shevach_theme_sale_tax_query(): array {
	$query     = WC()->query->get_tax_query();
	$out_terms = wc_get_product_visibility_term_ids();
	if ( ! empty( $out_terms['outofstock'] ) ) {
		$query[] = array(
			'taxonomy' => 'product_visibility',
			'field'    => 'term_taxonomy_id',
			'terms'    => array( (int) $out_terms['outofstock'] ),
			'operator' => 'NOT IN',
		);
	}
	return $query;
}

/**
 * The first published page that uses a page template, or 0.
 *
 * @param string $template Template file, e.g. page-templates/promotions.php.
 */
function shevach_theme_template_page( string $template ): int {
	$ids = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- on saves, and once on the delivery page.
			'meta_value'     => $template, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * The page that uses the promotions template, or 0.
 */
function shevach_theme_promotions_page(): int {
	return shevach_theme_template_page( 'page-templates/promotions.php' );
}

/**
 * LiteSpeed Cache: refresh the promotions page when a product or a scheduled sale changes
 * (it lists products the page cache would not otherwise link to it). No-op without LiteSpeed.
 */
function shevach_theme_purge_promotions(): void {
	static $done = false; // Once per request: a bulk edit or an import saves many products.
	if ( $done ) {
		return;
	}
	$page = shevach_theme_promotions_page();
	if ( $page ) {
		$done = true;
		do_action( 'litespeed_purge_post', $page ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
	}
}
add_action( 'wc_after_products_starting_sales', 'shevach_theme_purge_promotions' );
add_action( 'wc_after_products_ending_sales', 'shevach_theme_purge_promotions' );

/**
 * A product save matters to the promotions page only when the product is on it (on sale, or
 * in the promotions category). Every order saves its products (stock): the others are skipped.
 *
 * @param int        $product_id Product ID.
 * @param WC_Product $product    Product.
 */
function shevach_theme_purge_promotions_for_product( $product_id, $product = null ): void {
	$product = $product instanceof WC_Product ? $product : wc_get_product( (int) $product_id );
	if ( ! $product ) {
		return;
	}
	if ( $product->is_on_sale( 'edit' ) ) {
		shevach_theme_purge_promotions();
		return;
	}
	// The page lists the promotions category with its sub-categories (the tax query default).
	$slug = sanitize_title( (string) get_theme_mod( 'shevach_promotions_category', 'sale' ) );
	$term = '' !== $slug ? get_term_by( 'slug', $slug, 'product_cat' ) : false;
	if ( $term instanceof WP_Term ) {
		$terms = array_merge( array( (int) $term->term_id ), array_map( 'intval', (array) get_term_children( (int) $term->term_id, 'product_cat' ) ) );
		if ( has_term( $terms, 'product_cat', $product->get_id() ) ) {
			shevach_theme_purge_promotions();
		}
	}
}
add_action( 'woocommerce_update_product', 'shevach_theme_purge_promotions_for_product', 10, 2 );

/**
 * A product leaving the page: its sale price or dates changed (it may no longer be on sale).
 *
 * @param WC_Product         $product Product.
 * @param array<int, string> $props   Changed properties.
 */
function shevach_theme_purge_promotions_on_props( $product, $props ): void {
	if ( array_intersect( array( 'sale_price', 'regular_price', 'date_on_sale_from', 'date_on_sale_to' ), (array) $props ) ) {
		shevach_theme_purge_promotions();
	}
}
add_action( 'woocommerce_product_object_updated_props', 'shevach_theme_purge_promotions_on_props', 10, 2 );

/**
 * A product leaving the page: it moved out of a category (the promotions category among them).
 *
 * @param int    $object_id Object ID.
 * @param array  $terms     Terms.
 * @param array  $tt_ids    Term taxonomy IDs.
 * @param string $taxonomy  Taxonomy.
 */
function shevach_theme_purge_promotions_on_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
	if ( 'product_cat' === $taxonomy && 'product' === get_post_type( (int) $object_id ) ) {
		shevach_theme_purge_promotions();
	}
}
add_action( 'set_object_terms', 'shevach_theme_purge_promotions_on_terms', 10, 4 );

// ---------------------------------------------------------------------------
// Delivery page.
// ---------------------------------------------------------------------------

/**
 * Shipping zones with their enabled methods, for the delivery page. Read from
 * WooCommerce > Settings > Shipping, so the page always matches the checkout.
 *
 * A cost WooCommerce calculates (a formula such as "10 * [qty]") is shown as
 * "calculated at checkout" rather than guessed.
 *
 * @return array<int, array{name: string, methods: array<int, array{title: string, price: string, note: string}>}>
 */
function shevach_theme_delivery_zones(): array {
	if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
		return array();
	}
	$zones = array();
	$all   = WC_Shipping_Zones::get_zones();
	$all[] = array( 'zone_id' => 0 );
	foreach ( $all as $row ) {
		$zone    = WC_Shipping_Zones::get_zone( (int) $row['zone_id'] );
		$methods = array();
		foreach ( $zone ? $zone->get_shipping_methods( true ) : array() as $method ) {
			$methods[] = shevach_theme_delivery_method( $method );
		}
		if ( $methods ) {
			$zones[] = array(
				'name'    => 0 === (int) $row['zone_id'] ? __( 'Other areas', 'shevach-theme' ) : $zone->get_zone_name(),
				'methods' => $methods,
			);
		}
	}
	return $zones;
}

/**
 * Title, price (HTML from wc_price, or text) and a note for one shipping method.
 *
 * @param WC_Shipping_Method $method Method instance.
 * @return array{title: string, price: string, note: string}
 */
function shevach_theme_delivery_method( WC_Shipping_Method $method ): array {
	$note = '';
	if ( 'free_shipping' === $method->id ) {
		// Same conditions as WooCommerce: "both" = amount AND coupon, "either" = amount OR coupon.
		$price    = esc_html__( 'Free', 'shevach-theme' );
		$min      = (float) wc_format_decimal( (string) $method->get_option( 'min_amount' ) );
		$amount   = $min > 0 ? wp_strip_all_tags( wc_price( $min ) ) : '';
		$requires = (string) $method->get_option( 'requires' );
		if ( 'coupon' === $requires || ( 'both' === $requires && '' === $amount ) ) {
			$note = __( 'With a free delivery coupon', 'shevach-theme' );
		} elseif ( '' !== $amount && 'min_amount' === $requires ) {
			/* translators: %s: order amount, e.g. ₪200 */
			$note = sprintf( __( 'On orders of %s or more', 'shevach-theme' ), $amount );
		} elseif ( '' !== $amount && 'both' === $requires ) {
			/* translators: %s: order amount, e.g. ₪200 */
			$note = sprintf( __( 'On orders of %s or more, with a free delivery coupon', 'shevach-theme' ), $amount );
		} elseif ( '' !== $amount && 'either' === $requires ) {
			/* translators: %s: order amount, e.g. ₪200 */
			$note = sprintf( __( 'On orders of %s or more, or with a free delivery coupon', 'shevach-theme' ), $amount );
		}
	} else {
		// A plain number only: wc_format_decimal() would turn "10 * [qty]" into 10.
		$cost = str_replace( ',', '.', trim( (string) $method->get_option( 'cost' ) ) );
		// An empty cost means free only for WooCommerce's own methods. Other methods (table rates,
		// couriers) price at checkout and often have no "cost" setting at all.
		$own   = in_array( $method->id, array( 'flat_rate', 'local_pickup' ), true );
		$value = '' === $cost ? ( $own ? 0.0 : null ) : ( is_numeric( $cost ) ? (float) $cost : null );
		// Shipping-class costs (flat rate) depend on the basket: no single price to show.
		foreach ( (array) $method->instance_settings as $key => $setting ) {
			if ( preg_match( '/^(class_cost_.+|no_class_cost)$/', (string) $key ) && '' !== trim( (string) $setting ) ) {
				$value = null;
				break;
			}
		}
		if ( null === $value ) {
			$price = esc_html__( 'Calculated at checkout', 'shevach-theme' );
		} elseif ( $value <= 0 ) {
			$price = esc_html__( 'Free', 'shevach-theme' );
		} else {
			$price = shevach_theme_delivery_price( $method, $value );
		}
	}
	return array(
		'title' => wp_strip_all_tags( function_exists( 'shevach_shipping_method_title' ) ? shevach_shipping_method_title( $method ) : $method->get_title() ),
		'price' => $price,
		'note'  => $note,
	);
}

/**
 * A fixed shipping cost as the checkout shows it (wc_cart_totals_shipping_method_label()):
 * with tax added when prices are shown including tax, and the same "incl. / ex. tax" note.
 * The tax uses the store's base rates, since the page has no customer address.
 *
 * @param WC_Shipping_Method $method Method instance.
 * @param float              $cost   Configured cost.
 */
function shevach_theme_delivery_price( WC_Shipping_Method $method, float $cost ): string {
	$tax = 0.0;
	if ( wc_tax_enabled() && 'taxable' === $method->get_option( 'tax_status', 'taxable' ) ) {
		$class = (string) get_option( 'woocommerce_shipping_tax_class', 'inherit' );
		$tax   = (float) array_sum( WC_Tax::calc_shipping_tax( $cost, WC_Tax::get_base_tax_rates( 'inherit' === $class ? '' : $class ) ) );
	}
	if ( 'incl' === get_option( 'woocommerce_tax_display_cart' ) ) {
		$html = wc_price( $cost + $tax );
		if ( $tax > 0 && ! wc_prices_include_tax() ) {
			$html .= ' <small class="tax_label">' . esc_html( WC()->countries->inc_tax_or_vat() ) . '</small>';
		}
		return $html;
	}
	$html = wc_price( $cost );
	if ( $tax > 0 && wc_prices_include_tax() ) {
		$html .= ' <small class="tax_label">' . esc_html( WC()->countries->ex_tax_or_vat() ) . '</small>';
	}
	return $html;
}

/**
 * The page that uses the delivery template, or 0.
 */
function shevach_theme_delivery_page(): int {
	return shevach_theme_template_page( 'page-templates/delivery.php' );
}

/**
 * LiteSpeed Cache: refresh the delivery page when a shipping method or the area list changes.
 * No-op without LiteSpeed.
 */
function shevach_theme_purge_delivery(): void {
	$page = shevach_theme_delivery_page();
	if ( $page ) {
		do_action( 'litespeed_purge_post', $page ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
	}
}
add_action( 'woocommerce_shipping_zone_method_added', 'shevach_theme_purge_delivery' );
add_action( 'woocommerce_shipping_zone_method_deleted', 'shevach_theme_purge_delivery' );
add_action( 'woocommerce_shipping_zone_method_status_toggled', 'shevach_theme_purge_delivery' );
add_action( 'woocommerce_delete_shipping_zone', 'shevach_theme_purge_delivery' );

/**
 * Purge the delivery page when a shipping method's settings (cost, title) or the
 * Shevach settings (the area list) are saved.
 *
 * @param string $option Option name.
 */
function shevach_theme_purge_delivery_on_option( string $option ): void {
	if ( 'shevach_core_settings' === $option || preg_match( '/^woocommerce_[a-z0-9_]+_\d+_settings$/', $option ) ) {
		shevach_theme_purge_delivery();
	}
}
add_action( 'updated_option', 'shevach_theme_purge_delivery_on_option' );
add_action( 'added_option', 'shevach_theme_purge_delivery_on_option' );

// ---------------------------------------------------------------------------
// Single product.
// ---------------------------------------------------------------------------

remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_rating', 10 );
remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_meta', 40 );
remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_sharing', 50 );
add_action( 'woocommerce_single_product_summary', 'woocommerce_breadcrumb', 1 );

// No tabs: the live site shows no description block (its descriptions repeat the size
// text the chosen variation already shows; they still feed the product schema and meta).
// A theme option can turn a plain description section on.
remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
add_action(
	'woocommerce_after_single_product_summary',
	static function () {
		global $product;
		/**
		 * Show the long description below the product summary.
		 *
		 * @param bool       $show    Default false (as on the live site).
		 * @param WC_Product $product Product.
		 */
		if ( ! $product instanceof WC_Product || ! apply_filters( 'shevach_theme_show_product_description', false, $product ) ) {
			return;
		}
		if ( '' === trim( (string) $product->get_description() ) ) {
			return;
		}
		echo '<section class="product-description" aria-labelledby="product-description-title">';
		echo '<h2 id="product-description-title" class="product-description__title">' . esc_html__( 'Description', 'shevach-theme' ) . '</h2>';
		echo '<div class="entry-content">';
		the_content();
		echo '</div></section>';
	},
	10
);

// Related products: a carousel of 12 (live: "More products you might like").
add_filter(
	'woocommerce_output_related_products_args',
	static function ( $args ) {
		$args['posts_per_page'] = 12;
		$args['columns']        = 7;
		return $args;
	}
);

// Sale flash is shown inside our gallery, which also prints its own thumbnails.
remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_sale_flash', 10 );
remove_action( 'woocommerce_product_thumbnails', 'woocommerce_show_product_thumbnails', 20 );

// Sticky add-to-cart bar (shown when the main button scrolls out of view).
add_action(
	'woocommerce_after_single_product',
	static function () {
		get_template_part( 'template-parts/product-sticky-bar' );
	}
);

// Quantity: "-" and "+" buttons around the number field (product page and cart).
add_action(
	'woocommerce_before_quantity_input_field',
	static function () {
		if ( is_product() || is_cart() ) {
			echo '<button type="button" class="qty-btn" data-qty="-1" tabindex="-1" aria-hidden="true">−</button>';
		}
	}
);
add_action(
	'woocommerce_after_quantity_input_field',
	static function () {
		if ( is_product() || is_cart() ) {
			echo '<button type="button" class="qty-btn" data-qty="1" tabindex="-1" aria-hidden="true">+</button>';
		}
	}
);

// Variation "Clear" link: a real button, with an icon (live: "× Clear").
add_filter(
	'woocommerce_reset_variations_link',
	static function () {
		// Passed through wp_kses_post() by WooCommerce, so no SVG here.
		return '<button type="button" class="reset_variations" aria-label="' . esc_attr__( 'Clear options', 'shevach-theme' ) . '"><span aria-hidden="true">×</span> ' . esc_html__( 'Clear', 'shevach-theme' ) . '</button>';
	}
);

/**
 * Variation options as buttons: one button per option, next to WooCommerce's own select.
 *
 * The select stays in the form (hidden), so the cart, the side cart and the sticky bar keep
 * reading it; product.js keeps both in step. A product whose variations load over AJAX keeps
 * WooCommerce's dropdown, since its script, not the theme's, drives the form then.
 *
 * @param string $html The select WooCommerce printed.
 * @param array  $args Its arguments: attribute, product, id.
 */
function shevach_theme_variation_buttons( $html, $args ): string {
	$html    = (string) $html;
	$product = $args['product'] ?? null;
	if ( ! $product instanceof WC_Product || shevach_theme_needs_wc_jquery() || ! preg_match_all( '/<option value="([^"]*)"[^>]*>(.*?)<\/option>/s', $html, $options, PREG_SET_ORDER ) ) {
		return $html;
	}
	$attribute = (string) ( $args['attribute'] ?? '' );
	$id        = (string) ( $args['id'] ?? '' );
	if ( '' === $id ) {
		$id = sanitize_title( $attribute ); // As WooCommerce names the select when no id is given.
	}
	$buttons = '';
	foreach ( $options as $option ) {
		if ( '' === $option[1] ) {
			continue; // "Choose an option".
		}
		// Both parts were escaped by WooCommerce; decoded and escaped again here for the attribute context.
		$buttons .= sprintf(
			'<button type="button" class="variation-buttons__option" data-value="%1$s" aria-pressed="false"><span class="variation-buttons__name" dir="auto">%2$s</span></button>',
			esc_attr( html_entity_decode( $option[1], ENT_QUOTES, 'UTF-8' ) ),
			esc_html( html_entity_decode( wp_strip_all_tags( $option[2] ), ENT_QUOTES, 'UTF-8' ) )
		);
	}
	if ( '' === $buttons ) {
		return $html;
	}
	return str_replace( '<select ', '<select data-has-buttons ', $html )
		. sprintf(
			'<div class="variation-buttons" role="group" aria-label="%1$s" data-for="%2$s">%3$s</div>',
			esc_attr( wc_attribute_label( $attribute, $product ) ),
			esc_attr( $id ),
			$buttons
		);
}
add_filter( 'woocommerce_dropdown_variation_attribute_options_html', 'shevach_theme_variation_buttons', 10, 2 );

// Without JavaScript the buttons cannot fill the select: show the select instead.
add_action(
	'wp_head',
	static function () {
		if ( is_product() ) {
			echo '<noscript><style>.variation-buttons{display:none!important}select[data-has-buttons]{position:static!important;inline-size:auto!important;block-size:auto!important;clip-path:none!important;margin:0!important}</style></noscript>' . "\n";
		}
	},
	30
);

// Messages for the theme's variation script (product.js), which replaces WooCommerce's.
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! is_product() || ! wp_script_is( 'shevach-product', 'enqueued' ) ) {
			return;
		}
		$messages = array(
			'selectOptions' => esc_html__( 'Please choose an option before adding this product to your cart.', 'shevach-theme' ),
			'unavailable'   => esc_html__( 'Sorry, this option is unavailable. Please choose another one.', 'shevach-theme' ),
			'noMatch'       => esc_html__( 'Sorry, no product matches your choice. Please choose another option.', 'shevach-theme' ),
			'cleared'       => esc_html__( 'Product options cleared.', 'shevach-theme' ),
			'soldOut'       => esc_html__( 'Sold out', 'shevach-theme' ),
		);
		wp_add_inline_script( 'shevach-product', 'window.shevachProduct=' . wp_json_encode( $messages ) . ';', 'before' );
	},
	20
);

/**
 * Product labels on a card or the product gallery: Shevach Core's labels (custom,
 * "-x%", "Sold out"), or just "Sold out" without the plugin.
 *
 * @param WC_Product $product Product.
 * @param string     $context card|gallery.
 */
function shevach_theme_product_labels( WC_Product $product, string $context = 'card' ): void {
	if ( function_exists( 'shevach_product_labels' ) ) {
		$labels = shevach_product_labels( $product );
	} else {
		$labels = $product->is_in_stock() ? array() : array(
			array(
				'type'  => 'soldout',
				'text'  => __( 'Sold out', 'shevach-theme' ),
				'color' => 'dark',
			),
		);
	}
	if ( ! $labels ) {
		return;
	}
	printf( '<div class="product-labels product-labels--%s">', esc_attr( 'gallery' === $context ? 'gallery' : 'card' ) );
	foreach ( $labels as $label ) {
		printf(
			'<span class="product-label product-label--%1$s product-label--%2$s">%3$s</span>',
			esc_attr( sanitize_html_class( $label['type'] ?? 'custom' ) ),
			esc_attr( sanitize_html_class( $label['color'] ?? 'green' ) ),
			esc_html( $label['text'] ?? '' )
		);
	}
	echo '</div>';
}
