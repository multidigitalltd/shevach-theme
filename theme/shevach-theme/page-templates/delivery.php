<?php
/**
 * Template Name: Delivery (areas and prices)
 *
 * The delivery areas from Settings > Shevach, with a search box; the delivery options and
 * prices from WooCommerce > Settings > Shipping; how an order reaches the customer; then the
 * page content (questions and answers, pickup details...). Each part is left out when empty.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_areas = function_exists( 'shevach_delivery_areas' ) ? shevach_delivery_areas() : array();
$shevach_zones = function_exists( 'shevach_theme_delivery_zones' ) ? shevach_theme_delivery_zones() : array();
$shevach_phone = function_exists( 'shevach_site_info' ) ? shevach_site_info( 'phone' ) : '';
$shevach_steps = array(
	array( __( 'Fill your cart', 'shevach-theme' ), __( 'Choose fresh produce and groceries from the shop.', 'shevach-theme' ) ),
	array( __( 'Pick a delivery time', 'shevach-theme' ), __( 'At checkout, enter your address and choose a time that suits you.', 'shevach-theme' ) ),
	array( __( 'We prepare your order', 'shevach-theme' ), __( 'Your order is picked and packed fresh. You get a confirmation by email.', 'shevach-theme' ) ),
	array( __( 'Delivered to your door', 'shevach-theme' ), __( 'Your order arrives at the time you chose.', 'shevach-theme' ) ),
);

get_header();
while ( have_posts() ) :
	the_post();
	$shevach_lang = shevach_theme_content_lang( get_the_ID() );
	?>
	<article id="post-<?php the_ID(); ?>" <?php post_class( 'delivery-page container' ); ?>>
		<h1 class="page-title delivery-page__title"><?php the_title(); ?></h1>

		<?php if ( $shevach_areas ) : ?>
			<section class="delivery-areas" aria-labelledby="delivery-areas-title">
				<h2 id="delivery-areas-title"><?php esc_html_e( 'Where we deliver', 'shevach-theme' ); ?></h2>
				<?php
				/* translators: %s: the matching delivery area. */
				$shevach_one = __( 'Good news: we deliver to %s.', 'shevach-theme' );
				/* translators: %d: number of matching delivery areas (two or more). */
				$shevach_many = __( '%d matching areas.', 'shevach-theme' );
				?>
				<div class="delivery-check" data-delivery-check hidden
					data-msg-none="<?php esc_attr_e( 'No matching area. Contact us and we will check whether we can deliver to you.', 'shevach-theme' ); ?>"
					data-msg-one="<?php echo esc_attr( $shevach_one ); ?>"
					data-msg-many="<?php echo esc_attr( $shevach_many ); ?>">
					<label for="delivery-search"><?php esc_html_e( 'Check your neighborhood', 'shevach-theme' ); ?></label>
					<input type="search" id="delivery-search" autocomplete="off" spellcheck="false" aria-describedby="delivery-result" aria-controls="delivery-area-list" />
					<p id="delivery-result" class="delivery-check__result" role="status"></p>
				</div>
				<?php
				// Show the box while the page is drawn: revealed later by the deferred script, it
				// pushed the list down (CLS). Without JavaScript it stays hidden, as before.
				wp_print_inline_script_tag( "document.querySelector('[data-delivery-check]').hidden=false;" );
				?>
				<ul id="delivery-area-list" class="delivery-areas__list" role="list">
					<?php foreach ( $shevach_areas as $shevach_area ) : ?>
						<li><?php echo shevach_theme_delivery_area( $shevach_area ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper. ?></li>
					<?php endforeach; ?>
				</ul>
				<p class="delivery-areas__missing">
					<?php esc_html_e( 'Not on the list?', 'shevach-theme' ); ?>
					<?php if ( $shevach_phone ) : ?>
						<?php
						printf(
							/* translators: %s: phone number link */
							esc_html__( 'Call us at %s and we will check.', 'shevach-theme' ),
							'<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $shevach_phone ) ) . '" dir="ltr">' . esc_html( $shevach_phone ) . '</a>'
						);
						?>
					<?php else : ?>
						<?php esc_html_e( 'Contact us and we will check.', 'shevach-theme' ); ?>
					<?php endif; ?>
				</p>
			</section>
		<?php endif; ?>

		<?php if ( $shevach_zones ) : ?>
			<section class="delivery-options" aria-labelledby="delivery-options-title">
				<h2 id="delivery-options-title"><?php esc_html_e( 'Delivery options and prices', 'shevach-theme' ); ?></h2>
				<?php foreach ( $shevach_zones as $shevach_zone ) : ?>
					<?php if ( count( $shevach_zones ) > 1 ) : ?>
						<h3><?php echo esc_html( $shevach_zone['name'] ); ?></h3>
					<?php endif; ?>
					<ul class="delivery-options__list" role="list">
						<?php foreach ( $shevach_zone['methods'] as $shevach_method ) : ?>
							<li class="delivery-option">
								<span class="delivery-option__title"><?php echo esc_html( $shevach_method['title'] ); ?></span>
								<span class="delivery-option__price"><?php echo wp_kses_post( $shevach_method['price'] ); ?></span>
								<?php if ( $shevach_method['note'] ) : ?>
									<span class="delivery-option__note"><?php echo esc_html( $shevach_method['note'] ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endforeach; ?>
				<p class="delivery-options__more"><?php esc_html_e( 'The final cost is shown at checkout, before you pay.', 'shevach-theme' ); ?></p>
			</section>
		<?php endif; ?>

		<section class="delivery-steps" aria-labelledby="delivery-steps-title">
			<h2 id="delivery-steps-title"><?php esc_html_e( 'How it works', 'shevach-theme' ); ?></h2>
			<ol class="delivery-steps__list" role="list">
				<?php foreach ( $shevach_steps as $shevach_step ) : ?>
					<li class="delivery-step">
						<h3 class="delivery-step__title"><?php echo esc_html( $shevach_step[0] ); ?></h3>
						<p><?php echo esc_html( $shevach_step[1] ); ?></p>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>

		<?php if ( '' !== trim( (string) get_the_content() ) ) : ?>
			<div class="entry-content delivery-page__content"<?php echo $shevach_lang; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr(). ?>>
				<?php the_content(); ?>
			</div>
		<?php endif; ?>
	</article>
	<?php
endwhile;
get_footer();
