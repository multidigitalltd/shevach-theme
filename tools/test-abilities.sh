#!/usr/bin/env bash
# Delivery times as WordPress abilities (core/includes/store/class-delivery-abilities.php),
# through WordPress's own WP_Ability::execute() (permission, input schema, output): who may
# run them, the read, closing and reopening dates, extra dates, hours, days, refusals by
# name, only the six delivery keys written, the wp-admin sanitizer, Iconic still active.
# LOCAL site only: the database is exported first and restored at the end.
# Usage: tools/test-abilities.sh
set -uo pipefail
cd "$(dirname "$0")/.."
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ADMIN=$($WP user list --role=administrator --field=ID | head -1)
CUSTOMER=$($WP user list --role=customer --field=ID | head -1)
# Run an ability as a user; print the result as JSON, or "error:<code>".
run() { USER_ID="$1" NAME="$2" INPUT="${3:-}" $WP eval '
wp_set_current_user( (int) getenv( "USER_ID" ) );
$a = wp_get_ability( getenv( "NAME" ) );
if ( ! $a ) { echo "missing"; return; }
$in = getenv( "INPUT" );
$r = $a->execute( "" === $in ? null : json_decode( $in, true ) );
echo is_wp_error( $r ) ? "error:" . $r->get_error_code() : wp_json_encode( $r );' 2>/dev/null; }
q() { python3 -c "import json,sys; d=json.loads(sys.stdin.read()); print($1)"; }
day() { $WP eval "echo ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '$1' )->format( 'Y-m-d' );"; }

check "abilities by category: delivery 7, orders 7, products 5" "$($WP eval '$n = array(); foreach ( wp_get_abilities() as $a ) { if ( 0 === strpos( $a->get_name(), "shevach/" ) ) { $n[] = $a->get_name() . ":" . $a->get_category(); } } sort( $n ); foreach ( array( "delivery", "orders", "products" ) as $c ) { echo count( array_filter( $n, fn( $x ) => str_ends_with( $x, ":shevach-$c" ) ) ), " "; } echo count( $n );')" "7 7 5 19"
check "no blocked word in an ability name (user, option, setting, plugin, theme, file, config, permission, account, profile, site)" "$($WP eval 'foreach ( wp_get_abilities() as $a ) { if ( 0 === strpos( $a->get_name(), "shevach/" ) && preg_match( "/user|option|setting|plugin|theme|file|config|permission|account|profile|site/", $a->get_name() ) ) { echo $a->get_name(), " "; } }')" ""
check "the read is marked read-only" "$($WP eval 'var_export( wp_get_ability( "shevach/get-delivery-times" )->get_meta()["annotations"]["readonly"] );')" "true"
check "a customer may not read" "$(run "$CUSTOMER" shevach/get-delivery-times)" "error:ability_invalid_permissions"
check "read with {} as input too" "$(run "$ADMIN" shevach/get-delivery-times '{}' | q 'd["in_use"]')" "True"
READ=$(run "$ADMIN" shevach/get-delivery-times)
check "read: in use, Sunday–Friday days, Friday slots" "$(echo "$READ" | q 'd["in_use"], d["days"], len(d["friday_slots"]) > 0')" "True [1, 2, 3, 4, 5] True"
check "read: next dates come with slots, never Saturday" "$(echo "$READ" | q 'all(n["slots"] for n in d["next_dates"]), len(d["next_dates"]) > 5')" "True True"
BEFORE=$($WP eval '$s = get_option( "shevach_core_settings" ); foreach ( array_keys( \Shevach\Core\Store\Slots::DEFAULTS ) as $k ) { unset( $s[ $k ] ); } echo md5( serialize( $s ) );')

# Close and reopen.
FROM=$(day '+3 days'); TO=$(day '+5 days')
OUT=$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$FROM\",\"to\":\"$TO\",\"name\":\"Holiday | test\"}")
check "close: the range is listed, '|' made safe" "$(echo "$OUT" | q "[c for c in d['closed'] if c['from']=='$FROM'][0]['to'], [c for c in d['closed'] if c['from']=='$FROM'][0]['name']")" "$TO Holiday / test"
check "close: those dates are no longer offered" "$(echo "$OUT" | q "any('$FROM' <= n['date'] <= '$TO' for n in d['next_dates'])")" "False"
N=$(echo "$OUT" | q 'len(d["closed"])')
check "close again: no second copy" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$FROM\",\"to\":\"$TO\"}" | q 'len(d["closed"])')" "$N"
ONE=$(day '+8 days')
check "close one day (no to)" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$ONE\"}" | q "[c['to'] for c in d['closed'] if c['from']=='$ONE'][0]")" "$ONE"
check "reopen: the range is gone" "$(run "$ADMIN" shevach/reopen-delivery-dates "{\"from\":\"$FROM\",\"to\":\"$TO\",\"name\":\"Holiday | test\"}" | q "any(c['from']=='$FROM' for c in d['closed'])")" "False"
check "reopen what is not closed: refused" "$(run "$ADMIN" shevach/reopen-delivery-dates "{\"from\":\"$FROM\",\"to\":\"$TO\"}")" "error:shevach_not_closed"
ONE2=$(day '+12 days')
check "close one day (to empty, as the description says)" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$ONE2\",\"to\":\"\"}" | q "[c['to'] for c in d['closed'] if c['from']=='$ONE2'][0]")" "$ONE2"
check "reopen one day (to empty)" "$(run "$ADMIN" shevach/reopen-delivery-dates "{\"from\":\"$ONE2\",\"to\":\"\"}" | q "len([c for c in d['closed'] if c['from']=='$ONE2'])")" "0"
check "to that is not a date: still refused" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$ONE2\",\"to\":\"soon\"}")" "error:ability_invalid_input"
check "close a past date: refused" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$(day '-2 days')\"}")" "error:shevach_past_date"
check "close backwards: refused" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$TO\",\"to\":\"$FROM\"}")" "error:shevach_backwards"
check "close a date that does not exist: refused" "$(run "$ADMIN" shevach/close-delivery-dates '{"from":"2031-02-30"}')" "error:shevach_bad_date"
check "close with an unknown field: refused by the schema" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$FROM\",\"x\":1}")" "error:ability_invalid_input"
check "close for longer than a year: refused" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$FROM\",\"to\":\"$(day '+400 days')\"}")" "error:shevach_too_long"
check "a customer may not close" "$(run "$CUSTOMER" shevach/close-delivery-dates "{\"from\":\"$FROM\"}")" "error:ability_invalid_permissions"

