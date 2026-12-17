<?php
/**
 * Hebrew slugs: keep the existing Hebrew URLs (e.g. /he/אודותינו/, /he/product-category/פירות/).
 *
 * Each post or term may store its own Hebrew slug. Hebrew links use it, and Hebrew
 * requests are mapped back to the native (English) slug before WordPress queries.
 * Objects without a Hebrew slug use the English slug under /he/.
 *
 * Slugs are stored in the same encoded form WordPress uses for post_name / term slug.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Slug translation for links and routing.
 */
final class Slugs {

	public const POST_META = '_shevach_he_slug';
	public const TERM_META = '_shevach_he_slug';

	private const CACHE_GROUP = 'shevach_slugs';

	/**
	 * Hook link and request filters.
	 */
	public static function register(): void {
		add_filter( 'post_type_link', array( self::class, 'filter_post_link' ), 20, 2 );
		add_filter( 'post_link', array( self::class, 'filter_post_link' ), 20, 2 );
		add_filter( 'page_link', array( self::class, 'filter_page_link' ), 20, 2 );
		add_filter( 'term_link', array( self::class, 'filter_term_link' ), 20, 3 );
		add_filter( 'request', array( self::class, 'map_request' ), 5 );
		add_action( 'template_redirect', array( self::class, 'redirect_native_slug' ), 5 );

		add_action( 'updated_post_meta', array( self::class, 'flush_post_cache' ), 10, 3 );
		add_action( 'added_post_meta', array( self::class, 'flush_post_cache' ), 10, 3 );
		add_action( 'deleted_post_meta', array( self::class, 'flush_post_cache' ), 10, 3 );
		add_action( 'updated_term_meta', array( self::class, 'flush_term_cache' ), 10, 3 );
		add_action( 'added_term_meta', array( self::class, 'flush_term_cache' ), 10, 3 );
		add_action( 'deleted_term_meta', array( self::class, 'flush_term_cache' ), 10, 3 );
	}

	/**
	 * Normalize a slug to WordPress' stored (encoded, lowercase) form.
	 *
	 * @param string $slug Raw or decoded slug.
	 */
	public static function normalize( string $slug ): string {
		return sanitize_title( rawurldecode( $slug ) );
	}

