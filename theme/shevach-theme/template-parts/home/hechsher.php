<?php
/**
 * Hechsher (kashrut certification) box.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_group = shevach_theme_home_group( 'hechsher' );
$shevach_title = shevach_theme_text( $shevach_group, 'title' );
$shevach_logos = shevach_theme_home_items( 'hechsher' );
if ( ! $shevach_title && ! $shevach_logos ) {
	return;
}
?>
<section class="hechsher container" aria-labelledby="hechsher-title">
	<div class="hechsher__box">
		<div class="hechsher__text">
			<h2 class="hechsher__title" id="hechsher-title"><?php echo esc_html( $shevach_title ); ?></h2>
			<p class="hechsher__desc"><?php echo esc_html( shevach_theme_text( $shevach_group, 'text' ) ); ?></p>
		</div>
		<?php if ( $shevach_logos ) : ?>
			<ul class="hechsher__logos" role="list">
				<?php foreach ( $shevach_logos as $shevach_logo ) : ?>
					<li>
						<?php
						echo shevach_theme_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							(int) $shevach_logo['image'],
							'medium',
							array(
								'alt'     => shevach_theme_text( $shevach_logo, 'alt' ),
								'loading' => 'lazy',
								'class'   => 'hechsher__logo',
							)
						);
						?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</section>
