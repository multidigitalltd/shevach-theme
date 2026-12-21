<?php
/**
 * Output of the WPML migration: WP-CLI's when it runs as a command, collected lines when it
 * runs from the admin screen (Migration\Screen), where an error ends the step with an
 * exception instead of exiting.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Migration;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Migration output.
 */
final class Output {

	/**
	 * Collected lines, or null when printing through WP-CLI.
	 *
	 * @var array<int, array{0: string, 1: string}>|null
	 */
	private static ?array $lines = null;

	/**
	 * Collect from now on (admin screen).
	 */
	public static function capture(): void {
		self::$lines = array();
	}

	/**
	 * Stop collecting and return the lines: [type, text].
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function release(): array {
		$lines       = (array) self::$lines;
		self::$lines = null;
		return $lines;
	}

	/**
	 * Whether lines are collected.
	 */
	private static function capturing(): bool {
		return null !== self::$lines;
	}

	/**
	 * Add a line.
	 *
	 * @param string $type log, warning, success or error.
	 * @param string $text Text.
	 */
	private static function add( string $type, string $text ): void {
		self::$lines[] = array( $type, $text );
	}

	/**
	 * Informational line.
	 *
	 * @param string $text Text.
	 */
	public static function log( string $text ): void {
		self::capturing() ? self::add( 'log', $text ) : WP_CLI::log( $text );
	}

	/**
	 * Warning.
	 *
	 * @param string $text Text.
	 */
	public static function warning( string $text ): void {
		self::capturing() ? self::add( 'warning', $text ) : WP_CLI::warning( $text );
	}

	/**
	 * Success line.
	 *
	 * @param string $text Text.
	 */
	public static function success( string $text ): void {
		self::capturing() ? self::add( 'success', $text ) : WP_CLI::success( $text );
	}

	/**
	 * Stop with an error.
	 *
	 * @param string $text Text.
	 * @throws Failed When collecting (the admin screen stops the step).
	 */
	public static function error( string $text ): void {
		if ( self::capturing() ) {
			self::add( 'error', $text );
			throw new Failed( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught and escaped by the screen.
		}
		WP_CLI::error( $text );
	}

	/**
	 * Ask before a destructive step (the screen asks with its own checkbox).
	 *
	 * @param string $question   Question.
	 * @param array  $assoc_args Flags (--yes skips).
	 */
	public static function confirm( string $question, array $assoc_args ): void {
		if ( ! self::capturing() ) {
			WP_CLI::confirm( $question, $assoc_args );
		}
	}

	/**
	 * A table: printed, or one line per row.
	 *
	 * @param array    $items  Rows.
	 * @param string[] $fields Columns.
	 */
	public static function table( array $items, array $fields ): void {
		if ( ! self::capturing() ) {
			WP_CLI\Utils\format_items( 'table', $items, $fields );
			return;
		}
		foreach ( $items as $item ) {
			$item = (array) $item;
			self::add( 'log', implode( ' · ', array_map( static fn( $f ) => (string) ( $item[ $f ] ?? '' ), $fields ) ) );
		}
	}

	/**
	 * A flag's value.
	 *
	 * @param array  $assoc_args Flags.
	 * @param string $name       Flag.
	 */
	public static function flag( array $assoc_args, string $name ): bool {
		if ( ! self::capturing() ) {
			return (bool) WP_CLI\Utils\get_flag_value( $assoc_args, $name, false );
		}
		return ! empty( $assoc_args[ $name ] );
	}

	/**
	 * A progress bar (WP-CLI only; the screen shows the totals).
	 *
	 * @param string $label Label.
	 * @param int    $count Steps.
	 * @return object Something with tick() and finish().
	 */
	public static function progress( string $label, int $count ): object {
		if ( ! self::capturing() ) {
			return WP_CLI\Utils\make_progress_bar( $label, $count );
		}
		return new class() {
			/** No-op. */
			public function tick(): void {}
			/** No-op. */
			public function finish(): void {}
		};
	}
}
