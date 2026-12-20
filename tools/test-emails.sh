#!/usr/bin/env bash
# Customer emails in the order's language (local site). Sent mail is captured, nothing leaves.
# Runs as WP-CLI and as an admin screen, each without and with a Hebrew core language pack
# (WordPress itself switches only when the pack is installed; without it the plugin loads
# the translations). The pack is a temporary minimal file, removed at the end.
# Usage: tools/test-emails.sh
set -u
cd "$(dirname "$0")/.."
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
LANG_DIR=$($WP eval 'echo WP_LANG_DIR;')
PACK="$LANG_DIR/he_IL.mo"
made_dir=0; made_pack=0
if [ -e "$PACK" ]; then
  echo "NOTE  a Hebrew core pack is installed; running with it only"
  packs="installed"
else
  packs="none temporary"
fi
# WooCommerce's review request email is behind a feature flag: on for the run, then as it was.
REVIEW_OPT=woocommerce_feature_customer_review_request_enabled
review_before=$($WP option get "$REVIEW_OPT" 2>/dev/null || true)
$WP option update "$REVIEW_OPT" yes >/dev/null
cleanup() {
  if [ -n "$review_before" ]; then $WP option update "$REVIEW_OPT" "$review_before" >/dev/null; else $WP option delete "$REVIEW_OPT" >/dev/null; fi
  [ "$made_pack" = 1 ] && rm -f "$PACK"
  [ "$made_dir" = 1 ] && rmdir "$LANG_DIR" 2>/dev/null
  true
}
trap cleanup EXIT

pass=0; fail=0
for pack in $packs; do
  if [ "$pack" = temporary ]; then
    [ -d "$LANG_DIR" ] || { mkdir -p "$LANG_DIR" && made_dir=1; }
    made_pack=1
    $WP eval '$mo = new MO(); $mo->set_header( "Language", "he_IL" ); $mo->add_entry( new Translation_Entry( array( "singular" => "ltr", "context" => "text direction", "translations" => array( "rtl" ) ) ) ); $mo->export_to_file( WP_LANG_DIR . "/he_IL.mo" );'
    if ! $WP eval 'exit( in_array( "he_IL", get_available_languages(), true ) ? 0 : 1 );'; then
      echo "FAIL  temporary pack not seen by WordPress"; fail=$((fail + 1))
    fi
  fi
  for context in cli admin; do
    out=$($WP eval-file tools/i18n/check-emails.php "$context" 2>&1); rc=$?
    echo "$out" | grep -E '^(PASS|FAIL)' | sed -E "s/^(PASS|FAIL)  /\1  [pack: $pack] /"
    pass=$((pass + $(echo "$out" | grep -c '^PASS')))
    failed=$(echo "$out" | grep -c '^FAIL')
    fail=$((fail + failed))
    # The script must reach its end (after cleanup), and exit non-zero only for failed checks.
    if ! echo "$out" | grep -q '^DONE$' || { [ "$rc" -ne 0 ] && [ "$failed" -eq 0 ]; }; then
      echo "FAIL  [pack: $pack] [$context] script stopped early (exit $rc):"; echo "$out" | grep -vE '^(PASS|FAIL|DONE)' | tail -8
      fail=$((fail + 1))
    fi
  done
done
echo "== $pass passed, $fail failed"
[ "$fail" -eq 0 ]
