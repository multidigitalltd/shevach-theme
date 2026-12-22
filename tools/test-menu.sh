#!/usr/bin/env bash
# The categories menu (1.9.8-1.9.9) against a LOCAL site: the old site's "All Categories" menu
# is built and put in the "Categories menu" location once (a menu chosen by hand is kept), the
# rail and the off-canvas menu follow a menu's order and grouping, Hebrew shows Hebrew names,
# edits show at once, and without a menu the category tree is used. Creates temporary menus
# and puts the locations back as they were.
# Usage: tools/test-menu.sh [BASE_URL]
set -uo pipefail
BASE="${1:-http://localhost:8080}"
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}
term() { $WP term get product_cat "$1" --by=slug --field=term_id; }
rail() { curl -s "$1" | grep -o 'class="rail__link"[^>]*data-tip="[^"]*"' | sed 's/.*data-tip="//; s/"$//' | paste -sd'|' -; }
subs() { curl -s "$1" | tr '\n' ' ' | grep -o 'id="oc-sub-0"[^§]*' | sed 's#</ul>.*##' | grep -o '<a [^>]*>[^<]*<img[^>]*>[^<]*\|<a [^>]*>[^<]*' | sed 's/<[^>]*>//g; s/^[[:space:]]*//; s/[[:space:]]*$//' | paste -sd'|' -; }
he_public() { $WP option patch update shevach_core_settings he_public "$1" --format=json >/dev/null; }

LOC_BEFORE=$($WP eval 'echo wp_json_encode( get_nav_menu_locations() );')
CHECKED_BEFORE=$($WP option get shevach_theme_categories_menu_built 2>/dev/null || true)
cleanup() {
  LOC="$LOC_BEFORE" $WP eval 'set_theme_mod( "nav_menu_locations", json_decode( getenv( "LOC" ), true ) ); shevach_theme_flush_category_tree();'
  for m in "Test old categories" "Test small menu" "Test no shop all" "Shevach categories (EN)"; do $WP menu delete "$m" >/dev/null 2>&1; done
  if [ -n "$CHECKED_BEFORE" ]; then $WP option update shevach_theme_categories_menu_built "$CHECKED_BEFORE" >/dev/null; else $WP option delete shevach_theme_categories_menu_built >/dev/null 2>&1; fi
  he_public false
}
trap cleanup EXIT

# No menu in the location: every category with products, as before.
$WP eval '$l = get_nav_menu_locations(); unset( $l["categories"], $l["categories_he"] ); set_theme_mod( "nav_menu_locations", $l ); shevach_theme_flush_category_tree();'
check "no menu: rail from the category tree" "$([ -n "$(rail "$BASE/")" ] && echo yes)" "yes"

# Built and put in the location once, from an admin screen (not a visit).
$WP menu delete "Shevach categories (EN)" >/dev/null 2>&1
$WP option delete shevach_theme_categories_menu_built >/dev/null 2>&1
curl -s -o /dev/null "$BASE/"
check "a visit does not build the menu" "$($WP option get shevach_theme_categories_menu_built 2>/dev/null || echo none)" "none"
$WP eval 'wp_set_current_user( 1 ); shevach_theme_adopt_categories_menu();'
BUILT=$($WP eval 'echo get_nav_menu_locations()["categories"] ?? 0;')
check "the old menu is built and placed" "$($WP eval 'echo wp_get_nav_menu_object( '"${BUILT:-0}"' )->name ?? "";')" "Shevach categories (EN)"
check "built menu: the old order" "$(rail "$BASE/")" "Fruit|Vegetables|Shabbos|Platters|Groceries &amp; Drinks|Dairy &amp; Eggs|Deli &amp; Meat|Acai, Sushi, Salads &amp; More|Freezer"
check "built menu: the old Fruit group" "$(subs "$BASE/")" "Shop All Fruit|Fresh Fruit|Cut Up &amp; Washed Fruit|Dried Fruit|Frozen Fruit|Fruit Platters"
check "built menu: 38 items (9 groups, 29 links)" "$($WP menu item list "$BUILT" --format=count)" "38"
$WP eval 'wp_set_current_user( 1 ); delete_option( "shevach_theme_categories_menu_built" ); shevach_theme_adopt_categories_menu();'
check "built only once" "$($WP menu list --format=csv --fields=name | grep -c '^"\?Shevach categories (EN)"\?$')" "1"

