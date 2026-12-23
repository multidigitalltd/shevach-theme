#!/usr/bin/env bash
# Delivery date and time (core/includes/store/class-slots.php, in place of WooCommerce Delivery
# Slots by Iconic): the plugin's settings read as they are (tools/fixtures/iconic-settings.json
# is the live site's export), the dates on offer (no Saturday, Sunday only on extra dates, no
# closed dates, from tomorrow), Friday's own slots, the settings form, the checkout request
# refusing a missing or stale choice, the order keeping the plugin's meta keys, the order
# screen, the orders list, the emails and the order page, orders placed with the plugin, and
# standing aside while the plugin is active. Then the browser check (keyboard, axe, Friday).
# LOCAL site only: the database is exported first and restored at the end.
# Usage: tools/test-slots.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
MU="$WP_PATH/wp-content/mu-plugins/zz-test-iconic.php"
FIXTURE="$PWD/tools/fixtures/iconic-settings.json"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { rm -f "$MU"; $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ev() { $WP eval "$1" 2>/dev/null; }
S='\Shevach\Core\Store\Slots'
# Settings as an array; drop the delivery-time keys so the plugin's or the defaults apply.
forget() { ev '$s = (array) get_option( "shevach_core_settings" ); foreach ( array_keys( \Shevach\Core\Store\Slots::DEFAULTS ) as $k ) { unset( $s[ $k ] ); } update_option( "shevach_core_settings", $s );' >/dev/null; }
put() { KEY="$1" VAL="$2" $WP eval '$s = (array) get_option( "shevach_core_settings" ); $s[ getenv( "KEY" ) ] = getenv( "VAL" ); update_option( "shevach_core_settings", $s );' >/dev/null 2>&1; }
$WP option patch update shevach_core_settings he_public true >/dev/null 2>&1 || $WP option patch insert shevach_core_settings he_public true >/dev/null
$WP option patch update shevach_core_settings min_order 0 >/dev/null 2>&1 || $WP option patch insert shevach_core_settings min_order 0 >/dev/null
forget
$WP option delete jckwds_settings >/dev/null 2>&1

# --- The plugin's settings, read as they are -------------------------------------------------
FROM="$S::from_plugin( json_decode( file_get_contents( '$FIXTURE' ), true ) )"
check "plugin: open days Mon-Fri"                 "$(ev "echo $FROM['slot_days'];")" "1,2,3,4,5"
check "plugin: Sunday-Thursday slots, earliest first" "$(ev "echo str_replace( \"\n\", ',', $FROM['slots_weekday'] );")" "09:00-20:00,11:00-13:30,13:30-16:00,16:00-20:00"
check "plugin: Friday slots"                      "$(ev "echo str_replace( \"\n\", ',', $FROM['slots_friday'] );")" "09:00-15:00,11:00-13:30,13:30-15:00"
check "plugin: extra dates"                       "$(ev "echo str_replace( \"\n\", ',', $FROM['slot_open_dates'] );")" "2025-10-05,2025-10-12,2026-03-04,2025-09-28"
check "plugin: closed dates (Passover, a range)"  "$(ev "echo explode( \"\n\", $FROM['slot_closed'] )[0];")" "2026-04-01 | 2026-04-09 | פסח"
check "plugin: a closed single day"               "$(ev "echo explode( \"\n\", $FROM['slot_closed'] )[1];")" "2025-10-08"
check "no plugin option: the defaults"            "$(ev "echo \Shevach\Core\Settings::get( 'slots_friday' ) === $S::DEFAULTS['slots_friday'] ? 'defaults' : 'other';")" "defaults"
ev "update_option( 'jckwds_settings', json_decode( file_get_contents( '$FIXTURE' ), true ) );" >/dev/null
check "plugin option on the site: read first"     "$(ev "echo str_replace( \"\n\", ',', \Shevach\Core\Settings::get( 'slot_open_dates' ) );")" "2025-10-05,2025-10-12,2026-03-04,2025-09-28"
$WP option delete jckwds_settings >/dev/null

# --- The settings form ------------------------------------------------------------------------
SAN="\Shevach\Core\Settings::sanitize( array( 'slot_days' => array( '', '0', '5', '6', 'x' ), 'slots_weekday' => \"9:00 - 15:00\n16:00–20:00\nnoon\n20:00-18:00\n09:00-15:00\", 'slots_friday' => '', 'slot_open_dates' => \"2027-01-03\n31/12/2026\nnot a date\", 'slot_closed' => \"2027-04-21 | 2027-04-29 | Passover\n2027-05-02\n2027-06-10 | 2027-06-01\nbad\", 'slot_days_ahead' => '900' ) )"
check "form: days (Saturday and junk dropped)"    "$(ev "echo $SAN['slot_days'];")" "0,5"
check "form: the hidden empty value is not Sunday" "$(ev "echo \\Shevach\\Core\\Settings::sanitize( array( 'slot_days' => array( '', '1', '2', '3', '4', '5' ), 'slots_weekday' => '09:00-20:00' ) )['slot_days'];")" "1,2,3,4,5"
check "form: every day unchecked stays closed"    "$(ev "echo '[', \\Shevach\\Core\\Settings::sanitize( array( 'slot_days' => array( '' ), 'slots_weekday' => '09:00-20:00' ) )['slot_days'], ']';")" "[]"
check "form: slots cleaned, sorted, no repeats"   "$(ev "echo str_replace( \"\n\", ',', $SAN['slots_weekday'] );")" "09:00-15:00,16:00-20:00"
check "form: extra dates as Y-m-d"                "$(ev "echo str_replace( \"\n\", ',', $SAN['slot_open_dates'] );")" "2027-01-03,2026-12-31"
check "form: closed dates"                        "$(ev "echo str_replace( \"\n\", ',', $SAN['slot_closed'] );")" "2027-04-21 | 2027-04-29 | Passover,2027-05-02,2027-06-10"
check "form: at most 365 days ahead"              "$(ev "echo $SAN['slot_days_ahead'];")" "365"
check "saving without the slot keys keeps them"   "$(ev '$s = \Shevach\Core\Settings::sanitize( array( "min_order" => "10" ) ); echo $s["slot_days"], "|", $s["slot_days_ahead"];')" "1,2,3,4,5|30"
check "settings page: the section"                "$(ev 'wp_set_current_user( 1 ); ob_start(); \Shevach\Core\Settings::render_page(); echo ob_get_clean();' | grep -c 'id="shevach-slots-friday"')" "1"

# --- The dates on offer ------------------------------------------------------------------------
# From Sunday 18 April 2027, 10:00: Passover closed 21-29 April, Sunday 25 April opened (closed
# anyway: Passover), Sunday 2 May opened as an extra date.
put slot_closed "2027-04-21 | 2027-04-29 | Passover"
put slot_open_dates $'2027-04-25\n2027-05-02'
put slot_days_ahead 16
DATES="implode( ',', $S::dates( new DateTimeImmutable( '2027-04-18 10:00', wp_timezone() ) ) )"
check "dates: from tomorrow, open days, no holiday, extra Sunday" "$(ev "echo $DATES;")" "2027-04-19,2027-04-20,2027-04-30,2027-05-02,2027-05-03,2027-05-04"
check "dates: never today (same day off)"                        "$(ev "echo (int) in_array( '2027-04-18', $S::dates( new DateTimeImmutable( '2027-04-18 07:00', wp_timezone() ) ), true );")" "0"
check "dates: no Saturday even when listed"       "$(ev "echo (int) in_array( '2027-05-01', $S::dates( new DateTimeImmutable( '2027-04-29 10:00', wp_timezone() ) ), true );")" "0"
# Same day (1.9.17): off by default; on, each slot until its own last order time (else its start).
AT() { echo "new DateTimeImmutable( '$1', wp_timezone() )"; }
check "same day: off by default"                  "$(ev "echo (int) in_array( '2027-04-19', $S::dates( $(AT '2027-04-19 08:00') ), true );")" "0"
check "same day: switch cleaned"                  "$(ev "echo $S::sanitize( array( 'slot_same_day' => 'yes' ) )['slot_same_day'], '|', $S::sanitize( array() )['slot_same_day'];")" "yes|"
ROWS="array( array( 'from' => '13:30', 'to' => '16:00', 'until' => '12:00' ), array( 'from' => '11:00', 'to' => '13:30', 'until' => '' ), array( 'from' => '', 'to' => '', 'until' => '10:00' ), array( 'from' => '13:30', 'to' => '16:00', 'until' => '' ), array( 'from' => '16:00', 'to' => '20:00', 'until' => '21:00' ) )"
check "form rows: sorted, no repeats, empty rows and late times dropped" "$(ev "echo str_replace( \"\n\", ',', $S::sanitize( array( 'slots_weekday' => $ROWS ) )['slots_weekday'] );")" "11:00-13:30,13:30-16:00 | 12:00,16:00-20:00"
check "form rows: through the settings screen too" "$(ev "echo str_replace( \"\n\", ',', \Shevach\Core\Settings::sanitize( array( 'slot_days' => array( '', '1' ), 'slots_weekday' => $ROWS ) )['slots_weekday'] );")" "11:00-13:30,13:30-16:00 | 12:00,16:00-20:00"
check "text: a last order time kept"              "$(ev "echo $S::sanitize( array( 'slots_weekday' => \"13:30 - 16:00 | 9:45\" ) )['slots_weekday'];")" "13:30-16:00 | 09:45"
put slot_same_day "yes"
put slots_weekday $'09:00-20:00 | 15:00\n11:00-13:30\n13:30-16:00 | 12:00\n16:00-20:00'
check "slots: the plain list (the order keeps it)" "$(ev "echo implode( ',', $S::slots_for( '2027-04-19' ) );")" "09:00-20:00,11:00-13:30,13:30-16:00,16:00-20:00"
check "last order time: its own, else its start"  "$(ev "echo $S::order_until( '2027-04-19', '13:30-16:00' ), ',', $S::order_until( '2027-04-19', '11:00-13:30' );")" "12:00,11:00"
check "same day: today offered"                   "$(ev "echo $S::dates( $(AT '2027-04-19 08:00') )[0];")" "2027-04-19"
check "same day: all of today's slots at 08:00"   "$(ev "echo implode( ',', $S::slots_on( '2027-04-19', $(AT '2027-04-19 08:00') ) );")" "09:00-20:00,11:00-13:30,13:30-16:00,16:00-20:00"
check "same day: at 11:59, 11:00-13:30 (until its start) is gone" "$(ev "echo implode( ',', $S::slots_on( '2027-04-19', $(AT '2027-04-19 11:59') ) );")" "09:00-20:00,13:30-16:00,16:00-20:00"
check "same day: at 12:00, 13:30-16:00 (until 12:00) is gone" "$(ev "echo implode( ',', $S::slots_on( '2027-04-19', $(AT '2027-04-19 12:00') ) );")" "09:00-20:00,16:00-20:00"
check "same day: at 15:00, the all-day slot (until 15:00) is gone" "$(ev "echo implode( ',', $S::slots_on( '2027-04-19', $(AT '2027-04-19 15:00') ) );")" "16:00-20:00"
check "same day: from 16:00 no today"             "$(ev "echo (int) in_array( '2027-04-19', $S::dates( $(AT '2027-04-19 16:00') ), true ), count( $S::slots_on( '2027-04-19', $(AT '2027-04-19 16:00') ) );")" "00"
check "same day: tomorrow keeps all its slots"    "$(ev "echo count( $S::slots_on( '2027-04-20', $(AT '2027-04-19 13:00') ) );")" "4"
check "same day: not on a closed day"             "$(ev "echo (int) in_array( '2027-04-21', $S::dates( $(AT '2027-04-21 08:00') ), true );")" "0"
check "same day: not on Saturday"                 "$(ev "echo (int) in_array( '2027-04-24', $S::dates( $(AT '2027-04-24 08:00') ), true );")" "0"
check "same day: Friday's own slots and times"    "$(ev "echo implode( ',', $S::slots_on( '2027-04-30', $(AT '2027-04-30 12:00') ) );")" "13:30-15:00"
check "same day: a past date has no slots"        "$(ev "echo count( $S::slots_on( '2027-04-18', $(AT '2027-04-19 08:00') ) );")" "0"
check "same day: switched off again, no today"    "$(put slot_same_day ""; ev "echo (int) in_array( '2027-04-19', $S::dates( $(AT '2027-04-19 08:00') ), true );")" "0"
PAGE=$(ev 'wp_set_current_user( 1 ); ob_start(); \Shevach\Core\Settings::render_page(); echo ob_get_clean();')
check "settings: the same-day switch"             "$(grep -c 'id="shevach-slot-same-day"' <<< "$PAGE")" "1"
check "settings: a table per day type"            "$(grep -c 'class="widefat striped shevach-slot-table"' <<< "$PAGE")" "2"
check "settings: a slot's last order time shown"  "$(grep -c 'name="shevach_core_settings\[slots_weekday\]\[2\]\[until\]" value="12:00"' <<< "$PAGE")" "1"
check "settings: two empty rows to add slots"     "$(grep -c 'name="shevach_core_settings\[slots_weekday\]\[5\]\[from\]" value=""' <<< "$PAGE")" "1"
put slots_weekday $'09:00-20:00\n11:00-13:30\n13:30-16:00\n16:00-20:00'
put slot_same_day ""
check "Friday: its own slots"                     "$(ev "echo implode( ',', $S::slots_for( '2027-04-30' ) );")" "09:00-15:00,11:00-13:30,13:30-15:00"
check "Saturday: no slots"                        "$(ev "echo count( $S::slots_for( '2027-05-01' ) );")" "0"
check "date for people, English"                  "$(ev "echo $S::format_date( '2027-04-30' );")" "Friday, April 30"
check "date for people, Hebrew"                   "$(ev "echo \Shevach\Core\I18n\Language::run_in( 'he', fn() => $S::format_date( '2027-04-30' ) );")" "יום שישי, 30 באפריל"
check "time for people: kept left to right"       "$(ev "echo bin2hex( mb_substr( $S::format_slot( '11:00-13:30' ), 0, 1 ) );")" "e281a6"
forget
put slot_days_ahead 30

# --- The checkout ------------------------------------------------------------------------------
PRODUCT=$(ev 'echo get_page_by_path( "jacquet-burger-buns", OBJECT, "product" )->ID;')
PICKUP=$(ev 'foreach ( WC_Shipping_Zones::get_zones() as $z ) { foreach ( $z["shipping_methods"] as $m ) { if ( "local_pickup" === $m->id && "yes" === $m->enabled ) { echo "local_pickup:" . $m->instance_id; break 2; } } }')
CHECKOUT=$(ev 'echo wc_get_checkout_url();')
J="$TMP/jar"
rm -f "$J"; curl -s -c "$J" -b "$J" -o /dev/null "$BASE/?add-to-cart=$PRODUCT&quantity=3"
nonce() { curl -s -c "$J" -b "$J" "$CHECKOUT" | grep -o 'name="woocommerce-process-checkout-nonce" value="[^"]*"' | sed 's/.*value="//;s/"//'; }
order() {
  local n; n=$(nonce)
  curl -s -c "$J" -b "$J" "$BASE/?wc-ajax=checkout" \
    --data-urlencode "woocommerce-process-checkout-nonce=$n" \
    --data-urlencode "billing_first_name=Slot" --data-urlencode "billing_last_name=Customer" \
    --data-urlencode "billing_phone=0501234567" --data-urlencode "billing_email=slots@example.com" \
    --data-urlencode "billing_country=IL" --data-urlencode "payment_method=cod" \
    --data-urlencode "shipping_method[0]=$PICKUP" --data-urlencode "shevach_delivery_mode=pickup" "$@"
}
result() { php -r '$r = json_decode( stream_get_contents( STDIN ), true ); echo ( $r["result"] ?? "?" ), "|", trim( preg_replace( "/\s+/", " ", html_entity_decode( strip_tags( $r["messages"] ?? "" ), ENT_QUOTES, "UTF-8" ) ) );'; }
last_order() { ev 'echo wc_get_orders( array( "limit" => 1, "orderby" => "id", "order" => "DESC", "return" => "ids" ) )[0];'; }
FRIDAY=$(ev "foreach ( $S::dates() as \$d ) { if ( '5' === gmdate( 'w', strtotime( \$d ) ) ) { echo \$d; break; } }")
SATURDAY=$(date -d "$FRIDAY +1 day" +%F)
page=$(curl -s -c "$J" -b "$J" "$CHECKOUT")
check "checkout: the date and time section"       "$(grep -o 'id="shevach-slot"' <<<"$page" | wc -l | tr -d ' ')" "1"
check "checkout: dates on offer listed"           "$(grep -o "<option value=\"$FRIDAY\"" <<<"$page" | wc -l | tr -d ' ')" "1"
check "checkout: no date chosen for the customer" "$(tr '\n' ' ' <<<"$page" | grep -o '<select name="shevach_slot_date".*' | sed 's|</select>.*||' | grep -o '<option value="20[^"]*"  *selected' | wc -l | tr -d ' ')" "0"
check "no date: refused"                          "$(order | result)" "failure|Please choose a delivery date."
check "Saturday: refused"                         "$(order --data-urlencode "shevach_slot_date=$SATURDAY" --data-urlencode "shevach_slot_time=11:00-13:30" | result)" "failure|The date you chose is no longer available. Please choose another date."
check "Friday at 16:00: refused"                  "$(order --data-urlencode "shevach_slot_date=$FRIDAY" --data-urlencode "shevach_slot_time=16:00-20:00" | result)" "failure|Please choose one of the times offered for that date."
check "no time: refused"                          "$(order --data-urlencode "shevach_slot_date=$FRIDAY" | result)" "failure|Please choose a delivery time."
r=$(order --data-urlencode "shevach_slot_date=$FRIDAY" --data-urlencode "shevach_slot_time=11:00-13:30" | result)
check "Friday 11:00-13:30: placed"                "${r%%|*}" "success"
ID=$(last_order)
YMD=${FRIDAY//-/}
DMY=$(date -d "$FRIDAY" +%d/%m/%Y)
check "order: the plugin's keys"                  "$(ev "\$o = wc_get_order( $ID ); echo \$o->get_meta( 'jckwds_date_ymd' ), '|', \$o->get_meta( 'jckwds_date' ), '|', \$o->get_meta( 'jckwds_timeslot' );")" "$YMD|$DMY|11:00 - 13:30"
check "order: start time as a timestamp"          "$(ev "\$o = wc_get_order( $ID ); echo wp_date( 'Y-m-d H:i', (int) \$o->get_meta( 'jckwds_timestamp' ) );")" "$FRIDAY 11:00"
EN_DATE=$(ev "echo $S::format_date( '$FRIDAY' );")
HE_DATE=$(ev "echo \Shevach\Core\I18n\Language::run_in( 'he', fn() => $S::format_date( '$FRIDAY' ) );")
LRI=$(printf '\xe2\x81\xa6'); PDI=$(printf '\xe2\x81\xa9')
check "pickup order: 'Pickup time'"               "$(ev "echo implode( '=', array_values( apply_filters( 'woocommerce_email_order_meta_fields', array(), true, wc_get_order( $ID ) )['shevach_slot'] ) );")" "Pickup time=$EN_DATE, ${LRI}11:00–13:30${PDI}"
check "email in Hebrew"                           "$(ev "echo \Shevach\Core\I18n\Language::run_in( 'he', fn() => implode( '=', array_values( apply_filters( 'woocommerce_email_order_meta_fields', array(), true, wc_get_order( $ID ) )['shevach_slot'] ) ) );")" "מועד האיסוף=$HE_DATE, ${LRI}11:00–13:30${PDI}"
check "email: first among the details"            "$(ev "echo array_key_first( apply_filters( 'woocommerce_email_order_meta_fields', array(), true, wc_get_order( $ID ) ) );")" "shevach_slot"
check "order page: its own section"               "$(ev "do_action( 'woocommerce_order_details_after_customer_details', wc_get_order( $ID ) );" | grep -c 'shevach-order-slot')" "1"
check "orders list: a Delivery column"            "$(ev "echo implode( ',', array_keys( apply_filters( 'manage_woocommerce_page_wc-orders_columns', array( 'order_number' => 'Order', 'order_date' => 'Date', 'order_status' => 'Status' ) ) ) );")" "order_number,order_date,shevach_slot,order_status"
check "orders list: the cell"                     "$(ev "do_action( 'manage_woocommerce_page_wc-orders_custom_column', 'shevach_slot', wc_get_order( $ID ) );")" "$EN_DATE, ${LRI}11:00–13:30${PDI}"

# --- The order screen ------------------------------------------------------------------------
check "order screen: the time and its edit form"  "$(ev "do_action( 'woocommerce_admin_order_data_after_shipping_address', wc_get_order( $ID ) );" | grep -o 'id="shevach-admin-slot-\(date\|time\)"' | wc -l | tr -d ' ')" "2"
SAVE="\$_POST['shevach_slot_nonce'] = wp_create_nonce( 'shevach_slot_$ID' ); \$_POST['shevach_slot_date'] = '2027-01-07'; \$_POST['shevach_slot_time'] = '16:00-20:00'; do_action( 'woocommerce_process_shop_order_meta', $ID, get_post( $ID ) ); \$o = wc_get_order( $ID ); echo \$o->get_meta( 'jckwds_date_ymd' ), '|', \$o->get_meta( 'jckwds_timeslot' );"
check "order screen: no rights, no change"        "$(ev "\$u = wp_insert_user( array( 'user_login' => 'slot-sub', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) ); wp_set_current_user( \$u ); $SAVE")" "$YMD|11:00 - 13:30"
check "order screen: a bad nonce, no change"      "$(ev "wp_set_current_user( 1 ); \$_POST['shevach_slot_nonce'] = 'x'; \$_POST['shevach_slot_date'] = '2027-01-07'; do_action( 'woocommerce_process_shop_order_meta', $ID, get_post( $ID ) ); echo wc_get_order( $ID )->get_meta( 'jckwds_date_ymd' );")" "$YMD"
check "order screen: the store changes it"        "$(ev "wp_set_current_user( 1 ); $SAVE")" "20270107|16:00 - 20:00"

# --- Orders placed with the plugin ----------------------------------------------------------------
OLD=$(ev '$o = wc_create_order(); $o->update_meta_data( "jckwds_date", "24/12/2026" ); $o->update_meta_data( "jckwds_date_ymd", "20261224" ); $o->update_meta_data( "jckwds_timeslot", "11:00 AM - 13:30 PM" ); $o->save(); echo $o->get_id();')
check "plugin's order: read"                      "$(ev "echo $S::describe( wc_get_order( $OLD ) );")" "Thursday, December 24, ${LRI}11:00–13:30${PDI}"
OLD2=$(ev '$o = wc_create_order(); $o->update_meta_data( "jckwds_date", "24/12/2026" ); $o->save(); echo $o->get_id();')
check "plugin's order without the Ymd key"        "$(ev "echo $S::describe( wc_get_order( $OLD2 ) );")" "Thursday, December 24"

# --- While the plugin is active, the theme stands aside ------------------------------------------
mkdir -p "$(dirname "$MU")"
printf '<?php\nclass Iconic_WDS {}\n' >"$MU"
check "plugin active: no section at checkout"     "$(curl -s -c "$J" -b "$J" "$CHECKOUT" | grep -c 'id="shevach-slot"')" "0"
curl -s -c "$J" -b "$J" -o /dev/null "$BASE/?add-to-cart=$PRODUCT&quantity=3"
r=$(order | result)
check "plugin active: no date asked"              "$r" "success|"
check "plugin active: note in the settings"       "$(ev 'wp_set_current_user( 1 ); ob_start(); \Shevach\Core\Settings::render_page(); echo ob_get_clean();' | grep -c 'Delivery Slots plugin is still active')" "1"
rm -f "$MU"

echo "slots: $pass passed, $fail failed"
$WP option patch update shevach_core_settings he_public true >/dev/null 2>&1
node tools/browser/test-slots.js "$BASE" "$PRODUCT" | grep -E "^FAIL|passed" || fail=$((fail+1))
[[ $fail -eq 0 ]]
