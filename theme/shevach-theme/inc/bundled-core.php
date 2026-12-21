<?php
/**
 * One zip: the theme ships its companion plugin, Shevach Core (bundled/shevach-core, added
 * by tools/zip.mjs), and installs it.
 *
 * The site features stay a plugin. The language engine must run before WordPress loads the
 * theme (locale, text direction and translations are set up by then), and orders, their
 * language, redirects and the wishlist must keep working if the theme is ever switched.
 *
 * When: on theme activation, then on any admin screen or WP-CLI run while the bundled copy
 * is newer than the installed one, or the plugin is inactive. Updating the theme therefore
 * updates the plugin. `wp shevach-theme core` does it on demand (launch day).
 * A dev checkout has nothing bundled (the plugin is its own folder) and does nothing here.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

const SHEVACH_THEME_CORE_PLUGIN = 'shevach-core/shevach-core.php';

/**
 * Version of a plugin main file ('' when missing).
 *
 * @param string $file Path to shevach-core.php.
 */
function shevach_theme_core_version( string $file ): string {
	if ( ! is_readable( $file ) ) {
		return '';
	}
	return (string) ( get_file_data( $file, array( 'Version' => 'Version' ) )['Version'] ?? '' );
}

/**
 * Whether the plugin needs installing, updating or activating.
 */
function shevach_theme_core_pending(): bool {
	$bundled = shevach_theme_core_version( SHEVACH_THEME_DIR . '/bundled/shevach-core/shevach-core.php' );
	if ( '' === $bundled ) {
		return false;
	}
	// Active and loaded: its own constant tells the version without reading files.
	if ( defined( 'SHEVACH_CORE_VERSION' ) ) {
		return version_compare( $bundled, (string) SHEVACH_CORE_VERSION, '>' );
	}
	return true;
}

/**
 * Install or update the bundled plugin, then activate it.
 *
 * One request at a time: an admin screen and its heartbeat (both run admin_init) could
 * otherwise share the -new/-old folders and swap in a half-copied plugin. WordPress's own
 * upgrader lock is atomic (INSERT IGNORE) and expires after 5 minutes if a request dies.
 *
 * @param bool|null $busy Set to true when another request holds the lock (nothing done).
 * @return string Empty on success, else what went wrong.
 */
function shevach_theme_core_sync( ?bool &$busy = null ): string {
	$busy = false;
	if ( '' === shevach_theme_core_version( SHEVACH_THEME_DIR . '/bundled/shevach-core/shevach-core.php' ) ) {
		return '';
	}
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	if ( ! WP_Upgrader::create_lock( 'shevach_core_sync', 5 * MINUTE_IN_SECONDS ) ) {
		$busy = true;
		return '';
	}
	try {
		return shevach_theme_core_sync_locked();
	} finally {
		WP_Upgrader::release_lock( 'shevach_core_sync' );
	}
}

/**
 * The sync itself; the caller holds the lock. Versions are read here, inside the lock, so a
 * request that waited sees the copy the other one just installed and does nothing.
 *
 * @return string Empty on success, else what went wrong.
 */
