<?php
/**
 * Product search: Hebrew titles are searchable, plus a small suggestions endpoint
 * for the header's live search.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Search;

use Shevach\Core\I18n\Content;
use Shevach\Core\Settings;
use Shevach\Core\I18n\Language;
use WP_Query;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Product search.
 */
final class Search {

	/**
	 * Max suggestions returned.
	 */
	private const LIMIT = 8;

	/** Search words used (the rest are ignored). */
	private const MAX_WORDS = 4;

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_filter( 'posts_search', array( self::class, 'filter_search_sql' ), 20, 2 );
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Suggestions endpoint URL for the current language (used by the theme).
	 */
	public static function endpoint(): string {
		$url = rest_url( 'shevach/v1/search' );
		return Language::is_he() ? add_query_arg( 'lang', 'he', $url ) : $url;
	}

	/**
	 * Make product searches match the Hebrew title too (both languages, so a visitor
	 * typing Hebrew on the English site still finds the product).
	 *
	 * Rebuilds WordPress's search clause: every term must match the title, excerpt,
	 * content or the Hebrew title meta.
	 *
	 * @param string   $search Search SQL.
	 * @param WP_Query $query  Query.
	 */
	public static function filter_search_sql( $search, $query ): string {
		$search = (string) $search;
		if ( '' === $search || ! $query instanceof WP_Query || ! $query->is_search() ) {
			return $search;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $search;
		}
		$types = (array) $query->get( 'post_type' );
		if ( array( 'product' ) !== array_values( array_filter( $types ) ) ) {
			return $search;
		}
		$terms = array_filter( array_map( 'strval', (array) $query->get( 'search_terms' ) ), 'strlen' );
		if ( ! $terms ) {
			return $search;
		}
		// Each word costs four LIKE scans: product names are short, four words are plenty.
		$terms = array_slice( array_values( $terms ), 0, self::MAX_WORDS );

		global $wpdb;
		$clauses = array();
		foreach ( $terms as $term ) {
			$like      = '%' . $wpdb->esc_like( $term ) . '%';
			$clauses[] = $wpdb->prepare(
				"({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR {$wpdb->posts}.ID IN (SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s))",
				$like,
				$like,
				$like,
				Content::META_TITLE,
				$like
			);
		}
		$sql = ' AND (' . implode( ' AND ', $clauses ) . ')';
		if ( ! is_user_logged_in() ) {
			$sql .= " AND ({$wpdb->posts}.post_password = '')";
		}
		return $sql;
	}

	/**
	 * Order matches by how well the title fits: whole word at the start, whole word,
	 * start of a word, anywhere. Ties keep the catalogue order.
	 *
	 * @param int[]  $ids Product IDs.
	 * @param string $q   Search text.
	 * @return int[]
	 */
	private static function rank( array $ids, string $q ): array {
		$needle = preg_quote( mb_strtolower( $q ), '/' );
		$scores = array();
		foreach ( $ids as $index => $id ) {
			$title = mb_strtolower( wp_strip_all_tags( get_the_title( $id ) ) );
			$he    = mb_strtolower( (string) get_post_meta( $id, Content::META_TITLE, true ) );
			$best  = 0;
			foreach ( array( $title, $he ) as $text ) {
				if ( '' === $text ) {
					continue;
				}
				if ( preg_match( '/^' . $needle . '(?![\p{L}\p{N}])/u', $text ) ) {
					$best = max( $best, 4 );
				} elseif ( preg_match( '/(?<![\p{L}\p{N}])' . $needle . '(?![\p{L}\p{N}])/u', $text ) ) {
					$best = max( $best, 3 );
				} elseif ( preg_match( '/(?<![\p{L}\p{N}])' . $needle . '/u', $text ) ) {
					$best = max( $best, 2 );
				} elseif ( str_contains( $text, mb_strtolower( $q ) ) ) {
					$best = max( $best, 1 );
				}
			}
			$scores[ $id ] = array( -$best, $index );
		}
		uasort(
			$scores,
			static function ( $a, $b ) {
				return $a <=> $b;
			}
		);
		return array_keys( $scores );
	}

