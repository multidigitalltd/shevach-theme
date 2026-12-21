<?php
/**
 * Hebrew titles for shipping methods ("Delivery" / "משלוח").
 *
 * Each method in WooCommerce > Settings > Shipping gets a "Title (Hebrew)" field. On Hebrew
 * pages the cart, the checkout and the delivery page show it; the order keeps the title the
 * customer saw. Empty = the method's own title.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping method title translation.
 */
final class Shipping {

	public const FIELD = 'shevach_title_he';

	/**
	 * Method ID and Hebrew title ('' = none) by method instance ID, for this request.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private static array $he_titles = array();

	/**
	 * Hook the settings field and the label filter.
	 */
	public static function register(): void {
		/**
		 * Shipping method IDs that get a Hebrew title field.
		 *
		 * @param array<int, string> $ids Method IDs.
		 */
		$ids = (array) apply_filters( 'shevach_core_shipping_methods_he', array( 'flat_rate', 'free_shipping', 'local_pickup' ) );
		foreach ( $ids as $id ) {
			add_filter( 'woocommerce_shipping_instance_form_fields_' . sanitize_key( (string) $id ), array( self::class, 'add_field' ) );
		}
		add_filter( 'woocommerce_shipping_rate_label', array( self::class, 'filter_rate_label' ), 10, 2 );
	}

	/**
	 * Add "Title (Hebrew)" after the method's title field.
	 *
	 * @param array<string, array<string, mixed>> $fields Instance form fields.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_field( array $fields ): array {
		$field = array(
			self::FIELD => array(
				'title'       => __( 'Title (Hebrew)', 'shevach-core' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Shown on the Hebrew site. Empty = the title above.', 'shevach-core' ),
				'desc_tip'    => true,
			),
		);
		$at    = array_search( 'title', array_keys( $fields ), true );
		if ( false === $at ) {
			return $fields + $field;
		}
		return array_slice( $fields, 0, $at + 1, true ) + $field + array_slice( $fields, $at + 1, null, true );
	}

	/**
	 * The title of a method for the current language.
	 *
	 * @param \WC_Shipping_Method $method Method instance.
	 */
	public static function title( \WC_Shipping_Method $method ): string {
		$title = (string) $method->get_title();
		if ( Language::is_he() ) {
			$he = trim( (string) $method->get_option( self::FIELD, '' ) );
			if ( '' !== $he ) {
				return $he;
			}
		}
		return $title;
	}

	/**
	 * Hebrew label for a shipping rate in the cart and checkout.
	 *
	 * @param string            $label Rate label.
	 * @param \WC_Shipping_Rate $rate  Rate.
	 */
	public static function filter_rate_label( $label, $rate ) {
		if ( ! Language::is_he() || ! $rate instanceof \WC_Shipping_Rate || ! $rate->get_instance_id() ) {
			return $label;
		}
		$id = (int) $rate->get_instance_id();
		if ( ! isset( self::$he_titles[ $id ] ) ) {
			$method                 = \WC_Shipping_Zones::get_shipping_method( $id );
			self::$he_titles[ $id ] = $method instanceof \WC_Shipping_Method
				? array( (string) $method->id, trim( (string) $method->get_option( self::FIELD, '' ) ) )
				: array( '', '' );
		}
		[ $method_id, $he ] = self::$he_titles[ $id ];
		return ( '' !== $he && $method_id === $rate->get_method_id() ) ? $he : $label;
	}
}
