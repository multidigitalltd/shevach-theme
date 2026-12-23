<?php
/**
 * Changes to an existing order: the delivery address, and products added. Used by the WhatsApp
 * bot's abilities (Store\Order_Abilities); on the order screen, WooCommerce's own forms do the
 * same, and an order in processing can have products added there too (it is editable).
 *
 * Only orders that are not done yet change: pending payment, on hold, processing.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Order tools.
 */
final class Order_Tools {

	/**
	 * Orders that may change.
	 */
	public const STATUSES = array( 'pending', 'on-hold', 'processing' );

	/**
	 * Address parts: input name => [ order field (WooCommerce setter or meta), longest ].
	 */
	private const ADDRESS = array(
		'neighborhood' => array( 'state', 40 ),
		'street'       => array( 'address_1', 100 ),
		'building'     => array( 'street_number', 20 ),
		'apartment'    => array( 'apt', 20 ),
		'floor'        => array( 'floor', 20 ),
		'entrance'     => array( 'entrance', 20 ),
		'elevator'     => array( 'elevator', 3 ),
	);

	/**
	 * Most products added in one go, and the largest quantity.
	 */
	private const MAX_ITEMS = 30;
	private const MAX_QTY   = 999;

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_filter( 'wc_order_is_editable', array( self::class, 'editable' ), 10, 2 );
	}

	/**
	 * An order in processing can have products added on the order screen (WooCommerce allows it
	 * only before payment): a customer who calls to add something.
	 *
	 * @param mixed $editable Editable.
	 * @param mixed $order    Order.
	 */
	public static function editable( $editable, $order ): bool {
		return (bool) $editable || ( $order instanceof WC_Order && 'processing' === $order->get_status() );
	}

	/**
	 * An order by its number.
	 *
	 * @param int $id Order ID (the number WooCommerce shows).
	 * @return WC_Order|WP_Error
	 */
	public static function order( int $id ) {
		$order = $id > 0 ? wc_get_order( $id ) : false;
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'shevach_no_order', sprintf( 'There is no order %d.', $id ) );
		}
		return $order;
	}

	/**
	 * Whether the order may still change.
	 *
	 * @param WC_Order $order Order.
	 * @return true|WP_Error
	 */
	private static function changeable( WC_Order $order ) {
		if ( in_array( $order->get_status(), self::STATUSES, true ) ) {
			return true;
		}
		return new WP_Error( 'shevach_order_done', sprintf( 'Order %1$d is "%2$s": only orders pending payment, on hold or in processing can change.', $order->get_id(), wc_get_order_status_name( $order->get_status() ) ) );
	}

	/**
	 * Whether the order is picked up at the store (no delivery address).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function pickup( WC_Order $order ): bool {
		foreach ( $order->get_shipping_methods() as $line ) {
			if ( 'local_pickup' === $line->get_method_id() || 'pickup_location' === $line->get_method_id() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The delivery address as it is on the order.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, string>
	 */
	public static function address( WC_Order $order ): array {
		$code = (string) $order->get_shipping_state();
		$list = Checkout::neighborhoods();
		$out  = array(
			'neighborhood_code' => $code,
			'neighborhood'      => isset( $list[ $code ] ) ? $list[ $code ]['he'] . ' / ' . $list[ $code ]['en'] : $code,
			'street'            => (string) $order->get_shipping_address_1(),
		);
		foreach ( self::ADDRESS as $name => $field ) {
			if ( in_array( $name, array( 'neighborhood', 'street' ), true ) ) {
				continue;
			}
			$out[ $name ] = (string) ( $order->meta_exists( '_shipping_' . $field[0] ) ? $order->get_meta( '_shipping_' . $field[0] ) : $order->get_meta( 'shipping_' . $field[0] ) );
			if ( '' === $out[ $name ] ) {
				$out[ $name ] = Fields::value( $order, $field[0] );
			}
		}
		return $out;
	}

	/**
	 * What the bot reads about an order (no name, phone or email).
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	public static function summary( WC_Order $order ): array {
		$items = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$items[] = array(
				'item_id'      => (int) $item_id,
				'product_id'   => (int) $item->get_product_id(),
				'variation_id' => (int) $item->get_variation_id(),
				'name'         => wp_strip_all_tags( $item->get_name() ),
				'quantity'     => (int) $item->get_quantity(),
				'total'        => round( (float) $item->get_total() + (float) $item->get_total_tax(), 2 ),
			);
		}
		$created = $order->get_date_created();
		return array(
			'order_id'      => $order->get_id(),
			'status'        => $order->get_status(),
			'status_name'   => wc_get_order_status_name( $order->get_status() ),
			'created'       => $created ? $created->date_i18n( 'Y-m-d H:i' ) : '',
			'can_change'    => in_array( $order->get_status(), self::STATUSES, true ),
			'pickup'        => self::pickup( $order ),
			'shipping'      => wp_strip_all_tags( $order->get_shipping_method() ),
			'address'       => self::pickup( $order ) ? null : self::address( $order ),
			'delivery_date' => (string) $order->get_meta( 'jckwds_date' ),
			'delivery_time' => (string) $order->get_meta( 'jckwds_timeslot' ),
			'items'         => $items,
			'shipping_cost' => round( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(), 2 ),
			'discount'      => round( (float) $order->get_discount_total() + (float) $order->get_discount_tax(), 2 ),
			'total'         => round( (float) $order->get_total(), 2 ),
			'currency'      => $order->get_currency(),
			'paid'          => null !== $order->get_date_paid(),
			'payment'       => wp_strip_all_tags( $order->get_payment_method_title() ),
		);
	}

	/**
	 * A neighborhood by its code or its name (Hebrew or English).
	 *
	 * @param string $value Code or name.
	 * @return string|WP_Error The code.
	 */
	private static function neighborhood( string $value ) {
		$value = trim( $value );
		$list  = Checkout::neighborhoods();
		if ( isset( $list[ strtoupper( $value ) ] ) ) {
			return strtoupper( $value );
		}
		$norm = static fn( string $s ): string => mb_strtolower( preg_replace( '/[\s\'"׳״’`-]+/u', '', $s ) );
		foreach ( $list as $code => $names ) {
			if ( $norm( $names['he'] ) === $norm( $value ) || $norm( $names['en'] ) === $norm( $value ) ) {
				return (string) $code;
			}
		}
		return new WP_Error( 'shevach_no_neighborhood', sprintf( 'We do not deliver to "%s": it is not in the neighborhood list (Settings › Shevach › Checkout and orders).', $value ) );
	}

	/**
	 * Change the delivery address. Only the parts given change; an empty one is cleared.
	 *
	 * @param WC_Order             $order Order.
	 * @param array<string, mixed> $input Parts (see ADDRESS).
	 * @param string               $by    Who asked, for the order note.
	 * @return array<string, mixed>|WP_Error The order now, with the address before.
	 */
	public static function change_address( WC_Order $order, array $input, string $by ) {
		$ok = self::changeable( $order );
		if ( $ok instanceof WP_Error ) {
			return $ok;
		}
		if ( self::pickup( $order ) ) {
			return new WP_Error( 'shevach_pickup_order', sprintf( 'Order %d is picked up at the store: it has no delivery address. Change the shipping method on the order screen first.', $order->get_id() ) );
		}
		$changes = array();
		foreach ( self::ADDRESS as $name => $field ) {
			if ( ! array_key_exists( $name, $input ) ) {
				continue;
			}
			$value = trim( sanitize_text_field( (string) $input[ $name ] ) );
			if ( mb_strlen( $value ) > $field[1] ) {
				return new WP_Error( 'shevach_too_long', sprintf( '"%1$s" is longer than %2$d characters.', $name, $field[1] ) );
			}
			if ( 'neighborhood' === $name ) {
				$value = self::neighborhood( $value );
				if ( $value instanceof WP_Error ) {
					return $value;
				}
			}
			if ( 'elevator' === $name && '' !== $value ) {
				$value = strtolower( $value );
				$value = in_array( $value, array( 'yes', 'כן', 'true', '1' ), true ) ? 'yes' : ( in_array( $value, array( 'no', 'לא', 'false', '0' ), true ) ? 'no' : '' );
				if ( '' === $value ) {
					return new WP_Error( 'shevach_bad_elevator', 'Elevator: "yes" or "no".' );
				}
			}
			$changes[ $name ] = $value;
		}
		if ( array() === $changes ) {
			return new WP_Error( 'shevach_nothing', 'Nothing to change: give at least one part of the address.' );
		}

		$before = self::address( $order );
		foreach ( $changes as $name => $value ) {
			$field = self::ADDRESS[ $name ][0];
			if ( 'state' === $field ) {
				$order->set_shipping_state( $value );
			} elseif ( 'address_1' === $field ) {
				$order->set_shipping_address_1( $value );
			} else {
				$order->update_meta_data( '_shipping_' . $field, $value );
			}
		}
		if ( '' === $order->get_shipping_country() ) {
			$order->set_shipping_country( '' !== $order->get_billing_country() ? $order->get_billing_country() : 'IL' );
		}
		$order->save();
		$after = self::address( $order );

		$text = static fn( array $a ): string => implode( ', ', array_filter( array( $a['neighborhood'], trim( $a['street'] . ' ' . $a['building'] ), '' !== $a['apartment'] ? 'apt ' . $a['apartment'] : '', '' !== $a['floor'] ? 'floor ' . $a['floor'] : '', '' !== $a['entrance'] ? 'entrance ' . $a['entrance'] : '', '' !== $a['elevator'] ? 'elevator ' . $a['elevator'] : '' ) ) );
		$order->add_order_note( sprintf( 'Delivery address changed (%1$s): %2$s → %3$s', $by, $text( $before ), $text( $after ) ) );

		$out             = self::summary( $order );
		$out['previous'] = $before;
		if ( isset( $changes['neighborhood'] ) && $changes['neighborhood'] !== $before['neighborhood_code'] ) {
			$out['note'] = 'The neighborhood changed: the delivery price was not recalculated. Check it on the order screen.';
		}
		return $out;
	}

	/**
	 * Add products to the order, then recalculate its totals. All or nothing: if one product
	 * cannot be added, none is.
	 *
	 * @param WC_Order                         $order Order.
	 * @param array<int, array<string, mixed>> $items {product_id, variation_id, quantity}.
	 * @param string                           $by    Who asked, for the order note.
	 * @return array<string, mixed>|WP_Error The order now, with what it added and the difference.
	 */
	public static function add_items( WC_Order $order, array $items, string $by ) {
		$ok = self::changeable( $order );
		if ( $ok instanceof WP_Error ) {
			return $ok;
		}
		if ( array() === $items || count( $items ) > self::MAX_ITEMS ) {
			return new WP_Error( 'shevach_bad_items', sprintf( 'Give 1 to %d products.', self::MAX_ITEMS ) );
		}
		$add = array();
		foreach ( $items as $row ) {
			$product = self::product( (int) ( $row['product_id'] ?? 0 ), (int) ( $row['variation_id'] ?? 0 ), (int) ( $row['quantity'] ?? 0 ) );
			if ( $product instanceof WP_Error ) {
				return $product;
			}
			$add[] = array( $product, (int) $row['quantity'] );
		}
		// The same stock asked for in more than one row (the same product twice, or options whose
		// stock the parent product keeps): the rows together must fit it.
		$wanted = array();
		foreach ( $add as $pair ) {
			if ( $pair[0]->managing_stock() ) {
				$id            = (int) $pair[0]->get_stock_managed_by_id();
				$wanted[ $id ] = ( $wanted[ $id ] ?? 0 ) + $pair[1];
			}
		}
		// What the order already holds of that stock and has not taken yet (an order not paid
		// yet takes its stock when it is paid) counts too.
		foreach ( $order->get_items() as $line ) {
			$product = $line instanceof WC_Order_Item_Product ? $line->get_product() : null;
			if ( ! $product || ! $product->managing_stock() ) {
				continue;
			}
			$id = (int) $product->get_stock_managed_by_id();
			if ( isset( $wanted[ $id ] ) ) {
				$wanted[ $id ] += max( 0, (int) $line->get_quantity() - (int) $line->get_meta( '_reduced_stock', true ) );
			}
		}
		foreach ( $wanted as $id => $quantity ) {
			$stock = wc_get_product( $id );
			if ( $stock && ! $stock->has_enough_stock( $quantity ) ) {
				return new WP_Error( 'shevach_out_of_stock', sprintf( '"%1$s": not enough in stock for %2$d in all.', wp_strip_all_tags( $stock->get_name() ), $quantity ) );
			}
		}

		$before = (float) $order->get_total();
		$added  = array();
		$ids    = array();
		foreach ( $add as $pair ) {
			$item_id = $order->add_product( $pair[0], $pair[1] );
			if ( ! $item_id ) {
				return new WP_Error( 'shevach_not_added', 'The product could not be added.' );
			}
			$ids[]   = (int) $item_id;
			$added[] = sprintf( '%s × %d', wp_strip_all_tags( $pair[0]->get_name() ), $pair[1] );
		}
		// The order's coupons apply to the new lines too (a 10% coupon takes 10% off them), as
		// when a coupon is applied on the order screen; without coupons, the totals as they are.
		if ( $order->get_coupon_codes() ) {
			$order->recalculate_coupons();
		} else {
			$order->calculate_totals( true );
		}
		$order->save();
		// Stock: when the order's stock was already taken, the new lines take theirs too, as
		// WooCommerce's own "Add item" does on the order screen.
		if ( $order->get_data_store()->get_stock_reduced( $order->get_id() ) ) {
			if ( ! function_exists( 'wc_maybe_adjust_line_item_product_stock' ) ) {
				require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php'; // As WooCommerce's REST API does.
			}
			foreach ( $ids as $item_id ) {
				$item = $order->get_item( $item_id );
				if ( $item instanceof WC_Order_Item_Product ) {
					wc_maybe_adjust_line_item_product_stock( $item );
				}
			}
		}

		$after = (float) $order->get_total();
		$diff  = round( $after - $before, 2 );
		$order->add_order_note( sprintf( 'Products added (%1$s): %2$s. Total %3$s → %4$s.', $by, implode( ', ', $added ), wc_format_decimal( $before, 2 ), wc_format_decimal( $after, 2 ) ) );

		$out               = self::summary( $order );
		$out['added']      = $added;
		$out['difference'] = $diff;
		if ( null !== $order->get_date_paid() && $diff > 0 ) {
			$out['note'] = sprintf( 'The order was already paid: the difference (%1$s %2$s) was not charged. Send a payment link or collect it on delivery.', wc_format_decimal( $diff, 2 ), $order->get_currency() );
		}
		return $out;
	}

	/**
	 * A product that can be added now, in this quantity.
	 *
	 * @param int $product_id   Product.
	 * @param int $variation_id Option of a variable product.
	 * @param int $quantity     Quantity.
	 * @return WC_Product|WP_Error
	 */
	private static function product( int $product_id, int $variation_id, int $quantity ) {
		if ( $quantity < 1 || $quantity > self::MAX_QTY ) {
			return new WP_Error( 'shevach_bad_quantity', sprintf( 'Quantity: 1 to %d.', self::MAX_QTY ) );
		}
		$product = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
		if ( ! $product instanceof WC_Product || ( $variation_id > 0 && $product->get_parent_id() !== $product_id ) ) {
			return new WP_Error( 'shevach_no_product', sprintf( 'There is no product %d%s.', $product_id, $variation_id > 0 ? ' with option ' . $variation_id : '' ) );
		}
		if ( $product->is_type( 'variable' ) ) {
			$options = array();
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && $child->is_purchasable() && $child->is_in_stock() ) {
					$options[] = $child_id . ' = ' . wc_get_formatted_variation( $child, true, false, false );
				}
			}
			return new WP_Error( 'shevach_choose_option', sprintf( '"%1$s" has options: give variation_id. In stock: %2$s.', wp_strip_all_tags( $product->get_name() ), array() !== $options ? implode( '; ', $options ) : 'none' ) );
		}
		$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
		if ( ! $parent || 'publish' !== $parent->get_status() || ! $product->is_purchasable() ) {
			return new WP_Error( 'shevach_not_for_sale', sprintf( '"%s" is not for sale.', wp_strip_all_tags( $product->get_name() ) ) );
		}
		if ( ! $product->has_enough_stock( $quantity ) || ! $product->is_in_stock() ) {
			return new WP_Error( 'shevach_out_of_stock', sprintf( '"%1$s": not enough in stock for %2$d.', wp_strip_all_tags( $product->get_name() ), $quantity ) );
		}
		return $product;
	}
}
