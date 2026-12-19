<?php
/**
 * Front-end assets: one small global bundle + one bundle per template type.
 *
 * Nothing is loaded globally unless every page needs it. JS is vanilla and deferred.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Template bundle for the current request, or '' when none.
 */
function shevach_theme_bundle(): string {
	if ( is_front_page() ) {
		return 'home';
	}
	if ( is_404() ) {
		return 'notfound';
	}
	if ( function_exists( 'is_woocommerce' ) ) {
		if ( is_product() ) {
			return 'product';
		}
		if ( is_shop() || is_product_taxonomy() || ( is_search() && 'product' === get_query_var( 'post_type' ) ) ) {
			return 'shop';
		}
		if ( is_cart() || is_checkout() || is_account_page() ) {
			return 'checkout';
		}
		if ( function_exists( 'shevach_is_wishlist' ) && shevach_is_wishlist() ) {
			return 'shop';
		}
		if ( is_page_template( 'page-templates/promotions.php' ) ) {
			return 'shop';
		}
	}
	if ( is_page_template( 'page-templates/delivery.php' ) ) {
		return 'delivery';
	}
	return 'page';
}

/**
 * Path and URL of a built asset, or null when it was not built.
 *
 * @param string $type css|js.
 * @param string $name Bundle name.
 * @return array{path: string, url: string, ver: string}|null
 */
function shevach_theme_asset( string $type, string $name ): ?array {
	$rel  = "/assets/dist/{$type}/{$name}.{$type}";
	$path = SHEVACH_THEME_DIR . $rel;
	if ( ! is_readable( $path ) ) {
		return null;
	}
	return array(
		'path' => $path,
		'url'  => SHEVACH_THEME_URI . $rel,
		'ver'  => SHEVACH_THEME_VERSION . '.' . filemtime( $path ),
	);
}

/**
 * Font files. The Ploni web fonts already live in the site's uploads (client license).
 *
 * @return array<int, array{weight: int, file: string}>
 */
function shevach_theme_fonts(): array {
	$base = content_url( 'uploads/2026/01/' );
	/**
	 * Ploni font files.
	 *
	 * @param array $fonts List of [ weight, url ].
	 */
	return (array) apply_filters(
		'shevach_theme_fonts',
		array(
			array(
				'weight' => 400,
				'file'   => $base . 'ploni-regular-aaa.woff2',
			),
			array(
				'weight' => 500,
				'file'   => $base . 'ploni-medium-aaa.woff2',
			),
			array(
				'weight' => 600,
				'file'   => $base . 'ploni-demibold-aaa.woff2',
			),
			array(
				'weight' => 700,
				'file'   => $base . 'ploni-bold-aaa.woff2',
			),
		)
	);
}

/**
 * Preload the two fonts used above the fold.
 */
function shevach_theme_preload_fonts(): void {
	foreach ( shevach_theme_fonts() as $font ) {
		if ( in_array( (int) $font['weight'], array( 400, 700 ), true ) ) {
			printf(
				'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin />' . "\n",
				esc_url( $font['file'] )
			);
		}
	}
}
// Measured in phase 2: without these preloads mobile FCP rose from 1.8 s to 2.7 s and CLS appeared.
add_action( 'wp_head', 'shevach_theme_preload_fonts', 1 );

/**
 * Inline font-face rules for the Ploni family (tiny, so inlined).
 */
function shevach_theme_font_face_css(): string {
	$css = '';
	foreach ( shevach_theme_fonts() as $font ) {
		$css .= sprintf(
			'@font-face{font-family:"Ploni";src:url("%s") format("woff2");font-weight:%d;font-style:normal;font-display:swap}',
			esc_url_raw( $font['file'] ),
			absint( $font['weight'] )
		);
	}
	return $css;
}

/**
 * Enqueue styles and scripts.
 */
function shevach_theme_enqueue(): void {
	$base_css = shevach_theme_asset( 'css', 'base' );
	if ( $base_css ) {
		wp_enqueue_style( 'shevach-base', $base_css['url'], array(), $base_css['ver'] );
		wp_add_inline_style( 'shevach-base', shevach_theme_font_face_css() );
	}

	$bundle = shevach_theme_bundle();
	$css    = shevach_theme_asset( 'css', $bundle );
	if ( $css ) {
		wp_enqueue_style( 'shevach-' . $bundle, $css['url'], array( 'shevach-base' ), $css['ver'] );
	}

	$base_js = shevach_theme_asset( 'js', 'base' );
	if ( $base_js ) {
		wp_enqueue_script(
			'shevach-base',
			$base_js['url'],
			array(),
			$base_js['ver'],
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}
	$js = shevach_theme_asset( 'js', $bundle );
	if ( $js ) {
		wp_enqueue_script(
			'shevach-' . $bundle,
			$js['url'],
			array( 'shevach-base' ),
			$js['ver'],
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'shevach_theme_enqueue' );

/**
 * Defer WooCommerce's Order Attribution scripts (loaded on every page, in the footer).
 *
 * They only read the referrer/UTM into cookies and fill hidden checkout fields, which works
 * the same after the HTML is parsed. Uses the core script-loading strategy API.
 */
function shevach_theme_defer_wc_scripts(): void {
	foreach ( array( 'sourcebuster-js', 'wc-order-attribution' ) as $handle ) {
		if ( wp_script_is( $handle, 'registered' ) ) {
			wp_script_add_data( $handle, 'strategy', 'defer' );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'shevach_theme_defer_wc_scripts', 100 );
