#!/usr/bin/env bash
# Routing tests for the EN/HE engine against a local site.
# Usage: tools/test-i18n.sh [BASE_URL]   (needs: wp-cli on the local site for the on/off toggle)
set -u
BASE="${1:-http://127.0.0.1:8080}"
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
pass=0; fail=0

check() { # name url expected_code [expected_location_substring] [body_grep]
  local name="$1" url="$2" code="$3" loc="${4:-}" body="${5:-}"
  local out; out=$(curl -s -o /tmp/shevach-body.html -w '%{http_code} %{redirect_url}' "$url")
  local got_code="${out%% *}" got_loc="${out#* }"
  local ok=1
  [ "$got_code" = "$code" ] || ok=0
  if [ -n "$loc" ]; then case "$got_loc" in *"$loc"*) ;; *) ok=0;; esac; fi
  if [ -n "$body" ]; then grep -q -- "$body" /tmp/shevach-body.html || ok=0; fi
  if [ $ok = 1 ]; then pass=$((pass+1)); echo "PASS  $name";
  else fail=$((fail+1)); echo "FAIL  $name -> $got_code $got_loc (want $code ${loc} ${body})"; fi
}

he() { python3 -c "import urllib.parse,sys;print(urllib.parse.quote(sys.argv[1]))" "$1"; }

echo "== Hebrew closed (default)"
$WP option update shevach_core_settings '{"he_public":false}' --format=json >/dev/null
check "EN home 200"                 "$BASE/"                                  200 "" 'lang="en-US"'
check "HE home -> EN (closed)"      "$BASE/he/"                               302 "$BASE/"
check "HE page -> EN page (closed)" "$BASE/he/$(he 'אודותינו')/"              302 "/about-us/"
check "HE cat -> EN cat (closed)"   "$BASE/he/product-category/$(he 'פירות')/" 302 "/product-category/fruit/"
check "EN has no switcher"          "$BASE/"                                  200 "" 'class="site'
grep -q 'lang-switch' /tmp/shevach-body.html && { fail=$((fail+1)); echo "FAIL  switcher visible while closed"; } || { pass=$((pass+1)); echo "PASS  switcher hidden while closed"; }

echo "== Hebrew open"
$WP option update shevach_core_settings '{"he_public":true}' --format=json >/dev/null
check "HE home 200 rtl"             "$BASE/he/"                               200 "" 'dir="rtl"'
check "HE home lang he-IL"          "$BASE/he/"                               200 "" 'lang="he-IL"'
check "HE page by Hebrew slug"      "$BASE/he/$(he 'אודותינו')/"              200 "" 'אודותינו'
check "HE cat by Hebrew slug"       "$BASE/he/product-category/$(he 'פירות')/" 200 "" 'פירות'
check "HE subcat (Hebrew path)"     "$BASE/he/product-category/$(he 'פירות')/$(he 'פירות-טריים')/" 200
check "HE product (shared slug)"    "$BASE/he/product/green-apple/"           200
check "HE shop by Hebrew slug"      "$BASE/he/$(he 'חנות')/"                  200
check "HE cat links to HE products" "$BASE/he/product-category/$(he 'פירות')/" 200 "" "$BASE/he/product/"
check "HE product by Hebrew slug"   "$BASE/he/product/$(he "לחמניות-המבורגר-זאקט")/" 200 "" "לחמניות המבורגר"
check "HE product EN slug -> HE"    "$BASE/he/product/jacquet-burger-buns/"   301 "/he/product/%d7%9c"
check "EN product keeps EN slug"    "$BASE/product/jacquet-burger-buns/"      200 "" "Jacquet Burger Buns"
check "EN page unaffected"          "$BASE/about-us/"                         200 "" 'About'
check "EN cat unaffected"           "$BASE/product-category/fruit/"           200
check "hreflang he present"         "$BASE/about-us/"                         200 "" 'hreflang="he"'
check "switcher on EN page -> HE"   "$BASE/about-us/"                         200 "" "/he/$(he 'אודותינו' | tr 'A-F' 'a-f')/"
check "HE 404 stays 404"            "$BASE/he/no-such-page-xyz/"              404
check "EN wp-json reachable"        "$BASE/wp-json/"                          200
check "HE wp-json reachable"        "$BASE/he/wp-json/"                       200

$WP option update shevach_core_settings '{"he_public":false}' --format=json >/dev/null
echo "== $pass passed, $fail failed"
[ $fail = 0 ]
