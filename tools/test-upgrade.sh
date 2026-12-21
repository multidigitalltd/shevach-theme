#!/usr/bin/env bash
# Upgrade from 1.0.0 (theme + separate Shevach Core plugin) to the theme with the engine
# built in, against a LOCAL site: installs the old plugin from the 1.0.0 zip next to the
# current theme, then checks the hand-over: no fatal while both are there, the plugin turned
# off silently (language rewrite rules kept), its folder removed on an admin screen, the
# data kept, and the theme's own copy running. Needs dist/shevach-theme-1.0.0.zip.
# Usage: tools/test-upgrade.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
OLD="dist/shevach-theme-1.0.0.zip"
PLUGINS="$WP_PATH/wp-content/plugins"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
[[ -f "$OLD" ]] || { echo "FAIL  $OLD missing"; exit 1; }
[[ -e "$PLUGINS/shevach-core" ]] && { echo "FAIL  $PLUGINS/shevach-core already exists"; exit 1; }

restore() {
  $WP eval '$a=(array)get_option("active_plugins"); update_option("active_plugins", array_values(array_diff($a, array("shevach-core/shevach-core.php"))));' >/dev/null 2>&1
  rm -rf "$PLUGINS/shevach-core" "$TMP"
  $WP option update shevach_test_marker gone >/dev/null 2>&1; $WP option delete shevach_test_marker >/dev/null 2>&1
}
TMP=$(mktemp -d)
trap restore EXIT

# The state of a site that ran 1.0.0: the plugin folder, active.
unzip -q "$OLD" 'shevach-theme/bundled/shevach-core/*' -d "$TMP"
mv "$TMP/shevach-theme/bundled/shevach-core" "$PLUGINS/shevach-core"
$WP eval '$a=(array)get_option("active_plugins"); $a[]="shevach-core/shevach-core.php"; update_option("active_plugins", array_values(array_unique($a)));' >/dev/null
check "old plugin active"                          "$($WP eval 'echo in_array("shevach-core/shevach-core.php",(array)get_option("active_plugins"),true)?"yes":"no";' 2>/dev/null)" "no"
# ^ that WP-CLI run already loaded the new theme with the plugin: it turned the plugin off.
check "plugin folder still there (removed only from an admin screen)" "$([[ -d "$PLUGINS/shevach-core" ]] && echo yes)" "yes"

# Again, as a visitor's first request: both loaded, no fatal error.
$WP eval '$a=(array)get_option("active_plugins"); $a[]="shevach-core/shevach-core.php"; update_option("active_plugins", array_values(array_unique($a)));' --skip-themes >/dev/null
rules_before=$($WP rewrite list --format=csv --skip-themes 2>/dev/null | grep -c 'shevach_lang=')
code=$(curl -s -o "$TMP/home.html" -w '%{http_code}' "$BASE/")
check "home 200 with the old plugin still active"   "$code" "200"
check "no PHP error on that page"                  "$(grep -ci 'fatal error\|critical error\|cannot redeclare' "$TMP/home.html")" "0"
check "the visit turned the plugin off"             "$($WP eval 'echo in_array("shevach-core/shevach-core.php",(array)get_option("active_plugins"),true)?"yes":"no";' --skip-themes 2>/dev/null)" "no"
check "language rewrite rules kept"                "$($WP rewrite list --format=csv --skip-themes 2>/dev/null | grep -c 'shevach_lang=')" "$rules_before"
[[ "$rules_before" -gt 0 ]] && check "there are language rules" yes yes || check "there are language rules" no yes

# From now on the theme's own copy runs.
check "theme's engine running"                     "$($WP eval 'echo SHEVACH_CORE_DIR;' 2>/dev/null)" "$WP_PATH/wp-content/themes/shevach-theme/core/"
check "language engine answers (closed /he/ -> 302 Shevach)" "$(curl -s -D - -o /dev/null "$BASE/he/" | tr -d '\r' | grep -ci '^x-redirect-by: shevach')" "1"
check "settings kept"                              "$($WP eval '$s=(array)get_option("shevach_core_settings"); echo empty($s["phone"])?"empty":"kept";' 2>/dev/null)" "kept"

# An admin screen removes the old folder.
$WP eval 'wp_set_current_user(1); do_action("admin_init");' >/dev/null 2>&1
check "admin screen: old plugin folder removed"     "$([[ -e "$PLUGINS/shevach-core" ]] && echo there || echo gone)" "gone"
check "home 200 afterwards"                        "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/")" "200"
check "preflight: no FAIL"                         "$($WP shevach preflight --format=csv 2>/dev/null | grep -c '^FAIL')" "0"

echo "== $pass passed, $fail failed"
[[ $fail -eq 0 ]]
