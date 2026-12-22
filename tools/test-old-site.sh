#!/usr/bin/env bash
# Differences from the old site fixed in 1.9.11, against a LOCAL site: the homepage product rails
# follow the category page's order, the store pages' titles follow the visitor's language (the
# cart page is named in Hebrew on the live site) and are hidden where the old site showed none,
# and the Fruit card under "Popular Categories" links to Dried Fruit once (a hand choice is kept).
# Puts the homepage data and the settings back as they were.
# Usage: tools/test-old-site.sh [BASE_URL]
set -uo pipefail
BASE="${1:-http://localhost:8080}"
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}
he_public() { $WP option patch update shevach_core_settings he_public "$1" --format=json >/dev/null; }
HOME_BEFORE=$($WP option get shevach_home --format=json)
FIX_BEFORE=$($WP option get shevach_theme_home_dried_fruit 2>/dev/null || true)
CART=$($WP eval 'echo wc_get_page_id( "cart" );')
CART_TITLE=$($WP post get "$CART" --field=post_title)
cleanup() {
  printf '%s' "$HOME_BEFORE" | $WP option update shevach_home --format=json >/dev/null
  if [ -n "$FIX_BEFORE" ]; then $WP option update shevach_theme_home_dried_fruit "$FIX_BEFORE" >/dev/null; else $WP option delete shevach_theme_home_dried_fruit >/dev/null 2>&1; fi
  $WP post update "$CART" --post_title="$CART_TITLE" >/dev/null
  he_public false
}
trap cleanup EXIT

# ---- Homepage rails: the category page's order (products not placed yet last) ----
FRUIT=$($WP term get product_cat fruit --by=slug --field=term_id)
# Two products placed in the manual order for the test (the last two of the list), then put back.
bump() { $WP eval "update_option( 'shevach_products_version', (string) microtime( true ) );" >/dev/null; }
ALL=$($WP eval "echo implode( ' ', shevach_theme_category_product_ids( $FRUIT, 200 ) );")
read -r -a IDS <<< "$ALL"
A=${IDS[${#IDS[@]}-1]}; B=${IDS[${#IDS[@]}-2]}
A_BEFORE=$($WP post get "$A" --field=menu_order); B_BEFORE=$($WP post get "$B" --field=menu_order)
$WP eval "wp_update_post( array( 'ID' => $A, 'menu_order' => 1 ) ); wp_update_post( array( 'ID' => $B, 'menu_order' => 2 ) );" >/dev/null
bump
rail=$($WP eval "echo implode( ',', shevach_theme_category_product_ids( $FRUIT, 200 ) );")
page=$(for n in 1 2 3 4 5; do curl -s "$BASE/product-category/fruit/page/$n/" | grep -o 'data-wishlist="[0-9]*"' | grep -o '[0-9]*'; done | awk '!seen[$0]++' | paste -sd, -)
check "rails: same order as the category page" "$rail" "$page"
check "rails: placed products first, in their order; the others after them" "$(echo "$rail" | cut -d, -f1-2)" "$A,$B"
$WP eval "wp_update_post( array( 'ID' => $A, 'menu_order' => $A_BEFORE ) ); wp_update_post( array( 'ID' => $B, 'menu_order' => $B_BEFORE ) );" >/dev/null
bump

# ---- Store page titles in the visitor's language ----
$WP post update "$CART" --post_title="סל קניות" >/dev/null
he_public true
CART_EN=$($WP eval 'echo get_permalink( wc_get_page_id( "cart" ) );')
ACCOUNT_EN=$($WP eval 'echo get_permalink( wc_get_page_id( "myaccount" ) );')
he_url() { curl -s "$1" | grep -o '<link rel="alternate" hreflang="he" href="[^"]*"' | sed 's/.*href="//; s/"$//'; }
h1() { curl -s "$1" | grep -o '<h1[^>]*>[^<]*' | head -1; }
title() { curl -s "$1" | grep -o '<title>[^<]*' | sed 's/<title>//; s/ &#8211;.*//; s/ - .*//'; }
check "cart (EN): English heading although the page is named in Hebrew" "$(h1 "$CART_EN" | sed 's/.*>//')" "Cart"
check "cart (EN): browser title in English" "$(title "$CART_EN")" "Cart"
check "cart: heading for screen readers only, as the old site showed none" "$(h1 "$CART_EN" | grep -c screen-reader-text)" "1"
CART_HE=$(he_url "$CART_EN")
check "cart (HE): Hebrew heading" "$(h1 "$CART_HE" | sed 's/.*>//')" "סל קניות"
check "my account (EN): English heading" "$(h1 "$ACCOUNT_EN" | sed 's/.*>//')" "My account"
check "my account: login page heading for screen readers only" "$(h1 "$ACCOUNT_EN" | grep -c screen-reader-text)" "1"
ACCOUNT_HE=$(he_url "$ACCOUNT_EN")
check "my account (HE): Hebrew heading" "$(h1 "$ACCOUNT_HE" | sed 's/.*>//')" "החשבון שלי"
check "other pages keep their own title" "$($WP eval 'echo shevach_theme_store_page_title( (int) get_option( "page_on_front" ) );')" ""

# ---- Popular Categories: the Fruit card's third link ----
NUTS=$($WP term get product_cat fresh-fruits-and-nuts --by=slug --field=term_id)
DRIED=$($WP term get product_cat dried-fruit --by=slug --field=term_id)
OTHER=$($WP term get product_cat frozen-vegetables --by=slug --field=term_id)
set_link3() { $WP eval "\$d = get_option( 'shevach_home' ); foreach ( \$d['popular']['items'] as \$i => \$it ) { if ( (int) \$it['term'] === $FRUIT ) { \$d['popular']['items'][ \$i ]['link3'] = $1; } } update_option( 'shevach_home', \$d );" >/dev/null; }
link3() { $WP eval "\$d = get_option( 'shevach_home' ); foreach ( \$d['popular']['items'] as \$it ) { if ( (int) \$it['term'] === $FRUIT ) { echo (int) \$it['link3']; } }"; }
set_link3 "$NUTS"; $WP option delete shevach_theme_home_dried_fruit >/dev/null 2>&1
$WP eval 'shevach_theme_fix_home_dried_fruit();' >/dev/null
check "popular: the Fruit card links to Dried Fruit" "$(link3)" "$DRIED"
check "popular: the homepage shows the Dried Fruit link" "$(curl -s "$BASE/?x=$RANDOM" | tr '\n' ' ' | grep -o 'class="popular__grid".\{0,4000\}' | grep -c 'product-category/fruit/dried-fruit/')" "1"
set_link3 "$NUTS"
$WP eval 'shevach_theme_fix_home_dried_fruit();' >/dev/null
check "popular: done once only" "$(link3)" "$NUTS"
set_link3 "$OTHER"; $WP option delete shevach_theme_home_dried_fruit >/dev/null 2>&1
$WP eval 'shevach_theme_fix_home_dried_fruit();' >/dev/null
check "popular: a link chosen by hand is kept" "$(link3)" "$OTHER"

echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
