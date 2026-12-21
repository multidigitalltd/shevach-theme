<?php
/**
 * Plugin settings (Settings > Shevach).
 *
 * @package Shevach\Core
 */

namespace Shevach\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Small settings store and admin screen.
 */
final class Settings {

	public const OPTION = 'shevach_core_settings';
	public const PAGE   = 'shevach-core';

	/**
	 * Default values.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = array(
		'he_public'      => false,
		'phone'          => '',
		'email'          => '',
		'address_en'     => '',
		'address_he'     => '',
		'map_url'        => '',
		'whatsapp'       => '',
		'form_recipient' => '',
		'wa_message_en'  => '',
		'wa_message_he'  => '',
		'wishlist_page'  => 0,
		'mobile'         => '',
		'hours_en'       => '',
		'hours_he'       => '',
		'a11y_name'      => '',
		'a11y_phone'     => '',
		'a11y_email'     => '',
		'a11y_updated'   => '',
		'a11y_store_en'  => '',
		'a11y_store_he'  => '',
		'a11y_except_en' => '',
		'a11y_except_he' => '',
		'delivery_areas' => '',
	);

	/**
	 * Business detail fields: key => [ label, input type ].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function detail_fields(): array {
		return array(
			'phone'          => array( __( 'Phone', 'shevach-core' ), 'tel' ),
			'mobile'         => array( __( 'Mobile phone (contact page)', 'shevach-core' ), 'tel' ),
			'email'          => array( __( 'Public email', 'shevach-core' ), 'email' ),
			'address_en'     => array( __( 'Address (English)', 'shevach-core' ), 'text' ),
			'address_he'     => array( __( 'Address (Hebrew)', 'shevach-core' ), 'text' ),
			'map_url'        => array( __( 'Map / Waze link', 'shevach-core' ), 'url' ),
			'whatsapp'       => array( __( 'WhatsApp number (international, digits only)', 'shevach-core' ), 'tel' ),
			'form_recipient' => array( __( 'Contact form recipient (empty = site admin email)', 'shevach-core' ), 'email' ),
			'wa_message_en'  => array( __( 'WhatsApp opening message (English; {url} = the page address)', 'shevach-core' ), 'text' ),
			'wa_message_he'  => array( __( 'WhatsApp opening message (Hebrew)', 'shevach-core' ), 'text' ),
			'hours_en'       => array( __( 'Opening hours (English, one line per row)', 'shevach-core' ), 'textarea' ),
			'hours_he'       => array( __( 'Opening hours (Hebrew, one line per row)', 'shevach-core' ), 'textarea' ),
		);
	}

	/**
	 * Accessibility statement fields: key => [ label, input type ].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function a11y_fields(): array {
		return array(
			'a11y_name'      => array( __( 'Accessibility coordinator name', 'shevach-core' ), 'text' ),
			'a11y_phone'     => array( __( 'Coordinator phone (empty = business phone)', 'shevach-core' ), 'tel' ),
			'a11y_email'     => array( __( 'Coordinator email (empty = public email)', 'shevach-core' ), 'email' ),
			'a11y_updated'   => array( __( 'Statement last reviewed', 'shevach-core' ), 'date' ),
			'a11y_store_en'  => array( __( 'Store accessibility arrangements (English, one per line)', 'shevach-core' ), 'textarea' ),
			'a11y_store_he'  => array( __( 'Store accessibility arrangements (Hebrew, one per line)', 'shevach-core' ), 'textarea' ),
			'a11y_except_en' => array( __( 'Known limitations on the website (English, one per line)', 'shevach-core' ), 'textarea' ),
			'a11y_except_he' => array( __( 'Known limitations on the website (Hebrew, one per line)', 'shevach-core' ), 'textarea' ),
		);
	}

	/**
	 * Delivery page fields: key => [ label, input type ].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function delivery_fields(): array {
		return array(
			'delivery_areas' => array( __( 'Delivery areas (one per line, both names, e.g. "רמת אשכול - Ramat Eshkol")', 'shevach-core' ), 'textarea' ),
		);
	}

	/**
	 * Lines of a multi-line setting, trimmed, without empty lines.
	 *
	 * @param string $key Setting key.
	 * @return array<int, string>
	 */
	public static function lines( string $key ): array {
		$lines = preg_split( '/\R/', (string) self::get( $key ) );
		return array_values( array_filter( array_map( 'trim', is_array( $lines ) ? $lines : array() ), 'strlen' ) );
	}

	/**
	 * Hook the admin screen.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return $saved[ $key ] ?? ( self::DEFAULTS[ $key ] ?? null );
	}

	/**
	 * Whether the Hebrew site is open to visitors.
	 */
	public static function he_public(): bool {
		return (bool) self::get( 'he_public' );
	}

