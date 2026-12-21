<?php
/**
 * Checkout fields (replaces the "Checkout Field Editor for WooCommerce" plugin).
 *
 * The same fields as the plugin's set-up on the live site, under the same names, so the
 * values on past orders and on customers' saved addresses keep showing:
 *
 * - Address: neighborhood (billing_state), street (billing_address_1), building number, apartment,
 *   floor, entrance, elevator, and the recipient's phone, which the plugin kept in billing_city.
 *   Country is Israel and hidden; the second address line, postcode and company are gone.
 * - Contact: first and last name, phone, WhatsApp (optional), email.
 * - Notes and a card / personal letter (optional).
 *
 * They are the address fields (woocommerce_default_address_fields), so WooCommerce's own
 * country script labels and orders them, saves them on the order (_billing_*) and on the
 * customer, and the "My account" address form has them too. Store pickup (Checkout) hides the
 * address part. The order screen, the emails and the order page show the extra fields.
 *
 * Everything stands down while the plugin is active, so turning it off is the switch.
 *
 * @package Shevach\Core
 */

namespace Shevach\Core\Store;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Checkout fields.
 */
final class Fields {

	/**
	 * The extra fields that are part of the address (also on a separate shipping address).
	 */
	private const ADDRESS_EXTRAS = array( 'street_number', 'apt', 'floor', 'entrance', 'elevator' );

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'hook' ) );
	}

	/**
	 * Hook in once WooCommerce and the plugins are loaded.
	 */
	public static function hook(): void {
		if ( self::plugin_active() ) {
			return;
		}
		add_filter( 'woocommerce_default_address_fields', array( self::class, 'address_fields' ), 1000 );
		add_filter( 'woocommerce_billing_fields', array( self::class, 'billing_fields' ), 1000 );
		add_filter( 'woocommerce_shipping_fields', array( self::class, 'shipping_fields' ), 1000 );
		add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'posted' ), 5 );
		add_filter( 'woocommerce_checkout_get_value', array( self::class, 'fresh' ), 10, 2 );
		add_filter( 'default_checkout_billing_country', array( self::class, 'country' ) );
		add_filter( 'default_checkout_shipping_country', array( self::class, 'country' ) );
		add_filter( 'woocommerce_shipping_calculator_enable_city', '__return_false' );
		add_filter( 'woocommerce_admin_billing_fields', array( self::class, 'admin_fields' ), 20, 2 );
		add_filter( 'woocommerce_admin_shipping_fields', array( self::class, 'admin_shipping_fields' ), 20, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( self::class, 'admin_texts' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'admin_save_texts' ), 50 );
		add_filter( 'woocommerce_email_order_meta_fields', array( self::class, 'email_fields' ), 20, 3 );
		add_action( 'woocommerce_order_details_after_customer_details', array( self::class, 'order_details' ) );
	}

	/**
	 * Whether Checkout Field Editor for WooCommerce is active.
	 */
	public static function plugin_active(): bool {
		return defined( 'THWCFD_VERSION' ) || class_exists( 'THWCFD', false );
	}

	/**
	 * Whether the store sells in Israel (then the country is fixed and hidden).
	 */
	private static function israel(): bool {
		return function_exists( 'WC' ) && WC()->countries && isset( WC()->countries->get_allowed_countries()['IL'] );
	}

	/**
	 * The extra fields: key (without "billing_") => label, in order. Shown on the order screen,
	 * in the emails and on the order page.
	 *
	 * @return array<string, string>
	 */
	public static function extras(): array {
		return array(
			'whatsapp'      => __( 'WhatsApp number', 'shevach-core' ),
			'street_number' => __( 'Building number', 'shevach-core' ),
			'apt'           => __( 'Apartment', 'shevach-core' ),
			'floor'         => __( 'Floor', 'shevach-core' ),
			'entrance'      => __( 'Entrance', 'shevach-core' ),
			'elevator'      => __( 'Elevator', 'shevach-core' ),
			'city'          => __( 'Recipient’s phone number', 'shevach-core' ),
			'notes'         => __( 'Notes', 'shevach-core' ),
			'card'          => __( 'Card / personal letter', 'shevach-core' ),
		);
	}

	/**
	 * Elevator answers.
	 *
	 * @return array<string, string>
	 */
	private static function elevator(): array {
		return array(
			'yes' => __( 'Yes', 'shevach-core' ),
			'no'  => __( 'No', 'shevach-core' ),
		);
	}

	/**
	 * The address fields (checkout, "My account" and WooCommerce's country script).
	 *
	 * @param array $fields Default address fields.
	 */
	public static function address_fields( $fields ): array {
		$fields = (array) $fields;
		unset( $fields['company'], $fields['address_2'], $fields['postcode'] );
		$labels  = self::extras();
		$country = array( 'form-row-wide', 'address-field', 'update_totals_on_change' );
		if ( self::israel() ) {
			$country[] = 'shevach-fixed-country';
		}
		$fields['country'] = array_merge(
			(array) ( $fields['country'] ?? array() ),
			array(
				'priority' => 60,
				'class'    => $country,
			)
		);
		// Recent WooCommerce versions count the phone as an address field too, and their country
		// script re-labels and re-orders it from here.
		if ( isset( $fields['phone'] ) ) {
			$fields['phone'] = array_merge(
				(array) $fields['phone'],
				array(
					'required' => true,
					'priority' => 30,
					'class'    => array( 'form-row-first' ),
				)
			);
		}
		$fields['state']         = array_merge(
			(array) ( $fields['state'] ?? array() ),
			array(
				'priority' => 70,
				'class'    => array( 'form-row-wide', 'address-field' ),
			)
		);
		$fields['address_1']     = array_merge(
			(array) ( $fields['address_1'] ?? array() ),
			array(
				'label'        => __( 'Street', 'shevach-core' ),
				'placeholder'  => '',
				'required'     => true,
				'priority'     => 80,
				'class'        => array( 'form-row-first', 'address-field' ),
				'autocomplete' => 'address-line1',
			)
		);
		$text                    = static fn( string $key, int $priority, string $side, string $auto = '' ): array => array(
			'label'        => $labels[ $key ],
			'required'     => true,
			'priority'     => $priority,
			'class'        => array( 'form-row-' . $side, 'address-field' ),
			'autocomplete' => $auto, // None for apartment, floor, entrance: there is no such token.
		);
		$fields['street_number'] = $text( 'street_number', 90, 'last', 'address-line2' );
		$fields['apt']           = $text( 'apt', 100, 'first' );
		$fields['floor']         = $text( 'floor', 110, 'last' );
		$fields['entrance']      = $text( 'entrance', 120, 'first' );
		$fields['elevator']      = array(
			'type'     => 'radio',
			'label'    => $labels['elevator'],
			'required' => true,
			'priority' => 130,
			'class'    => array( 'form-row-last', 'address-field', 'shevach-radio-row' ),
			'options'  => self::elevator(),
		);
		$fields['city']          = array_merge(
			(array) ( $fields['city'] ?? array() ),
			array(
				'type'         => 'tel',
				'label'        => $labels['city'],
				'placeholder'  => '05X-XXXXXXX',
				'required'     => true,
				'priority'     => 140,
				'class'        => array( 'form-row-wide', 'address-field' ),
				'validate'     => array( 'phone' ),
				'autocomplete' => '', // Not the customer's own phone: nothing to fill in.
			)
		);
		return $fields;
	}

	/**
	 * Billing: contact details first, then the address, then notes and the card.
	 *
	 * @param array $fields Billing fields.
	 */
	public static function billing_fields( $fields ): array {
		$fields = (array) $fields;
		$labels = self::extras();
		foreach ( array(
			'billing_first_name' => 10,
			'billing_last_name'  => 20,
		) as $key => $priority ) {
			if ( isset( $fields[ $key ] ) ) {
				$fields[ $key ]['priority'] = $priority;
			}
		}
		$fields['billing_phone']    = array_merge(
			(array) ( $fields['billing_phone'] ?? array() ),
			array(
				'type'     => 'tel',
				'required' => true,
				'priority' => 30,
				'class'    => array( 'form-row-first' ),
				'validate' => array( 'phone' ),
			)
		);
		$fields['billing_whatsapp'] = array(
			'type'         => 'tel',
			'label'        => $labels['whatsapp'],
			'placeholder'  => '05X-XXXXXXX',
			'required'     => false,
			'priority'     => 40,
			'class'        => array( 'form-row-last' ),
			'validate'     => array( 'phone' ),
			'autocomplete' => 'tel',
		);
		if ( isset( $fields['billing_email'] ) ) {
			$fields['billing_email']['priority'] = 50;
			$fields['billing_email']['class']    = array( 'form-row-wide' );
		}
		foreach ( array(
			'notes' => 200,
			'card'  => 210,
		) as $key => $priority ) {
			$fields[ 'billing_' . $key ] = array(
				'type'     => 'textarea',
				'label'    => $labels[ $key ],
				'required' => false,
				'priority' => $priority,
				'class'    => array( 'form-row-wide' ),
			);
		}
		return $fields;
	}

	/**
	 * A different shipping address has the address part only: the notes and the recipient's
	 * phone belong to the order (billing).
	 *
	 * @param array $fields Shipping fields.
	 */
	public static function shipping_fields( $fields ): array {
		$fields = (array) $fields;
		unset( $fields['shipping_city'] );
		// The phone is required for the customer (billing), not again for another address.
		if ( isset( $fields['shipping_phone'] ) ) {
			$fields['shipping_phone']['required'] = false;
		}
		return $fields;
	}

	/**
	 * Fixed values: Israel as the country.
	 *
	 * @param array $data Posted checkout data.
	 */
	public static function posted( $data ): array {
		$data = (array) $data;
		if ( self::israel() ) {
			foreach ( array( 'billing_country', 'shipping_country' ) as $key ) {
				if ( array_key_exists( $key, $data ) ) {
					$data[ $key ] = 'IL';
				}
			}
		}
		return $data;
	}

	/**
	 * The notes and the card are for one order: the next order starts with them empty.
	 *
	 * @param mixed  $value Value (null: WooCommerce's own).
	 * @param string $input Field key.
	 * @return mixed
	 */
	public static function fresh( $value, $input ) {
		return in_array( $input, array( 'billing_notes', 'billing_card' ), true ) ? '' : $value;
	}

	/**
	 * The checkout's country: Israel.
	 *
	 * @param mixed $country Default country.
	 * @return mixed
	 */
	public static function country( $country ) {
		return self::israel() ? 'IL' : $country;
	}

	/**
	 * A field's value on an order: WooCommerce's own key (_billing_x), else the plugin's (billing_x).
	 *
	 * @param WC_Order $order Order.
	 * @param string   $key   Field key without "billing_".
	 */
	public static function value( WC_Order $order, string $key ): string {
		if ( 'city' === $key ) {
			return (string) $order->get_billing_city();
		}
		// The address part comes from the delivery address: the shipping one (WooCommerce copies
		// the billing values into it unless the customer gave another address), else billing,
		// only when the order has no shipping value at all (one left or made empty stays empty).
		$types = in_array( $key, self::ADDRESS_EXTRAS, true ) ? array( 'shipping', 'billing' ) : array( 'billing' );
		$value = '';
		foreach ( $types as $type ) {
			if ( self::has( $order, $type . '_' . $key ) ) {
				$value = self::stored( $order, $type . '_' . $key );
				break;
			}
		}
		if ( 'elevator' === $key ) {
			$value = self::elevator()[ strtolower( $value ) ] ?? $value;
		}
		return $value;
	}

	/**
	 * One stored value: WooCommerce's own key ("_billing_apt") when the order has it, even empty
	 * (a value cleared on the order screen stays cleared), else the plugin's key ("billing_apt")
	 * that orders placed with Checkout Field Editor may hold instead.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $name  Field name with its type, e.g. "billing_apt".
	 */
	private static function stored( WC_Order $order, string $name ): string {
		return (string) ( $order->meta_exists( '_' . $name ) ? $order->get_meta( '_' . $name ) : $order->get_meta( $name ) );
	}

	/**
	 * Whether the order holds a value for a field, under either key, even an empty one.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $name  Field name with its type, e.g. "shipping_apt".
	 */
	private static function has( WC_Order $order, string $name ): bool {
		return $order->meta_exists( '_' . $name ) || $order->meta_exists( $name );
	}

	/**
	 * A field's value for the order screen's edit form: the stored value under either key, with
	 * the elevator answer as the select's own key ("Yes" saved by the plugin becomes "yes").
	 *
	 * @param WC_Order $order Order.
	 * @param string   $name  Field name with its type, e.g. "billing_elevator".
	 */
	private static function admin_value( WC_Order $order, string $name ): string {
		$value = self::stored( $order, $name );
		if ( str_ends_with( $name, '_elevator' ) && isset( self::elevator()[ strtolower( $value ) ] ) ) {
			$value = strtolower( $value );
		}
		return $value;
	}

	/**
	 * The extra fields with a value: label => value.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, string>
	 */
	private static function filled( WC_Order $order ): array {
		$out = array();
		foreach ( self::extras() as $key => $label ) {
			$value = trim( self::value( $order, $key ) );
			if ( '' !== $value ) {
				$out[ $label ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The order screen: the extra fields under the billing address, editable there.
	 *
	 * @param array $fields Billing fields of the order screen.
	 * @param mixed $order  Order (WooCommerce 8.6+).
	 */
	public static function admin_fields( $fields, $order = null ): array {
		$fields = (array) $fields;
		unset( $fields['company'], $fields['address_2'], $fields['postcode'] );
		$labels = self::extras();
		if ( isset( $fields['address_1'] ) ) {
			$fields['address_1']['label'] = __( 'Street', 'shevach-core' );
		}
		if ( isset( $fields['city'] ) ) {
			$fields['city']['label'] = $labels['city'];
		}
		$extra = array();
		foreach ( $labels as $key => $label ) {
			// The recipient's phone is the city field; notes and the card have their own block
			// (admin_texts): the order box can only show them as one-line inputs.
			if ( in_array( $key, array( 'city', 'notes', 'card' ), true ) ) {
				continue;
			}
			$field = array(
				'label' => $label,
				'show'  => true,
			);
			if ( 'elevator' === $key ) {
				$field += array(
					'type'    => 'select',
					'options' => array( '' => '—' ) + self::elevator(),
				);
			}
			if ( $order instanceof WC_Order ) {
				// Orders placed with the plugin may hold the value under its own key only.
				$field['value'] = self::admin_value( $order, 'billing_' . $key );
			}
			$extra[ $key ] = $field;
		}
		// After the address, before email and phone.
		$at = array_search( 'email', array_keys( $fields ), true );
		$at = false === $at ? count( $fields ) : (int) $at;
		return array_slice( $fields, 0, $at, true ) + $extra + array_slice( $fields, $at, null, true );
	}

	/**
	 * The order screen: notes and the card after the billing address, as text in the view and
	 * as text areas in the edit view (WooCommerce's "Edit" pencil shows .edit_address there).
	 *
	 * @param mixed $order Order.
	 */
	public static function admin_texts( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$labels = self::extras();
		$view   = '';
		$edit   = '';
		foreach ( array( 'notes', 'card' ) as $key ) {
			$value = self::value( $order, $key );
			$id    = '_billing_' . $key;
			if ( '' !== trim( $value ) ) {
				$view .= '<p><strong>' . esc_html( $labels[ $key ] ) . ':</strong><br>' . nl2br( esc_html( $value ) ) . '</p>';
			}
			$edit .= '<p class="form-field form-field-wide"><label for="' . esc_attr( $id ) . '">' . esc_html( $labels[ $key ] ) . '</label>'
				. '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" rows="3">' . esc_textarea( $value ) . '</textarea></p>';
		}
		echo '<div class="address shevach-order-texts">' . $view . '</div><div class="edit_address shevach-order-texts">' . $edit . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Save notes and the card from the order screen, keeping their line breaks. WooCommerce
	 * checks its order nonce and the user's rights before this action runs.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function admin_save_texts( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! current_user_can( 'edit_shop_order', $order->get_id() ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's order capability.
			return;
		}
		$changed = false;
		foreach ( array( 'notes', 'card' ) as $key ) {
			$field = '_billing_' . $key;
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by WooCommerce before woocommerce_process_shop_order_meta.
			if ( isset( $_POST[ $field ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- as above.
				$order->update_meta_data( $field, sanitize_textarea_field( wp_unslash( $_POST[ $field ] ) ) );
				$changed = true;
			}
		}
		if ( $changed ) {
			$order->save();
		}
	}

	/**
	 * The order screen's shipping box: the address part of the extra fields, editable there.
	 *
	 * @param array $fields Shipping fields of the order screen.
	 * @param mixed $order  Order.
	 */
	public static function admin_shipping_fields( $fields, $order = null ): array {
		$fields = (array) $fields;
		unset( $fields['company'], $fields['address_2'], $fields['postcode'], $fields['city'] );
		if ( isset( $fields['address_1'] ) ) {
			$fields['address_1']['label'] = __( 'Street', 'shevach-core' );
		}
		$labels = self::extras();
		foreach ( self::ADDRESS_EXTRAS as $key ) {
			$field = array(
				'label' => $labels[ $key ],
				'show'  => true,
			);
			if ( 'elevator' === $key ) {
				$field += array(
					'type'    => 'select',
					'options' => array( '' => '—' ) + self::elevator(),
				);
			}
			if ( $order instanceof WC_Order ) {
				// An order with the detail only on the billing side (as value() shows it) opens with
				// that value: WooCommerce saves every shipping input, so an empty one would erase it.
				$name           = self::has( $order, 'shipping_' . $key ) || ! self::has( $order, 'billing_' . $key ) ? 'shipping_' . $key : 'billing_' . $key;
				$field['value'] = self::admin_value( $order, $name );
			}
			$fields[ $key ] = $field;
		}
		return $fields;
	}

	/**
	 * The emails: the extra fields after the order table.
	 *
	 * @param array $fields        Fields: key => [ label, value ].
	 * @param bool  $sent_to_admin Sent to the store.
	 * @param mixed $order         Order.
	 */
	public static function email_fields( $fields, $sent_to_admin = false, $order = null ): array {
		$fields = (array) $fields;
		if ( ! $order instanceof WC_Order ) {
			return $fields;
		}
		foreach ( self::filled( $order ) as $label => $value ) {
			$fields[ 'shevach_' . md5( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		return $fields;
	}

	/**
	 * The order page ("Thank you" and My account): the extra fields after the addresses.
	 *
	 * @param mixed $order Order.
	 */
	public static function order_details( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$filled = self::filled( $order );
		if ( ! $filled ) {
			return;
		}
		echo '<section class="woocommerce-customer-details shevach-order-fields"><h2 class="woocommerce-column__title">' . esc_html__( 'Delivery details', 'shevach-core' ) . '</h2><dl>';
		foreach ( $filled as $label => $value ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . nl2br( esc_html( $value ) ) . '</dd>';
		}
		echo '</dl></section>';
	}
}
