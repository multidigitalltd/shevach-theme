<?php
/**
 * WooCommerce integration: our own styles replace WooCommerce's general CSS.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

// WooCommerce's layout/general CSS is replaced by the theme bundles; keep only what we restyle.
add_filter(
	'woocommerce_enqueue_styles',
	static function ( $styles ) {
		unset( $styles['woocommerce-layout'], $styles['woocommerce-smallscreen'], $styles['woocommerce-general'] );
		return $styles;
	}
);

/**
 * Whether this request needs WooCommerce's jQuery scripts.
 *
 * Only cart, checkout and account (phase 5, payment/delivery plugins) do. The shop and
 * product pages use the theme's vanilla JS (quantity, gallery, variations), so no
 * render-blocking jQuery is loaded there. A variable product whose variations are loaded
 * over AJAX (more than the woocommerce_ajax_variation_threshold) keeps WooCommerce's script.
 */
function shevach_theme_needs_wc_jquery(): bool {
	if ( is_cart() || is_checkout() || is_account_page() ) {
		return true;
	}
	if ( is_product() ) {
		$product = wc_get_product( get_queried_object_id() );
		if ( $product && $product->is_type( 'variable' ) ) {
			$threshold = (int) apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
			return count( $product->get_children() ) > $threshold;
		}
	}
	/**
	 * Force WooCommerce's jQuery scripts on (e.g. for a plugin that needs them).
	 *
	 * @param bool $needs Default false.
	 */
	return (bool) apply_filters( 'shevach_theme_needs_wc_jquery', false );
}

/**
 * Dequeue WooCommerce's jQuery scripts where the theme's vanilla JS replaces them.
 *
 * Runs twice: at enqueue time and again before footer scripts print, because the
 * variable add-to-cart template enqueues its script while the page renders.
 */
function shevach_theme_dequeue_wc_scripts(): void {
	if ( shevach_theme_needs_wc_jquery() ) {
		return;
	}
		$handles = array(
			'woocommerce',
			'wc-add-to-cart',
			'wc-add-to-cart-variation',
			'wp-util',
			'wc-single-product',
			'wc-cart-fragments',
			'jquery-blockui',
			'js-cookie',
			'wc-flexslider',
			'flexslider',
			'wc-photoswipe',
			'photoswipe',
			'wc-photoswipe-ui-default',
			'photoswipe-ui-default',
			'wc-zoom',
			'zoom',
		);
		foreach ( $handles as $handle ) {
			wp_dequeue_script( $handle );
		}
		wp_dequeue_style( 'photoswipe' );
		wp_dequeue_style( 'photoswipe-default-skin' );
}
add_action( 'wp_enqueue_scripts', 'shevach_theme_dequeue_wc_scripts', 99 );
add_action( 'wp_footer', 'shevach_theme_dequeue_wc_scripts', 1 );

// Prices like the live site: "50 ₪" and "14.90 ₪".
add_filter( 'woocommerce_price_trim_zeros', '__return_true' );

require SHEVACH_THEME_DIR . '/inc/shop.php';

// No sidebars in this design.
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );

// Main content wrappers.
remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
add_action(
	'woocommerce_before_main_content',
	static function () {
		echo '<div class="container">';
	},
	10
);
add_action(
	'woocommerce_after_main_content',
	static function () {
		echo '</div>';
	},
	10
);

/**
 * IDs of visible products in a category, in the category page's order. Cached for an hour and
 * flushed when products change.
 *
 * @param int $term_id Product category.
 * @param int $limit   Max products.
 * @return int[]
 */
function shevach_theme_category_product_ids( int $term_id, int $limit ): array {
	$version = (string) get_option( 'shevach_products_version', '1' );
	$key     = 'shevach_cat_products2_' . $term_id . '_' . $limit;
	$cache   = get_transient( $key );
	if ( is_array( $cache ) && ( $cache['v'] ?? '' ) === $version ) {
		return $cache['ids'];
	}
	$term = get_term( $term_id, 'product_cat' );
	if ( ! $term instanceof WP_Term ) {
		return array();
	}
	$ids = wc_get_products(
		array(
			'status'               => 'publish',
			'visibility'           => 'catalog',
			'category'             => array( $term->slug ),
			'limit'                => $limit,
			// The category page's order: the store's manual order, products not placed yet last.
			'orderby'              => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
			'shevach_placed_first' => true,
			'return'               => 'ids',
		)
	);
	$ids = array_map( 'intval', (array) $ids );
	set_transient(
		$key,
		array(
			'v'   => $version,
			'ids' => $ids,
		),
		HOUR_IN_SECONDS
	);
	return $ids;
}

