<?php
/**
 * Saved lists and "Order again" in My Account.
 *
 * A customer keeps lists of products (a weekly order, "for Shabbat"): saved from the cart
 * or from a previous order, edited in My Account (quantities, removing, adding products by
 * a search on the page) and sent to the cart in one tap. A previous order can also go back
 * to the cart as it was ("Order again"), where it is edited like any cart.
 *
 * Lists live in the customer's user meta (product, variation, chosen options, quantity —
 * no prices, nothing personal), at most MAX_LISTS lists of MAX_ITEMS products. Everything
 * runs on the account and cart pages, which are never cached; every change is a POST with
 * a nonce (or a nonce link from the orders table) by the logged-in owner, and an order is
 * read only when the customer may view it.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use WC_Order;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Lists.
 */
final class Lists {

	/**
	 * My Account endpoint (my-account/lists/, my-account/lists/{id}/).
	 */
	public const ENDPOINT = 'lists';

	/**
	 * User meta key.
	 */
	public const META = 'shevach_lists';

	/**
	 * Most lists per customer.
	 */
	public const MAX_LISTS = 20;

	/**
	 * Most products in a list.
	 */
	public const MAX_ITEMS = 100;

	/**
	 * Largest quantity of one product.
	 */
	public const MAX_QTY = 999;

	/**
	 * Longest list name.
	 */
	public const MAX_NAME = 60;

	/**
	 * Nonce action.
	 */
	public const NONCE = 'shevach_lists';

	/**
	 * Order statuses that can be ordered again (WooCommerce allows only "completed").
	 */
	public const REORDER_STATUSES = array( 'completed', 'processing' );

