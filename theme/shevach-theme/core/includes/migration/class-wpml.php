<?php
/**
 * WP-CLI: move WPML's Hebrew translations into the built-in language engine.
 *
 * WPML keeps every Hebrew translation as a separate post / term, linked to the English one
 * in {prefix}icl_translations (same "trid"). The built-in engine keeps one post with the
 * Hebrew text in meta. These commands read the WPML tables directly (WPML itself must be
 * inactive), copy the Hebrew text onto the English items, point everything that used the
 * Hebrew copies at the English items, check the result, and finally retire the copies.
 *
 *   wp shevach wpml status
 *   wp shevach wpml migrate [--dry-run] [--overwrite] [--orders] [--values-only]
 *   wp shevach wpml verify  [--save-urls=<file>] [--skip-references]
 *   wp shevach wpml cleanup [--dry-run] [--yes] [--allow-production]
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Migration;

use Shevach\Core\I18n\Attributes;
use Shevach\Core\I18n\Content;
use Shevach\Core\I18n\Language;
use Shevach\Core\I18n\Links;
use Shevach\Core\I18n\Slugs;

defined( 'ABSPATH' ) || exit;

// Table names ($wpdb->prefix) and generated "%s" lists are interpolated; every value goes through prepare().
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.LikeWildcardsInQuery

/**
 * Moves WPML Hebrew translations into the built-in language engine.
 */
final class Wpml {

	public const SOURCE = 'en';
	public const TARGET = 'he';

	/** Meta on the English post: ID of the WPML Hebrew copy it was migrated from. */
	public const POST_LINK = '_shevach_wpml_he_id';

	/**
	 * Cached front_page().
	 *
	 * @var int|null
	 */
	private ?int $front = null;

	/**
	 * Options that name a page. If one names a Hebrew copy, cleanup would trash the store's
	 * cart, checkout or front page: migrate points them at the English page first.
	 */
	private const PAGE_OPTIONS = array(
		'page_on_front',
		'page_for_posts',
		'wp_page_for_privacy_policy',
		'woocommerce_shop_page_id',
		'woocommerce_cart_page_id',
		'woocommerce_checkout_page_id',
		'woocommerce_myaccount_page_id',
		'woocommerce_terms_page_id',
	);

	/** Meta on the English term: term ID of the WPML Hebrew copy. */
	public const TERM_LINK = '_shevach_wpml_he_term';

	/**
	 * Copied / remapped / skipped counters of the current run.
	 *
	 * @var array<string, int>
	 */
	private array $stats = array();

	/**
	 * Whether the current run writes.
	 *
	 * @var bool
	 */
	private bool $dry = false;

