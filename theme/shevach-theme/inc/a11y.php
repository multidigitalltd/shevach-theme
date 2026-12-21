<?php
/**
 * Accessibility toolbar (template-parts/a11y-toolbar.php): the statement page and the early
 * script that applies the visitor's choices before the page paints.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether the OneTap accessibility plugin (which this toolbar replaces) is still active.
 */
function shevach_theme_a11y_plugin_active(): bool {
	foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
		if ( str_starts_with( (string) $plugin, 'accessibility-onetap/' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether to show the toolbar: not while OneTap is active, so there are never two.
 */
function shevach_theme_a11y_toolbar_on(): bool {
	/**
	 * Whether to show the accessibility toolbar.
	 *
	 * @param bool $show Show it.
	 */
	return (bool) apply_filters( 'shevach_a11y_toolbar', ! shevach_theme_a11y_plugin_active() );
}

/**
 * Address of the accessibility statement in the page language: the published page that holds
 * the [shevach_accessibility_statement] shortcode, or '' when there is none.
 */
function shevach_theme_a11y_statement_url(): string {
	$id = get_transient( 'shevach_a11y_statement' );
	if ( false === $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cached in a transient right below.
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID LIMIT 1",
				'%' . $wpdb->esc_like( '[shevach_accessibility_statement' ) . '%'
			)
		);
		set_transient( 'shevach_a11y_statement', $id, DAY_IN_SECONDS );
	}
	return $id ? (string) get_permalink( (int) $id ) : '';
}

/**
 * Forget the statement page when a page is saved or removed.
 *
 * @param int $post_id Post ID.
 */
function shevach_theme_a11y_forget_statement( int $post_id ): void {
	if ( 'page' === get_post_type( $post_id ) ) {
		delete_transient( 'shevach_a11y_statement' );
	}
}
add_action( 'save_post', 'shevach_theme_a11y_forget_statement' );
add_action( 'deleted_post', 'shevach_theme_a11y_forget_statement' );

/**
 * The visitor's choices, applied in the <head> before the page paints (classes on <html>).
 * Kept in their browser only, so cached pages stay the same for everyone.
 */
function shevach_theme_a11y_early(): void {
	if ( ! shevach_theme_a11y_toolbar_on() ) {
		return;
	}
	wp_print_inline_script_tag( 'try{var a=JSON.parse(localStorage.getItem("shevach-a11y")||"{}"),c=document.documentElement.classList;for(var k in a)a[k]&&c.add("a11y-"+k+("size"==k?"-"+a[k]:""))}catch(e){}', array( 'id' => 'shevach-a11y-early' ) );
}
add_action( 'wp_head', 'shevach_theme_a11y_early', 2 );
