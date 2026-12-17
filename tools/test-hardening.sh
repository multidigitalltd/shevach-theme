#!/usr/bin/env bash
# Hardening tests (security review findings): language parameter redirects, tracking tags kept
# out of cached links, search caching during a Hebrew preview, unique Hebrew slugs, contact limits.
# Usage: tools/test-hardening.sh [BASE_URL]
set -u
BASE="${1:-http://localhost:8080}"
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
DIR="$(cd "$(dirname "$0")" && pwd)"
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS  $1"; }
bad() { fail=$((fail+1)); echo "FAIL  $1"; }
redirect() { # name url code location
  local out; out=$(curl -g -s -o /dev/null -w '%{http_code} %{redirect_url}' "$2")
  [ "${out%% *}" = "$3" ] && case "${out#* }" in $4) true;; *) false;; esac && ok "$1" || bad "$1 -> $out (want $3 $4)"
}
header() { # name url header-regex [cookie]
  curl -g -s -D - -o /dev/null ${4:+-H "Cookie: $4"} "$2" | grep -qiE "$3" && ok "$1" || bad "$1"
}

echo "== ?lang= on pages"
$WP option patch update shevach_core_settings he_public false --format=json >/dev/null
redirect "closed: ?lang=he -> English page (302)"   "$BASE/about-us/?lang=he"                 302 "$BASE/about-us/"
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
redirect "open: ?lang=he -> /he/ address (301)"    "$BASE/about-us/?lang=he"                 301 "$BASE/he/%d7%90%d7%95%d7%93%d7%95%d7%aa%d7%99%d7%a0%d7%95/"
redirect "?lang=en drops the parameter, keeps others" "$BASE/about-us/?lang=en&orderby=x"     301 "$BASE/about-us/?orderby=x"
redirect "redirect keeps utm tags"                  "$BASE/about-us/?lang=he&utm_source=n"   301 "*utm_source=n"
code=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/?wc-ajax=get_refreshed_fragments&lang=he")
[ "$code" = 200 ] && ok "wc-ajax with lang is not redirected" || bad "wc-ajax with lang -> $code"

echo "== Tracking tags stay out of cached links"
curl -g -s "$BASE/product-category/fruit/?utm_source=evil&gclid=x&orderby=price" -o /tmp/shevach-h.html
# (WooCommerce's order-attribution script config names the utm fields: not a copy of the request.)
grep -v 'wc_order_attribution' /tmp/shevach-h.html | grep -q 'evil\|gclid=x\|name="gclid"' && bad "tracking tags in page links/forms" || ok "no tracking tags in hreflang, switcher, pagination or sort form"
grep -q 'hreflang="he" href="[^"]*?' /tmp/shevach-h.html && bad "hreflang carries a query string" || ok "hreflang has no query string"
grep -q 'fruit/?orderby=price' /tmp/shevach-h.html && ok "switcher keeps real parameters (orderby)" || bad "switcher keeps real parameters"

echo "== Search caching during a Hebrew preview"
header "public search: Cache-Control public" "$BASE/wp-json/shevach/v1/search?q=apple&lang=en" 'cache-control: public'
$WP option patch update shevach_core_settings he_public false --format=json >/dev/null
hash=$($WP eval 'echo COOKIEHASH;'); cookie="wordpress_logged_in_${hash}=$($WP eval 'echo wp_generate_auth_cookie(1, time()+600, "logged_in");')"
header "Hebrew preview search: private, no-store" "$BASE/wp-json/shevach/v1/search?q=apple&lang=he" 'cache-control: private, no-store' "$cookie"
header "anonymous search with lang=he (closed): English, public" "$BASE/wp-json/shevach/v1/search?q=apple&lang=he" 'cache-control: public'

echo "== PHP checks"
if $WP eval-file "$DIR/audit/check-hardening.php" >/tmp/shevach-h.txt 2>&1; then ok "hardening PHP checks ($(grep -c PASS /tmp/shevach-h.txt))"; else bad "hardening PHP checks"; grep FAIL /tmp/shevach-h.txt; fi
$WP option patch update shevach_core_settings he_public false --format=json >/dev/null

echo "== $pass passed, $fail failed"
[ $fail = 0 ]