# Extra dates.
SUNDAY=$($WP eval '$d = new DateTimeImmutable( "now", wp_timezone() ); do { $d = $d->modify( "+1 day" ); } while ( "0" !== $d->format( "w" ) || $d->format( "Y-m-d" ) <= ( new DateTimeImmutable( "now", wp_timezone() ) )->modify( "+1 day" )->format( "Y-m-d" ) ); echo $d->format( "Y-m-d" );')
OUT=$(run "$ADMIN" shevach/add-delivery-date "{\"date\":\"$SUNDAY\"}")
check "add a Sunday: listed and offered" "$(echo "$OUT" | q "'$SUNDAY' in d['open_dates'], any(n['date']=='$SUNDAY' for n in d['next_dates'])")" "True True"
SATURDAY=$($WP eval "echo ( new DateTimeImmutable( '$SUNDAY' ) )->modify( '-1 day' )->format( 'Y-m-d' );")
check "add a Saturday: refused" "$(run "$ADMIN" shevach/add-delivery-date "{\"date\":\"$SATURDAY\"}")" "error:shevach_saturday"
check "add a date inside a closed range: refused" "$(run "$ADMIN" shevach/close-delivery-dates "{\"from\":\"$SUNDAY\"}" >/dev/null; run "$ADMIN" shevach/add-delivery-date "{\"date\":\"$SUNDAY\"}")" "error:shevach_closed"
run "$ADMIN" shevach/reopen-delivery-dates "{\"from\":\"$SUNDAY\"}" >/dev/null
check "remove the Sunday" "$(run "$ADMIN" shevach/remove-delivery-date "{\"date\":\"$SUNDAY\"}" | q "'$SUNDAY' in d['open_dates']")" "False"
check "remove a date that is not extra: refused" "$(run "$ADMIN" shevach/remove-delivery-date "{\"date\":\"$SUNDAY\"}")" "error:shevach_not_open"

