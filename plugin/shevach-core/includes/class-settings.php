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
		'he_public' => false,
	);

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
		return array(
			'he_public' => ! empty( $input['he_public'] ),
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
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