	/**
	 * Show what WPML holds and how much of it is migrated.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shevach wpml status
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function status( $args, $assoc_args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$this->require_tables();
		global $wpdb;
		$table = $this->table();

		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT element_type, language_code, COUNT(*) AS n FROM {$table} GROUP BY element_type, language_code ORDER BY element_type, language_code" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		);
		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[ $row->element_type ]['type']                = $row->element_type;
			$items[ $row->element_type ][ $row->language_code ] = (int) $row->n;
		}
		$post_pairs = $this->post_pairs();
		$term_pairs = $this->term_pairs();
		foreach ( $items as $type => &$item ) {
			$item            += array(
				self::SOURCE => 0,
				self::TARGET => 0,
			);
			$item['pairs']    = 0;
			$item['migrated'] = 0;
			foreach ( str_starts_with( $type, 'post_' ) ? $post_pairs : $term_pairs as $pair ) {
				if ( $pair['element_type'] !== $type ) {
					continue;
				}
				++$item['pairs'];
				$meta = str_starts_with( $type, 'post_' )
					? get_post_meta( $pair['en'], self::POST_LINK, true )
					: get_term_meta( $pair['en'], self::TERM_LINK, true );
				if ( (int) $meta === $pair['he'] ) {
					++$item['migrated'];
				}
			}
		}
		unset( $item );

		Output::table( array_values( $items ), array( 'type', self::SOURCE, self::TARGET, 'pairs', 'migrated' ) );

		$only = $this->target_only();
		if ( $only ) {
			Output::log( '' );
			Output::warning( sprintf( '%d Hebrew-only items (no English original). They are not migrated or removed; review them by hand:', count( $only ) ) );
			Output::table( $only, array( 'element_type', 'id', 'title' ) );
		}

		$menus = $this->menu_pairs();
		if ( $menus ) {
			Output::log( '' );
			Output::log( 'Menus (English => Hebrew):' );
			foreach ( $menus as $en => $he ) {
				$en_menu = wp_get_nav_menu_object( $en );
				$he_menu = wp_get_nav_menu_object( $he );
				Output::log( sprintf( '  %s (#%d) => %s (#%d)', $en_menu ? $en_menu->name : '?', $en, $he_menu ? $he_menu->name : '?', $he ) );
			}
		}
	}

	/**
	 * Copy the Hebrew translations onto the English items.
	 *
	 * Copies titles, texts, excerpts, slugs and Yoast titles/descriptions of posts, pages and
	 * products; names, descriptions and slugs of categories, tags and attribute values; the
	 * Hebrew names of product attributes; the Hebrew menus' locations. Then points menu items,
	 * reviews and term links that use a Hebrew copy at the English item. Safe to run again.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Report what would change, change nothing.
	 *
	 * [--overwrite]
	 * : Replace Hebrew values that are already filled in (default: keep them).
	 *
	 * [--orders]
	 * : Also point order line items that name a Hebrew product copy at the English product,
	 *   so sales reports keep working after cleanup. Changes product IDs only, nothing else.
	 *
	 * [--values-only]
	 * : Copy the Hebrew values only; leave menu items, reviews, category links and orders
	 *   pointing at the Hebrew copies. Nothing WPML reads changes, so WPML can be turned
	 *   back on as it was. Run again without it to move those references.
	 *
	 * ## EXAMPLES
	 *
	 *     wp shevach wpml migrate --dry-run
	 *     wp shevach wpml migrate --orders
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function migrate( $args, $assoc_args ): void {
		$this->require_tables();
		$this->require_inactive();
		$this->dry   = Output::flag( $assoc_args, 'dry-run' );
		$overwrite   = Output::flag( $assoc_args, 'overwrite' );
		$orders      = Output::flag( $assoc_args, 'orders' );
		$this->stats = array();

		wp_defer_term_counting( true );

		$post_pairs = $this->post_pairs();
		$progress   = Output::progress( 'Posts', count( $post_pairs ) );
		foreach ( $post_pairs as $pair ) {
			$this->migrate_post( $pair['en'], $pair['he'], $overwrite );
			$progress->tick();
		}
		$progress->finish();

		foreach ( $this->term_pairs() as $pair ) {
			$this->migrate_term( $pair['taxonomy'], $pair['en'], $pair['he'], $overwrite );
		}

		$this->migrate_attribute_labels( $overwrite );
		$this->migrate_menu_locations( $overwrite );
		if ( ! Output::flag( $assoc_args, 'values-only' ) ) {
			$this->remap_page_options();
			$this->remap_menu_items();
			$this->remap_comments();
			$this->remap_term_relationships();
			if ( $orders ) {
				$this->remap_orders();
			}
		}

		wp_defer_term_counting( false );
		if ( ! $this->dry ) {
			wp_cache_flush();
		}

		$this->report( $this->dry ? 'Dry run: nothing was changed.' : 'Migration done. Next: wp shevach-theme import, then wp shevach wpml verify.' );
	}

	/**
	 * Check that the migration is complete and Hebrew URLs did not change.
	 *
	 * Before cleanup: every pair is migrated, every Hebrew value landed, nothing points at a
	 * Hebrew copy any more, and each Hebrew page/product/category keeps its old address.
	 * After cleanup: no Hebrew copy is left in place. Exits with an error on any failure.
	 *
	 * ## OPTIONS
	 *
	 * [--save-urls=<file>]
	 * : Write the Hebrew URLs (old,new) to a CSV file, for an HTTP check after launch.
	 *
	 * [--skip-references]
	 * : Do not check menu items, reviews and orders (after migrate --values-only).
	 *
	 * ## EXAMPLES
	 *
	 *     wp shevach wpml verify --save-urls=he-urls.csv
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function verify( $args, $assoc_args ): void {
		$this->require_tables();
		$this->require_inactive();
		$failures = array();
		$urls     = array();
		$copies   = 0;

		foreach ( $this->post_pairs() as $pair ) {
			if ( (int) get_post_meta( $pair['en'], self::POST_LINK, true ) !== $pair['he'] ) {
				$failures[] = array( 'item', "post #{$pair['en']}", 'not migrated (run migrate)' );
				continue;
			}
			$he = $this->raw_post( $pair['he'] );
			if ( ! $he || 'trash' === $he->post_status ) {
				continue; // Already cleaned up.
			}
			++$copies;
			foreach ( $this->post_values( $pair['en'], $he ) as $key => $value ) {
				if ( '' !== $value && '' === (string) get_post_meta( $pair['en'], $key, true ) ) {
					$failures[] = array( 'value', "post #{$pair['en']}", "{$key} is empty" );
				}
			}
			if ( 'publish' === $he->post_status && in_array( $he->post_type, Content::post_types(), true ) ) {
				$old    = $this->old_post_url( $pair['en'], $pair['he'] );
				$new    = $this->new_post_url( $pair['en'] );
				$urls[] = array( $old, $new );
				if ( self::same_url( $old, $new ) === false ) {
					$failures[] = array( 'url', "post #{$pair['en']}", "{$old} => {$new}" );
				}
			}
		}

		foreach ( $this->term_pairs() as $pair ) {
			if ( (int) get_term_meta( $pair['en'], self::TERM_LINK, true ) !== $pair['he'] ) {
				$failures[] = array( 'item', "term #{$pair['en']}", 'not migrated (run migrate)' );
				continue;
			}
			$he = $this->raw_term( $pair['he'] );
			if ( ! $he ) {
				continue; // Already cleaned up.
			}
			++$copies;
			foreach ( $this->term_values( $pair['en'], $pair['taxonomy'], $he ) as $key => $value ) {
				if ( '' !== $value && '' === (string) get_term_meta( $pair['en'], $key, true ) ) {
					$failures[] = array( 'value', "term #{$pair['en']}", "{$key} is empty" );
				}
			}
			if ( is_taxonomy_viewable( $pair['taxonomy'] ) ) {
				$old    = $this->old_term_url( $pair['he'], $pair['taxonomy'] );
				$new    = $this->new_term_url( $pair['en'], $pair['taxonomy'] );
				$urls[] = array( $old, $new );
				if ( '' !== $old && self::same_url( $old, $new ) === false ) {
					$failures[] = array( 'url', "term #{$pair['en']}", "{$old} => {$new}" );
				}
			}
		}

		foreach ( Output::flag( $assoc_args, 'skip-references' ) ? array() : $this->references() as $what => $count ) {
			if ( $count > 0 ) {
				$failures[] = array( 'reference', $what, "{$count} still point at Hebrew copies (run migrate)" );
			}
		}

		if ( ! empty( $assoc_args['save-urls'] ) ) {
			$this->write_csv( (string) $assoc_args['save-urls'], $urls );
		}

		Output::log( sprintf( 'Checked %d pairs, %d Hebrew copies still in place, %d URLs.', count( $this->post_pairs() ) + count( $this->term_pairs() ), $copies, count( $urls ) ) );
		if ( $failures ) {
			Output::table( array_map( static fn( $f ) => array_combine( array( 'check', 'item', 'problem' ), $f ), $failures ), array( 'check', 'item', 'problem' ) );
			Output::error( sprintf( '%d problems.', count( $failures ) ) );
		}
		Output::success( 0 === $copies ? 'All good. The Hebrew copies are retired.' : 'All good. Ready for cleanup.' );
	}

	/**
	 * Retire the WPML Hebrew copies once their content is migrated.
	 *
	 * Moves the Hebrew copies of posts, pages, products and variations to the trash and deletes
	 * the Hebrew copies of categories, tags and attribute values. Without WPML they would show
	 * up as extra English items. Hebrew menus, media and Hebrew-only items stay. A JSON backup
	 * of everything removed is written first. Take a database backup before running this.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : List what would be removed, remove nothing.
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * [--backup=<file>]
	 * : Where to write the JSON backup. Default: wp-content/shevach-wpml-backup-<date>-<random>.json
	 *
	 * [--allow-production]
	 * : Needed on a site whose environment type is "production" (launch day).
	 *
	 * ## EXAMPLES
	 *
	 *     wp shevach wpml cleanup --dry-run
	 *     wp shevach wpml cleanup --yes
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function cleanup( $args, $assoc_args ): void {
		$this->require_tables();
		$this->require_inactive();
		$this->dry = Output::flag( $assoc_args, 'dry-run' );
		if ( ! $this->dry && 'production' === wp_get_environment_type() && ! Output::flag( $assoc_args, 'allow-production' ) ) {
			Output::error( 'This is production. Run it on staging first; on launch day add --allow-production.' );
		}

		$posts = array();
		foreach ( $this->post_pairs() as $pair ) {
			if ( (int) get_post_meta( $pair['en'], self::POST_LINK, true ) !== $pair['he'] ) {
				Output::error( "Post #{$pair['en']} is not migrated. Run wp shevach wpml migrate first." );
			}
			$he = $this->raw_post( $pair['he'] );
			if ( $he && 'trash' !== $he->post_status ) {
				$posts[] = $he;
			}
		}
		$terms = array();
		foreach ( $this->term_pairs() as $pair ) {
			if ( (int) get_term_meta( $pair['en'], self::TERM_LINK, true ) !== $pair['he'] ) {
				Output::error( "Term #{$pair['en']} is not migrated. Run wp shevach wpml migrate first." );
			}
			$he = $this->raw_term( $pair['he'] );
			if ( $he ) {
				$terms[] = $he;
			}
		}
		$left = array_filter( $this->references() );
		if ( $left ) {
			Output::error( 'Some items still point at Hebrew copies: ' . wp_json_encode( $left ) . '. Run migrate (with --orders for orders) first.' );
		}

		Output::log( sprintf( 'Hebrew copies to retire: %d posts (to trash), %d terms (deleted).', count( $posts ), count( $terms ) ) );
		if ( $this->dry ) {
			$list = array();
			foreach ( $posts as $post ) {
				$list[] = array(
					'kind'  => $post->post_type,
					'id'    => $post->ID,
					'title' => $post->post_title,
				);
			}
			foreach ( $terms as $term ) {
				$list[] = array(
					'kind'  => $term->taxonomy,
					'id'    => $term->term_id,
					'title' => $term->name,
				);
			}
			Output::table( $list, array( 'kind', 'id', 'title' ) );
			Output::success( 'Dry run: nothing was removed.' );
			return;
		}
		if ( ! $posts && ! $terms ) {
			Output::success( 'Nothing to clean up.' );
			return;
		}
		Output::confirm( 'Retire these Hebrew copies? (database backup taken?)', $assoc_args );

		$file = ! empty( $assoc_args['backup'] )
			? (string) $assoc_args['backup']
			: WP_CONTENT_DIR . '/shevach-wpml-backup-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 12, false ) . '.json';
		$this->write_backup( $file, $posts, $terms );
		Output::log( "Backup: {$file} (download it and delete it from the server)." );

		wp_defer_term_counting( true );
		$trashed = 0;
		// Variations first, so a product is never trashed with live variations under it.
		usort( $posts, static fn( $a, $b ) => ( 'product_variation' === $b->post_type ) <=> ( 'product_variation' === $a->post_type ) );
		foreach ( $posts as $post ) {
			if ( wp_trash_post( $post->ID ) ) {
				++$trashed;
			} else {
				Output::warning( "Could not trash {$post->post_type} #{$post->ID}." );
			}
		}
		$deleted = 0;
		foreach ( $terms as $term ) {
			$result = wp_delete_term( $term->term_id, $term->taxonomy );
			if ( true === $result ) {
				++$deleted;
			} else {
				Output::warning( "Could not delete {$term->taxonomy} #{$term->term_id} (default term?)." );
			}
		}
		wp_defer_term_counting( false );
		wp_cache_flush();

		Output::success( sprintf( 'Trashed %d posts, deleted %d terms. Run wp shevach wpml verify, then flush caches.', $trashed, $deleted ) );
	}

	/**
	 * Counts for the admin screen: WPML pairs, how many are migrated, Hebrew copies still in
	 * place.
	 *
	 * @return array{tables: bool, pairs: int, migrated: int, copies: int}
	 */
	public function summary(): array {
		$out = array(
			'tables'   => $this->table_exists( $this->table() ),
			'pairs'    => 0,
			'migrated' => 0,
			'copies'   => 0,
		);
		if ( ! $out['tables'] ) {
			return $out;
		}
		foreach ( $this->post_pairs() as $pair ) {
			++$out['pairs'];
			if ( (int) get_post_meta( $pair['en'], self::POST_LINK, true ) === $pair['he'] ) {
				++$out['migrated'];
			}
			$he = $this->raw_post( $pair['he'] );
			if ( $he && 'trash' !== $he->post_status ) {
				++$out['copies'];
			}
		}
		foreach ( $this->term_pairs() as $pair ) {
			++$out['pairs'];
			if ( (int) get_term_meta( $pair['en'], self::TERM_LINK, true ) === $pair['he'] ) {
				++$out['migrated'];
			}
			if ( $this->raw_term( $pair['he'] ) ) {
				++$out['copies'];
			}
		}
		return $out;
	}