/**
 * Invalidate the cached product lists (one cheap option write).
 */
function shevach_theme_bump_products_version(): void {
	update_option( 'shevach_products_version', (string) time(), true );
}
add_action( 'woocommerce_update_product', 'shevach_theme_bump_products_version' );
add_action( 'woocommerce_new_product', 'shevach_theme_bump_products_version' );
add_action( 'woocommerce_delete_product', 'shevach_theme_bump_products_version' );
add_action( 'woocommerce_trash_product', 'shevach_theme_bump_products_version' );

/**
 * Trash and restore from the admin go through wp_trash_post() / wp_untrash_post(), which
 * do not fire woocommerce_trash_product (only the CRUD delete does), so hook them directly.
 *
 * @param int $post_id Post ID.
 */
function shevach_theme_bump_products_version_for_post( $post_id ): void {
	if ( 'product' === get_post_type( (int) $post_id ) ) {
		shevach_theme_bump_products_version();
	}
}
add_action( 'trashed_post', 'shevach_theme_bump_products_version_for_post' );
add_action( 'untrashed_post', 'shevach_theme_bump_products_version_for_post' );

/*
 * Checkout coupon link: WooCommerce gives it aria-label="Enter your coupon code", which does
 * not contain the visible text "Click here to enter your code" (WCAG 2.5.3 Label in Name).
 * The visible text is descriptive on its own, so the label is dropped.
 */
add_filter(
	'woocommerce_checkout_coupon_message',
	static function ( $message ) {
		return (string) preg_replace( '/\saria-label="[^"]*"/', '', (string) $message, 1 );
	}
);

/*
 * Cart: checkout.js updates the cart by itself, so the "Update cart" button is hidden. The
 * class is set in <head> (cart page only) so the button is gone before the first paint, not
 * after the deferred script runs (layout shift). Without JS the class never appears.
 */
add_action(
	'wp_head',
	static function () {
		if ( is_cart() ) {
			wp_print_inline_script_tag( "document.documentElement.classList.add('js-auto-update');" );
		}
	},
	2
);

/**
 * WooCommerce's own pages (cart, checkout, my account): the shortcode each one runs.
 *
 * @return array<int, string> Page ID => shortcode tag.
 */
function shevach_theme_wc_core_pages(): array {
	$pages = array();
	foreach (
		array(
			'cart'      => 'woocommerce_cart',
			'checkout'  => 'woocommerce_checkout',
			'myaccount' => 'woocommerce_my_account',
		) as $page => $tag
	) {
		$id = (int) wc_get_page_id( $page );
		if ( $id > 0 ) {
			$pages[ $id ] = $tag;
		}
	}
	return $pages;
}

/**
 * Cart, checkout and my account built with a page builder (the old theme's Elementor pages
 * with Woodmart widgets) show WooCommerce's own form here, styled by this theme: the builder's
 * layout needs the old theme's CSS and breaks without it. Nothing is written: the stored page
 * stays as it is, for the editor and for the old theme.
 *
 * @param mixed  $value    Meta value (null = not filtered).
 * @param int    $post_id  Post ID.
 * @param string $meta_key Meta key.
 * @return mixed
 */
function shevach_theme_wc_pages_skip_builder( $value, $post_id, $meta_key ) {
	if ( is_admin() || ! $post_id || ! in_array( $meta_key, array( '_elementor_edit_mode', '_wp_page_template' ), true ) ) {
		return $value;
	}
	if ( ! isset( shevach_theme_wc_core_pages()[ (int) $post_id ] ) ) {
		return $value;
	}
	return '_wp_page_template' === $meta_key ? array( 'default' ) : array( '' );
}
add_filter( 'get_post_metadata', 'shevach_theme_wc_pages_skip_builder', 10, 3 );

