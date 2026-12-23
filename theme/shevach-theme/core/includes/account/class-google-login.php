<?php
/**
 * Log in with Google (OpenID Connect, authorization code with PKCE), in place of WP Social.
 *
 * The address Google sends the customer back to is WP Social's own
 * (/wp-json/wslu-social-login/type/google), so the Google app needs no change; the Client ID
 * and secret are read from WP Social's settings until the theme's own are saved. While WP
 * Social is active it keeps the address and the theme waits.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Account;

use Shevach\Core\I18n\Language;
use Shevach\Core\I18n\Links;
use Shevach\Core\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Google login.
 */
final class Google_Login {

	public const OPTION = 'shevach_google_login';
	public const META   = 'shevach_google_sub';

	private const NAMESPACE = 'wslu-social-login';
	private const ROUTE     = '/type/(?P<data>\w+)';
	private const COOKIE    = 'shevach_google_state';
	private const TTL       = 600;
	private const AUTH      = 'https://accounts.google.com/o/oauth2/v2/auth';
	private const TOKEN     = 'https://oauth2.googleapis.com/token';
	private const USERINFO  = 'https://openidconnect.googleapis.com/v1/userinfo';
	private const WPS_USERS = '_wps__user_cache__Google';
	private const NOTICE    = 'shevach_google';

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'woocommerce_login_form_end', array( self::class, 'render_button' ) );
		add_action( 'woocommerce_before_customer_login_form', array( self::class, 'render_notice' ) );
		add_action( 'woocommerce_before_checkout_form', array( self::class, 'render_notice' ), 5 );
		add_action( 'admin_init', array( self::class, 'register_setting' ) );
	}

	/**
	 * Whether the WP Social plugin is still active (it owns the address until it is off).
	 */
	public static function plugin_active(): bool {
		if ( class_exists( 'WP_Social', false ) || defined( 'WSLU_LOGIN_PLUGIN' ) ) {
			return true;
		}
		foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
			if ( str_starts_with( (string) $plugin, 'wp-social/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Client ID and secret: the theme's own, or else WP Social's.
	 *
	 * @return array{id: string, secret: string, source: string}
	 */
	public static function credentials(): array {
		$own = self::saved();
		if ( '' !== $own['id'] && '' !== $own['secret'] ) {
			return array(
				'id'     => $own['id'],
				'secret' => $own['secret'],
				'source' => 'theme',
			);
		}
		$wps    = get_option( 'xs_provider_data', array() );
		$google = is_array( $wps ) && isset( $wps['google'] ) && is_array( $wps['google'] ) ? $wps['google'] : array();
		$id     = trim( (string) ( $google['id'] ?? '' ) );
		$secret = trim( (string) ( $google['secret'] ?? '' ) );
		return array(
			'id'     => $id,
			'secret' => $secret,
			'source' => '' !== $id && '' !== $secret ? 'wp-social' : '',
		);
	}

	/**
	 * The theme's saved settings.
	 *
	 * @return array{enabled: bool, id: string, secret: string}
	 */
	private static function saved(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'enabled' => ! array_key_exists( 'enabled', $saved ) || (bool) $saved['enabled'],
			'id'      => trim( (string) ( $saved['id'] ?? '' ) ),
			'secret'  => trim( (string) ( $saved['secret'] ?? '' ) ),
		);
	}

	/**
	 * Whether customers can log in with Google through the theme.
	 */
	public static function enabled(): bool {
		return ! self::plugin_active() && self::saved()['enabled'] && '' !== self::credentials()['source'];
	}

	/**
	 * The address Google sends the customer back to (set in the Google app as is).
	 */
	public static function redirect_uri(): string {
		return Links::site_root() . '/wp-json/' . self::NAMESPACE . '/type/google';
	}

	/**
	 * The address that starts a login, and returns to $back.
	 *
	 * @param string $back Where to go after logging in.
	 */
	public static function start_url( string $back ): string {
		return self::redirect_uri() . '?redirect_to=' . rawurlencode( $back );
	}

	/**
	 * The REST route (WP Social's address).
	 */
	public static function routes(): void {
		if ( self::plugin_active() ) {
			return;
		}
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Start a login, or finish one (Google sent the customer back with a code).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( WP_REST_Request $request ) {
		if ( 'google' !== $request->get_param( 'data' ) ) {
			return new WP_Error( 'rest_no_route', 'No route was found matching the URL and request method.', array( 'status' => 404 ) );
		}
		if ( ! self::enabled() ) {
			return self::fail( 'off' );
		}
		if ( null === $request->get_param( 'state' ) ) {
			return self::start( $request );
		}
		return self::finish( $request );
	}

	/**
	 * Send the customer to Google.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private static function start( WP_REST_Request $request ): WP_REST_Response {
		$account  = (string) wc_get_page_permalink( 'myaccount' );
		$back     = wp_validate_redirect( esc_url_raw( (string) $request->get_param( 'redirect_to' ) ), $account );
		$state    = wp_generate_password( 32, false );
		$verifier = wp_generate_password( 64, false );
		set_transient(
			self::key( $state ),
			array(
				'verifier' => $verifier,
				'back'     => $back,
			),
			self::TTL
		);
		self::cookie( $state, time() + self::TTL );
		$url = add_query_arg(
			array(
				'client_id'             => rawurlencode( self::credentials()['id'] ),
				'redirect_uri'          => rawurlencode( self::redirect_uri() ),
				'response_type'         => 'code',
				'scope'                 => rawurlencode( 'openid email profile' ),
				'state'                 => $state,
				'code_challenge'        => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE (RFC 7636).
				'code_challenge_method' => 'S256',
				'prompt'                => 'select_account',
				'hl'                    => str_contains( $back, '/he/' ) ? 'iw' : 'en',
			),
			self::AUTH
		);
		return self::go( $url );
	}

	/**
	 * Google sent the customer back: check the state, exchange the code, log in.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private static function finish( WP_REST_Request $request ): WP_REST_Response {
		$state  = (string) $request->get_param( 'state' );
		$cookie = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		self::cookie( '', time() - HOUR_IN_SECONDS );
		if ( '' === $state || '' === $cookie || ! hash_equals( $cookie, $state ) ) {
			return self::fail( 'state' );
		}
		$saved = get_transient( self::key( $state ) );
		delete_transient( self::key( $state ) );
		if ( ! is_array( $saved ) || empty( $saved['verifier'] ) ) {
			return self::fail( 'state' );
		}
		$back = (string) $saved['back'];
		// Back without a code: the customer cancelled at Google (WordPress drops Google's
		// "error" parameter from the request, so the code is what tells).
		$code = (string) $request->get_param( 'code' );
		if ( '' === $code ) {
			return self::fail( 'cancelled', $back );
		}

		$profile = self::profile( $code, (string) $saved['verifier'] );
		if ( $profile instanceof WP_Error ) {
			return self::fail( $profile->get_error_code(), $back );
		}

		$user = self::user( $profile );
		if ( $user instanceof WP_Error ) {
			return self::fail( $user->get_error_code(), $back );
		}

		update_user_meta( $user->ID, self::META, $profile['sub'] );
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook: a login like any other.
		return self::go( $back );
	}

	/**
	 * Exchange the code for a token and read the Google profile.
	 *
	 * @param string $code     Authorization code.
	 * @param string $verifier PKCE verifier.
	 * @return array{sub: string, email: string, first: string, last: string}|WP_Error
	 */
	private static function profile( string $code, string $verifier ) {
		$keys     = self::credentials();
		$response = wp_remote_post(
			self::TOKEN,
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $keys['id'],
					'client_secret' => $keys['secret'],
					'redirect_uri'  => self::redirect_uri(),
					'grant_type'    => 'authorization_code',
					'code_verifier' => $verifier,
				),
			)
		);
		$token    = is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ? array() : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $token ) || empty( $token['access_token'] ) || ! is_string( $token['access_token'] ) ) {
			return new WP_Error( 'google' );
		}

		$response = wp_remote_get(
			self::USERINFO,
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token['access_token'] ),
			)
		);
		$info     = is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ? array() : json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $info ) || empty( $info['sub'] ) || ! is_scalar( $info['sub'] ) ) {
			return new WP_Error( 'google' );
		}
		$email    = sanitize_email( (string) ( $info['email'] ?? '' ) );
		$verified = $info['email_verified'] ?? false;
		if ( '' === $email || ! is_email( $email ) || ! ( true === $verified || 'true' === $verified ) ) {
			return new WP_Error( 'email' );
		}
		return array(
			'sub'   => preg_replace( '/[^0-9A-Za-z_-]/', '', (string) $info['sub'] ),
			'email' => $email,
			'first' => sanitize_text_field( (string) ( $info['given_name'] ?? '' ) ),
			'last'  => sanitize_text_field( (string) ( $info['family_name'] ?? '' ) ),
		);
	}

	/**
	 * The account for a Google profile: linked before (here or by WP Social), the same verified
	 * email, or a new customer.
	 *
	 * @param array{sub: string, email: string, first: string, last: string} $profile Profile.
	 * @return WP_User|WP_Error
	 */
	private static function user( array $profile ) {
		$linked = get_users(
			array(
				'meta_key'   => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one login, one lookup.
				'meta_value' => $profile['sub'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one login, one lookup.
				'number'     => 1,
			)
		);
		$user   = $linked[0] ?? null;
		if ( ! $user instanceof WP_User ) {
			$wps  = get_option( self::WPS_USERS, array() );
			$id   = is_array( $wps ) ? absint( $wps[ 'G' . $profile['sub'] ]['id'] ?? 0 ) : 0;
			$user = $id ? get_user_by( 'id', $id ) : false;
		}
		if ( ! $user instanceof WP_User ) {
			$user = get_user_by( 'email', $profile['email'] );
			if ( $user instanceof WP_User ) {
				$other = (string) get_user_meta( $user->ID, self::META, true );
				if ( '' !== $other && $other !== $profile['sub'] ) {
					return new WP_Error( 'linked' );
				}
			}
		}
		if ( $user instanceof WP_User ) {
			/**
			 * Whether an account may log in with Google. Staff log in with their password.
			 *
			 * @param bool    $allowed Allowed.
			 * @param WP_User $user    Account.
			 */
			$allowed = (bool) apply_filters( 'shevach_google_login_allowed', ! user_can( $user, 'edit_posts' ) && ! user_can( $user, 'manage_woocommerce' ), $user ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return $allowed ? $user : new WP_Error( 'staff' );
		}

		$id = wc_create_new_customer(
			$profile['email'],
			'',
			wp_generate_password( 32, true, true ),
			array(
				'first_name' => $profile['first'],
				'last_name'  => $profile['last'],
			)
		);
		if ( is_wp_error( $id ) ) {
			return new WP_Error( 'create' );
		}
		$user = get_user_by( 'id', $id );
		return $user instanceof WP_User ? $user : new WP_Error( 'create' );
	}

	/**
	 * Back to the page the customer came from (or My account), with a message.
	 *
	 * @param string $code Error code.
	 * @param string $back Where the customer came from.
	 */
	private static function fail( string $code, string $back = '' ): WP_REST_Response {
		$account = (string) wc_get_page_permalink( 'myaccount' );
		$back    = '' !== $back ? wp_validate_redirect( $back, $account ) : $account;
		return self::go( add_query_arg( self::NOTICE, sanitize_key( $code ), $back ) );
	}

	/**
	 * A redirect that no cache keeps.
	 *
	 * @param string $url Where to.
	 */
	private static function go( string $url ): WP_REST_Response {
		$response = new WP_REST_Response( null, 302 );
		$response->header( 'Location', $url );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Set or clear the cookie that ties the login to this browser.
	 *
	 * @param string $value   State, or '' to clear.
	 * @param int    $expires Expiry.
	 */
	private static function cookie( string $value, int $expires ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Transient key of a state (hashed: the state itself is never stored).
	 *
	 * @param string $state State.
	 */
	private static function key( string $state ): string {
		return 'shevach_gl_' . substr( hash( 'sha256', $state ), 0, 40 );
	}

	/**
	 * The button, under the login form (My account, and checkout's "Click here to login").
	 */
	public static function render_button(): void {
		if ( is_user_logged_in() || ! self::enabled() ) {
			return;
		}
		$back = function_exists( 'is_checkout' ) && is_checkout() ? Links::current_url_in( Language::current(), false ) : Links::localize_url( (string) wc_get_page_permalink( 'myaccount' ), Language::current() );
		?>
		<div class="shevach-google">
			<p class="shevach-google__or"><span><?php esc_html_e( 'or', 'shevach-core' ); ?></span></p>
			<a class="button button--ghost shevach-google__button" href="<?php echo esc_url( self::start_url( $back ) ); ?>">
				<svg class="shevach-google__logo" width="18" height="18" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
				<span><?php esc_html_e( 'Continue with Google', 'shevach-core' ); ?></span>
			</a>
		</div>
		<?php
	}

	/**
	 * A failed login's message, above the login form (My account, checkout).
	 */
	public static function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a message code, compared with a fixed list.
		$code     = isset( $_GET[ self::NOTICE ] ) ? sanitize_key( wp_unslash( $_GET[ self::NOTICE ] ) ) : '';
		$messages = array(
			'state'     => __( 'The Google sign-in took too long, or was opened in another browser. Please try again.', 'shevach-core' ),
			'cancelled' => __( 'Google sign-in was cancelled.', 'shevach-core' ),
			'google'    => __( 'Google did not confirm the sign-in. Please try again, or log in with your email and password.', 'shevach-core' ),
			'email'     => __( 'Your Google account has no verified email address, so it cannot be used to log in here.', 'shevach-core' ),
			'staff'     => __( 'Store staff accounts log in with their password, not with Google.', 'shevach-core' ),
			'linked'    => __( 'This email address is linked to a different Google account. Log in with your email and password.', 'shevach-core' ),
			'create'    => __( 'We could not create an account for you. Please try again, or contact us.', 'shevach-core' ),
			'off'       => __( 'Google sign-in is not available right now. Please log in with your email and password.', 'shevach-core' ),
		);
		if ( isset( $messages[ $code ] ) && function_exists( 'wc_print_notice' ) && ! is_user_logged_in() ) {
			wc_print_notice( $messages[ $code ], 'error' );
		}
	}

	/**
	 * Register the settings (Settings › Shevach).
	 */
	public static function register_setting(): void {
		register_setting(
			Settings::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => array(),
			)
		);
	}

	/**
	 * Sanitize the settings. An empty secret keeps the saved one (it is never shown back).
	 *
	 * @param mixed $input Raw input.
	 * @return array{enabled: bool, id: string, secret: string}
	 */
	public static function sanitize( $input ): array {
		$input  = is_array( $input ) ? $input : array();
		$saved  = self::saved();
		$secret = trim( sanitize_text_field( (string) ( $input['secret'] ?? '' ) ) );
		if ( ! empty( $input['forget'] ) ) {
			$secret = '';
		} elseif ( '' === $secret ) {
			$secret = $saved['secret'];
		}
		return array(
			'enabled' => ! empty( $input['enabled'] ),
			'id'      => trim( sanitize_text_field( (string) ( $input['id'] ?? '' ) ) ),
			'secret'  => $secret,
		);
	}

	/**
	 * The settings rows.
	 */
	public static function render_settings(): void {
		$saved = self::saved();
		$keys  = self::credentials();
		$name  = static fn( string $key ): string => self::OPTION . '[' . $key . ']';
		?>
		<h2><?php esc_html_e( 'Log in with Google', 'shevach-core' ); ?></h2>
		<?php if ( self::plugin_active() ) : ?>
			<p class="notice notice-info inline"><strong><?php esc_html_e( 'Log in with Google', 'shevach-core' ); ?>:</strong> <?php esc_html_e( 'the WP Social plugin is still active, so the theme waits. Turn the plugin off: the theme reads its Google keys and uses the same address, so nothing changes in Google.', 'shevach-core' ); ?></p>
		<?php elseif ( 'wp-social' === $keys['source'] && '' === $saved['secret'] ) : ?>
			<p class="description"><?php esc_html_e( 'Using the Google keys saved by WP Social. Fill them in here to keep them after WP Social is deleted.', 'shevach-core' ); ?></p>
		<?php endif; ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Google button', 'shevach-core' ); ?></th>
				<td>
					<input type="hidden" name="<?php echo esc_attr( $name( 'enabled' ) ); ?>" value="" />
					<label for="shevach-google-enabled">
						<input type="checkbox" id="shevach-google-enabled" name="<?php echo esc_attr( $name( 'enabled' ) ); ?>" value="1" <?php checked( $saved['enabled'] ); ?> />
						<?php esc_html_e( 'Show "Continue with Google" on the login forms (My account and checkout)', 'shevach-core' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="shevach-google-id"><?php esc_html_e( 'Client ID', 'shevach-core' ); ?></label></th>
				<td><input class="regular-text" type="text" id="shevach-google-id" name="<?php echo esc_attr( $name( 'id' ) ); ?>" value="<?php echo esc_attr( $saved['id'] ); ?>" placeholder="<?php echo esc_attr( 'wp-social' === $keys['source'] ? $keys['id'] : '' ); ?>" autocomplete="off" dir="ltr" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="shevach-google-secret"><?php esc_html_e( 'Client secret', 'shevach-core' ); ?></label></th>
				<td>
					<input class="regular-text" type="password" id="shevach-google-secret" name="<?php echo esc_attr( $name( 'secret' ) ); ?>" value="" autocomplete="new-password" dir="ltr" aria-describedby="shevach-google-secret-note" />
					<p class="description" id="shevach-google-secret-note"><?php echo esc_html( '' !== $saved['secret'] ? __( 'A secret is saved. Leave empty to keep it.', 'shevach-core' ) : __( 'Not saved here yet.', 'shevach-core' ) ); ?></p>
					<?php if ( '' !== $saved['secret'] ) : ?>
						<label for="shevach-google-forget"><input type="checkbox" id="shevach-google-forget" name="<?php echo esc_attr( $name( 'forget' ) ); ?>" value="1" /> <?php esc_html_e( 'Remove the saved secret', 'shevach-core' ); ?></label>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Authorized redirect URI', 'shevach-core' ); ?></th>
				<td>
					<code dir="ltr"><?php echo esc_html( self::redirect_uri() ); ?></code>
					<p class="description"><?php esc_html_e( 'In Google Cloud Console › Credentials › the OAuth client, this address must be listed under "Authorized redirect URIs" (it is WP Social’s, so it is usually there already).', 'shevach-core' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}
}