# Any menu in the location: its order and grouping (a small menu and an old-style one).
SMALL=$($WP menu create "Test small menu" --porcelain)
for s in fruit vegetables shabbos platters; do $WP menu item add-term "$SMALL" product_cat "$(term $s)" >/dev/null; done
M=$($WP menu create "Test old categories" --porcelain)
add() { $WP menu item add-term "$M" product_cat "$(term "$1")" ${3:+--parent-id=$3} ${2:+--title="$2"} --porcelain; }
F=$(add fruit); add fruit "Shop All Fruit" "$F" >/dev/null; add fresh-fruit-fruit "" "$F" >/dev/null; add fruit-platters "" "$F" >/dev/null
V=$(add vegetables); add vegetables "Shop All Vegetables" "$V" >/dev/null; add fresh-vegetables "" "$V" >/dev/null
P=$(add platters); add fruit-platters "" "$P" >/dev/null; add vegetable-platters "" "$P" >/dev/null
for s in shabbos baking-pantry-basics dairy-eggs deli-meat acai-sushi-salads freezer; do add "$s" >/dev/null; done
# A third level goes under its top-level item.
DEEP=$($WP menu item list "$M" --fields=db_id,title --format=csv | grep ',"\?Fresh Vegetables"\?$' | cut -d, -f1)
add cut-vegetables "" "$DEEP" >/dev/null
$WP eval 'set_theme_mod( "nav_menu_locations", array_merge( get_nav_menu_locations(), array( "categories" => '"$M"' ) ) );'

EXPECTED="Fruit|Vegetables|Platters|Shabbos|Groceries &amp; Drinks|Dairy &amp; Eggs|Deli &amp; Meat|Acai, Sushi, Salads &amp; More|Freezer"
check "rail: the menu's order"            "$(rail "$BASE/")" "$EXPECTED"
check "menu: subitems in order, third level flattened" "$(subs "$BASE/")" "Shop All Fruit|Fresh Fruit|Fruit Platters"
check "menu: third level under its top item" "$(curl -s "$BASE/" | tr '\n' ' ' | grep -o 'id="oc-sub-1"[^§]*' | sed 's#</ul>.*##' | grep -c 'Cut Up &amp; Washed Vegetables')" "1"
check "same category in two groups"       "$(curl -s "$BASE/" | grep -o 'oc-cats__sub' | wc -l | tr -d ' ')" "3"

# Hebrew: Hebrew names from the categories; "Shop All" in Hebrew.
he_public true
HE_SUBS=$(subs "$BASE/he/")
check "Hebrew: category names in Hebrew"  "$(echo "$HE_SUBS" | grep -c 'Fresh Fruit')" "0"
check "Hebrew: Shop All in Hebrew"        "$(echo "$HE_SUBS" | cut -d'|' -f1 | grep -c '^כל המוצרים ב')" "1"
check "Hebrew: rail in the same order"    "$(rail "$BASE/he/" | tr '|' '\n' | wc -l | tr -d ' ')" "9"
he_public false

# Editing the menu shows at once; the adoption never runs twice.
$WP menu item delete "$($WP menu item list "$M" --fields=db_id,title --format=csv | grep ',"\?Freezer"\?$' | cut -d, -f1)" >/dev/null
check "a removed item leaves at once"     "$(rail "$BASE/" | grep -c Freezer)" "0"
$WP eval 'set_theme_mod( "nav_menu_locations", array_merge( get_nav_menu_locations(), array( "categories" => '"$SMALL"' ) ) );'
check "a menu chosen by hand shows at once" "$(rail "$BASE/")" "Fruit|Vegetables|Shabbos|Platters"
$WP eval 'wp_set_current_user( 1 ); shevach_theme_adopt_categories_menu();'
check "a menu chosen by hand is kept"     "$($WP eval 'echo get_nav_menu_locations()["categories"];')" "$SMALL"

# A menu without "Shop All" items (as chosen on the live site): each group gets one first.
N=$($WP menu create "Test no shop all" --porcelain)
NF=$($WP menu item add-term "$N" product_cat "$(term fruit)" --porcelain)
for s in fresh-fruit-fruit dried-fruit; do $WP menu item add-term "$N" product_cat "$(term $s)" --parent-id="$NF" >/dev/null; done
$WP menu item add-term "$N" product_cat "$(term freezer)" >/dev/null
$WP eval 'set_theme_mod( "nav_menu_locations", array_merge( get_nav_menu_locations(), array( "categories" => '"$N"' ) ) );'
check "no Shop All in the menu: added first in each group" "$(subs "$BASE/")" "Shop All Fruit|Fresh Fruit|Dried Fruit"
check "a group without subitems gets none"  "$(curl -s "$BASE/" | grep -o 'oc-cats__sub' | wc -l | tr -d ' ')" "1"
check "the added link goes to the category" "$(curl -s "$BASE/" | tr '\n' ' ' | grep -o 'id="oc-sub-0"[^§]*' | sed 's#</ul>.*##' | grep -o 'href="[^"]*"' | head -1)" "href=\"$BASE/product-category/fruit/\""
he_public true
check "Hebrew: the added link in Hebrew"    "$(subs "$BASE/he/" | cut -d'|' -f1 | grep -c '^כל המוצרים ב')" "1"
he_public false

echo "== $pass passed, $fail failed"
[ "$fail" -eq 0 ]