/**
 * The same pages: run WooCommerce's shortcode when the stored content is the builder's.
 * Priority 2: after the Hebrew content swap (priority 1, which can bring the Hebrew copy's
 * builder layout), before blocks (9) and shortcodes (11) are rendered.
 *
 * @param string $content Content.
 */
function shevach_theme_wc_pages_content( $content ): string {
	$content = (string) $content;
	$id      = (int) get_the_ID();
	$tag     = shevach_theme_wc_core_pages()[ $id ] ?? '';
	if ( '' === $tag || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( has_shortcode( $content, $tag ) || has_block( 'woocommerce/' . str_replace( array( 'woocommerce_', '_' ), array( '', '-' ), $tag ), $content ) ) {
		return $content;
	}
	return '[' . $tag . ']';
}
add_filter( 'the_content', 'shevach_theme_wc_pages_content', 2 );

/**
 * The checkout's order button says what it does: it takes the customer to the payment page
 * (PayPlus), so "Continue to payment" rather than "Place order". Payment gateways that set a
 * text of their own (WooCommerce swaps it in when the gateway is chosen) get the same one.
 */
function shevach_theme_order_button_text(): string {
	return __( 'Continue to payment', 'shevach-theme' );
}
add_filter( 'woocommerce_order_button_text', 'shevach_theme_order_button_text', 20 );
add_filter(
	'woocommerce_available_payment_gateways',
	static function ( $gateways ) {
		foreach ( (array) $gateways as $gateway ) {
			if ( is_object( $gateway ) && property_exists( $gateway, 'order_button_text' ) && '' !== (string) $gateway->order_button_text ) {
				$gateway->order_button_text = shevach_theme_order_button_text();
			}
		}
		return $gateways;
	},
	20
);

/**
 * In a payment method's box, the sentence about American Express (Amex) is shown in red. The
 * text itself is the store's, in the payment plugin's settings (PayPlus prints its description
 * as plain text, past WooCommerce's description filter, so the theme marks it in the printed
 * box: woocommerce/checkout/payment-method.php). On the Hebrew site the Amex sentence, and the
 * PayPlus sentence before it, are shown in Hebrew.
 *
 * @param string $html The payment box's HTML, as the gateway printed it.
 */
function shevach_theme_payment_box_notice( string $html ): string {
	$amex = '/amex|american\s*express|אמריקן\s*אקספרס|אמקס/iu';
	if ( ! preg_match( $amex, $html ) ) {
		return $html;
	}
	$he     = class_exists( '\Shevach\Core\I18n\Language' ) && \Shevach\Core\I18n\Language::is_he();
	$hebrew = array(
		'pay securely by debit or credit card through payplus.' => __( 'Pay securely by debit or credit card through PayPlus.', 'shevach-theme' ),
	);
	$parts  = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	$skip   = false;
	foreach ( (array) $parts as $i => $part ) {
		$part = (string) $part;
		if ( '' !== $part && '<' === $part[0] ) {
			// Leave the text of scripts and styles alone.
			if ( preg_match( '#^<(/?)(script|style)\b#i', $part, $tag ) ) {
				$skip = '' === $tag[1];
			}
			continue;
		}
		$text = html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( $skip || ! preg_match( $amex, $text ) ) {
			continue;
		}
		$lead      = preg_match( '/^\s*/u', $text, $m ) ? $m[0] : '';
		$sentences = preg_split( '/(?<=[.!?])\s+/u', trim( $text ) );
		foreach ( (array) $sentences as $k => $sentence ) {
			$sentence = (string) $sentence;
			if ( preg_match( $amex, $sentence ) ) {
				$words           = $he ? __( 'Unfortunately, right now we can’t accept American Express (Amex).', 'shevach-theme' ) : $sentence;
				$sentences[ $k ] = '<span class="payment-notice">' . esc_html( $words ) . '</span>';
				continue;
			}
			$key             = strtolower( trim( $sentence ) );
			$sentences[ $k ] = esc_html( $he && isset( $hebrew[ $key ] ) ? $hebrew[ $key ] : $sentence );
		}
		$parts[ $i ] = esc_html( $lead ) . implode( ' ', (array) $sentences );
	}
	return implode( '', (array) $parts );
}

/**
 * The store sells nothing downloadable, so My Account has no "Downloads": the tab is gone
 * from the menu and its address goes to the account's dashboard (301, an old bookmark too).
 *
 * @param array<string, string> $items Account menu items, endpoint => label.
 * @return array<string, string>
 */
function shevach_theme_account_menu_items( $items ): array {
	$items = (array) $items;
	unset( $items['downloads'] );
	return $items;
}
add_filter( 'woocommerce_account_menu_items', 'shevach_theme_account_menu_items', 20 );
add_action(
	'template_redirect',
	static function (): void {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_account_page() && is_wc_endpoint_url( 'downloads' ) ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ), 301 );
			exit;
		}
	}
);

