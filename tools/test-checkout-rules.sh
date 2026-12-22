#!/usr/bin/env bash
# Checkout rules from the live site's Code Snippets, now in the theme (core/includes/store/
# class-checkout.php, and the store emails in i18n/class-emails.php):
# neighborhoods as Israel's states, the minimum order, store pickup without an address, and
# each rule standing down while its snippet is still active. Orders go through WooCommerce's
# real checkout request on the LOCAL site. The database is exported first and restored at the end.
# Usage: tools/test-checkout-rules.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
MU="$WP_PATH/wp-content/mu-plugins/zz-test-snippets.php"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { rm -f "$MU"; $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ev() { $WP eval "$1" 2>/dev/null; }
setting() { $WP option patch update shevach_core_settings "$1" "$2" >/dev/null 2>&1 || $WP option patch insert shevach_core_settings "$1" "$2" >/dev/null; }

PRODUCT=$(ev 'echo get_page_by_path( "jacquet-burger-buns", OBJECT, "product" )->ID;')
PICKUP=$(ev 'foreach ( WC_Shipping_Zones::get_zones() as $z ) { foreach ( $z["shipping_methods"] as $m ) { if ( "local_pickup" === $m->id && "yes" === $m->enabled ) { echo "local_pickup:" . $m->instance_id; break 2; } } }')
DELIVERY=$(ev 'foreach ( WC_Shipping_Zones::get_zones() as $z ) { foreach ( $z["shipping_methods"] as $m ) { if ( "flat_rate" === $m->id && "yes" === $m->enabled ) { echo "flat_rate:" . $m->instance_id; break 2; } } }')
CHECKOUT=$(ev 'echo wc_get_checkout_url();')
CART=$(ev 'echo wc_get_cart_url();')
setting he_public true

# --- Neighborhoods ----------------------------------------------------------------------
check "47 neighborhoods as Israel's states"       "$(ev 'echo count( WC()->countries->get_states( "IL" ) );')" "47"
check "same codes as the snippet"                 "$(ev '$s = WC()->countries->get_states( "IL" ); echo $s["IL_CUSTOM24"], "|", $s["IL_CUSTOM44"];')" "Ma'alot Dafna|Givat HaMatos"
check "Hebrew names on the Hebrew site"           "$(ev 'echo \Shevach\Core\I18n\Language::run_in( "he", fn() => WC()->countries->get_states( "IL" )["IL_CUSTOM23"] );')" "רמת אשכול"
check "neighborhood required and shown"           "$(ev '$l = WC()->countries->get_country_locale()["IL"]["state"]; echo (int) $l["required"], (int) $l["hidden"], "|", $l["label"];')" "10|Neighborhood"
check "Hebrew label: שכונה"                       "$(ev 'echo \Shevach\Core\I18n\Language::run_in( "he", fn() => WC()->countries->get_country_locale()["IL"]["state"]["label"] );')" "שכונה"
check "postcode optional (no fake 0000000)"       "$(ev 'echo (int) WC()->countries->get_country_locale()["IL"]["postcode"]["required"];')" "0"
check "an edited list is used"                    "$(ev '$s = (array) get_option( "shevach_core_settings" ); $s["neighborhoods"] = "IL_CUSTOM23 | Ramat Eshkol | רמת אשכול\nIL_CUSTOM99 | Test Hill | גבעת בדיקה"; update_option( "shevach_core_settings", $s ); echo implode( ",", array_keys( WC()->countries->get_states( "IL" ) ) );')" "IL_CUSTOM23,IL_CUSTOM99"
ev '$s = (array) get_option( "shevach_core_settings" ); unset( $s["neighborhoods"] ); update_option( "shevach_core_settings", $s );' >/dev/null
check "saving without the new keys keeps them"    "$(ev '$s = (array) get_option( "shevach_core_settings" ); $s["min_order"] = 99; update_option( "shevach_core_settings", $s ); $old = $s; unset( $old["min_order"], $old["neighborhoods"], $old["store_email"] ); $new = \Shevach\Core\Settings::sanitize( $old ); echo $new["min_order"], "|", count( explode( "\n", $new["neighborhoods"] ) ), "|", $new["store_email"];')" "99|47|he"
check "the settings form can turn the minimum off" "$(ev '$s = \Shevach\Core\Settings::sanitize( array( "min_order" => "0" ) ); echo $s["min_order"];')" "0"
setting min_order 150

# --- A visitor's cart and checkout (WooCommerce's own checkout request) -----------------
J="$TMP/jar"
cart_with() { rm -f "$J"; curl -s -c "$J" -b "$J" -o /dev/null "$BASE/?add-to-cart=$PRODUCT&quantity=$1"; }
# Delivery date and time (Store\Slots): the first date on offer and its first slot.
SLOT_DATE=$(ev 'echo \Shevach\Core\Store\Slots::dates()[0] ?? "";')
SLOT_TIME=$(ev "echo \Shevach\Core\Store\Slots::slots_for( '$SLOT_DATE' )[0] ?? '';")
nonce() { curl -s -c "$J" -b "$J" "$1" | grep -o 'name="woocommerce-process-checkout-nonce" value="[^"]*"' | sed 's/.*value="//;s/"//'; }
# order <checkout url> <extra fields...>: the result of the checkout request (success|failure) and its messages.
order() {
  local url="$1"; shift
  local n; n=$(nonce "$url")
  curl -s -c "$J" -b "$J" "$BASE/?wc-ajax=checkout" \
    --data-urlencode "woocommerce-process-checkout-nonce=$n" \
    --data-urlencode "billing_first_name=Test" --data-urlencode "billing_last_name=Customer" \
    --data-urlencode "billing_phone=0501234567" --data-urlencode "billing_email=rules@example.com" \
    --data-urlencode "billing_country=IL" --data-urlencode "payment_method=cod" \
    --data-urlencode "shevach_slot_date=$SLOT_DATE" --data-urlencode "shevach_slot_time=$SLOT_TIME" "$@"
}
result() { php -r '$r = json_decode( stream_get_contents( STDIN ), true ); echo ( $r["result"] ?? "?" ), "|", trim( preg_replace( "/\s+/", " ", wp_strip( $r["messages"] ?? "" ) ) ); function wp_strip( $s ) { return html_entity_decode( strip_tags( $s ), ENT_QUOTES, "UTF-8" ); }'; }
last_order() { ev 'echo wc_get_orders( array( "limit" => 1, "orderby" => "id", "order" => "DESC", "return" => "ids" ) )[0];'; }

# Minimum order.
cart_with 2
cart=$(curl -s -c "$J" -b "$J" "$CART")
check "cart under the minimum: the message"       "$(echo "$cart" | grep -c 'The minimum order is')" "1"
check "message has the amounts"                   "$(echo "$cart" | grep -o 'The minimum order is[^<]*' | grep -c '150.*40.*110')" "1"
he_cart=$(curl -s -c "$J" -b "$J" "$($WP eval 'echo \Shevach\Core\I18n\Language::run_in( "he", fn() => wc_get_cart_url() );')")
check "Hebrew cart: the Hebrew message"           "$(echo "$he_cart" | grep -c 'מינימום הזמנה באתר הוא')" "1"
setting min_order 0
check "minimum 0: no message"                     "$(curl -s -c "$J" -b "$J" "$CART" | grep -c 'The minimum order is')" "0"
setting min_order 150
cart_with 8
check "cart at 160: no message"                   "$(curl -s -c "$J" -b "$J" "$CART" | grep -c 'The minimum order is')" "0"
# The checkout form is open (160); then the minimum goes up: the order request itself is refused.
n=$(nonce "$CHECKOUT")
setting min_order 200
r=$(curl -s -c "$J" -b "$J" "$BASE/?wc-ajax=checkout" --data-urlencode "woocommerce-process-checkout-nonce=$n" \
  --data-urlencode "billing_first_name=Test" --data-urlencode "billing_last_name=Customer" --data-urlencode "billing_phone=0501234567" \
  --data-urlencode "billing_email=rules@example.com" --data-urlencode "billing_country=IL" --data-urlencode "payment_method=cod" \
  --data-urlencode "shipping_method[0]=$PICKUP" --data-urlencode "shevach_delivery_mode=pickup" | result)
check "order under the minimum refused by the server" "$(echo "$r" | grep -c '^failure|.*minimum order is 200')" "1"
setting min_order 150

# Store pickup.
page=$(curl -s -c "$J" -b "$J" "$CHECKOUT")
check "checkout: the choice's settings for the script" "$(echo "$page" | grep -c 'window.shevachPickup=')" "1"
check "checkout: rates shown before the address"  "$(echo "$page" | grep -c "value=\"$PICKUP\"")" "1"
r=$(order "$CHECKOUT" --data-urlencode "shipping_method[0]=$PICKUP" --data-urlencode "shevach_delivery_mode=pickup" | result)
check "pickup order without an address: placed"   "${r%%|*}" "success"
id=$(last_order)
check "pickup order: local pickup"                "$(ev "echo wc_get_order( $id )->get_shipping_methods() ? current( wc_get_order( $id )->get_shipping_methods() )->get_method_id() : '';")" "local_pickup"
check "pickup order: no address saved"            "$(ev "\$o = wc_get_order( $id ); echo \$o->get_billing_address_1(), \$o->get_billing_state(), \$o->get_shipping_address_1();")" ""
cart_with 8
r=$(order "$CHECKOUT" --data-urlencode "shipping_method[0]=$DELIVERY" --data-urlencode "shevach_delivery_mode=pickup" | result)
check "\"pickup\" with a delivery rate: refused"  "$(echo "$r" | grep -c '^failure|.*choose an available delivery method')" "1"
r=$(order "$CHECKOUT" --data-urlencode "shipping_method[0]=$PICKUP" --data-urlencode "shevach_delivery_mode=delivery" | result)
check "\"delivery\" with the pickup rate: refused" "$(echo "$r" | grep -c '^failure|.*choose an available delivery method')" "1"
r=$(order "$CHECKOUT" --data-urlencode "shipping_method[0]=$DELIVERY" --data-urlencode "shevach_delivery_mode=delivery" | result)
check "delivery without an address: refused"      "$(echo "$r" | grep -c '^failure|.*Neighborhood')" "1"
r=$(order "$CHECKOUT" --data-urlencode "shipping_method[0]=$DELIVERY" --data-urlencode "shevach_delivery_mode=delivery" \
  --data-urlencode "billing_state=IL_CUSTOM23" --data-urlencode "billing_address_1=Test" --data-urlencode "billing_street_number=1" \
  --data-urlencode "billing_apt=3" --data-urlencode "billing_floor=2" --data-urlencode "billing_entrance=A" --data-urlencode "billing_elevator=yes" --data-urlencode "billing_city=0527654321" | result)
