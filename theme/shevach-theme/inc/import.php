<?php
/**
 * First-run import: brings the live site's content into the theme's own fields, so the
 * site looks right the moment the theme is activated, with no commands to run.
 *
 * What it fills (only what is still empty; nothing the client entered is overwritten):
 * - Business details: phone, email, address, hours, accessibility, delivery areas.
 * - Logo, category rail icons, the top-bar menus.
 * - Homepage (Appearance > Homepage): banners, marquee, categories, carousels, videos, hechsher.
 * - Pages: clean content for pages built with Elementor (About, Contact, Accessibility,
 *   Privacy, Promotions, Delivery, Wishlist), their Hebrew text and template; Woodmart
 *   leftovers 301 to their replacements.
 *
 * Nothing is lost. Elementor's own data is never touched. Where a page field is shared
 * with other themes (content, template, featured image, Yoast noindex), the original is
 * saved first and put back when the theme is switched away (Woodmart then shows the site
 * exactly as before), and the import runs again when the theme comes back.
 *
 * Runs on activation and on the next admin screen while an import version is pending;
 * `wp shevach-theme import [--force]` runs it on demand.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

const SHEVACH_THEME_IMPORT_VERSION = 1;
const SHEVACH_THEME_IMPORT_OPTION  = 'shevach_theme_import';
const SHEVACH_THEME_IMPORT_BACKUP  = '_shevach_import_backup';

/** This theme's page values saved on the way out, put back on the way in. */
const SHEVACH_THEME_IMPORT_OURS = '_shevach_import_ours';
const SHEVACH_THEME_IMPORTED    = '_shevach_imported';

/**
 * Attachment for a file in uploads (YYYY/MM/name), registered if the file is there but not
 * in the media library yet. 0 when the file is missing.
 *
 * @param string $rel Path relative to the uploads folder.
 */
function shevach_theme_import_attachment( string $rel ): int {
	$found = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'meta_key'    => '_wp_attached_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- one-time import.
			'meta_value'  => $rel, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value -- one-time import.
			'fields'      => 'ids',
			'numberposts' => 1,
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	$file = wp_get_upload_dir()['basedir'] . '/' . $rel;
	if ( ! is_readable( $file ) ) {
		return 0;
	}
	$type = wp_check_filetype( $file, array_merge( get_allowed_mime_types(), array( 'svg' => 'image/svg+xml' ) ) );
	if ( ! $type['type'] ) {
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => $type['type'],
			'post_title'     => pathinfo( $file, PATHINFO_FILENAME ),
			'post_status'    => 'inherit',
		),
		$file
	);
	if ( ! $id || is_wp_error( $id ) ) {
		return 0;
	}
	if ( 'image/svg+xml' !== $type['type'] ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
	}
	return (int) $id;
}

/**
 * Product category ID by slug (0 when missing).
 *
 * @param string $slug Category slug.
 */
function shevach_theme_import_term( string $slug ): int {
	$term = get_term_by( 'slug', $slug, 'product_cat' );
	return $term ? (int) $term->term_id : 0;
}

/**
 * Write a page's content and nothing else. wp_update_post() would also reset a template
 * this theme does not have (Elementor's, Woodmart's) to "default", add a revision and run
 * page builders' save hooks.
 *
 * @param int    $post_id Page ID.
 * @param string $content Content.
 */
function shevach_theme_import_write_content( int $post_id, string $content ): void {
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- see above; the cache is cleaned next.
	clean_post_cache( $post_id );
}

/**
 * Set a page field that other themes also read, keeping the original for the way back.
 *
 * @param int    $post_id Page ID.
 * @param string $key     Meta key, or 'post_content'.
 * @param mixed  $value   New value.
 */