# Hours and days.
check "Friday hours replaced" "$(run "$ADMIN" shevach/set-delivery-hours '{"day":"friday","slots":["11:00-13:00","09:00-11:00"]}' | q 'd["friday_slots"]')" "['09:00-11:00', '11:00-13:00']"
check "backwards slot: refused" "$(run "$ADMIN" shevach/set-delivery-hours '{"day":"weekday","slots":["13:00-09:00"]}')" "error:shevach_bad_slot"
check "a slot not HH:MM: refused by the schema" "$(run "$ADMIN" shevach/set-delivery-hours '{"day":"weekday","slots":["9-13"]}')" "error:ability_invalid_input"
check "days and days ahead" "$(run "$ADMIN" shevach/set-delivery-days '{"days":[0,2,4],"days_ahead":10}' | q 'd["days"], d["days_ahead"]')" "[0, 2, 4] 10"
check "Saturday as a day: refused by the schema" "$(run "$ADMIN" shevach/set-delivery-days '{"days":[6]}')" "error:ability_invalid_input"
check "nothing to set: refused by the schema" "$(run "$ADMIN" shevach/set-delivery-days '{}')" "error:ability_invalid_input"
check "orders for today: on" "$(run "$ADMIN" shevach/set-delivery-days '{"same_day":true}' | q 'd["same_day"], d["days_ahead"]')" "True 10"
check "same day: not true or false, refused by the schema" "$(run "$ADMIN" shevach/set-delivery-days '{"same_day":"yes"}')" "error:ability_invalid_input"
check "hours with a last order time" "$(run "$ADMIN" shevach/set-delivery-hours '{"day":"weekday","slots":["11:00-13:30","13:30-16:00"],"order_until":{"13:30-16:00":"12:00"}}' | q 'd["weekday_slots"], d["order_until"]["weekday"]')" "['11:00-13:30', '13:30-16:00'] {'11:00-13:30': '11:00', '13:30-16:00': '12:00'}"
check "hours again without order_until: the time is kept" "$(run "$ADMIN" shevach/set-delivery-hours '{"day":"weekday","slots":["13:30-16:00","16:00-20:00"]}' | q 'd["order_until"]["weekday"]')" "{'13:30-16:00': '12:00', '16:00-20:00': '16:00'}"
check "last order time after the slot ends: refused" "$(run "$ADMIN" shevach/set-delivery-hours '{"day":"weekday","slots":["13:30-16:00"],"order_until":{"13:30-16:00":"17:00"}}')" "error:shevach_bad_time"
check "last order time for a slot not in the list: refused" "$(run "$ADMIN" shevach/set-delivery-hours '{"day":"weekday","slots":["13:30-16:00"],"order_until":{"09:00-10:00":"08:00"}}')" "error:shevach_bad_slot"
check "same day: off again" "$(run "$ADMIN" shevach/set-delivery-days '{"same_day":false}' | q 'd["same_day"]')" "False"
check "only the delivery keys changed" "$($WP eval '$s = get_option( "shevach_core_settings" ); foreach ( array_keys( \Shevach\Core\Store\Slots::DEFAULTS ) as $k ) { unset( $s[ $k ] ); } echo md5( serialize( $s ) );')" "$BEFORE"

# In wp-admin the settings screen's sanitizer is registered: the days survive it.
check "wp-admin: a change keeps the days" "$(USER_ID=$ADMIN FROM=$FROM $WP eval 'wp_set_current_user( (int) getenv( "USER_ID" ) ); \Shevach\Core\Settings::register_setting(); $r = wp_get_ability( "shevach/close-delivery-dates" )->execute( array( "from" => getenv( "FROM" ) ) ); echo is_wp_error( $r ) ? $r->get_error_code() : implode( ",", $r["days"] ), " ", \Shevach\Core\Settings::get( "slot_days" );' 2>/dev/null)" "0,2,4 0,2,4"

