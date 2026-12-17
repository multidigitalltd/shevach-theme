#!/usr/bin/env bash
# Store features (phase 4) server checks against a LOCAL site: wishlist page caching and
# cookie handling, WhatsApp link, product label saving rules, live search visibility.
# Creates and deletes three temporary products.
# Needs the wishlist page set in Settings > Shevach and a product with ID $PRODUCT (default 27).
# Usage: tools/test-features.sh [BASE_URL]
set -uo pipefail
BASE="${1:-http://localhost:8080}"
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
PRODUCT="${PRODUCT:-27}"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}

WL=$($WP eval 'echo get_permalink( (int) get_option( "shevach_core_settings" )["wishlist_page"] );')
check "wishlist page configured"      "$([[ -n "$WL" ]] && echo yes)" "yes"
H=$(curl -s -D - -o /dev/null "$WL")
check "wishlist page: no-store"       "$(echo "$H" | grep -i '^cache-control' | grep -c no-store)" "1"
check "wishlist page: noindex header" "$(echo "$H" | grep -ci '^x-robots-tag: noindex')" "1"
check "wishlist page: noindex meta"   "$(curl -s "$WL" | grep -c "name='robots' content='[^']*noindex")" "1"
check "empty cookie: empty state"     "$(curl -s "$WL" | grep -c 'data-wishlist-empty>')" "1"
body=$(curl -s -b "shevach_wishlist=abc,${PRODUCT},-5,${PRODUCT},999999999,%3Cscript%3E" "$WL")
check "junk cookie: only the real product" "$(echo "$body" | grep -o 'data-wishlist="[0-9]*"' | sort -u | tr '\n' ' ')" "data-wishlist=\"${PRODUCT}\" "
check "junk cookie: nothing echoed"   "$(echo "$body" | grep -c '<script>\|999999999')" "0"
long=$(seq 1 500 | paste -sd, -)
check "500 IDs: still renders"        "$(curl -s -o /dev/null -w '%{http_code}' -b "shevach_wishlist=$long" "$WL")" "200"

home=$(curl -s "$BASE/")
check "catalogue page stays cacheable" "$(curl -s -D - -o /dev/null "$BASE/" | grep -i '^cache-control' | grep -c no-store)" "0"
check "heart buttons render neutral"  "$(echo "$home" | grep -c 'aria-pressed="true"')" "0"
check "wishlist script loads deferred" "$(echo "$home" | grep -c '<script[^>]* defer id="shevach-wishlist-js"')" "1"
check "WhatsApp link"                 "$(echo "$home" | grep -c 'class="wa-float" href="https://wa.me/[0-9]*?text=')" "1"
check "WhatsApp inside the footer"    "$(echo "$home" | tr -d '\n' | grep -o '<footer.*</footer>' | grep -c 'wa-float')" "1"

# Labels: saving needs the nonce and edit rights.
$WP post meta update "$PRODUCT" _shevach_label_en "Keep" >/dev/null
got=$($WP eval '
  $_POST = array( "_shevach_label_en" => "Hacked" );
  wp_set_current_user( 1 );
  \Shevach\Core\Store\Labels::save( $p = wc_get_product( '"$PRODUCT"' ) ); $p->save();
  echo get_post_meta( '"$PRODUCT"', "_shevach_label_en", true );')
check "label: no nonce -> not saved"  "$got" "Keep"
got=$($WP eval '
  wp_set_current_user( 0 );
  $_POST = array( "shevach_label_nonce" => wp_create_nonce( "shevach_label_nonce" . '"$PRODUCT"' ), "_shevach_label_en" => "Hacked" );
  \Shevach\Core\Store\Labels::save( $p = wc_get_product( '"$PRODUCT"' ) ); $p->save();
  echo get_post_meta( '"$PRODUCT"', "_shevach_label_en", true );')
check "label: no rights -> not saved" "$got" "Keep"
got=$($WP eval '
  wp_set_current_user( 1 );
  $_POST = array( "shevach_label_nonce" => wp_create_nonce( "shevach_label_nonce" . '"$PRODUCT"' ), "_shevach_label_en" => "<b>New</b> one that is far too long for a label", "_shevach_label_color" => "purple" );
  \Shevach\Core\Store\Labels::save( $p = wc_get_product( '"$PRODUCT"' ) ); $p->save();
  echo get_post_meta( '"$PRODUCT"', "_shevach_label_en", true ), "|", get_post_meta( '"$PRODUCT"', "_shevach_label_color", true );')
check "label: sanitized, 24 chars, unknown colour -> green" "$got" "New one that is far too |green"
$WP post meta update "$PRODUCT" _shevach_label_en "New" >/dev/null

# Live search suggestions: search-only products listed, catalogue-only and protected ones not,
# also for a logged-in request (the result is cached for everyone).
ids=$($WP eval '
  $ids = array();
  foreach ( array( array( "search", "" ), array( "catalog", "" ), array( "visible", "pw" ) ) as $c ) {
    $p = new WC_Product_Simple(); $p->set_name( "Zqxfeat " . $c[0] . ( $c[1] ? "-pw" : "" ) ); $p->set_regular_price( "5" );
    $p->set_status( "publish" ); $p->set_catalog_visibility( $c[0] ); $p->set_post_password( $c[1] ); $ids[] = $p->save();
  }
  echo implode( " ", $ids );')
check "search: anonymous" "$(curl -s "$BASE/wp-json/shevach/v1/search?q=zqxfeat" | python3 -c 'import json,sys;print(",".join(i["name"] for i in json.load(sys.stdin)["items"]))')" "Zqxfeat search"
got=$($WP eval 'wp_cache_flush(); wp_set_current_user( 1 ); $r = new WP_REST_Request( "GET", "/shevach/v1/search" ); $r->set_param( "q", "zqxfeat" ); echo implode( ",", array_column( rest_do_request( $r )->get_data()["items"], "name" ) );')
check "search: logged in (no protected products)" "$got" "Zqxfeat search"
for id in $ids; do $WP post delete "$id" --force >/dev/null; done

echo "== $pass passed, $fail failed"
[[ $fail -eq 0 ]]
