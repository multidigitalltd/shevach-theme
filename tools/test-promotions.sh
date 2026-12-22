#!/usr/bin/env bash
# Promotions page (page-templates/promotions.php) against a LOCAL site: empty state, the
# products on sale across two pages, sorting, catalog visibility, the promotions category,
# Hebrew, the LiteSpeed purge.
# Puts 50 simple products and one variation on sale for the run (only products with no sale
# price) and takes the sale prices off again; opens the Hebrew site for the run and closes it.
# Most checks run with the promotions category turned off (theme setting
# shevach_promotions_category), so the counts are exact; the setting is put back at the end.
# Needs the promotions page (wp shevach-theme import). Usage: tools/test-promotions.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}
ids_in() { grep -o '<li class="[^"]*products__item[^"]*"' | grep -o ' post-[0-9]*' | tr -dc '0-9\n' | sed '/^$/d'; }

PAGE=$($WP eval 'echo shevach_theme_promotions_page();')
check "promotions page exists" "$([[ "$PAGE" -gt 0 ]] && echo yes)" "yes"
[[ "$PAGE" -gt 0 ]] || { echo "== $pass passed, $fail failed"; exit 1; }
URL=$($WP eval "echo get_permalink( $PAGE );")
CAT_MOD=$($WP eval '$m = (array) get_theme_mods(); echo array_key_exists( "shevach_promotions_category", $m ) ? "set:" . $m["shevach_promotions_category"] : "unset";')
$WP theme mod set shevach_promotions_category "" >/dev/null
ON_SALE=$($WP eval 'echo count( wc_get_product_ids_on_sale() );')
if [[ "$ON_SALE" == 0 ]]; then
  body=$(curl -s "$URL")
  check "nothing on sale: empty state"      "$(echo "$body" | grep -c 'class="empty-state"')" "1"
  check "nothing on sale: link to the shop" "$(echo "$body" | grep -c "class=\"button\" href=\"$BASE/shop/\"")" "1"
  check "nothing on sale: no sorting"       "$(echo "$body" | grep -c 'woocommerce-ordering')" "0"
else
  echo "NOTE  $ON_SALE products already on sale: empty state not checked"
fi

# Put products on sale, remembering exactly what changed.
STATE=$(mktemp)
$WP eval '
  $ids = wc_get_products( array( "status" => "publish", "type" => "simple", "stock_status" => "instock", "visibility" => "catalog", "limit" => 50, "orderby" => "ID", "order" => "ASC", "return" => "ids", "meta_query" => array( array( "key" => "_sale_price", "value" => "", "compare" => "=" ) ) ) );
  $made = array( "simple" => array(), "variation" => 0, "parent" => 0 );
  foreach ( $ids as $id ) {
    $p = wc_get_product( $id );
    if ( (float) $p->get_regular_price() <= 0 ) { continue; }
    $p->set_sale_price( wc_format_decimal( (float) $p->get_regular_price() * ( 0.5 + ( $id % 40 ) / 100 ), 2 ) );
    $p->save();
    $made["simple"][] = $id;
  }
  foreach ( wc_get_products( array( "status" => "publish", "type" => "variable", "limit" => 10, "return" => "objects" ) ) as $parent ) {
    foreach ( $parent->get_children() as $vid ) {
      $v = wc_get_product( $vid );
      if ( $v && "" === $v->get_sale_price() && (float) $v->get_regular_price() > 0 && $v->is_in_stock() ) {
        $v->set_sale_price( wc_format_decimal( (float) $v->get_regular_price() * 0.7, 2 ) );
        $v->save();
        $made["variation"] = $vid;
        $made["parent"]    = $parent->get_id();
        break 2;
      }
    }
  }
  echo wp_json_encode( $made );
