<?php
/**
 * The theme's own product extras as WordPress abilities (the Abilities API, WordPress 6.9+), for
 * the store's WhatsApp management bot, as Store\Order_Abilities does for orders:
 *
 *  · shevach/get-product-extras     read only    {product_id}
 *  · shevach/set-product-label                   {product_id, text_en, text_he, color}
 *  · shevach/set-product-kashrut                 {product_id, edah_hachareidis, shearit_israel, ou}
 *  · shevach/add-to-promotions  ↔  shevach/remove-from-promotions   {product_id}
 *
 * Prices, stock and the rest of a product stay with WooCommerce's own tools. Every ability runs
 * as the WordPress user the client acts as, and only if that user may manage WooCommerce.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use WC_Product;
use WP_Error;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Product_Abilities.
 */
final class Product_Abilities {

	public const CATEGORY = 'shevach-products';

	/**
	 * Hook in (only where the Abilities API exists).
	 */
	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'abilities' ) );
	}

	/**
	 * The category.
	 */
	public static function category(): void {
		if ( function_exists( 'wp_register_ability_category' ) ) {
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => 'Products (Shevach)',
					'description' => 'What the store adds to a product: its own label, its kashrut certifications, and whether it is on the promotions page.',
				)
			);
		}
	}

	/**
	 * Kashrut meta key => the input property (_edah-hachareidis => edah_hachareidis).
	 *
	 * @return array<string, string>
	 */
	private static function kashrut_fields(): array {
		$fields = array();
		foreach ( array_keys( Kashrut::certifications() ) as $key ) {
			$fields[ (string) $key ] = str_replace( '-', '_', ltrim( (string) $key, '_' ) );
		}
		return $fields;
	}

	/**
	 * The abilities.
	 */
	public static function abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$product_id = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'The product (its ID, as shevach/find-products gives it).',
		);
		$only_id    = array(
			'type'                 => 'object',
			'properties'           => array( 'product_id' => $product_id ),
			'required'             => array( 'product_id' ),
			'additionalProperties' => false,
		);
		$write      = array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => true,
		);

		self::ability(
			'get-product-extras',
			'Read a product\'s label, kashrut and promotion',
			'The product\'s own label (English, Hebrew, colour), its kashrut certifications, and whether it is on the promotions page (a sale price or the promotions category).',
			$only_id,
			'get',
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		$text = static fn( string $description ): array => array(
			'type'        => 'string',
			'maxLength'   => 24,
			'description' => $description,
		);
		self::ability(
			'set-product-label',
			'Set a product\'s label',
			'The short label on the product\'s picture (up to 24 characters), in English and Hebrew, and its colour. Only the parts given change. Both texts empty: no label.',
			array(
				'type'                 => 'object',
				'properties'           => array(
					'product_id' => $product_id,
					'text_en'    => $text( 'In English. Empty: none.' ),
					'text_he'    => $text( 'In Hebrew. Empty: the English one on the Hebrew site.' ),
					'color'      => array(
						'type' => 'string',
						'enum' => array_keys( Labels::colors() ),
					),
				),
				'required'             => array( 'product_id' ),
				'minProperties'        => 2,
				'additionalProperties' => false,
			),
			'label',
			$write
		);

		$properties = array( 'product_id' => $product_id );
		foreach ( self::kashrut_fields() as $key => $field ) {
			$properties[ $field ] = array(
				'type'        => 'boolean',
				'description' => (string) ( Kashrut::certifications()[ $key ]['en'] ?? $field ),
			);
		}
		self::ability(
			'set-product-kashrut',
			'Set a product\'s kashrut',
			'Which kashrut certifications the product has (their logos show on its page and card). Only the ones given change.',
			array(
				'type'                 => 'object',
				'properties'           => $properties,
				'required'             => array( 'product_id' ),
				'minProperties'        => 2,
				'additionalProperties' => false,
			),
			'kashrut',
			$write
		);

		self::ability(
			'add-to-promotions',
			'Put a product on the promotions page',
			'Adds the product to the promotions category, so it shows on the promotions page with a "Sale" label, sale price or not. Undo: shevach/remove-from-promotions.',
			$only_id,
			'promote',
			$write
		);
		self::ability(
			'remove-from-promotions',
			'Take a product off the promotions page',
			'Takes the product out of the promotions category. A product with a sale price stays on the page until the sale price is removed (in WooCommerce).',
			$only_id,
			'unpromote',
			$write
		);
	}

	/**
	 * Register one ability.
	 *
	 * @param string               $name        Name after "shevach/".
	 * @param string               $label       Label.
	 * @param string               $description Description.
	 * @param array<string, mixed> $input       Input schema.
	 * @param string               $method      Method of this class that runs it.
	 * @param array<string, bool>  $annotations Annotations.
	 */
	private static function ability( string $name, string $label, string $description, array $input, string $method, array $annotations ): void {
		wp_register_ability(
			'shevach/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( self::class, $method ),
				'permission_callback' => array( Delivery_Abilities::class, 'can' ),
				'meta'                => array( 'annotations' => $annotations ),
			)
		);
	}

	/**
	 * The product asked for (a variation: its parent, where the extras live).
	 *
	 * @param mixed $input Input.
	 * @return WC_Product|WP_Error
	 */
	private static function product( $input ) {
		$product = wc_get_product( (int) ( is_array( $input ) ? ( $input['product_id'] ?? 0 ) : 0 ) );
		if ( $product instanceof WC_Product && $product->get_parent_id() ) {
			$product = wc_get_product( $product->get_parent_id() );
		}
		if ( ! $product instanceof WC_Product || 'trash' === $product->get_status() ) {
			return new WP_Error( 'shevach_no_product', 'No such product.' );
		}
		return $product;
	}

	/**
	 * The promotions category, or null when the store has none.
	 */
	private static function promotions_term(): ?WP_Term {
		$slug = sanitize_title( (string) get_theme_mod( 'shevach_promotions_category', 'sale' ) );
		$term = '' !== $slug ? get_term_by( 'slug', $slug, 'product_cat' ) : false;
		return $term instanceof WP_Term ? $term : null;
	}

	/**
	 * What every ability returns: the product's extras as they are now.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	private static function extras( WC_Product $product ): array {
		$kashrut = array();
		foreach ( self::kashrut_fields() as $key => $field ) {
			$kashrut[ $field ] = Kashrut::is_on( $product->get_meta( $key ) );
		}
		$term    = self::promotions_term();
		$in_term = $term && has_term( $term->term_id, 'product_cat', $product->get_id() );
		$on_sale = $product->is_on_sale();
		$text_en = (string) $product->get_meta( Labels::META_EN );
		$text_he = (string) $product->get_meta( Labels::META_HE );
		$color   = (string) $product->get_meta( Labels::META_COLOR );
		$page    = function_exists( 'shevach_theme_promotions_page' ) ? (int) shevach_theme_promotions_page() : 0;
		return array(
			'product_id' => $product->get_id(),
			'name'       => wp_strip_all_tags( $product->get_name() ),
			'label'      => array(
				'text_en' => $text_en,
				'text_he' => $text_he,
				'color'   => isset( Labels::colors()[ $color ] ) ? $color : 'green',
			),
			'kashrut'    => $kashrut,
			'promotions' => array(
				'in_category'  => $in_term,
				'sale_price'   => $on_sale,
				'on_the_page'  => ( $in_term || $on_sale ) && $product->is_in_stock(),
				'page_url'     => $page ? (string) get_permalink( $page ) : '',
				'out_of_stock' => ! $product->is_in_stock(),
			),
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Abilities.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Read a product's extras.
	 *
	 * @param mixed $input {product_id}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get( $input = null ) {
		$product = self::product( $input );
		return $product instanceof WP_Error ? $product : self::extras( $product );
	}

	/**
	 * Set the label.
	 *
	 * @param mixed $input {product_id, text_en, text_he, color}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function label( $input = null ) {
		$product = self::product( $input );
		if ( $product instanceof WP_Error ) {
			return $product;
		}
		$input = (array) $input;
		foreach ( array(
			'text_en' => Labels::META_EN,
			'text_he' => Labels::META_HE,
		) as $field => $key ) {
			if ( ! array_key_exists( $field, $input ) ) {
				continue;
			}
			$value = mb_substr( sanitize_text_field( (string) $input[ $field ] ), 0, 24 );
			if ( '' === $value ) {
				$product->delete_meta_data( $key );
			} else {
				$product->update_meta_data( $key, $value );
			}
		}
		if ( isset( $input['color'] ) && isset( Labels::colors()[ (string) $input['color'] ] ) ) {
			$product->update_meta_data( Labels::META_COLOR, (string) $input['color'] );
		}
		$product->save();
		return self::extras( $product );
	}

	/**
	 * Set the kashrut certifications.
	 *
	 * @param mixed $input {product_id, edah_hachareidis, shearit_israel, ou}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function kashrut( $input = null ) {
		$product = self::product( $input );
		if ( $product instanceof WP_Error ) {
			return $product;
		}
		$input = (array) $input;
		foreach ( self::kashrut_fields() as $key => $field ) {
			if ( array_key_exists( $field, $input ) ) {
				// JetEngine's switcher values, so JetEngine (while active) reads them too.
				$product->update_meta_data( $key, rest_sanitize_boolean( $input[ $field ] ) ? 'true' : 'false' );
			}
		}
		$product->save();
		return self::extras( $product );
	}

	/**
	 * Put a product in the promotions category.
	 *
	 * @param mixed $input {product_id}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function promote( $input = null ) {
		return self::promotions( $input, true );
	}

	/**
	 * Take a product out of the promotions category.
	 *
	 * @param mixed $input {product_id}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function unpromote( $input = null ) {
		return self::promotions( $input, false );
	}

	/**
	 * Add or remove the promotions category.
	 *
	 * @param mixed $input {product_id}.
	 * @param bool  $add   Add (true) or remove.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function promotions( $input, bool $add ) {
		$product = self::product( $input );
		if ( $product instanceof WP_Error ) {
			return $product;
		}
		$term = self::promotions_term();
		if ( ! $term ) {
			return new WP_Error( 'shevach_no_promotions_category', 'The store has no promotions category.' );
		}
		$ids = array_map( 'intval', $product->get_category_ids() );
		$ids = $add ? array_merge( $ids, array( (int) $term->term_id ) ) : array_diff( $ids, array( (int) $term->term_id ) );
		if ( ! $ids ) {
			// WooCommerce puts a product with no category in "Uncategorized"; keep that explicit.
			$ids = array( (int) get_option( 'default_product_cat', 0 ) );
		}
		$product->set_category_ids( array_values( array_unique( array_filter( $ids ) ) ) );
		$product->save();
		return self::extras( $product );
	}
}
