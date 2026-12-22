#!/usr/bin/env bash
# Order tools and "closed for orders" (core/includes/store/class-order-tools.php,
# class-order-abilities.php, class-closed.php), through WordPress's own WP_Ability::execute()
# (permission, input schema, output): reading an order, finding products, changing the delivery
# address, adding products (totals, stock, the paid difference, all or nothing), the statuses
# that may change, the order screen; closing and opening the store for new orders (the bar,
# the checkout, the Store API, the reopening time, the messages, the settings form).
# LOCAL site only: the database is exported first and restored at the end.
# Usage: tools/test-orders.sh
set -uo pipefail
cd "$(dirname "$0")/.."
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
BASE="${BASE:-http://localhost:8080}"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ev() { $WP eval "$1" 2>/dev/null; }
ADMIN=$($WP user list --role=administrator --field=ID | head -1)
CUSTOMER=$($WP user list --role=customer --field=ID | head -1)
# Run an ability as a user; print the result as JSON, or "error:<code>".
run() { USER_ID="$1" NAME="$2" INPUT="${3:-}" $WP eval '
wp_set_current_user( (int) getenv( "USER_ID" ) );
$a = wp_get_ability( getenv( "NAME" ) );
if ( ! $a ) { echo "missing"; return; }
$in = getenv( "INPUT" );
$r = $a->execute( "" === $in ? null : json_decode( $in, true ) );
echo is_wp_error( $r ) ? "error:" . $r->get_error_code() : wp_json_encode( $r, JSON_UNESCAPED_UNICODE );' 2>/dev/null; }
q() { python3 -c "import json,sys; d=json.loads(sys.stdin.read()); print($1)"; }

# Products: a simple one that keeps stock (10), one with options, one out of stock.
SIMPLE=$(ev 'echo get_page_by_path( "sliced-pineapple", OBJECT, "product" )->ID;')
VAR_PARENT=$(ev 'echo get_page_by_path( "japanese-sweet-potato", OBJECT, "product" )->ID;')
VAR=$(ev "echo wc_get_product( $VAR_PARENT )->get_children()[0];")
GONE=$(ev 'echo get_page_by_path( "cut-up-carrots", OBJECT, "product" )->ID;')
ev "\$p = wc_get_product( $SIMPLE ); \$p->set_manage_stock( true ); \$p->set_stock_quantity( 10 ); \$p->save(); \$g = wc_get_product( $GONE ); \$g->set_stock_status( 'outofstock' ); \$g->save();"
PRICE=$(ev "echo wc_get_product( $SIMPLE )->get_price();")
NB=$(ev 'echo array_keys( \Shevach\Core\Store\Checkout::neighborhoods() )[0];')
NB2=$(ev 'echo array_keys( \Shevach\Core\Store\Checkout::neighborhoods() )[1];')
NB2_HE=$(ev 'echo array_values( \Shevach\Core\Store\Checkout::neighborhoods() )[1]["he"];')
# A paid delivery order in processing, its stock taken; a pickup order; a completed one.
ORDER=$(ev "\$o = wc_create_order(); \$o->add_product( wc_get_product( $SIMPLE ), 2 ); \$o->set_address( array( 'country' => 'IL', 'state' => '$NB', 'address_1' => 'HaRav Kook' ), 'shipping' ); \$o->set_address( array( 'country' => 'IL', 'state' => '$NB', 'address_1' => 'HaRav Kook', 'first_name' => 'Test' ), 'billing' ); \$o->update_meta_data( '_shipping_street_number', '12' ); \$o->update_meta_data( '_shipping_apt', '4' ); \$o->update_meta_data( 'jckwds_date', 'Sunday, 3 January 2027' ); \$o->update_meta_data( 'jckwds_timeslot', '09:00 - 13:00' ); \$s = new WC_Order_Item_Shipping(); \$s->set_method_id( 'flat_rate' ); \$s->set_method_title( 'Delivery' ); \$s->set_total( 30 ); \$o->add_item( \$s ); \$o->calculate_totals(); \$o->set_payment_method_title( 'Credit card' ); \$o->set_date_paid( time() ); \$o->set_status( 'processing' ); \$o->save(); echo \$o->get_id();")
PICKUP=$(ev "\$o = wc_create_order(); \$o->add_product( wc_get_product( $SIMPLE ), 1 ); \$s = new WC_Order_Item_Shipping(); \$s->set_method_id( 'local_pickup' ); \$s->set_method_title( 'Pickup' ); \$o->add_item( \$s ); \$o->calculate_totals(); \$o->set_status( 'on-hold' ); \$o->save(); echo \$o->get_id();")
DONE=$(ev "\$o = wc_create_order(); \$o->add_product( wc_get_product( $SIMPLE ), 1 ); \$o->calculate_totals(); \$o->set_status( 'completed' ); \$o->save(); echo \$o->get_id();")
check "the stock after the order (taken when it went to processing)" "$(ev "echo wc_get_product( $SIMPLE )->get_stock_quantity(), ' ', wc_get_order( $ORDER )->get_data_store()->get_stock_reduced( $ORDER ) ? 'reduced' : 'not';")" "6 reduced"

# Abilities and who may run them.
check "seven order abilities in their category" "$(ev '$n = 0; foreach ( wp_get_abilities() as $a ) { $n += "shevach-orders" === $a->get_category() ? 1 : 0; } echo $n;')" "7"
check "reads are marked read-only" "$(ev 'foreach ( array( "get-order-details", "find-products", "get-orders-status" ) as $n ) { echo wp_get_ability( "shevach/$n" )->get_meta()["annotations"]["readonly"] ? "y" : "n"; }')" "yyy"
check "a customer may not read an order" "$(run "$CUSTOMER" shevach/get-order-details "{\"order_id\":$ORDER}")" "error:ability_invalid_permissions"
check "a customer may not close the store" "$(run "$CUSTOMER" shevach/close-orders '{}')" "error:ability_invalid_permissions"

# Reading.
R=$(run "$ADMIN" shevach/get-order-details "{\"order_id\":$ORDER}")
check "read: status, delivery, address, date, slot" "$(echo "$R" | q 'd["status"], d["pickup"], d["address"]["neighborhood_code"], d["address"]["street"], d["address"]["building"], d["address"]["apartment"], d["delivery_time"]')" "processing False $NB HaRav Kook 12 4 09:00 - 13:00"
check "read: items, paid, no name/phone/email" "$(echo "$R" | q 'len(d["items"]), d["items"][0]["quantity"], d["paid"], any(k in json.dumps(d) for k in ("Test", "first_name", "billing_phone", "email"))')" "1 2 True False"
check "read: an order that does not exist" "$(run "$ADMIN" shevach/get-order-details '{"order_id":999999}')" "error:shevach_no_order"
check "read: a pickup order has no address" "$(run "$ADMIN" shevach/get-order-details "{\"order_id\":$PICKUP}" | q 'd["pickup"], d["address"]')" "True None"
check "find: products by name, options as rows" "$(run "$ADMIN" shevach/find-products '{"search":"sweet potato"}' | q 'all(r["variation_id"] > 0 for r in d["products"] if r["product_id"] == '"$VAR_PARENT"'), any(r["product_id"] == '"$VAR_PARENT"' for r in d["products"])')" "True True"
check "find: a search of one letter is refused" "$(run "$ADMIN" shevach/find-products '{"search":"a"}')" "error:ability_invalid_input"

# The delivery address.
OUT=$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$ORDER,\"street\":\"Bar Ilan\",\"building\":\"7\",\"floor\":\"3\",\"elevator\":\"yes\"}")
check "address: the parts given changed" "$(echo "$OUT" | q 'd["address"]["street"], d["address"]["building"], d["address"]["floor"], d["address"]["elevator"]')" "Bar Ilan 7 3 yes"
check "address: the others stayed" "$(echo "$OUT" | q 'd["address"]["neighborhood_code"], d["address"]["apartment"]')" "$NB 4"
check "address: the one before, to change it back" "$(echo "$OUT" | q 'd["previous"]["street"], d["previous"]["building"]')" "HaRav Kook 12"
check "address: the order screen and the emails read it" "$(ev "\$o = wc_get_order( $ORDER ); echo \$o->get_shipping_address_1(), ' ', \Shevach\Core\Store\Fields::value( \$o, 'street_number' ), ' ', \Shevach\Core\Store\Fields::value( \$o, 'elevator' );")" "Bar Ilan 7 Yes"
check "address: an order note says who and what" "$(ev "\$n = wc_get_order_notes( array( 'order_id' => $ORDER, 'limit' => 1 ) ); echo str_contains( \$n[0]->content, 'Delivery address changed (WhatsApp bot, as' ) && str_contains( \$n[0]->content, 'HaRav Kook 12' ) && str_contains( \$n[0]->content, 'Bar Ilan 7' ) ? 'yes' : \$n[0]->content;")" "yes"
OUT=$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$ORDER,\"neighborhood\":\"$NB2_HE\"}")
check "address: a neighborhood by its Hebrew name" "$(echo "$OUT" | q 'd["address"]["neighborhood_code"]')" "$NB2"
check "address: a new neighborhood says the price was not recalculated" "$(echo "$OUT" | q '"note" in d and "not recalculated" in d["note"]')" "True"
check "address: a neighborhood we do not deliver to" "$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$ORDER,\"neighborhood\":\"Tel Aviv\"}")" "error:shevach_no_neighborhood"
check "address: an empty part clears it" "$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$ORDER,\"floor\":\"\"}" | q 'repr(d["address"]["floor"])')" "''"
check "address: only the order number is refused" "$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$ORDER}")" "error:ability_invalid_input"
check "address: an elevator answer other than yes/no" "$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$ORDER,\"elevator\":\"maybe\"}")" "error:ability_invalid_input"
check "address: an unknown field is refused" "$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$ORDER,\"city\":\"x\"}")" "error:ability_invalid_input"
check "address: a pickup order" "$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$PICKUP,\"street\":\"x\"}")" "error:shevach_pickup_order"
check "address: a completed order" "$(run "$ADMIN" shevach/change-order-address "{\"order_id\":$DONE,\"street\":\"x\"}")" "error:shevach_order_done"

