<?php
/**
 * Popular categories: two cards with an image and category links.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_group = shevach_theme_home_group( 'popular' );
$shevach_cards = shevach_theme_home_items( 'popular' );
if ( ! $shevach_cards ) {
	return;
}
$shevach_title = shevach_theme_text( $shevach_group, 'title' );
?>
<section class="popular container" aria-labelledby="popular-title">
	<?php shevach_theme_section_heading( $shevach_title ? $shevach_title : __( 'Popular Categories', 'shevach-theme' ), 'popular-title' ); ?>
	<div class="popular__grid">
		<?php foreach ( $shevach_cards as $shevach_card ) : ?>
			<?php
			$shevach_term = ! empty( $shevach_card['term'] ) ? get_term( (int) $shevach_card['term'], 'product_cat' ) : null;
			if ( ! $shevach_term instanceof WP_Term ) {
				continue;
			}
			?>
			<div class="popular__card">
				<div class="popular__media"<?php echo ! empty( $shevach_card['bg'] ) ? ' style="' . esc_attr( '--popular-bg:' . $shevach_card['bg'] ) . '"' : ''; ?>>
					<?php
					if ( ! empty( $shevach_card['image'] ) ) {
						echo shevach_theme_image( (int) $shevach_card['image'], 'medium', array( 'alt' => '', 'loading' => 'lazy', 'class' => 'popular__img' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
					}
					?>
				</div>
				<div class="popular__body">
					<h3 class="popular__title"><a href="<?php echo esc_url( (string) get_term_link( $shevach_term ) ); ?>"><?php echo esc_html( $shevach_term->name ); ?></a></h3>
					<ul class="popular__links" role="list">
						<?php
						for ( $shevach_i = 1; $shevach_i <= 6; $shevach_i++ ) {
							$shevach_link = ! empty( $shevach_card[ 'link' . $shevach_i ] ) ? get_term( (int) $shevach_card[ 'link' . $shevach_i ], 'product_cat' ) : null;
							if ( $shevach_link instanceof WP_Term ) {
								printf(
									'<li><a href="%s">%s <span aria-hidden="true">&gt;</span></a></li>',
									esc_url( (string) get_term_link( $shevach_link ) ),
									esc_html( $shevach_link->name )
								);
							}
						}
						?>
					</ul>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</section>
