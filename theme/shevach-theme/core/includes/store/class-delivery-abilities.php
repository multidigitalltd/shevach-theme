<?php
/**
 * Delivery times as WordPress abilities (the Abilities API, WordPress 6.9+), so the store's
 * WhatsApp management bot ("Tzik", or any client the site's admin approves) can read them and
 * change them without code of its own for this theme: "closed for Passover", "deliveries on
 * Sunday the 18th too", "on Friday only until 13:00".
 *
 * Every ability runs as the WordPress user the client acts as, and only if that user may
 * manage WooCommerce. Writes go through the theme's own sanitizer (Store\Slots::sanitize),
 * touch only the delivery-time keys of the theme's settings, are read back, and put the
 * settings back as they were when the result is not what was asked. Nothing is written while
 * WooCommerce Delivery Slots (Iconic) is still active: its settings are the ones in use then.
 *
 * Abilities, in pairs a client can use as change and undo:
 *  · shevach/get-delivery-times                         read only
 *  · shevach/close-delivery-dates  ↔ reopen-delivery-dates  {from, to, name}
 *  · shevach/add-delivery-date     ↔ remove-delivery-date   {date}
 *  · shevach/set-delivery-hours    {day: weekday|friday, slots, order_until}
 *  · shevach/set-delivery-days     {days, days_ahead, same_day}
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use DateTimeImmutable;
use Shevach\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery_Abilities.
 */
final class Delivery_Abilities {

	/**
	 * Ability category.
	 */
	public const CATEGORY = 'shevach-delivery';

	/**
	 * Most closed ranges and extra dates kept (as the settings form).
	 */
	private const MAX_LINES = 100;

	/**
	 * Longest closed range, in days.
	 */
	private const MAX_RANGE = 366;

	/**
	 * Dates listed in the read's "next_dates".
	 */
	private const NEXT = 14;

