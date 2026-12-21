<?php
/**
 * Site footer: contact details, contact form band, credit; floating cart; off-canvas menu.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_general = function_exists( 'shevach_theme_home_group' ) ? shevach_theme_home_group( 'general' ) : array();
$shevach_info    = static function ( string $key ): string {
	return function_exists( 'shevach_site_info' ) ? shevach_site_info( $key ) : '';
};
?>
		</main>
		<footer class="site-footer">
			<div class="footer-info">
				<div class="container footer-info__inner">
					<div class="footer-info__text">
						<?php shevach_theme_logo( false ); ?>
						<h2 class="footer-info__title"><?php esc_html_e( 'Let’s stay in touch', 'shevach-theme' ); ?></h2>
						<ul class="footer-info__list" role="list">
							<?php if ( $shevach_info( 'phone' ) ) : ?>
								<li><?php shevach_theme_phone_link( 'footer-info__link', 'phone-solid' ); ?></li>
							<?php endif; ?>
							<?php if ( $shevach_info( 'email' ) ) : ?>
								<li>
									<a class="footer-info__link" href="mailto:<?php echo esc_attr( antispambot( $shevach_info( 'email' ) ) ); ?>" dir="ltr">
										<?php echo shevach_theme_icon( 'at', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( antispambot( $shevach_info( 'email' ) ) ); ?></span>
									</a>
								</li>
							<?php endif; ?>
							<?php if ( $shevach_info( 'address' ) ) : ?>
								<li>
									<?php
									$shevach_map = $shevach_info( 'map_url' );
									printf(
										'<%1$s class="footer-info__link"%2$s>%3$s<span>%4$s</span>%5$s</%1$s>',
										$shevach_map ? 'a' : 'span',
										$shevach_map ? ' href="' . esc_url( $shevach_map ) . '" target="_blank" rel="noopener"' : '',
										shevach_theme_icon( 'pin', 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										esc_html( $shevach_info( 'address' ) ),
										$shevach_map ? '<span class="screen-reader-text"> ' . esc_html__( '(opens navigation in a new tab)', 'shevach-theme' ) . '</span>' : ''
									);
									?>
								</li>
							<?php endif; ?>
						</ul>
						<?php
						shevach_theme_menu(
							'footer',
							array(
								'menu_class' => 'footer-menu',
								'depth'      => 1,
							)
						);
						?>
					</div>
					<?php
					if ( ! empty( $shevach_general['footer_image'] ) ) {
						echo shevach_theme_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							(int) $shevach_general['footer_image'],
							'medium_large',
							array(
								'class'   => 'footer-info__art',
								'alt'     => '',
								'loading' => 'lazy',
								'sizes'   => '(max-width: 767px) 100vw, 305px',
							)
						);
					}
					?>
				</div>
			</div>

			<?php if ( function_exists( 'shevach_contact_form' ) ) : ?>
				<section class="footer-contact" id="contact" aria-labelledby="footer-contact-title">
					<div class="container footer-contact__inner">
						<h2 class="footer-contact__title" id="footer-contact-title"><?php esc_html_e( 'Contact Us', 'shevach-theme' ); ?></h2>
						<?php echo shevach_contact_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the plugin. ?>
					</div>
				</section>
			<?php endif; ?>

			<div class="footer-bottom">
				<a href="https://m-d.co.il/?utm_shevachfruitstore" target="_blank" rel="noopener"><?php esc_html_e( 'UX/UI & development by Multi Digital', 'shevach-theme' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'shevach-theme' ); ?></span></a>
			</div>
			<?php if ( class_exists( 'WooCommerce' ) && ! is_cart() && ! is_checkout() ) : ?>
				<a class="floating-cart" href="<?php echo esc_url( wc_get_cart_url() ); ?>" data-cart-link>
					<?php echo shevach_theme_icon( 'cart', 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Cart', 'shevach-theme' ); ?></span>
					<span class="cart-count" data-cart-count hidden></span>
				</a>
			<?php endif; ?>
			<?php
			/**
			 * Floating buttons inside the footer landmark (Shevach Core's WhatsApp button).
			 */
			do_action( 'shevach_floating_buttons' );
			if ( shevach_theme_a11y_toolbar_on() ) {
				get_template_part( 'template-parts/a11y-toolbar' );
			}
			?>
		</footer>
	</div>
	<?php get_template_part( 'template-parts/header/offcanvas' ); ?>
	<?php
	if ( class_exists( 'WooCommerce' ) && ! is_cart() && ! is_checkout() ) {
		get_template_part( 'template-parts/side-cart' );
	}
	?>
</div>
<?php wp_footer(); ?>
</body>
</html>
