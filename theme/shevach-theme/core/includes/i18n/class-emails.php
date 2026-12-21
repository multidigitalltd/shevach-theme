<?php
/**
 * Customer emails in the language of the order.
 *
 * The language is saved on the order at checkout. Every email to the customer about that
 * order (received, processing, completed, refunded, notes, invoice, review request) is then
 * written in it, whoever triggers it: the shopper's checkout, a payment callback, the admin
 * changing the status, the scheduler, or a resend from the order screen. Emails to the store
 * are in the language set in Settings > Shevach (Hebrew by default), whatever page sent them,
 * with the products' Hebrew names (replaces the live site's snippet 126).
 *
 * WooCommerce picks the email language before it loads the order, so the order is noted
 * when its notification starts (see watch()) and the language is applied per email.
 * Customer emails that are not about an order (new account, password reset) need nothing
 * here: WooCommerce switches them to get_locale(), which is already the page language.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\I18n;

use Shevach\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Order language and email language.
 */
final class Emails {

	/**
	 * Order meta holding the language code.
	 */
	public const META = '_shevach_lang';

	/**
	 * Order meta WPML used for the same purpose (orders from before the migration).
	 */
	private const WPML_META = 'wpml_language';

	/**
	 * Language of each notification in progress, innermost last (null: not about an order).
	 *
	 * @var array<int, string|null>
	 */
	private static array $orders = array();

	/**
	 * Emails whose language we switched, by object id.
	 *
	 * @var array<int, bool>
	 */
	private static array $switched = array();

	/**
	 * Store emails being written, by object id (their product names are translated).
	 *
	 * @var array<int, bool>
	 */
	private static array $store = array();

