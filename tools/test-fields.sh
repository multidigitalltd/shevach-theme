#!/usr/bin/env bash
# Checkout fields in the theme (core/includes/store/class-fields.php, replaces Checkout Field
# Editor for WooCommerce): the fields and their order, labels in both languages, WooCommerce's
# country script getting the same labels, required fields checked on a real order, the values
# saved under the plugin's names and shown on the order screen, in the emails and on the order
# page, past orders read from the plugin's own keys, and everything standing aside while the
# plugin is active. Orders go through WooCommerce's real checkout request on the LOCAL site.
# The database is exported first and restored at the end.
# Usage: tools/test-fields.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
MU="$WP_PATH/wp-content/mu-plugins/zz-test-cfe.php"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { rm -f "$MU"; $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ev() { $WP eval "$1" 2>/dev/null; }
F='\Shevach\Core\Store\Fields'
ev '$s = (array) get_option( "shevach_core_settings" ); $s["min_order"] = 0; $s["he_public"] = true; update_option( "shevach_core_settings", $s );' >/dev/null

PRODUCT=$(ev 'echo get_page_by_path( "jacquet-burger-buns", OBJECT, "product" )->ID;')
DELIVERY=$(ev 'foreach ( WC_Shipping_Zones::get_zones() as $z ) { foreach ( $z["shipping_methods"] as $m ) { if ( "flat_rate" === $m->id && "yes" === $m->enabled ) { echo "flat_rate:" . $m->instance_id; break 2; } } }')
PICKUP=$(ev 'foreach ( WC_Shipping_Zones::get_zones() as $z ) { foreach ( $z["shipping_methods"] as $m ) { if ( "local_pickup" === $m->id && "yes" === $m->enabled ) { echo "local_pickup:" . $m->instance_id; break 2; } } }')
CHECKOUT=$(ev 'echo wc_get_checkout_url();')

# --- The fields -----------------------------------------------------------------------------
FIELDS='$f = WC()->checkout()->get_checkout_fields( "billing" ); uasort( $f, fn( $a, $b ) => ( $a["priority"] ?? 0 ) <=> ( $b["priority"] ?? 0 ) );'
check "the fields, in order" "$(ev "$FIELDS echo implode( ',', array_map( fn( \$k ) => substr( \$k, 8 ), array_keys( \$f ) ) );")" \
  "first_name,last_name,phone,whatsapp,email,country,state,address_1,street_number,apt,floor,entrance,elevator,city,notes,card"
check "required: all but WhatsApp, notes, card" "$(ev "$FIELDS echo implode( ',', array_map( fn( \$k ) => substr( \$k, 8 ), array_keys( array_filter( \$f, fn( \$x ) => empty( \$x['required'] ) ) ) ) );")" "whatsapp,notes,card"
check "no address line 2, postcode or company" "$(ev "$FIELDS echo (int) isset( \$f['billing_address_2'] ), (int) isset( \$f['billing_postcode'] ), (int) isset( \$f['billing_company'] );")" "000"
check "country fixed to Israel, hidden"       "$(ev "$FIELDS echo in_array( 'shevach-fixed-country', \$f['billing_country']['class'], true ) ? 'hidden' : 'shown', '|', WC()->checkout()->get_value( 'billing_country' );")" "hidden|IL"
check "elevator: yes / no"                     "$(ev "$FIELDS echo \$f['billing_elevator']['type'], ':', implode( ',', array_keys( \$f['billing_elevator']['options'] ) );")" "radio:yes,no"
check "phone fields checked as phones"         "$(ev "$FIELDS foreach ( array( 'phone', 'whatsapp', 'city' ) as \$k ) { echo in_array( 'phone', \$f[ 'billing_' . \$k ]['validate'] ?? array(), true ) ? 1 : 0; }")" "111"
check "English labels"                          "$(ev "$FIELDS echo \$f['billing_address_1']['label'], '|', \$f['billing_street_number']['label'], '|', \$f['billing_city']['label'];")" "Street|Building number|Recipient’s phone number"
check "Hebrew labels"                           "$(ev "echo \Shevach\Core\I18n\Language::run_in( 'he', function () { $FIELDS return \$f['billing_address_1']['label'] . '|' . \$f['billing_apt']['label'] . '|' . \$f['billing_city']['label'] . '|' . \$f['billing_card']['label']; } );")" "רחוב|דירה|הטלפון של מקבל המשלוח|כרטיס ברכה / מכתב אישי"
# WooCommerce's country script re-labels, re-orders and re-requires these from its locale data.
check "country script: city is the recipient's phone" "$(ev '$l = WC()->countries->get_country_locale(); echo $l["default"]["city"]["label"], "|", (int) $l["default"]["city"]["required"], "|", $l["default"]["city"]["priority"];')" "Recipient’s phone number|1|140"
check "country script: phone required, near the top"  "$(ev '$l = WC()->countries->get_country_locale()["default"]["phone"]; echo (int) $l["required"], "|", $l["priority"];')" "1|30"
check "country script: street"                        "$(ev '$l = WC()->countries->get_country_locale()["default"]["address_1"]; echo $l["label"], "|", (int) $l["required"], "|", $l["priority"];')" "Street|1|80"
check "My account address form has the fields"       "$(ev 'echo implode( ",", array_keys( WC()->countries->get_address_fields( "IL", "billing_" ) ) );' | tr ',' '\n' | grep -c 'billing_\(street_number\|apt\|floor\|entrance\|elevator\)')" "5"
check "cart shipping calculator: no city"            "$(ev 'echo (int) apply_filters( "woocommerce_shipping_calculator_enable_city", true );')" "0"

# --- Orders (WooCommerce's own checkout request) -----------------------------------------------
J="$TMP/jar"
cart() { rm -f "$J"; curl -s -c "$J" -b "$J" -o /dev/null "$BASE/?add-to-cart=$PRODUCT&quantity=10"; }
nonce() { curl -s -c "$J" -b "$J" "$CHECKOUT" | grep -o 'name="woocommerce-process-checkout-nonce" value="[^"]*"' | sed 's/.*value="//;s/"//'; }
# Delivery date and time (Store\Slots): the first date on offer and its first slot.
SLOT_DATE=$(ev 'echo \Shevach\Core\Store\Slots::dates()[0] ?? "";')
SLOT_TIME=$(ev "echo \Shevach\Core\Store\Slots::slots_for( '$SLOT_DATE' )[0] ?? '';")
order() {
  local n; n=$(nonce)
  curl -s -c "$J" -b "$J" "$BASE/?wc-ajax=checkout" \
    --data-urlencode "woocommerce-process-checkout-nonce=$n" \
    --data-urlencode "billing_first_name=Test" --data-urlencode "billing_last_name=Customer" \
    --data-urlencode "billing_phone=0501234567" --data-urlencode "billing_email=fields@example.com" \
    --data-urlencode "billing_country=IL" --data-urlencode "payment_method=cod" \
    --data-urlencode "shevach_slot_date=$SLOT_DATE" --data-urlencode "shevach_slot_time=$SLOT_TIME" "$@"
}
result() { php -r '$r = json_decode( stream_get_contents( STDIN ), true ); echo ( $r["result"] ?? "?" ), "|", trim( preg_replace( "/\s+/", " ", html_entity_decode( strip_tags( $r["messages"] ?? "" ), ENT_QUOTES, "UTF-8" ) ) );'; }
last_order() { ev 'echo wc_get_orders( array( "limit" => 1, "orderby" => "id", "order" => "DESC", "return" => "ids" ) )[0];'; }
ADDR=(--data-urlencode "shipping_method[0]=$DELIVERY" --data-urlencode "shevach_delivery_mode=delivery" --data-urlencode "billing_state=IL_CUSTOM23"
  --data-urlencode "billing_address_1=Ma'avor HaMitla" --data-urlencode "billing_street_number=5" --data-urlencode "billing_floor=2"
  --data-urlencode "billing_entrance=A" --data-urlencode "billing_elevator=no" --data-urlencode "billing_whatsapp=0521112222"
  --data-urlencode "billing_notes=Ring twice" --data-urlencode "billing_card=Mazal tov!")

cart
r=$(order "${ADDR[@]}" --data-urlencode "billing_city=0527654321" | result)
check "no apartment: refused, the field named"      "$(echo "$r" | grep -c '^failure|.*Apartment')" "1"
r=$(order "${ADDR[@]}" --data-urlencode "billing_apt=3" --data-urlencode "billing_city=Jerusalem" | result)
check "recipient's phone not a phone: refused"      "$(echo "$r" | grep -c '^failure|.*Recipient’s phone number')" "1"
r=$(order "${ADDR[@]}" --data-urlencode "billing_apt=3" --data-urlencode "billing_city=0527654321" --data-urlencode "billing_country=US" | result)
check "full delivery order: placed"                 "${r%%|*}" "success"
ID=$(last_order)
check "saved under the plugin's names (_billing_*)" "$(ev "\$o = wc_get_order( $ID ); foreach ( array( 'street_number', 'apt', 'floor', 'entrance', 'elevator', 'whatsapp', 'notes', 'card' ) as \$k ) { echo \$o->get_meta( '_billing_' . \$k ), ','; } echo \$o->get_billing_city();")" "5,3,2,A,no,0521112222,Ring twice,Mazal tov!,0527654321"
check "country forced to Israel"                    "$(ev "echo wc_get_order( $ID )->get_billing_country();")" "IL"
check "no address line 2 / postcode on the order"   "$(ev "\$o = wc_get_order( $ID ); echo \$o->get_billing_address_2(), \$o->get_billing_postcode();")" ""
CUST=$(ev "echo wc_get_order( $ID )->get_customer_id();")
check "the next order starts without notes or card" "$(ev "echo (string) WC()->checkout()->get_value( 'billing_notes' ), (string) WC()->checkout()->get_value( 'billing_card' );")" ""

cart
r=$(order --data-urlencode "shipping_method[0]=$PICKUP" --data-urlencode "shevach_delivery_mode=pickup" --data-urlencode "billing_notes=Pickup at 5" | result)
check "pickup order without any address: placed"    "${r%%|*}" "success"
PID=$(last_order)
check "pickup order: notes kept, no address"        "$(ev "\$o = wc_get_order( $PID ); echo \$o->get_meta( '_billing_notes' ), '|', \$o->get_billing_address_1(), \$o->get_meta( '_billing_apt' ), \$o->get_billing_city();")" "Pickup at 5|"

# Another delivery address ("Ship to a different address?"): its own building, apartment...
cart
r=$(order "${ADDR[@]}" --data-urlencode "billing_apt=3" --data-urlencode "billing_city=0527654321" --data-urlencode "ship_to_different_address=1" \
  --data-urlencode "shipping_first_name=Other" --data-urlencode "shipping_last_name=Person" --data-urlencode "shipping_country=IL" \
  --data-urlencode "shipping_state=IL_CUSTOM23" --data-urlencode "shipping_address_1=Panim Meirot" --data-urlencode "shipping_street_number=9" \
  --data-urlencode "shipping_apt=11" --data-urlencode "shipping_floor=4" --data-urlencode "shipping_entrance=B" --data-urlencode "shipping_elevator=yes" | result)
check "order to another address (no 2nd phone): placed"            "${r%%|*}" "success"
SID=$(last_order)
check "another address: its own details shown"      "$(ev "echo implode( '|', array_map( fn( \$x ) => \$x['label'] . '=' . \$x['value'], array_diff_key( apply_filters( 'woocommerce_email_order_meta_fields', array(), true, wc_get_order( $SID ) ), array( 'shevach_slot' => 1 ) ) ) );" | cut -d'|' -f2-6)" "Building number=9|Apartment=11|Floor=4|Entrance=B|Elevator=Yes"
check "another address: order screen shipping box"  "$(ev "include_once WC()->plugin_path() . '/includes/admin/meta-boxes/class-wc-meta-box-order-data.php'; \$m = new ReflectionMethod( 'WC_Meta_Box_Order_Data', 'get_shipping_fields' ); \$m->setAccessible( true ); \$f = \$m->invoke( null, wc_get_order( $SID ), 'view' ); echo implode( ',', array_intersect( array_keys( \$f ), array( 'street_number', 'apt', 'floor', 'entrance', 'elevator', 'city', 'postcode' ) ) );")" "street_number,apt,floor,entrance,elevator"

# --- Where the values show ------------------------------------------------------------------------
# WooCommerce's own list for the order screen (a protected method), with the filter applied.
ADMIN="include_once WC()->plugin_path() . '/includes/admin/meta-boxes/class-wc-meta-box-order-data.php'; \$m = new ReflectionMethod( 'WC_Meta_Box_Order_Data', 'get_billing_fields' ); \$m->setAccessible( true ); \$f = \$m->invoke( null, wc_get_order( $ID ), 'view' );"
check "order screen: the extra fields, before email" "$(ev "$ADMIN echo implode( ',', array_keys( \$f ) );")" \
  "first_name,last_name,address_1,city,country,state,whatsapp,street_number,apt,floor,entrance,elevator,email,phone"
check "order screen: labels"                         "$(ev "$ADMIN echo \$f['city']['label'], '|', \$f['elevator']['type'];")" "Recipient’s phone number|select"
# Notes and the card: their own block with real text areas, line breaks kept on save.
check "order screen: notes and card as text areas"  "$(ev "do_action( 'woocommerce_admin_order_data_after_billing_address', wc_get_order( $ID ) );" | grep -o '<textarea id="_billing_\(notes\|card\)"' | wc -l)" "2"
check "order screen: saving keeps line breaks"       "$(ev "wp_set_current_user( 1 ); \$_POST['_billing_card'] = \"Line one\nLine two\"; do_action( 'woocommerce_process_shop_order_meta', $ID, get_post( $ID ) ); echo str_replace( \"\n\", '/', wc_get_order( $ID )->get_meta( '_billing_card' ) );")" "Line one/Line two"
SUB=$(ev '$u = get_user_by( "login", "fields-sub" ); echo $u ? $u->ID : wp_insert_user( array( "user_login" => "fields-sub", "user_pass" => wp_generate_password(), "role" => "subscriber" ) );')
check "order screen: no rights, no change"           "$(ev "wp_set_current_user( $SUB ); \$_POST['_billing_card'] = 'X'; do_action( 'woocommerce_process_shop_order_meta', $ID, get_post( $ID ) ); echo str_replace( \"\n\", '/', wc_get_order( $ID )->get_meta( '_billing_card' ) );")" "Line one/Line two"
ev "\$o = wc_get_order( $ID ); \$o->update_meta_data( '_billing_card', 'Mazal tov!' ); \$o->save();" >/dev/null
EMAIL="echo implode( '|', array_map( fn( \$x ) => \$x['label'] . '=' . \$x['value'], array_diff_key( apply_filters( 'woocommerce_email_order_meta_fields', array(), true, wc_get_order( $ID ) ), array( 'shevach_slot' => 1 ) ) ) );"
check "emails: the extra fields"                     "$(ev "$EMAIL")" "WhatsApp number=0521112222|Building number=5|Apartment=3|Floor=2|Entrance=A|Elevator=No|Recipient’s phone number=0527654321|Notes=Ring twice|Card / personal letter=Mazal tov!"
check "emails in Hebrew: Hebrew labels and answer"  "$(ev "\Shevach\Core\I18n\Language::run_in( 'he', function () { $EMAIL } );" | cut -d'|' -f6)" "מעלית=לא"
check "order page: delivery details"                 "$(ev "do_action( 'woocommerce_order_details_after_customer_details', wc_get_order( $ID ) );" | grep -o '<dt>Floor</dt><dd>2</dd>')" "<dt>Floor</dt><dd>2</dd>"