	/*
	 * ------------------------------------------------------------------
	 * Migration steps
	 * ------------------------------------------------------------------
	 */

	/**
	 * Copy one post's Hebrew copy onto the English post.
	 *
	 * @param int  $en_id     English post ID.
	 * @param int  $he_id     Hebrew copy ID.
	 * @param bool $overwrite Replace filled values.
	 */
	private function migrate_post( int $en_id, int $he_id, bool $overwrite ): void {
		$he = $this->raw_post( $he_id );
		if ( ! $he || ! $this->raw_post( $en_id ) ) {
			$this->count( 'posts missing' );
			return;
		}
		if ( 'trash' === $he->post_status ) {
			// Retired by cleanup: its slug now ends in "__trashed" and must not be imported.
			$this->count( 'posts skipped (copy in trash)' );
			return;
		}
		foreach ( $this->post_values( $en_id, $he ) as $key => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$current = (string) get_post_meta( $en_id, $key, true );
			if ( $current === $value ) {
				continue;
			}
			if ( '' !== $current && ! $overwrite ) {
				$this->count( 'post values kept (already filled)' );
				continue;
			}
			$this->count( 'post values copied' );
			if ( ! $this->dry ) {
				update_post_meta( $en_id, $key, wp_slash( $value ) );
			}
		}
		if ( (int) get_post_meta( $en_id, self::POST_LINK, true ) !== $he_id ) {
			$this->count( 'posts linked' );
			if ( ! $this->dry ) {
				update_post_meta( $en_id, self::POST_LINK, $he_id );
			}
		}
	}

