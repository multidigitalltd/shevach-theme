<?php
/**
 * Off-canvas menu (native <dialog>: focus trap and Esc come for free).
 *
 * Two tabs: the information menu and the categories tree.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_tree = shevach_theme_category_tree();
?>
<dialog id="offcanvas" class="offcanvas" aria-label="<?php esc_attr_e( 'Menu', 'shevach-theme' ); ?>">
	<div class="offcanvas__head">
		<div class="offcanvas__tabs" role="tablist">
			<button type="button" role="tab" id="oc-tab-categories" aria-controls="oc-panel-categories" aria-selected="true"><?php esc_html_e( 'Categories', 'shevach-theme' ); ?></button>
			<button type="button" role="tab" id="oc-tab-menu" aria-controls="oc-panel-menu" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Menu', 'shevach-theme' ); ?></button>
		</div>
		<button type="button" class="offcanvas__close" data-offcanvas-close>
			<?php echo shevach_theme_icon( 'close', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Close menu', 'shevach-theme' ); ?></span>
		</button>
	</div>

	<div class="offcanvas__panel" role="tabpanel" id="oc-panel-categories" aria-labelledby="oc-tab-categories">
		<ul class="oc-cats" role="list">
			<?php foreach ( $shevach_tree as $shevach_i => $shevach_cat ) : ?>
				<li class="oc-cats__item">
					<div class="oc-cats__row">
						<a href="<?php echo esc_url( $shevach_cat['url'] ); ?>" class="oc-cats__link">
							<?php
							$shevach_img = $shevach_cat['icon'] ? $shevach_cat['icon'] : $shevach_cat['thumb'];
							if ( $shevach_img ) {
								echo shevach_theme_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									$shevach_img,
									'thumbnail',
									array(
										'class'   => 'oc-cats__img',
										'alt'     => '',
										'width'   => 32,
										'height'  => 32,
										'loading' => 'lazy',
									)
								);
							}
							echo esc_html( $shevach_cat['name'] );
							?>
						</a>
						<?php if ( $shevach_cat['children'] ) : ?>
							<button type="button" class="oc-cats__toggle" aria-expanded="false" aria-controls="oc-sub-<?php echo (int) $shevach_i; ?>">
								<?php echo shevach_theme_icon( 'chevron-down', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span class="screen-reader-text">
									<?php
									/* translators: %s: category name */
									printf( esc_html__( 'Show subcategories of %s', 'shevach-theme' ), esc_html( $shevach_cat['name'] ) );
									?>
								</span>
							</button>
						<?php endif; ?>
					</div>
					<?php if ( $shevach_cat['children'] ) : ?>
						<ul class="oc-cats__sub" id="oc-sub-<?php echo (int) $shevach_i; ?>" role="list" hidden>
							<?php foreach ( $shevach_cat['children'] as $shevach_child ) : ?>
								<li>
									<a href="<?php echo esc_url( $shevach_child['url'] ); ?>">
										<?php
										if ( $shevach_child['thumb'] ) {
											echo shevach_theme_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
												$shevach_child['thumb'],
												'thumbnail',
												array(
													'class' => 'oc-cats__thumb',
													'alt' => '',
													'width' => 45,
													'height' => 45,
													'loading' => 'lazy',
												)
											);
										}
										echo esc_html( $shevach_child['name'] );
										?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>

	<div class="offcanvas__panel" role="tabpanel" id="oc-panel-menu" aria-labelledby="oc-tab-menu" hidden>
		<?php
		shevach_theme_menu(
			'top',
			array(
				'menu_class' => 'oc-menu',
				'depth'      => 2,
			)
		);
		// The header's wishlist icon is desktop-only: mobile reaches the wishlist here.
		$shevach_wishlist = (string) apply_filters( 'shevach_wishlist_url', '' );
		if ( $shevach_wishlist ) {
			printf(
				'<a class="oc-wishlist" href="%1$s">%2$s%3$s</a>',
				esc_url( $shevach_wishlist ),
				shevach_theme_icon( 'heart', 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html__( 'Wishlist', 'shevach-theme' )
			);
		}
		?>
		<?php shevach_theme_phone_link( 'oc-phone' ); ?>
	</div>
</dialog>
