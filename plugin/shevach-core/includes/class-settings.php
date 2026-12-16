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
	);

	/**
	 * Business detail fields: key => [ label, input type ].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function detail_fields(): array {
		return array(
			'phone'          => array( __( 'Phone', 'shevach-core' ), 'tel' ),
			'email'          => array( __( 'Public email', 'shevach-core' ), 'email' ),
			'address_en'     => array( __( 'Address (English)', 'shevach-core' ), 'text' ),
			'address_he'     => array( __( 'Address (Hebrew)', 'shevach-core' ), 'text' ),
			'map_url'        => array( __( 'Map / Waze link', 'shevach-core' ), 'url' ),
			'whatsapp'       => array( __( 'WhatsApp number (international, digits only)', 'shevach-core' ), 'tel' ),
			'form_recipient' => array( __( 'Contact form recipient (empty = site admin email)', 'shevach-core' ), 'email' ),
			'wa_message_en'  => array( __( 'WhatsApp opening message (English; {url} = the page address)', 'shevach-core' ), 'text' ),
			'wa_message_he'  => array( __( 'WhatsApp opening message (Hebrew)', 'shevach-core' ), 'text' ),
		);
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
					<?php foreach ( self::detail_fields() as $key => $field ) : ?>
						<tr>
							<th scope="row"><label for="shevach-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label></th>
							<td>
								<input class="regular-text" type="<?php echo esc_attr( $field[1] ); ?>" id="shevach-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( self::OPTION . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( (string) self::get( $key ) ); ?>"<?php echo in_array( $key, array( 'address_he', 'wa_message_he' ), true ) ? ' dir="rtl"' : ''; ?> />
							</td>
						</tr>
					<?php endforeach; ?>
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
}
