#!/usr/bin/env bash
# Retired pages (tools/content/pages.json "redirect_to") against a LOCAL site: each one 301s to
# its replacement in English and in Hebrew, with the query string, and the target answers 200.
# Opens the Hebrew site for the run and closes it. Needs tools/content/apply-pages.php.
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

PAIRS=$(php -r '$c = json_decode( file_get_contents( "tools/content/pages.json" ), true ); foreach ( $c["pages"] as $p ) { if ( ! empty( $p["redirect_to"] ) ) { echo $p["slug"], " ", $p["redirect_to"], "\n"; } }')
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

echo "== $pass passed, $fail failed"
[[ $fail -eq 0 ]]