	/**
	 * Register the option with a sanitizer.
	 */
	public static function register_setting(): void {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::DEFAULTS,
			)
		);
	}

	/**
	 * Sanitize the submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$phone = static fn( $v ) => preg_replace( '/[^0-9+\-\s()]/', '', (string) $v );
		$lines = static fn( $v, int $max = 30 ) => implode( "\n", array_slice( array_filter( array_map( 'sanitize_text_field', (array) preg_split( '/\R/', (string) $v ) ), 'strlen' ), 0, $max ) );
		$date  = (string) ( $input['a11y_updated'] ?? '' );
		return array(
			'he_public'      => ! empty( $input['he_public'] ),
			'phone'          => $phone( $input['phone'] ?? '' ),
			'email'          => sanitize_email( (string) ( $input['email'] ?? '' ) ),
			'address_en'     => sanitize_text_field( (string) ( $input['address_en'] ?? '' ) ),
			'address_he'     => sanitize_text_field( (string) ( $input['address_he'] ?? '' ) ),
			'map_url'        => esc_url_raw( (string) ( $input['map_url'] ?? '' ), array( 'https', 'http' ) ),
			'whatsapp'       => preg_replace( '/\D/', '', (string) ( $input['whatsapp'] ?? '' ) ),
			'form_recipient' => sanitize_email( (string) ( $input['form_recipient'] ?? '' ) ),
			'wa_message_en'  => sanitize_text_field( (string) ( $input['wa_message_en'] ?? '' ) ),
			'wa_message_he'  => sanitize_text_field( (string) ( $input['wa_message_he'] ?? '' ) ),
			'wishlist_page'  => absint( $input['wishlist_page'] ?? 0 ),
			'mobile'         => $phone( $input['mobile'] ?? '' ),
			'hours_en'       => $lines( $input['hours_en'] ?? '' ),
			'hours_he'       => $lines( $input['hours_he'] ?? '' ),
			'a11y_name'      => sanitize_text_field( (string) ( $input['a11y_name'] ?? '' ) ),
			'a11y_phone'     => $phone( $input['a11y_phone'] ?? '' ),
			'a11y_email'     => sanitize_email( (string) ( $input['a11y_email'] ?? '' ) ),
			'a11y_updated'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
			'a11y_store_en'  => $lines( $input['a11y_store_en'] ?? '' ),
			'a11y_store_he'  => $lines( $input['a11y_store_he'] ?? '' ),
			'a11y_except_en' => $lines( $input['a11y_except_en'] ?? '' ),
			'a11y_except_he' => $lines( $input['a11y_except_he'] ?? '' ),
			'delivery_areas' => $lines( $input['delivery_areas'] ?? '', 200 ),
		);
	}

	/**
	 * Add Settings > Shevach.
	 */
	public static function add_page(): void {
		add_options_page(
			__( 'Shevach settings', 'shevach-core' ),
			__( 'Shevach', 'shevach-core' ),
			'manage_options',
			self::PAGE,
			array( self::class, 'render_page' )
		);
	}

	/**
	 * Render the settings screen.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Shevach settings', 'shevach-core' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Hebrew site', 'shevach-core' ); ?></th>
						<td>
							<label for="shevach-he-public">
								<input type="checkbox" id="shevach-he-public" name="<?php echo esc_attr( self::OPTION ); ?>[he_public]" value="1" <?php checked( self::he_public() ); ?> />
								<?php esc_html_e( 'Open the Hebrew site (/he/) to visitors', 'shevach-core' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'While closed, visitors to /he/ are sent to the English page. Shop managers can still preview Hebrew.', 'shevach-core' ); ?></p>
						</td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Business details', 'shevach-core' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php self::render_fields( self::detail_fields() ); ?>
				</table>
				<h2><?php esc_html_e( 'Accessibility statement', 'shevach-core' ); ?></h2>
				<p><?php esc_html_e( 'Shown by the [shevach_accessibility_statement] shortcode, in the page language.', 'shevach-core' ); ?></p>
				<table class="form-table" role="presentation">
					<?php self::render_fields( self::a11y_fields() ); ?>
				</table>
				<h2><?php esc_html_e( 'Delivery page', 'shevach-core' ); ?></h2>
				<p><?php esc_html_e( 'Shown on the page that uses the "Delivery" template, with a search box. Prices come from WooCommerce > Settings > Shipping.', 'shevach-core' ); ?></p>
				<table class="form-table" role="presentation">
					<?php self::render_fields( self::delivery_fields() ); ?>
				</table>
				<h2><?php esc_html_e( 'Store features', 'shevach-core' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="shevach-wishlist-page"><?php esc_html_e( 'Wishlist page', 'shevach-core' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => esc_attr( self::OPTION . '[wishlist_page]' ),
									'id'                => 'shevach-wishlist-page',
									'selected'          => (int) self::get( 'wishlist_page' ),
									'show_option_none'  => esc_html__( '— None (wishlist off) —', 'shevach-core' ),
									'option_none_value' => '0',
								)
							);
							?>
							<p class="description"><?php esc_html_e( 'The page that shows the visitor’s saved products. Its content should include the [shevach_wishlist] shortcode (added automatically when missing).', 'shevach-core' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Table rows for a group of fields.
	 *
	 * @param array<string, array{0: string, 1: string}> $fields Fields.
	 */
	private static function render_fields( array $fields ): void {
		foreach ( $fields as $key => $field ) {
			$id   = 'shevach-' . str_replace( '_', '-', $key );
			$name = self::OPTION . '[' . $key . ']';
			$rtl  = str_ends_with( $key, '_he' ) ? ' dir="rtl"' : '';
			?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
				<td>
					<?php if ( 'textarea' === $field[1] ) : ?>
						<textarea class="large-text" rows="4" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>"<?php echo $rtl; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>><?php echo esc_textarea( (string) self::get( $key ) ); ?></textarea>
					<?php else : ?>
						<input class="regular-text" type="<?php echo esc_attr( $field[1] ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) self::get( $key ) ); ?>"<?php echo $rtl; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?> />
					<?php endif; ?>
				</td>
			</tr>
			<?php
		}
	}
}