	/**
	 * Hook in (only where the Abilities API exists).
	 */
	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'abilities' ) );
	}

	/**
	 * The category.
	 */
	public static function category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => 'Delivery times (Shevach)',
				'description' => 'The delivery dates and times customers choose at checkout.',
			)
		);
	}

	/**
	 * The abilities.
	 */
	public static function abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$date  = array(
			'type'    => 'string',
			'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
		);
		$range = array(
			'type'                 => 'object',
			'properties'           => array(
				'from' => $date + array( 'description' => 'First closed date, YYYY-MM-DD (today or later).' ),
				'to'   => array(
					'type'        => 'string',
					'pattern'     => '^(\\d{4}-\\d{2}-\\d{2})?$',
					'description' => 'Last closed date, YYYY-MM-DD. Empty or left out = the same as from.',
				),
				'name' => array(
					'type'        => 'string',
					'maxLength'   => 100,
					'description' => 'Why it is closed, for the store ("Passover"). Optional.',
				),
			),
			'required'             => array( 'from' ),
			'additionalProperties' => false,
		);
		$one   = array(
			'type'                 => 'object',
			'properties'           => array( 'date' => $date + array( 'description' => 'YYYY-MM-DD, today or later.' ) ),
			'required'             => array( 'date' ),
			'additionalProperties' => false,
		);
		$add   = array(
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => true,
		);
		$set   = array(
			'readonly'    => false,
			'destructive' => true,
			'idempotent'  => true,
		);

		self::ability(
			'get-delivery-times',
			'Get delivery times',
			'The delivery days and time slots customers choose at checkout: open weekdays (0 = Sunday … 5 = Friday; Saturday never), the time slots of Sunday–Thursday and of Friday, closed dates (holidays), extra open dates, how many days ahead can be chosen, and the next dates on offer with their slots. in_use is false while the WooCommerce Delivery Slots plugin is still active (its own settings apply then).',
			array(
				'type'                 => 'object',
				'properties'           => array(),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'read',
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			)
		);
		self::ability( 'close-delivery-dates', 'Close delivery dates', 'Closes a date or a range of dates for delivery (a holiday): customers cannot choose them at checkout. Orders already placed do not change.', $range, 'close', $add );
		self::ability( 'reopen-delivery-dates', 'Reopen delivery dates', 'Removes a closed range (the one with exactly these dates), so customers can choose those dates again. The undo of close-delivery-dates.', $range, 'reopen', $add );
		self::ability( 'add-delivery-date', 'Add a delivery date', 'Opens one extra date for delivery that is not an open weekday (a Sunday before a holiday). Saturday can never be opened.', $one, 'add_date', $add );
		self::ability( 'remove-delivery-date', 'Remove an extra delivery date', 'Removes an extra date opened with add-delivery-date. The undo of add-delivery-date.', $one, 'remove_date', $add );
		self::ability(
			'set-delivery-hours',
			'Set delivery hours',
			'Replaces the time slots customers choose: of Sunday–Thursday (day = weekday) or of Friday (day = friday). Each slot is "HH:MM-HH:MM" (24 hours, the end after the start). An empty list leaves no delivery on those days. Optional order_until: slot => the last time it can be ordered for the same day ("HH:MM", before its end; "" = until it starts). A slot kept and not in order_until keeps its time.',
			array(
				'type'                 => 'object',
				'properties'           => array(
					'day'         => array(
						'type' => 'string',
						'enum' => array( 'weekday', 'friday' ),
					),
					'slots'       => array(
						'type'     => 'array',
						'maxItems' => 20,
						'items'    => array(
							'type'    => 'string',
							'pattern' => '^([01]\\d|2[0-3]):[0-5]\\d-([01]\\d|2[0-3]):[0-5]\\d$',
						),
					),
					'order_until' => array(
						'type'                 => 'object',
						'additionalProperties' => array(
							'type'    => 'string',
							'pattern' => '^(([01]\\d|2[0-3]):[0-5]\\d)?$',
						),
					),
				),
				'required'             => array( 'day', 'slots' ),
				'additionalProperties' => false,
			),
			'hours',
			$set
		);
		self::ability(
			'set-delivery-days',
			'Set delivery days',
			'Sets the weekdays open for delivery (0 = Sunday … 5 = Friday; Saturday is never open), how many days ahead customers can choose (1–365), and/or whether customers can order for today (same_day). Any of the three.',
			array(
				'type'                 => 'object',
				'properties'           => array(
					'days'       => array(
						'type'        => 'array',
						'uniqueItems' => true,
						'maxItems'    => 6,
						'items'       => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 5,
						),
					),
					'days_ahead' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 365,
					),
					'same_day'   => array(
						'type'        => 'boolean',
						'description' => 'Whether customers can order for today: each slot until its last order time (set-delivery-hours order_until; its start unless set).',
					),
				),
				'minProperties'        => 1,
				'additionalProperties' => false,
			),
			'days',
			$set
		);
	}

	/**
	 * Register one ability.
	 *
	 * @param string               $name        Name after "shevach/".
	 * @param string               $label       Label.
	 * @param string               $description Description.
	 * @param array<string, mixed> $input       Input schema.
	 * @param string               $method      Method of this class that runs it.
	 * @param array<string, bool>  $annotations Annotations.
	 */
	private static function ability( string $name, string $label, string $description, array $input, string $method, array $annotations ): void {
		wp_register_ability(
			'shevach/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'output_schema'       => self::output_schema(),
				'execute_callback'    => array( self::class, $method ),
				'permission_callback' => array( self::class, 'can' ),
				'meta'                => array( 'annotations' => $annotations ),
			)
		);
	}

	/**
	 * Who may run them: whoever manages the store.
	 */
	public static function can(): bool {
		return current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability (shop managers and admins).
	}

	/**
	 * What every ability returns: the delivery times as they are now.
	 *
	 * @return array<string, mixed>
	 */
	private static function output_schema(): array {
		$list = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);
		return array(
			'type'       => 'object',
			'properties' => array(
				'in_use'        => array( 'type' => 'boolean' ),
				'today'         => array( 'type' => 'string' ),
				'days'          => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'weekday_slots' => $list,
				'friday_slots'  => $list,
				'closed'        => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'from' => array( 'type' => 'string' ),
							'to'   => array( 'type' => 'string' ),
							'name' => array( 'type' => 'string' ),
						),
					),
				),
				'open_dates'    => $list,
				'days_ahead'    => array( 'type' => 'integer' ),
				'order_until'   => array(
					'type'        => 'object',
					'description' => 'Per day type, each slot => the last time it can be ordered for the same day ("HH:MM"; its start unless set).',
				),
				'same_day'      => array( 'type' => 'boolean' ),
				'next_dates'    => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'date'  => array( 'type' => 'string' ),
							'slots' => $list,
						),
					),
				),
			),
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Abilities.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Read.
	 *
	 * @return array<string, mixed>
	 */
	public static function read(): array {
		$values = self::values();
		$next   = array();
		foreach ( array_slice( Slots::dates(), 0, self::NEXT ) as $date ) {
			$next[] = array(
				'date'  => $date,
				'slots' => Slots::slots_on( $date ),
			);
		}
		return array(
			'in_use'        => ! Slots::plugin_active(),
			'today'         => self::today(),
			'days'          => array_map( 'intval', array_filter( explode( ',', (string) $values['slot_days'] ), 'strlen' ) ),
			'weekday_slots' => array_keys( Slots::entries( $values['slots_weekday'] ) ),
			'friday_slots'  => array_keys( Slots::entries( $values['slots_friday'] ) ),
			'order_until'   => array(
				'weekday' => self::until( $values['slots_weekday'] ),
				'friday'  => self::until( $values['slots_friday'] ),
			),
			'closed'        => self::closed( $values['slot_closed'] ),
			'open_dates'    => self::lines( $values['slot_open_dates'] ),
			'days_ahead'    => (int) $values['slot_days_ahead'],
			'same_day'      => '' !== (string) $values['slot_same_day'],
			'next_dates'    => $next,
		);
	}

	/**
	 * Close a date or a range.
	 *
	 * @param mixed $input {from, to, name}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function close( $input = null ) {
		$range = self::range( $input );
		if ( $range instanceof WP_Error ) {
			return $range;
		}
		$values = self::values();
		$closed = self::closed( $values['slot_closed'] );
		foreach ( $closed as $row ) {
			if ( $row['from'] === $range['from'] && $row['to'] === $range['to'] ) {
				return self::read(); // Already closed: nothing to do.
			}
		}
		if ( count( $closed ) >= self::MAX_LINES ) {
			return new WP_Error( 'shevach_too_many', 'There are 100 closed ranges already. Reopen an old one first.' );
		}
		$closed[]              = $range;
		$values['slot_closed'] = self::closed_text( $closed );
		return self::write( $values );
	}

	/**
	 * Reopen a closed range (the one with exactly these dates).
	 *
	 * @param mixed $input {from, to, name}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function reopen( $input = null ) {
		$range = self::range( $input, false );
		if ( $range instanceof WP_Error ) {
			return $range;
		}
		$values = self::values();
		$closed = self::closed( $values['slot_closed'] );
		$left   = array_values( array_filter( $closed, static fn( array $row ): bool => ! ( $row['from'] === $range['from'] && $row['to'] === $range['to'] ) ) );
		if ( count( $left ) === count( $closed ) ) {
			return new WP_Error( 'shevach_not_closed', 'No closed range has exactly these dates. Read get-delivery-times for the closed ranges.' );
		}
		$values['slot_closed'] = self::closed_text( $left );
		return self::write( $values );
	}

	/**
	 * Open an extra date.
	 *
	 * @param mixed $input {date}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function add_date( $input = null ) {
		$date = self::date( is_array( $input ) ? ( $input['date'] ?? '' ) : '', 'date' );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		if ( '6' === wp_date( 'w', (int) strtotime( $date . ' 12:00:00' ), wp_timezone() ) ) {
			return new WP_Error( 'shevach_saturday', 'Saturday is never open for delivery.' );
		}
		$values = self::values();
		foreach ( self::closed( $values['slot_closed'] ) as $row ) {
			if ( $row['from'] <= $date && $date <= $row['to'] ) {
				return new WP_Error( 'shevach_closed', sprintf( 'That date is inside a closed range (%1$s to %2$s%3$s): reopen the range first, then add the date.', $row['from'], $row['to'], '' !== $row['name'] ? ', ' . $row['name'] : '' ) );
			}
		}
		$open = self::lines( $values['slot_open_dates'] );
		if ( in_array( $date, $open, true ) ) {
			return self::read();
		}
		if ( count( $open ) >= self::MAX_LINES ) {
			return new WP_Error( 'shevach_too_many', 'There are 100 extra dates already. Remove an old one first.' );
		}
		$open[]                    = $date;
		$values['slot_open_dates'] = implode( "\n", $open );
		return self::write( $values );
	}

	/**
	 * Remove an extra date.
	 *
	 * @param mixed $input {date}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function remove_date( $input = null ) {
		$date = self::date( is_array( $input ) ? ( $input['date'] ?? '' ) : '', 'date', false );
		if ( $date instanceof WP_Error ) {
			return $date;
		}
		$values = self::values();
		$open   = self::lines( $values['slot_open_dates'] );
		if ( ! in_array( $date, $open, true ) ) {
			return new WP_Error( 'shevach_not_open', 'This date is not an extra delivery date.' );
		}
		$values['slot_open_dates'] = implode( "\n", array_diff( $open, array( $date ) ) );
		return self::write( $values );
	}

	/**
	 * Replace the time slots of Sunday–Thursday or of Friday.
	 *
	 * @param mixed $input {day, slots}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function hours( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$day   = (string) ( $input['day'] ?? '' );
		if ( ! in_array( $day, array( 'weekday', 'friday' ), true ) || ! is_array( $input['slots'] ?? null ) ) {
			return new WP_Error( 'shevach_bad_input', 'day must be weekday or friday, and slots a list.' );
		}
		$slots = array();
		foreach ( $input['slots'] as $slot ) {
			if ( ! is_string( $slot ) || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/D', $slot ) || substr( $slot, 0, 5 ) >= substr( $slot, 6 ) ) {
				return new WP_Error( 'shevach_bad_slot', 'Not a time slot (HH:MM-HH:MM, the end after the start): ' . ( is_string( $slot ) ? sanitize_text_field( $slot ) : gettype( $slot ) ) );
			}
			$slots[] = $slot;
		}
		$values = self::values();
		$key    = 'friday' === $day ? 'slots_friday' : 'slots_weekday';
		$before = Slots::entries( $values[ $key ] );
		$given  = is_array( $input['order_until'] ?? null ) ? $input['order_until'] : array();
		foreach ( $given as $slot => $until ) {
			if ( ! in_array( (string) $slot, $slots, true ) ) {
				return new WP_Error( 'shevach_bad_slot', 'order_until names a slot that is not in slots: ' . sanitize_text_field( (string) $slot ) );
			}
			if ( ! is_string( $until ) || ( '' !== $until && ( '' === Slots::clock( $until ) || $until >= substr( (string) $slot, 6 ) ) ) ) {
				return new WP_Error( 'shevach_bad_time', 'order_until for ' . sanitize_text_field( (string) $slot ) . ' is "HH:MM" before the slot ends, or "" for until it starts.' );
			}
		}
		$lines = array();
		foreach ( $slots as $slot ) {
			$until   = array_key_exists( $slot, $given ) ? (string) $given[ $slot ] : ( $before[ $slot ] ?? '' );
			$lines[] = '' === $until ? $slot : $slot . ' | ' . $until;
		}
		$values[ $key ] = implode( "\n", $lines );
		return self::write( $values );
	}

	/**
	 * Set the open weekdays and/or how many days ahead can be chosen.
	 *
	 * @param mixed $input {days, days_ahead, same_day_until}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function days( $input = null ) {
		$input  = is_array( $input ) ? $input : array();
		$values = self::values();
		if ( ! array_key_exists( 'days', $input ) && ! array_key_exists( 'days_ahead', $input ) && ! array_key_exists( 'same_day', $input ) ) {
			return new WP_Error( 'shevach_bad_input', 'Send days, days_ahead, same_day, or more than one.' );
		}
		if ( array_key_exists( 'same_day', $input ) ) {
			if ( ! is_bool( $input['same_day'] ) ) {
				return new WP_Error( 'shevach_bad_input', 'same_day is true or false.' );
			}
			$values['slot_same_day'] = $input['same_day'] ? 'yes' : '';
		}
		if ( array_key_exists( 'days', $input ) ) {
			$days = array();
			foreach ( (array) $input['days'] as $day ) {
				if ( ! is_int( $day ) || $day < 0 || $day > 5 ) {
					return new WP_Error( 'shevach_bad_day', 'A day is 0 (Sunday) to 5 (Friday); Saturday is never open.' );
				}
				$days[] = $day;
			}
			sort( $days );
			$values['slot_days'] = implode( ',', array_unique( $days ) );
		}
		if ( array_key_exists( 'days_ahead', $input ) ) {
			$ahead = $input['days_ahead'];
			if ( ! is_int( $ahead ) || $ahead < 1 || $ahead > 365 ) {
				return new WP_Error( 'shevach_bad_days_ahead', 'days_ahead is a whole number from 1 to 365.' );
			}
			$values['slot_days_ahead'] = $ahead;
		}
		return self::write( $values );
	}

	/*
	 * ------------------------------------------------------------------
	 * Reading and writing.
	 * ------------------------------------------------------------------
	 */

	/**
	 * The delivery-time settings in use by the theme, in their stored form.
	 *
	 * @return array<string, mixed>
	 */
	private static function values(): array {
		$input = array();
		foreach ( array_keys( Slots::DEFAULTS ) as $key ) {
			$value         = Settings::get( $key );
			$input[ $key ] = 'slot_days' === $key ? explode( ',', (string) $value ) : $value;
		}
		return Slots::sanitize( $input );
	}

	/**
	 * Save the six delivery-time keys, read them back, and put everything back on a mismatch.
	 *
	 * @param array<string, mixed> $values New values (stored form).
	 * @return array<string, mixed>|WP_Error The delivery times now.
	 */
	private static function write( array $values ) {
		if ( Slots::plugin_active() ) {
			return new WP_Error( 'shevach_plugin_active', 'WooCommerce Delivery Slots is still active and its own settings apply: change them there, or switch the plugin off first.' );
		}
		$values['slot_days'] = explode( ',', (string) $values['slot_days'] );
		$clean               = Slots::sanitize( $values );
		$before              = get_option( Settings::OPTION, array() );
		$saved               = is_array( $before ) ? $before : array();
		foreach ( $clean as $key => $value ) {
			$saved[ $key ] = $value;
		}
		// The settings screen's sanitizer (registered in wp-admin) takes the days as a list.
		if ( has_filter( 'sanitize_option_' . Settings::OPTION ) ) {
			$saved['slot_days'] = explode( ',', (string) $clean['slot_days'] );
		}
		update_option( Settings::OPTION, $saved );
		if ( self::values() !== $clean ) {
			// Put back the stored option as it was, past the settings screen's sanitizer (it would read the stored days as a list).
			$filter   = 'sanitize_option_' . Settings::OPTION;
			$callback = array( Settings::class, 'sanitize' );
			$priority = has_filter( $filter, $callback );
			if ( false !== $priority ) {
				remove_filter( $filter, $callback, $priority );
			}
			update_option( Settings::OPTION, $before );
			if ( false !== $priority ) {
				add_filter( $filter, $callback, $priority );
			}
			return new WP_Error( 'shevach_not_saved', 'The change was not saved as asked, so the delivery times were left as they were.' );
		}
		return self::read();
	}

	/**
	 * Each slot's last order time for the same day (its start unless set).
	 *
	 * @param mixed $text A slots setting.
	 * @return array<string, string>
	 */
	private static function until( $text ): array {
		$out = array();
		foreach ( Slots::entries( $text ) as $slot => $until ) {
			$out[ (string) $slot ] = '' !== $until ? $until : substr( (string) $slot, 0, 5 );
		}
		return $out;
	}

	/**
	 * Lines of a setting.
	 *
	 * @param mixed $text Text.
	 * @return array<int, string>
	 */
	private static function lines( $text ): array {
		return array_values( array_filter( array_map( 'trim', (array) preg_split( '/\R/', (string) $text ) ), 'strlen' ) );
	}

	/**
	 * Closed ranges as rows.
	 *
	 * @param mixed $text slot_closed ("from | to | name" or "from | name").
	 * @return array<int, array{from: string, to: string, name: string}>
	 */
	private static function closed( $text ): array {
		$rows = array();
		foreach ( self::lines( $text ) as $line ) {
			$parts  = array_map( 'trim', explode( '|', $line ) );
			$has_to = isset( $parts[1] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $parts[1] );
			$to     = $has_to ? $parts[1] : $parts[0];
			$name   = implode( ' | ', array_slice( $parts, $has_to ? 2 : 1 ) );
			$rows[] = array(
				'from' => $parts[0],
				'to'   => $to,
				'name' => $name,
			);
		}
		return $rows;
	}

	/**
	 * Rows back to slot_closed.
	 *
	 * @param array<int, array{from: string, to: string, name: string}> $rows Rows.
	 */
	private static function closed_text( array $rows ): string {
		return implode(
			"\n",
			array_map(
				static fn( array $row ): string => implode( ' | ', array_filter( array( $row['from'], $row['to'], $row['name'] ), 'strlen' ) ),
				$rows
			)
		);
	}

	/**
	 * A checked range from the input.
	 *
	 * @param mixed $input  {from, to, name}.
	 * @param bool  $future Whether the range must not have started.
	 * @return array{from: string, to: string, name: string}|WP_Error
	 */
	private static function range( $input, bool $future = true ) {
		$input = is_array( $input ) ? $input : array();
		$from  = self::date( $input['from'] ?? '', 'from', $future );
		if ( $from instanceof WP_Error ) {
			return $from;
		}
		$to = '' === (string) ( $input['to'] ?? '' ) ? $from : self::date( $input['to'], 'to', $future );
		if ( $to instanceof WP_Error ) {
			return $to;
		}
		if ( $to < $from ) {
			return new WP_Error( 'shevach_backwards', 'to is before from.' );
		}
		$days = ( new DateTimeImmutable( $from ) )->diff( new DateTimeImmutable( $to ) )->days;
		if ( $days > self::MAX_RANGE ) {
			return new WP_Error( 'shevach_too_long', 'A closed range is one year at most.' );
		}
		$name = is_string( $input['name'] ?? '' ) ? (string) ( $input['name'] ?? '' ) : '';
		$name = trim( str_replace( '|', '/', sanitize_text_field( $name ) ) );
		if ( mb_strlen( $name ) > 100 || preg_match( '/^\d{4}-\d{2}-\d{2}$/', $name ) ) {
			return new WP_Error( 'shevach_bad_name', 'name is a short text (100 characters at most), not a date.' );
		}
		return array(
			'from' => $from,
			'to'   => $to,
			'name' => $name,
		);
	}

	/**
	 * A checked date (YYYY-MM-DD, a real date, today or later when $future).
	 *
	 * @param mixed  $value  Value.
	 * @param string $field  Field name, for the error.
	 * @param bool   $future Whether a past date is refused.
	 * @return string|WP_Error
	 */
	private static function date( $value, string $field, bool $future = true ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return new WP_Error( 'shevach_bad_date', $field . ' is not a date (YYYY-MM-DD).' );
		}
		if ( $future && $value < self::today() ) {
			return new WP_Error( 'shevach_past_date', $field . ' is in the past (today is ' . self::today() . ').' );
		}
		return $value;
	}

	/**
	 * Today in the site's time zone.
	 */
	private static function today(): string {
		return ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
	}
}
