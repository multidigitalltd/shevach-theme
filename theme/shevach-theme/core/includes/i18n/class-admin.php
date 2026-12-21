<?php
/**
 * Admin fields for Hebrew translations (posts, pages, products and terms).
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Meta box and term fields.
 */
final class Admin {

	private const NONCE_POST = 'shevach_he_post';
	private const NONCE_TERM = 'shevach_he_term';
	private const FIELD      = 'shevach_he';

	/**
	 * Hook admin screens.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		add_action( 'save_post', array( self::class, 'save_post' ), 10, 2 );
		add_action( 'admin_init', array( self::class, 'register_term_fields' ) );
	}

	/**
	 * Add the Hebrew box to translatable post types.
	 */
	public static function add_meta_box(): void {
		foreach ( Content::post_types() as $type ) {
			add_meta_box(
				'shevach-he',
				__( 'Hebrew (עברית)', 'shevach-core' ),
				array( self::class, 'render_meta_box' ),
				$type,
				'normal',
				'high'
			);
		}
	}

	/**
	 * Render the Hebrew box.
	 *
	 * @param \WP_Post $post Post being edited.
	 */
	public static function render_meta_box( $post ): void {
		wp_nonce_field( self::NONCE_POST . $post->ID, self::NONCE_POST );
		$get = static fn( string $key ): string => (string) get_post_meta( $post->ID, $key, true );
		?>
		<div dir="rtl" lang="he" class="shevach-he-fields">
			<p>
				<label for="shevach-he-title"><strong><?php esc_html_e( 'Title', 'shevach-core' ); ?></strong></label><br />
				<input type="text" class="widefat" id="shevach-he-title" name="<?php echo esc_attr( self::FIELD ); ?>[title]" value="<?php echo esc_attr( $get( Content::META_TITLE ) ); ?>" />
			</p>
			<p>
				<label for="shevach-he-slug"><strong><?php esc_html_e( 'URL slug', 'shevach-core' ); ?></strong></label><br />
				<input type="text" class="widefat" id="shevach-he-slug" name="<?php echo esc_attr( self::FIELD ); ?>[slug]" value="<?php echo esc_attr( rawurldecode( $get( Slugs::POST_META ) ) ); ?>" dir="auto" />
				<span class="description"><?php esc_html_e( 'Used in the Hebrew URL. Empty = same as English.', 'shevach-core' ); ?></span>
			</p>
			<p>
				<label for="shevach-he-excerpt"><strong><?php echo esc_html( 'product' === $post->post_type ? __( 'Short description', 'shevach-core' ) : __( 'Excerpt', 'shevach-core' ) ); ?></strong></label><br />
				<textarea class="widefat" rows="3" id="shevach-he-excerpt" name="<?php echo esc_attr( self::FIELD ); ?>[excerpt]"><?php echo esc_textarea( $get( Content::META_EXCERPT ) ); ?></textarea>
			</p>
			<p><strong><?php esc_html_e( 'Content', 'shevach-core' ); ?></strong></p>
			<?php
			wp_editor(
				$get( Content::META_CONTENT ),
				'shevach_he_content',
				array(
					'textarea_name' => self::FIELD . '[content]',
					'textarea_rows' => 8,
					'media_buttons' => true,
					'tinymce'       => array( 'directionality' => 'rtl' ),
				)
			);
			?>
			<p>
				<label for="shevach-he-seo-title"><strong><?php esc_html_e( 'SEO title', 'shevach-core' ); ?></strong></label><br />
				<input type="text" class="widefat" id="shevach-he-seo-title" name="<?php echo esc_attr( self::FIELD ); ?>[seo_title]" value="<?php echo esc_attr( $get( Content::META_SEO_TITLE ) ); ?>" />
			</p>
			<p>
				<label for="shevach-he-seo-desc"><strong><?php esc_html_e( 'SEO description', 'shevach-core' ); ?></strong></label><br />
				<textarea class="widefat" rows="2" id="shevach-he-seo-desc" name="<?php echo esc_attr( self::FIELD ); ?>[seo_desc]"><?php echo esc_textarea( $get( Content::META_SEO_DESC ) ); ?></textarea>
			</p>
			<p class="description"><?php esc_html_e( 'Empty fields show the English text on the Hebrew site.', 'shevach-core' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Save the Hebrew box.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public static function save_post( $post_id, $post ): void {
		$post_id = (int) $post_id;
		if ( ! isset( $_POST[ self::NONCE_POST ] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_POST ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_POST . $post_id ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_type, Content::post_types(), true ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
		$raw = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array();

		$fields = array(
			Content::META_TITLE     => sanitize_text_field( (string) ( $raw['title'] ?? '' ) ),
			Content::META_EXCERPT   => wp_kses_post( (string) ( $raw['excerpt'] ?? '' ) ),
			Content::META_CONTENT   => wp_kses_post( (string) ( $raw['content'] ?? '' ) ),
			Content::META_SEO_TITLE => sanitize_text_field( (string) ( $raw['seo_title'] ?? '' ) ),
			Content::META_SEO_DESC  => sanitize_textarea_field( (string) ( $raw['seo_desc'] ?? '' ) ),
			Slugs::POST_META        => $post instanceof \WP_Post ? Slugs::unique_post_slug( Slugs::normalize( (string) ( $raw['slug'] ?? '' ) ), $post ) : Slugs::normalize( (string) ( $raw['slug'] ?? '' ) ),
		);
		foreach ( $fields as $key => $value ) {
			if ( '' === trim( $value ) ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
	}

	/**
	 * Hook term add/edit forms.
	 */
	public static function register_term_fields(): void {
		foreach ( Content::taxonomies() as $taxonomy ) {
			add_action( $taxonomy . '_add_form_fields', array( self::class, 'render_term_add' ) );
			add_action( $taxonomy . '_edit_form_fields', array( self::class, 'render_term_edit' ) );
			add_action( 'created_' . $taxonomy, array( self::class, 'save_term' ) );
			add_action( 'edited_' . $taxonomy, array( self::class, 'save_term' ) );
		}
	}

	/**
	 * Term fields on the "Add new" form.
	 */
	public static function render_term_add(): void {
		wp_nonce_field( self::NONCE_TERM, self::NONCE_TERM );
		?>
		<div class="form-field">
			<label for="shevach-he-name"><?php esc_html_e( 'Hebrew name', 'shevach-core' ); ?></label>
			<input type="text" id="shevach-he-name" name="<?php echo esc_attr( self::FIELD ); ?>[name]" dir="rtl" lang="he" />
		</div>
		<div class="form-field">
			<label for="shevach-he-slug"><?php esc_html_e( 'Hebrew slug', 'shevach-core' ); ?></label>
			<input type="text" id="shevach-he-slug" name="<?php echo esc_attr( self::FIELD ); ?>[slug]" dir="auto" />
		</div>
		<div class="form-field">
			<label for="shevach-he-description"><?php esc_html_e( 'Hebrew description', 'shevach-core' ); ?></label>
			<textarea id="shevach-he-description" name="<?php echo esc_attr( self::FIELD ); ?>[description]" rows="4" dir="rtl" lang="he"></textarea>
		</div>
		<?php
	}

	/**
	 * Term fields on the edit form.
	 *
	 * @param \WP_Term $term Term.
	 */
	public static function render_term_edit( $term ): void {
		wp_nonce_field( self::NONCE_TERM, self::NONCE_TERM );
		$name = (string) get_term_meta( $term->term_id, Content::TERM_NAME, true );
		$desc = (string) get_term_meta( $term->term_id, Content::TERM_DESC, true );
		?>
		<tr class="form-field">
			<th scope="row"><label for="shevach-he-name"><?php esc_html_e( 'Hebrew name', 'shevach-core' ); ?></label></th>
			<td><input type="text" id="shevach-he-name" name="<?php echo esc_attr( self::FIELD ); ?>[name]" value="<?php echo esc_attr( $name ); ?>" dir="rtl" lang="he" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="shevach-he-slug"><?php esc_html_e( 'Hebrew slug', 'shevach-core' ); ?></label></th>
			<td><input type="text" id="shevach-he-slug" name="<?php echo esc_attr( self::FIELD ); ?>[slug]" value="<?php echo esc_attr( rawurldecode( (string) get_term_meta( $term->term_id, Slugs::TERM_META, true ) ) ); ?>" dir="auto" /></td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="shevach-he-description"><?php esc_html_e( 'Hebrew description', 'shevach-core' ); ?></label></th>
			<td><textarea id="shevach-he-description" name="<?php echo esc_attr( self::FIELD ); ?>[description]" rows="4" dir="rtl" lang="he"><?php echo esc_textarea( $desc ); ?></textarea></td>
		</tr>
		<?php
	}

	/**
	 * Save term fields.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save_term( $term_id ): void {
		$term_id = (int) $term_id;
		if ( ! isset( $_POST[ self::NONCE_TERM ] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_TERM ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_TERM ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below.
		$raw    = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array();
		$fields = array(
			Content::TERM_NAME => sanitize_text_field( (string) ( $raw['name'] ?? '' ) ),
			Content::TERM_DESC => wp_kses_post( (string) ( $raw['description'] ?? '' ) ),
			Slugs::TERM_META   => self::unique_term_slug( $term_id, (string) ( $raw['slug'] ?? '' ) ),
		);
		foreach ( $fields as $key => $value ) {
			if ( '' === trim( $value ) ) {
				delete_term_meta( $term_id, $key );
			} else {
				update_term_meta( $term_id, $key, $value );
			}
		}
	}

	/**
	 * The posted Hebrew slug of a term, normalized and made unique in its taxonomy.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $raw     Posted slug.
	 */
	private static function unique_term_slug( int $term_id, string $raw ): string {
		$term = get_term( $term_id );
		$slug = Slugs::normalize( $raw );
		return $term instanceof \WP_Term ? Slugs::unique_term_slug( $slug, $term_id, $term->taxonomy ) : $slug;
	}
}