# wp-admin, a save that does not stick: the rollback keeps the days as they were.
check "wp-admin: a failed save is rolled back whole" "$(USER_ID=$ADMIN $WP eval 'wp_set_current_user( (int) getenv( "USER_ID" ) ); \Shevach\Core\Settings::register_setting(); $before = \Shevach\Core\Settings::get( "slot_days" ); $once = function ( $v ) use ( &$once ) { remove_filter( "pre_update_option_shevach_core_settings", $once ); $v["slots_friday"] = "07:00-08:00"; return $v; }; add_filter( "pre_update_option_shevach_core_settings", $once ); $r = wp_get_ability( "shevach/set-delivery-hours" )->execute( array( "day" => "weekday", "slots" => array( "10:00-12:00" ) ) ); echo is_wp_error( $r ) ? $r->get_error_code() : "saved", " ", $before === \Shevach\Core\Settings::get( "slot_days" ) ? "same" : "changed:" . \Shevach\Core\Settings::get( "slot_days" );' 2>/dev/null)" "shevach_not_saved same"

# Iconic still active: nothing is written.
$WP eval '$p = (array) get_option( "active_plugins" ); $p[] = "woocommerce-delivery-slots/woocommerce-delivery-slots.php"; update_option( "active_plugins", $p );' >/dev/null 2>&1
STORED=$($WP option get shevach_core_settings --format=json | md5sum)
check "Iconic active: read says not in use" "$(run "$ADMIN" shevach/get-delivery-times | q 'd["in_use"]')" "False"
check "Iconic active: a change is refused" "$(run "$ADMIN" shevach/add-delivery-date "{\"date\":\"$SUNDAY\"}")" "error:shevach_plugin_active"
check "Iconic active: settings untouched" "$($WP option get shevach_core_settings --format=json | md5sum)" "$STORED"

