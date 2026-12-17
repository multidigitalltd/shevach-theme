<?php
/**
 * Contact form ("Contact Us" band in the footer).
 *
 * Works with and without JavaScript:
 * - With JS the form fetches a fresh nonce from the REST API (pages are full-page cached,
 *   so a nonce printed in the HTML may be stale) and submits to the REST route.
 * - Without JS it posts to admin-post.php and is redirected back with a status.
 *
 * Spam protection: nonce, honeypot field, a per-IP rate limit (IPv6 per /64) and a
 * site-wide hourly cap. Nothing is stored in the database except the short-lived
 * rate-limit counters; the message is e-mailed.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Contact;

use Shevach\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Contact form module.
 */
final class Form {

	public const ACTION     = 'shevach_contact';
	public const REST_NS    = 'shevach/v1';
	private const MAX_TRIES = 5;
	private const WINDOW    = 10 * MINUTE_IN_SECONDS;

	/** Messages accepted per hour from all senders together (filter: shevach_contact_global_limit). */
	private const GLOBAL_LIMIT = 50;

	/**
	 * Hook the endpoints.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'handle_post' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_post' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_script' ) );
	}

	/**
	 * Register (not enqueue) the small form script; render() enqueues it when the form is printed.
	 */
	public static function register_script(): void {
		wp_register_script(
			'shevach-contact',
			SHEVACH_CORE_URL . 'assets/js/contact.js',
			array(),
			SHEVACH_CORE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	/**
	 * REST routes: a fresh token, and the submission.
	 */
	public static function routes(): void {
		register_rest_route(
			self::REST_NS,
			'/contact/token',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => '__return_true', // Public: returns only a nonce for the anonymous form.
				'callback'            => static function () {
					$response = new \WP_REST_Response( array( 'token' => wp_create_nonce( self::ACTION ) ) );
					$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
					return $response;
				},
			)
		);
		register_rest_route(
			self::REST_NS,
			'/contact',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => static function ( \WP_REST_Request $request ) {
					return (bool) wp_verify_nonce( (string) $request->get_param( 'token' ), self::ACTION );
				},
				'callback'            => static function ( \WP_REST_Request $request ) {
					$status = self::process( (array) $request->get_params() );
					$codes  = array(
						'sent'    => 200,
						'invalid' => 400,
						'limited' => 429,
					);
					$response = new \WP_REST_Response( array( 'status' => $status ), $codes[ $status ] ?? 500 );
					$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
					return $response;
				},
				'args'                => array(
					'token' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * No-JS submission through admin-post.php.
	 */
	public static function handle_post(): void {
		$back = wp_validate_redirect( (string) wp_get_referer(), home_url( '/' ) );
		$back = remove_query_arg( array( 'contact', 'cf' ), $back );

		$nonce = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::ACTION ) ) {
			$status = 'expired';
		} else {
			// Fields are sanitized one by one in process().
			$status = self::process( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		$anchor = isset( $_POST['anchor'] ) ? sanitize_key( wp_unslash( $_POST['anchor'] ) ) : '';
		$anchor = '' !== $anchor ? $anchor : 'contact';
		wp_safe_redirect(
			add_query_arg(
				array(
					'contact' => $status,
					'cf'      => $anchor,
				),
				$back
			) . '#' . $anchor
		);
		exit;
	}

	/**
	 * Validate, rate-limit and send one submission.
	 *
	 * @param array<string, mixed> $data Raw fields.
	 * @return string Status: sent|invalid|limited|error.
	 */
	public static function process( array $data ): string {
		// Honeypot: bots fill every field. Pretend it worked.
		if ( '' !== trim( (string) ( $data['company'] ?? '' ) ) ) {
			return 'sent';
		}

		$name    = mb_substr( sanitize_text_field( (string) ( $data['name'] ?? '' ) ), 0, 100 );
		$email   = sanitize_email( (string) ( $data['email'] ?? '' ) );
		$phone   = mb_substr( preg_replace( '/[^0-9+\-\s()]/', '', (string) ( $data['phone'] ?? '' ) ), 0, 30 );
		$consent = ! empty( $data['consent'] );
		$message = mb_substr( sanitize_textarea_field( (string) ( $data['message'] ?? '' ) ), 0, 2000 );
		$promo   = ! empty( $data['marketing'] );

		if ( '' === $name || ! $consent || ( ! is_email( $email ) && strlen( preg_replace( '/\D/', '', $phone ) ) < 9 ) ) {
			return 'invalid';
		}

		if ( ! self::within_rate_limit() ) {
			return 'limited';
		}

		$to = (string) Settings::get( 'form_recipient' );
		$to = is_email( $to ) ? $to : (string) get_option( 'admin_email' );

		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf( /* translators: %s: site name */ __( 'New contact request – %s', 'shevach-core' ), $site );
		$lines   = array(
			__( 'Name', 'shevach-core' ) . ': ' . $name,
			__( 'Email', 'shevach-core' ) . ': ' . ( is_email( $email ) ? $email : '—' ),
			__( 'Phone', 'shevach-core' ) . ': ' . ( '' !== $phone ? $phone : '—' ),
			__( 'Language', 'shevach-core' ) . ': ' . ( 'he' === ( $data['lang'] ?? '' ) ? 'עברית' : 'English' ),
		);
		if ( ! empty( $data['marketing_offered'] ) ) {
			$lines[] = __( 'Agrees to receive promotional emails', 'shevach-core' ) . ': ' . ( $promo ? __( 'Yes', 'shevach-core' ) : __( 'No', 'shevach-core' ) );
		}
		if ( '' !== $message ) {
			$lines[] = '';
			$lines[] = __( 'Message', 'shevach-core' ) . ':';
			$lines[] = $message;
		}
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( is_email( $email ) ) {
			$headers[] = 'Reply-To: ' . str_replace( array( '"', '<', '>' ), '', $name ) . ' <' . $email . '>';
		}

		/**
		 * Fires before the contact e-mail is sent. Use it to forward leads to a CRM.
		 *
		 * @param array{name: string, email: string, phone: string, message: string, marketing: bool} $lead Sanitized lead.
		 */
		do_action(
			'shevach_contact_submitted',
			array(
				'name'      => $name,
				'email'     => $email,
				'phone'     => $phone,
				'message'   => $message,
				'marketing' => $promo,
			)
		);

		return wp_mail( $to, $subject, implode( "\n", $lines ), $headers ) ? 'sent' : 'error';
	}

	/**
	 * Count this submission against the sender's network and the whole site; false when over
	 * either limit. IPv6 addresses count per /64 (one connection can rotate through a /64).
	 * The site-wide cap stops a mail flood from many addresses.
	 */
	private static function within_rate_limit(): bool {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Client IP used for rate limiting. Behind a proxy, set REMOTE_ADDR at the web server
		 * (e.g. nginx real_ip / LiteSpeed "Use Client IP in Header" for Cloudflare) rather than
		 * trusting request headers here.
		 *
		 * @param string $ip Client IP.
		 */
		$ip = self::network( (string) apply_filters( 'shevach_contact_client_ip', $ip ) );

		/**
		 * Messages the whole site accepts per hour, from all senders together.
		 *
		 * @param int $limit Limit.
		 */
		$global_limit = (int) apply_filters( 'shevach_contact_global_limit', self::GLOBAL_LIMIT );
		// One counter per clock hour, so a steady trickle of messages never adds up across hours.
		$global_key = 'shevach_cf_all_' . gmdate( 'YmdH' );
		$global     = (int) get_transient( $global_key );
		$key        = 'shevach_cf_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
		$count      = (int) get_transient( $key );
		if ( $count >= self::MAX_TRIES || ( $global_limit > 0 && $global >= $global_limit ) ) {
			return false;
		}
		set_transient( $key, $count + 1, self::WINDOW );
		set_transient( $global_key, $global + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * The rate-limited unit of an address: the IPv4 address itself, or the IPv6 /64.
	 *
	 * @param string $ip Address.
	 */
	private static function network( string $ip ): string {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			return $ip;
		}
		$packed = inet_pton( $ip );
		return false === $packed ? $ip : bin2hex( substr( $packed, 0, 8 ) ) . '::/64';
	}

	/**
	 * Form HTML.
	 *
	 * Options:
	 * - privacy_url: privacy policy link (default: the WordPress privacy page).
	 * - phone: show the phone field (default true). Without it the email is required.
	 * - message: show a message box (default false).
	 * - marketing: add a separate, unticked opt-in for promotional email (default false).
	 * - class: extra class on the form.
	 * - anchor: id of the element the no-JS submission returns to (default "contact").
	 *
	 * @param array{privacy_url?: string, phone?: bool, message?: bool, marketing?: bool, class?: string, anchor?: string} $args Options.
	 */
	public static function render( array $args = array() ): string {
		wp_enqueue_script( 'shevach-contact' );

		$with_phone   = $args['phone'] ?? true;
		$with_message = $args['message'] ?? false;
		$with_promo   = $args['marketing'] ?? false;
		$class        = trim( 'contact-form ' . ( $with_message ? 'contact-form--full ' : '' ) . ( $args['class'] ?? '' ) );

		$he      = function_exists( 'shevach_is_he' ) && shevach_is_he();
		$privacy = $args['privacy_url'] ?? get_privacy_policy_url();
		$anchor  = sanitize_key( $args['anchor'] ?? 'contact' );
		$status  = isset( $_GET['contact'] ) ? sanitize_key( wp_unslash( $_GET['contact'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$target  = isset( $_GET['cf'] ) ? sanitize_key( wp_unslash( $_GET['cf'] ) ) : 'contact'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$status  = $target === $anchor ? $status : '';
		$msgs    = self::messages();
		$id      = 'cf-' . wp_unique_id();

		ob_start();
		?>
		<form class="<?php echo esc_attr( $class ); ?>" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"
			data-endpoint="<?php echo esc_url( rest_url( self::REST_NS . '/contact' ) ); ?>"
			data-msg-sent="<?php echo esc_attr( $msgs['sent'] ); ?>"
			data-msg-invalid="<?php echo esc_attr( $msgs['invalid'] ); ?>"
			data-msg-limited="<?php echo esc_attr( $msgs['limited'] ); ?>"
			data-msg-error="<?php echo esc_attr( $msgs['error'] ); ?>"
			data-msg-sending="<?php echo esc_attr( $msgs['sending'] ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<input type="hidden" name="token" value="<?php echo esc_attr( wp_create_nonce( self::ACTION ) ); ?>" />
			<input type="hidden" name="anchor" value="<?php echo esc_attr( $anchor ); ?>" />
			<input type="hidden" name="lang" value="<?php echo esc_attr( $he ? 'he' : 'en' ); ?>" />
			<div class="contact-form__hp" aria-hidden="true">
				<label for="<?php echo esc_attr( $id ); ?>-company">Company</label>
				<input type="text" id="<?php echo esc_attr( $id ); ?>-company" name="company" tabindex="-1" autocomplete="off" />
			</div>
			<div class="contact-form__fields">
				<p class="contact-form__field">
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-name"><?php esc_html_e( 'Name', 'shevach-core' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $id ); ?>-name" name="name" required maxlength="100" autocomplete="name" placeholder="<?php esc_attr_e( 'Name', 'shevach-core' ); ?>" />
				</p>
				<p class="contact-form__field">
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-email"><?php esc_html_e( 'Email', 'shevach-core' ); ?></label>
					<input type="email" id="<?php echo esc_attr( $id ); ?>-email" name="email"<?php echo $with_phone ? '' : ' required'; ?> autocomplete="email" dir="ltr" placeholder="<?php esc_attr_e( 'Email', 'shevach-core' ); ?>" />
				</p>
				<?php if ( $with_phone ) : ?>
				<p class="contact-form__field">
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-phone"><?php esc_html_e( 'Phone', 'shevach-core' ); ?></label>
					<input type="tel" id="<?php echo esc_attr( $id ); ?>-phone" name="phone" autocomplete="tel" dir="ltr" maxlength="30" placeholder="<?php esc_attr_e( 'Phone', 'shevach-core' ); ?>" />
				</p>
				<?php endif; ?>
				<?php if ( $with_message ) : ?>
				<p class="contact-form__field contact-form__field--message">
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-message"><?php esc_html_e( 'Message', 'shevach-core' ); ?></label>
					<textarea id="<?php echo esc_attr( $id ); ?>-message" name="message" rows="6" maxlength="2000" placeholder="<?php esc_attr_e( 'Message', 'shevach-core' ); ?>"></textarea>
				</p>
				<?php else : ?>
				<button type="submit" class="contact-form__submit"><?php esc_html_e( 'Send', 'shevach-core' ); ?></button>
				<?php endif; ?>
			</div>
			<p class="contact-form__consent">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-consent" name="consent" value="1" required />
				<label for="<?php echo esc_attr( $id ); ?>-consent">
					<?php
					if ( $privacy ) {
						printf(
							/* translators: %s: privacy policy link */
							esc_html__( 'I have read and agree to the %s', 'shevach-core' ),
							'<a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Privacy Policy', 'shevach-core' ) . '</a>'
						);
					} else {
						esc_html_e( 'I agree to be contacted about my request', 'shevach-core' );
					}
					?>
				</label>
			</p>
			<?php if ( $with_promo ) : ?>
			<input type="hidden" name="marketing_offered" value="1" />
			<p class="contact-form__consent contact-form__consent--marketing">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>-marketing" name="marketing" value="1" />
				<label for="<?php echo esc_attr( $id ); ?>-marketing"><?php esc_html_e( 'I agree to receive promotional emails', 'shevach-core' ); ?></label>
			</p>
			<?php endif; ?>
			<?php if ( $with_message ) : ?>
			<button type="submit" class="contact-form__submit"><?php esc_html_e( 'Send', 'shevach-core' ); ?></button>
			<?php endif; ?>
			<p class="contact-form__status" role="status" aria-live="polite"><?php echo isset( $msgs[ $status ] ) ? esc_html( $msgs[ $status ] ) : ''; ?></p>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Status messages, in the page language.
	 *
	 * @return array<string, string>
	 */
	private static function messages(): array {
		return array(
			'sending' => __( 'Sending…', 'shevach-core' ),
			'sent'    => __( 'Thank you! We will get back to you soon.', 'shevach-core' ),
			'invalid' => __( 'Please enter your name, an email or phone number, and accept the privacy policy.', 'shevach-core' ),
			'limited' => __( 'Too many requests. Please try again in a few minutes or call us.', 'shevach-core' ),
			'expired' => __( 'The form expired. Please send it again.', 'shevach-core' ),
			'error'   => __( 'Something went wrong. Please call us or try again later.', 'shevach-core' ),
		);
	}
}
