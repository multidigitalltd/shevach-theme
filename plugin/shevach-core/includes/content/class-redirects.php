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
		return $target;
	}

	/**
	 * 301 a retired page to its replacement.
	 */
	public static function redirect(): void {
		// The posts page is the blog index: is_home() with the page as the queried object.
		$posts_page = is_home() && ! is_front_page() && 'page' === get_option( 'show_on_front' );
		if ( ( ! is_page() && ! $posts_page ) || is_preview() ) {
			return;
		}
		$target = self::target( (int) get_queried_object_id() );
		$url    = $target ? get_permalink( $target ) : '';
		if ( ! $url ) {
			return;
		}
		wp_safe_redirect( Links::with_request_query( $url, true ), 301, 'Shevach' );
		exit;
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