# Adding products.
BEFORE=$(ev "echo wc_get_order( $ORDER )->get_total();")
OUT=$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$ORDER,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":3},{\"product_id\":$VAR_PARENT,\"variation_id\":$VAR,\"quantity\":1}]}")
VPRICE=$(ev "echo wc_get_product( $VAR )->get_price();")
check "add: two lines more" "$(echo "$OUT" | q 'len(d["items"]), len(d["added"])')" "3 2"
check "add: the total went up by their price" "$(echo "$OUT" | q 'float(round(d["difference"], 2))')" "$(python3 -c "print(float(round(3*$PRICE + $VPRICE, 2)))")"
check "add: the new total" "$(echo "$OUT" | q 'float(round(d["total"], 2))')" "$(python3 -c "print(float(round($BEFORE + 3*$PRICE + $VPRICE, 2)))")"
check "add: a paid order says the difference was not charged" "$(echo "$OUT" | q '"was not charged" in d["note"]')" "True"
check "add: stock taken for the new line" "$(ev "echo wc_get_product( $SIMPLE )->get_stock_quantity();")" "3"
check "add: an order note" "$(ev "\$n = wc_get_order_notes( array( 'order_id' => $ORDER, 'limit' => 1 ) ); echo str_contains( \$n[0]->content, 'Products added (WhatsApp bot, as' ) ? 'yes' : \$n[0]->content;")" "yes"
check "add: a product with options needs the option" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$ORDER,\"items\":[{\"product_id\":$VAR_PARENT,\"quantity\":1}]}")" "error:shevach_choose_option"
N=$(ev "echo count( wc_get_order( $ORDER )->get_items() );")
check "add: out of stock, all or nothing" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$ORDER,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":1},{\"product_id\":$GONE,\"quantity\":1}]}") $(ev "echo count( wc_get_order( $ORDER )->get_items() );")" "error:shevach_out_of_stock $N"
check "add: more than the stock" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$ORDER,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":4}]}")" "error:shevach_out_of_stock"
check "add: the same product in two rows, together more than the stock" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$ORDER,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":2},{\"product_id\":$SIMPLE,\"quantity\":2}]}") $(ev "echo wc_get_product( $SIMPLE )->get_stock_quantity();")" "error:shevach_out_of_stock 3"
check "add: options sharing the parent's stock, together more than it" "$(ev "\$p = wc_get_product( $VAR_PARENT ); \$p->set_manage_stock( true ); \$p->set_stock_quantity( 3 ); \$p->save(); foreach ( \$p->get_children() as \$c ) { \$v = wc_get_product( \$c ); \$v->set_manage_stock( 'parent' ); \$v->save(); } echo count( \$p->get_children() );" >/dev/null; C=$(ev "echo implode( ',', wc_get_product( $VAR_PARENT )->get_children() );"); V1=${C%%,*}; V2=$(echo "$C" | cut -d, -f2); run "$ADMIN" shevach/add-order-items "{\"order_id\":$ORDER,\"items\":[{\"product_id\":$VAR_PARENT,\"variation_id\":$V1,\"quantity\":2},{\"product_id\":$VAR_PARENT,\"variation_id\":$V2,\"quantity\":2}]}")" "error:shevach_out_of_stock"
UNPAID=$(ev "\$p = wc_get_product( $SIMPLE ); \$p->set_stock_quantity( 5 ); \$p->save(); \$o = wc_create_order(); \$o->add_product( \$p, 4 ); \$o->calculate_totals(); \$o->set_status( 'pending' ); \$o->save(); echo \$o->get_id();")
check "add: an unpaid order's own lines count against the stock (4 there, 4 more, 5 in stock)" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$UNPAID,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":4}]}")" "error:shevach_out_of_stock"
check "add: an unpaid order, what fits is added (4 there, 1 more)" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$UNPAID,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":1}]}" | q 'sum(i["quantity"] for i in d["items"])') $(ev "echo wc_get_product( $SIMPLE )->get_stock_quantity();")" "5 5"
ev "\$p = wc_get_product( $SIMPLE ); \$p->set_stock_quantity( 3 ); \$p->save();"
check "add: an option of another product" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$ORDER,\"items\":[{\"product_id\":$SIMPLE,\"variation_id\":$VAR,\"quantity\":1}]}")" "error:shevach_no_product"
check "add: quantity 0 is refused by the schema" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$ORDER,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":0}]}")" "error:ability_invalid_input"
check "add: a completed order" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$DONE,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":1}]}")" "error:shevach_order_done"
check "add: an unpaid order, no note about charging" "$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$PICKUP,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":1}]}" | q '"note" in d, len(d["items"])')" "False 2"
COUPONED=$(ev "\$p = wc_get_product( $SIMPLE ); \$c = new WC_Coupon(); \$c->set_code( 'shevach-test-ten' ); \$c->set_discount_type( 'percent' ); \$c->set_amount( 10 ); \$c->save(); \$o = wc_create_order(); \$o->add_product( \$p, 1 ); \$o->apply_coupon( 'shevach-test-ten' ); \$o->set_status( 'on-hold' ); \$o->save(); echo \$o->get_id();")
OUT=$(run "$ADMIN" shevach/add-order-items "{\"order_id\":$COUPONED,\"items\":[{\"product_id\":$SIMPLE,\"quantity\":1}]}")
check "add: the order's 10% coupon takes 10% off the new line too" "$(echo "$OUT" | q 'float(round(d["difference"], 2)), float(round(d["total"], 2))')" "$(python3 -c "print(float(round(0.9*$PRICE, 2)), float(round(2*0.9*$PRICE, 2)))")"
ev "\$p = wc_get_product( $SIMPLE ); \$p->set_stock_quantity( 3 ); \$p->save();" # the coupon order took 2
check "order screen: products can be added to an order in processing" "$(ev "var_export( wc_get_order( $ORDER )->is_editable() ); echo ' '; var_export( wc_get_order( $DONE )->is_editable() );")" "true false"

