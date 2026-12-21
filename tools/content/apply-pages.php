<?php
/**
 * Apply the clean page content in tools/content/pages.json (local and staging only).
 *
 * Pages are found by their English slug. English content goes to post_content, Hebrew to
 * the Shevach Core Hebrew meta; an empty "he" leaves the Hebrew field empty (the page then
 * shows the same content in both languages, e.g. a shortcode that translates itself).
 * "en_lang": "he" marks English content that exists only in Hebrew; the theme then prints
 * it with lang="he" dir="rtl", so screen readers read it in Hebrew (WCAG 3.1.2). "image" sets the featured image (the
 * decorative artwork of the page template), downloading it once into the media library.
 * "redirect_to": "<slug>" retires a page: it stays published and 301s to that page, in both
 * languages (Shevach Core), and is marked noindex for Yoast; its content is left alone.
 *
 * Usage: wp eval-file tools/content/apply-pages.php [dry-run] [allow-production]
 * (WP-CLI takes no --flags after eval-file: pass the words. allow-production: launch day
 * only, after the same run was reviewed on staging.)
 *
 * @package Shevach\Tools
 */

// phpcs:disable -- Dev/staging CLI script.

if ( ! defined( 'WP_CLI' ) ) {
	exit;
}
$flag = static fn( string $name ): bool => ! empty( $args ) && ( in_array( $name, $args, true ) || in_array( '--' . $name, $args, true ) );
if ( 'production' === wp_get_environment_type() && ! $flag( 'allow-production' ) ) {
	WP_CLI::error( 'Not on production. Run this on local or staging, then review the pages (launch day: allow-production).' );
}

$dry    = $flag( 'dry-run' );
$dir    = __DIR__ . '/pages/';
$config = json_decode( (string) file_get_contents( __DIR__ . '/pages.json' ), true );
if ( ! is_array( $config ) || empty( $config['pages'] ) ) {
	WP_CLI::error( 'pages.json is missing or invalid.' );
}

$read = static function ( string $file ) use ( $dir ): string {
	if ( '' === $file ) {
		return '';
	}
	$path = realpath( $dir . $file );
	if ( ! $path || 0 !== strpos( $path, realpath( $dir ) ) || ! is_readable( $path ) ) {
		WP_CLI::error( "Content file not found: {$file}" );
	}
	return trim( (string) file_get_contents( $path ) );
};

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

foreach ( $config['pages'] as $page ) {
	$post = get_page_by_path( $page['slug'], OBJECT, 'page' );
	if ( ! $post ) {
		WP_CLI::warning( "No page with slug {$page['slug']}: skipped." );
		continue;
	}
	// A retired page: keep it published (both addresses keep resolving) and 301 it to its replacement.
	if ( ! empty( $page['redirect_to'] ) ) {
		$target = get_page_by_path( $page['redirect_to'], OBJECT, 'page' );
		if ( ! $target ) {
			WP_CLI::warning( "{$page['slug']}: no page {$page['redirect_to']} to redirect to: skipped." );
			continue;
		}
		WP_CLI::log( sprintf( '%s #%d: redirects to %s #%d%s', $page['slug'], $post->ID, $page['redirect_to'], $target->ID, $dry ? ' [dry run]' : '' ) );
		if ( ! $dry ) {
			update_post_meta( $post->ID, '_shevach_redirect_to', $target->ID );
			// Out of the Yoast sitemap and the index.
			update_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', '1' );
		}
		continue;
	}
	$en = $read( $page['en'] ?? '' );
	$he = $read( $page['he'] ?? '' );

	WP_CLI::log( sprintf( '%s #%d: %d / %d bytes (en / he)%s', $page['slug'], $post->ID, strlen( $en ), strlen( $he ), $dry ? ' [dry run]' : '' ) );
	if ( $dry ) {
		continue;
	}

	wp_update_post(
		wp_slash(
			array(
				'ID'           => $post->ID,
				'post_title'   => $page['title'] ?? $post->post_title,
				'post_content' => $en,
			)
		)
	);
	update_post_meta( $post->ID, '_wp_page_template', $page['template'] ?? 'default' );
	foreach ( array( '_elementor_edit_mode', '_elementor_template_type', '_elementor_data', '_elementor_page_settings', '_elementor_css', '_elementor_page_assets', '_elementor_element_cache' ) as $key ) {
		delete_post_meta( $post->ID, $key );
	}
	if ( ! empty( $page['en_lang'] ) ) {
		update_post_meta( $post->ID, '_shevach_content_lang', sanitize_key( $page['en_lang'] ) );
	} else {
		delete_post_meta( $post->ID, '_shevach_content_lang' );
	}
	if ( ! empty( $page['he_title'] ) ) {
		update_post_meta( $post->ID, '_shevach_he_title', $page['he_title'] );
	}
	if ( '' !== $he ) {
		update_post_meta( $post->ID, '_shevach_he_content', wp_slash( $he ) );
	} else {
		delete_post_meta( $post->ID, '_shevach_he_content' );
	}

	if ( ! empty( $page['image'] ) && ! has_post_thumbnail( $post->ID ) ) {
		// Reuse the attachment when it is already in the library: on staging the live
		// uploads come along (same path); locally the seed imports it with its source URL.
		$relative = ltrim( (string) preg_replace( '#^.*/wp-content/uploads/#', '', (string) wp_parse_url( $page['image'], PHP_URL_PATH ) ), '/' );
		$existing = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'   => '_shevach_source_url',
						'value' => $page['image'],
					),
					array(
						'key'   => '_wp_attached_file',
						'value' => $relative,
					),
				),
			)
		);
		$image_id = $existing ? (int) $existing[0] : media_sideload_image( $page['image'], $post->ID, '', 'id' );
		if ( is_wp_error( $image_id ) ) {
			WP_CLI::warning( "Image for {$page['slug']}: " . $image_id->get_error_message() );
		} else {
			update_post_meta( $image_id, '_shevach_source_url', $page['image'] );
			update_post_meta( $image_id, '_wp_attachment_image_alt', '' );
			set_post_thumbnail( $post->ID, $image_id );
		}
	}
}
WP_CLI::success( $dry ? 'Dry run finished.' : 'Pages updated.' );
