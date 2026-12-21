<?php
/**
 * Theme supports, menus and image sizes.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'after_setup_theme',
	static function () {
		load_theme_textdomain( 'shevach-theme', SHEVACH_THEME_DIR . '/languages' );

		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'responsive-embeds' );
		// Shevach Core features the theme styles itself (no plugin fallback CSS).
		add_theme_support( 'shevach-whatsapp' );
		add_theme_support(
			'html5',
			array( 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' )
		);
		add_theme_support(
			'custom-logo',
			array(
				'height'      => 120,
				'width'       => 200,
				'flex-height' => true,
				'flex-width'  => true,
			)
		);

		add_theme_support(
			'woocommerce',
			array(
				'thumbnail_image_width' => 400,
				'single_image_width'    => 800,
				'product_grid'          => array(
					'default_columns' => 5,
					'min_columns'     => 2,
					'max_columns'     => 6,
				),
			)
		);

		// English locations, each with a Hebrew twin.
		$locations = array(
			'top'        => __( 'Top bar', 'shevach-theme' ),
			'categories' => __( 'Categories menu', 'shevach-theme' ),
			'footer'     => __( 'Footer', 'shevach-theme' ),
		);
		$menus     = array();
		foreach ( $locations as $key => $label ) {
			$menus[ $key ]         = $label . ' (EN)';
			$menus[ $key . '_he' ] = $label . ' (HE)';
		}
		register_nav_menus( $menus );
	}
);

/**
 * Remove front-end bloat WordPress adds by default.
 */
add_action(
	'init',
	static function () {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		remove_action( 'wp_head', 'rest_output_link_wp_head' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}
);

/**
 * Classic theme: skip block-library and global styles we do not use on the front end.
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_singular( 'post' ) ) {
			return; // Blog posts may contain blocks.
		}
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'wp-block-library-theme' );
		wp_dequeue_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
	},
	100
);
