<?php
/**
 * Translated content for posts, products and terms.
 *
 * One post (or term) holds both languages. English is the native WordPress field;
 * Hebrew is stored in meta and swapped in on the Hebrew front end. When a Hebrew
 * value is empty, the English value is shown.
 *
 * Nothing is written to the object cache, so the swap is safe with Redis / Object Cache Pro.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Field storage and front-end filters.
 */
final class Content {

	public const META_TITLE     = '_shevach_he_title';
	public const META_EXCERPT   = '_shevach_he_excerpt';
	public const META_CONTENT   = '_shevach_he_content';
	public const META_SEO_TITLE = '_shevach_he_seo_title';
	public const META_SEO_DESC  = '_shevach_he_seo_desc';

	public const TERM_NAME = '_shevach_he_name';
	public const TERM_DESC = '_shevach_he_description';

	/**
	 * Post types with translatable content.
	 *
	 * @return array<int, string>
	 */
	public static function post_types(): array {
		/**
		 * Post types that carry Hebrew fields.
		 *
		 * @param array<int, string> $types Post type names.
		 */
		return (array) apply_filters( 'shevach_translatable_post_types', array( 'post', 'page', 'product' ) );
	}

	/**
	 * Taxonomies with translatable names.
	 *
	 * @return array<int, string>
	 */
	public static function taxonomies(): array {
		/**
		 * Taxonomies that carry Hebrew fields.
		 *
		 * @param array<int, string> $taxonomies Taxonomy names.
		 */
		$taxonomies = array( 'product_cat', 'product_tag', 'product_brand', 'category', 'post_tag' );
		if ( function_exists( 'wc_get_attribute_taxonomy_names' ) ) {
			// Product attribute values (e.g. pa_sizes: "Kg" / "ק\"ג").
			$taxonomies = array_merge( $taxonomies, wc_get_attribute_taxonomy_names() );
		}
		return (array) apply_filters( 'shevach_translatable_taxonomies', $taxonomies );
	}

	/**
	 * Hook the front-end filters (only needed in a non-default language).
	 */
	public static function register(): void {
		add_action( 'wp', array( self::class, 'maybe_hook' ), 0 );
		add_action( 'rest_api_init', array( self::class, 'maybe_hook' ), 0 );
		add_action( 'wc_ajax_get_refreshed_fragments', array( self::class, 'maybe_hook' ), 0 );
		add_action( 'init', array( self::class, 'maybe_hook_ajax' ), 0 );
	}

	/**
	 * Hook the filters for AJAX requests.
	 */
	public static function maybe_hook_ajax(): void {
		if ( wp_doing_ajax() ) {
			self::maybe_hook();
		}
	}

