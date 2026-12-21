<?php
/**
 * Hebrew names for product attributes ("Sizes" / "גדלים").
 *
 * Attribute values are terms (pa_*) and are translated like categories. The attribute's own
 * label is not a term, so its Hebrew name is kept in one option, edited on the WooCommerce
 * attribute screen (Products > Attributes) and filled by the WPML migration.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Attribute label translation.
 */
final class Attributes {

	public const OPTION = 'shevach_he_attribute_labels';
	private const NONCE = 'shevach_he_attribute';
	private const FIELD = 'shevach_he_attribute_label';

	/**
	 * Hook the label filter and the attribute screen fields.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_attribute_label', array( self::class, 'filter_label' ), 10, 2 );
		if ( is_admin() ) {
			add_action( 'woocommerce_after_add_attribute_fields', array( self::class, 'render_add' ) );
			add_action( 'woocommerce_after_edit_attribute_fields', array( self::class, 'render_edit' ) );
			add_action( 'woocommerce_attribute_added', array( self::class, 'save' ), 10, 2 );
			add_action( 'woocommerce_attribute_updated', array( self::class, 'save' ), 10, 2 );
			add_action( 'woocommerce_attribute_deleted', array( self::class, 'forget' ), 10, 2 );
		}
	}

	/**
	 * Saved labels: attribute name without "pa_" => Hebrew label.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		$labels = get_option( self::OPTION, array() );
		return is_array( $labels ) ? $labels : array();
	}

	/**
	 * Store one Hebrew label ('' removes it).
	 *
	 * @param string $name  Attribute name, with or without "pa_".
	 * @param string $label Hebrew label.
	 */
	public static function set( string $name, string $label ): void {
		$name   = wc_sanitize_taxonomy_name( preg_replace( '/^pa_/', '', $name ) );
		$labels = self::labels();
		$label  = sanitize_text_field( $label );
		if ( '' === $label ) {
			unset( $labels[ $name ] );
		} else {
			$labels[ $name ] = $label;
		}
		update_option( self::OPTION, $labels, true );
	}

	/**
	 * Filter: the attribute label on the Hebrew site.
	 *
	 * @param string $label Label.
	 * @param string $name  Attribute name ("pa_sizes" for global attributes).
	 */
	public static function filter_label( $label, $name = '' ): string {
		if ( ! Language::is_he() ) {
			return (string) $label;
		}
		$key    = preg_replace( '/^pa_/', '', (string) $name );
		$labels = self::labels();
		return isset( $labels[ $key ] ) && '' !== $labels[ $key ] ? $labels[ $key ] : (string) $label;
	}

	/**
	 * Field on "Add new attribute".
	 */
	public static function render_add(): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<div class="form-field">
			<label for="<?php echo esc_attr( self::FIELD ); ?>"><?php esc_html_e( 'Hebrew name', 'shevach-core' ); ?></label>
			<input name="<?php echo esc_attr( self::FIELD ); ?>" id="<?php echo esc_attr( self::FIELD ); ?>" type="text" dir="rtl" maxlength="100" />
			<p class="description"><?php esc_html_e( 'Shown on the Hebrew site. Empty = the English name.', 'shevach-core' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Field on "Edit attribute".
	 */
	public static function render_edit(): void {
		$id   = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce screen parameter, display only.
		$attr = $id ? wc_get_attribute( $id ) : null;
		$name = $attr ? preg_replace( '/^pa_/', '', $attr->slug ) : '';
		$all  = self::labels();
		?>
		<tr class="form-field">
			<th scope="row" valign="top"><label for="<?php echo esc_attr( self::FIELD ); ?>"><?php esc_html_e( 'Hebrew name', 'shevach-core' ); ?></label></th>
			<td>
				<?php wp_nonce_field( self::NONCE, self::NONCE ); ?>
				<input name="<?php echo esc_attr( self::FIELD ); ?>" id="<?php echo esc_attr( self::FIELD ); ?>" type="text" dir="rtl" maxlength="100" value="<?php echo esc_attr( $all[ $name ] ?? '' ); ?>" />
				<p class="description"><?php esc_html_e( 'Shown on the Hebrew site. Empty = the English name.', 'shevach-core' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save the field when an attribute is added or updated.
	 *
	 * @param int   $id   Attribute ID.
	 * @param array $data Attribute data (attribute_name, attribute_label...).
	 */
	public static function save( $id, $data ): void {
		if ( ! isset( $_POST[ self::NONCE ], $_POST[ self::FIELD ] ) || ! current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability (Products > Attributes).
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		$name = is_array( $data ) ? (string) ( $data['attribute_name'] ?? '' ) : '';
		if ( '' === $name ) {
			return;
		}
		self::set( $name, sanitize_text_field( wp_unslash( $_POST[ self::FIELD ] ) ) );
	}

	/**
	 * Drop the label of a deleted attribute.
	 *
	 * @param int    $id   Attribute ID.
	 * @param string $name Attribute name.
	 */
	public static function forget( $id, $name ): void {
		self::set( (string) $name, '' );
	}
}
