<?php
/**
 * Page redirects: a retired page sends visitors (301) to the page that replaced it, in the
 * same language and with the query string. The old page stays published, so its English and
 * Hebrew addresses keep resolving and both redirect.
 *
 * Set by tools/content/apply-pages.php ("redirect_to" in pages.json); shown in the page list
 * as "Redirects to: …". Remove the redirect by deleting the _shevach_redirect_to custom field.
 * Also works for the posts page (Settings > Reading), which WordPress serves as the blog
 * index rather than as a page.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Content;

use Shevach\Core\I18n\Links;

defined( 'ABSPATH' ) || exit;

/**
 * Retired page redirects.
 */
final class Redirects {

	public const META = '_shevach_redirect_to';

	/**
	 * Hook the redirect (after the language gate, before the Hebrew-slug redirect: one hop).
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'redirect' ), 4 );
		add_filter( 'display_post_states', array( self::class, 'post_state' ), 10, 2 );
	}

	/**
	 * The published page a page redirects to, or 0.
	 *
	 * @param int $page_id Page ID.
	 */
	public static function target( int $page_id ): int {
		$target = (int) get_post_meta( $page_id, self::META, true );
		if ( ! $target || $target === $page_id || 'publish' !== get_post_status( $target ) || 'page' !== get_post_type( $target ) ) {
			return 0;
		}
		// A target that is itself retired would chain (A, B, C) or loop (A, B, A): no redirect.
		if ( (int) get_post_meta( $target, self::META, true ) ) {
			return 0;
		}
		return $target;
	}

	/**
	 * 301 a retired page to its replacement.
	 */
	public static function redirect(): void {
		// The posts page is the blog index: is_home() with the page as the queried object.
		$posts_page = is_home() && ! is_front_page() && 'page' === get_option( 'show_on_front' );
		if ( ! is_page() && ! $posts_page ) {
			return;
		}
		$page_id = (int) get_queried_object_id();
		// Editors previewing the retired page see it; "?preview=true" alone is a public query var.
		if ( is_preview() && current_user_can( 'edit_post', $page_id ) ) {
			return;
		}
		$target = self::target( $page_id );
		$url    = $target ? get_permalink( $target ) : '';
		if ( ! $url ) {
			return;
		}
		$url = self::strip_query_vars( Links::with_request_query( $url, true ) );
		if ( self::is_current_request( $url ) ) {
			return;
		}
		wp_safe_redirect( $url, 301, 'Shevach' );
		exit;
	}

	/**
	 * Drop WordPress's own query vars from a redirect URL. They pick the object to show
	 * (?page_id=, ?pagename=, ?p=, ?preview=…): copied over, "/?page_id=<retired>" would
	 * select the retired page again and redirect to itself forever.
	 *
	 * @param string $url URL with the request's query string.
	 */
	private static function strip_query_vars( string $url ): string {
		global $wp;
		$vars = $wp instanceof \WP ? (array) $wp->public_query_vars : array();
		$vars = array_merge( $vars, array( 'p', 'page_id', 'pagename', 'name', 'preview', 'preview_id', 'preview_nonce', 'page', 'paged' ) );
		return remove_query_arg( array_unique( $vars ), $url );
	}

	/**
	 * Whether a URL is the page being requested (a redirect there would loop).
	 *
	 * @param string $url Absolute URL.
	 */
	private static function is_current_request( string $url ): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared, never printed.
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? rawurldecode( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$target = (string) wp_parse_url( $url, PHP_URL_PATH ) . ( wp_parse_url( $url, PHP_URL_QUERY ) ? '?' . wp_parse_url( $url, PHP_URL_QUERY ) : '' );
		return '' !== $uri && untrailingslashit( rawurldecode( $target ) ) === untrailingslashit( $uri );
	}

	/**
	 * "Redirects to: Delivery" in Pages > All pages.
	 *
	 * @param array<string, string> $states Post states.
	 * @param \WP_Post              $post   Post.
	 * @return array<string, string>
	 */
	public static function post_state( $states, $post ) {
		if ( $post instanceof \WP_Post && 'page' === $post->post_type ) {
			$target = self::target( (int) $post->ID );
			if ( $target ) {
				/* translators: %s: title of the page visitors are sent to. */
				$states['shevach_redirect'] = sprintf( __( 'Redirects to: %s', 'shevach-core' ), get_the_title( $target ) );
			}
		}
		return $states;
	}
}
