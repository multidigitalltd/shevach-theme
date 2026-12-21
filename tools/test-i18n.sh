#!/usr/bin/env bash
# Routing tests for the EN/HE engine against a local site.
# Usage: tools/test-i18n.sh [BASE_URL]   (needs: wp-cli on the local site for the on/off toggle)
set -u
BASE="${1:-http://localhost:8080}"
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
pass=0; fail=0

check() { # name url expected_code [expected_location_substring] [body_grep]
  local name="$1" url="$2" code="$3" loc="${4:-}" body="${5:-}"
  local out; out=$(curl -g -s -o /tmp/shevach-body.html -w '%{http_code} %{redirect_url}' "$url")
  local got_code="${out%% *}" got_loc="${out#* }"
  local ok=1
  [ "$got_code" = "$code" ] || ok=0
  if [ -n "$loc" ]; then case "$got_loc" in *"$loc"*) ;; *) ok=0;; esac; fi
  if [ -n "$body" ]; then grep -q -- "$body" /tmp/shevach-body.html || ok=0; fi
  if [ $ok = 1 ]; then pass=$((pass+1)); echo "PASS  $name";
  else fail=$((fail+1)); echo "FAIL  $name -> $got_code $got_loc (want $code ${loc} ${body})"; fi
}

absent() { # name url text  -> passes when text is NOT in the body
  curl -s -o /tmp/shevach-body.html "$2"
  if grep -q -- "$3" /tmp/shevach-body.html; then fail=$((fail+1)); echo "FAIL  $1 (found '$3')"; else pass=$((pass+1)); echo "PASS  $1"; fi
}

he() { python3 -c "import urllib.parse,sys;print(urllib.parse.quote(sys.argv[1]))" "$1"; }

echo "== Hebrew closed (default)"
$WP option patch update shevach_core_settings he_public false --format=json >/dev/null
check "EN home 200"                 "$BASE/"                                  200 "" 'lang="en-US"'
check "HE home -> EN (closed)"      "$BASE/he/"                               302 "$BASE/"
check "HE page -> EN page (closed)" "$BASE/he/$(he 'אודותינו')/"              302 "/about-us/"
check "HE cat -> EN cat (closed)"   "$BASE/he/product-category/$(he 'פירות')/" 302 "/product-category/fruit/"
check "EN has no switcher"          "$BASE/"                                  200 "" 'class="site'
grep -q 'lang-switch' /tmp/shevach-body.html && { fail=$((fail+1)); echo "FAIL  switcher visible while closed"; } || { pass=$((pass+1)); echo "PASS  switcher hidden while closed"; }