/**
 * The visitor's-language title of the store's own pages (cart, checkout, my account, wishlist),
 * or '' for any other page. The live pages carry one name for both languages (the cart is
 * called "סל קניות" on the English site too).
 *
 * @param int $post_id Page.
 */
function shevach_theme_store_page_title( int $post_id ): string {
	if ( $post_id <= 0 || is_admin() ) {
		return '';
	}
	$titles = array(
		wc_get_page_id( 'cart' )      => __( 'Cart', 'shevach-theme' ),
		wc_get_page_id( 'checkout' )  => __( 'Checkout', 'shevach-theme' ),
		wc_get_page_id( 'myaccount' ) => __( 'My account', 'shevach-theme' ),
	);
	if ( class_exists( '\\Shevach\\Core\\Settings' ) ) {
		$wishlist = (int) \Shevach\Core\Settings::get( 'wishlist_page' );
		if ( $wishlist > 0 ) {
			$titles[ $wishlist ] = __( 'Wishlist', 'shevach-theme' );
		}
	}
	unset( $titles[-1], $titles[0] );
	return $titles[ $post_id ] ?? '';
}
// Early, so WooCommerce's account section titles (Orders, Addresses…) still replace it.
add_filter(
	'the_title',
	static function ( $title, $post_id = 0 ) {
		$store = shevach_theme_store_page_title( (int) $post_id );
		return '' !== $store ? $store : $title;
	},
	5,
	2
);
add_filter(
	'single_post_title',
	static function ( $title, $post ) {
		$store = $post instanceof WP_Post ? shevach_theme_store_page_title( (int) $post->ID ) : '';
		return '' !== $store ? $store : $title;
	},
	5,
	2
);

/**
 * The same for the browser title and the sharing title when Yoast SEO writes them: it reads
 * the page's stored name, so that name is swapped for the visitor's-language title.
 *
 * @param string $title Title Yoast built.
 */
function shevach_theme_store_page_seo_title( $title ) {
	$title = (string) $title;
	if ( ! is_page() ) {
		return $title;
	}
	$id    = (int) get_queried_object_id();
	$store = shevach_theme_store_page_title( $id );
	$name  = (string) get_post_field( 'post_title', $id, 'raw' );
	if ( '' === $store || '' === $name || $store === $name ) {
		return $title;
	}
	return str_replace( $name, $store, $title );
}
add_filter( 'wpseo_title', 'shevach_theme_store_page_seo_title' );
add_filter( 'wpseo_opengraph_title', 'shevach_theme_store_page_seo_title' );
add_filter( 'wpseo_twitter_title', 'shevach_theme_store_page_seo_title' );

/**
 * A picture of each product next to it in the order emails (the store's new-order email and
 * the customer's receipt), whichever email design WooCommerce uses: the classic design
 * leaves it out unless asked.
 *
 * @param array $args Arguments of the order items table.
 */
function shevach_theme_email_item_images( $args ) {
	$args               = (array) $args;
	$args['show_image'] = true;
	if ( empty( $args['image_size'] ) || array( 32, 32 ) === $args['image_size'] ) {
		$args['image_size'] = array( 64, 64 );
	}
	return $args;
}
add_filter( 'woocommerce_email_order_items_args', 'shevach_theme_email_item_images' );
