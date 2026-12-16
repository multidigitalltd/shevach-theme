<?php
/**
 * "Our difference" cards.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_group = shevach_theme_home_group( 'difference' );
$shevach_cards = shevach_theme_home_items( 'difference' );
if ( ! $shevach_cards ) {
	return;
}
$shevach_bg = ! empty( $shevach_group['bg'] ) ? wp_get_attachment_image_url( (int) $shevach_group['bg'], 'full' ) : '';
?>
<section class="difference" aria-labelledby="difference-title"<?php echo $shevach_bg ? ' style="' . esc_attr( '--difference-shape:url("' . esc_url( $shevach_bg ) . '")' ) . '"' : ''; ?>>
	<div class="container">
		<h2 class="section-title" id="difference-title"><?php echo esc_html( shevach_theme_text( $shevach_group, 'title' ) ); ?></h2>
		<ul class="difference__grid" role="list">
			<?php foreach ( $shevach_cards as $shevach_card ) : ?>
				<li class="difference__card">
					<?php
					if ( ! empty( $shevach_card['icon'] ) ) {
						echo shevach_theme_image( (int) $shevach_card['icon'], 'thumbnail', array( 'class' => 'difference__icon', 'alt' => '', 'width' => 46, 'height' => 46, 'loading' => 'lazy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					}
					?>
					<h3 class="difference__title"><?php echo esc_html( shevach_theme_text( $shevach_card, 'title' ) ); ?></h3>
					<p class="difference__text"><?php echo esc_html( shevach_theme_text( $shevach_card, 'text' ) ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
