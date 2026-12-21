#!/usr/bin/env bash
# Retired pages (theme/shevach-theme/import/pages.json "redirect_to") against a LOCAL site: each one 301s to
# its replacement in English and in Hebrew, with the query string, and the target answers 200.
# Opens the Hebrew site for the run and closes it. Needs wp shevach-theme import.
# Usage: tools/test-redirects.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}
lower() { tr 'A-F' 'a-f'; }
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
trap '$WP option patch update shevach_core_settings he_public false --format=json >/dev/null' EXIT

PAIRS=$(php -r '$c = json_decode( file_get_contents( "theme/shevach-theme/import/pages.json" ), true ); foreach ( $c["pages"] as $p ) { if ( ! empty( $p["redirect_to"] ) ) { echo $p["slug"], " ", $p["redirect_to"], "\n"; } }')
check "pages.json lists retired pages" "$([[ -n "$PAIRS" ]] && echo yes)" "yes"
# The posts page is served as the blog index, not as a page: it must redirect too (as on the live site, "Blog").
check "the retired Blog page is the posts page" "$($WP eval 'echo (int) get_option( "page_for_posts" ) === (int) get_page_by_path( "ideas-for-breakfest", OBJECT, "page" )?->ID ? "yes" : "no";')" "yes"
while read -r old new; do
  [[ -z "$old" ]] && continue
  urls=$(OLD="$old" NEW="$new" $WP eval '
    $o = get_page_by_path( getenv( "OLD" ), OBJECT, "page" ); $n = get_page_by_path( getenv( "NEW" ), OBJECT, "page" );
    if ( ! $o || ! $n ) { echo "missing"; return; }
    $out = array( get_permalink( $o ), get_permalink( $n ) );
    \Shevach\Core\I18n\Language::switch_to( "he" );
    $out[] = get_permalink( $o ); $out[] = get_permalink( $n );
    echo implode( " ", $out );
  ')
  if [[ "$urls" == missing ]]; then check "$old: both pages exist" "missing" "present"; continue; fi
  read -r old_en new_en old_he new_he <<<"$urls"
  check "$old: EN 301 to $new, query kept" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "${old_en}?utm_source=t&x=1")" "301 ${new_en}?utm_source=t&x=1"
  check "$old: HE 301 to the Hebrew $new"  "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$old_he" | lower)" "301 $(echo "$new_he" | lower)"
  check "$old: targets answer 200"         "$(curl -s -o /dev/null -w '%{http_code}' "$new_en")/$(curl -s -o /dev/null -w '%{http_code}' "$new_he")" "200/200"
  check "$old: noindex for Yoast"          "$(OLD="$old" $WP eval 'echo get_post_meta( get_page_by_path( getenv( "OLD" ), OBJECT, "page" )->ID, "_yoast_wpseo_meta-robots-noindex", true );')" "1"
done <<<"$PAIRS"

# Query vars that pick a page (?page_id=, ?pagename=) must not follow the redirect: that loops.
hops() { curl -s -L --max-redirs 5 -o /dev/null -w '%{http_code} %{num_redirects}' "$1"; }
SA=$($WP post list --post_type=page --name=search-adress --field=ID)
BLOG=$($WP post list --post_type=page --name=ideas-for-breakfest --field=ID)
check "?page_id= of a retired page: one hop, no loop"       "$(hops "$BASE/?page_id=$BLOG")" "200 1"
check "?pagename= of a retired page: one hop, no loop"      "$(hops "$BASE/?pagename=home")" "200 1"
check "?pagename= on the target page: no loop"              "$(hops "$BASE/delivery/?pagename=search-adress")" "200 1"
check "?page_id= of a retired page: query var dropped"      "$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE/?page_id=$SA&utm_source=t")" "$BASE/delivery/?utm_source=t"
# "?preview=true" is public: it must not show the retired page to visitors.
check "?preview=true: still redirects for visitors"         "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/search-adress/?preview=true")" "301"
# A target that redirects too (A to B to C, or A to B to A): no redirect, preflight warns.
DEL=$($WP post list --post_type=page --name=delivery --field=ID)
$WP post meta update "$DEL" _shevach_redirect_to "$SA" >/dev/null
check "target redirects too: no chain, no loop"             "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/search-adress/")/$(curl -s -o /dev/null -w '%{http_code}' "$BASE/delivery/")" "200/200"
check "target redirects too: preflight warns"               "$($WP shevach preflight --format=csv 2>/dev/null | grep -c '^WARN,content,"Retired pages')" "1"
$WP post meta delete "$DEL" _shevach_redirect_to >/dev/null
check "chain removed: redirect back"                        "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/search-adress/")" "301"

echo "== $pass passed, $fail failed"
[[ $fail -eq 0 ]]
