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
		'neighborhoods'  => Store\Checkout::NEIGHBORHOODS,
		'min_order'      => 150,
		'store_email'    => 'he',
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
			'wa_message_en'  => array( __( 'WhatsApp opening message (English; {title} = the product or page name, {url} = its address; empty = the default)', 'shevach-core' ), 'text' ),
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
	 * Checkout fields: key => [ label, input type ].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function checkout_fields(): array {
		return array(
			'neighborhoods' => array( __( 'Neighborhoods (one per line: code | English | Hebrew; the codes are the ones the shipping zones use)', 'shevach-core' ), 'textarea' ),
			'min_order'     => array( __( 'Minimum order, before delivery (0 = no minimum)', 'shevach-core' ), 'number' ),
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
		add_action( 'update_option_' . self::OPTION, array( self::class, 'language_changed' ), 10, 2 );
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
		if ( array_key_exists( $key, $saved ) ) {
			return $saved[ $key ];
		}
		// Delivery times: the plugin's own settings until the theme's are saved.
		if ( array_key_exists( $key, Store\Slots::DEFAULTS ) ) {
			return Store\Slots::initial( $key );
		}
		return self::DEFAULTS[ $key ] ?? Store\Closed::DEFAULTS[ $key ] ?? null;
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
	 * Opening or closing the Hebrew site changes every page (the language switch, the /he/
	 * pages): empty the page cache so visitors see it at once.
	 *
	 * @param mixed $old   Settings before.
	 * @param mixed $value Settings after.
	 */
	public static function language_changed( $old, $value ): void {
		$was = is_array( $old ) && ! empty( $old['he_public'] );
		$now = is_array( $value ) && ! empty( $value['he_public'] );
		if ( $was !== $now ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		}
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
			// Code that saves the option without these keys (it was read before they existed)
			// keeps their current values: an empty list or a 0 minimum would switch a rule off.
			'neighborhoods'  => $lines( $input['neighborhoods'] ?? self::get( 'neighborhoods' ), 300 ),
			'min_order'      => max( 0, round( (float) str_replace( ',', '.', (string) ( $input['min_order'] ?? self::get( 'min_order' ) ) ), 2 ) ),
			'store_email'    => in_array( $input['store_email'] ?? self::get( 'store_email' ), array( 'en', 'he' ), true ) ? ( $input['store_email'] ?? self::get( 'store_email' ) ) : 'he',
		) + Store\Slots::sanitize( self::slot_input( $input ) ) + Store\Closed::sanitize( $input );
	}

	/**
	 * Change some settings from code (the WhatsApp bot's abilities): only the keys given, each
	 * already in its stored form, past the settings screen's sanitizer (in wp-admin it is
	 * registered, and it reads the stored delivery days as a list). Read back after saving.
	 *
	 * @param array<string, mixed> $changes Key => stored value.
	 * @return bool Whether the settings now hold the changes.
	 */
	public static function write( array $changes ): bool {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		foreach ( $changes as $key => $value ) {
			$saved[ $key ] = $value;
		}
		$filter   = 'sanitize_option_' . self::OPTION;
		$callback = array( self::class, 'sanitize' );
		$priority = has_filter( $filter, $callback );
		if ( false !== $priority ) {
			remove_filter( $filter, $callback, $priority );
		}
		update_option( self::OPTION, $saved );
		if ( false !== $priority ) {
			add_filter( $filter, $callback, $priority );
		}
		foreach ( $changes as $key => $value ) {
			if ( self::get( $key ) !== $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The delivery-time keys of the submitted settings; code that saves the option without them
	 * (it was read before they existed) keeps their current values.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	private static function slot_input( array $input ): array {
		// The form always sends the slot keys (a hidden empty value stands for "no day ticked").
		if ( ! array_key_exists( 'slots_weekday', $input ) ) {
			foreach ( array_keys( Store\Slots::DEFAULTS ) as $key ) {
				$value         = self::get( $key );
				$input[ $key ] = 'slot_days' === $key ? explode( ',', (string) $value ) : $value;
			}
		}
		return $input;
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
				<h2><?php esc_html_e( 'Checkout and orders', 'shevach-core' ); ?></h2>
				<?php self::render_snippet_notes(); ?>
				<table class="form-table" role="presentation">
					<?php self::render_fields( self::checkout_fields() ); ?>
					<tr>
						<th scope="row"><label for="shevach-store-email"><?php esc_html_e( 'Language of the emails to the store', 'shevach-core' ); ?></label></th>
						<td>
							<select id="shevach-store-email" name="<?php echo esc_attr( self::OPTION . '[store_email]' ); ?>">
								<option value="he" <?php selected( self::get( 'store_email' ), 'he' ); ?>><?php esc_html_e( 'Hebrew', 'shevach-core' ); ?></option>
								<option value="en" <?php selected( self::get( 'store_email' ), 'en' ); ?>><?php esc_html_e( 'English', 'shevach-core' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'New order and other emails to the store, with the products’ Hebrew names, whatever language the customer ordered in.', 'shevach-core' ); ?></p>
						</td>
					</tr>
				</table>
				<h2><?php esc_html_e( 'Delivery times', 'shevach-core' ); ?></h2>
				<p><?php esc_html_e( 'At checkout the customer chooses a date and a time slot, for delivery and for store pickup.', 'shevach-core' ); ?></p>
				<?php if ( Store\Slots::plugin_active() ) : ?>
					<p class="notice notice-info inline"><strong><?php esc_html_e( 'Delivery times', 'shevach-core' ); ?>:</strong> <?php esc_html_e( 'the WooCommerce Delivery Slots plugin is still active, so the theme waits. Turn the plugin off, then place an order and check the date and time in the order and its email.', 'shevach-core' ); ?></p>
				<?php endif; ?>
				<input type="hidden" name="<?php echo esc_attr( self::OPTION . '[slot_days][]' ); ?>" value="" />
				<table class="form-table" role="presentation">
					<?php Store\Slots::render_settings( self::OPTION ); ?>
				</table>
				<h2><?php esc_html_e( 'Store features', 'shevach-core' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php Store\Closed::render_settings( self::OPTION ); ?>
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
				<?php Account\Google_Login::render_settings(); ?>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * What a plugin or a Code Snippets snippet still does: the theme's part waits until it is off.
	 */
	private static function render_snippet_notes(): void {
		$rules = array(
			'neighborhoods' => __( 'Neighborhoods', 'shevach-core' ),
			'pickup'        => __( 'Store pickup before the address', 'shevach-core' ),
			'minimum'       => __( 'Minimum order', 'shevach-core' ),
		);
		foreach ( $rules as $rule => $label ) {
			if ( Store\Checkout::snippet_active( $rule ) ) {
				printf(
					'<p class="notice notice-info inline"><strong>%s:</strong> %s</p>',
					esc_html( $label ),
					esc_html__( 'a snippet in Code Snippets still does this, so the theme waits. Turn the snippet off there, then check a full order.', 'shevach-core' )
				);
			}
		}
		if ( Store\Fields::plugin_active() ) {
			printf(
				'<p class="notice notice-info inline"><strong>%s:</strong> %s</p>',
				esc_html__( 'Checkout fields', 'shevach-core' ),
				esc_html__( 'the Checkout Field Editor plugin is still active, so the theme waits. Turn the plugin off, then check a full order (delivery and pickup).', 'shevach-core' )
			);
		}
		if ( Store\Kashrut::jet_engine() ) {
			printf(
				'<p class="notice notice-info inline"><strong>%s:</strong> %s</p>',
				esc_html__( 'Kashrut', 'shevach-core' ),
				esc_html__( 'JetEngine is still active, so its own box edits the certifications. The product pages already show the logos. Turn JetEngine off and three checkboxes appear in Product data › General.', 'shevach-core' )
			);
		}
		if ( function_exists( 'shevach_theme_a11y_plugin_active' ) && shevach_theme_a11y_plugin_active() ) {
			printf(
				'<p class="notice notice-info inline"><strong>%s:</strong> %s</p>',
				esc_html__( 'Accessibility toolbar', 'shevach-core' ),
				esc_html__( 'the OneTap plugin is still active, so the theme does not show its own toolbar. Turn the plugin off and the theme toolbar appears at once.', 'shevach-core' )
			);
		}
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
						<input class="regular-text" type="<?php echo esc_attr( $field[1] ); ?>"<?php echo 'number' === $field[1] ? ' min="0" step="0.01"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?> id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) self::get( $key ) ); ?>"<?php echo $rtl; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?> />
					<?php endif; ?>
				</td>
			</tr>
			<?php
		}
	}
}
