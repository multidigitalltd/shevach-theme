<?php
/**
 * Delivery date and time at checkout (replaces WooCommerce Delivery Slots by Iconic).
 *
 * The customer picks a date from the days the store delivers on, then one of that day's time
 * slots (Friday has its own). Closed dates (holidays) are left out; extra dates can be opened
 * (a Sunday before a holiday). The server checks the choice again when the order is placed.
 *
 * The order keeps Iconic's own meta keys (jckwds_date, jckwds_date_ymd, jckwds_timeslot,
 * jckwds_timestamp), so orders placed with the plugin and with the theme read the same, in
 * the order screen, the orders list, the emails and the customer's order page. While the
 * plugin is active the theme stands aside; on first use its settings are read from the
 * plugin's own option (jckwds_settings).
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use DateTimeImmutable;
use Shevach\Core\Settings;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery slots.
 */
final class Slots {

	public const DATE = 'shevach_slot_date';
	public const TIME = 'shevach_slot_time';

	private const META_DATE  = 'jckwds_date';
	private const META_YMD   = 'jckwds_date_ymd';
	private const META_TIME  = 'jckwds_timeslot';
	private const META_STAMP = 'jckwds_timestamp';

	/**
	 * Settings as the live site has them in the plugin (December 2026), used when neither the
	 * theme nor the plugin has any.
	 *
	 * @var array<string, mixed>
	 */
	public const DEFAULTS = array(
		'slot_days'       => '1,2,3,4,5',
		'slots_weekday'   => "09:00-20:00\n11:00-13:30\n13:30-16:00\n16:00-20:00",
		'slots_friday'    => "09:00-15:00\n11:00-13:30\n13:30-15:00",
		'slot_open_dates' => '',
		'slot_closed'     => "2026-12-11 | 2026-12-13 | Closed for orders\n2026-12-18 | 2026-12-20 | Closed for orders",
		'slot_days_ahead' => 30,
		'slot_same_day'   => '',
	);

	private const NONCE = 'shevach_slot_nonce';