	/**
	 * Hebrew values a Hebrew copy gives its English post (empty = nothing to copy).
	 *
	 * @param int      $en_id English post ID.
	 * @param \WP_Post $he    Hebrew copy.
	 * @return array<string, string> Meta key => value.
	 */
	private function post_values( int $en_id, \WP_Post $he ): array {
		$en = $this->raw_post( $en_id );
		if ( ! $en || ! in_array( $en->post_type, Content::post_types(), true ) ) {
			return array(); // Variations etc.: only linked, their names come from the product.
		}
		$differs = static fn( string $he_value, string $en_value ): string => '' !== trim( $he_value ) && $he_value !== $en_value ? $he_value : '';

		$values  = array(
			Content::META_TITLE   => $differs( $he->post_title, $en->post_title ),
			Content::META_CONTENT => $differs( $he->post_content, $en->post_content ),
			Content::META_EXCERPT => $differs( $he->post_excerpt, $en->post_excerpt ),
			Slugs::POST_META      => '',
		);
		$he_slug = Slugs::normalize( (string) $he->post_name );
		if ( '' !== $he_slug && $he_slug !== $en->post_name ) {
			$values[ Slugs::POST_META ] = $he_slug;
		}
		$values[ Content::META_SEO_TITLE ] = $this->yoast_value( $he, '_yoast_wpseo_title' );
		$values[ Content::META_SEO_DESC ]  = $this->yoast_value( $he, '_yoast_wpseo_metadesc' );
		return $values;
	}

	/**
	 * A Yoast field of the Hebrew copy, with Yoast's %%variables%% resolved.
	 *
	 * @param \WP_Post $he  Hebrew copy.
	 * @param string   $key Yoast meta key.
	 */
	private function yoast_value( \WP_Post $he, string $key ): string {
		$value = trim( (string) get_post_meta( $he->ID, $key, true ) );
		if ( '' === $value || ! str_contains( $value, '%%' ) ) {
			return $value;
		}
		if ( function_exists( 'wpseo_replace_vars' ) ) {
			$value = trim( (string) wpseo_replace_vars( $value, $he ) );
			if ( '' !== $value && ! str_contains( $value, '%%' ) ) {
				return $value;
			}
		}
		$this->count( 'Yoast templates skipped (need Yoast active)' );
		return '';
	}

	/**
	 * Copy one term's Hebrew copy onto the English term.
	 *
	 * @param string $taxonomy  Taxonomy.
	 * @param int    $en_id     English term ID.
	 * @param int    $he_id     Hebrew term ID.
	 * @param bool   $overwrite Replace filled values.
	 */
	private function migrate_term( string $taxonomy, int $en_id, int $he_id, bool $overwrite ): void {
		$he = $this->raw_term( $he_id );
		if ( ! $he ) {
			$this->count( 'terms missing' );
			return;
		}
		foreach ( $this->term_values( $en_id, $taxonomy, $he ) as $key => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$current = (string) get_term_meta( $en_id, $key, true );
			if ( $current === $value ) {
				continue;
			}
			if ( '' !== $current && ! $overwrite ) {
				$this->count( 'term values kept (already filled)' );
				continue;
			}
			$this->count( 'term values copied' );
			if ( ! $this->dry ) {
				update_term_meta( $en_id, $key, wp_slash( $value ) );
			}
		}
		if ( (int) get_term_meta( $en_id, self::TERM_LINK, true ) !== $he_id ) {
			$this->count( 'terms linked' );
			if ( ! $this->dry ) {
				update_term_meta( $en_id, self::TERM_LINK, $he_id );
			}
		}
	}