# --- Products: label, kashrut, promotions ------------------------------------------------------
P=$($WP eval 'echo get_page_by_path( "jacquet-burger-buns", OBJECT, "product" )->ID;')
SALE_ID=$($WP eval '$t = get_term_by( "slug", "sale", "product_cat" ); echo $t ? $t->term_id : 0;')
check "products: a customer may not read" "$(run "$CUSTOMER" shevach/get-product-extras "{\"product_id\":$P}")" "error:ability_invalid_permissions"
$WP eval "foreach ( array( '_shevach_label_en', '_shevach_label_he', '_shevach_label_color', '_edah-hachareidis', '_shearit-israel', '_ou' ) as \$k ) { delete_post_meta( $P, \$k ); }" >/dev/null
check "products: read, nothing set" "$(run "$ADMIN" shevach/get-product-extras "{\"product_id\":$P}" | q 'd["label"]["text_en"] == "", any(d["kashrut"].values()), d["promotions"]["in_category"], sorted(d["kashrut"])')" "True False False ['edah_hachareidis', 'ou', 'shearit_israel']"
check "products: no such product" "$(run "$ADMIN" shevach/get-product-extras '{"product_id":999999}')" "error:shevach_no_product"
OUT=$(run "$ADMIN" shevach/set-product-label "{\"product_id\":$P,\"text_en\":\"Fresh today\",\"text_he\":\"טרי מהיום\",\"color\":\"orange\"}")
check "label: set in both languages, a colour" "$(echo "$OUT" | q 'd["label"]["text_en"], d["label"]["text_he"], d["label"]["color"]')" "Fresh today טרי מהיום orange"
check "label: on the product's card" "$(curl -s "$($WP eval "echo get_permalink( $P );")" | grep -o 'product-label--custom[^>]*>[^<]*' | grep -c 'Fresh today')" "1"
check "label: only the colour changes" "$(run "$ADMIN" shevach/set-product-label "{\"product_id\":$P,\"color\":\"dark\"}" | q 'd["label"]["text_en"], d["label"]["color"]')" "Fresh today dark"
check "label: longer than 24 characters is refused" "$(run "$ADMIN" shevach/set-product-label "{\"product_id\":$P,\"text_en\":\"This label is far too long to fit\"}")" "error:ability_invalid_input"
check "label: an unknown colour is refused" "$(run "$ADMIN" shevach/set-product-label "{\"product_id\":$P,\"color\":\"pink\"}")" "error:ability_invalid_input"
check "label: only the product is refused" "$(run "$ADMIN" shevach/set-product-label "{\"product_id\":$P}")" "error:ability_invalid_input"
check "label: markup is stripped" "$(run "$ADMIN" shevach/set-product-label "{\"product_id\":$P,\"text_en\":\"<b>New</b>\"}" | q 'd["label"]["text_en"]')" "New"
check "label: both empty, no label" "$(run "$ADMIN" shevach/set-product-label "{\"product_id\":$P,\"text_en\":\"\",\"text_he\":\"\"}" | q 'd["label"]["text_en"], d["label"]["text_he"]') $($WP eval "echo count( \Shevach\Core\Store\Labels::for_product( wc_get_product( $P ) ) );")" "  0"
OUT=$(run "$ADMIN" shevach/set-product-kashrut "{\"product_id\":$P,\"edah_hachareidis\":true,\"ou\":true}")
check "kashrut: two set" "$(echo "$OUT" | q 'd["kashrut"]["edah_hachareidis"], d["kashrut"]["shearit_israel"], d["kashrut"]["ou"]')" "True False True"
check "kashrut: saved as JetEngine does" "$($WP eval "echo get_post_meta( $P, '_edah-hachareidis', true ), ',', get_post_meta( $P, '_ou', true );")" "true,true"
check "kashrut: the logos on the product page" "$(curl -s "$($WP eval "echo get_permalink( $P );")" | grep -o '<div class="kashrut">.*</ul></div>' | grep -o 'alt="[^"]*"' | wc -l)" "2"
check "kashrut: only the one given changes" "$(run "$ADMIN" shevach/set-product-kashrut "{\"product_id\":$P,\"ou\":false}" | q 'd["kashrut"]["edah_hachareidis"], d["kashrut"]["ou"]')" "True False"
check "kashrut: an unknown certification is refused" "$(run "$ADMIN" shevach/set-product-kashrut "{\"product_id\":$P,\"star_k\":true}")" "error:ability_invalid_input"
VP=$($WP eval '$p = wc_get_products( array( "type" => "variable", "limit" => 1 ) ); echo $p ? $p[0]->get_children()[0] . "," . $p[0]->get_id() : "";')
check "kashrut: a variation's ID writes on its product" "$(run "$ADMIN" shevach/set-product-kashrut "{\"product_id\":${VP%%,*},\"ou\":true}" | q 'd["product_id"]')" "${VP#*,}"
$WP theme mod remove shevach_promotions_category >/dev/null # the default, "sale" (restored with the database)
if [[ "$SALE_ID" -gt 0 ]]; then
  CATS=$($WP eval "echo implode( ',', wc_get_product( $P )->get_category_ids() );")
  OUT=$(run "$ADMIN" shevach/add-to-promotions "{\"product_id\":$P}")
  check "promotions: added, on the page" "$(echo "$OUT" | q 'd["promotions"]["in_category"], d["promotions"]["on_the_page"]') $(curl -s "$($WP eval 'echo get_permalink( shevach_theme_promotions_page() );')" | grep -c "post-$P ")" "True True 1"
  check "promotions: its other categories kept" "$($WP eval "echo implode( ',', array_diff( wc_get_product( $P )->get_category_ids(), array( $SALE_ID ) ) );")" "$CATS"
  check "promotions: adding twice is harmless" "$(run "$ADMIN" shevach/add-to-promotions "{\"product_id\":$P}" | q 'd["promotions"]["in_category"]') $($WP eval "echo count( array_keys( wc_get_product( $P )->get_category_ids(), $SALE_ID ) );")" "True 1"
  OUT=$(run "$ADMIN" shevach/remove-from-promotions "{\"product_id\":$P}")
  check "promotions: removed, off the page, categories as before" "$(echo "$OUT" | q 'd["promotions"]["in_category"], d["promotions"]["on_the_page"]') $(curl -s "$($WP eval 'echo get_permalink( shevach_theme_promotions_page() );')" | grep -c "post-$P ") $($WP eval "echo implode( ',', wc_get_product( $P )->get_category_ids() );")" "False False 0 $CATS"
else
  echo "NOTE  no Sale category locally: promotions checks skipped"
fi
check "promotions: no category, a clear refusal" "$($WP theme mod set shevach_promotions_category nothing-here >/dev/null; run "$ADMIN" shevach/add-to-promotions "{\"product_id\":$P}"; $WP theme mod remove shevach_promotions_category >/dev/null)" "error:shevach_no_promotions_category"

echo "abilities: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
