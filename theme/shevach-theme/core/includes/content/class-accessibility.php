<?php
/**
 * Accessibility statement ([shevach_accessibility_statement]).
 *
 * Israeli law (Equal Rights for Persons with Disabilities (Service Accessibility Adjustments)
 * Regulations, 2013, reg. 35) asks for a statement that says what was made accessible, to what
 * level, what is not yet accessible, the physical service's arrangements, how to reach the
 * accessibility coordinator, and when it was last updated. The fixed text describes what this
 * theme does; the business details come from Settings > Shevach, so the client keeps them current.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Content;

use Shevach\Core\I18n\Language;
use Shevach\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Statement shortcode.
 */
final class Accessibility {

	public const SHORTCODE = 'shevach_accessibility_statement';

	/**
	 * Hook the shortcode.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'render' ) );
	}

	/**
	 * Setting in the page language (Hebrew falls back to English when empty).
	 *
	 * @param string $key Key without the _en / _he suffix.
	 * @return array<int, string>
	 */
	private static function lines( string $key ): array {
		$he = Language::is_he() ? Settings::lines( $key . '_he' ) : array();
		return $he ? $he : Settings::lines( $key . '_en' );
	}

	/**
	 * Statement HTML.
	 */
	public static function render(): string {
		$name    = (string) Settings::get( 'a11y_name' );
		$phone   = (string) Settings::get( 'a11y_phone' );
		$phone   = '' !== $phone ? $phone : (string) Settings::get( 'phone' );
		$email   = (string) Settings::get( 'a11y_email' );
		$email   = is_email( $email ) ? $email : (string) Settings::get( 'email' );
		$address = function_exists( 'shevach_site_info' ) ? shevach_site_info( 'address' ) : '';
		$updated = (string) Settings::get( 'a11y_updated' );
		$store   = self::lines( 'a11y_store' );
		$limits  = self::lines( 'a11y_except' );

		$done = array(
			__( 'The whole site can be used with the keyboard alone. A “Skip to content” link is the first item on every page, and the focused element always has a visible outline.', 'shevach-core' ),
			__( 'Pages are built with semantic HTML: one main heading per page, ordered sub-headings, landmarks (header, navigation, main content, footer) and named buttons and links, so screen readers can follow them.', 'shevach-core' ),
			__( 'Text and controls meet the AA colour-contrast ratios.', 'shevach-core' ),
			__( 'Zoom is never blocked. Pages can be enlarged to 200% and are fully usable on mobile phones and tablets.', 'shevach-core' ),
			__( 'Images that carry information have a text alternative; decorative images are hidden from screen readers.', 'shevach-core' ),
			__( 'Form fields have accessible names, required fields are marked, and errors and confirmations are announced to screen readers.', 'shevach-core' ),
			__( 'Nothing moves or plays on its own. Carousels move only when asked, and animations are turned off when the device is set to reduce motion.', 'shevach-core' ),
			__( 'Dialogs such as the cart and the menu keep the keyboard focus inside them, close with the Escape key and return the focus to the button that opened them.', 'shevach-core' ),
			__( 'The site is available in English and in Hebrew, and every page declares its language and text direction.', 'shevach-core' ),
		);

		ob_start();
		?>
		<div class="a11y-statement">
			<p><?php esc_html_e( 'We see accessibility as part of good service. We want everyone, including people with disabilities, to be able to browse the site, find products and order independently, with dignity and with ease.', 'shevach-core' ); ?></p>

			<h2><?php esc_html_e( 'Accessibility level', 'shevach-core' ); ?></h2>
			<p><?php esc_html_e( 'The site was built to conform to Israeli Standard SI 5568, which is based on the Web Content Accessibility Guidelines (WCAG) 2.0, at level AA, as required by the Equal Rights for Persons with Disabilities (Service Accessibility Adjustments) Regulations, 2013. The site also follows the newer WCAG 2.2 guidelines at level AA.', 'shevach-core' ); ?></p>
			<p><?php esc_html_e( 'The site works with current versions of the common browsers (Chrome, Safari, Edge and Firefox) on computers and mobile phones, and with the screen readers built into them.', 'shevach-core' ); ?></p>

			<h2><?php esc_html_e( 'What we did to make the site accessible', 'shevach-core' ); ?></h2>
			<ul>
				<?php foreach ( $done as $item ) : ?>
					<li><?php echo esc_html( $item ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p><?php esc_html_e( 'The site is checked with automated tools (axe and Lighthouse) and by hand: keyboard-only use, 200% zoom and small screens. We repeat these checks whenever the site changes.', 'shevach-core' ); ?></p>

			<h2><?php esc_html_e( 'Parts that are not fully accessible', 'shevach-core' ); ?></h2>
			<?php if ( $limits ) : ?>
				<p><?php esc_html_e( 'Despite our efforts, these parts may not yet be fully accessible. We are working on them; until then, our team will gladly help by phone, email or WhatsApp:', 'shevach-core' ); ?></p>
				<ul>
					<?php foreach ( $limits as $item ) : ?>
						<li><?php echo esc_html( $item ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'We do not know of parts of the site that are not accessible. If you find one, please tell us and we will fix it.', 'shevach-core' ); ?></p>
			<?php endif; ?>

			<?php if ( $store ) : ?>
				<h2><?php esc_html_e( 'Accessibility at our store', 'shevach-core' ); ?></h2>
				<ul>
					<?php foreach ( $store as $item ) : ?>
						<li><?php echo esc_html( $item ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Contact the accessibility coordinator', 'shevach-core' ); ?></h2>
			<p><?php esc_html_e( 'Found an accessibility problem, or need help ordering? Contact us. To help us fix it quickly, please tell us which page it was on, what happened, and which device, browser and assistive technology you used. We will get back to you as soon as we can.', 'shevach-core' ); ?></p>
			<ul class="a11y-statement__contact">
				<?php if ( '' !== $name ) : ?>
					<li><?php esc_html_e( 'Accessibility coordinator:', 'shevach-core' ); ?> <?php echo esc_html( $name ); ?></li>
				<?php endif; ?>
				<?php if ( '' !== $phone ) : ?>
					<li><?php esc_html_e( 'Phone:', 'shevach-core' ); ?> <a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ); ?>" dir="ltr"><?php echo esc_html( $phone ); ?></a></li>
				<?php endif; ?>
				<?php if ( is_email( $email ) ) : ?>
					<li><?php esc_html_e( 'Email:', 'shevach-core' ); ?> <a href="mailto:<?php echo esc_attr( antispambot( $email ) ); ?>" dir="ltr"><?php echo esc_html( antispambot( $email ) ); ?></a></li>
				<?php endif; ?>
				<?php if ( '' !== $address ) : ?>
					<li><?php esc_html_e( 'Address:', 'shevach-core' ); ?> <?php echo esc_html( $address ); ?></li>
				<?php endif; ?>
			</ul>

			<?php if ( '' !== $updated ) : ?>
				<p class="a11y-statement__updated">
					<?php
					printf(
						/* translators: %s: date. */
						esc_html__( 'This statement was last updated on %s.', 'shevach-core' ),
						'<time datetime="' . esc_attr( $updated ) . '">' . esc_html( wp_date( 'j.n.Y', (int) strtotime( $updated . ' 12:00:00' ) ) ) . '</time>'
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