	/**
	 * Add the swap filters once, if the request is in Hebrew.
	 */
	public static function maybe_hook(): void {
		static $hooked = false;
		if ( $hooked || ! Language::is_frontend() || ! Language::is_he() ) {
			return;
		}
		$hooked = true;

		add_filter( 'the_title', array( self::class, 'filter_title' ), 1, 2 );
		add_filter( 'single_post_title', array( self::class, 'filter_single_post_title' ), 1, 2 );
		add_filter( 'get_the_excerpt', array( self::class, 'filter_excerpt' ), 1, 2 );
		add_filter( 'the_content', array( self::class, 'filter_content' ), 1 );

		add_filter( 'woocommerce_product_get_name', array( self::class, 'filter_product_name' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_name', array( self::class, 'filter_variation_name' ), 10, 2 );
		add_filter( 'woocommerce_product_get_short_description', array( self::class, 'filter_product_short' ), 10, 2 );
		add_filter( 'woocommerce_product_get_description', array( self::class, 'filter_product_description' ), 10, 2 );

		add_filter( 'get_term', array( self::class, 'filter_term' ), 10, 2 );
		add_filter( 'get_terms', array( self::class, 'filter_terms' ), 10 );
		add_filter( 'term_description', array( self::class, 'filter_term_description' ), 1, 2 );
	}

	/**
	 * Hebrew value of a post field, or null when not translated.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 */
	public static function post_value( int $post_id, string $key ): ?string {
		if ( $post_id <= 0 ) {
			return null;
		}
		$value = get_post_meta( $post_id, $key, true );
		return ( is_string( $value ) && '' !== trim( $value ) ) ? $value : null;
	}

	/**
	 * Hebrew value of a term field, or null when not translated.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $key     Meta key.
	 */
	public static function term_value( int $term_id, string $key ): ?string {
		if ( $term_id <= 0 ) {
			return null;
		}
		$value = get_term_meta( $term_id, $key, true );
		return ( is_string( $value ) && '' !== trim( $value ) ) ? $value : null;
	}

	/**
	 * Whether a post ID belongs to a translatable type.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function is_translatable_post( int $post_id ): bool {
		$type = get_post_type( $post_id );
		return $type && in_array( $type, self::post_types(), true );
	}

	/**
	 * Filter: post title.
	 *
	 * @param string $title   Title.
	 * @param int    $post_id Post ID.
	 */
	public static function filter_title( $title, $post_id = 0 ): string {
		$post_id = (int) $post_id;
		if ( ! $post_id || ! self::is_translatable_post( $post_id ) ) {
			return (string) $title;
		}
		return self::post_value( $post_id, self::META_TITLE ) ?? (string) $title;
	}

	/**
	 * Filter: single post title (document title).
	 *
	 * @param string   $title Title.
	 * @param \WP_Post $post  Post.
	 */
	public static function filter_single_post_title( $title, $post = null ): string {
		$id = $post instanceof \WP_Post ? $post->ID : 0;
		return self::filter_title( $title, $id );
	}

	/**
	 * Filter: excerpt.
	 *
	 * @param string   $excerpt Excerpt.
	 * @param \WP_Post $post    Post.
	 */
	public static function filter_excerpt( $excerpt, $post = null ): string {
		$id = $post instanceof \WP_Post ? $post->ID : 0;
		if ( ! $id || ! self::is_translatable_post( $id ) || post_password_required( $id ) ) {
			return (string) $excerpt;
		}
		return self::post_value( $id, self::META_EXCERPT ) ?? (string) $excerpt;
	}

	/**
	 * Filter: content of the post in the loop.
	 *
	 * @param string $content Content.
	 */
	public static function filter_content( $content ): string {
		$id = (int) get_the_ID();
		if ( ! $id || ! in_the_loop() || ! self::is_translatable_post( $id ) || post_password_required( $id ) ) {
			return (string) $content; // Keeps the password form for protected posts.
		}
		return self::post_value( $id, self::META_CONTENT ) ?? (string) $content;
	}

	/**
	 * Filter: WooCommerce product name.
	 *
	 * @param string      $name    Name.
	 * @param \WC_Product $product Product.
	 */
	public static function filter_product_name( $name, $product ): string {
		return self::post_value( (int) $product->get_id(), self::META_TITLE ) ?? (string) $name;
	}

	/**
	 * Filter: variation name ("Parent - Attribute"). Rebuilt from the translated parent name.
	 *
	 * @param string                $name      Name.
	 * @param \WC_Product_Variation $variation Variation.
	 */
	public static function filter_variation_name( $name, $variation ): string {
		$parent_title = self::post_value( (int) $variation->get_parent_id(), self::META_TITLE );
		if ( null === $parent_title ) {
			return (string) $name;
		}
		$parent = get_post( $variation->get_parent_id() );
		if ( $parent && str_starts_with( (string) $name, $parent->post_title ) ) {
			return $parent_title . substr( (string) $name, strlen( $parent->post_title ) );
		}
		return (string) $name;
	}

	/**
	 * Filter: product short description.
	 *
	 * @param string      $value   Short description.
	 * @param \WC_Product $product Product.
	 */
	public static function filter_product_short( $value, $product ): string {
		$id = (int) $product->get_id();
		if ( post_password_required( $id ) ) {
			return (string) $value;
		}
		return self::post_value( $id, self::META_EXCERPT ) ?? (string) $value;
	}

	/**
	 * Filter: product description.
	 *
	 * @param string      $value   Description.
	 * @param \WC_Product $product Product.
	 */
	public static function filter_product_description( $value, $product ): string {
		$id = (int) $product->get_id();
		if ( post_password_required( $id ) ) {
			return (string) $value;
		}
		return self::post_value( $id, self::META_CONTENT ) ?? (string) $value;
	}

	/**
	 * Translate a term object in place (the object is a fresh copy, never the cached one).
	 *
	 * @param mixed $term Term.
	 * @return mixed
	 */
	private static function translate_term( $term ) {
		if ( ! $term instanceof \WP_Term || ! in_array( $term->taxonomy, self::taxonomies(), true ) ) {
			return $term;
		}
		$name = self::term_value( $term->term_id, self::TERM_NAME );
		if ( null !== $name ) {
			$term->name = $name;
		}
		$desc = self::term_value( $term->term_id, self::TERM_DESC );
		if ( null !== $desc ) {
			$term->description = $desc;
		}
		return $term;
	}

	/**
	 * Filter: single term.
	 *
	 * @param mixed  $term     Term.
	 * @param string $taxonomy Taxonomy.
	 * @return mixed
	 */
	public static function filter_term( $term, $taxonomy = '' ) {
		unset( $taxonomy );
		return self::translate_term( $term );
	}

	/**
	 * Filter: term lists.
	 *
	 * @param mixed $terms Terms.
	 * @return mixed
	 */
	public static function filter_terms( $terms ) {
		if ( ! is_array( $terms ) ) {
			return $terms;
		}
		return array_map( array( self::class, 'translate_term' ), $terms );
	}

	/**
	 * Filter: term description.
	 *
	 * @param string $value   Description.
	 * @param int    $term_id Term ID.
	 */
	public static function filter_term_description( $value, $term_id = 0 ): string {
		return self::term_value( (int) $term_id, self::TERM_DESC ) ?? (string) $value;
	}
}
