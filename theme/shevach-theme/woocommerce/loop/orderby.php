<?php
/**
 * Catalog sorting. Submits on change with JS (shop.js); a button submits without JS.
 *
 * @package Shevach\Theme
 * @version 9.7.0
 */

defined( 'ABSPATH' ) || exit;

$shevach_id = 'orderby-' . wp_unique_id();
?>
<form class="woocommerce-ordering" method="get" data-orderby>
	<label class="screen-reader-text" for="<?php echo esc_attr( $shevach_id ); ?>"><?php esc_html_e( 'Sort products', 'shevach-theme' ); ?></label>
	<span class="select">
		<select name="orderby" class="orderby" id="<?php echo esc_attr( $shevach_id ); ?>">
			<?php foreach ( $catalog_orderby_options as $shevach_value => $shevach_name ) : ?>
				<option value="<?php echo esc_attr( $shevach_value ); ?>" <?php selected( $orderby, $shevach_value ); ?>><?php echo esc_html( $shevach_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php echo shevach_theme_icon( 'chevron-down', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
	</span>
	<input type="hidden" name="paged" value="1" />
	<?php
	// Tracking tags stay out of the cached form (see shevach_request_tracking_params()).
	$shevach_skip = array( 'orderby', 'submit', 'paged', 'product-page' );
	if ( function_exists( 'shevach_request_tracking_params' ) ) {
		$shevach_skip = array_merge( $shevach_skip, shevach_request_tracking_params() );
	}
	wc_query_string_form_fields( null, $shevach_skip );
	?>
	<button type="submit" class="woocommerce-ordering__submit no-js-only"><?php esc_html_e( 'Sort', 'shevach-theme' ); ?></button>
</form>
