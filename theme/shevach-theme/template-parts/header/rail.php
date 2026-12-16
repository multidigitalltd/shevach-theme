<?php
/**
 * Desktop side rail: menu toggle + category icons.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_rail = shevach_theme_rail_items();
?>
<nav class="rail" aria-label="<?php esc_attr_e( 'Shop by category', 'shevach-theme' ); ?>">
	<button type="button" class="rail__toggle" data-offcanvas-open="categories" aria-haspopup="dialog" aria-controls="offcanvas" aria-expanded="false">
		<?php echo shevach_theme_icon( 'menu', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span class="screen-reader-text"><?php esc_html_e( 'All categories', 'shevach-theme' ); ?></span>
	</button>
	<?php if ( $shevach_rail ) : ?>
		<ul class="rail__list" role="list">
			<?php foreach ( $shevach_rail as $shevach_item ) : ?>
				<li>
					<a class="rail__link" href="<?php echo esc_url( $shevach_item['url'] ); ?>" data-tip="<?php echo esc_attr( $shevach_item['name'] ); ?>">
						<?php
						echo shevach_theme_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							$shevach_item['icon'],
							'thumbnail',
							array(
								'class'    => 'rail__icon',
								'alt'      => '',
								'width'    => 40,
								'height'   => 40,
								'loading'  => 'lazy',
								'decoding' => 'async',
							)
						);
						?>
						<span class="screen-reader-text"><?php echo esc_html( $shevach_item['name'] ); ?></span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</nav>