	/**
	 * Most products found by the search on a list's page.
	 */
	private const FIND_LIMIT = 12;

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_action( 'init', array( self::class, 'init' ) );
	}

	/**
	 * Hooks that need WooCommerce.
	 */
	public static function init(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_filter( 'woocommerce_account_menu_items', array( self::class, 'menu_item' ), 30 );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( self::class, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'endpoint' ) );
		add_action( 'wp_loaded', array( self::class, 'handle' ), 30 );

		add_filter( 'woocommerce_valid_order_statuses_for_order_again', array( self::class, 'reorder_statuses' ) );
		// "Order again" adds to the cart: what the customer already picked stays there.
		add_filter( 'woocommerce_empty_cart_when_order_again', '__return_false' );
		add_filter( 'woocommerce_add_order_again_cart_item', array( self::class, 'order_again_adds' ), 10, 2 );
		add_action( 'woocommerce_ordered_again', array( self::class, 'ordered_again' ), 10, 3 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( self::class, 'order_actions' ), 20, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_form' ), 20 );
		add_action( 'woocommerce_after_cart', array( self::class, 'cart_form' ) );
	}

	/**
	 * Add the endpoint to WooCommerce's account endpoints (rewrite rule and query var).
	 *
	 * @param array<string, string> $vars Query vars.
	 * @return array<string, string>
	 */
	public static function query_vars( $vars ): array {
		$vars                   = (array) $vars;
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * "My lists" right after "Orders".
	 *
	 * @param array<string, string> $items Menu items.
	 * @return array<string, string>
	 */
	public static function menu_item( $items ): array {
		$items = (array) $items;
		$out   = array();
		foreach ( $items as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'orders' === $key ) {
				$out[ self::ENDPOINT ] = self::title();
			}
		}
		if ( ! isset( $out[ self::ENDPOINT ] ) ) {
			$out = array_slice( $out, 0, 1, true ) + array( self::ENDPOINT => self::title() ) + array_slice( $out, 1, null, true );
		}
		return $out;
	}

	/**
	 * Endpoint title.
	 */
	public static function title(): string {
		return __( 'My lists', 'shevach-core' );
	}

	/**
	 * Statuses that show and accept "Order again".
	 *
	 * @param string[] $statuses Statuses.
	 * @return string[]
	 */
	public static function reorder_statuses( $statuses ): array {
		return array_values( array_unique( array_merge( (array) $statuses, self::REORDER_STATUSES ) ) );
	}

	/**
	 * "Order again" adds to a product already in the cart instead of replacing its quantity
	 * (WooCommerce writes the order's line over the cart's).
	 *
	 * @param array<string, mixed> $item    Cart item from the order.
	 * @param string               $cart_id Cart item key.
	 * @return array<string, mixed>
	 */
	public static function order_again_adds( $item, $cart_id ): array {
		$item  = (array) $item;
		$saved = WC()->session ? (array) WC()->session->get( 'cart', array() ) : array();
		if ( isset( $saved[ $cart_id ]['quantity'], $item['quantity'] ) ) {
			$item['quantity'] = (int) $item['quantity'] + (int) $saved[ $cart_id ]['quantity'];
			++self::$merged;
		}
		return $item;
	}

	/**
	 * Order lines that "Order again" added to a line already in the cart.
	 *
	 * @var int
	 */
	private static int $merged = 0;

	/**
	 * Order lines that really could not be added, once WooCommerce has counted.
	 *
	 * @var int
	 */
	private static int $missing = 0;

	/**
	 * The words WooCommerce is about to say: it counts only new cart lines as added, so a line
	 * that went into one already in the cart would be called unavailable. Correct the count, and
	 * say the cart was filled when every line went into one already there.
	 *
	 * @param mixed $order_id    Order ID.
	 * @param mixed $order_items The order's lines.
	 * @param mixed $cart        The cart as it will be.
	 */
	public static function ordered_again( $order_id, $order_items, $cart ): void {
		$merged       = self::$merged;
		self::$merged = 0;
		if ( 0 === $merged || ! WC()->session ) {
			return;
		}
		$before        = count( (array) WC()->session->get( 'cart', array() ) );
		$added         = count( (array) $cart ) - $before;
		$wc_missing    = count( (array) $order_items ) - $added;
		self::$missing = max( 0, $wc_missing - $merged );
		if ( $wc_missing > 0 ) {
			add_filter(
				'woocommerce_add_error',
				static function ( $message ) use ( $wc_missing ) {
					/* translators: %d item count */
					$theirs = sprintf( _n( '%d item from your previous order is currently unavailable and could not be added to your cart.', '%d items from your previous order are currently unavailable and could not be added to your cart.', $wc_missing, 'woocommerce' ), $wc_missing ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words, to recognize them.
					if ( $message !== $theirs ) {
						return $message;
					}
					$missing = Lists::missing();
					/* translators: %d item count */
					return 0 === $missing ? '' : sprintf( _n( '%d item from your previous order is currently unavailable and could not be added to your cart.', '%d items from your previous order are currently unavailable and could not be added to your cart.', $missing, 'woocommerce' ), $missing ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words.
				}
			);
		}
		if ( $added <= 0 ) {
			wc_add_notice( __( 'The cart has been filled with the items from your previous order.', 'woocommerce' ) ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words.
		}
	}

	/**
	 * Order lines that really could not be added (see ordered_again).
	 */
	public static function missing(): int {
		return self::$missing;
	}

	/*
	 * ------------------------------------------------------------------
	 * Storage.
	 * ------------------------------------------------------------------
	 */

	/**
	 * A customer's lists, newest change first.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, array{name: string, items: array<int, array{p: int, v: int, a: array<string, string>, q: int}>, updated: int}>
	 */
	public static function all( int $user_id ): array {
		$raw   = get_user_meta( $user_id, self::META, true );
		$lists = array();
		foreach ( is_array( $raw ) ? $raw : array() as $id => $list ) {
			if ( ! is_string( $id ) || ! self::valid_id( $id ) || ! is_array( $list ) ) {
				continue;
			}
			$items = array();
			foreach ( (array) ( $list['items'] ?? array() ) as $item ) {
				$item = self::item( $item );
				if ( $item ) {
					$items = self::merge( $items, $item, false );
				}
			}
			$lists[ $id ] = array(
				'name'    => self::name( (string) ( $list['name'] ?? '' ) ),
				'items'   => array_slice( $items, 0, self::MAX_ITEMS ),
				'updated' => absint( $list['updated'] ?? 0 ),
			);
		}
		uasort( $lists, static fn( array $a, array $b ): int => $b['updated'] <=> $a['updated'] );
		return array_slice( $lists, 0, self::MAX_LISTS, true );
	}

	/**
	 * One list, or null.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      List ID.
	 * @return array{name: string, items: array<int, array{p: int, v: int, a: array<string, string>, q: int}>, updated: int}|null
	 */
	public static function get( int $user_id, string $id ): ?array {
		$lists = self::all( $user_id );
		return $lists[ $id ] ?? null;
	}

	/**
	 * Save one list (new or changed). False when the customer has MAX_LISTS already.
	 *
	 * @param int                              $user_id User ID.
	 * @param string                           $id      List ID ('' = new).
	 * @param string                           $name    Name.
	 * @param array<int, array<string, mixed>> $items   Items.
	 * @return string The list's ID, '' when not saved.
	 */
	public static function put( int $user_id, string $id, string $name, array $items ): string {
		$lists = self::all( $user_id );
		if ( '' === $id ) {
			if ( count( $lists ) >= self::MAX_LISTS ) {
				return '';
			}
			do {
				$id = strtolower( wp_generate_password( 10, false ) );
			} while ( isset( $lists[ $id ] ) );
		} elseif ( ! isset( $lists[ $id ] ) ) {
			return '';
		}
		$clean = array();
		foreach ( $items as $item ) {
			$item = self::item( $item );
			if ( $item ) {
				$clean = self::merge( $clean, $item, true );
			}
		}
		$lists[ $id ] = array(
			'name'    => self::name( $name ),
			'items'   => array_slice( $clean, 0, self::MAX_ITEMS ),
			'updated' => time(),
		);
		update_user_meta( $user_id, self::META, $lists );
		return $id;
	}

	/**
	 * Delete a list.
	 *
	 * @param int    $user_id User ID.
	 * @param string $id      List ID.
	 */
	public static function delete( int $user_id, string $id ): bool {
		$lists = self::all( $user_id );
		if ( ! isset( $lists[ $id ] ) ) {
			return false;
		}
		unset( $lists[ $id ] );
		update_user_meta( $user_id, self::META, $lists );
		return true;
	}

	/**
	 * A clean item, or null.
	 *
	 * @param mixed $item Raw item: p (product), v (variation), a (options), q (quantity).
	 * @return array{p: int, v: int, a: array<string, string>, q: int}|null
	 */
	public static function item( $item ): ?array {
		if ( ! is_array( $item ) ) {
			return null;
		}
		$product = absint( $item['p'] ?? 0 );
		$qty     = (int) ( $item['q'] ?? 0 );
		if ( ! $product || $qty < 1 ) {
			return null;
		}
		$options = array();
		foreach ( array_slice( (array) ( $item['a'] ?? array() ), 0, 10, true ) as $key => $value ) {
			$key = sanitize_title( (string) $key );
			if ( str_starts_with( $key, 'attribute_' ) && is_scalar( $value ) ) {
				$options[ $key ] = mb_substr( wc_clean( (string) $value ), 0, 100 );
			}
		}
		ksort( $options );
		return array(
			'p' => $product,
			'v' => absint( $item['v'] ?? 0 ),
			'a' => $options,
			'q' => min( self::MAX_QTY, $qty ),
		);
	}

	/**
	 * Add an item to a list; the same product with the same options adds up (or, with
	 * $add false, the later one is dropped).
	 *
	 * @param array<int, array{p: int, v: int, a: array<string, string>, q: int}> $items Items.
	 * @param array{p: int, v: int, a: array<string, string>, q: int}             $item  Item.
	 * @param bool                                                                $add   Add quantities.
	 * @return array<int, array{p: int, v: int, a: array<string, string>, q: int}>
	 */
	private static function merge( array $items, array $item, bool $add ): array {
		foreach ( $items as $i => $have ) {
			if ( $have['p'] === $item['p'] && $have['v'] === $item['v'] && $have['a'] === $item['a'] ) {
				if ( $add ) {
					$items[ $i ]['q'] = min( self::MAX_QTY, $have['q'] + $item['q'] );
				}
				return $items;
			}
		}
		$items[] = $item;
		return $items;
	}

	/**
	 * A list name: plain text, at most MAX_NAME characters, never empty.
	 *
	 * @param string $name Name.
	 */
	private static function name( string $name ): string {
		$name = trim( mb_substr( sanitize_text_field( $name ), 0, self::MAX_NAME ) );
		return '' !== $name ? $name : __( 'My list', 'shevach-core' );
	}

	/**
	 * Whether a string is a list ID.
	 *
	 * @param string $id ID.
	 */
	public static function valid_id( string $id ): bool {
		return 1 === preg_match( '/^[a-z0-9]{10}$/D', $id );
	}

	/**
	 * The items of an order (only products that still exist).
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, array{p: int, v: int, a: array<string, string>, q: int}>
	 */
	public static function order_items( WC_Order $order ): array {
		$items = array();
		foreach ( $order->get_items() as $line ) {
			if ( ! $line instanceof \WC_Order_Item_Product || ! $line->get_product() ) {
				continue;
			}
			$options = array();
			foreach ( $line->get_meta_data() as $meta ) {
				$key = (string) $meta->key;
				if ( taxonomy_is_product_attribute( $key ) ) {
					$options[ 'attribute_' . sanitize_title( $key ) ] = sanitize_title( (string) $meta->value );
				} elseif ( meta_is_product_attribute( $key, $meta->value, $line->get_product_id() ) ) {
					$options[ 'attribute_' . sanitize_title( $key ) ] = (string) $meta->value;
				}
			}
			$item = self::item(
				array(
					'p' => $line->get_product_id(),
					'v' => $line->get_variation_id(),
					'a' => $options,
					'q' => (int) $line->get_quantity(),
				)
			);
			if ( $item ) {
				$items = self::merge( $items, $item, true );
			}
		}
		return $items;
	}

	/**
	 * The items in the cart.
	 *
	 * @return array<int, array{p: int, v: int, a: array<string, string>, q: int}>
	 */
	public static function cart_items(): array {
		$items = array();
		if ( ! WC()->cart ) {
			return $items;
		}
		foreach ( WC()->cart->get_cart() as $line ) {
			$item = self::item(
				array(
					'p' => (int) ( $line['product_id'] ?? 0 ),
					'v' => (int) ( $line['variation_id'] ?? 0 ),
					'a' => (array) ( $line['variation'] ?? array() ),
					'q' => (int) ( $line['quantity'] ?? 0 ),
				)
			);
			if ( $item ) {
				$items = self::merge( $items, $item, true );
			}
		}
		return $items;
	}

	/**
	 * The product an item buys (the variation for a variable product), when it can be bought
	 * now; null otherwise.
	 *
	 * @param array{p: int, v: int, a: array<string, string>, q: int} $item Item.
	 */
	public static function buyable( array $item ): ?WC_Product {
		$product = wc_get_product( $item['v'] ? $item['v'] : $item['p'] );
		if ( ! $product instanceof WC_Product || 'publish' !== get_post_status( $item['p'] ) ) {
			return null;
		}
		if ( $item['v'] && $product->get_parent_id() !== $item['p'] ) {
			return null;
		}
		if ( $product->is_type( 'variable' ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return null;
		}
		return $product;
	}

	/**
	 * Put a list's items in the cart. Returns how many were added and the names of those
	 * that could not be.
	 *
	 * @param array<int, array{p: int, v: int, a: array<string, string>, q: int}> $items Items.
	 * @return array{added: int, missing: string[]}
	 */
	public static function to_cart( array $items ): array {
		$added   = 0;
		$missing = array();
		foreach ( $items as $item ) {
			$product = self::buyable( $item );
			$name    = self::item_name( $item );
			$options = $item['a'];
			if ( $product && $item['v'] ) {
				// The variation's own options, plus the ones the customer chose for "any".
				$options = array_merge( $options, array_filter( (array) $product->get_variation_attributes() ) );
			}
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter, as its add-to-cart form runs it.
			if ( ! $product || ! apply_filters( 'woocommerce_add_to_cart_validation', true, $item['p'], $item['q'], $item['v'], $options ) ) {
				$missing[] = $name;
				continue;
			}
			try {
				$key = WC()->cart->add_to_cart( $item['p'], $item['q'], $item['v'], $options );
			} catch ( \Exception $e ) {
				$key = false;
			}
			if ( $key ) {
				++$added;
			} else {
				$missing[] = $name;
			}
		}
		return array(
			'added'   => $added,
			'missing' => $missing,
		);
	}

	/**
	 * An item's name with its options ("Mango – 1 kg"), or a placeholder when the product is gone.
	 *
	 * @param array{p: int, v: int, a: array<string, string>, q: int} $item Item.
	 */
	public static function item_name( array $item ): string {
		$parent = wc_get_product( $item['p'] );
		if ( ! $parent instanceof WC_Product ) {
			return __( 'A product that is no longer sold', 'shevach-core' );
		}
		if ( $item['v'] && ! $item['a'] ) {
			$variation = wc_get_product( $item['v'] );
			return wp_strip_all_tags( $variation instanceof WC_Product ? $variation->get_name() : $parent->get_name() );
		}
		$name   = wp_strip_all_tags( $parent->get_name() );
		$values = array();
		foreach ( $item['a'] as $key => $value ) {
			$taxonomy = substr( $key, 10 );
			if ( '' !== $value && taxonomy_exists( $taxonomy ) ) {
				$term  = get_term_by( 'slug', $value, $taxonomy );
				$value = $term instanceof \WP_Term ? $term->name : $value;
			}
			if ( '' !== $value ) {
				$values[] = wp_strip_all_tags( $value );
			}
		}
		return $values ? $name . ' – ' . implode( ', ', $values ) : $name;
	}

	/*
	 * ------------------------------------------------------------------
	 * Requests.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Handle a list action: a POST from the lists, cart or order page, or the orders
	 * table's "Save as list" link. Every action redirects back (POST, redirect, GET).
	 */
	public static function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- verified below, before anything changes.
		$post   = 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '' );
		$source = $post ? $_POST : $_GET;
		if ( empty( $source['shevach_list_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $source['shevach_list_action'] ) );
		$nonce  = isset( $source['_shevach_lists'] ) ? sanitize_text_field( wp_unslash( $source['_shevach_lists'] ) ) : '';
		$list   = isset( $source['list'] ) ? sanitize_key( wp_unslash( $source['list'] ) ) : '';
		// phpcs:enable
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			wc_add_notice( __( 'This page has expired. Please try again.', 'shevach-core' ), 'error' );
			self::redirect( self::url() );
		}
		if ( ! $post && 'from_order' !== $action ) {
			return;
		}
		$user = get_current_user_id();
		if ( '' !== $list && ! self::valid_id( $list ) ) {
			$list = '';
		}

		switch ( $action ) {
			case 'create':
				self::created( self::put( $user, '', self::posted_name(), array() ), true );
				break;
			case 'from_cart':
				$items = self::cart_items();
				if ( ! $items ) {
					wc_add_notice( __( 'Your cart is empty.', 'shevach-core' ), 'error' );
					self::redirect( wc_get_cart_url() );
				}
				$name = self::posted_name();
				/* translators: %s: date */
				self::created( self::put( $user, '', '' !== $name ? $name : sprintf( __( 'My cart, %s', 'shevach-core' ), wp_date( 'd/m/Y' ) ), $items ), false );
				break;
			case 'from_order':
				$order_id = absint( $source['order'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- verified above.
				$order    = $order_id ? wc_get_order( $order_id ) : null;
				// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's meta capability (the order's own customer).
				if ( ! $order instanceof WC_Order || ! current_user_can( 'view_order', $order_id ) ) {
					self::redirect( self::url() );
				}
				$items = self::order_items( $order );
				if ( ! $items ) {
					wc_add_notice( __( 'None of the products in this order are sold any more.', 'shevach-core' ), 'error' );
					self::redirect( self::url() );
				}
				/* translators: %s: order number */
				self::created( self::put( $user, '', sprintf( __( 'Order #%s', 'shevach-core' ), $order->get_order_number() ), $items ), false );
				break;
			case 'add_item':
				$have = $list ? self::get( $user, $list ) : null;
				if ( ! $have ) {
					self::redirect( self::url() );
				}
				$item = self::item(
					array(
						'p' => absint( $_POST['product'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
						'v' => absint( $_POST['variation'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
						'q' => 1,
					)
				);
				if ( $item && $item['v'] ) {
					$variation = wc_get_product( $item['v'] );
					$item['a'] = $variation instanceof \WC_Product_Variation && $variation->get_parent_id() === $item['p'] ? array_filter( (array) $variation->get_variation_attributes() ) : array();
				}
				if ( ! $item || ! self::buyable( $item ) || count( $have['items'] ) >= self::MAX_ITEMS ) {
					wc_add_notice( __( 'This product cannot be added to the list.', 'shevach-core' ), 'error' );
					self::redirect( self::url( $list ) );
				}
				$have['items'][] = $item;
				self::put( $user, $list, $have['name'], $have['items'] );
				/* translators: %s: product name */
				wc_add_notice( sprintf( __( '%s was added to the list.', 'shevach-core' ), self::item_name( $item ) ) );
				self::redirect( self::url( $list ) );
				break;
			case 'save':
			case 'to_cart':
				$have = $list ? self::get( $user, $list ) : null;
				if ( ! $have ) {
					self::redirect( self::url() );
				}
				$items = self::posted_items( $have['items'] );
				self::put( $user, $list, self::posted_name( $have['name'] ), $items );
				if ( 'save' === $action ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
					$removed = isset( $_POST['remove_item'] ) ? (int) $_POST['remove_item'] : -1;
					wc_add_notice(
						isset( $have['items'][ $removed ] )
							/* translators: %s: product name */
							? sprintf( __( '%s was removed from the list.', 'shevach-core' ), self::item_name( $have['items'][ $removed ] ) )
							: __( 'The list was saved.', 'shevach-core' )
					);
					self::redirect( self::url( $list ) );
				}
				self::filled( $items, self::url( $list ) );
				break;
			case 'list_to_cart':
				$have = $list ? self::get( $user, $list ) : null;
				if ( ! $have ) {
					self::redirect( self::url() );
				}
				self::filled( $have['items'], self::url() );
				break;
			case 'delete':
				$have = $list ? self::get( $user, $list ) : null;
				if ( $have && self::delete( $user, $list ) ) {
					/* translators: %s: list name */
					wc_add_notice( sprintf( __( 'The list “%s” was deleted.', 'shevach-core' ), $have['name'] ) );
				}
				self::redirect( self::url() );
				break;
		}
	}

	/**
	 * After a new list: to its page, or a notice that there is no room.
	 *
	 * @param string $id    The new list's ID ('' = not saved).
	 * @param bool   $blank Whether it was created empty.
	 */
	private static function created( string $id, bool $blank ): void {
		if ( '' === $id ) {
			/* translators: %d: most lists */
			wc_add_notice( sprintf( __( 'You can keep up to %d lists. Delete one to save a new one.', 'shevach-core' ), self::MAX_LISTS ), 'error' );
			self::redirect( self::url() );
		}
		wc_add_notice( $blank ? __( 'The list was created. Search below for products to add.', 'shevach-core' ) : __( 'The list was saved. You can change it here and order it again any time.', 'shevach-core' ) );
		self::redirect( self::url( $id ) );
	}

	/**
	 * After sending a list to the cart: to the cart, with what was and was not added.
	 *
	 * @param array<int, array{p: int, v: int, a: array<string, string>, q: int}> $items Items.
	 * @param string                                                              $back Where to go when nothing was added.
	 */
	private static function filled( array $items, string $back ): void {
		$result = self::to_cart( $items );
		if ( $result['missing'] ) {
			/* translators: %s: product names */
			wc_add_notice( sprintf( __( 'Not available now, so not added: %s.', 'shevach-core' ), implode( ', ', $result['missing'] ) ), 'notice' );
		}
		if ( ! $result['added'] ) {
			wc_add_notice( __( 'Nothing from this list can be ordered right now.', 'shevach-core' ), 'error' );
			self::redirect( $back );
		}
		/* translators: %d: number of products */
		wc_add_notice( sprintf( _n( '%d product from your list is in the cart.', '%d products from your list are in the cart.', $result['added'], 'shevach-core' ), $result['added'] ) );
		self::redirect( wc_get_cart_url() );
	}

	/**
	 * The posted list name ('' or $fallback when none was sent).
	 *
	 * @param string $fallback Fallback.
	 */
	private static function posted_name( string $fallback = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in handle().
		$name = isset( $_POST['list_name'] ) ? sanitize_text_field( wp_unslash( $_POST['list_name'] ) ) : '';
		return '' !== trim( $name ) ? $name : $fallback;
	}

	/**
	 * A list's items with the posted quantities: 0 or "Remove" takes a product out.
	 *
	 * @param array<int, array{p: int, v: int, a: array<string, string>, q: int}> $items Saved items.
	 * @return array<int, array{p: int, v: int, a: array<string, string>, q: int}>
	 */
	private static function posted_items( array $items ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle().
		$qty    = isset( $_POST['qty'] ) && is_array( $_POST['qty'] ) ? array_map( 'intval', wp_unslash( $_POST['qty'] ) ) : array();
		$remove = isset( $_POST['remove_item'] ) ? (int) $_POST['remove_item'] : -1;
		// phpcs:enable
		$out = array();
		foreach ( $items as $i => $item ) {
			$q = array_key_exists( $i, $qty ) ? $qty[ $i ] : $item['q'];
			if ( $i === $remove || $q < 1 ) {
				continue;
			}
			$item['q'] = min( self::MAX_QTY, $q );
			$out[]     = $item;
		}
		return $out;
	}

	/**
	 * Redirect and stop.
	 *
	 * @param string $url URL.
	 */
	private static function redirect( string $url ): void {
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * The lists page, or one list's page.
	 *
	 * @param string $id List ID.
	 */
	public static function url( string $id = '' ): string {
		if ( '' === $id ) {
			return wc_get_account_endpoint_url( self::ENDPOINT );
		}
		return wc_get_endpoint_url( self::ENDPOINT, $id, wc_get_page_permalink( 'myaccount' ) );
	}

	/**
	 * The hidden fields every list form carries.
	 *
	 * @param string $action Action.
	 * @param string $list_id List ID.
	 */
	private static function fields( string $action, string $list_id = '' ): string {
		return sprintf( '<input type="hidden" name="shevach_list_action" value="%s">', esc_attr( $action ) )
			. ( '' !== $list_id ? sprintf( '<input type="hidden" name="list" value="%s">', esc_attr( $list_id ) ) : '' )
			. sprintf( '<input type="hidden" name="_shevach_lists" value="%s">', esc_attr( wp_create_nonce( self::NONCE ) ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Pages.
	 * ------------------------------------------------------------------
	 */

	/**
	 * My Account → My lists (the endpoint's value is a list ID or empty).
	 *
	 * @param string $value Endpoint value.
	 */
	public static function endpoint( $value = '' ): void {
		$value = sanitize_key( (string) $value );
		$user  = get_current_user_id();
		if ( '' !== $value ) {
			$list = self::valid_id( $value ) ? self::get( $user, $value ) : null;
			if ( $list ) {
				self::list_page( $value, $list );
				return;
			}
			echo '<p>' . esc_html__( 'This list was not found.', 'shevach-core' ) . '</p>';
		}
		self::lists_page( self::all( $user ) );
	}

	/**
	 * All lists.
	 *
	 * @param array<string, array{name: string, items: array<int, array{p: int, v: int, a: array<string, string>, q: int}>, updated: int}> $lists Lists.
	 */
	private static function lists_page( array $lists ): void {
		echo '<div class="shevach-lists">';
		if ( ! $lists ) {
			echo '<p class="shevach-lists__intro">' . esc_html__( 'Save the products you order often as a list, and order them again in one tap. Save your cart (on the cart page) or a previous order (in Orders), or start a new list here.', 'shevach-core' ) . '</p>';
		} else {
			echo '<ul class="shevach-lists__all" role="list">';
			foreach ( $lists as $id => $list ) {
				$count = count( $list['items'] );
				echo '<li class="shevach-lists__card">';
				printf(
					'<h2 class="shevach-lists__name"><a href="%1$s">%2$s</a></h2><p class="shevach-lists__meta">%3$s</p>',
					esc_url( self::url( $id ) ),
					esc_html( $list['name'] ),
					/* translators: 1: number of products, 2: date */
					esc_html( sprintf( _n( '%1$d product · updated %2$s', '%1$d products · updated %2$s', $count, 'shevach-core' ), $count, wp_date( 'd/m/Y', $list['updated'] ) ) )
				);
				echo '<div class="shevach-lists__actions">';
				if ( $count ) {
					printf(
						'<form method="post" action="%1$s">%2$s<button type="submit" class="button">%3$s<span class="screen-reader-text">: %4$s</span></button></form>',
						esc_url( self::url() ),
						self::fields( 'list_to_cart', $id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields().
						esc_html__( 'Add to cart', 'shevach-core' ),
						esc_html( $list['name'] )
					);
				}
				printf(
					'<a class="button button--ghost" href="%1$s">%2$s<span class="screen-reader-text">: %3$s</span></a>',
					esc_url( self::url( $id ) ),
					esc_html__( 'Edit', 'shevach-core' ),
					esc_html( $list['name'] )
				);
				echo '</div></li>';
			}
			echo '</ul>';
		}
		if ( count( $lists ) < self::MAX_LISTS ) {
			printf(
				'<form method="post" class="shevach-lists__new" action="%1$s">%2$s<p class="form-row"><label for="shevach-new-list">%3$s</label><input type="text" class="input-text" id="shevach-new-list" name="list_name" maxlength="%4$d" autocomplete="off"></p><p><button type="submit" class="button">%5$s</button></p></form>',
				esc_url( self::url() ),
				self::fields( 'create' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields().
				esc_html__( 'New list name', 'shevach-core' ),
				(int) self::MAX_NAME,
				esc_html__( 'Create a list', 'shevach-core' )
			);
		}
		echo '</div>';
	}

	/**
	 * One list: rename, quantities, remove, add products, to the cart, delete.
	 *
	 * @param string                                                                                                        $id   List ID.
	 * @param array{name: string, items: array<int, array{p: int, v: int, a: array<string, string>, q: int}>, updated: int} $saved List.
	 */
	private static function list_page( string $id, array $saved ): void {
		echo '<div class="shevach-lists shevach-list">';
		printf( '<p><a class="shevach-list__back" href="%1$s">%2$s</a></p>', esc_url( self::url() ), esc_html__( '← All lists', 'shevach-core' ) );

		printf( '<form method="post" class="shevach-list__form" action="%1$s">%2$s', esc_url( self::url( $id ) ), self::fields( 'save', $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields().
		// Enter in a field submits with the first button: "Save changes", never a "Remove".
		printf( '<button type="submit" class="screen-reader-text" name="shevach_list_action" value="save" tabindex="-1" aria-hidden="true">%s</button>', esc_html__( 'Save changes', 'shevach-core' ) );
		printf(
			'<p class="form-row"><label for="shevach-list-name">%1$s</label><input type="text" class="input-text" id="shevach-list-name" name="list_name" value="%2$s" maxlength="%3$d" required></p>',
			esc_html__( 'List name', 'shevach-core' ),
			esc_attr( $saved['name'] ),
			(int) self::MAX_NAME
		);

		if ( ! $saved['items'] ) {
			echo '<p class="shevach-list__empty">' . esc_html__( 'The list is empty. Search below for products to add.', 'shevach-core' ) . '</p>';
		} else {
			echo '<table class="shop_table shevach-list__items"><caption class="screen-reader-text">' . esc_html__( 'Products in the list', 'shevach-core' ) . '</caption><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Product', 'shevach-core' ) . '</th><th scope="col">' . esc_html__( 'Price', 'shevach-core' ) . '</th><th scope="col">' . esc_html__( 'Quantity', 'shevach-core' ) . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__( 'Remove', 'shevach-core' ) . '</span></th></tr></thead><tbody>';
			foreach ( $saved['items'] as $i => $item ) {
				$product = self::buyable( $item );
				$name    = self::item_name( $item );
				$image   = $product ? $product->get_image( 'woocommerce_gallery_thumbnail', array( 'alt' => '' ) ) : '';
				$link    = $product ? get_permalink( $item['p'] ) : '';
				echo '<tr' . ( $product ? '' : ' class="is-unavailable"' ) . '>';
				printf(
					'<td class="shevach-list__product">%1$s<span>%2$s%3$s</span></td>',
					wp_kses_post( $image ),
					$link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ),
					$product ? '' : '<span class="shevach-list__badge">' . esc_html__( 'Not available now', 'shevach-core' ) . '</span>'
				);
				printf( '<td class="shevach-list__price">%s</td>', $product ? wp_kses_post( $product->get_price_html() ) : '' );
				printf(
					'<td class="shevach-list__qty"><label class="screen-reader-text" for="shevach-qty-%1$d">%2$s</label><input type="number" class="input-text qty" id="shevach-qty-%1$d" name="qty[%1$d]" value="%3$d" min="0" max="%4$d" step="1" inputmode="numeric"></td>',
					(int) $i,
					/* translators: %s: product name */
					esc_html( sprintf( __( 'Quantity of %s', 'shevach-core' ), $name ) ),
					(int) $item['q'],
					(int) self::MAX_QTY
				);
				printf(
					'<td class="shevach-list__remove"><button type="submit" class="shevach-list__remove-btn" name="remove_item" value="%1$d" aria-label="%2$s"><span aria-hidden="true">×</span></button></td>',
					(int) $i,
					/* translators: %s: product name */
					esc_attr( sprintf( __( 'Remove %s from the list', 'shevach-core' ), $name ) )
				);
				echo '</tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p class="shevach-list__buttons">';
		if ( $saved['items'] ) {
			printf( '<button type="submit" class="button" name="shevach_list_action" value="to_cart">%s</button> ', esc_html__( 'Add the list to the cart', 'shevach-core' ) );
		}
		printf( '<button type="submit" class="button button--ghost" name="shevach_list_action" value="save">%s</button>', esc_html__( 'Save changes', 'shevach-core' ) );
		echo '</p></form>';

		self::find_form( $id, count( $saved['items'] ) < self::MAX_ITEMS );

		printf(
			'<form method="post" class="shevach-list__delete" action="%1$s">%2$s<button type="submit" class="shevach-list__delete-btn">%3$s</button></form>',
			esc_url( self::url() ),
			self::fields( 'delete', $id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields().
			esc_html__( 'Delete this list', 'shevach-core' )
		);
		echo '</div>';
	}

	/**
	 * "Add products": a search on the list's page (GET ?find=), each result with its own
	 * "Add" button (one per option for a product with options).
	 *
	 * @param string $id   List ID.
	 * @param bool   $room Whether the list has room for more products.
	 */
	private static function find_form( string $id, bool $room ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a search, it changes nothing.
		$find = isset( $_GET['find'] ) ? trim( mb_substr( sanitize_text_field( wp_unslash( $_GET['find'] ) ), 0, 64 ) ) : '';
		echo '<section class="shevach-list__find" aria-labelledby="shevach-find-title">';
		echo '<h2 id="shevach-find-title">' . esc_html__( 'Add products', 'shevach-core' ) . '</h2>';
		if ( ! $room ) {
			/* translators: %d: most products */
			echo '<p>' . esc_html( sprintf( __( 'A list holds up to %d products.', 'shevach-core' ), self::MAX_ITEMS ) ) . '</p></section>';
			return;
		}
		printf(
			'<form method="get" role="search" aria-label="%5$s" class="shevach-list__search" action="%1$s"><label for="shevach-find">%2$s</label><span class="shevach-list__search-row"><input type="search" class="input-text" id="shevach-find" name="find" value="%3$s" minlength="2" maxlength="64"><button type="submit" class="button">%4$s</button></span></form>',
			esc_url( self::url( $id ) ),
			esc_html__( 'Product name', 'shevach-core' ),
			esc_attr( $find ),
			esc_html__( 'Search', 'shevach-core' ),
			esc_attr__( 'Find products for the list', 'shevach-core' )
		);
		if ( mb_strlen( $find ) < 2 ) {
			echo '</section>';
			return;
		}
		$rows = self::find( $find );
		if ( ! $rows ) {
			echo '<p role="status">' . esc_html__( 'No products were found.', 'shevach-core' ) . '</p></section>';
			return;
		}
		/* translators: %d: number of results */
		echo '<p class="screen-reader-text" role="status">' . esc_html( sprintf( _n( '%d result', '%d results', count( $rows ), 'shevach-core' ), count( $rows ) ) ) . '</p>';
		echo '<ul class="shevach-list__results" role="list">';
		foreach ( $rows as $row ) {
			printf(
				'<li><span class="shevach-list__result-name">%1$s</span><span class="shevach-list__result-price">%2$s</span><form method="post" action="%3$s">%4$s<input type="hidden" name="product" value="%5$d"><input type="hidden" name="variation" value="%6$d"><button type="submit" class="button button--small">%7$s<span class="screen-reader-text">: %8$s</span></button></form></li>',
				esc_html( $row['name'] ),
				wp_kses_post( $row['price'] ),
				esc_url( self::url( $id ) ),
				self::fields( 'add_item', $id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields().
				(int) $row['p'],
				(int) $row['v'],
				esc_html__( 'Add', 'shevach-core' ),
				esc_html( $row['name'] )
			);
		}
		echo '</ul></section>';
	}

	/**
	 * Products matching a search that can be bought now; a product with options gives one
	 * row per option in stock.
	 *
	 * @param string $find Search.
	 * @return array<int, array{p: int, v: int, name: string, price: string}>
	 */
	public static function find( string $find ): array {
		$ids  = get_posts(
			array(
				's'                      => $find,
				'post_type'              => 'product',
				'post_status'            => 'publish',
				'has_password'           => false,
				'posts_per_page'         => self::FIND_LIMIT,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'suppress_filters'       => false, // The store's search (Search::filter_search_sql) also matches the Hebrew name.
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- hidden products stay out, as in the store's search.
					array(
						'taxonomy' => 'product_visibility',
						'field'    => 'name',
						'terms'    => array( 'exclude-from-search' ),
						'operator' => 'NOT IN',
					),
				),
			)
		);
		$rows = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );
			if ( ! $product instanceof WC_Product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				continue;
			}
			if ( $product instanceof \WC_Product_Variable ) {
				foreach ( array_slice( $product->get_children(), 0, 10 ) as $child ) {
					$item      = self::item(
						array(
							'p' => $product->get_id(),
							'v' => (int) $child,
							'q' => 1,
						)
					);
					$variation = $item ? self::buyable( $item ) : null;
					$options   = $variation ? (array) $variation->get_variation_attributes() : array();
					// A variation left open ("any size") needs the product page to choose.
					if ( $item && $variation && count( array_filter( $options ) ) === count( $options ) ) {
						$item['a'] = $options;
						$rows[]    = array(
							'p'     => $item['p'],
							'v'     => $item['v'],
							'name'  => self::item_name( $item ),
							'price' => (string) $variation->get_price_html(),
						);
					}
				}
				continue;
			}
			if ( $product->is_type( 'simple' ) ) {
				$rows[] = array(
					'p'     => $product->get_id(),
					'v'     => 0,
					'name'  => wp_strip_all_tags( $product->get_name() ),
					'price' => (string) $product->get_price_html(),
				);
			}
		}
		return array_slice( $rows, 0, 30 );
	}

	/*
	 * ------------------------------------------------------------------
	 * Orders and cart.
	 * ------------------------------------------------------------------
	 */

	/**
	 * The orders table: "Order again" and "Save as list" next to "View".
	 *
	 * @param array<string, array{url: string, name: string}> $actions Actions.
	 * @param mixed                                           $order   Order.
	 * @return array<string, array{url: string, name: string}>
	 */
	public static function order_actions( $actions, $order ): array {
		$actions = (array) $actions;
		if ( ! $order instanceof WC_Order ) {
			return $actions;
		}
		if ( $order->has_status( self::reorder_statuses( array( 'completed' ) ) ) ) {
			$actions['order-again'] = array(
				'url'  => wp_nonce_url( add_query_arg( 'order_again', $order->get_id(), wc_get_cart_url() ), 'woocommerce-order_again' ),
				'name' => __( 'Order again', 'shevach-core' ),
			);
		}
		$actions['save-list'] = array(
			'url'  => add_query_arg(
				array(
					'shevach_list_action' => 'from_order',
					'order'               => $order->get_id(),
					'_shevach_lists'      => wp_create_nonce( self::NONCE ),
				),
				self::url()
			),
			'name' => __( 'Save as list', 'shevach-core' ),
		);
		return $actions;
	}

	/**
	 * The order page: "Save as list" next to WooCommerce's "Order again".
	 *
	 * @param mixed $order Order.
	 */
	public static function order_form( $order ): void {
		if ( ! $order instanceof WC_Order || ! is_user_logged_in() || is_order_received_page() || ! current_user_can( 'view_order', $order->get_id() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's meta capability (the order's own customer).
			return;
		}
		printf(
			'<form method="post" class="shevach-list-save" action="%1$s">%2$s<input type="hidden" name="order" value="%3$d"><button type="submit" class="button button--ghost">%4$s</button></form>',
			esc_url( self::url() ),
			self::fields( 'from_order' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields().
			(int) $order->get_id(),
			esc_html__( 'Save as list', 'shevach-core' )
		);
	}

	/**
	 * The cart page: save the cart as a list (logged-in customers; others are told to log in).
	 */
	public static function cart_form(): void {
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		echo '<section class="shevach-list-save shevach-list-save--cart" aria-labelledby="shevach-save-cart">';
		echo '<h2 id="shevach-save-cart">' . esc_html__( 'Order this often?', 'shevach-core' ) . '</h2>';
		if ( ! is_user_logged_in() ) {
			printf(
				'<p>%1$s <a href="%2$s">%3$s</a></p></section>',
				esc_html__( 'Save your cart as a list and order it again in one tap.', 'shevach-core' ),
				esc_url( wc_get_page_permalink( 'myaccount' ) ),
				esc_html__( 'Log in to save it', 'shevach-core' )
			);
			return;
		}
		printf(
			'<form method="post" action="%1$s">%2$s<p class="form-row"><label for="shevach-cart-list">%3$s</label><span class="shevach-list__search-row"><input type="text" class="input-text" id="shevach-cart-list" name="list_name" maxlength="%4$d" placeholder="%5$s" autocomplete="off"><button type="submit" class="button button--ghost">%6$s</button></span></p></form></section>',
			esc_url( self::url() ),
			self::fields( 'from_cart' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in fields().
			esc_html__( 'List name (optional)', 'shevach-core' ),
			(int) self::MAX_NAME,
			esc_attr__( 'For example: weekly fruit', 'shevach-core' ),
			esc_html__( 'Save as list', 'shevach-core' )
		);
	}
}
