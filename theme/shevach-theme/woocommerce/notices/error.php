<?php
/**
 * Error messages: WooCommerce's own template, with role="alert" on a wrapper rather than on
 * the list (on the list it takes the list semantics away: axe "listitem", WCAG 1.3.1).
 *
 * Override of woocommerce/templates/notices/error.php.
 *
 * @package Shevach\Theme
 * @version 8.6.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! $notices ) {
	return;
}
?>
<div class="woocommerce-error" role="alert">
	<ul class="woocommerce-error__list">
		<?php foreach ( $notices as $notice ) : // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce template variable. ?>
			<li<?php echo wc_get_notice_data_attr( $notice ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's escaped data attributes. ?>>
				<?php echo wc_kses_notice( $notice['notice'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's notice sanitizer. ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
