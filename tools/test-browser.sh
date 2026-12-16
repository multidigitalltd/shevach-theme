#!/usr/bin/env bash
# Browser checks (Playwright + axe) for the homepage, shop pages and store features, EN and HE.
# Opens the Hebrew site for the run and closes it again. Usage: tools/test-browser.sh [base]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
trap '$WP option patch update shevach_core_settings he_public false --format=json >/dev/null' EXIT
status=0
node tools/browser/test-home.js "$BASE" | grep -E "^FAIL|passed" || status=1
node tools/browser/test-shop.js "$BASE" | grep -E "^FAIL|passed" || status=1
node tools/browser/test-features.js "$BASE" | grep -E "^FAIL|passed" || status=1
exit $status
