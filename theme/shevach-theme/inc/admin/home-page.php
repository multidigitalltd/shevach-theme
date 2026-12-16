<?php
/**
 * Admin screen: Appearance > Homepage.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		$hook = add_theme_page(
			__( 'Homepage content', 'shevach-theme' ),
			__( 'Homepage', 'shevach-theme' ),
			'edit_theme_options',
			'shevach-home',
			'shevach_theme_render_home_page'
		);
		add_action(
			'admin_enqueue_scripts',
			static function ( $current ) use ( $hook ) {
				if ( $current !== $hook ) {
					return;
				}
				wp_enqueue_media();
				wp_enqueue_script( 'shevach-home-admin', SHEVACH_THEME_URI . '/assets/admin/home-options.js', array(), SHEVACH_THEME_VERSION, true );
				wp_enqueue_style( 'shevach-home-admin', SHEVACH_THEME_URI . '/assets/admin/home-options.css', array(), SHEVACH_THEME_VERSION );
			}
		);
	}
);

// The setting is saved by users with edit_theme_options (not only manage_options).
add_filter(
	'option_page_capability_shevach_home',
	static function () {
		return 'edit_theme_options';
	}
);

/**
 * Render one field.
 *
 * @param array<int, mixed>   $field Schema field [ type, label, i18n ].
 * @param string              $key   Field key.
 * @param array<string,mixed> $row Saved values.
 * @param string              $name  Input name prefix.
 */
function shevach_theme_render_home_field( array $field, string $key, array $row, string $name ): void {
	list( $type, $label ) = $field;
	$langs                = empty( $field[2] ) ? array( '' => '' ) : array(
		'_en' => 'English',
		'_he' => 'עברית',
	);

	echo '<div class="shv-field shv-field--' . esc_attr( $type ) . '">';
	echo '<span class="shv-field__label">' . esc_html( $label ) . '</span>';
	foreach ( $langs as $suffix => $lang_label ) {
		$k     = $key . $suffix;
		$id    = sanitize_html_class( str_replace( array( '[', ']' ), '-', $name . '-' . $k ) );
		$input = $name . '[' . $k . ']';
		$value = $row[ $k ] ?? '';
		$dir   = '_he' === $suffix ? ' dir="rtl" lang="he"' : '';

		echo '<label class="shv-field__input" for="' . esc_attr( $id ) . '">';
		if ( $lang_label ) {
			echo '<span class="shv-field__lang">' . esc_html( $lang_label ) . '</span>';
		} else {
			echo '<span class="screen-reader-text">' . esc_html( $label ) . '</span>';
		}
		switch ( $type ) {
			case 'textarea':
				echo '<textarea rows="2" class="large-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '"' . $dir . '>' . esc_textarea( (string) $value ) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $dir is a fixed string.
				break;
			case 'term':
				wp_dropdown_categories(
					array(
						'taxonomy'          => 'product_cat',
						'hide_empty'        => false,
						'hierarchical'      => true,
						'name'              => $input,
						'id'                => $id,
						'selected'          => (int) $value,
						'show_option_none'  => __( '— None —', 'shevach-theme' ),
						'option_none_value' => 0,
						'orderby'           => 'name',
					)
				);
				break;
			case 'image':
				$src = $value ? wp_get_attachment_image_url( (int) $value, 'thumbnail' ) : '';
				echo '<span class="shv-media" data-shv-media>';
				echo '<img src="' . esc_url( (string) $src ) . '" alt="" class="shv-media__preview"' . ( $src ? '' : ' hidden' ) . ' />';
				echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" value="' . esc_attr( (string) $value ) . '" />';
				echo '<button type="button" class="button" data-shv-pick>' . esc_html__( 'Choose image', 'shevach-theme' ) . '</button> ';
				echo '<button type="button" class="button-link" data-shv-clear>' . esc_html__( 'Remove', 'shevach-theme' ) . '</button>';
				echo '</span>';
				break;
			case 'number':
				echo '<input type="number" min="0" max="24" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" value="' . esc_attr( (string) $value ) . '" />';
				break;
			case 'color':
				echo '<input type="text" class="regular-text code" placeholder="#ffda76 / rgba(140,197,64,.52)" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" value="' . esc_attr( (string) $value ) . '" />';
				break;
			default:
				echo '<input type="' . ( 'url' === $type ? 'url' : 'text' ) . '" class="large-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $input ) . '" value="' . esc_attr( (string) $value ) . '"' . $dir . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed strings.
		}
		echo '</label>';
	}
	echo '</div>';
}

/**
 * Render the screen.
 */
function shevach_theme_render_home_page(): void {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	$data = shevach_theme_home();
	?>
	<div class="wrap shv-home">
		<h1><?php esc_html_e( 'Homepage content', 'shevach-theme' ); ?></h1>
		<?php settings_errors(); ?>
		<p><?php esc_html_e( 'Empty items are hidden on the site. Hebrew texts fall back to English when empty.', 'shevach-theme' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'shevach_home' ); ?>
			<?php foreach ( shevach_theme_home_schema() as $group => $def ) : ?>
				<?php $saved = isset( $data[ $group ] ) && is_array( $data[ $group ] ) ? $data[ $group ] : array(); ?>
				<details class="shv-group">
					<summary><?php echo esc_html( $def['label'] ); ?></summary>
					<?php
					$name = SHEVACH_THEME_HOME_OPTION . '[' . $group . ']';
					foreach ( $def['fields'] ?? array() as $key => $field ) {
						shevach_theme_render_home_field( $field, $key, $saved, $name );
					}
					if ( isset( $def['items'] ) ) {
						for ( $i = 0; $i < $def['items']['count']; $i++ ) {
							$item = $saved['items'][ $i ] ?? array();
							echo '<fieldset class="shv-item"><legend>' . esc_html( $def['items']['label'] . ' ' . ( $i + 1 ) ) . '</legend>';
							foreach ( $def['items']['fields'] as $key => $field ) {
								shevach_theme_render_home_field( $field, $key, is_array( $item ) ? $item : array(), $name . '[items][' . $i . ']' );
							}
							echo '</fieldset>';
						}
					}
					?>
				</details>
			<?php endforeach; ?>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
