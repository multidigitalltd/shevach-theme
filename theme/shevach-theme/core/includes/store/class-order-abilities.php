<?php
/**
 * Orders as WordPress abilities (the Abilities API, WordPress 6.9+), for the store's WhatsApp
 * management bot ("Tzik", or any client the site's admin approves), as Store\Delivery_Abilities
 * does for the delivery times: no code of its own for this theme in the bot's plugin.
 *
 *  · shevach/get-order-details      read only    {order_id}
 *  · shevach/find-products          read only    {search}
 *  · shevach/change-order-address                {order_id, neighborhood, street, building, …}
 *  · shevach/add-order-items                     {order_id, items: [{product_id, variation_id, quantity}]}
 *  · shevach/get-orders-status      read only
 *  · shevach/close-orders     ↔  shevach/open-orders   {until, message_en, message_he}
 *
 * Every ability runs as the WordPress user the client acts as, and only if that user may
 * manage WooCommerce. An order change adds an order note that says so.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use Shevach\Core\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Order_Abilities.
 */
final class Order_Abilities {

	public const CATEGORY = 'shevach-orders';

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
		if ( function_exists( 'wp_register_ability_category' ) ) {
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => 'Orders (Shevach)',
					'description' => 'Existing orders (delivery address, products added) and whether the store takes new orders.',
				)
			);
		}
	}

	/**
	 * The abilities.
	 */
	public static function abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$order_id = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'The order number.',
		);
		$text     = static fn( int $max, string $description ): array => array(
			'type'        => 'string',
			'maxLength'   => $max,
			'description' => $description,
		);
		$read     = array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
		);

		self::ability(
			'get-order-details',
			'Read an order',
			'An order: status, pickup or delivery, the delivery address, date and time, products, totals, whether it is paid. No name, phone or email. Use it before changing the order.',
			array(
				'type'                 => 'object',
				'properties'           => array( 'order_id' => $order_id ),
				'required'             => array( 'order_id' ),
				'additionalProperties' => false,
			),
			'details',
			$read
		);
		self::ability(
			'find-products',
			'Find products to add',
			'Products for sale now matching a name (Hebrew or English): product_id, variation_id (0 for a product without options), name, price. A product with options gives one row per option in stock.',
			array(
				'type'                 => 'object',
				'properties'           => array( 'search' => array( 'minLength' => 2 ) + $text( 100, 'Part of the product name.' ) ),
				'required'             => array( 'search' ),
				'additionalProperties' => false,
			),
			'find',
			$read
		);
		self::ability(
			'change-order-address',
			'Change an order’s delivery address',
			'Changes only the parts given (an empty value clears that part); the others stay. Orders pending payment, on hold or in processing, with delivery (not pickup). The result has "previous": the address before, to change it back. A new neighborhood does not change the delivery price: the result says so.',
			array(
				'type'                 => 'object',
				'properties'           => array(
					'order_id'     => $order_id,
					'neighborhood' => $text( 60, 'Neighborhood: its code (IL_CUSTOM24) or its name in Hebrew or English, from the store’s delivery list.' ),
					'street'       => $text( 100, 'Street.' ),
					'building'     => $text( 20, 'Building number.' ),
					'apartment'    => $text( 20, 'Apartment.' ),
					'floor'        => $text( 20, 'Floor.' ),
					'entrance'     => $text( 20, 'Entrance.' ),
					'elevator'     => array(
						'type'        => 'string',
						'enum'        => array( 'yes', 'no', '' ),
						'description' => 'Whether there is an elevator.',
					),
				),
				'required'             => array( 'order_id' ),
				'minProperties'        => 2,
				'additionalProperties' => false,
			),
			'change_address',
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
			)
		);
		self::ability(
			'add-order-items',
			'Add products to an order',
			'Adds products (find them with shevach/find-products) to an order pending payment, on hold or in processing, and recalculates its total. All or nothing. The result has "difference": how much the total went up; on a paid order that amount was not charged.',
			array(
				'type'                 => 'object',
				'properties'           => array(
					'order_id' => $order_id,
					'items'    => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => 30,
						'items'    => array(
							'type'                 => 'object',
							'properties'           => array(
								'product_id'   => array(
									'type'    => 'integer',
									'minimum' => 1,
								),
								'variation_id' => array(
									'type'        => 'integer',
									'minimum'     => 0,
									'description' => 'The option, for a product with options.',
								),
								'quantity'     => array(
									'type'    => 'integer',
									'minimum' => 1,
									'maximum' => 999,
								),
							),
							'required'             => array( 'product_id', 'quantity' ),
							'additionalProperties' => false,
						),
					),
				),
				'required'             => array( 'order_id', 'items' ),
				'additionalProperties' => false,
			),
			'add_items',
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => false,
			)
		);
		self::ability(
			'get-orders-status',
			'Whether the store takes orders',
			'Whether new orders are stopped ("closed for orders"), until when, and the message customers see.',
			array(
				'type'                 => 'object',
				'properties'           => array(),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'status',
			$read
		);
		self::ability(
			'close-orders',
			'Stop new orders',
			'Customers can still browse, fill the cart and pay a payment link; placing a new order is refused, and a bar on every page says so. Optional: when it opens again by itself, and the message in English and Hebrew (otherwise a default one, with the reopening time). Undo: shevach/open-orders.',
			array(
				'type'                 => 'object',
				'properties'           => array(
					'until'      => array(
						'type'        => 'string',
						'pattern'     => '^(\\d{4}-\\d{2}-\\d{2}([ T]\\d{2}:\\d{2})?)?$',
						'description' => 'Open again at, site time: "YYYY-MM-DD HH:MM" (a date alone = midnight). Empty: until shevach/open-orders.',
					),
					'message_en' => $text( 300, 'What customers see, in English. Empty = the default.' ),
					'message_he' => $text( 300, 'What customers see, in Hebrew. Empty = the default.' ),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'close',
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
		);
		self::ability(
			'open-orders',
			'Take new orders again',
			'Turns "closed for orders" off. Undo: shevach/close-orders.',
			array(
				'type'                 => 'object',
				'properties'           => array(),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'open',
			array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			)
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
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => array( self::class, $method ),
				'permission_callback' => array( Delivery_Abilities::class, 'can' ),
				'meta'                => array( 'annotations' => $annotations ),
			)
		);
	}

	/**
	 * Who asked, for the order note.
	 */
	private static function by(): string {
		$user = wp_get_current_user();
		return sprintf( 'WhatsApp bot, as %s', $user->exists() ? $user->user_login : 'unknown' );
	}

	/*
	 * ------------------------------------------------------------------
	 * Abilities.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Read an order.
	 *
	 * @param mixed $input {order_id}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function details( $input = null ) {
		$order = Order_Tools::order( (int) ( is_array( $input ) ? ( $input['order_id'] ?? 0 ) : 0 ) );
		return $order instanceof WP_Error ? $order : Order_Tools::summary( $order );
	}

	/**
	 * Find products.
	 *
	 * @param mixed $input {search}.
	 * @return array<string, mixed>
	 */
	public static function find( $input = null ): array {
		$rows = array();
		foreach ( Lists::find( (string) ( is_array( $input ) ? ( $input['search'] ?? '' ) : '' ) ) as $row ) {
			$rows[] = array(
				'product_id'   => (int) $row['p'],
				'variation_id' => (int) $row['v'],
				'name'         => (string) $row['name'],
				'price'        => html_entity_decode( wp_strip_all_tags( (string) $row['price'] ), ENT_QUOTES, 'UTF-8' ),
			);
		}
		return array( 'products' => $rows );
	}

	/**
	 * Change the delivery address.
	 *
	 * @param mixed $input {order_id, parts}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function change_address( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$order = Order_Tools::order( (int) ( $input['order_id'] ?? 0 ) );
		if ( $order instanceof WP_Error ) {
			return $order;
		}
		unset( $input['order_id'] );
		return Order_Tools::change_address( $order, $input, self::by() );
	}

	/**
	 * Add products.
	 *
	 * @param mixed $input {order_id, items}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function add_items( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$order = Order_Tools::order( (int) ( $input['order_id'] ?? 0 ) );
		if ( $order instanceof WP_Error ) {
			return $order;
		}
		return Order_Tools::add_items( $order, (array) ( $input['items'] ?? array() ), self::by() );
	}

	/**
	 * Whether the store takes orders.
	 *
	 * @return array<string, mixed>
	 */
	public static function status(): array {
		$until = Closed::until();
		return array(
			'closed'     => Closed::is_closed(),
			'switch_on'  => (bool) Settings::get( 'orders_closed' ),
			'until'      => null !== $until ? $until->format( 'Y-m-d H:i' ) : '',
			'now'        => wp_date( 'Y-m-d H:i' ),
			'message_en' => Closed::message( 'en' ),
			'message_he' => Closed::message( 'he' ),
		);
	}

	/**
	 * Stop new orders.
	 *
	 * @param mixed $input {until, message_en, message_he}.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function close( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$until = Closed::until_value( (string) ( $input['until'] ?? '' ) );
		if ( '' !== (string) ( $input['until'] ?? '' ) ) {
			if ( '' === $until ) {
				return new WP_Error( 'shevach_bad_date', 'until: a real date and time, "YYYY-MM-DD HH:MM".' );
			}
			if ( $until <= wp_date( 'Y-m-d H:i' ) ) {
				return new WP_Error( 'shevach_past_date', sprintf( 'until (%1$s) has passed: it is %2$s now, site time.', $until, wp_date( 'Y-m-d H:i' ) ) );
			}
		}
		$changes = array(
			'orders_closed'       => true,
			'orders_closed_until' => $until,
		);
		foreach ( array(
			'message_en' => 'orders_closed_en',
			'message_he' => 'orders_closed_he',
		) as $in => $key ) {
			if ( array_key_exists( $in, $input ) ) {
				$changes[ $key ] = mb_substr( sanitize_text_field( (string) $input[ $in ] ), 0, 300 );
			}
		}
		return Settings::write( $changes ) ? self::status() : new WP_Error( 'shevach_not_saved', 'The change was not saved.' );
	}

	/**
	 * Take orders again.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function open() {
		return Settings::write(
			array(
				'orders_closed'       => false,
				'orders_closed_until' => '',
			)
		) ? self::status() : new WP_Error( 'shevach_not_saved', 'The change was not saved.' );
	}
}
