<?php
/**
 * Product gallery: one main image in a white box, thumbnails below as buttons.
 *
 * No slider, zoom or lightbox scripts: product.js swaps the main image (thumbnails and
 * variation images). The main image is the page's LCP element, so it is never lazy.
 *
 * @package Shevach\Theme
 * @version 11.1.0
 */

defined( 'ABSPATH' ) || exit;

global $product;

$shevach_main_id = (int) $product->get_image_id();
$shevach_ids     = array_values( array_unique( array_filter( array_merge( array( $shevach_main_id ), array_map( 'intval', $product->get_gallery_image_ids() ) ) ) ) );
$shevach_name    = $product->get_name();
$shevach_sizes   = '(max-width: 767px) calc(100vw - 40px), 480px';
?>
<div class="product-gallery woocommerce-product-gallery images" data-gallery>
	<div class="product-gallery__main">
		<?php
		if ( $shevach_main_id ) {
			echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup.
				$shevach_main_id,
				'woocommerce_single',
				false,
				array(
					'class'             => 'product-gallery__img wp-post-image',
					'alt'               => trim( (string) get_post_meta( $shevach_main_id, '_wp_attachment_image_alt', true ) ) ? trim( (string) get_post_meta( $shevach_main_id, '_wp_attachment_image_alt', true ) ) : $shevach_name,
					'loading'           => 'eager',
					'fetchpriority'     => 'high',
					'decoding'          => 'async',
					'sizes'             => $shevach_sizes,
					'data-gallery-main' => '',
					'data-image-id'     => (string) $shevach_main_id,
				)
			);
		} else {
			echo wc_placeholder_img( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup.
				'woocommerce_single',
				array(
					'class'             => 'product-gallery__img',
					'data-gallery-main' => '',
				)
			);
		}
		if ( $product->is_on_sale() ) {
			echo '<span class="product-gallery__badge onsale">' . esc_html__( 'Sale', 'shevach-theme' ) . '</span>';
		} elseif ( ! $product->is_in_stock() ) {
			echo '<span class="product-gallery__badge">' . esc_html__( 'Sold out', 'shevach-theme' ) . '</span>';
		}
		?>
	</div>
	<?php if ( count( $shevach_ids ) > 1 ) : ?>
		<ul class="product-gallery__thumbs" role="list">
			<?php
			foreach ( $shevach_ids as $shevach_index => $shevach_id ) :
				$shevach_full = wp_get_attachment_image_src( $shevach_id, 'woocommerce_single' );
				if ( ! $shevach_full ) {
					continue;
				}
				?>
				<li>
					<button type="button" class="product-gallery__thumb" data-gallery-thumb
						data-src="<?php echo esc_url( $shevach_full[0] ); ?>"
						data-srcset="<?php echo esc_attr( (string) wp_get_attachment_image_srcset( $shevach_id, 'woocommerce_single' ) ); ?>"
						aria-pressed="<?php echo 0 === $shevach_index ? 'true' : 'false'; ?>">
						<?php
						echo wp_get_attachment_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup.
							$shevach_id,
							'woocommerce_gallery_thumbnail',
							false,
							array(
								'alt'     => '',
								'loading' => 'lazy',
							)
						);
						?>
						<span class="screen-reader-text">
							<?php
							/* translators: 1: image number, 2: number of images */
							printf( esc_html__( 'Show image %1$d of %2$d', 'shevach-theme' ), (int) $shevach_index + 1, (int) count( $shevach_ids ) );
							?>
						</span>
					</button>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php
	/** This action is documented in woocommerce/templates/single-product/product-image.php */
	do_action( 'woocommerce_product_thumbnails' );
	?>
</div>