function shevach_theme_import_set( int $post_id, string $key, $value ): void {
	$backup = get_post_meta( $post_id, SHEVACH_THEME_IMPORT_BACKUP, true );
	$backup = is_array( $backup ) ? $backup : array();
	if ( ! array_key_exists( $key, $backup ) ) {
		if ( 'post_content' === $key ) {
			$backup[ $key ] = (string) get_post_field( 'post_content', $post_id, 'raw' );
		} else {
			$backup[ $key ] = metadata_exists( 'post', $post_id, $key ) ? get_post_meta( $post_id, $key, true ) : null;
		}
		update_post_meta( $post_id, SHEVACH_THEME_IMPORT_BACKUP, wp_slash( $backup ) );
	}
	if ( 'post_content' === $key ) {
		shevach_theme_import_write_content( $post_id, (string) $value );
	} else {
		update_post_meta( $post_id, $key, wp_slash( $value ) );
	}
}

/**
 * Coming back after a theme switch: put back this theme's values as they were when it left.
 *
 * @param int $post_id Page ID.
 * @return bool Whether there was anything to put back.
 */
function shevach_theme_import_reapply( int $post_id ): bool {
	$ours = get_post_meta( $post_id, SHEVACH_THEME_IMPORT_OURS, true );
	if ( ! is_array( $ours ) ) {
		return false;
	}
	foreach ( $ours as $key => $value ) {
		if ( null === $value ) {
			shevach_theme_import_set( $post_id, $key, '' );
			delete_post_meta( $post_id, $key );
		} else {
			shevach_theme_import_set( $post_id, $key, $value );
		}
	}
	delete_post_meta( $post_id, SHEVACH_THEME_IMPORT_OURS );
	update_post_meta( $post_id, SHEVACH_THEME_IMPORTED, SHEVACH_THEME_IMPORT_VERSION );
	return true;
}

/**
 * Put back what the import changed in fields other themes read (theme switched away).
 */
