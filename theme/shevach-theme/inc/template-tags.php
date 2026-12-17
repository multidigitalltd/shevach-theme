<?php
/**
 * Template tags.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

/**
 * Print the language switcher (only languages open to the current user are listed).
 */
function shevach_theme_language_switcher(): void {
	if ( ! function_exists( 'shevach_language_switcher_items' ) ) {
		return;
	}
	$items = shevach_language_switcher_items();
	if ( count( $items ) < 2 ) {
		return;
	}
	$flags = array(
		'en' => 'flag-us',
		'he' => 'flag-il',
	);
	echo '<nav class="lang-switch" aria-label="' . esc_attr__( 'Language', 'shevach-theme' ) . '"><ul role="list">';
	foreach ( $items as $item ) {
		printf(
			'<li><a href="%1$s" hreflang="%2$s" lang="%2$s"%3$s>%4$s<span aria-hidden="true">%5$s</span><span class="screen-reader-text">%6$s</span></a></li>',
			esc_url( $item['url'] ),
			esc_attr( $item['hreflang'] ),
			$item['current'] ? ' aria-current="true"' : '',
			isset( $flags[ $item['code'] ] ) ? '<svg class="lang-switch__flag" width="18" height="12" aria-hidden="true" focusable="false"><use href="#i-' . esc_attr( $flags[ $item['code'] ] ) . '"></use></svg>' : '',
			esc_html( $item['label'] ),
			esc_html( $item['name'] )
		);
	}
	echo '</ul></nav>';
}

/**
 * Print a nav menu for a base location, choosing the language twin automatically.
 *
 * @param string               $location Base location.
 * @param array<string, mixed> $args     wp_nav_menu() args.
 */
function shevach_theme_menu( string $location, array $args = array() ): void {
	$location = shevach_theme_menu_location( $location );
	if ( ! has_nav_menu( $location ) ) {
		return;
	}
	wp_nav_menu(
		array_merge(
			array(
				'theme_location' => $location,
				'container'      => false,
				'fallback_cb'    => false,
				'depth'          => 2,
			),
			$args
		)
	);
}

/**
 * Load many attachments (post + meta) in two queries before a template prints them.
 *
 * Without a persistent object cache each image would otherwise cost 2-3 queries.
 * Already cached IDs are skipped, so calling it twice is cheap.
 *
 * @param array<int, mixed> $ids Attachment IDs (empty values are ignored).
 */
function shevach_theme_prime_images( array $ids ): void {
	$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	if ( $ids ) {
		_prime_post_caches( $ids, false, true );
	}
}

/**
 * Load many products (post, meta, terms) and their main images in a few queries.
 *
 * @param array<int, mixed> $ids Product IDs.
 */
function shevach_theme_prime_products( array $ids ): void {
	$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	if ( ! $ids ) {
		return;
	}
	_prime_post_caches( $ids, true, true );
	shevach_theme_prime_images(
		array_map(
			static function ( int $id ): int {
				return (int) get_post_meta( $id, '_thumbnail_id', true );
			},
			$ids
		)
	);
}

/**
 * Image tag for an attachment, SVG included (core skips SVG in wp_get_attachment_image()).
 *
 * @param int                  $id    Attachment ID.
 * @param string               $size  Image size.
 * @param array<string, mixed> $attr  Attributes (width/height recommended for SVG).
 */
function shevach_theme_image( int $id, string $size = 'full', array $attr = array() ): string {
	if ( ! $id ) {
		return '';
	}
	if ( 'image/svg+xml' !== get_post_mime_type( $id ) ) {
		return wp_get_attachment_image( $id, $size, false, $attr );
	}
	$url = wp_get_attachment_url( $id );
	if ( ! $url ) {
		return '';
	}
	$attr = array_merge(
		array(
			'alt'      => '',
			'decoding' => 'async',
		),
		$attr,
		array( 'src' => $url )
	);
	$html = '<img';
	foreach ( $attr as $name => $value ) {
		if ( false === $value || null === $value ) {
			continue;
		}
		$html .= ' ' . esc_attr( $name ) . '="' . ( 'src' === $name ? esc_url( $value ) : esc_attr( (string) $value ) ) . '"';
	}
	return $html . ' />';
}

/**
 * Site logo: the Customizer logo, else the bundled one.
 *
 * @param bool $eager True in the header (above the fold: high priority); false in the footer (lazy).
 */
function shevach_theme_logo( bool $eager = true ): void {
	$id      = (int) get_theme_mod( 'custom_logo' );
	$name    = get_bloginfo( 'name' );
	$loading = $eager ? array( 'fetchpriority' => 'high' ) : array( 'loading' => 'lazy' );
	$img     = $id ? shevach_theme_image(
		$id,
		'full',
		array(
			'class'  => 'site-logo__img',
			'alt'    => $name,
			'width'  => 90,
			'height' => 61,
		) + $loading
	) : '';
	if ( ! $img ) {
		$img = sprintf(
			'<img class="site-logo__img" src="%s" alt="%s" width="90" height="61" %s />',
			esc_url( SHEVACH_THEME_URI . '/assets/images/logo.svg' ),
			esc_attr( $name ),
			$eager ? 'fetchpriority="high"' : 'loading="lazy"'
		);
	}
	printf(
		'<a class="site-logo" href="%s" rel="home"%s>%s</a>',
		esc_url( home_url( '/' ) ),
		is_front_page() ? ' aria-current="page"' : '',
		$img // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
	);
}