' > "$STATE"
HIDDEN=""; HIDDEN_WAS=""
restore() {
  if [[ -n "$HIDDEN_WAS" ]]; then # interrupted while a product was hidden
    VIS="$HIDDEN_WAS" $WP eval "\$p = wc_get_product( $HIDDEN ); \$p->set_catalog_visibility( getenv( 'VIS' ) ); \$p->save();" >/dev/null
  fi
  STATE="$STATE" $WP eval '
    $made = json_decode( (string) file_get_contents( getenv( "STATE" ) ), true );
    foreach ( array_merge( (array) ( $made["simple"] ?? array() ), array( (int) ( $made["variation"] ?? 0 ) ) ) as $id ) {
      $p = $id ? wc_get_product( $id ) : null;
      if ( $p ) { $p->set_sale_price( "" ); $p->save(); }
    }
  ' >/dev/null
  rm -f "$STATE"
  if [[ "$CAT_MOD" == set:* ]]; then $WP theme mod set shevach_promotions_category "${CAT_MOD#set:}" >/dev/null; else $WP theme mod remove shevach_promotions_category >/dev/null; fi
  $WP option patch update shevach_core_settings he_public false --format=json >/dev/null
}
trap restore EXIT

SIMPLE=$(php -r '$m = json_decode( file_get_contents( $argv[1] ), true ); echo implode( "\n", $m["simple"] );' "$STATE")
PARENT=$(php -r '$m = json_decode( file_get_contents( $argv[1] ), true ); echo $m["parent"];' "$STATE")
WANT=$(printf '%s\n%s\n' "$SIMPLE" "$PARENT" | sed '/^0\?$/d' | sort -n)
COUNT=$(echo "$WANT" | wc -l)
check "test data: 50 simple products and a variable one on sale" "$COUNT" "51"

p1=$(curl -s "$URL"); p2=$(curl -s "${URL}page/2/")
check "page 1: 48 products"                  "$(echo "$p1" | ids_in | wc -l)" "48"
check "page 2: the other 3"                  "$(echo "$p2" | ids_in | wc -l)" "3"
check "both pages: exactly the products on sale" "$(printf '%s\n%s\n' "$(echo "$p1" | ids_in)" "$(echo "$p2" | ids_in)" | sort -n | tr '\n' ' ')" "$(echo "$WANT" | tr '\n' ' ')"
check "variable product listed (sale on one variation)" "$(echo "$p1$p2" | ids_in | grep -cx "$PARENT")" "1"
check "page 3: 404"                          "$(curl -s -o /dev/null -w '%{http_code}' "${URL}page/3/")" "404"
check "pagination links to page 2"           "$([ "$(echo "$p1" | grep -c "href=\"${URL}page/2/\"")" -ge 1 ] && echo yes)" "yes"
check "sale label on every card"             "$(echo "$p1" | grep -o 'product-label--sale' | wc -l)" "48"
check "one h1: the page title"               "$(echo "$p1" | grep -o '<h1[^>]*>.*</h1>' | sed 's/<[^>]*>//g' | xargs)" "Promotions"
check "breadcrumb"                           "$(echo "$p1" | grep -c '<nav class="breadcrumb"')" "1"
check "shop styles and sorting script"       "$(echo "$p1" | grep -o "id=.shevach-shop-\(css\|js\)[\"']" | sort -u | wc -l)" "2"
check "wishlist hearts work (script + icon)"  "$(echo "$p1" | grep -o 'id="shevach-wishlist-js"\|id="shevach-heart"' | sort -u | wc -l)" "2"
check "full width: no filters column" "$(echo "$p1" | grep -c 'class="shop-layout shop-layout--full"')" "1"
check "sorting form"                         "$(echo "$p1" | grep -c '<form class="woocommerce-ordering"')" "1"

# Sorting by price, by the price WooCommerce sorts by (lookup table, as in the shop).
sorted() { # orderby -> "yes" when the listed prices are in order
  local ids; ids=$( (curl -s "$URL?orderby=$1"; curl -s "${URL}page/2/?orderby=$1") | ids_in | paste -sd,)
  IDS="$ids" ORDER="$1" $WP eval '
    global $wpdb;
    $asc    = "price" === getenv( "ORDER" );
    $column = $asc ? "min_price" : "max_price"; // What WooCommerce sorts by (variable: cheapest / dearest variation).
    $prices = array_map( static fn( $id ) => (float) $wpdb->get_var( $wpdb->prepare( "SELECT {$column} FROM {$wpdb->wc_product_meta_lookup} WHERE product_id = %d", (int) $id ) ), explode( ",", (string) getenv( "IDS" ) ) );
    $want = $prices; $asc ? sort( $want ) : rsort( $want );
    echo $prices === $want && count( $prices ) === 51 ? "yes" : "no";
  ' 
}
check "sorting: price low to high" "$(sorted price)" "yes"
check "sorting: price high to low" "$(sorted price-desc)" "yes"
check "sorting: unknown value is harmless" "$(curl -s -o /dev/null -w '%{http_code}' "$URL?orderby=%3Cscript%3E")" "200"