	/**
	 * A Hebrew post slug no other item in the same URL space uses ("-2", "-3"... added).
	 *
	 * Products share /product/; posts and pages share the site root. A slug is taken when
	 * another item has it as its Hebrew slug, or as its own slug while it has no Hebrew one
	 * (its Hebrew URL then uses the native slug).
	 *
	 * @param string   $slug Normalized slug ('' passes through).
	 * @param \WP_Post $post The post it is for.
	 */
	public static function unique_post_slug( string $slug, \WP_Post $post ): string {
		if ( '' === $slug ) {
			return '';
		}
		global $wpdb;
		$types = 'product' === $post->post_type ? array( 'product' ) : array( 'post', 'page' );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$taken = static function ( string $candidate ) use ( $wpdb, $post, $types, $in ): bool {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- %s list built above.
			return (bool) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p
					LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
					WHERE p.ID <> %d AND p.post_type IN ({$in}) AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
					AND ( m.meta_value = %s OR ( p.post_name = %s AND ( m.meta_value IS NULL OR m.meta_value = '' ) ) )
					LIMIT 1",
					array_merge( array( self::POST_META, $post->ID ), $types, array( $candidate, $candidate ) )
				)
			);
			// phpcs:enable
		};
		return self::first_free( $slug, $taken );
	}

	/**
	 * A Hebrew term slug no other term of the taxonomy uses (see unique_post_slug()).
	 *
	 * @param string $slug     Normalized slug ('' passes through).
	 * @param int    $term_id  The term it is for.
	 * @param string $taxonomy Taxonomy.
	 */
	public static function unique_term_slug( string $slug, int $term_id, string $taxonomy ): string {
		if ( '' === $slug ) {
			return '';
		}
		global $wpdb;
		$taken = static function ( string $candidate ) use ( $wpdb, $term_id, $taxonomy ): bool {
			return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT t.term_id FROM {$wpdb->terms} t
					JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy = %s
					LEFT JOIN {$wpdb->termmeta} m ON m.term_id = t.term_id AND m.meta_key = %s
					WHERE t.term_id <> %d AND ( m.meta_value = %s OR ( t.slug = %s AND ( m.meta_value IS NULL OR m.meta_value = '' ) ) )
					LIMIT 1",
					$taxonomy,
					self::TERM_META,
					$term_id,
					$candidate,
					$candidate
				)
			);
		};
		return self::first_free( $slug, $taken );
	}

	/**
	 * The slug itself, or with the first free "-N" suffix.
	 *
	 * @param string   $slug  Slug.
	 * @param callable $taken Whether a candidate is taken.
	 */
	private static function first_free( string $slug, callable $taken ): string {
		$candidate = $slug;
		$n         = 2;
		while ( $n < 100 && $taken( $candidate ) ) {
			$candidate = $slug . '-' . $n;
			++$n;
		}
		return $candidate;
	}

	/**
	 * Whether slug translation applies to the current language.
	 */
	private static function active(): bool {
		return Language::is_frontend() && Language::is_he();
	}

	/**
	 * Hebrew slug of a post, or the native slug.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function post_slug( \WP_Post $post ): string {
		$he = get_post_meta( $post->ID, self::POST_META, true );
		return ( is_string( $he ) && '' !== $he ) ? $he : $post->post_name;
	}

	/**
	 * Hebrew slug of a term, or the native slug.
	 *
	 * @param \WP_Term $term Term.
	 */
	public static function term_slug( \WP_Term $term ): string {
		$he = get_term_meta( $term->term_id, self::TERM_META, true );
		return ( is_string( $he ) && '' !== $he ) ? $he : $term->slug;
	}

	/**
	 * Replace the trailing path segments of a URL.
	 *
	 * @param string             $url  URL.
	 * @param array<int, string> $from Native segments (outermost first).
	 * @param array<int, string> $to   Replacement segments, same order.
	 */
	private static function replace_tail( string $url, array $from, array $to ): string {
		if ( $from === $to ) {
			return $url;
		}
		$parts = wp_parse_url( $url );
		$path  = $parts['path'] ?? '';
		$tail  = '/' . implode( '/', $from ) . '/';
		$pos   = strrpos( $path, $tail );
		if ( false === $pos ) {
			$tail = '/' . implode( '/', $from );
			$pos  = strrpos( $path, $tail );
			if ( false === $pos || $pos + strlen( $tail ) !== strlen( $path ) ) {
				return $url;
			}
		}
		$new_tail = '/' . implode( '/', $to ) . ( str_ends_with( $tail, '/' ) ? '/' : '' );
		$new_path = substr( $path, 0, $pos ) . $new_tail . substr( $path, $pos + strlen( $tail ) );
		return str_replace( $path, $new_path, $url );
	}

	/**
	 * Filter: links of posts and custom post types (products).
	 *
	 * @param string   $link Link.
	 * @param \WP_Post $post Post.
	 */
	public static function filter_post_link( $link, $post ): string {
		$link = (string) $link;
		if ( ! self::active() || ! $post instanceof \WP_Post || '' === $post->post_name ) {
			return $link;
		}
		return self::replace_tail( $link, array( $post->post_name ), array( self::post_slug( $post ) ) );
	}

	/**
	 * Filter: page links (hierarchical: every ancestor may have a Hebrew slug).
	 *
	 * @param string $link    Link.
	 * @param int    $post_id Page ID.
	 */
	public static function filter_page_link( $link, $post_id ): string {
		$link = (string) $link;
		$page = get_post( (int) $post_id );
		if ( ! self::active() || ! $page instanceof \WP_Post || '' === $page->post_name ) {
			return $link;
		}
		$chain = array_reverse( array_merge( array( $page->ID ), get_post_ancestors( $page ) ) );
		$from  = array();
		$to    = array();
		foreach ( $chain as $id ) {
			$p = get_post( $id );
			if ( ! $p ) {
				return $link;
			}
			$from[] = $p->post_name;
			$to[]   = self::post_slug( $p );
		}
		return self::replace_tail( $link, $from, $to );
	}

	/**
	 * Filter: term links (hierarchical taxonomies include parent slugs).
	 *
	 * @param string   $link     Link.
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 */
	public static function filter_term_link( $link, $term, $taxonomy ): string {
		$link = (string) $link;
		if ( ! self::active() || ! $term instanceof \WP_Term ) {
			return $link;
		}
		$chain = array( $term );
		if ( is_taxonomy_hierarchical( $taxonomy ) ) {
			foreach ( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) as $ancestor_id ) {
				$ancestor = get_term( $ancestor_id, $taxonomy );
				if ( $ancestor instanceof \WP_Term ) {
					$chain[] = $ancestor;
				}
			}
		}
		$chain = array_reverse( $chain );
		$from  = array_map( static fn( \WP_Term $t ): string => $t->slug, $chain );
		$to    = array_map( array( self::class, 'term_slug' ), $chain );

		// Non-hierarchical rewrite uses only the term's own slug.
		$result = self::replace_tail( $link, $from, $to );
		if ( $result === $link && count( $from ) > 1 ) {
			$result = self::replace_tail( $link, array( end( $from ) ), array( end( $to ) ) );
		}
		return $result;
	}

	/**
	 * Map Hebrew slugs in the parsed request back to native slugs.
	 *
	 * @param array<string, mixed> $vars Query vars.
	 * @return array<string, mixed>
	 */
	public static function map_request( $vars ): array {
		$vars = is_array( $vars ) ? $vars : array();
		// Map by the requested language, so a closed language still resolves (and can redirect).
		if ( ! Language::is_frontend() || 'he' !== Language::requested() ) {
			return $vars;
		}

		$endpoint = self::map_page_endpoint();
		if ( null !== $endpoint ) {
			return $endpoint;
		}

		// Pages (hierarchical path).
		if ( ! empty( $vars['pagename'] ) && is_string( $vars['pagename'] ) ) {
			$vars['pagename'] = self::map_post_path( $vars['pagename'], 'page' );
		}

		// Single posts and custom post types: query var named after the post type, or "name".
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			$qv = $type->query_var;
			if ( $qv && ! empty( $vars[ $qv ] ) && is_string( $vars[ $qv ] ) && ! $type->hierarchical ) {
				$vars[ $qv ] = self::map_post_slug( $vars[ $qv ], $type->name );
				if ( isset( $vars['name'] ) && is_string( $vars['name'] ) ) {
					$vars['name'] = $vars[ $qv ];
				}
			}
		}
		// With /%postname%/ permalinks a Hebrew page slug falls through to the "name" rule,
		// because WordPress verifies page rules against the native page path.
		if ( ! empty( $vars['name'] ) && is_string( $vars['name'] ) && empty( $vars['post_type'] ) ) {
			$slug   = self::normalize( $vars['name'] );
			$native = self::find_native_post( $slug, 'post' );
			if ( null !== $native ) {
				$vars['name'] = $native;
			} else {
				$native = self::find_native_post( $slug, 'page' );
				if ( null !== $native ) {
					unset( $vars['name'] );
					$vars['pagename'] = $native;
				}
			}
		}

		// Taxonomies.
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$qv = $tax->query_var;
			if ( $qv && ! empty( $vars[ $qv ] ) && is_string( $vars[ $qv ] ) ) {
				$vars[ $qv ] = self::map_term_path( $vars[ $qv ], $tax->name );
			}
		}
		return self::shop_as_archive( $vars );
	}

	/**
	 * The shop page's Hebrew address must show the product archive, like /shop/ does.
	 *
	 * In English WooCommerce's own rewrite rule sends /shop/ to the product archive. The
	 * Hebrew slug resolves to the shop *page* instead, which has no product loop.
	 *
	 * @param array<string, mixed> $vars Query vars.
	 * @return array<string, mixed>
	 */
	private static function shop_as_archive( array $vars ): array {
		if ( empty( $vars['pagename'] ) || ! is_string( $vars['pagename'] ) || ! function_exists( 'wc_get_page_id' ) ) {
			return $vars;
		}
		$shop = wc_get_page_id( 'shop' );
		if ( $shop <= 0 || trim( $vars['pagename'], '/' ) !== get_page_uri( $shop ) ) {
			return $vars;
		}
		unset( $vars['pagename'], $vars['name'], $vars['page'] );
		$vars['post_type'] = 'product';
		return $vars;
	}

	/**
	 * Query vars for a Hebrew page path followed by a WooCommerce endpoint.
	 *
	 * WordPress checks page rules against the native page path, so a Hebrew slug
	 * with an endpoint after it (/he/תשלום/order-received/12/, /he/החשבון-שלי/orders/)
	 * matches no rule. Resolve it here: page segments map to native slugs, the
	 * first segment that is an endpoint slug becomes that endpoint's query var.
	 *
	 * @return array<string, string>|null Null when the path is not page + endpoint.
	 */
	private static function map_page_endpoint(): ?array {
		if ( ! function_exists( 'WC' ) || ! isset( WC()->query ) ) {
			return null;
		}
		$endpoints = array_filter( WC()->query->get_query_vars(), 'strlen' );
		$segments  = array_values( array_filter( explode( '/', Language::request_path() ), 'strlen' ) );
		array_shift( $segments ); // Language prefix.

		foreach ( $segments as $index => $segment ) {
			$var = 0 === $index ? false : array_search( $segment, $endpoints, true );
			if ( false === $var ) {
				continue;
			}
			$natives = array();
			foreach ( array_slice( $segments, 0, $index ) as $page_segment ) {
				$slug      = self::normalize( $page_segment );
				$natives[] = self::find_native_post( $slug, 'page' ) ?? $slug;
			}
			$path = implode( '/', $natives );
			if ( ! get_page_by_path( $path ) ) {
				return null;
			}
			return array(
				'pagename'    => $path,
				(string) $var => implode( '/', array_slice( $segments, $index + 1 ) ),
			);
		}
		return null;
	}

	/**
	 * In Hebrew, 301 an English slug to the object's Hebrew slug (one URL per page).
	 *
	 * Only fires when the requested path really contains the English slug, so
	 * endpoints such as /my-account/orders/ are never touched.
	 */
	public static function redirect_native_slug(): void {
		if ( ! self::active() || is_preview() ) {
			return;
		}
		$object = get_queried_object();
		$native = '';
		$he     = '';
		if ( $object instanceof \WP_Post && is_singular() ) {
			$native = $object->post_name;
			$he     = self::post_slug( $object );
			$target = get_permalink( $object );
		} elseif ( $object instanceof \WP_Term ) {
			$native = $object->slug;
			$he     = self::term_slug( $object );
			$target = get_term_link( $object );
		} elseif ( function_exists( 'is_shop' ) && is_shop() && wc_get_page_id( 'shop' ) > 0 ) {
			// The product archive: /he/shop/ -> /he/<Hebrew shop slug>/.
			$shop   = get_post( wc_get_page_id( 'shop' ) );
			$native = $shop instanceof \WP_Post ? $shop->post_name : '';
			$he     = $shop instanceof \WP_Post ? self::post_slug( $shop ) : '';
			$target = $shop instanceof \WP_Post ? get_permalink( $shop ) : '';
		}
		if ( '' === $native || $native === $he || empty( $target ) || ! is_string( $target ) ) {
			return;
		}
		$segments = array_map( array( self::class, 'normalize' ), explode( '/', Language::request_path() ) );
		$index    = array_search( $native, $segments, true );
		if ( false === $index || in_array( $he, $segments, true ) ) {
			return;
		}
		// Keep whatever followed the slug (page/2, feed, endpoints) and the query string.
		$rest = array_slice( $segments, (int) $index + 1 );
		if ( $rest ) {
			$target = user_trailingslashit( trailingslashit( $target ) . implode( '/', $rest ) );
		}
		wp_safe_redirect( Links::with_request_query( $target, true ), 301, 'Shevach' );
		exit;
	}

	/**
	 * Map a hierarchical page path segment by segment.
	 *
	 * @param string $path      Path like "parent/child".
	 * @param string $post_type Post type.
	 */
	private static function map_post_path( string $path, string $post_type ): string {
		$segments = array_filter( explode( '/', $path ), 'strlen' );
		return implode( '/', array_map( static fn( string $seg ): string => self::map_post_slug( $seg, $post_type ), $segments ) );
	}

	/**
	 * Native slug for a Hebrew post slug (or the input when there is no match).
	 *
	 * @param string $slug      Requested slug.
	 * @param string $post_type Post type.
	 */
	private static function map_post_slug( string $slug, string $post_type ): string {
		$slug = self::normalize( $slug );
		return self::find_native_post( $slug, $post_type ) ?? $slug;
	}

	/**
	 * Native slug of the post whose Hebrew slug is $slug, or null.
	 *
	 * @param string $slug      Normalized Hebrew slug.
	 * @param string $post_type Post type.
	 */
	private static function find_native_post( string $slug, string $post_type ): ?string {
		$key = 'p:' . $post_type . ':' . md5( $slug ) . ':' . wp_cache_get_last_changed( self::CACHE_GROUP );
		$hit = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false === $hit ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Single indexed lookup, cached below.
			$hit = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT p.post_name FROM {$wpdb->postmeta} m
					INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
					WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = %s AND p.post_status IN ('publish','private')
					LIMIT 1",
					self::POST_META,
					$slug,
					$post_type
				)
			);
			$hit = is_string( $hit ) ? $hit : '';
			wp_cache_set( $key, $hit, self::CACHE_GROUP, DAY_IN_SECONDS );
		}
		return '' === $hit ? null : (string) $hit;
	}

	/**
	 * Map a term path ("parent/child") segment by segment.
	 *
	 * @param string $path     Term path or slug list.
	 * @param string $taxonomy Taxonomy.
	 */
	private static function map_term_path( string $path, string $taxonomy ): string {
		$sep      = str_contains( $path, ',' ) ? ',' : '/';
		$segments = array_filter( explode( $sep, $path ), 'strlen' );
		return implode( $sep, array_map( static fn( string $seg ): string => self::map_term_slug( $seg, $taxonomy ), $segments ) );
	}

	/**
	 * Native slug for a Hebrew term slug (or the input when there is no match).
	 *
	 * @param string $slug     Requested slug.
	 * @param string $taxonomy Taxonomy.
	 */
	private static function map_term_slug( string $slug, string $taxonomy ): string {
		$slug = self::normalize( $slug );
		$key  = 't:' . $taxonomy . ':' . md5( $slug ) . ':' . wp_cache_get_last_changed( self::CACHE_GROUP );
		$hit  = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false !== $hit ) {
			return '' === $hit ? $slug : (string) $hit;
		}
		$terms  = get_terms(
			array(
				'taxonomy'               => $taxonomy,
				'hide_empty'             => false,
				'number'                 => 1,
				'fields'                 => 'slugs',
				'update_term_meta_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few terms, result cached.
					array(
						'key'   => self::TERM_META,
						'value' => $slug,
					),
				),
			)
		);
		$native = ( is_array( $terms ) && $terms ) ? (string) reset( $terms ) : '';
		wp_cache_set( $key, $native, self::CACHE_GROUP, DAY_IN_SECONDS );
		return '' === $native ? $slug : $native;
	}

	/**
	 * Drop cached lookups when a Hebrew post slug changes.
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	public static function flush_post_cache( $meta_id, $post_id, $meta_key ): void {
		unset( $meta_id, $post_id );
		if ( self::POST_META === $meta_key ) {
			wp_cache_set_last_changed( self::CACHE_GROUP );
		}
	}

	/**
	 * Drop cached lookups when a Hebrew term slug changes.
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $term_id  Term ID.
	 * @param string $meta_key Meta key.
	 */
	public static function flush_term_cache( $meta_id, $term_id, $meta_key ): void {
		unset( $meta_id, $term_id );
		if ( self::TERM_META === $meta_key ) {
			wp_cache_set_last_changed( self::CACHE_GROUP );
		}
	}
}
