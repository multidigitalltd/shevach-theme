#!/usr/bin/env bash
# Cart / checkout / my account built with Elementor + Woodmart widgets (as on the live site):
# the theme shows WooCommerce's own forms instead, and changes nothing stored.
# Backs up the DB first and restores it at the end.
# Usage: tools/test-wc-pages.sh [BASE_URL]
set -u
BASE="${1:-http://localhost:8080}"
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
TMP="$(mktemp -d)"
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS  $1"; }
bad() { fail=$((fail+1)); echo "FAIL  $1"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; return 1; fi; }
$WP db export "$TMP/before.sql" --quiet || { echo "DB backup failed"; exit 1; }
restore() { $WP db import "$TMP/before.sql" --quiet && $WP cache flush --quiet && echo "DB restored."; rm -rf "$TMP"; }
trap restore EXIT

BUILDER='<link rel="stylesheet" id="wd-info-box-rtl-css" href="/wp-content/themes/woodmart/css/parts/el-info-box-rtl.css" /><div class="elementor elementor-10 WOODMART-LAYOUT"><div class="wd-info-box">Step 1</div><form action="https://shevachfruitstore.shop/cart-2/" method="post"><a href="https://shevachfruitstore.shop/checkout/" class="checkout-button">Proceed</a></form></div>'
for page in checkout cart myaccount; do
  $WP eval '$id = wc_get_page_id("'$page'"); global $wpdb;
    $wpdb->update( $wpdb->posts, array( "post_content" => '"'$BUILDER'"' ), array( "ID" => $id ) ); clean_post_cache( $id );
    update_post_meta( $id, "_wp_page_template", "elementor_header_footer" );
    update_post_meta( $id, "_elementor_edit_mode", "builder" );
    update_post_meta( $id, "_elementor_data", "[]" );'
done
CHECKOUT=$($WP eval 'echo get_permalink( wc_get_page_id("checkout") );')
CART=$($WP eval 'echo get_permalink( wc_get_page_id("cart") );')
ACCOUNT=$($WP eval 'echo get_permalink( wc_get_page_id("myaccount") );')
PRODUCT=$($WP eval '$p = wc_get_products( array( "type" => "simple", "status" => "publish", "stock_status" => "instock", "limit" => 1, "return" => "ids" ) ); echo $p[0] ?? 0;')

# A visitor with one product in the cart (local site only), under the minimum order: none here.
$WP eval '$s = (array) get_option( "shevach_core_settings" ); $s["min_order"] = 0; update_option( "shevach_core_settings", $s );'
J="$TMP/jar.txt"
curl -s -c "$J" -b "$J" -o /dev/null "$BASE/?add-to-cart=$PRODUCT"
curl -s -c "$J" -b "$J" "$CART" -o "$TMP/cart.html"
curl -s -c "$J" -b "$J" "$CHECKOUT" -o "$TMP/checkout.html"
curl -s "$ACCOUNT" -o "$TMP/account.html"

check "checkout: WooCommerce's form"           "grep -q 'name=\"checkout\"' '$TMP/checkout.html'"
check "checkout: billing fields"               "grep -q 'billing_first_name' '$TMP/checkout.html'"
check "checkout: no builder layout"            "! grep -q 'WOODMART-LAYOUT' '$TMP/checkout.html'"
check "checkout: no old theme CSS"             "! grep -q 'themes/woodmart' '$TMP/checkout.html'"
check "checkout: this theme's checkout CSS"    "grep -q 'shevach-checkout-css' '$TMP/checkout.html'"
check "cart: WooCommerce's cart with the item" "grep -q 'woocommerce-cart-form' '$TMP/cart.html'"
check "cart: no builder layout"                "! grep -q 'WOODMART-LAYOUT' '$TMP/cart.html'"
check "cart: no link to the old domain"        "! grep -q 'shevachfruitstore.shop' '$TMP/cart.html'"
check "cart: checkout button to this site"     "grep -o 'href=\"[^\"]*\" class=\"checkout-button' '$TMP/cart.html' | grep -q '$CHECKOUT'"
check "checkout: no link to the old domain"    "! grep -q 'shevachfruitstore.shop' '$TMP/checkout.html'"
check "account: login form"                    "grep -q 'woocommerce-form-login' '$TMP/account.html'"
check "account: no builder layout"             "! grep -q 'WOODMART-LAYOUT' '$TMP/account.html'"
check "stored content unchanged"               "$WP eval 'echo get_post_field(\"post_content\", wc_get_page_id(\"checkout\"));' | grep -q WOODMART-LAYOUT"
check "stored template unchanged (admin view)" "[ \"\$($WP eval 'set_current_screen(\"edit-page\"); echo get_post_meta( wc_get_page_id(\"checkout\"), \"_wp_page_template\", true );')\" = elementor_header_footer ]"

# Hebrew: the copies' builder layout (moved into _shevach_he_content by the transfer) gives way too.
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
for page in checkout cart myaccount; do
  $WP eval 'update_post_meta( wc_get_page_id("'$page'"), "_shevach_he_content", wp_slash( '"'$BUILDER'"' ) );'
done
HE_CHECKOUT=$($WP eval 'echo \Shevach\Core\I18n\Language::run_in( "he", fn() => get_permalink( wc_get_page_id("checkout") ) );')
HE_CART=$($WP eval 'echo \Shevach\Core\I18n\Language::run_in( "he", fn() => get_permalink( wc_get_page_id("cart") ) );')
curl -s -c "$J" -b "$J" "$HE_CART" -o "$TMP/he-cart.html"
curl -s -c "$J" -b "$J" "$HE_CHECKOUT" -o "$TMP/he-checkout.html"
check "he: cart URL under /he/"                "echo '$HE_CART' | grep -q '/he/'"
check "he: WooCommerce's cart with the item"   "grep -q 'woocommerce-cart-form' '$TMP/he-cart.html'"
check "he: cart without builder layout"        "! grep -q 'WOODMART-LAYOUT' '$TMP/he-cart.html'"
check "he: checkout form"                      "grep -q 'name=\"checkout\"' '$TMP/he-checkout.html'"
check "he: checkout without builder layout"    "! grep -q 'WOODMART-LAYOUT' '$TMP/he-checkout.html'"
check "he: checkout without the old domain"    "! grep -q 'shevachfruitstore.shop' '$TMP/he-checkout.html'"

echo
echo "wc-pages: $pass passed, $fail failed"
[ $fail = 0 ]
