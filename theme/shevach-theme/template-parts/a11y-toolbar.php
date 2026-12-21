<?php
/**
 * Accessibility toolbar (replaces the OneTap plugin): one button and a small panel of native
 * form controls (text size, high contrast, highlighted links, readable font, no animations,
 * big cursor) plus a link to the accessibility statement. The choices are kept in the
 * visitor's browser (localStorage) and applied in the <head> before the page paints, so
 * cached pages stay the same for everyone. The script is part of base.js (about 1 KB).
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;

$shevach_statement = shevach_theme_a11y_statement_url();
$shevach_sizes     = array(
	'0' => __( 'Normal', 'shevach-theme' ),
	'1' => __( 'Large', 'shevach-theme' ),
	'2' => __( 'Larger', 'shevach-theme' ),
);
$shevach_toggles   = array(
	'contrast' => __( 'High contrast', 'shevach-theme' ),
	'links'    => __( 'Highlight links', 'shevach-theme' ),
	'font'     => __( 'Readable font', 'shevach-theme' ),
	'motion'   => __( 'Stop animations', 'shevach-theme' ),
	'cursor'   => __( 'Big cursor', 'shevach-theme' ),
);
?>
<button type="button" class="a11y-float" aria-expanded="false" aria-controls="a11y-panel" data-a11y-open>
	<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><circle cx="12" cy="4" r="2"/><path d="M20.5 7.6c-2.6.7-5.6 1-8.5 1s-5.9-.3-8.5-1l-.5 2c1.9.5 4 .8 6 1V22h2v-6h2v6h2V10.6c2-.2 4.1-.5 6-1z"/></svg>
	<span class="screen-reader-text"><?php esc_html_e( 'Accessibility options', 'shevach-theme' ); ?></span>
</button>
<section id="a11y-panel" class="a11y-panel" aria-labelledby="a11y-title" hidden>
	<div class="a11y-panel__head">
		<h2 id="a11y-title" class="a11y-panel__title"><?php esc_html_e( 'Accessibility', 'shevach-theme' ); ?></h2>
		<button type="button" class="a11y-panel__close" data-a11y-close>
			<?php echo shevach_theme_icon( 'close', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="screen-reader-text"><?php esc_html_e( 'Close', 'shevach-theme' ); ?></span>
		</button>
	</div>
	<form class="a11y-form" data-a11y-form>
		<fieldset class="a11y-form__sizes">
			<legend><?php esc_html_e( 'Text size', 'shevach-theme' ); ?></legend>
			<?php foreach ( $shevach_sizes as $shevach_value => $shevach_label ) : ?>
				<label><input type="radio" name="size" value="<?php echo esc_attr( (string) $shevach_value ); ?>"<?php checked( '0', (string) $shevach_value ); ?> /> <?php echo esc_html( $shevach_label ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<fieldset class="a11y-form__toggles">
			<legend><?php esc_html_e( 'Display', 'shevach-theme' ); ?></legend>
			<?php foreach ( $shevach_toggles as $shevach_key => $shevach_label ) : ?>
				<label><input type="checkbox" name="<?php echo esc_attr( $shevach_key ); ?>" value="1" /> <?php echo esc_html( $shevach_label ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<button type="button" class="a11y-form__reset" data-a11y-reset><?php esc_html_e( 'Reset', 'shevach-theme' ); ?></button>
		<p class="screen-reader-text" role="status" data-a11y-status data-text="<?php esc_attr_e( 'The settings were reset.', 'shevach-theme' ); ?>"></p>
	</form>
	<?php if ( $shevach_statement ) : ?>
		<a class="a11y-panel__statement" href="<?php echo esc_url( $shevach_statement ); ?>"><?php esc_html_e( 'Accessibility statement', 'shevach-theme' ); ?></a>
	<?php endif; ?>
</section>
