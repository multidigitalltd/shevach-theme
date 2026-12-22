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

check "seven delivery abilities in their category (and seven of orders)" "$($WP eval '$n = array(); foreach ( wp_get_abilities() as $a ) { if ( 0 === strpos( $a->get_name(), "shevach/" ) ) { $n[] = $a->get_name() . ":" . $a->get_category(); } } sort( $n ); echo count( array_filter( $n, fn( $x ) => str_ends_with( $x, ":shevach-delivery" ) ) ), " ", count( array_filter( $n, fn( $x ) => str_ends_with( $x, ":shevach-orders" ) ) ), " ", count( $n );')" "7 7 14"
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

echo "abilities: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