	/**
	 * Plain price text ("4 ₪ – 19.90 ₪"), without the screen-reader duplicate.
	 *
	 * @param \WC_Product $product Product.
	 */
	private static function price_text( $product ): string {
		$html = preg_replace( '#<span class="screen-reader-text">.*?</span>#s', '', (string) $product->get_price_html() );
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Whether a product may appear in search results.
	 *
	 * WC_Product::is_visible() picks catalogue or search visibility from the global
	 * is_search(), which is false in a REST request, so "Search results only" products
	 * would be dropped. Same rules, with search visibility applied explicitly.
	 *
	 * @param \WC_Product $product Product.
	 */
	private static function visible_in_search( $product ): bool {
		$visible = in_array( $product->get_catalog_visibility(), array( 'visible', 'search' ), true )
			&& $product->is_viewable()
			&& ! ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! $product->is_in_stock() );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as in is_visible().
		return (bool) apply_filters( 'woocommerce_product_is_visible', $visible, $product->get_id() );
	}

	/**
	 * REST route: GET /shevach/v1/search?q=&lang=
	 */
	public static function register_routes(): void {
		register_rest_route(
			'shevach/v1',
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'rest_search' ),
				// Public catalogue data, the same as the search results page.
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'    => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ) {
							$length = mb_strlen( trim( (string) $value ) );
							return $length >= 2 && $length <= 64;
						},
					),
					'lang' => array(
						'type' => 'string',
						'enum' => array( 'en', 'he' ),
					),
				),
			)
		);
	}

	/**
	 * Search callback.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function rest_search( WP_REST_Request $request ): WP_REST_Response {
		$q     = trim( (string) $request->get_param( 'q' ) );
		$lang  = Language::current();
		$key   = md5( $lang . '|' . mb_strtolower( $q ) . '|' . get_option( 'shevach_products_version', '1' ) );
		$items = wp_cache_get( $key, 'shevach_search' );

		if ( ! is_array( $items ) ) {
			$query = new WP_Query(
				array(
					's'                      => $q,
					'post_type'              => 'product',
					'post_status'            => 'publish',
					// Public, shared-cache endpoint: never list protected products, even for a logged-in request.
					'has_password'           => false,
					'posts_per_page'         => self::LIMIT * 3,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'update_post_term_cache' => false,
					'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- excludes hidden products, as WooCommerce search does.
						array(
							'taxonomy' => 'product_visibility',
							'field'    => 'name',
							'terms'    => array( 'exclude-from-search' ),
							'operator' => 'NOT IN',
						),
					),
				)
			);
			$items = array();
			foreach ( self::rank( array_map( 'intval', $query->posts ), $q ) as $id ) {
				if ( count( $items ) >= self::LIMIT ) {
					break;
				}
				$product = wc_get_product( $id );
				if ( ! $product || ! self::visible_in_search( $product ) ) {
					continue;
				}
				$image   = wp_get_attachment_image_src( (int) $product->get_image_id(), 'woocommerce_gallery_thumbnail' );
				$items[] = array(
					'name'  => wp_strip_all_tags( $product->get_name() ),
					'url'   => esc_url_raw( $product->get_permalink() ),
					'price' => self::price_text( $product ),
					'image' => $image ? esc_url_raw( $image[0] ) : '',
				);
			}
			wp_cache_set( $key, $items, 'shevach_search', 5 * MINUTE_IN_SECONDS );
		}

		$response = new WP_REST_Response(
			array(
				'items' => $items,
				'all'   => esc_url_raw(
					add_query_arg(
						array(
							's'         => rawurlencode( $q ),
							'post_type' => 'product',
						),
						home_url( '/' )
					)
				),
			)
		);
		// Shared caches may keep it, unless it is a preview of a language not yet public
		// (a shop manager previewing Hebrew): that must never reach other visitors.
		$public = Language::is_default( $lang ) || Settings::he_public();
		$response->header( 'Cache-Control', $public ? 'public, max-age=300' : 'private, no-store' );
		return $response;
	}
}