# Closed for orders.
S=$(run "$ADMIN" shevach/get-orders-status)
check "status: open" "$(echo "$S" | q 'd["closed"]')" "False"
check "close" "$(run "$ADMIN" shevach/close-orders '{}' | q 'd["closed"], d["until"]')" "True "
check "close with an empty reopening time (until further notice)" "$(run "$ADMIN" shevach/close-orders '{"until":""}' | q 'd["closed"], d["until"]')" "True "
PAGE=$(curl -s "$BASE/")
check "closed: the bar on the home page" "$(echo "$PAGE" | grep -c 'class="shevach-closed" role="status"')" "1"
check "closed: the Store API refuses a checkout" "$(curl -s -X POST -H 'Content-Type: application/json' -d '{}' "$BASE/wp-json/wc/store/v1/checkout" | q 'd.get("code")')" "shevach_orders_closed"
check "closed: the classic checkout refuses an order" "$(ev 'WC()->initialize_session(); wc_clear_notices(); do_action( "woocommerce_checkout_process" ); echo wc_notice_count( "error" );')" "1"
check "closed: no Place order button" "$(ev 'echo apply_filters( "woocommerce_order_button_html", "<button>Place order</button>" );' | grep -c 'shevach-closed__checkout')" "1"
check "closed: the Hebrew message" "$(run "$ADMIN" shevach/get-orders-status | q '"לא מקבלים הזמנות" in d["message_he"]')" "True"
# In a browser, while closed (the Hebrew site open for it).
ev '$s = get_option( "shevach_core_settings", array() ); $s["he_public"] = true; $s["min_order"] = 0; update_option( "shevach_core_settings", $s );'
if node tools/browser/test-closed.js "$BASE" "$SIMPLE" "${SHOTS:-}" > "$TMP/browser.txt" 2>&1; then B=0; else B=1; fi
grep -E "^(FAIL|   )" "$TMP/browser.txt"
check "browser: the bar and the checkout ($(tail -1 "$TMP/browser.txt"))" "$B" "0"
UNTIL=$(ev 'echo wp_date( "Y-m-d", time() + 2 * DAY_IN_SECONDS ) . " 08:30";')
check "close until a time, own messages" "$(run "$ADMIN" shevach/close-orders "{\"until\":\"$UNTIL\",\"message_en\":\"Back after the holiday\",\"message_he\":\"נחזור אחרי החג\"}" | q 'd["closed"], d["until"], d["message_en"], d["message_he"]')" "True $UNTIL Back after the holiday נחזור אחרי החג"
check "a cache purge is scheduled at the reopening time" "$(ev '$t = wp_next_scheduled( \Shevach\Core\Store\Closed::REOPEN_HOOK ); $u = \Shevach\Core\Store\Closed::until(); echo ( $t && $u && $t === $u->getTimestamp() + 1 ) ? "yes" : "no";')" "yes"
check "the scheduled event purges the caches" "$(ev '$n = 0; add_action( "litespeed_purge_all", function () use ( &$n ) { $n++; } ); do_action( \Shevach\Core\Store\Closed::REOPEN_HOOK ); echo $n;')" "1"
check "the bar shows the store's message" "$(curl -s "$BASE/" | grep -c 'Back after the holiday')" "1"
ev 'update_option( "shevach_core_settings", array_merge( get_option( "shevach_core_settings" ), array( "orders_closed_en" => "", "orders_closed_he" => "" ) ) );'
check "the default message names the reopening time" "$(run "$ADMIN" shevach/get-orders-status | q '"open again on" in d["message_en"] and "08:30" in d["message_en"]')" "True"
ev 'update_option( "shevach_core_settings", array_merge( get_option( "shevach_core_settings" ), array( "orders_closed_until" => wp_date( "Y-m-d H:i", time() - 60 ) ) ) );'
check "the reopening time passed: open by itself" "$(run "$ADMIN" shevach/get-orders-status | q 'd["closed"], d["switch_on"]') $(curl -s "$BASE/" | grep -c 'shevach-closed')" "False True 0"
check "close until a time that passed: refused" "$(run "$ADMIN" shevach/close-orders '{"until":"2020-01-01 10:00"}')" "error:shevach_past_date"
check "close until a date that does not exist: refused" "$(run "$ADMIN" shevach/close-orders '{"until":"2031-02-30 10:00"}')" "error:shevach_bad_date"
run "$ADMIN" shevach/close-orders '{}' >/dev/null
check "open" "$(run "$ADMIN" shevach/open-orders | q 'd["closed"], d["switch_on"], d["until"]') $(curl -s "$BASE/" | grep -c 'shevach-closed')" "False False  0"
check "open: no purge left scheduled" "$(ev 'var_export( wp_next_scheduled( \Shevach\Core\Store\Closed::REOPEN_HOOK ) );')" "false"
check "open: the Store API is not refused by the theme" "$(curl -s -X POST -H 'Content-Type: application/json' -d '{}' "$BASE/wp-json/wc/store/v1/checkout" | q 'd.get("code") != "shevach_orders_closed"')" "True"
check "the delivery days survive the switch (wp-admin sanitizer)" "$(USER_ID=$ADMIN $WP eval 'wp_set_current_user( (int) getenv( "USER_ID" ) ); \Shevach\Core\Settings::register_setting(); $d = \Shevach\Core\Settings::get( "slot_days" ); wp_get_ability( "shevach/close-orders" )->execute( array() ); wp_get_ability( "shevach/open-orders" )->execute( array() ); echo $d === \Shevach\Core\Settings::get( "slot_days" ) ? "same" : "changed";' 2>/dev/null)" "same"
check "the settings form: on, a time, messages" "$(ev '$s = \Shevach\Core\Settings::sanitize( array_merge( get_option( "shevach_core_settings" ), array( "orders_closed" => "1", "orders_closed_until" => "2031-05-01T09:15", "orders_closed_en" => " <b>Closed</b> ", "orders_closed_he" => "סגור" ) ) ); echo var_export( $s["orders_closed"], true ), " ", $s["orders_closed_until"], " ", $s["orders_closed_en"], " ", $s["orders_closed_he"];')" "true 2031-05-01 09:15 Closed סגור"
check "the settings form: unticked is off" "$(ev '$s = \Shevach\Core\Settings::sanitize( array( "orders_closed_en" => "" ) ); var_export( $s["orders_closed"] );')" "false"
check "older code saving without the keys keeps them" "$(ev 'update_option( "shevach_core_settings", array_merge( get_option( "shevach_core_settings" ), array( "orders_closed" => true ) ) ); $s = \Shevach\Core\Settings::sanitize( array( "phone" => "1" ) ); var_export( $s["orders_closed"] );')" "true"

check "the switch purges the page caches" "$(ev '$n = 0; add_action( "litespeed_purge_all", function () use ( &$n ) { $n++; } ); \Shevach\Core\Settings::write( array( "orders_closed" => false ) ); \Shevach\Core\Settings::write( array( "orders_closed" => false ) ); \Shevach\Core\Settings::write( array( "phone" => "02-1" ) ); echo $n;')" "1"
check "wp-admin: a reminder while closed" "$(USER_ID=$ADMIN $WP eval 'wp_set_current_user( (int) getenv( "USER_ID" ) ); \Shevach\Core\Settings::write( array( "orders_closed" => true, "orders_closed_until" => "" ) ); \Shevach\Core\Store\Closed::admin_notice();' 2>/dev/null | grep -c 'notice-warning')" "1"
echo "orders: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
