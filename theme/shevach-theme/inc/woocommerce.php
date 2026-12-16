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
