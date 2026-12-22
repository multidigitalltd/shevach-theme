<?php
/**
 * Product labels: a custom label per product (English/Hebrew, preset colours with
 * accessible contrast), plus the automatic "-x%" sale and "Sold out" labels.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use Shevach\Core\I18n\Language;
use WC_Product;
use WC_Product_Variable;

defined( 'ABSPATH' ) || exit;

/**
 * Product labels.
 */
final class Labels {

	public const META_EN    = '_shevach_label_en';
	public const META_HE    = '_shevach_label_he';
	public const META_COLOR = '_shevach_label_color';

	private const NONCE = 'shevach_label_nonce';

	/**
	 * Hook in.
	 */
	public static function register(): void {
		if ( is_admin() ) {
			add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'fields' ) );
			add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save' ) );
		}
	}

	/**
	 * Preset colours (each passes 4.5:1 with white text). Key => admin name.
	 *
	 * @return array<string, string>
	 */
	public static function colors(): array {
		return array(
			'green'  => __( 'Green', 'shevach-core' ),
			'orange' => __( 'Orange', 'shevach-core' ),
			'dark'   => __( 'Dark', 'shevach-core' ),
		);
	}

	/**
	 * Fields in Product data > General.
	 */
	public static function fields(): void {
		global $post;
		echo '<div class="options_group">';
		wp_nonce_field( self::NONCE . $post->ID, self::NONCE );
		woocommerce_wp_text_input(
			array(
				'id'                => self::META_EN,
				'label'             => __( 'Product label (English)', 'shevach-core' ),
				'description'       => __( 'Short text shown on the product image, e.g. "New". Leave empty for none.', 'shevach-core' ),
				'desc_tip'          => true,
				'custom_attributes' => array( 'maxlength' => 24 ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => self::META_HE,
				'label'             => __( 'Product label (Hebrew)', 'shevach-core' ),
				'description'       => __( 'Shown on the Hebrew site. Falls back to the English label.', 'shevach-core' ),
				'desc_tip'          => true,
				'custom_attributes' => array(
					'maxlength' => 24,
					'dir'       => 'rtl',
				),
			)
		);
		woocommerce_wp_select(
			array(
				'id'      => self::META_COLOR,
				'label'   => __( 'Label colour', 'shevach-core' ),
				'options' => self::colors(),
			)
		);
		echo '</div>';
	}

	/**
	 * Save the fields.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save( $product ): void {
		if ( ! $product instanceof WC_Product || ! isset( $_POST[ self::NONCE ] ) ) {
			return;
		}
		$id    = $product->get_id();
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE . $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		foreach ( array( self::META_EN, self::META_HE ) as $key ) {
			$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			$value = mb_substr( $value, 0, 24 );
			if ( '' === $value ) {
				$product->delete_meta_data( $key );
			} else {
				$product->update_meta_data( $key, $value );
			}
		}
		$color = isset( $_POST[ self::META_COLOR ] ) ? sanitize_key( wp_unslash( $_POST[ self::META_COLOR ] ) ) : '';
		$product->update_meta_data( self::META_COLOR, isset( self::colors()[ $color ] ) ? $color : 'green' );
	}

	/**
	 * Labels for a product, in display order.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int, array{type: string, text: string, color: string}>
	 */
	public static function for_product( WC_Product $product ): array {
		$labels = array();

		$custom = (string) $product->get_meta( Language::is_he() ? self::META_HE : self::META_EN );
		if ( '' === $custom && Language::is_he() ) {
			$custom = (string) $product->get_meta( self::META_EN );
		}
		if ( '' !== $custom ) {
			$color    = (string) $product->get_meta( self::META_COLOR );
			$labels[] = array(
				'type'  => 'custom',
				'text'  => $custom,
				'color' => isset( self::colors()[ $color ] ) ? $color : 'green',
			);
		}

		if ( ! $product->is_in_stock() ) {
			$labels[] = array(
				'type'  => 'soldout',
				'text'  => __( 'Sold out', 'shevach-core' ),
				'color' => 'dark',
			);
		} elseif ( $product->is_on_sale() || self::in_promotions( $product ) ) {
			$percent  = $product->is_on_sale() ? self::discount( $product ) : 0;
			$labels[] = array(
				'type'  => 'sale',
				/* translators: %d: discount percentage */
				'text'  => $percent ? sprintf( __( '-%d%%', 'shevach-core' ), $percent ) : __( 'Sale', 'shevach-core' ),
				'color' => 'orange',
			);
		}

		/**
		 * Filter a product's labels.
		 *
		 * @param array      $labels  Labels.
		 * @param WC_Product $product Product.
		 */
		return (array) apply_filters( 'shevach_product_labels', $labels, $product );
	}

	/**
	 * Whether the product is in the promotions category (the theme's setting, "sale" unless
	 * changed): a deal with no sale price, shown on the promotions page, says "Sale" too.
	 *
	 * @param WC_Product $product Product.
	 */
	private static function in_promotions( WC_Product $product ): bool {
		$slug = sanitize_title( (string) get_theme_mod( 'shevach_promotions_category', 'sale' ) );
		$id   = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return '' !== $slug && has_term( $slug, 'product_cat', $id );
	}

	/**
	 * Largest discount in whole percent (0 when unknown).
	 *
	 * @param WC_Product $product Product.
	 */
	private static function discount( WC_Product $product ): int {
		$pairs = array();
		if ( $product instanceof WC_Product_Variable ) {
			// Cached by WooCommerce (transient), no extra queries per variation.
			$prices = $product->get_variation_prices();
			foreach ( $prices['regular_price'] as $variation_id => $regular ) {
				$pairs[] = array( (float) $regular, (float) ( $prices['sale_price'][ $variation_id ] ?? $regular ) );
			}
		} else {
			$pairs[] = array( (float) $product->get_regular_price(), (float) $product->get_sale_price() );
		}
		$best = 0;
		foreach ( $pairs as list( $regular, $sale ) ) {
			if ( $regular > 0 && $sale > 0 && $sale < $regular ) {
				$best = max( $best, (int) round( ( $regular - $sale ) / $regular * 100 ) );
			}
		}
		return $best;
	}
}
