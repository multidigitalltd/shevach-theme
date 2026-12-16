<?php
/**
 * Product category field: icon for the side categories rail.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

const SHEVACH_THEME_RAIL_META = '_shevach_rail_icon';

/**
 * Print the icon picker.
 *
 * @param int $value Attachment ID.
 */
function shevach_theme_rail_icon_input( int $value ): void {
	$src = $value ? wp_get_attachment_image_url( $value, 'thumbnail' ) : '';
	wp_nonce_field( 'shevach_rail_icon', 'shevach_rail_icon_nonce' );
	echo '<span class="shv-media" data-shv-media>';
	echo '<img src="' . esc_url( (string) $src ) . '" alt="" class="shv-media__preview" width="40" height="40"' . ( $src ? '' : ' hidden' ) . ' />';
	echo '<input type="hidden" id="shevach-rail-icon" name="shevach_rail_icon" value="' . esc_attr( $value ? (string) $value : '' ) . '" />';
	echo '<button type="button" class="button" data-shv-pick>' . esc_html__( 'Choose icon', 'shevach-theme' ) . '</button> ';
	echo '<button type="button" class="button-link" data-shv-clear>' . esc_html__( 'Remove', 'shevach-theme' ) . '</button>';
	echo '</span>';
	echo '<p class="description">' . esc_html__( 'Top-level categories with an icon appear in the side rail.', 'shevach-theme' ) . '</p>';
}

add_action(
	'product_cat_add_form_fields',
	static function () {
		echo '<div class="form-field"><label for="shevach-rail-icon">' . esc_html__( 'Rail icon', 'shevach-theme' ) . '</label>';
		shevach_theme_rail_icon_input( 0 );
		echo '</div>';
	},
	20
);

add_action(
	'product_cat_edit_form_fields',
	static function ( $term ) {
		echo '<tr class="form-field"><th scope="row"><label for="shevach-rail-icon">' . esc_html__( 'Rail icon', 'shevach-theme' ) . '</label></th><td>';
		shevach_theme_rail_icon_input( (int) get_term_meta( $term->term_id, SHEVACH_THEME_RAIL_META, true ) );
		echo '</td></tr>';
	},
	20
);

/**
 * Save the icon.
 *
 * @param int $term_id Term ID.
 */
function shevach_theme_save_rail_icon( $term_id ): void {
	if ( ! isset( $_POST['shevach_rail_icon_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['shevach_rail_icon_nonce'] ) ), 'shevach_rail_icon' ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}
	$icon = isset( $_POST['shevach_rail_icon'] ) ? absint( $_POST['shevach_rail_icon'] ) : 0;
	if ( $icon ) {
		update_term_meta( $term_id, SHEVACH_THEME_RAIL_META, $icon );
	} else {
		delete_term_meta( $term_id, SHEVACH_THEME_RAIL_META );
	}
}
add_action( 'created_product_cat', 'shevach_theme_save_rail_icon' );
add_action( 'edited_product_cat', 'shevach_theme_save_rail_icon' );

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || 'product_cat' !== $screen->taxonomy || ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'shevach-home-admin', SHEVACH_THEME_URI . '/assets/admin/home-options.js', array(), SHEVACH_THEME_VERSION, true );
		wp_enqueue_style( 'shevach-home-admin', SHEVACH_THEME_URI . '/assets/admin/home-options.css', array(), SHEVACH_THEME_VERSION );
	}
);
