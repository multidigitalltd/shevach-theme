#!/usr/bin/env bash
# Accessibility toolbar (inc/a11y.php, template-parts/a11y-toolbar.php): on every page in both
# languages, the statement link in the page language, the statement page found again after it
# moves, the early script in the <head>, and standing aside while the OneTap plugin is active
# (with a note in the theme settings). Then the browser check (keyboard, axe, choices kept).
# LOCAL site only: the database is exported first and restored at the end.
# Usage: tools/test-a11y.sh [base]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ev() { $WP eval "$1" 2>/dev/null; }
$WP option patch update shevach_core_settings he_public true >/dev/null 2>&1 || $WP option patch insert shevach_core_settings he_public true >/dev/null
$WP transient delete shevach_a11y_statement >/dev/null 2>&1
page() { curl -s "$1" | tr '\n' ' '; }
statement() { grep -o 'class="a11y-panel__statement" href="[^"]*"' <<<"$1" | sed 's/.*href="//;s/"$//'; }

STATEMENT=$(ev 'global $wpdb; echo $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = \"page\" AND post_status = \"publish\" AND post_content LIKE \"%[shevach_accessibility_statement%\" ORDER BY ID LIMIT 1" );')
EN_URL=$(ev "echo get_permalink( $STATEMENT );")
HE_URL=$(ev "echo \Shevach\Core\I18n\Language::run_in( 'he', fn() => get_permalink( $STATEMENT ) );")
SHOP=$(ev 'echo wc_get_page_permalink( "shop" );')
PRODUCT=$(ev '$p = wc_get_products( array( "limit" => 1, "status" => "publish" ) ); echo get_permalink( $p[0]->get_id() );')
for url in "$BASE/" "$BASE/he/" "$SHOP" "$BASE/cart/" "$PRODUCT" "$EN_URL"; do
  html=$(page "$url")
  check "toolbar on ${url#$BASE}"                  "$(grep -o 'id="a11y-panel"' <<<"$html" | wc -l | tr -d ' ')" "1"
done
EN=$(page "$BASE/"); HE=$(page "$BASE/he/")
check "statement link, English"                   "$(statement "$EN")" "$EN_URL"
check "statement link, Hebrew"                    "$(statement "$HE")" "$HE_URL"
check "Hebrew button name"                        "$(grep -c 'אפשרויות נגישות' <<<"$HE")" "1"
check "panel hidden until opened"                 "$(grep -o '<section id="a11y-panel" class="a11y-panel" aria-labelledby="a11y-title" hidden>' <<<"$EN" | wc -l | tr -d ' ')" "1"
check "early script in the <head>"                "$(sed 's|</head>.*||' <<<"$EN" | grep -c 'shevach-a11y')" "1"
check "statement page cached"                     "$(ev 'echo get_transient( "shevach_a11y_statement" );')" "$STATEMENT"
# The page moves: saving any page forgets the cached address.
ev "wp_update_post( array( 'ID' => $STATEMENT, 'post_name' => 'accessibility-statement' ) );" >/dev/null
check "saving a page forgets it"                  "$(ev 'var_export( get_transient( "shevach_a11y_statement" ) );')" "false"
check "the new address"                           "$(statement "$(page "$BASE/")")" "$BASE/accessibility-statement/"
# No statement page: no link, the rest stays.
ev "wp_update_post( array( 'ID' => $STATEMENT, 'post_status' => 'draft' ) );" >/dev/null
NONE=$(page "$BASE/")
check "no statement page: no link"                "$(statement "$NONE")" ""
check "no statement page: toolbar still there"    "$(grep -o 'id="a11y-panel"' <<<"$NONE" | wc -l | tr -d ' ')" "1"
ev "wp_update_post( array( 'ID' => $STATEMENT, 'post_status' => 'publish', 'post_name' => 'accessibility' ) );" >/dev/null

# OneTap still active: the theme shows no toolbar, and the settings page says why.
ev '$p = (array) get_option( "active_plugins" ); $p[] = "accessibility-onetap/accessibility-onetap.php"; update_option( "active_plugins", $p );' >/dev/null
ONE=$(page "$BASE/")
check "OneTap active: no theme toolbar"           "$(grep -c 'a11y-panel\|shevach-a11y' <<<"$ONE")" "0"
check "OneTap active: note in the settings"       "$(ev 'wp_set_current_user( 1 ); $m = new ReflectionMethod( "\\Shevach\\Core\\Settings", "render_snippet_notes" ); ob_start(); $m->invoke( null ); echo ob_get_clean();' | grep -c 'OneTap plugin is still active')" "1"
ev '$p = array_values( array_diff( (array) get_option( "active_plugins" ), array( "accessibility-onetap/accessibility-onetap.php" ) ) ); update_option( "active_plugins", $p );' >/dev/null
check "OneTap off: toolbar back"                  "$(grep -o 'id="a11y-panel"' <<<"$(page "$BASE/")" | wc -l | tr -d ' ')" "1"
echo "toolbar: $pass passed, $fail failed"

node tools/browser/test-a11y.js "$BASE" | grep -E "^FAIL|passed" || fail=$((fail+1))
[[ $fail -eq 0 ]]