	/**
	 * Product meta with a Hebrew name for the store (the live site's own field), read first.
	 */
	private const STORE_NAME_META = 'shv_name_he';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'remember' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( self::class, 'remember_and_save' ) );
		add_filter( 'woocommerce_email_actions', array( self::class, 'watch' ), PHP_INT_MAX );
		add_action( 'woocommerce_before_resend_order_emails', array( self::class, 'enter' ) );
		add_action( 'woocommerce_after_resend_order_email', array( self::class, 'leave' ) );
		add_filter( 'woocommerce_allow_switching_email_locale', array( self::class, 'switch_email' ), 10, 2 );
		add_filter( 'woocommerce_allow_restoring_email_locale', array( self::class, 'restore_email' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( self::class, 'admin_field' ) );
		add_filter( 'woocommerce_order_item_get_name', array( self::class, 'store_item_name' ), 98, 2 );
	}

	/**
	 * Language of the emails to the store.
	 */
	public static function store_lang(): string {
		$lang = (string) Settings::get( 'store_email' );
		return isset( Language::LANGS[ $lang ] ) ? $lang : Language::DEFAULT_LANG;
	}

	/**
	 * Save the checkout language on a new order (classic checkout: saved by WooCommerce after).
	 *
	 * @param mixed $order Order being created.
	 */
	public static function remember( $order ): void {
		if ( $order instanceof \WC_Order ) {
			$order->update_meta_data( self::META, Language::current() );
		}
	}

	/**
	 * Same for the block checkout (Store API), which may not save the order again.
	 *
	 * @param mixed $order Order being created.
	 */
	public static function remember_and_save( $order ): void {
		if ( $order instanceof \WC_Order ) {
			self::remember( $order );
			$order->save_meta_data();
		}
	}

	/**
	 * Language of an order, or null when unknown (WooCommerce's default then applies).
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function order_lang( \WC_Order $order ): ?string {
		foreach ( array( self::META, self::WPML_META ) as $key ) {
			$lang = sanitize_key( (string) $order->get_meta( $key ) );
			if ( isset( Language::LANGS[ $lang ] ) ) {
				return $lang;
			}
		}
		return null;
	}

	/**
	 * Note the order around each email notification WooCommerce sends.
	 *
	 * @param mixed $actions Actions that send emails.
	 * @return mixed The same actions.
	 */
	public static function watch( $actions ) {
		foreach ( (array) $actions as $action ) {
			if ( is_string( $action ) ) {
				add_action( $action . '_notification', array( self::class, 'enter' ), 1 );
				add_action( $action . '_notification', array( self::class, 'leave' ), PHP_INT_MAX, 0 );
			}
		}
		return $actions;
	}

	/**
	 * A notification starts: note its order's language.
	 *
	 * @param mixed $arg First argument of the notification: order, order ID, or note data.
	 */
	public static function enter( $arg = null ): void {
		$order = null;
		if ( $arg instanceof \WC_Order ) {
			$order = $arg;
		} elseif ( self::is_order_action( (string) current_filter() ) ) {
			$id    = is_array( $arg ) ? (int) ( $arg['order_id'] ?? 0 ) : absint( $arg );
			$order = $id ? wc_get_order( $id ) : null;
		}
		self::$orders[] = $order instanceof \WC_Order ? self::order_lang( $order ) : null;
	}

	/**
	 * A notification ends.
	 */
	public static function leave(): void {
		array_pop( self::$orders );
	}

	/**
	 * Whether a notification's first argument is an order (other emails pass a user or product ID).
	 *
	 * @param string $action Hook name.
	 */
	private static function is_order_action( string $action ): bool {
		return (bool) preg_match( '/^woocommerce_(order_|new_customer_note|send_review_request)/', $action );
	}

	/**
	 * Before a customer email: switch to the order's language.
	 *
	 * Returning false stops WooCommerce from switching to the site language on top.
	 *
	 * @param mixed $allow Whether WooCommerce may switch.
	 * @param mixed $email Email.
	 * @return mixed
	 */
	public static function switch_email( $allow, $email ) {
		if ( ! $allow || ! $email instanceof \WC_Email ) {
			return $allow;
		}
		if ( ! $email->is_customer_email() ) {
			// WooCommerce leaves store emails in the request's language: the store's choice instead.
			self::$store[ spl_object_id( $email ) ] = true;
			if ( self::store_lang() !== Language::current() ) {
				Language::switch_to( self::store_lang() );
				self::$switched[ spl_object_id( $email ) ] = true;
			}
			return $allow;
		}
		$lang = self::$orders ? end( self::$orders ) : null;
		if ( null === $lang ) {
			return $allow;
		}
		Language::switch_to( $lang );
		self::$switched[ spl_object_id( $email ) ] = true;
		return false;
	}

	/**
	 * After that email: switch back.
	 *
	 * @param mixed $allow Whether WooCommerce may restore.
	 * @param mixed $email Email.
	 * @return mixed
	 */
	public static function restore_email( $allow, $email ) {
		if ( is_object( $email ) ) {
			unset( self::$store[ spl_object_id( $email ) ] );
		}
		if ( ! is_object( $email ) || empty( self::$switched[ spl_object_id( $email ) ] ) ) {
			return $allow;
		}
		unset( self::$switched[ spl_object_id( $email ) ] );
		Language::restore();
		return false;
	}

	/**
	 * Show the order language on the order screen (the store answers in it).
	 *
	 * @param mixed $order Order.
	 */
	public static function admin_field( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$lang = self::order_lang( $order );
		if ( null === $lang ) {
			return;
		}
		printf(
			'<p class="form-field form-field-wide"><strong>%s</strong> %s</p>',
			esc_html__( 'Customer language:', 'shevach-core' ),
			esc_html( Language::LANGS[ $lang ]['name'] )
		);
	}

	/**
	 * In a Hebrew email to the store, each product line reads the product's Hebrew name: the
	 * store's own field on the variation or the product, then the Hebrew site's name. Only the
	 * text read for the email changes, never the saved order.
	 *
	 * @param mixed $name Item name.
	 * @param mixed $item Order item.
	 * @return mixed
	 */
	public static function store_item_name( $name, $item ) {
		if ( ! self::$store || 'he' !== self::store_lang() || ! $item instanceof \WC_Order_Item_Product || ! $item->get_product_id() ) {
			return $name;
		}
		foreach ( array( $item->get_variation_id(), $item->get_product_id() ) as $id ) {
			$value = $id ? get_post_meta( $id, self::STORE_NAME_META, true ) : '';
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				return trim( $value );
			}
		}
		return Content::post_value( (int) $item->get_product_id(), Content::META_TITLE ) ?? $name;
	}
}
