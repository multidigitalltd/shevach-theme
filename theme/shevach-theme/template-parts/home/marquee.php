<?php
/**
 * Scrolling benefits strip. Pausable (WCAG 2.2.2), static with reduced motion.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_items = shevach_theme_home_items( 'marquee' );
if ( ! $shevach_items ) {
	return;
}

$shevach_list = static function ( array $items, bool $is_clone ): void {
	printf( '<ul class="marquee__list" role="list"%s>', $is_clone ? ' aria-hidden="true"' : '' );
	foreach ( $items as $item ) {
		echo '<li class="marquee__item">';
		if ( ! empty( $item['icon'] ) ) {
			echo shevach_theme_image( (int) $item['icon'], 'thumbnail', array( 'alt' => '', 'width' => 24, 'height' => 24, 'loading' => 'lazy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
		echo '<span>' . esc_html( shevach_theme_text( $item, 'text' ) ) . '</span></li>';
	}
	echo '</ul>';
};
?>
<section class="marquee container" aria-label="<?php esc_attr_e( 'Why shop with us', 'shevach-theme' ); ?>" data-marquee>
	<div class="marquee__viewport">
		<div class="marquee__track">
			<?php
			$shevach_list( $shevach_items, false );
			$shevach_list( $shevach_items, true );
			?>
		</div>
	</div>
	<button type="button" class="marquee__toggle" data-marquee-toggle aria-pressed="false" data-label-play="<?php esc_attr_e( 'Play scrolling', 'shevach-theme' ); ?>" hidden>
		<?php echo shevach_theme_icon( 'pause', 16, 'is-pause' ) . shevach_theme_icon( 'play', 16, 'is-play' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span class="screen-reader-text"><?php esc_html_e( 'Pause scrolling', 'shevach-theme' ); ?></span>
	</button>
</section>