function shevach_theme_core_sync_locked(): string {
	clearstatcache();
	$src       = SHEVACH_THEME_DIR . '/bundled/shevach-core';
	$bundled   = shevach_theme_core_version( $src . '/shevach-core.php' );
	$dest      = WP_PLUGIN_DIR . '/shevach-core';
	$installed = shevach_theme_core_version( $dest . '/shevach-core.php' );
	if ( '' === $bundled ) {
		return '';
	}

	if ( '' === $installed || version_compare( $bundled, $installed, '>' ) ) {
		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return __( 'File changes are turned off (DISALLOW_FILE_MODS). Install the Shevach Core plugin from the theme folder (bundled/shevach-core) by hand.', 'shevach-theme' );
		}
		if ( is_link( $dest ) ) {
			return ''; // A developer's linked copy: leave it alone.
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! WP_Filesystem() ) {
			return __( 'WordPress cannot write to the plugins folder. Install the Shevach Core plugin from the theme folder (bundled/shevach-core) by hand.', 'shevach-theme' );
		}
		global $wp_filesystem;
		// Copy next to the old version, then swap: the running request may still load class
		// files from the old folder, so it is never half-copied or missing.
		$new = $dest . '-new';
		$old = $dest . '-old';
		$wp_filesystem->delete( $new, true );
		$wp_filesystem->delete( $old, true );
		if ( ! $wp_filesystem->mkdir( $new ) ) {
			return __( 'Could not create the Shevach Core plugin folder.', 'shevach-theme' );
		}
		$copied = copy_dir( $src, $new );
		if ( is_wp_error( $copied ) ) {
			$wp_filesystem->delete( $new, true );
			return $copied->get_error_message();
		}
		if ( $wp_filesystem->exists( $dest ) && ! $wp_filesystem->move( $dest, $old ) ) {
			$wp_filesystem->delete( $new, true );
			return __( 'Could not replace the old Shevach Core plugin folder.', 'shevach-theme' );
		}
		if ( ! $wp_filesystem->move( $new, $dest ) ) {
			if ( $wp_filesystem->exists( $old ) ) {
				$wp_filesystem->move( $old, $dest );
			}
			return __( 'Could not install the Shevach Core plugin folder.', 'shevach-theme' );
		}
		$wp_filesystem->delete( $old, true );
		wp_clean_plugins_cache();
		if ( function_exists( 'opcache_reset' ) ) {
			opcache_reset();
		}
	}

	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	if ( ! is_plugin_active( SHEVACH_THEME_CORE_PLUGIN ) ) {
		$result = activate_plugin( SHEVACH_THEME_CORE_PLUGIN );
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
	}
	return '';
}

/**
 * Run the sync for someone allowed to install plugins (or WP-CLI), and keep any error for
 * an admin notice.
 */
function shevach_theme_core_maybe_sync(): void {
	$cli = defined( 'WP_CLI' ) && WP_CLI;
	if ( ! shevach_theme_core_pending() || ( ! $cli && ! current_user_can( 'install_plugins' ) ) ) {
		return;
	}
	$error = shevach_theme_core_sync( $busy );
	if ( $busy ) {
		return; // Another request is installing it right now.
	}
	if ( '' !== $error ) {
		set_transient( 'shevach_theme_core_error', $error, DAY_IN_SECONDS );
	} else {
		delete_transient( 'shevach_theme_core_error' );
	}
}
add_action( 'after_switch_theme', 'shevach_theme_core_maybe_sync' );
add_action( 'admin_init', 'shevach_theme_core_maybe_sync' );
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	add_action( 'init', 'shevach_theme_core_maybe_sync', 100 ); // After check_theme_switched (99).
}

/**
 * Tell admins when the plugin could not be installed.
 */
function shevach_theme_core_notice(): void {
	$error = get_transient( 'shevach_theme_core_error' );
	if ( ! $error || ! current_user_can( 'install_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
		esc_html__( 'Shevach theme:', 'shevach-theme' ),
		esc_html( (string) $error )
	);
}
add_action( 'admin_notices', 'shevach_theme_core_notice' );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	/**
	 * Install, update and activate the bundled Shevach Core plugin.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shevach-theme core
	 */
	WP_CLI::add_command(
		'shevach-theme core',
		static function (): void {
			$bundled = shevach_theme_core_version( SHEVACH_THEME_DIR . '/bundled/shevach-core/shevach-core.php' );
			if ( '' === $bundled ) {
				WP_CLI::warning( 'Nothing bundled in this copy of the theme (a development checkout).' );
				return;
			}
			$error = shevach_theme_core_sync( $busy );
			if ( $busy ) {
				WP_CLI::error( 'Another request is installing Shevach Core right now. Try again in a minute.' );
			}
			if ( '' !== $error ) {
				WP_CLI::error( $error );
			}
			WP_CLI::success( sprintf( 'Shevach Core %s is installed and active.', $bundled ) );
		}
	);
}
