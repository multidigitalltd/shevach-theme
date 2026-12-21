<?php
/**
 * Template Name: Contact page
 *
 * Contact form (with a message box and a separate marketing opt-in) beside the opening
 * hours and contact details from Settings > Shevach. The page content, if any, follows.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_info  = static function ( string $key ): string {
	return function_exists( 'shevach_site_info' ) ? shevach_site_info( $key ) : '';
};
$shevach_hours = function_exists( 'shevach_opening_hours' ) ? shevach_opening_hours() : array();

get_header();
while ( have_posts() ) :
	the_post();
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'contact-page container' ); ?>>
		<div class="contact-page__form" id="contact-page">
			<h1 class="contact-page__title"><?php the_title(); ?></h1>
			<?php
			if ( function_exists( 'shevach_contact_form' ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the plugin.
				echo shevach_contact_form(
					array(
						'phone'     => false,
						'message'   => true,
						'marketing' => true,
						'anchor'    => 'contact-page',
					)
				);
			}
			?>
		</div>
		<div class="contact-page__info">
			<?php if ( $shevach_hours ) : ?>
				<h2><?php esc_html_e( 'Opening hours', 'shevach-theme' ); ?></h2>
				<ul class="contact-page__list" role="list">
					<?php foreach ( $shevach_hours as $shevach_row ) : ?>
						<li><?php echo esc_html( $shevach_row ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<h2><?php esc_html_e( 'Address', 'shevach-theme' ); ?></h2>
			<ul class="contact-page__list" role="list">
				<?php if ( $shevach_info( 'address' ) ) : ?>
					<li>
						<?php if ( $shevach_info( 'map_url' ) ) : ?>
							<a href="<?php echo esc_url( $shevach_info( 'map_url' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $shevach_info( 'address' ) ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens navigation in a new tab)', 'shevach-theme' ); ?></span></a>
						<?php else : ?>
							<?php echo esc_html( $shevach_info( 'address' ) ); ?>
						<?php endif; ?>
					</li>
				<?php endif; ?>
				<?php if ( $shevach_info( 'email' ) ) : ?>
					<li><a href="mailto:<?php echo esc_attr( antispambot( $shevach_info( 'email' ) ) ); ?>" dir="ltr"><?php echo esc_html( antispambot( $shevach_info( 'email' ) ) ); ?></a></li>
				<?php endif; ?>
				<?php foreach ( array( 'mobile', 'phone' ) as $shevach_key ) : ?>
					<?php if ( $shevach_info( $shevach_key ) ) : ?>
						<li><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $shevach_info( $shevach_key ) ) ); ?>" dir="ltr"><?php echo esc_html( $shevach_info( $shevach_key ) ); ?></a></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php if ( '' !== trim( (string) get_the_content() ) ) : ?>
			<div class="entry-content contact-page__content">
				<?php the_content(); ?>
			</div>
		<?php endif; ?>
	</article>
	<?php
endwhile;
get_footer();
