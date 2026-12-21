<?php
/**
 * Homepage banners: main slider + two side banners.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_slides = shevach_theme_home_items( 'hero' );
$shevach_promos = shevach_theme_home_items( 'promos' );
if ( ! $shevach_slides && ! $shevach_promos ) {
	return;
}

/**
 * Print one banner.
 *
 * @param array<string, mixed> $item    Banner.
 * @param string               $variant slide|promo.
 * @param bool                 $first   Whether this is the LCP image.
 */
$shevach_banner = static function ( array $item, string $variant, bool $first ): void {
	$style = '';
	if ( ! empty( $item['bg'] ) ) {
		$style .= '--banner-bg:' . $item['bg'] . ';';
	}
	if ( ! empty( $item['color'] ) ) {
		$style .= '--banner-fg:' . $item['color'] . ';';
	}
	$link   = shevach_theme_item_link( $item );
	$title  = shevach_theme_text( $item, 'title' );
	$text   = shevach_theme_text( $item, 'text' );
	$button = shevach_theme_text( $item, 'button' );
	?>
	<div class="banner banner--<?php echo esc_attr( $variant ); ?>"<?php echo $style ? ' style="' . esc_attr( $style ) . '"' : ''; ?>>
		<div class="banner__text">
			<?php if ( $title ) : ?>
				<h2 class="banner__title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>
			<?php if ( $text ) : ?>
				<p class="banner__desc"><?php echo esc_html( $text ); ?></p>
			<?php endif; ?>
		</div>
		<div class="banner__media">
			<?php
			if ( ! empty( $item['image'] ) ) {
				echo shevach_theme_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					(int) $item['image'],
					'medium_large',
					array(
						'class'         => 'banner__img',
						'alt'           => '',
						'loading'       => $first ? false : 'lazy',
						'fetchpriority' => $first ? 'high' : false,
						'sizes'         => 'slide' === $variant ? '(max-width: 767px) 90vw, 360px' : '(max-width: 767px) 45vw, 200px',
					)
				);
			}
			?>
		</div>
		<?php if ( $link && $button ) : ?>
			<a class="banner__btn" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $button ); ?></a>
		<?php endif; ?>
	</div>
	<?php
};
?>
<section class="home-banners container" aria-label="<?php esc_attr_e( 'Featured', 'shevach-theme' ); ?>">
	<?php if ( $shevach_slides ) : ?>
		<div class="hero" data-carousel>
			<div class="hero__track" data-carousel-track tabindex="-1">
				<?php foreach ( $shevach_slides as $shevach_i => $shevach_slide ) : ?>
					<div class="hero__slide" data-carousel-item id="hero-slide-<?php echo (int) $shevach_i; ?>"
						role="group" aria-roledescription="<?php esc_attr_e( 'slide', 'shevach-theme' ); ?>"
						aria-label="<?php echo esc_attr( sprintf( /* translators: 1: slide number, 2: total */ __( '%1$d of %2$d', 'shevach-theme' ), $shevach_i + 1, count( $shevach_slides ) ) ); ?>">
						<?php $shevach_banner( $shevach_slide, 'slide', 0 === $shevach_i ); ?>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( count( $shevach_slides ) > 1 ) : ?>
				<div class="hero__dots" data-carousel-dots>
					<?php foreach ( $shevach_slides as $shevach_i => $shevach_slide ) : ?>
						<button type="button" class="hero__dot" data-carousel-dot="<?php echo (int) $shevach_i; ?>" aria-controls="hero-slide-<?php echo (int) $shevach_i; ?>"<?php echo 0 === $shevach_i ? ' aria-current="true"' : ''; ?>>
							<span class="screen-reader-text">
								<?php
								/* translators: %d: slide number */
								printf( esc_html__( 'Show slide %d', 'shevach-theme' ), (int) $shevach_i + 1 );
								?>
							</span>
						</button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<?php foreach ( $shevach_promos as $shevach_promo ) : ?>
		<?php $shevach_banner( $shevach_promo, 'promo', false ); ?>
	<?php endforeach; ?>
</section>