# A product hidden from the catalog stays hidden here too.
HIDDEN=$(echo "$SIMPLE" | head -1)
HIDDEN_WAS=$($WP eval "echo wc_get_product( $HIDDEN )->get_catalog_visibility();")
$WP eval "\$p = wc_get_product( $HIDDEN ); \$p->set_catalog_visibility( 'hidden' ); \$p->save();" >/dev/null
hp1=$(curl -s "$URL" | ids_in); hp2=$(curl -s "${URL}page/2/" | ids_in)
check "hidden product left out"                 "$(printf '%s\n%s\n' "$hp1" "$hp2" | grep -cx "$HIDDEN")" "0"
check "hidden product: page 1 still full, 50 in all" "$(echo "$hp1" | wc -l) $(printf '%s\n%s\n' "$hp1" "$hp2" | sed '/^$/d' | wc -l)" "48 50"
VIS="$HIDDEN_WAS" $WP eval "\$p = wc_get_product( $HIDDEN ); \$p->set_catalog_visibility( getenv( 'VIS' ) ); \$p->save();" >/dev/null
HIDDEN_WAS=""

# LiteSpeed Cache is asked to refresh the page when a product on it changes, and only then
# (every order saves its products for the stock). One process per case: one purge per request.
purges() { # PHP run with the purge hook watched; prints the purged IDs
  $WP eval "\$seen = array(); add_action( 'litespeed_purge_post', static function ( \$id ) use ( &\$seen ) { \$seen[] = (int) \$id; } ); $1 echo implode( ',', \$seen );"
}
check "sale product saved: page purge requested (once)" "$(purges "\$p = wc_get_product( $HIDDEN ); \$p->save(); \$p->save();")" "$PAGE"
check "sale end: page purge requested"                  "$(purges "do_action( 'wc_after_products_ending_sales', array( $HIDDEN ) );")" "$PAGE"
PLAIN=$($WP eval '$s = get_term_by( "slug", "sale", "product_cat" ); foreach ( wc_get_products( array( "status" => "publish", "type" => "simple", "limit" => 50 ) ) as $p ) { if ( ! $p->is_on_sale( "edit" ) && ( ! $s || ! has_term( $s->term_id, "product_cat", $p->get_id() ) ) ) { echo $p->get_id(); break; } }')
check "product off the page saved (as an order does): no purge" "$(purges "\$p = wc_get_product( $PLAIN ); \$p->save();")" ""
SALE_WAS=$($WP eval "echo wc_get_product( $HIDDEN )->get_sale_price( 'edit' );")
check "sale price removed: page purge requested"        "$(purges "\$p = wc_get_product( $HIDDEN ); \$p->set_sale_price( '' ); \$p->save();")" "$PAGE"
SALE="$SALE_WAS" $WP eval "\$p = wc_get_product( $HIDDEN ); \$p->set_sale_price( getenv( 'SALE' ) ); \$p->save();" >/dev/null

# The promotions category (default "sale", as on the live site) adds its products, sale price or not.
$WP theme mod remove shevach_promotions_category >/dev/null
# A regular-priced product only in a sub-category of the promotions category is on the page too.
SUBCAT=$($WP eval '$p = get_term_by( "slug", "sale", "product_cat" ); if ( $p ) { $t = wp_insert_term( "Sale test child", "product_cat", array( "parent" => $p->term_id, "slug" => "sale-test-child" ) ); echo is_wp_error( $t ) ? "" : $t["term_id"]; }')
if [[ -n "$SUBCAT" ]]; then
  CATS_WAS=$($WP eval "echo implode( ',', wc_get_product( $PLAIN )->get_category_ids() );")
  $WP eval "\$p = wc_get_product( $PLAIN ); \$p->set_category_ids( array( $SUBCAT ) ); \$p->save();" >/dev/null
  check "product in a sub-category of the promotions category saved: purge" "$(purges "\$p = wc_get_product( $PLAIN ); \$p->save();")" "$PAGE"
  CATS="$CATS_WAS" $WP eval "\$p = wc_get_product( $PLAIN ); \$p->set_category_ids( array_filter( array_map( 'intval', explode( ',', getenv( 'CATS' ) ) ) ) ); \$p->save();" >/dev/null
  $WP term delete product_cat "$SUBCAT" >/dev/null
