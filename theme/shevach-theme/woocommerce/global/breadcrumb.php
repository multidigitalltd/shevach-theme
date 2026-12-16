<?php
/**
 * Breadcrumb: "Home / Category / Product", the current page marked with aria-current.
 *
 * @package Shevach\Theme
 * @version 2.3.0
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $breadcrumb ) ) {
	return;
}

echo $wrap_before; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- set in inc/shop.php.

$shevach_last = count( $breadcrumb ) - 1;
foreach ( $breadcrumb as $shevach_key => $shevach_crumb ) {
	$shevach_label = esc_html( wp_strip_all_tags( html_entity_decode( (string) $shevach_crumb[0], ENT_QUOTES, 'UTF-8' ) ) );
	if ( $shevach_key === $shevach_last ) {
		echo '<span class="breadcrumb__current" aria-current="page">' . $shevach_label . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	} elseif ( ! empty( $shevach_crumb[1] ) ) {
		echo '<a href="' . esc_url( $shevach_crumb[1] ) . '">' . $shevach_label . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	} else {
		echo '<span>' . $shevach_label . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	if ( $shevach_key !== $shevach_last ) {
		echo $delimiter; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- set in inc/shop.php.
	}
}

echo $wrap_after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- set in inc/shop.php.