	/**
	 * Values read from the plugin's option, once per request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $imported = null;

	/**
	 * Hook in (after WooCommerce has loaded, so the plugin check sees it).
	 */
	public static function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'hook' ) );
	}

	/**
	 * Hook the checkout, the order and its screens, unless the plugin still does this.
	 */
	public static function hook(): void {
		if ( self::plugin_active() ) {
			return;
		}
		add_action( 'woocommerce_after_checkout_billing_form', array( self::class, 'render' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'save' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ), 20 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( self::class, 'admin_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'admin_save' ), 50 );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'column' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( self::class, 'columns' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_filter( 'woocommerce_email_order_meta_fields', array( self::class, 'email_fields' ), 10, 3 );
		add_action( 'woocommerce_order_details_after_customer_details', array( self::class, 'order_details' ), 5 );
	}

	/**
	 * Whether WooCommerce Delivery Slots by Iconic is still active.
	 */
	public static function plugin_active(): bool {
		if ( class_exists( 'Iconic_WDS', false ) || class_exists( 'JCK_WooCommerce_Delivery_Slots', false ) ) {
			return true;
		}
		foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
			if ( preg_match( '/delivery-?slots|jckwds/i', (string) $plugin ) ) {
				return true;
			}
		}
		return false;
	}

	/* ---- Settings ---------------------------------------------------------------------------- */

	/**
	 * A setting's first value, before the theme's settings are saved: the plugin's own, else the
	 * defaults.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function initial( string $key ) {
		if ( null === self::$imported ) {
			self::$imported = self::from_plugin( get_option( 'jckwds_settings', array() ) );
		}
		return self::$imported[ $key ] ?? ( self::DEFAULTS[ $key ] ?? null );
	}

	/**
	 * The plugin's settings in the theme's form: open weekdays, the time slots of Sunday to
	 * Thursday and of Friday, extra open dates, closed dates.
	 *
	 * @param mixed $plugin The plugin's option.
	 * @return array<string, mixed>
	 */
	public static function from_plugin( $plugin ): array {
		if ( ! is_array( $plugin ) || empty( $plugin['timesettings_timesettings_timeslots'] ) ) {
			return array();
		}
		$days  = array_map( 'intval', array_values( (array) ( $plugin['datesettings_datesettings_days'] ?? array() ) ) );
		$days  = array_values( array_filter( array_unique( $days ), static fn( int $d ): bool => $d >= 0 && $d <= 5 ) );
		$slots = array(
			'weekday' => array(),
			'friday'  => array(),
		);
		foreach ( (array) $plugin['timesettings_timesettings_timeslots'] as $row ) {
			$slot = self::slot( (string) ( $row['timefrom'] ?? '' ) . '-' . (string) ( $row['timeto'] ?? '' ) );
			if ( null === $slot ) {
				continue;
			}
			$on = array_map( 'strval', (array) ( $row['days'] ?? array() ) );
			if ( array_intersect( $on, array( '0', '1', '2', '3', '4' ) ) ) {
				$slots['weekday'][] = $slot;
			}
			if ( in_array( '5', $on, true ) ) {
				$slots['friday'][] = $slot;
			}
		}
		$open = array();
		foreach ( (array) ( $plugin['datesettings_datesettings_specific_days'] ?? array() ) as $row ) {
			$date = self::ymd( (string) ( $row['alt_date'] ?? '' ) );
			if ( '' !== $date ) {
				$open[] = $date;
			}
		}
		$closed = array();
		foreach ( (array) ( $plugin['holidays_holidays_holidays'] ?? array() ) as $row ) {
			$from = self::ymd( (string) ( $row['date'] ?? '' ) );
			if ( '' === $from ) {
				continue;
			}
			$to       = self::ymd( (string) ( $row['date_to'] ?? '' ) );
			$name     = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$closed[] = implode( ' | ', array_filter( array( $from, '' !== $to && $to !== $from ? $to : '', $name ), 'strlen' ) );
		}
		return array(
			'slot_days'       => implode( ',', $days ),
			'slots_weekday'   => implode( "\n", self::sorted( $slots['weekday'] ) ),
			'slots_friday'    => implode( "\n", self::sorted( $slots['friday'] ) ),
			'slot_open_dates' => implode( "\n", array_unique( $open ) ),
			'slot_closed'     => implode( "\n", $closed ),
		);
	}

	/**
	 * Clean the submitted settings (Settings::sanitize).
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $input ): array {
		$days = array();
		foreach ( (array) ( $input['slot_days'] ?? array() ) as $day ) {
			// The form's empty sentinel ('') is not a day: (int) '' would be Sunday.
			if ( ! is_scalar( $day ) || ! ctype_digit( (string) $day ) ) {
				continue;
			}
			$day = (int) $day;
			if ( $day <= 5 ) {
				$days[] = $day;
			}
		}
		$slots = static function ( $value ): string {
			$out = array();
			foreach ( self::entries( $value ) as $slot => $until ) {
				$out[] = '' === $until ? $slot : $slot . ' | ' . $until;
			}
			return implode( "\n", $out );
		};
		$open  = array();
		foreach ( (array) preg_split( '/\R/', (string) ( $input['slot_open_dates'] ?? '' ) ) as $line ) {
			$date = self::ymd( trim( (string) $line ) );
			if ( '' !== $date ) {
				$open[] = $date;
			}
		}
		$closed = array();
		foreach ( (array) preg_split( '/\R/', (string) ( $input['slot_closed'] ?? '' ) ) as $line ) {
			$range = self::closed_line( (string) $line );
			if ( null !== $range ) {
				$closed[] = implode( ' | ', array_filter( array( $range[0], $range[1] !== $range[0] ? $range[1] : '', $range[2] ), 'strlen' ) );
			}
		}
		return array(
			'slot_days'       => implode( ',', array_unique( $days ) ),
			'slots_weekday'   => $slots( $input['slots_weekday'] ?? '' ),
			'slots_friday'    => $slots( $input['slots_friday'] ?? '' ),
			'slot_open_dates' => implode( "\n", array_slice( array_unique( $open ), 0, 100 ) ),
			'slot_closed'     => implode( "\n", array_slice( $closed, 0, 100 ) ),
			'slot_days_ahead' => min( 365, max( 1, absint( $input['slot_days_ahead'] ?? self::DEFAULTS['slot_days_ahead'] ) ) ),
			'slot_same_day'   => empty( $input['slot_same_day'] ) ? '' : 'yes',
		);
	}

	/**
	 * "14:00" (also "9:30") as "HH:MM", or '' when it is not a time of day.
	 *
	 * @param string $text Time text.
	 */
	public static function clock( string $text ): string {
		return preg_match( '/^\s*([01]?\d|2[0-3]):([0-5]\d)\s*$/', $text, $m ) ? sprintf( '%02d:%s', $m[1], $m[2] ) : '';
	}

	/**
	 * Time slots with their last order time for the same day, sorted, without repeats:
	 * "11:00-13:30" => '' (until it starts) or "11:00-13:30" => "10:00".
	 *
	 * Takes the stored text (one slot a line: "11:00-13:30" or "11:00-13:30 | 10:00") or the
	 * settings form's rows (from, to, until). A last order time after the slot's end is dropped.
	 *
	 * @param mixed $value Text or rows.
	 * @return array<string, string>
	 */
	public static function entries( $value ): array {
		$lines = array();
		if ( is_array( $value ) ) {
			foreach ( $value as $row ) {
				if ( is_array( $row ) ) {
					$lines[] = (string) ( $row['from'] ?? '' ) . '-' . (string) ( $row['to'] ?? '' ) . ' | ' . (string) ( $row['until'] ?? '' );
				} elseif ( is_scalar( $row ) ) {
					$lines[] = (string) $row;
				}
			}
		} else {
			$lines = (array) preg_split( '/\R/', (string) $value );
		}
		$out = array();
		foreach ( $lines as $line ) {
			$parts = explode( '|', (string) $line, 2 );
			$slot  = self::slot( $parts[0] );
			if ( null === $slot || isset( $out[ $slot ] ) ) {
				continue;
			}
			$until        = self::clock( $parts[1] ?? '' );
			$out[ $slot ] = '' !== $until && $until < substr( $slot, 6, 5 ) ? $until : '';
		}
		ksort( $out, SORT_STRING );
		return $out;
	}

	/**
	 * The last time a slot can be ordered for the same day: its own, else its start.
	 *
	 * @param string $date Y-m-d.
	 * @param string $slot "11:00-13:30".
	 */
	public static function order_until( string $date, string $slot ): string {
		$day   = (int) gmdate( 'w', (int) strtotime( $date . ' 12:00:00 UTC' ) );
		$until = self::entries( Settings::get( 5 === $day ? 'slots_friday' : 'slots_weekday' ) )[ $slot ] ?? '';
		return '' !== $until ? $until : substr( $slot, 0, 5 );
	}

	/**
	 * The settings form rows (Settings › Shevach › Delivery times).
	 *
	 * @param string $option The settings option name.
	 */
	public static function render_settings( string $option ): void {
		$days  = self::open_days();
		$names = self::day_names();
		$area  = static function ( string $key, string $label, string $help, int $rows = 4 ) use ( $option ): void {
			$id = 'shevach-' . str_replace( '_', '-', $key );
			?>
			<tr>
				<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
				<td>
					<textarea class="large-text code" rows="<?php echo (int) $rows; ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $option . '[' . $key . ']' ); ?>" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>" dir="ltr"><?php echo esc_textarea( (string) Settings::get( $key ) ); ?></textarea>
					<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo esc_html( $help ); ?></p>
				</td>
			</tr>
			<?php
		};
		?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Delivery days', 'shevach-core' ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Delivery days', 'shevach-core' ); ?></legend>
					<?php foreach ( range( 0, 5 ) as $day ) : ?>
						<label style="margin-inline-end:16px"><input type="checkbox" name="<?php echo esc_attr( $option . '[slot_days][]' ); ?>" value="<?php echo (int) $day; ?>" <?php checked( in_array( $day, $days, true ) ); ?> /> <?php echo esc_html( $names[ $day ] ); ?></label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'A closed day can still be opened on chosen dates (below). No delivery on Saturday.', 'shevach-core' ); ?></p>
				</fieldset>
			</td>
		</tr>
		<?php
		self::render_slot_table( $option, 'slots_weekday', __( 'Time slots, Sunday to Thursday', 'shevach-core' ) );
		self::render_slot_table( $option, 'slots_friday', __( 'Time slots, Friday', 'shevach-core' ) );
		$area( 'slot_open_dates', __( 'Extra delivery dates', 'shevach-core' ), __( 'Dates to open although their day is closed (e.g. a Sunday before a holiday), one per line: 2026-03-29. They take the Sunday to Thursday time slots.', 'shevach-core' ), 3 );
		$area( 'slot_closed', __( 'Closed dates', 'shevach-core' ), __( 'Holidays and other closed days, one per line: a date, or from | to, and a name if you like: 2027-04-21 | 2027-04-29 | Passover', 'shevach-core' ) );
		?>
		<tr>
			<th scope="row"><label for="shevach-slot-days-ahead"><?php esc_html_e( 'Days the customer can choose ahead', 'shevach-core' ); ?></label></th>
			<td>
				<input class="small-text" type="number" min="1" max="365" id="shevach-slot-days-ahead" name="<?php echo esc_attr( $option . '[slot_days_ahead]' ); ?>" value="<?php echo (int) Settings::get( 'slot_days_ahead' ); ?>" />
				<p class="description"><?php esc_html_e( 'Counted from tomorrow.', 'shevach-core' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Orders for today', 'shevach-core' ); ?></th>
			<td>
				<label for="shevach-slot-same-day"><input type="checkbox" id="shevach-slot-same-day" name="<?php echo esc_attr( $option . '[slot_same_day]' ); ?>" value="yes" aria-describedby="shevach-slot-same-day-help" <?php checked( '' !== (string) Settings::get( 'slot_same_day' ) ); ?> /> <?php esc_html_e( 'Customers can choose today too', 'shevach-core' ); ?></label>
				<p class="description" id="shevach-slot-same-day-help"><?php esc_html_e( 'On a delivery day, each time slot can be chosen for today until its last order time (in the tables above). Off: delivery starts the next day.', 'shevach-core' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * A table of time slots: from, to, and the last order time for the same day, with two empty
	 * rows to add slots. Emptying a row's times removes it.
	 *
	 * @param string $option The settings option name.
	 * @param string $key    slots_weekday or slots_friday.
	 * @param string $label  The row label.
	 */
	private static function render_slot_table( string $option, string $key, string $label ): void {
		$rows   = self::entries( Settings::get( $key ) );
		$rows  += array(
			'+1' => '',
			'+2' => '',
		);
		$id     = 'shevach-' . str_replace( '_', '-', $key );
		$number = 0;
		?>
		<tr>
			<th scope="row" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( $label ); ?></th>
			<td>
				<table class="widefat striped shevach-slot-table" id="<?php echo esc_attr( $id ); ?>" aria-labelledby="<?php echo esc_attr( $id ); ?>-label" aria-describedby="<?php echo esc_attr( $id ); ?>-help" style="max-width:640px">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'From', 'shevach-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'To', 'shevach-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last order for the same day', 'shevach-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $rows as $slot => $until ) :
							$slot = (string) $slot;
							$real = null !== self::slot( $slot );
							$name = $option . '[' . $key . '][' . $number . ']';
							++$number;
							/* translators: %d: row number. */
							$row = sprintf( __( 'row %d', 'shevach-core' ), $number );
							?>
							<tr>
								<td><input type="time" name="<?php echo esc_attr( $name . '[from]' ); ?>" value="<?php echo esc_attr( $real ? substr( $slot, 0, 5 ) : '' ); ?>" aria-label="<?php echo esc_attr( __( 'From', 'shevach-core' ) . ', ' . $row ); ?>" /></td>
								<td><input type="time" name="<?php echo esc_attr( $name . '[to]' ); ?>" value="<?php echo esc_attr( $real ? substr( $slot, 6, 5 ) : '' ); ?>" aria-label="<?php echo esc_attr( __( 'To', 'shevach-core' ) . ', ' . $row ); ?>" /></td>
								<td><input type="time" name="<?php echo esc_attr( $name . '[until]' ); ?>" value="<?php echo esc_attr( (string) $until ); ?>" aria-label="<?php echo esc_attr( __( 'Last order for the same day', 'shevach-core' ) . ', ' . $row ); ?>" /></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description" id="<?php echo esc_attr( $id ); ?>-help"><?php esc_html_e( 'The customer sees the slots earliest first. Last order for the same day: until when the slot can be chosen for today (empty: until it starts). To add a slot, fill an empty row; to remove one, empty its times.', 'shevach-core' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/* ---- Dates and slots --------------------------------------------------------------------- */

	/**
	 * "11:00-13:30" (also "11:00 - 13:30", "11:00–13:30" or "9:00-15:00") as "11:00-13:30", or null.
	 *
	 * @param string $text Slot text.
	 */
	private static function slot( string $text ): ?string {
		if ( ! preg_match( '/^\s*([01]?\d|2[0-3]):([0-5]\d)\s*(?:-|–|—)\s*([01]?\d|2[0-3]):([0-5]\d)\s*$/u', $text, $m ) ) {
			return null;
		}
		$from = sprintf( '%02d:%s', $m[1], $m[2] );
		$to   = sprintf( '%02d:%s', $m[3], $m[4] );
		return $from < $to ? $from . '-' . $to : null;
	}

	/**
	 * Slots by start, then end, without repeats.
	 *
	 * @param array<int, string> $slots Slots.
	 * @return array<int, string>
	 */
	private static function sorted( array $slots ): array {
		$slots = array_values( array_unique( $slots ) );
		sort( $slots, SORT_STRING );
		return $slots;
	}

	/**
	 * A date as Y-m-d ("2026-03-29" or the plugin's "29/03/2026"), or ''.
	 *
	 * @param string $text Date text.
	 */
	private static function ymd( string $text ): string {
		$text = trim( $text );
		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $text, $m ) ) {
			$text = sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
		}
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}
		return $text;
	}

	/**
	 * A closed-dates line as [ from, to, name ], or null.
	 *
	 * @param string $line "2027-04-21 | 2027-04-29 | Passover" or "2027-04-21" or "2027-04-21 | Name".
	 * @return array{0: string, 1: string, 2: string}|null
	 */
	private static function closed_line( string $line ): ?array {
		$parts = array_map( 'trim', explode( '|', $line ) );
		$from  = self::ymd( $parts[0] ?? '' );
		if ( '' === $from ) {
			return null;
		}
		$to   = self::ymd( $parts[1] ?? '' );
		$name = '' === $to ? implode( ' | ', array_slice( $parts, 1 ) ) : implode( ' | ', array_slice( $parts, 2 ) );
		$to   = '' === $to || $to < $from ? $from : $to;
		return array( $from, $to, sanitize_text_field( $name ) );
	}

	/**
	 * Open weekdays (0 = Sunday … 5 = Friday).
	 *
	 * @return array<int, int>
	 */
	private static function open_days(): array {
		$days = array_map( 'intval', array_filter( explode( ',', (string) Settings::get( 'slot_days' ) ), 'strlen' ) );
		return array_values( array_filter( $days, static fn( int $d ): bool => $d >= 0 && $d <= 5 ) );
	}

	/**
	 * The time slots of a date's weekday.
	 *
	 * @param string $date Y-m-d.
	 * @return array<int, string>
	 */
	public static function slots_for( string $date ): array {
		$day = (int) gmdate( 'w', (int) strtotime( $date . ' 12:00:00 UTC' ) );
		if ( 6 === $day ) {
			return array();
		}
		return self::lines( 5 === $day ? 'slots_friday' : 'slots_weekday' );
	}

	/**
	 * The slots on offer for a date now: all of that day's slots, and on the same day (when
	 * orders for today are on) only those whose last order time (order_until) is still ahead.
	 *
	 * @param string                 $date Y-m-d.
	 * @param DateTimeImmutable|null $now  Now (tests).
	 * @return array<int, string>
	 */
	public static function slots_on( string $date, ?DateTimeImmutable $now = null ): array {
		$now   = $now ?? new DateTimeImmutable( 'now', wp_timezone() );
		$today = $now->format( 'Y-m-d' );
		if ( $date < $today ) {
			return array();
		}
		if ( $date > $today ) {
			return self::slots_for( $date );
		}
		if ( '' === (string) Settings::get( 'slot_same_day' ) ) {
			return array();
		}
		$time = $now->format( 'H:i' );
		return array_values(
			array_filter(
				self::slots_for( $date ),
				static fn( string $slot ): bool => self::order_until( $date, $slot ) > $time
			)
		);
	}

	/**
	 * The valid slots of a slots setting, sorted.
	 *
	 * @param string $key slots_weekday or slots_friday.
	 * @return array<int, string>
	 */
	private static function lines( string $key ): array {
		return array_map( 'strval', array_keys( self::entries( Settings::get( $key ) ) ) );
	}

	/**
	 * Whether a date is closed (a holiday or another closed day).
	 *
	 * @param string $date Y-m-d.
	 */
	private static function closed( string $date ): bool {
		foreach ( (array) preg_split( '/\R/', (string) Settings::get( 'slot_closed' ) ) as $line ) {
			$range = self::closed_line( (string) $line );
			if ( null !== $range && $date >= $range[0] && $date <= $range[1] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The dates the customer can choose now: today when orders for today are still open (see
	 * slots_on), then from tomorrow for the set number of days, on open weekdays and extra
	 * dates, without closed dates and days with no time slot.
	 *
	 * @param DateTimeImmutable|null $now Now (tests).
	 * @return array<int, string> Y-m-d.
	 */
	public static function dates( ?DateTimeImmutable $now = null ): array {
		$now   = $now ?? new DateTimeImmutable( 'now', wp_timezone() );
		$days  = self::open_days();
		$extra = array_map( array( self::class, 'ymd' ), (array) preg_split( '/\R/', (string) Settings::get( 'slot_open_dates' ) ) );
		$ahead = min( 365, max( 1, (int) Settings::get( 'slot_days_ahead' ) ) );
		$out   = array();
		for ( $i = 0; $i <= $ahead; $i++ ) {
			$day  = $now->modify( '+' . $i . ' days' );
			$date = $day->format( 'Y-m-d' );
			$open = in_array( (int) $day->format( 'w' ), $days, true ) || in_array( $date, $extra, true );
			if ( $open && ! self::closed( $date ) && self::slots_on( $date, $now ) ) {
				$out[] = $date;
			}
		}
		return $out;
	}

	/**
	 * Weekday names, Sunday first, in the page language.
	 *
	 * @return array<int, string>
	 */
	private static function day_names(): array {
		return array(
			__( 'Sunday', 'shevach-core' ),
			__( 'Monday', 'shevach-core' ),
			__( 'Tuesday', 'shevach-core' ),
			__( 'Wednesday', 'shevach-core' ),
			__( 'Thursday', 'shevach-core' ),
			__( 'Friday', 'shevach-core' ),
			__( 'Saturday', 'shevach-core' ),
		);
	}

	/**
	 * A date for people, in the page language: "Tuesday, December 22" / "יום שלישי, 22 בדצמבר".
	 * The names come with the theme, so they do not depend on WordPress's language pack.
	 *
	 * @param string $date Y-m-d.
	 */
	public static function format_date( string $date ): string {
		if ( '' === self::ymd( $date ) ) {
			return $date;
		}
		$months = array(
			1  => __( 'January', 'shevach-core' ),
			2  => __( 'February', 'shevach-core' ),
			3  => __( 'March', 'shevach-core' ),
			4  => __( 'April', 'shevach-core' ),
			5  => __( 'May', 'shevach-core' ),
			6  => __( 'June', 'shevach-core' ),
			7  => __( 'July', 'shevach-core' ),
			8  => __( 'August', 'shevach-core' ),
			9  => __( 'September', 'shevach-core' ),
			10 => __( 'October', 'shevach-core' ),
			11 => __( 'November', 'shevach-core' ),
			12 => __( 'December', 'shevach-core' ),
		);
		$time   = (int) strtotime( $date . ' 12:00:00 UTC' );
		return sprintf(
			/* translators: 1: weekday, 2: day of the month, 3: month. Hebrew: "%1$s, %2$s ב%3$s". */
			__( '%1$s, %3$s %2$s', 'shevach-core' ),
			self::day_names()[ (int) gmdate( 'w', $time ) ],
			gmdate( 'j', $time ),
			$months[ (int) gmdate( 'n', $time ) ]
		);
	}

	/**
	 * A slot for people: "11:00–13:30" (the plugin's "11:00 AM - 13:30 PM" as it was saved),
	 * isolated left to right, so a Hebrew page does not show it as "13:30–11:00".
	 *
	 * @param string $slot Slot.
	 */
	public static function format_slot( string $slot ): string {
		$clean = self::slot( $slot );
		return "\u{2066}" . ( null === $clean ? $slot : str_replace( '-', '–', $clean ) ) . "\u{2069}";
	}

	/* ---- Checkout ---------------------------------------------------------------------------- */

	/**
	 * Whether the current cart is delivered or picked up (not only virtual products).
	 */
	private static function cart_needs_slot(): bool {
		return function_exists( 'WC' ) && WC()->cart && WC()->cart->needs_shipping();
	}

	/**
	 * A posted value (WooCommerce checked the checkout nonce before validation and saving).
	 *
	 * @param string $key Field name.
	 */
	private static function posted( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by WooCommerce.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * The date and time fields, at the end of the customer's details (a section of that card).
	 */
	public static function render(): void {
		if ( ! self::cart_needs_slot() ) {
			return;
		}
		$dates   = self::dates();
		$options = array( '' => __( 'Choose a date', 'shevach-core' ) );
		$slots   = array();
		foreach ( $dates as $date ) {
			$options[ $date ] = self::format_date( $date );
			$slots[ $date ]   = array_map(
				static fn( string $slot ): array => array( $slot, self::format_slot( $slot ) ),
				self::slots_on( $date )
			);
		}
		$date  = self::posted( self::DATE );
		$date  = in_array( $date, $dates, true ) ? $date : '';
		$times = array( '' => __( 'Choose a date first', 'shevach-core' ) );
		foreach ( '' === $date ? array() : $slots[ $date ] as $slot ) {
			$times[ $slot[0] ] = $slot[1];
		}
		?>
		<fieldset id="shevach-slot" class="delivery-slot" data-slots="<?php echo esc_attr( (string) wp_json_encode( $slots ) ); ?>" data-legend-pickup="<?php esc_attr_e( 'Pickup date and time', 'shevach-core' ); ?>" data-choose="<?php esc_attr_e( 'Choose a time', 'shevach-core' ); ?>" data-first="<?php esc_attr_e( 'Choose a date first', 'shevach-core' ); ?>">
			<legend><?php esc_html_e( 'Delivery date and time', 'shevach-core' ); ?></legend>
			<?php if ( ! $dates ) : ?>
				<p class="delivery-slot__none" role="alert"><?php esc_html_e( 'There are no delivery dates open right now. Please call us.', 'shevach-core' ); ?></p>
			<?php endif; ?>
			<div class="delivery-slot__fields">
				<?php
				woocommerce_form_field(
					self::DATE,
					array(
						'type'     => 'select',
						'label'    => __( 'Date', 'shevach-core' ),
						'required' => true,
						'class'    => array( 'form-row-first' ),
						'options'  => $options,
					),
					$date
				);
				woocommerce_form_field(
					self::TIME,
					array(
						'type'     => 'select',
						'label'    => __( 'Time', 'shevach-core' ),
						'required' => true,
						'class'    => array( 'form-row-last' ),
						'options'  => $times,
					),
					self::posted( self::TIME )
				);
				?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * The words for the pickup legend (checkout.js reads the fieldset's data attributes).
	 */
	public static function assets(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() ) {
			return;
		}
		wp_add_inline_script( 'shevach-checkout', 'window.shevachSlotField=' . wp_json_encode( array( 'mode' => Checkout::MODE_FIELD ) ) . ';', 'before' );
	}

	/**
	 * The chosen date and time must still be on offer.
	 *
	 * @param mixed $data   Posted checkout data.
	 * @param mixed $errors Errors.
	 */
	public static function validate( $data, $errors ): void {
		if ( ! $errors instanceof \WP_Error || ! self::cart_needs_slot() ) {
			return;
		}
		$date = self::posted( self::DATE );
		$time = self::posted( self::TIME );
		if ( '' === $date ) {
			$errors->add( 'shevach_slot_date', __( 'Please choose a delivery date.', 'shevach-core' ) );
			return;
		}
		if ( ! in_array( $date, self::dates(), true ) ) {
			$errors->add( 'shevach_slot_date', __( 'The date you chose is no longer available. Please choose another date.', 'shevach-core' ) );
			return;
		}
		if ( '' === $time ) {
			$errors->add( 'shevach_slot_time', __( 'Please choose a delivery time.', 'shevach-core' ) );
		} elseif ( ! in_array( $time, self::slots_on( $date ), true ) ) {
			$errors->add( 'shevach_slot_time', __( 'Please choose one of the times offered for that date.', 'shevach-core' ) );
		}
	}

	/**
	 * Keep the choice on the order, under the plugin's keys.
	 *
	 * @param mixed $order Order.
	 * @param mixed $data  Posted data.
	 */
	public static function save( $order, $data = array() ): void {
		unset( $data );
		if ( ! $order instanceof WC_Order || ! self::cart_needs_slot() ) {
			return;
		}
		$date = self::posted( self::DATE );
		$time = self::posted( self::TIME );
		if ( in_array( $date, self::dates(), true ) && in_array( $time, self::slots_on( $date ), true ) ) {
			self::store( $order, $date, $time );
		}
	}

	/**
	 * Write a date and slot to the order meta (not saved here).
	 *
	 * @param WC_Order $order Order.
	 * @param string   $date  Y-m-d.
	 * @param string   $time  "11:00-13:30", or '' for none.
	 */
	private static function store( WC_Order $order, string $date, string $time ): void {
		$start = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . ( '' === $time ? '00:00' : substr( $time, 0, 5 ) ), wp_timezone() );
		$order->update_meta_data( self::META_YMD, str_replace( '-', '', $date ) );
		$order->update_meta_data( self::META_DATE, $start ? $start->format( 'd/m/Y' ) : $date );
		$order->update_meta_data( self::META_TIME, '' === $time ? '' : str_replace( '-', ' - ', $time ) );
		$order->update_meta_data( self::META_STAMP, $start ? (string) $start->getTimestamp() : '' );
	}

	/* ---- Showing it -------------------------------------------------------------------------- */

	/**
	 * An order's date as Y-m-d, from the plugin's keys ('' when none).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_date( WC_Order $order ): string {
		$ymd = preg_replace( '/\D/', '', (string) $order->get_meta( self::META_YMD ) );
		if ( 8 === strlen( (string) $ymd ) ) {
			return substr( $ymd, 0, 4 ) . '-' . substr( $ymd, 4, 2 ) . '-' . substr( $ymd, 6, 2 );
		}
		return self::ymd( (string) $order->get_meta( self::META_DATE ) );
	}

	/**
	 * An order's slot ("11:00-13:30" when it reads as one, else as saved).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_slot( WC_Order $order ): string {
		$saved = (string) $order->get_meta( self::META_TIME );
		$clean = self::slot( (string) preg_replace( '/\s*[AP]M\b/i', '', $saved ) );
		return $clean ?? $saved;
	}

	/**
	 * "Tuesday, December 22, 11:00–13:30", in the page language, or ''.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function describe( WC_Order $order ): string {
		$date = self::order_date( $order );
		$text = '' !== $date ? self::format_date( $date ) : (string) $order->get_meta( self::META_DATE );
		$slot = self::order_slot( $order );
		if ( '' === $text ) {
			return '';
		}
		return '' === $slot ? $text : sprintf(
			/* translators: 1: date, 2: time slot. */
			__( '%1$s, %2$s', 'shevach-core' ),
			$text,
			self::format_slot( $slot )
		);
	}

	/**
	 * "Delivery time" or "Pickup time" for an order.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function label( WC_Order $order ): string {
		return $order->has_shipping_method( 'local_pickup' ) ? __( 'Pickup time', 'shevach-core' ) : __( 'Delivery time', 'shevach-core' );
	}

	/**
	 * The order screen: the time under the shipping address; a date and a slot in the edit view.
	 *
	 * @param mixed $order Order.
	 */
	public static function admin_box( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$text  = self::describe( $order );
		$date  = self::order_date( $order );
		$slot  = self::order_slot( $order );
		$slots = self::lines( 'slots_weekday' );
		$slots = self::sorted( array_merge( $slots, self::lines( 'slots_friday' ), null !== self::slot( $slot ) ? array( $slot ) : array() ) );
		?>
		<div class="address shevach-order-slot"><p><strong><?php echo esc_html( self::label( $order ) ); ?>:</strong><br><?php echo '' !== $text ? esc_html( $text ) : '—'; ?></p></div>
		<div class="edit_address shevach-order-slot">
			<?php wp_nonce_field( 'shevach_slot_' . $order->get_id(), self::NONCE ); ?>
			<p class="form-field form-field-wide">
				<label for="shevach-admin-slot-date"><?php echo esc_html( self::label( $order ) ); ?>: <?php esc_html_e( 'Date', 'shevach-core' ); ?></label>
				<input type="date" id="shevach-admin-slot-date" name="<?php echo esc_attr( self::DATE ); ?>" value="<?php echo esc_attr( $date ); ?>" />
			</p>
			<p class="form-field form-field-wide">
				<label for="shevach-admin-slot-time"><?php esc_html_e( 'Time', 'shevach-core' ); ?></label>
				<select id="shevach-admin-slot-time" name="<?php echo esc_attr( self::TIME ); ?>">
					<option value=""><?php esc_html_e( '— None —', 'shevach-core' ); ?></option>
					<?php foreach ( $slots as $option ) : ?>
						<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $slot, $option ); ?>><?php echo esc_html( self::format_slot( $option ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		</div>
		<?php
	}

	/**
	 * Save a date and slot changed on the order screen (any date: the store may agree to one by
	 * phone). WooCommerce checked its own order nonce; this box has one too.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function admin_save( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! isset( $_POST[ self::NONCE ], $_POST[ self::DATE ] ) || ! current_user_can( 'edit_shop_order', $order->get_id() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's order capability.
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), 'shevach_slot_' . $order->get_id() ) ) {
			return;
		}
		$date = self::ymd( self::posted( self::DATE ) );
		$time = self::slot( self::posted( self::TIME ) ) ?? '';
		if ( '' === $date ) {
			foreach ( array( self::META_DATE, self::META_YMD, self::META_TIME, self::META_STAMP ) as $key ) {
				$order->delete_meta_data( $key );
			}
		} else {
			$before = self::slot( self::order_slot( $order ) ) ?? '';
			if ( self::order_date( $order ) === $date && $before === $time ) {
				return;
			}
			self::store( $order, $date, $time );
		}
		$order->save();
	}

	/**
	 * The orders list: a "Delivery" column after the date.
	 *
	 * @param mixed $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( $columns ): array {
		$out = array();
		foreach ( (array) $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_date' === $key ) {
				$out['shevach_slot'] = __( 'Delivery', 'shevach-core' );
			}
		}
		if ( ! isset( $out['shevach_slot'] ) ) {
			$out['shevach_slot'] = __( 'Delivery', 'shevach-core' );
		}
		return $out;
	}

	/**
	 * The "Delivery" column's cell.
	 *
	 * @param string $column       Column key.
	 * @param mixed  $order_or_id  Order (orders table) or post ID (posts table).
	 */
	public static function column( $column, $order_or_id ): void {
		if ( 'shevach_slot' !== $column ) {
			return;
		}
		$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( (int) $order_or_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$text = self::describe( $order );
		echo '' !== $text ? esc_html( $text ) : '<span aria-hidden="true">–</span>';
	}

	/**
	 * The emails: the date and time first among the order's details.
	 *
	 * @param mixed $fields        Fields.
	 * @param bool  $sent_to_admin Sent to the store.
	 * @param mixed $order         Order.
	 * @return array<string, array{label: string, value: string}>
	 */
	public static function email_fields( $fields, $sent_to_admin = false, $order = null ): array {
		$fields = (array) $fields;
		if ( $order instanceof WC_Order ) {
			$text = self::describe( $order );
			if ( '' !== $text ) {
				$fields = array(
					'shevach_slot' => array(
						'label' => self::label( $order ),
						'value' => $text,
					),
				) + $fields;
			}
		}
		return $fields;
	}

	/**
	 * The customer's order page (and the thank-you page).
	 *
	 * @param mixed $order Order.
	 */
	public static function order_details( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$text = self::describe( $order );
		if ( '' === $text ) {
			return;
		}
		?>
		<section class="woocommerce-customer-details shevach-order-slot">
			<h2 class="woocommerce-column__title"><?php echo esc_html( self::label( $order ) ); ?></h2>
			<p><?php echo esc_html( $text ); ?></p>
		</section>
		<?php
	}
}