/**
 * Phone link from the plugin settings.
 *
 * @param string $class_name CSS class.
 * @param string $icon       Icon name.
 */
function shevach_theme_phone_link( string $class_name, string $icon = 'phone' ): void {
	$phone = function_exists( 'shevach_site_info' ) ? shevach_site_info( 'phone' ) : '';
	if ( '' === $phone ) {
		return;
	}
	printf(
		'<a class="%1$s" href="tel:%2$s" dir="ltr">%3$s<span>%4$s</span></a>',
		esc_attr( $class_name ),
		esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ),
		shevach_theme_icon( $icon, 20 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html( $phone )
	);
}

/**
 * Product search form (a real form: works without JavaScript).
 *
 * @param string $class_name CSS class.
 * @param string $label      Accessible name of the search landmark; give one when a page has two.
 */
function shevach_theme_search_form( string $class_name, string $label = '' ): void {
	$id = 'search-' . wp_unique_id();
	?>
	<form role="search" method="get" class="search-pill <?php echo esc_attr( $class_name ); ?>" action="<?php echo esc_url( home_url( '/' ) ); ?>"
		<?php if ( '' !== $label ) : ?>
			aria-label="<?php echo esc_attr( $label ); ?>"
		<?php endif; ?>
		<?php if ( function_exists( 'shevach_search_endpoint' ) && class_exists( 'WooCommerce' ) ) : ?>
			data-suggest="<?php echo esc_url( shevach_search_endpoint() ); ?>"
			data-label-results="<?php /* translators: %d: number of products */ echo esc_attr__( '%d products found. Use the arrow keys to browse.', 'shevach-theme' ); ?>"
			data-label-none="<?php esc_attr_e( 'No products found', 'shevach-theme' ); ?>"
			data-label-all="<?php esc_attr_e( 'Show all results', 'shevach-theme' ); ?>"
		<?php endif; ?>
	>
		<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Search products', 'shevach-theme' ); ?></label>
		<button type="submit" class="search-pill__submit">
			<?php echo shevach_theme_icon( 'search', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Search', 'shevach-theme' ); ?></span>
		</button>
		<input type="search" id="<?php echo esc_attr( $id ); ?>" name="s" class="search-pill__input" placeholder="<?php esc_attr_e( 'Search', 'shevach-theme' ); ?>" value="<?php echo esc_attr( get_search_query() ); ?>" autocomplete="off" enterkeyhint="search" />
		<?php if ( class_exists( 'WooCommerce' ) ) : ?>
			<input type="hidden" name="post_type" value="product" />
		<?php endif; ?>
	</form>
	<?php
}

/**
 * Wishlist and cart icons in the main bar.
 */
function shevach_theme_header_actions(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	echo '<div class="header-actions">';
	/**
	 * Wishlist page URL (the wishlist feature arrives with Shevach Core; empty = hidden).
	 *
	 * @param string $url URL.
	 */
	$wishlist = (string) apply_filters( 'shevach_wishlist_url', '' );
	if ( $wishlist ) {
		printf(
			'<a class="header-actions__btn" href="%1$s">%2$s<span class="screen-reader-text">%3$s</span></a>',
			esc_url( $wishlist ),
			shevach_theme_icon( 'heart', 24 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html__( 'Wishlist', 'shevach-theme' )
		);
	}
	printf(
		'<a class="header-actions__btn" href="%1$s" data-cart-link>%2$s<span class="screen-reader-text">%3$s</span><span class="cart-count" data-cart-count hidden></span></a>',
		esc_url( wc_get_cart_url() ),
		shevach_theme_icon( 'cart', 24 ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_html__( 'Cart', 'shevach-theme' )
	);
	echo '</div>';
}

/**
 * Section heading with the decorative icon.
 *
 * @param string $title Heading text.
 * @param string $id    Heading id (for aria-labelledby).
 * @param string $tag   h1|h2|h3.
 */
function shevach_theme_section_heading( string $title, string $id = '', string $tag = 'h2' ): void {
	$general = function_exists( 'shevach_theme_home_group' ) ? shevach_theme_home_group( 'general' ) : array();
	$icon    = ! empty( $general['heading_icon'] ) ? shevach_theme_image(
		(int) $general['heading_icon'],
		'thumbnail',
		array(
			'class'   => 'section-title__icon',
			'alt'     => '',
			'width'   => 34,
			'height'  => 34,
			'loading' => 'lazy',
		)
	) : '';
	$tag     = in_array( $tag, array( 'h1', 'h2', 'h3' ), true ) ? $tag : 'h2';
	printf(
		'<%1$s class="section-title"%2$s>%3$s<span>%4$s</span></%1$s>',
		tag_escape( $tag ),
		$id ? ' id="' . esc_attr( $id ) . '"' : '',
		$icon, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by shevach_theme_image().
		esc_html( $title )
	);
}
