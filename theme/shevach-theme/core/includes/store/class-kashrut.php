<?php
/**
 * Kashrut certifications per product (replaces the JetEngine "כשרויות" field group).
 *
 * The same meta keys and values as JetEngine's switchers ("true" / "false"), so the values
 * already saved on the live site keep working and JetEngine can be turned off. While JetEngine
 * is active its own box edits them; without it, three checkboxes in Product data > General do.
 * The product page shows the certifying bodies' logos (the homepage's hechsher images), each
 * with its name as alternative text in the page language; product cards show them small, at the
 * bottom of the image.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use Shevach\Core\I18n\Language;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Kashrut certifications.
 */
final class Kashrut {

	private const NONCE = 'shevach_kashrut_nonce';

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_action( 'woocommerce_single_product_summary', array( self::class, 'render' ), 35 );
		add_action( 'shevach_product_card_kashrut', array( self::class, 'card' ) );
		if ( is_admin() ) {
			add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'fields' ), 20 );
			add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save' ) );
		}
	}

	/**
	 * The certifications: meta key => names and logo (path under uploads, as on the live site).
	 *
	 * @return array<string, array{en: string, he: string, logo: string}>
	 */
	public static function certifications(): array {
		/**
		 * Kashrut certifications.
		 *
		 * @param array $certifications Meta key => [ en, he, logo ].
		 */
		return (array) apply_filters(
			'shevach_kashrut_certifications',
			array(
				'_edah-hachareidis' => array(
					'en'   => 'Badatz Edah HaChareidis',
					'he'   => 'בד״ץ העדה החרדית',
					'logo' => '2026/02/Group-470739.png',
				),
				'_shearit-israel'   => array(
					'en'   => 'Badatz Sheeris Yisrael',
					'he'   => 'בד״ץ שארית ישראל',
					'logo' => '2026/02/Group-470737.png',
				),
				'_ou'               => array(
					'en'   => 'OU Kosher',
					'he'   => 'OU כשר',
					'logo' => '2026/02/Group-470738.png',
				),
			)
		);
	}

	/**
	 * Whether a switcher value is on (JetEngine saves "true"; older values may be 1/yes/on).
	 *
	 * @param mixed $value Meta value.
	 */
	public static function is_on( $value ): bool {
		return in_array( strtolower( trim( (string) $value ) ), array( 'true', '1', 'yes', 'on' ), true );
	}

	/**
	 * The product's certifications, in the list's order.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, array{en: string, he: string, logo: string}>
	 */
	public static function for_product( WC_Product $product ): array {
		$id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		return array_filter(
			self::certifications(),
			static fn( $cert, $key ) => self::is_on( get_post_meta( $id, (string) $key, true ) ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Attachment ID of a file in the uploads, 0 when it is not in the media library.
	 *
	 * @param string $path Path under uploads (YYYY/MM/file).
	 */
	private static function attachment( string $path ): int {
		$found = wp_cache_get( $path, 'shevach_kashrut', false, $hit );
		if ( $hit ) {
			return (int) $found;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cached right below.
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", $path ) );
		wp_cache_set( $path, $id, 'shevach_kashrut', HOUR_IN_SECONDS );
		return $id;
	}

	/**
	 * The logos on the product page, after the add to cart button.
	 */
	public static function render(): void {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$certs = self::for_product( $product );
		if ( ! $certs ) {
			return;
		}
		$lang  = Language::is_he() ? 'he' : 'en';
		$items = '';
		foreach ( $certs as $cert ) {
			$name   = (string) $cert[ $lang ];
			$image  = self::attachment( (string) $cert['logo'] );
			$logo   = $image ? wp_get_attachment_image(
				$image,
				'medium',
				false,
				array(
					'alt'     => $name,
					'class'   => 'kashrut__logo',
					'loading' => 'lazy',
					'sizes'   => '120px',
				)
			) : '';
			$items .= '<li class="kashrut__item">' . ( '' !== $logo ? $logo : '<span class="kashrut__name">' . esc_html( $name ) . '</span>' ) . '</li>';
		}
		printf(
			'<div class="kashrut"><p class="kashrut__title" id="kashrut-title">%1$s</p><ul class="kashrut__list" role="list" aria-labelledby="kashrut-title">%2$s</ul></div>',
			esc_html__( 'Kashrut', 'shevach-core' ),
			$items // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts.
		);
	}

	/**
	 * The logos on a product card (template-parts/product-card.php), small, at the bottom corner
	 * of the image. Filter shevach_kashrut_on_cards (false) turns them off.
	 *
	 * @param mixed $product Product.
	 */
	public static function card( $product ): void {
		if ( ! $product instanceof WC_Product || ! apply_filters( 'shevach_kashrut_on_cards', true, $product ) ) {
			return;
		}
		$certs = self::for_product( $product );
		if ( ! $certs ) {
			return;
		}
		$lang  = Language::is_he() ? 'he' : 'en';
		$items = '';
		foreach ( $certs as $cert ) {
			$name  = (string) $cert[ $lang ];
			$image = self::attachment( (string) $cert['logo'] );
			$logo  = $image ? wp_get_attachment_image(
				$image,
				'thumbnail',
				false,
				array(
					'alt'     => $name,
					'class'   => 'card-kashrut__logo',
					'loading' => 'lazy',
					'sizes'   => '64px',
				)
			) : '';
			if ( '' !== $logo ) {
				$items .= '<li class="card-kashrut__item">' . $logo . '</li>';
			}
		}
		if ( '' === $items ) {
			return;
		}
		printf(
			'<ul class="card-kashrut" role="list" aria-label="%1$s">%2$s</ul>',
			esc_attr__( 'Kashrut', 'shevach-core' ),
			$items // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above from escaped parts.
		);
	}

	/**
	 * Whether JetEngine is active (its own box edits the same fields then).
	 */
	public static function jet_engine(): bool {
		return function_exists( 'jet_engine' );
	}

	/**
	 * Checkboxes in Product data > General (without JetEngine).
	 */
	public static function fields(): void {
		global $post;
		if ( self::jet_engine() || ! $post ) {
			return;
		}
		echo '<div class="options_group">';
		wp_nonce_field( self::NONCE . $post->ID, self::NONCE );
		foreach ( self::certifications() as $key => $cert ) {
			woocommerce_wp_checkbox(
				array(
					'id'          => 'shevach_kashrut' . $key,
					'label'       => __( 'Kashrut', 'shevach-core' ),
					/* translators: %s: name of the certifying body. */
					'description' => sprintf( __( 'Under the supervision of %s', 'shevach-core' ), Language::is_he() ? $cert['he'] : $cert['en'] ),
					'value'       => self::is_on( get_post_meta( $post->ID, $key, true ) ) ? 'yes' : 'no',
				)
			);
		}
		echo '</div>';
	}

	/**
	 * Save the checkboxes, as JetEngine's switchers did ("true" / "false").
	 *
	 * @param mixed $product Product being saved.
	 */
	public static function save( $product ): void {
		if ( ! $product instanceof WC_Product || self::jet_engine() || ! isset( $_POST[ self::NONCE ] ) ) {
			return;
		}
		$id    = $product->get_id();
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE . $id ) || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		foreach ( array_keys( self::certifications() ) as $key ) {
			$product->update_meta_data( (string) $key, isset( $_POST[ 'shevach_kashrut' . $key ] ) ? 'true' : 'false' );
		}
	}
}