check "delivery with a neighborhood, no postcode: placed" "${r%%|*}" "success"
id=$(last_order)
check "delivery order: the neighborhood's code"   "$(ev "echo wc_get_order( $id )->get_billing_state();")" "IL_CUSTOM23"
check "delivery order: no fake postcode"          "$(ev "echo wc_get_order( $id )->get_billing_postcode();")" ""

# --- The live site's snippets still active: the theme waits -----------------------------
cat > "$MU" <<'PHP'
<?php
// Stand-ins for the live site's Code Snippets 15, 128 and 129 (names only).
function kt_jerusalem_neighborhoods() { return array(); }
function site_minimum_order_amount() {}
final class MD_Shevach_Pickup_V1 {}
PHP
check "snippet 15 on: no neighborhoods from the theme" "$(ev 'echo count( (array) WC()->countries->get_states( "IL" ) );')" "0"
check "snippet 15 on: Israel's form left as it was"    "$(ev 'echo (int) ( WC()->countries->get_country_locale()["IL"]["state"]["required"] ?? 0 );')" "0"
cart_with 2
check "snippet 129 on: no second minimum message"      "$(curl -s -c "$J" -b "$J" "$CART" | grep -c 'The minimum order is')" "0"
check "snippet 128 on: no second pickup choice"        "$(curl -s -c "$J" -b "$J" "$CHECKOUT" | grep -c 'window.shevachPickup=')" "0"
check "settings screen: says which snippets still run" "$(ev 'wp_set_current_user( 1 ); ob_start(); \Shevach\Core\Settings::render_page(); echo substr_count( ob_get_clean(), "still does this" );')" "3"
rm -f "$MU"