fi
CAT=$($WP eval '$t = get_term_by( "slug", "sale", "product_cat" ); if ( $t ) { echo implode( "\n", wc_get_products( array( "status" => "publish", "visibility" => "catalog", "category" => array( "sale" ), "stock_status" => "instock", "limit" => -1, "return" => "ids" ) ) ); }')
if [[ -n "$CAT" ]]; then
  BOTH=$(printf '%s\n%s\n' "$WANT" "$CAT" | sort -nu)
  c1=$(curl -s "$URL"); c2=$(curl -s "${URL}page/2/")
  check "category on: sale prices and the Sale category" "$(printf '%s\n%s\n' "$(echo "$c1" | ids_in)" "$(echo "$c2" | ids_in)" | sort -n | tr '\n' ' ')" "$(echo "$BOTH" | tr '\n' ' ')"
  check "category on: every card says Sale, with a sale price or not" "$(echo "$c1$c2" | grep -o '<li class="[^"]*products__item' | wc -l) $(echo "$c1$c2" | grep -o 'product-label--sale' | wc -l)" "$(echo "$BOTH" | wc -l) $(echo "$BOTH" | wc -l)"
  NOSALE=$(for id in $CAT; do echo "$WANT" | grep -qx "$id" || { echo "$id"; break; }; done)
  if [[ -n "$NOSALE" ]]; then
    NOSALE_URL=$($WP eval "echo get_permalink( $NOSALE );")
    check "category product with no sale price: Sale label on its own page too" "$(curl -s "$NOSALE_URL" | grep -c 'product-label--sale')" "1"
    $WP eval "\$p = wc_get_product( $NOSALE ); \$p->set_stock_status( 'outofstock' ); \$p->save();" >/dev/null
    o1=$(curl -s "$URL" | ids_in); o2=$(curl -s "${URL}page/2/" | ids_in)
    check "out of stock: left out of the promotions" "$(printf '%s\n%s\n' "$o1" "$o2" | grep -cx "$NOSALE")" "0"
    $WP eval "\$p = wc_get_product( $NOSALE ); \$p->set_stock_status( 'instock' ); \$p->save();" >/dev/null
  fi
else
  echo "NOTE  no Sale category locally: category checks skipped"
fi
$WP theme mod set shevach_promotions_category "" >/dev/null

# Hebrew.
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
HE="$BASE/he/$(php -r 'echo rawurlencode( "מבצעים" );')/"
h1=$(curl -s "$HE"); h2=$(curl -s "${HE}page/2/")
check "Hebrew page: 200"                "$(curl -s -o /dev/null -w '%{http_code}' "$HE")" "200"
check "Hebrew page: Hebrew title"       "$(echo "$h1" | grep -o '<h1[^>]*>.*</h1>' | sed 's/<[^>]*>//g' | xargs)" "מבצעים"
check "Hebrew page: lang and direction" "$(echo "$h1" | grep -c '<html dir="rtl" lang="he-IL">')" "1"
check "Hebrew page: same products"      "$(printf '%s\n%s\n' "$(echo "$h1" | ids_in)" "$(echo "$h2" | ids_in)" | sort -n | tr '\n' ' ')" "$(echo "$WANT" | tr '\n' ' ')"
check "Hebrew page: product links in Hebrew" "$(echo "$h1" | grep -o 'class="product-card__media" href="[^"]*"' | grep -c '/he/')" "48"
check "Hebrew page: pagination stays Hebrew" "$([ "$(echo "$h1" | grep -c "href=\"${HE}page/2/\"")" -ge 1 ] && echo yes)" "yes"

echo "== $pass passed, $fail failed"
[ "$fail" -eq 0 ]
