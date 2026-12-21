#!/usr/bin/env bash
# The one-zip install against a LOCAL site: dist/shevach-theme-<ver>.zip, uploaded alone,
# installs and activates the Shevach Core plugin it carries, and updates it when the theme
# brings a newer copy. Swaps the site's linked dev copies for the zip during the run and puts
# them back at the end (also when interrupted). Needs `npm run zip` first.
# Usage: tools/test-bundle.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
VER=$(sed -n 's/^Version:[[:space:]]*//p' theme/shevach-theme/style.css)
ZIP="dist/shevach-theme-$VER.zip"
THEMES="$WP_PATH/wp-content/themes"; PLUGINS="$WP_PATH/wp-content/plugins"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
[[ -f "$ZIP" ]] || { echo "FAIL  $ZIP missing: run npm run zip"; exit 1; }
[[ -L "$THEMES/shevach-theme" && -L "$PLUGINS/shevach-core" ]] || { echo "FAIL  expects the dev setup (linked theme and plugin)"; exit 1; }

restore() {
  $WP theme activate twentytwentyfive >/dev/null 2>&1
  $WP plugin deactivate shevach-core >/dev/null 2>&1
  rm -rf "$THEMES/shevach-theme" "$PLUGINS/shevach-core" "$PLUGINS/shevach-core-new" "$PLUGINS/shevach-core-old"
  mv "$THEMES/.shevach-theme.dev" "$THEMES/shevach-theme"
  mv "$PLUGINS/.shevach-core.dev" "$PLUGINS/shevach-core"
  $WP plugin activate shevach-core >/dev/null && $WP theme activate shevach-theme >/dev/null
  $WP transient delete shevach_theme_core_error >/dev/null 2>&1
  check "dev setup restored (linked, active)" "$([[ -L "$THEMES/shevach-theme" && -L "$PLUGINS/shevach-core" ]] && $WP plugin is-active shevach-core && echo yes)" "yes"
  echo "== $pass passed, $fail failed"
}

# A site without the plugin: the dev copies move aside, the theme is installed from the zip.
$WP theme activate twentytwentyfive >/dev/null
$WP plugin deactivate shevach-core >/dev/null
mv "$THEMES/shevach-theme" "$THEMES/.shevach-theme.dev"
mv "$PLUGINS/shevach-core" "$PLUGINS/.shevach-core.dev"
trap 'restore; [[ $fail -eq 0 ]]' EXIT

$WP theme install "$ZIP" >/dev/null 2>&1
check "theme installed from the zip"              "$([[ -d "$THEMES/shevach-theme" && ! -L "$THEMES/shevach-theme" ]] && echo yes)" "yes"
check "no plugin before the theme is active"      "$([[ -e "$PLUGINS/shevach-core" ]] && echo yes || echo no)" "no"

# Activation, then the next WordPress load (where after_switch_theme runs) installs the plugin.
$WP theme activate shevach-theme >/dev/null
$WP eval 'echo "";' >/dev/null
check "activating the theme installs the plugin"  "$([[ -f "$PLUGINS/shevach-core/shevach-core.php" && ! -L "$PLUGINS/shevach-core" ]] && echo yes)" "yes"
check "the plugin is active"                      "$($WP plugin is-active shevach-core && echo yes)" "yes"
check "installed plugin version"                  "$($WP plugin get shevach-core --field=version)" "$VER"
check "no install error kept"                     "$($WP transient get shevach_theme_core_error 2>/dev/null)" ""
check "its commands work (wp shevach preflight)"  "$($WP shevach preflight --format=csv 2>/dev/null | grep -c '^FAIL')" "0"
check "home page 200"                             "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/")" "200"
# Hebrew is closed by default: the language engine sends /he/ to English (its own redirect).
check "language engine running (closed /he/)"     "$(curl -s -D - -o /dev/null "$BASE/he/" | tr -d '\r' | grep -ci '^x-redirect-by: shevach')" "1"
check "nothing left behind (-new / -old)"         "$(ls -d "$PLUGINS"/shevach-core-* 2>/dev/null | wc -l)" "0"

# A theme update with a newer plugin inside: the next admin screen or WP-CLI run updates it.
sed -i "s/^\( \* Version:[[:space:]]*\).*/\1$VER.99/" "$THEMES/shevach-theme/bundled/shevach-core/shevach-core.php"
$WP eval 'echo "";' >/dev/null
check "newer bundled copy: plugin updated"        "$($WP plugin get shevach-core --field=version)" "$VER.99"
check "still active after the update"             "$($WP plugin is-active shevach-core && echo yes)" "yes"
check "update: nothing left behind"               "$(ls -d "$PLUGINS"/shevach-core-* 2>/dev/null | wc -l)" "0"
# An older bundled copy never downgrades.
sed -i "s/^\( \* Version:[[:space:]]*\).*/\1$VER/" "$THEMES/shevach-theme/bundled/shevach-core/shevach-core.php"
$WP eval 'echo "";' >/dev/null
check "older bundled copy: no downgrade"          "$($WP plugin get shevach-core --field=version)" "$VER.99"

# Deactivated by someone: back on at the next run. On demand: wp shevach-theme core.
$WP plugin deactivate shevach-core >/dev/null
$WP eval 'echo "";' >/dev/null
check "deactivated plugin: activated again"       "$($WP plugin is-active shevach-core && echo yes)" "yes"
check "wp shevach-theme core"                     "$($WP shevach-theme core 2>&1 | grep -c '^Success')" "1"
