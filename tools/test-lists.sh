#!/usr/bin/env bash
# My lists and "Order again" (core/includes/store/class-lists.php): the account menu, a list
# saved from an order and from the cart, quantities, removing, adding a product found on the
# list's page, Enter never removing, the list to the cart, "Order again" keeping the cart,
# deleting; a stale form and another customer's order change nothing; the storage limits;
# axe on every state, EN and HE. Then "Downloads" is gone from My Account.
# LOCAL site only: the database is exported first and restored at the end.
# Usage: tools/test-lists.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ev() { $WP eval "$1" 2>/dev/null; }
L='\Shevach\Core\Store\Lists'

$WP option patch update shevach_core_settings he_public true >/dev/null 2>&1 || $WP option patch insert shevach_core_settings he_public true >/dev/null
$WP option patch update shevach_core_settings min_order 0 >/dev/null 2>&1 || $WP option patch insert shevach_core_settings min_order 0 >/dev/null
USER=customer-test
PASS=$(openssl rand -hex 16)
if $WP user get "$USER" --field=ID >/dev/null 2>&1; then
  $WP user update "$USER" --user_pass="$PASS" --skip-email >/dev/null
else
  $WP user create "$USER" customer-test@example.com --role=customer --first_name=Test --last_name=Customer --user_pass="$PASS" >/dev/null
fi
UID_=$($WP user get "$USER" --field=ID)
ev "delete_user_meta( $UID_, 'shevach_lists' );"

# The products: a simple one, a variation, and one to find by name.
VAR_PARENT=$(ev 'echo get_page_by_path( "japanese-sweet-potato", OBJECT, "product" )->ID;')
VAR=$(ev "echo wc_get_product( $VAR_PARENT )->get_children()[0];")
SIMPLE=$(ev 'echo get_page_by_path( "sliced-pineapple", OBJECT, "product" )->ID;')
FIND=$(ev 'echo get_page_by_path( "cut-up-carrots", OBJECT, "product" )->ID;')
# A completed order of the customer's, and another customer's processing order.
ORDER=$(ev "\$o = wc_create_order( array( 'customer_id' => $UID_ ) ); \$o->add_product( wc_get_product( $SIMPLE ), 2 ); \$o->add_product( wc_get_product( $VAR ), 1 ); \$o->calculate_totals(); \$o->set_status( 'completed' ); \$o->save(); echo \$o->get_id();")
OTHER=$(ev "\$o = wc_create_order(); \$o->add_product( wc_get_product( $SIMPLE ), 1 ); \$o->set_status( 'processing' ); \$o->save(); echo \$o->get_id();")

# Storage.
check "list URL with a trailing-slash permalink" "$(ev "echo wp_parse_url( $L::url( 'abcdefghij' ), PHP_URL_PATH );" | grep -o 'lists/abcdefghij/$')" "lists/abcdefghij/"
check "list URL with a no-slash permalink" "$(ev "add_filter( 'pre_option_permalink_structure', fn() => '/%postname%' ); global \$wp_rewrite; \$wp_rewrite->init(); echo wp_parse_url( $L::url( 'abcdefghij' ), PHP_URL_PATH );" | grep -o 'lists/abcdefghij$')" "lists/abcdefghij"
HE_WORD=$(ev 'global $wpdb; echo strtok( (string) $wpdb->get_var( "SELECT m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID = m.post_id WHERE m.meta_key = \"_shevach_he_title\" AND m.meta_value <> \"\" AND p.post_status = \"publish\" AND p.post_type = \"product\" LIMIT 1" ), " " );')
check "find by the Hebrew name too" "$(W="$HE_WORD" ev 'echo count( \Shevach\Core\Store\Lists::find( (string) getenv( "W" ) ) ) > 0 ? "found" : "none";')" "found"
check "order items: 2 lines" "$(ev "echo count( $L::order_items( wc_get_order( $ORDER ) ) );")" "2"
check "the variation keeps its option" "$(ev "echo json_encode( $L::order_items( wc_get_order( $ORDER ) )[1]['a'] );")" "{\"attribute_pa_sizes\":\"kg\"}"
check "a bad item is dropped" "$(ev "var_export( $L::item( array( 'p' => 0, 'q' => 1 ) ) ); var_export( $L::item( array( 'p' => 5, 'q' => 0 ) ) );")" "NULLNULL"
check "quantity is capped" "$(ev "echo $L::item( array( 'p' => 5, 'q' => 5000 ) )['q'];")" "999"
check "the same product adds up" "$(ev "\$id = $L::put( $UID_, '', 'x', array( array( 'p' => $SIMPLE, 'q' => 1 ), array( 'p' => $SIMPLE, 'q' => 2 ) ) ); echo $L::get( $UID_, \$id )['items'][0]['q']; $L::delete( $UID_, \$id );")" "3"
check "a name is plain text, 60 at most" "$(ev "\$id = $L::put( $UID_, '', '<b>'.str_repeat( 'א', 80 ).'</b>', array() ); \$n = $L::get( $UID_, \$id )['name']; echo mb_strlen( \$n ), strpos( \$n, '<' ) === false ? 'clean' : 'tags'; $L::delete( $UID_, \$id );")" "60clean"
check "20 lists at most" "$(ev "for ( \$i = 0; \$i < 21; \$i++ ) { \$last = $L::put( $UID_, '', 'l'.\$i, array() ); } echo count( $L::all( $UID_ ) ), '' === \$last ? ' refused' : ' saved'; delete_user_meta( $UID_, 'shevach_lists' );")" "20 refused"
check "a stored list that is not ours is ignored" "$(ev "update_user_meta( $UID_, 'shevach_lists', array( 'BAD id' => array( 'name' => 'x' ), 'abcdefghij' => 'x' ) ); echo count( $L::all( $UID_ ) ); delete_user_meta( $UID_, 'shevach_lists' );")" "0"
check "order again: completed and processing" "$(ev 'echo implode( ",", apply_filters( "woocommerce_valid_order_statuses_for_order_again", array( "completed" ) ) );')" "completed,processing"
check "order again keeps the cart" "$(ev 'var_export( apply_filters( "woocommerce_empty_cart_when_order_again", true ) );')" "false"
check "menu: My lists after Orders, no Downloads" "$(ev "wp_set_current_user( $UID_ ); echo implode( ',', array_keys( wc_get_account_menu_items() ) );")" "dashboard,orders,lists,edit-address,edit-account,customer-logout"
check "downloads redirects to the account" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE/my-account/downloads/")" "301 $BASE/my-account/"
check "lists page needs a login" "$(curl -s "$BASE/my-account/lists/" | grep -c 'name="username"')" "1"

SHEVACH_TEST_USER="$USER" SHEVACH_TEST_PASS="$PASS" SHEVACH_WP="$WP" \
  node tools/browser/test-lists.js "$BASE" "$ORDER" "$OTHER" "$SIMPLE" "$VAR" "$FIND" | tee "$TMP/browser.txt" | grep -E "^FAIL|passed"
grep -q " 0 failed" "$TMP/browser.txt" || fail=$((fail+1))

echo "lists: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