# --- The order button and the Amex notice ---------------------------------------------------
check "order button: Continue to payment"           "$(ev 'echo apply_filters( "woocommerce_order_button_text", "Place order" );')" "Continue to payment"
check "a gateway's own button text: the same"        "$(ev '$g = new WC_Gateway_COD(); $g->order_button_text = "Proceed to PayPlus"; $r = apply_filters( "woocommerce_available_payment_gateways", array( "cod" => $g ) ); echo $r["cod"]->order_button_text;')" "Continue to payment"
export PP='<div class="payplus-option-description-area"><p class="form-row payment-method-description">Pay securely by Debit or Credit Card through PayPlus. Unfortunately, right now we can&#039;t accept American Express (Amex).</p></div>'
check "PayPlus box: only the Amex sentence in red"   "$(ev 'echo shevach_theme_payment_box_notice( getenv( "PP" ) );')" '<div class="payplus-option-description-area"><p class="form-row payment-method-description">Pay securely by Debit or Credit Card through PayPlus. <span class="payment-notice">Unfortunately, right now we can&#039;t accept American Express (Amex).</span></p></div>'
check "Hebrew site: both sentences in Hebrew, Amex in red" "$(ev '\Shevach\Core\I18n\Language::switch_to( "he" ); echo shevach_theme_payment_box_notice( getenv( "PP" ) );')" '<div class="payplus-option-description-area"><p class="form-row payment-method-description">תשלום מאובטח בכרטיס חיוב או אשראי דרך PayPlus. <span class="payment-notice">לצערנו, כרגע איננו יכולים לקבל אמריקן אקספרס (Amex).</span></p></div>'
check "two lines (br): the Amex line in red"         "$(ev "echo shevach_theme_payment_box_notice( '<p>Pay with a card<br>We can&#039;t accept Amex.</p>' );")" '<p>Pay with a card<br><span class="payment-notice">We can&#039;t accept Amex.</span></p>'
check "no Amex: the box unchanged"                   "$(ev "echo shevach_theme_payment_box_notice( '<p>Pay on delivery &amp; more</p><script>var a = \"amex\";</script>' );")" '<p>Pay on delivery &amp; more</p><script>var a = "amex";</script>'
check "script text left alone"                       "$(ev "echo shevach_theme_payment_box_notice( '<p>No Amex.</p><script>var a = \"amex\";</script>' );")" '<p><span class="payment-notice">No Amex.</span></p><script>var a = "amex";</script>'
check "checkout template: the gateway box goes through the notice" "$(grep -c 'shevach_theme_payment_box_notice( \$shevach_box )' theme/shevach-theme/woocommerce/checkout/payment-method.php)" "1"

echo "== $pass passed, $fail failed"
[ "$fail" -eq 0 ]