echo "== Hebrew open"
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
check "HE home 200 rtl"             "$BASE/he/"                               200 "" 'dir="rtl"'
check "HE home lang he-IL"          "$BASE/he/"                               200 "" 'lang="he-IL"'
check "HE page by Hebrew slug"      "$BASE/he/$(he 'אודותינו')/"              200 "" 'אודותינו'
check "HE cat by Hebrew slug"       "$BASE/he/product-category/$(he 'פירות')/" 200 "" 'פירות'
check "HE subcat (Hebrew path)"     "$BASE/he/product-category/$(he 'פירות')/$(he 'פירות-טריים')/" 200
check "HE product (shared slug)"    "$BASE/he/product/green-apple/"           200
check "HE shop by Hebrew slug"      "$BASE/he/$(he 'חנות')/"                  200
check "HE shop lists products"      "$BASE/he/$(he 'חנות')/"                  200 "" 'class="product-card__title"'
check "HE shop page 2 lists products" "$BASE/he/$(he 'חנות')/page/2/"         200 "" 'class="product-card__title"'
check "HE shop breadcrumb in Hebrew" "$BASE/he/$(he 'חנות')/"                  200 "" '>דף הבית</a>'
check "HE shop EN slug -> HE"       "$BASE/he/shop/page/2/?orderby=price"     301 "/he/$(he 'חנות' | tr 'A-F' 'a-f')/page/2/?orderby=price"
check "EN shop lists products"      "$BASE/shop/"                             200 "" 'class="product-card__title"'
check "HE cat links to HE products" "$BASE/he/product-category/$(he 'פירות')/" 200 "" "$BASE/he/product/"
check "HE product by Hebrew slug"   "$BASE/he/product/$(he "לחמניות-המבורגר-זאקט")/" 200 "" "לחמניות המבורגר"
check "HE product EN slug -> HE"    "$BASE/he/product/jacquet-burger-buns/"   301 "/he/product/%d7%9c"
check "EN product keeps EN slug"    "$BASE/product/jacquet-burger-buns/"      200 "" "Jacquet Burger Buns"
check "EN page unaffected"          "$BASE/about-us/"                         200 "" 'About'
check "EN cat unaffected"           "$BASE/product-category/fruit/"           200
check "hreflang he present"         "$BASE/about-us/"                         200 "" 'hreflang="he"'
check "switcher on EN page -> HE"   "$BASE/about-us/"                         200 "" "/he/$(he 'אודותינו' | tr 'A-F' 'a-f')/"
check "nested query args keep page"  "$BASE/he/product-category/$(he "פירות")/?filters%5Bcolor%5D%5B%5D=red" 200 "" 'hreflang="he"'
check "literal nested brackets no 500" "$BASE/about-us/?filters[color][]=red" 200 "" 'hreflang="he"'
check "switcher keeps nested query"  "$BASE/about-us/?filters%5Bcolor%5D%5B%5D=red" 200 "" 'filters%5Bcolor%5D%5B%5D=red'
check "EN slug redirect keeps page+query" "$BASE/he/product-category/fruit/page/2/?min_price=20" 301 "/page/2/?min_price=20"
check "EN slug redirect uses HE path"     "$BASE/he/product-category/fruit/page/2/?min_price=20" 301 "/he/product-category/%d7%a4"
# Password-protected page: the Hebrew translation must stay locked.
pid=$($WP post list --post_type=page --name=secret-test --field=ID)
if [ -z "$pid" ]; then
  pid=$($WP post create --post_type=page --post_status=publish --post_title='Secret test' --post_name=secret-test --post_password=pw --post_content='english-secret' --porcelain)
  $WP post meta update "$pid" _shevach_he_content 'hebrew-secret-text' >/dev/null
  $WP post meta update "$pid" _shevach_he_excerpt 'hebrew-secret-excerpt' >/dev/null
fi
check  "HE protected page shows form"  "$BASE/he/secret-test/"             200 "" 'post_password'
absent "HE protected content hidden"   "$BASE/he/secret-test/"             'hebrew-secret-text'
# WooCommerce endpoints after a Hebrew page slug (thank-you page, account sections).
check "HE account endpoint (Hebrew slug)"  "$BASE/he/$(he 'החשבון-שלי')/lost-password/" 200 "" 'woocommerce-ResetPassword'
check "HE order-received (Hebrew slug)"   "$BASE/he/$(he 'תשלום')/order-received/1/" 200 "" 'dir="rtl"'
check "HE account EN slug -> HE + endpoint" "$BASE/he/my-account/lost-password/" 301 "/lost-password/"
check "HE unknown account sub-path 404"   "$BASE/he/$(he 'החשבון-שלי')/no-such-endpoint/" 404
check "wc-ajax carries lang in HE"        "$BASE/he/$(he 'החשבון-שלי')/" 200 "" '%%endpoint%%&lang=he'
absent "wc-ajax has no lang in EN"        "$BASE/my-account/" 'lang=he'
check "HE 404 stays 404"            "$BASE/he/no-such-page-xyz/"              404
check "EN wp-json reachable"        "$BASE/wp-json/"                          200
check "HE wp-json reachable"        "$BASE/he/wp-json/"                       200

$WP option patch update shevach_core_settings he_public false --format=json >/dev/null
echo "== $pass passed, $fail failed"
[ $fail = 0 ]
