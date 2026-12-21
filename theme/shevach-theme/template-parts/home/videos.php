<?php
/**
 * Video carousel. YouTube loads only after a click (lite facade, privacy-enhanced domain).
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_group  = shevach_theme_home_group( 'videos' );
$shevach_videos = array();
foreach ( shevach_theme_home_items( 'videos' ) as $shevach_item ) {
	if ( preg_match( '~(?:youtu\.be/|v=|/shorts/|/embed/)([A-Za-z0-9_-]{11})~', (string) $shevach_item['youtube'], $shevach_m ) ) {
		$shevach_item['id'] = $shevach_m[1];
		$shevach_videos[]   = $shevach_item;
	}
}
if ( ! $shevach_videos ) {
	return;
}
$shevach_title = shevach_theme_text( $shevach_group, 'title' );
?>
<section class="videos container" aria-labelledby="videos-title" data-carousel>
	<h2 class="<?php echo $shevach_title ? 'section-title' : 'screen-reader-text'; ?>" id="videos-title"><?php echo esc_html( $shevach_title ? $shevach_title : __( 'Videos', 'shevach-theme' ) ); ?></h2>
	<div class="videos__frame">
		<button type="button" class="carousel-arrow carousel-arrow--prev" data-carousel-prev>
			<?php echo shevach_theme_icon( is_rtl() ? 'chevron-right' : 'chevron-left', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Previous videos', 'shevach-theme' ); ?></span>
		</button>
		<ul class="videos__track" role="list" data-carousel-track>
			<?php foreach ( $shevach_videos as $shevach_i => $shevach_video ) : ?>
				<?php
				$shevach_label = shevach_theme_text( $shevach_video, 'title' );
				/* translators: %d: video number */
				$shevach_label = $shevach_label ? $shevach_label : sprintf( __( 'Video %d', 'shevach-theme' ), $shevach_i + 1 );
				?>
				<li class="videos__item" data-carousel-item<?php echo ! empty( $shevach_video['bg'] ) ? ' style="' . esc_attr( '--video-bg:' . $shevach_video['bg'] ) . '"' : ''; ?>>
					<button type="button" class="yt-facade" data-yt="<?php echo esc_attr( $shevach_video['id'] ); ?>" data-yt-title="<?php echo esc_attr( $shevach_label ); ?>">
						<img src="<?php echo esc_url( 'https://i.ytimg.com/vi/' . $shevach_video['id'] . '/hqdefault.jpg' ); ?>" alt="" width="480" height="360" loading="lazy" decoding="async" />
						<span class="yt-facade__play"><?php echo shevach_theme_icon( 'play', 32 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="screen-reader-text">
							<?php
							/* translators: %s: video title */
							printf( esc_html__( 'Play video: %s', 'shevach-theme' ), esc_html( $shevach_label ) );
							?>
						</span>
					</button>
				</li>
			<?php endforeach; ?>
		</ul>
		<button type="button" class="carousel-arrow carousel-arrow--next" data-carousel-next>
			<?php echo shevach_theme_icon( is_rtl() ? 'chevron-left' : 'chevron-right', 28 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Next videos', 'shevach-theme' ); ?></span>
		</button>
	</div>
</section>
