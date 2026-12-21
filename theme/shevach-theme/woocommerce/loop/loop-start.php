<?php
/**
 * Product loop start (shop grid).
 *
 * @package Shevach\Theme
 * @version 3.3.0
 */

defined( 'ABSPATH' ) || exit;
?>
<ul class="products products-grid columns-<?php echo esc_attr( (string) wc_get_loop_prop( 'columns' ) ); ?>" role="list">
