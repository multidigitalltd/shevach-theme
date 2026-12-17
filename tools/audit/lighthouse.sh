#!/usr/bin/env bash
# Lighthouse matrix for every page type, EN + HE, mobile + desktop (local site).
# Hebrew is opened for the run and closed after.
# Usage: tools/audit/lighthouse.sh [report.md]
#   LH_ONLY='EN home|HE shop' limits the pages; LIGHTHOUSE / CHROME_PATH as in lighthouse.js.
set -u
DIR="$(cd "$(dirname "$0")" && pwd)"
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
OUT="${1:-$DIR/../../docs/phase8/lighthouse-report.md}"
TMP="$(mktemp -d)"
cleanup() {
  $WP option patch update shevach_core_settings he_public false --format=json >/dev/null
  rm -rf "$TMP"
}
trap cleanup EXIT

$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
$WP eval-file "$DIR/pages.php" >"$TMP/pages.json" || exit 1
mkdir -p "$(dirname "$OUT")"
NODE_PATH="$(npm root -g)" node "$DIR/lighthouse.js" "$TMP/pages.json" "${LH_DIR:-$TMP/lhr}" "$OUT"
