<?php
/**
 * Site footer. The full footer is built in phase 2.
 *
 * @package Shevach\Theme
 */

defined( 'ABSPATH' ) || exit;
?>
	</main>
	<footer class="site-footer">
		<div class="container">
			<?php shevach_theme_menu( 'footer', array( 'menu_class' => 'footer-menu' ) ); ?>
			<p class="site-footer__credit"><?php esc_html_e( 'UX/UI & development by Multi Digital', 'shevach-theme' ); ?></p>
		</div>
	</footer>
</div>
<?php wp_footer(); ?>
</body>
</html>