	/**
	 * Hebrew values a Hebrew term copy gives its English term.
	 *
	 * @param int    $en_id    English term ID.
	 * @param string $taxonomy Taxonomy.
	 * @param object $he       Hebrew term row (term_id, name, slug, description).
	 * @return array<string, string>
	 */
	private function term_values( int $en_id, string $taxonomy, object $he ): array {
		$en = $this->raw_term( $en_id );
		if ( ! $en ) {
			return array();
		}
		$values  = array(
			Content::TERM_NAME => '' !== trim( $he->name ) && $he->name !== $en->name ? (string) $he->name : '',
			Content::TERM_DESC => '' !== trim( $he->description ) && $he->description !== $en->description ? (string) $he->description : '',
			Slugs::TERM_META   => '',
		);
		$he_slug = Slugs::normalize( (string) $he->slug );
		if ( '' !== $he_slug && $he_slug !== $en->slug ) {
			$values[ Slugs::TERM_META ] = $he_slug;
		}
		return $values;
	}

	/**
	 * Hebrew names of product attributes, from WPML String Translation.
	 *
	 * @param bool $overwrite Replace filled values.
	 */
	private function migrate_attribute_labels( bool $overwrite ): void {
		global $wpdb;
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) || ! $this->table_exists( $wpdb->prefix . 'icl_strings' ) ) {
			return;
		}
		$saved = Attributes::labels();
		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$label = (string) $attribute->attribute_label;
			$he    = (string) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT st.value FROM {$wpdb->prefix}icl_strings s JOIN {$wpdb->prefix}icl_string_translations st ON st.string_id = s.id
					WHERE BINARY s.value = %s AND st.language = %s AND st.status = 10 AND st.value <> '' ORDER BY s.id LIMIT 1",
					$label,
					self::TARGET
				)
			);
			if ( '' === $he || $he === $label ) {
				continue;
			}
			$current = $saved[ $attribute->attribute_name ] ?? '';
			if ( $current === $he || ( '' !== $current && ! $overwrite ) ) {
				continue;
			}
			$this->count( 'attribute names copied' );
			if ( ! $this->dry ) {
				Attributes::set( $attribute->attribute_name, $he );
			}
		}
	}

	/**
	 * Assign each Hebrew menu to the Hebrew twin of its English menu's location.
	 *
	 * @param bool $overwrite Replace assigned locations.
	 */
	private function migrate_menu_locations( bool $overwrite ): void {
		$menus     = $this->menu_pairs();
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		$locations = is_array( $locations ) ? $locations : array();
		$changed   = false;
		foreach ( $locations as $location => $menu_id ) {
			$twin = $location . '_he';
			if ( str_ends_with( (string) $location, '_he' ) || ! isset( $menus[ (int) $menu_id ] ) || ! array_key_exists( $twin, get_registered_nav_menus() ) ) {
				continue;
			}
			if ( ! empty( $locations[ $twin ] ) && ! $overwrite ) {
				continue;
			}
			if ( (int) ( $locations[ $twin ] ?? 0 ) === $menus[ (int) $menu_id ] ) {
				continue;
			}
			$locations[ $twin ] = $menus[ (int) $menu_id ];
			$changed            = true;
			$this->count( 'menu locations set' );
		}
		if ( $changed && ! $this->dry ) {
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}

	/**
	 * Page settings (front page, WooCommerce pages, wishlist) that name a Hebrew copy: name the
	 * English page instead.
	 */
	private function remap_page_options(): void {
		$posts = $this->post_map();
		foreach ( self::PAGE_OPTIONS as $option ) {
			$id = (int) get_option( $option );
			if ( $id > 0 && isset( $posts[ $id ] ) ) {
				$this->count( 'page settings relinked' );
				if ( ! $this->dry ) {
					update_option( $option, $posts[ $id ] );
				}
			}
		}
		$settings = (array) get_option( 'shevach_core_settings', array() );
		$wishlist = (int) ( $settings['wishlist_page'] ?? 0 );
		if ( $wishlist > 0 && isset( $posts[ $wishlist ] ) ) {
			$this->count( 'page settings relinked' );
			if ( ! $this->dry ) {
				$settings['wishlist_page'] = $posts[ $wishlist ];
				update_option( 'shevach_core_settings', $settings );
			}
		}
	}

	/**
	 * Menu items that link to a Hebrew copy: link them to the English item instead.
	 */
	private function remap_menu_items(): void {
		global $wpdb;
		$posts = $this->post_map();
		$terms = $this->term_map();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT t.post_id, t.meta_value AS type, o.meta_id, o.meta_value AS object_id
			FROM {$wpdb->postmeta} t JOIN {$wpdb->postmeta} o ON o.post_id = t.post_id AND o.meta_key = '_menu_item_object_id'
			WHERE t.meta_key = '_menu_item_type' AND t.meta_value IN ('post_type', 'taxonomy')"
		);
		foreach ( (array) $rows as $row ) {
			$map = 'post_type' === $row->type ? $posts : $terms;
			$id  = (int) $row->object_id;
			if ( ! isset( $map[ $id ] ) ) {
				continue;
			}
			$this->count( 'menu items relinked' );
			if ( ! $this->dry ) {
				update_post_meta( (int) $row->post_id, '_menu_item_object_id', (string) $map[ $id ] );
			}
		}
	}

	/**
	 * Reviews and comments on a Hebrew copy: move them to the English item.
	 */
	private function remap_comments(): void {
		global $wpdb;
		$moved = array();
		foreach ( $this->post_map() as $he => $en ) {
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID = %d", $he ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! $count ) {
				continue;
			}
			$this->count( 'comments moved', $count );
			if ( ! $this->dry ) {
				$wpdb->update( $wpdb->comments, array( 'comment_post_ID' => $en ), array( 'comment_post_ID' => $he ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				clean_comment_cache( $wpdb->get_col( $wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d", $en ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$moved[ $en ] = $he;
			}
		}
		foreach ( $moved as $en => $he ) {
			wp_update_comment_count_now( $en );
			wp_update_comment_count_now( $he );
			if ( class_exists( '\WC_Comments' ) && 'product' === get_post_type( $en ) ) {
				\WC_Comments::clear_transients( $en );
			}
		}
	}

	/**
	 * English items filed under a Hebrew term copy: file them under the English term too.
	 */
	private function remap_term_relationships(): void {
		global $wpdb;
		$copies = $this->post_map();
		foreach ( $this->term_pairs() as $pair ) {
			$tt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = %s", $pair['he'], $pair['taxonomy'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! $tt ) {
				continue;
			}
			$objects = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $tt ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			foreach ( $objects as $object_id ) {
				if ( isset( $copies[ $object_id ] ) || 'nav_menu' === $pair['taxonomy'] ) {
					continue; // A Hebrew copy itself: it goes away with cleanup.
				}
				if ( $this->has_term( $object_id, $pair['en'], $pair['taxonomy'] ) ) {
					continue;
				}
				$this->count( 'term links added' );
				if ( ! $this->dry ) {
					wp_set_object_terms( $object_id, array( $pair['en'] ), $pair['taxonomy'], true );
				}
			}
		}
	}

	/**
	 * Order line items that name a Hebrew product copy: name the English product instead.
	 */
	private function remap_orders(): void {
		global $wpdb;
		$map        = $this->post_map();
		$item_meta  = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$lookup     = $wpdb->prefix . 'wc_order_product_lookup';
		$has_meta   = $this->table_exists( $item_meta );
		$has_lookup = $this->table_exists( $lookup );
		foreach ( $map as $he => $en ) {
			if ( $has_meta ) {
				$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$item_meta} WHERE meta_key IN ('_product_id', '_variation_id') AND meta_value = %s", (string) $he ) ); // phpcs:ignore WordPress.DB
				if ( $n ) {
					$this->count( 'order items relinked', $n );
					if ( ! $this->dry ) {
						$wpdb->query( $wpdb->prepare( "UPDATE {$item_meta} SET meta_value = %s WHERE meta_key IN ('_product_id', '_variation_id') AND meta_value = %s", (string) $en, (string) $he ) ); // phpcs:ignore WordPress.DB
					}
				}
			}
			if ( $has_lookup && ! $this->dry ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$lookup} SET product_id = %d WHERE product_id = %d", $en, $he ) ); // phpcs:ignore WordPress.DB
				$wpdb->query( $wpdb->prepare( "UPDATE {$lookup} SET variation_id = %d WHERE variation_id = %d", $en, $he ) ); // phpcs:ignore WordPress.DB
			}
		}
	}

	/**
	 * How many things still point at Hebrew copies.
	 *
	 * @return array<string, int>
	 */
	private function references(): array {
		global $wpdb;
		$posts = array_keys( $this->post_map() );
		$terms = array_keys( $this->term_map() );
		$out   = array(
			'page settings' => 0,
			'menu items'    => 0,
			'comments'      => 0,
			'orders'        => 0,
		);
		if ( ! $posts && ! $terms ) {
			return $out;
		}
		$named    = array_map( 'get_option', self::PAGE_OPTIONS );
		$named[]  = ( (array) get_option( 'shevach_core_settings', array() ) )['wishlist_page'] ?? 0;
		$post_ids = array_flip( $posts );
		foreach ( $named as $id ) {
			if ( isset( $post_ids[ (int) $id ] ) ) {
				++$out['page settings'];
			}
		}
		$rows     = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT t.meta_value AS type, o.meta_value AS object_id
			FROM {$wpdb->posts} p
			JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = '_menu_item_type'
			JOIN {$wpdb->postmeta} o ON o.post_id = p.ID AND o.meta_key = '_menu_item_object_id'
			WHERE p.post_type = 'nav_menu_item' AND p.post_status <> 'trash' AND t.meta_value IN ('post_type', 'taxonomy')"
		);
		$post_set = array_flip( $posts );
		$term_set = array_flip( $terms );
		foreach ( (array) $rows as $row ) {
			$set = 'post_type' === $row->type ? $post_set : $term_set;
			if ( isset( $set[ (int) $row->object_id ] ) ) {
				++$out['menu items'];
			}
		}
		foreach ( array_chunk( $posts, 500 ) as $chunk ) {
			$in               = implode( ',', array_map( 'intval', $chunk ) );
			$out['comments'] += (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID IN ({$in})" ); // phpcs:ignore WordPress.DB
			$item_meta        = $wpdb->prefix . 'woocommerce_order_itemmeta';
			$out['orders']   += $this->table_exists( $item_meta )
				? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$item_meta} WHERE meta_key IN ('_product_id', '_variation_id') AND meta_value IN ({$in})" ) // phpcs:ignore WordPress.DB
				: 0;
		}
		return $out;
	}

	/*
	 * ------------------------------------------------------------------
	 * URLs
	 * ------------------------------------------------------------------
	 */

	/**
	 * The Hebrew URL WPML served for a post: the copy's own path under /he/.
	 *
	 * @param int $en_id English post ID.
	 * @param int $he_id Hebrew copy ID.
	 */
	private function old_post_url( int $en_id, int $he_id ): string {
		if ( $this->front_page() === $en_id ) {
			return Links::localize_url( home_url( '/' ), self::TARGET );
		}
		$url = Language::run_in( self::SOURCE, static fn() => get_permalink( $he_id ) );
		return Links::localize_url( (string) $url, self::TARGET );
	}

	/**
	 * The Hebrew URL the built-in engine gives the English post.
	 *
	 * @param int $en_id English post ID.
	 */
	private function new_post_url( int $en_id ): string {
		if ( $this->front_page() === $en_id ) {
			// Also before migrate points page_on_front from a Hebrew copy at this page.
			return Links::localize_url( home_url( '/' ), self::TARGET );
		}
		return (string) Language::run_in( self::TARGET, static fn() => get_permalink( $en_id ) );
	}

	/**
	 * The English page that is (or becomes, once migrate relinks the setting) the front page.
	 *
	 * @return int Page ID, 0 when the front page shows posts.
	 */
	private function front_page(): int {
		if ( null === $this->front ) {
			$id          = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			$this->front = (int) ( $this->post_map()[ $id ] ?? $id );
		}
		return $this->front;
	}

	/**
	 * The Hebrew URL WPML served for a term.
	 *
	 * @param int    $he_id    Hebrew term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	private function old_term_url( int $he_id, string $taxonomy ): string {
		$url = Language::run_in( self::SOURCE, static fn() => get_term_link( $he_id, $taxonomy ) );
		return is_string( $url ) ? Links::localize_url( $url, self::TARGET ) : '';
	}

	/**
	 * The Hebrew URL the built-in engine gives the English term.
	 *
	 * @param int    $en_id    English term ID.
	 * @param string $taxonomy Taxonomy.
	 */
	private function new_term_url( int $en_id, string $taxonomy ): string {
		$url = Language::run_in( self::TARGET, static fn() => get_term_link( $en_id, $taxonomy ) );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Whether two URLs are the same page (percent-encoding case and trailing slash ignored).
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 */
	private static function same_url( string $a, string $b ): bool {
		$norm = static fn( string $u ): string => untrailingslashit( mb_strtolower( rawurldecode( $u ) ) );
		return $norm( $a ) === $norm( $b );
	}

	/*
	 * ------------------------------------------------------------------
	 * WPML data
	 * ------------------------------------------------------------------
	 */

	/**
	 * Post types whose Hebrew copies are migrated and retired.
	 *
	 * @return array<int, string>
	 */
	private function post_types(): array {
		/**
		 * Post types handled by the WPML migration.
		 *
		 * @param array<int, string> $types Post types.
		 */
		return (array) apply_filters( 'shevach_wpml_post_types', array_merge( Content::post_types(), array( 'product_variation' ) ) );
	}

	/**
	 * English/Hebrew post pairs.
	 *
	 * @return array<int, array{element_type: string, en: int, he: int}>
	 */
	private function post_pairs(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		global $wpdb;
		$table = $this->table();
		$types = array_map( static fn( string $t ): string => 'post_' . $t, $this->post_types() );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT s.element_type, s.element_id AS en, t.element_id AS he
				FROM {$table} s JOIN {$table} t ON t.trid = s.trid AND t.language_code = %s AND t.element_type = s.element_type
				WHERE s.language_code = %s AND s.element_type IN ({$in}) AND s.element_id IS NOT NULL AND t.element_id IS NOT NULL
				ORDER BY s.element_id", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( self::TARGET, self::SOURCE ), $types )
			),
			ARRAY_A
		);
		$cache = array_map(
			static fn( array $r ): array => array(
				'element_type' => (string) $r['element_type'],
				'en'           => (int) $r['en'],
				'he'           => (int) $r['he'],
			),
			(array) $rows
		);
		return $cache;
	}

	/**
	 * English/Hebrew term pairs (term IDs, not term_taxonomy IDs).
	 *
	 * @return array<int, array{element_type: string, taxonomy: string, en: int, he: int}>
	 */
	private function term_pairs(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		global $wpdb;
		$table = $this->table();
		$types = array_map( static fn( string $t ): string => 'tax_' . $t, Content::taxonomies() );
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT s.element_type, ts.taxonomy, ts.term_id AS en, tt.term_id AS he
				FROM {$table} s
				JOIN {$table} t ON t.trid = s.trid AND t.language_code = %s AND t.element_type = s.element_type
				JOIN {$wpdb->term_taxonomy} ts ON ts.term_taxonomy_id = s.element_id
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = t.element_id
				WHERE s.language_code = %s AND s.element_type IN ({$in})
				ORDER BY ts.term_id", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( self::TARGET, self::SOURCE ), $types )
			),
			ARRAY_A
		);
		$cache = array_map(
			static fn( array $r ): array => array(
				'element_type' => (string) $r['element_type'],
				'taxonomy'     => (string) $r['taxonomy'],
				'en'           => (int) $r['en'],
				'he'           => (int) $r['he'],
			),
			(array) $rows
		);
		return $cache;
	}

	/**
	 * Hebrew menu ID by English menu ID.
	 *
	 * @return array<int, int>
	 */
	private function menu_pairs(): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ts.term_id AS en, tt.term_id AS he FROM {$table} s
				JOIN {$table} t ON t.trid = s.trid AND t.language_code = %s AND t.element_type = s.element_type
				JOIN {$wpdb->term_taxonomy} ts ON ts.term_taxonomy_id = s.element_id
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = t.element_id
				WHERE s.language_code = %s AND s.element_type = 'tax_nav_menu'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::TARGET,
				self::SOURCE
			)
		);
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->en ] = (int) $row->he;
		}
		return $out;
	}

	/**
	 * English post ID by Hebrew copy ID.
	 *
	 * @return array<int, int>
	 */
	private function post_map(): array {
		$map = array();
		foreach ( $this->post_pairs() as $pair ) {
			$map[ $pair['he'] ] = $pair['en'];
		}
		return $map;
	}

	/**
	 * English term ID by Hebrew term ID.
	 *
	 * @return array<int, int>
	 */
	private function term_map(): array {
		$map = array();
		foreach ( $this->term_pairs() as $pair ) {
			$map[ $pair['he'] ] = $pair['en'];
		}
		return $map;
	}

	/**
	 * Hebrew items with no English original.
	 *
	 * @return array<int, array{element_type: string, id: int, title: string}>
	 */
	private function target_only(): array {
		global $wpdb;
		$table = $this->table();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT t.element_type, t.element_id FROM {$table} t
				LEFT JOIN {$table} s ON s.trid = t.trid AND s.language_code = %s
				WHERE t.language_code = %s AND s.translation_id IS NULL AND t.element_id IS NOT NULL
				AND ( t.element_type LIKE 'post\\_%%' OR t.element_type LIKE 'tax\\_%%' )
				ORDER BY t.element_type, t.element_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::SOURCE,
				self::TARGET
			)
		);
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$id    = (int) $row->element_id;
			$title = '';
			if ( str_starts_with( $row->element_type, 'post_' ) ) {
				$post = $this->raw_post( $id );
				if ( ! $post || 'trash' === $post->post_status || 'auto-draft' === $post->post_status ) {
					continue;
				}
				$title = $post->post_title . ' [' . $post->post_status . ']';
			} else {
				$term_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$term    = $term_id ? $this->raw_term( $term_id ) : null;
				if ( ! $term ) {
					continue;
				}
				$id    = $term_id;
				$title = $term->name;
			}
			$out[] = array(
				'element_type' => (string) $row->element_type,
				'id'           => $id,
				'title'        => $title,
			);
		}
		return $out;
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------
	 */

	/**
	 * A post as stored (raw fields: the language filters work on display, not on get_post()).
	 *
	 * @param int $id Post ID.
	 */
	private function raw_post( int $id ): ?\WP_Post {
		$post = get_post( $id );
		return $post instanceof \WP_Post ? $post : null;
	}

	/**
	 * A term as stored (no language filters).
	 *
	 * @param int $id Term ID.
	 * @return object|null Row with term_id, name, slug, taxonomy, description, parent.
	 */
	private function raw_term( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, tt.taxonomy, tt.description, tt.parent FROM {$wpdb->terms} t
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.term_id = %d LIMIT 1",
				$id
			)
		);
		return $row ? $row : null;
	}

	/**
	 * Whether an object is filed under a term.
	 *
	 * @param int    $object_id Object ID.
	 * @param int    $term_id   Term ID.
	 * @param string $taxonomy  Taxonomy.
	 */
	private function has_term( int $object_id, int $term_id, string $taxonomy ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id
				WHERE r.object_id = %d AND tt.term_id = %d AND tt.taxonomy = %s",
				$object_id,
				$term_id,
				$taxonomy
			)
		);
	}

	/**
	 * The WPML translations table.
	 */
	private function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'icl_translations';
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 */
	private function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Stop when there is no WPML data.
	 */
	private function require_tables(): void {
		if ( ! $this->table_exists( $this->table() ) ) {
			Output::error( 'No WPML data on this site (table ' . $this->table() . ' not found).' );
		}
	}

	/**
	 * Stop while WPML runs: it filters queries and syncs deletions between languages.
	 */
	private function require_inactive(): void {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) || defined( 'WCML_VERSION' ) ) {
			Output::error( 'Deactivate WPML (and WooCommerce Multilingual, String Translation) first: wp plugin deactivate sitepress-multilingual-cms woocommerce-multilingual wpml-string-translation' );
		}
	}

	/**
	 * Add to a counter.
	 *
	 * @param string $key Counter.
	 * @param int    $by  Amount.
	 */
	private function count( string $key, int $by = 1 ): void {
		$this->stats[ $key ] = ( $this->stats[ $key ] ?? 0 ) + $by;
	}

	/**
	 * Print the counters.
	 *
	 * @param string $message Closing message.
	 */
	private function report( string $message ): void {
		ksort( $this->stats );
		$items = array();
		foreach ( $this->stats as $key => $n ) {
			$items[] = array(
				'change' => $key,
				'count'  => $n,
			);
		}
		if ( $items ) {
			Output::table( $items, array( 'change', 'count' ) );
		} else {
			Output::log( 'Nothing to change.' );
		}
		Output::success( $message );
	}

	/**
	 * Write the URL list as CSV.
	 *
	 * @param string                         $file File path.
	 * @param array<int, array<int, string>> $urls Rows of [old, new].
	 */
	private function write_csv( string $file, array $urls ): void {
		$lines = array( 'old,new' );
		foreach ( $urls as $row ) {
			$lines[] = implode( ',', array_map( static fn( string $u ): string => '"' . str_replace( '"', '""', $u ) . '"', $row ) );
		}
		if ( false === file_put_contents( $file, implode( "\n", $lines ) . "\n" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			Output::error( "Could not write {$file}." );
		}
		Output::log( "URLs written to {$file}." );
	}

	/**
	 * Write a JSON backup of the copies about to be retired.
	 *
	 * @param string             $file  File path.
	 * @param array<int, object> $posts Posts.
	 * @param array<int, object> $terms Term rows.
	 */
	private function write_backup( string $file, array $posts, array $terms ): void {
		$data = array(
			'created' => gmdate( 'c' ),
			'site'    => home_url( '/' ),
			'posts'   => array(),
			'terms'   => array(),
		);
		foreach ( $posts as $post ) {
			$data['posts'][] = array(
				'post' => $post->to_array(),
				'meta' => get_post_meta( $post->ID ),
			);
		}
		foreach ( $terms as $term ) {
			$data['terms'][] = array(
				'term' => (array) $term,
				'meta' => get_term_meta( (int) $term->term_id ),
			);
		}
		$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! $json || false === file_put_contents( $file, $json ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			Output::error( "Could not write the backup to {$file}. Nothing was removed." );
		}
		chmod( $file, 0600 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
	}
}