function shevach_theme_import_restore(): void {
	$pages = get_posts(
		array(
			'post_type'   => 'any',
			'post_status' => 'any',
			'meta_key'    => SHEVACH_THEME_IMPORT_BACKUP, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- on theme switch only.
			'fields'      => 'ids',
			'numberposts' => -1,
		)
	);
	foreach ( $pages as $post_id ) {
		$backup = get_post_meta( $post_id, SHEVACH_THEME_IMPORT_BACKUP, true );
		$backup = is_array( $backup ) ? $backup : array();
		// Keep this theme's values as they are now (the client may have edited them since the
		// import): coming back puts them back instead of importing the bundled text again.
		$ours = array();
		foreach ( array_keys( $backup ) as $key ) {
			if ( 'post_content' === $key ) {
				$ours[ $key ] = (string) get_post_field( 'post_content', $post_id, 'raw' );
			} else {
				$ours[ $key ] = metadata_exists( 'post', $post_id, $key ) ? get_post_meta( $post_id, $key, true ) : null;
			}
		}
		update_post_meta( $post_id, SHEVACH_THEME_IMPORT_OURS, wp_slash( $ours ) );
		foreach ( $backup as $key => $value ) {
			if ( 'post_content' === $key ) {
				shevach_theme_import_write_content( $post_id, (string) $value );
			} elseif ( null === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}
		delete_post_meta( $post_id, SHEVACH_THEME_IMPORT_BACKUP );
		delete_post_meta( $post_id, SHEVACH_THEME_IMPORTED );
	}
	// Coming back runs the page import again (the rest only fills what is empty).
	delete_option( SHEVACH_THEME_IMPORT_OPTION );
}
add_action( 'switch_theme', 'shevach_theme_import_restore' );

/**
 * Fill empty business details.
 *
 * @param array $log Lines for the report.
 */
function shevach_theme_import_settings( array &$log ): void {
	$data     = require SHEVACH_THEME_DIR . '/import/settings.php';
	$settings = (array) get_option( 'shevach_core_settings', array() );
	$filled   = array();
	foreach ( $data as $key => $value ) {
		if ( '' === trim( (string) ( $settings[ $key ] ?? '' ) ) ) {
			$settings[ $key ] = $value;
			$filled[]         = $key;
		}
	}
	if ( $filled ) {
		if ( '' === (string) ( $settings['a11y_updated'] ?? '' ) ) {
			$settings['a11y_updated'] = '2025-05-26'; // The live statement's date.
		}
		update_option( 'shevach_core_settings', $settings );
		$log[] = 'Business details: ' . implode( ', ', $filled );
	}
}

/**
 * Logo, rail icons and top-bar menus, where missing.
 *
 * @param array $log Lines for the report.
 */
function shevach_theme_import_header( array &$log ): void {
	if ( ! get_theme_mod( 'custom_logo' ) ) {
		$logo = shevach_theme_import_attachment( '2024/11/Asset-3-1.svg' );
		if ( $logo ) {
			set_theme_mod( 'custom_logo', $logo );
			$log[] = 'Logo';
		}
	}

	$rail  = array(
		'fruit'                => '2026/11/icon-fruit.svg',
		'vegetables'           => '2026/11/icon-vegetables.svg',
		'shabbos'              => '2026/11/icon-shabbos.svg',
		'platters'             => '2026/11/icon-platters.svg',
		'baking-pantry-basics' => '2026/11/icon-pantry.svg',
		'dairy-eggs'           => '2026/11/icon-dairy.svg',
		'deli-meat'            => '2026/11/icon-deli.svg',
		'acai-sushi-salads'    => '2026/11/icon-acai.svg',
		'freezer'              => '2026/12/icon-freezer.svg',
	);
	$icons = 0;
	foreach ( $rail as $slug => $file ) {
		$term = shevach_theme_import_term( $slug );
		if ( $term && ! get_term_meta( $term, '_shevach_rail_icon', true ) ) {
			$icon = shevach_theme_import_attachment( $file );
			if ( $icon ) {
				update_term_meta( $term, '_shevach_rail_icon', $icon );
				++$icons;
			}
		}
	}
	if ( $icons ) {
		$log[] = sprintf( 'Category icons: %d', $icons );
	}

	$locations = (array) get_theme_mod( 'nav_menu_locations', array() );
	$menus     = array(
		'top'    => array(
			'Shevach top bar (EN)',
			array(
				'about-us'   => 'About Us',
				'contact-us' => 'Contact Us',
			),
		),
		'top_he' => array(
			'Shevach top bar (HE)',
			array(
				'about-us'   => 'אודות',
				'delivery'   => 'משלוחים',
				'contact-us' => 'צרו קשר',
			),
		),
	);
	foreach ( $menus as $location => list( $name, $items ) ) {
		if ( ! empty( $locations[ $location ] ) && wp_get_nav_menu_object( (int) $locations[ $location ] ) ) {
			continue;
		}
		$menu = wp_get_nav_menu_object( $name );
		$id   = $menu ? (int) $menu->term_id : (int) wp_create_nav_menu( $name );
		if ( ! $id || is_wp_error( $id ) ) {
			continue;
		}
		if ( ! $menu ) {
			foreach ( $items as $slug => $title ) {
				$page = get_page_by_path( $slug );
				if ( $page ) {
					wp_update_nav_menu_item(
						$id,
						0,
						array(
							'menu-item-object-id' => $page->ID,
							'menu-item-object'    => 'page',
							'menu-item-type'      => 'post_type',
							'menu-item-title'     => $title,
							'menu-item-status'    => 'publish',
						)
					);
				}
			}
		}
		$locations[ $location ] = $id;
		$log[]                  = 'Menu: ' . $name;
	}
	set_theme_mod( 'nav_menu_locations', $locations );
}

/**
 * The homepage, when Appearance > Homepage is still empty.
 *
 * @param array $log Lines for the report.
 */
function shevach_theme_import_home( array &$log ): void {
	$current = get_option( SHEVACH_THEME_HOME_OPTION );
	if ( is_array( $current ) && array_filter( $current ) ) {
		return;
	}
	$build = require SHEVACH_THEME_DIR . '/import/home.php';
	update_option( SHEVACH_THEME_HOME_OPTION, shevach_theme_sanitize_home( $build( 'shevach_theme_import_attachment', 'shevach_theme_import_term' ) ), true );
	$log[] = 'Homepage';
}

/**
 * Whether a page's content is the old builder's, so the import may replace it.
 *
 * Replaced: pages built with Elementor, Woodmart/WPBakery shortcode pages and empty pages.
 * Kept (unless --force): anything else, such as a page already converted by hand or by the
 * 1.0.0 tools, or text the client wrote in the editor.
 *
 * @param WP_Post $post Page.
 */
function shevach_theme_import_is_builder_page( WP_Post $post ): bool {
	global $wpdb;
	// Read the stored value: on the front end the theme hides this key for imported pages.
	$mode = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_elementor_edit_mode' LIMIT 1", $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read during the import.
	if ( 'builder' === $mode ) {
		return true;
	}
	$content = trim( (string) $post->post_content );
	return '' === $content || shevach_theme_import_is_builder_text( $content );
}

/**
 * Whether a text is page-builder output (WPBakery/Woodmart shortcodes or Elementor's HTML), as
 * the Hebrew copies moved from WPML can be.
 *
 * @param string $content Text.
 */
function shevach_theme_import_is_builder_text( string $content ): bool {
	return (bool) preg_match( '/\[(vc_|woodmart_|html_block)|class="[^"]*\belementor/', $content );
}

/**
 * Page content, templates and the retired pages' redirects.
 *
 * @param array $log   Lines for the report.
 * @param bool  $force Import pages again even if done before.
 */
function shevach_theme_import_pages( array &$log, bool $force ): void {
	$dir    = SHEVACH_THEME_DIR . '/import/pages/';
	$config = json_decode( (string) file_get_contents( SHEVACH_THEME_DIR . '/import/pages.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	$read   = static function ( string $file ) use ( $dir ): string {
		$path = '' === $file ? '' : realpath( $dir . $file );
		return $path && str_starts_with( $path, (string) realpath( $dir ) ) ? trim( (string) file_get_contents( $path ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
	};

	// Pages coming back from a theme switch, found by their saved values (not by slug: the
	// client may have renamed or moved them).
	if ( ! $force ) {
		$back = get_posts(
			array(
				'post_type'   => 'any',
				'post_status' => 'any',
				'meta_key'    => SHEVACH_THEME_IMPORT_OURS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- after a theme switch only.
				'fields'      => 'ids',
				'numberposts' => -1,
			)
		);
		foreach ( $back as $post_id ) {
			if ( shevach_theme_import_reapply( (int) $post_id ) ) {
				$log[] = 'Page kept as it was in this theme: ' . wp_make_link_relative( (string) get_permalink( (int) $post_id ) );
			}
		}
	}

	foreach ( (array) ( $config['pages'] ?? array() ) as $page ) {
		$post = get_page_by_path( $page['slug'], OBJECT, 'page' );
		if ( ! $post ) {
			continue;
		}
		if ( ! $force && get_post_meta( $post->ID, SHEVACH_THEME_IMPORTED, true ) ) {
			continue;
		}
		if ( ! $force && shevach_theme_import_reapply( $post->ID ) ) {
			$log[] = 'Page kept as it was in this theme: /' . $page['slug'] . '/';
			continue;
		}
		delete_post_meta( $post->ID, SHEVACH_THEME_IMPORT_OURS );

		if ( ! empty( $page['redirect_to'] ) ) {
			$target = get_page_by_path( $page['redirect_to'], OBJECT, 'page' );
			if ( $target ) {
				update_post_meta( $post->ID, '_shevach_redirect_to', $target->ID );
				shevach_theme_import_set( $post->ID, '_yoast_wpseo_meta-robots-noindex', '1' );
				update_post_meta( $post->ID, SHEVACH_THEME_IMPORTED, SHEVACH_THEME_IMPORT_VERSION );
				$log[] = sprintf( 'Redirect: /%s/ -> /%s/', $page['slug'], $page['redirect_to'] );
			}
			continue;
		}

		$he = $read( $page['he'] ?? '' );
		if ( $force || shevach_theme_import_is_builder_page( $post ) ) {
			shevach_theme_import_set( $post->ID, 'post_content', $read( $page['en'] ?? '' ) );
			// Hebrew builder content (moved from WPML) goes with the English it belonged to: the
			// bundled Hebrew text takes its place, or none, so the new content shows in Hebrew too
			// (its shortcodes speak the page's language). Hebrew written by the client stays.
			if ( shevach_theme_import_is_builder_text( (string) get_post_meta( $post->ID, '_shevach_he_content', true ) ) ) {
				shevach_theme_import_set( $post->ID, '_shevach_he_content', $he );
			}
			if ( ! empty( $page['template'] ) ) {
				shevach_theme_import_set( $post->ID, '_wp_page_template', $page['template'] );
			}
			// The language of the bundled text, only with it: kept text keeps its own.
			if ( ! empty( $page['en_lang'] ) ) {
				update_post_meta( $post->ID, '_shevach_content_lang', sanitize_key( $page['en_lang'] ) );
			}
		} else {
			$log[] = 'Kept: /' . $page['slug'] . '/ (not page-builder content; wp shevach-theme import --force replaces it)';
		}
		if ( ! empty( $page['he_title'] ) && ! get_post_meta( $post->ID, '_shevach_he_title', true ) ) {
			update_post_meta( $post->ID, '_shevach_he_title', $page['he_title'] );
		}
		if ( '' !== $he && ! get_post_meta( $post->ID, '_shevach_he_content', true ) ) {
			update_post_meta( $post->ID, '_shevach_he_content', wp_slash( $he ) );
		}
		if ( ! empty( $page['image'] ) && ! has_post_thumbnail( $post->ID ) ) {
			$image = shevach_theme_import_attachment( ltrim( (string) preg_replace( '#^.*/wp-content/uploads/#', '', (string) $page['image'] ), '/' ) );
			if ( $image ) {
				shevach_theme_import_set( $post->ID, '_thumbnail_id', $image );
			}
		}
		update_post_meta( $post->ID, SHEVACH_THEME_IMPORTED, SHEVACH_THEME_IMPORT_VERSION );
		$log[] = 'Page: /' . $page['slug'] . '/';
	}

	// The wishlist page (Woodmart's shortcode -> ours).
	$settings = (array) get_option( 'shevach_core_settings', array() );
	$wishlist = get_page_by_path( 'wishlist', OBJECT, 'page' );
	if ( $wishlist && ! $force && ! get_post_meta( $wishlist->ID, SHEVACH_THEME_IMPORTED, true ) && shevach_theme_import_reapply( $wishlist->ID ) ) {
		$log[] = 'Page kept as it was in this theme: /wishlist/';
	} elseif ( $wishlist && ( $force || ! get_post_meta( $wishlist->ID, SHEVACH_THEME_IMPORTED, true ) ) ) {
		delete_post_meta( $wishlist->ID, SHEVACH_THEME_IMPORT_OURS );
		if ( ! has_shortcode( $wishlist->post_content, 'shevach_wishlist' ) && ( $force || shevach_theme_import_is_builder_page( $wishlist ) || has_shortcode( $wishlist->post_content, 'woodmart_wishlist' ) ) ) {
			shevach_theme_import_set( $wishlist->ID, 'post_content', '[shevach_wishlist]' );
		}
		if ( ! get_post_meta( $wishlist->ID, '_shevach_he_title', true ) ) {
			update_post_meta( $wishlist->ID, '_shevach_he_title', 'רשימת משאלות' );
		}
		update_post_meta( $wishlist->ID, SHEVACH_THEME_IMPORTED, SHEVACH_THEME_IMPORT_VERSION );
		if ( empty( $settings['wishlist_page'] ) ) {
			$settings['wishlist_page'] = $wishlist->ID;
			update_option( 'shevach_core_settings', $settings );
		}
		$log[] = 'Page: /wishlist/';
	}
}

/**
 * Elementor (if still active) must not replace an imported page's content with its own
 * render: for this theme, those pages are not "built with Elementor". Other themes, and the
 * editor, still see Elementor's data as it is.
 *
 * @param mixed  $value    Short-circuit value.
 * @param int    $post_id  Post ID.
 * @param string $meta_key Meta key.
 * @return mixed
 */
function shevach_theme_import_hide_builder( $value, $post_id, $meta_key ) {
	if ( '_elementor_edit_mode' !== $meta_key || is_admin() || ! $post_id ) {
		return $value;
	}
	return get_post_meta( (int) $post_id, SHEVACH_THEME_IMPORTED, true ) ? '' : $value;
}
add_filter( 'get_post_metadata', 'shevach_theme_import_hide_builder', 10, 3 );

/**
 * Run the import.
 *
 * @param bool $force Import the pages again even if done before.
 * @return string[] What was imported.
 */
function shevach_theme_import_run( bool $force = false ): array {
	$log = array();
	shevach_theme_import_settings( $log );
	shevach_theme_import_header( $log );
	shevach_theme_import_home( $log );
	shevach_theme_import_pages( $log, $force );

	update_option(
		SHEVACH_THEME_IMPORT_OPTION,
		array(
			'version' => SHEVACH_THEME_IMPORT_VERSION,
			'time'    => time(),
			'log'     => $log,
		),
		false
	);
	if ( $log ) {
		if ( function_exists( 'shevach_theme_flush_category_tree' ) ) {
			shevach_theme_flush_category_tree();
		}
		flush_rewrite_rules();
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache API.
		set_transient( 'shevach_theme_import_notice', $log, DAY_IN_SECONDS );
	}
	return $log;
}

/**
 * Run once per import version: on activation, or the next admin screen (theme updated in
 * place). One request at a time.
 */
function shevach_theme_import_maybe(): void {
	$done = get_option( SHEVACH_THEME_IMPORT_OPTION );
	if ( is_array( $done ) && (int) ( $done['version'] ?? 0 ) >= SHEVACH_THEME_IMPORT_VERSION ) {
		return;
	}
	$cli = defined( 'WP_CLI' ) && WP_CLI;
	if ( ! $cli && ! current_user_can( 'manage_options' ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	if ( ! WP_Upgrader::create_lock( 'shevach_theme_import', 5 * MINUTE_IN_SECONDS ) ) {
		return;
	}
	try {
		shevach_theme_import_run();
	} finally {
		WP_Upgrader::release_lock( 'shevach_theme_import' );
	}
}
add_action( 'after_switch_theme', 'shevach_theme_import_maybe', 20 );
add_action( 'admin_init', 'shevach_theme_import_maybe' );

/**
 * Tell the admin what was brought over.
 */
function shevach_theme_import_notice(): void {
	$log = get_transient( 'shevach_theme_import_notice' );
	if ( ! $log || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	delete_transient( 'shevach_theme_import_notice' );
	printf(
		'<div class="notice notice-success is-dismissible"><p><strong>%1$s</strong> %2$s</p><p>%3$s <a href="%4$s">%5$s</a></p></div>',
		esc_html__( 'Shevach theme:', 'shevach-theme' ),
		esc_html__( 'the site content was brought over from the previous theme. Nothing was deleted; switching back to the previous theme shows the site as it was.', 'shevach-theme' ),
		esc_html( implode( ' · ', (array) $log ) ),
		esc_url( admin_url( 'themes.php?page=shevach-home' ) ),
		esc_html__( 'Edit the homepage', 'shevach-theme' )
	);
}
add_action( 'admin_notices', 'shevach_theme_import_notice' );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/**
	 * Bring the live site's content into the theme (fills only what is empty).
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Import the pages again even if they were imported before.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shevach-theme import
	 */
	WP_CLI::add_command(
		'shevach-theme import',
		static function ( $args, $assoc ): void {
			$log = shevach_theme_import_run( ! empty( $assoc['force'] ) );
			foreach ( $log as $line ) {
				WP_CLI::log( $line );
			}
			WP_CLI::success( $log ? 'Imported.' : 'Nothing to import: everything is already filled.' );
		}
	);
}