# A past order placed with the plugin: its values under the plugin's own keys only.
OLD=$(ev '$o = wc_create_order(); $o->set_billing_first_name( "Old" ); $o->set_billing_city( "0541234567" ); $o->update_meta_data( "billing_apt", "7" ); $o->update_meta_data( "billing_elevator", "Yes" ); $o->save(); echo $o->get_id();')
check "past order: plugin's keys read"               "$(ev "echo implode( '|', array_map( fn( \$x ) => \$x['label'] . '=' . \$x['value'], array_diff_key( apply_filters( 'woocommerce_email_order_meta_fields', array(), true, wc_get_order( $OLD ) ), array( 'shevach_slot' => 1 ) ) ) );")" "Apartment=7|Elevator=Yes|Recipient’s phone number=0541234567"
check "past order: order screen shows them"          "$(ev "include_once WC()->plugin_path() . '/includes/admin/meta-boxes/class-wc-meta-box-order-data.php'; \$f = apply_filters( 'woocommerce_admin_billing_fields', array( 'first_name' => array( 'label' => 'First name' ), 'email' => array( 'label' => 'Email' ) ), wc_get_order( $OLD ), 'view' ); echo \$f['apt']['value'];")" "7"
BOX="include_once WC()->plugin_path() . '/includes/admin/meta-boxes/class-wc-meta-box-order-data.php'; \$f = apply_filters( 'woocommerce_admin_shipping_fields', array(), wc_get_order( $OLD ), 'edit' );"
check "past order: shipping box opens with the billing apartment" "$(ev "$BOX echo \$f['apt']['value'], '|', \$f['elevator']['value'];")" "7|yes"
# Cleared on the order screen: stays cleared, the plugin's old value does not come back.
ev "\$o = wc_get_order( $OLD ); \$o->update_meta_data( 'billing_card', 'Old card' ); \$o->save();" >/dev/null
check "past order: plugin's card shown"               "$(ev "echo \Shevach\Core\Store\Fields::value( wc_get_order( $OLD ), 'card' );")" "Old card"
ev "wp_set_current_user( 1 ); \$_POST['_billing_card'] = ''; do_action( 'woocommerce_process_shop_order_meta', $OLD, get_post( $OLD ) );" >/dev/null
ev "\$o = wc_get_order( $OLD ); \$o->update_meta_data( '_billing_apt', '' ); \$o->save();" >/dev/null
check "past order: card and apartment cleared stay cleared" "$(ev "\$o = wc_get_order( $OLD ); echo '[' . \Shevach\Core\Store\Fields::value( \$o, 'card' ) . '|' . \Shevach\Core\Store\Fields::value( \$o, 'apt' ) . ']';")" "[|]"
check "past order: plugin's Yes selected on the order screen" "$(ev "include_once WC()->plugin_path() . '/includes/admin/meta-boxes/class-wc-meta-box-order-data.php'; \$f = apply_filters( 'woocommerce_admin_billing_fields', array( 'email' => array( 'label' => 'Email' ) ), wc_get_order( $OLD ), 'edit' ); echo \$f['elevator']['value'];")" "yes"
# Another address whose apartment was cleared: it stays empty, the billing apartment is not shown for it.
ev "\$o = wc_get_order( $OLD ); \$o->update_meta_data( '_billing_apt', '3' ); \$o->update_meta_data( '_shipping_apt', '' ); \$o->update_meta_data( '_shipping_elevator', 'No' ); \$o->save();" >/dev/null
check "cleared shipping apartment stays empty"      "$(ev "echo '[' . \Shevach\Core\Store\Fields::value( wc_get_order( $OLD ), 'apt' ) . ']';")" "[]"
check "shipping box: a cleared apartment opens empty" "$(ev "include_once WC()->plugin_path() . '/includes/admin/meta-boxes/class-wc-meta-box-order-data.php'; \$f = apply_filters( 'woocommerce_admin_shipping_fields', array(), wc_get_order( $OLD ), 'edit' ); echo '[', \$f['apt']['value'], ']';")" "[]"
check "shipping box: elevator as the select's key"  "$(ev "include_once WC()->plugin_path() . '/includes/admin/meta-boxes/class-wc-meta-box-order-data.php'; \$f = apply_filters( 'woocommerce_admin_shipping_fields', array(), wc_get_order( $OLD ), 'edit' ); echo \$f['elevator']['value'];")" "no"

# (The delivery time, Store\Slots, has its own test: test-slots.sh.)
# --- While the plugin is active, the theme stands aside --------------------------------------------
mkdir -p "$(dirname "$MU")"
printf '<?php\ndefine( "THWCFD_VERSION", "test" );\n' >"$MU"
check "plugin active: WooCommerce's fields untouched" "$(ev 'echo implode( ",", array_keys( WC()->checkout()->get_checkout_fields( "billing" ) ) );' | tr ',' '\n' | grep -c 'billing_\(postcode\|address_2\)')" "2"
check "plugin active: no extra fields"               "$(ev 'echo (int) isset( WC()->checkout()->get_checkout_fields( "billing" )["billing_apt"] );')" "0"
check "plugin active: emails add nothing"            "$(ev "echo count( array_diff_key( apply_filters( 'woocommerce_email_order_meta_fields', array(), true, wc_get_order( $ID ) ), array( 'shevach_slot' => 1 ) ) );")" "0"
rm -f "$MU"

echo "fields: $pass passed, $fail failed"
[[ $fail -eq 0 ]]
