#!/usr/bin/env bash
# Tools > Hebrew site, end to end over HTTP, as an administrator clicks it:
# a WPML-style site (fixture) with a stand-in WPML plugin active; the button without the
# backup box does nothing; a run that fails before retiring leaves the site as it was and
# turns WPML back on; a good run moves the Hebrew, retires the copies, opens /he/.
# Backs up the DB first and restores it at the end.
# Usage: tools/test-hebrew-button.sh [BASE_URL]
set -u
BASE="${1:-http://localhost:8080}"
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
DIR="$(cd "$(dirname "$0")" && pwd)"
CONTENT="$($WP eval 'echo WP_CONTENT_DIR;')"
TMP="$(mktemp -d)"
FAKE="wpml-test-stand-in/wpml-test-stand-in.php"
MU="$CONTENT/mu-plugins/shevach-test-fail.php"
pass=0; fail=0
ok()  { pass=$((pass+1)); echo "PASS  $1"; }
bad() { fail=$((fail+1)); echo "FAIL  $1"; }
check() { if eval "$2"; then ok "$1"; else bad "$1"; return 1; fi; }

$WP db export "$TMP/before.sql" --quiet || { echo "DB backup failed"; exit 1; }
ls "$CONTENT"/shevach-wpml-backup-*.json 2>/dev/null >"$TMP/old-backups.txt"
restore() {
  rm -rf "$CONTENT/plugins/wpml-test-stand-in" "$MU"
  for f in "$CONTENT"/shevach-wpml-backup-*.json; do [ -e "$f" ] && ! grep -qxF "$f" "$TMP/old-backups.txt" && rm -f "$f"; done
  $WP db query "DROP TABLE IF EXISTS $($WP db prefix)icl_translations, $($WP db prefix)icl_strings, $($WP db prefix)icl_string_translations"
  $WP db import "$TMP/before.sql" --quiet && $WP cache flush --quiet && $WP rewrite flush --quiet && echo "DB restored."; rm -rf "$TMP"
}
trap restore EXIT

# A stand-in for WPML: loaded, it defines the constant the migration refuses to run under.
mkdir -p "$CONTENT/plugins/wpml-test-stand-in" "$CONTENT/mu-plugins"
cat >"$CONTENT/plugins/$FAKE" <<'PHP'
<?php
/**
 * Plugin Name: WPML test stand-in
 */
defined( 'ICL_SITEPRESS_VERSION' ) || define( 'ICL_SITEPRESS_VERSION', '0-test' );
PHP
# shevach_test_force_fail: the run fails at its first step (as if WooCommerce Multilingual
# were still loaded). shevach_test_fail_urls: the Hebrew address check fails after the values
# were copied (every migrated post gets another URL).
cat >"$MU" <<'PHP'
<?php
if ( get_option( 'shevach_test_force_fail' ) && ! defined( 'WCML_VERSION' ) ) {
	define( 'WCML_VERSION', '0-test' );
}
if ( get_option( 'shevach_test_fail_urls' ) ) {
	$shevach_test_url = static function ( $link, $post ) {
		$id = is_object( $post ) ? $post->ID : (int) $post;
		return get_post_meta( $id, '_shevach_wpml_he_id', true ) ? $link . 'moved-test/' : $link;
	};
	add_filter( 'post_link', $shevach_test_url, 99, 2 );
	add_filter( 'page_link', $shevach_test_url, 99, 2 );
	add_filter( 'post_type_link', $shevach_test_url, 99, 2 );
}
PHP

echo "== A WPML-style site"
$WP eval-file "$DIR/migration/make-wpml-fixture.php" "$TMP/expected.json" >/dev/null 2>&1 && ok "fixture" || bad "fixture"
$WP plugin activate wpml-test-stand-in --quiet && ok "stand-in WPML active" || bad "stand-in WPML active"
$WP option patch update shevach_core_settings he_public false --format=json >/dev/null
# As on the live site: WooCommerce's cart and checkout settings name the Hebrew copies.
he_copy() { $WP eval 'global $wpdb; $t=$wpdb->prefix."icl_translations"; $trid=$wpdb->get_var($wpdb->prepare("SELECT trid FROM $t WHERE element_type=\"post_page\" AND element_id=%d", '"$1"')); echo (int) $wpdb->get_var($wpdb->prepare("SELECT element_id FROM $t WHERE trid=%d AND language_code=\"he\"", $trid));'; }
EN_CART=$($WP option get woocommerce_cart_page_id); EN_CHECKOUT=$($WP option get woocommerce_checkout_page_id)
HE_CART=$(he_copy "$EN_CART"); HE_CHECKOUT=$(he_copy "$EN_CHECKOUT")
check "fixture has Hebrew copies of cart and checkout" "[ '$HE_CART' -gt 0 ] && [ '$HE_CHECKOUT' -gt 0 ]"
$WP option update woocommerce_cart_page_id "$HE_CART" --quiet
$WP option update woocommerce_checkout_page_id "$HE_CHECKOUT" --quiet
# And the front page setting names the Hebrew copy of the home page.
$WP option update show_on_front page --quiet
EN_FRONT=$($WP option get page_on_front); HE_FRONT=$(he_copy "$EN_FRONT")
check "fixture has a Hebrew copy of the front page" "[ '$EN_FRONT' -gt 0 ] && [ '$HE_FRONT' -gt 0 ]"
$WP option update page_on_front "$HE_FRONT" --quiet

mapfile -t S < <($WP eval-file "$DIR/migration/admin-session.php" shevach_wpml_transfer)
COOKIE="${S[0]}; ${S[1]}"
NONCE="${S[2]}"
page() { curl -s -b "$COOKIE" "$BASE/wp-admin/tools.php?page=shevach-hebrew"; }
active() { $WP eval 'echo is_plugin_active("'"$FAKE"'") ? "yes" : "no";'; }
result() { $WP option get shevach_wpml_transfer_result --format=json 2>/dev/null; }
copies() { $WP eval 'echo (new Shevach\Core\Migration\Wpml())->summary()["copies"];'; }
start() { # [backup_taken]  -> prints the Location header
  curl -s -o /dev/null -w '%{redirect_url}' -b "$COOKIE" \
    --data-urlencode "action=shevach_wpml_transfer" --data-urlencode "step=start" \
    --data-urlencode "_wpnonce=$NONCE" --data-urlencode "_wp_http_referer=/wp-admin/tools.php?page=shevach-hebrew" \
    ${1:+--data-urlencode "backup_taken=1"} "$BASE/wp-admin/admin-post.php"
}

page >"$TMP/page.html"
check "screen lists the WPML items"     "grep -q 'Translated items in WPML' '$TMP/page.html'"
check "screen offers the button"        "grep -q 'name=\"backup_taken\"' '$TMP/page.html'"
check "screen says the Hebrew is closed" "grep -q 'Closed (/he/' '$TMP/page.html'"
before=$(copies)
check "Hebrew copies before ($before)"  "[ '$before' -gt 0 ]"

echo "== Without the backup box nothing happens"
loc=$(start)
check "sent back to the screen"         "[[ '$loc' == *'page=shevach-hebrew'* ]]"
check "WPML still on"                   "[ \"\$(active)\" = yes ]"

echo "== A run that stops before retiring"
$WP option update shevach_test_force_fail 1 --quiet
loc=$(start 1)
check "step 1 hands over to step 2"     "[[ '$loc' == *'step=run'* ]]"
check "step 1 turned WPML off"          "[ \"\$(active)\" = no ]"
curl -s -o /dev/null -b "$COOKIE" "$loc"
r=$(result)
check "result: not ok, nothing retired" "echo '$r' | grep -q '\"ok\":false' && echo '$r' | grep -q '\"retired\":false'"
check "WPML turned back on"             "[ \"\$(active)\" = yes ]"
check "copies untouched ($(copies))"    "[ \"\$(copies)\" = '$before' ]"
check "Hebrew still closed"             "[ \"\$($WP eval 'echo Shevach\\Core\\Settings::he_public() ? 1 : 0;')\" = 0 ]"
page >"$TMP/page.html"
check "screen says the site is as it was" "grep -q 'the site is as it was' '$TMP/page.html'"
$WP option delete shevach_test_force_fail --quiet

echo "== A run whose address check fails"
refs() { $WP eval 'global $wpdb; echo md5( implode( "|", array(
  (string) $wpdb->get_var( "SELECT GROUP_CONCAT(comment_ID, \":\", comment_post_ID ORDER BY comment_ID) FROM $wpdb->comments" ),
  (string) $wpdb->get_var( "SELECT GROUP_CONCAT(post_id, \":\", meta_value ORDER BY meta_id) FROM $wpdb->postmeta WHERE meta_key = \"_menu_item_object_id\"" ),
  (string) $wpdb->get_var( "SELECT GROUP_CONCAT(object_id, \":\", term_taxonomy_id ORDER BY object_id, term_taxonomy_id) FROM $wpdb->term_relationships" ),
  (string) $wpdb->get_var( "SELECT GROUP_CONCAT(meta_id, \":\", meta_value ORDER BY meta_id) FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key IN (\"_product_id\", \"_variation_id\")" ),
) ) );'; }
before_refs=$(refs)
$WP option update shevach_test_fail_urls 1 --quiet
loc=$(start 1)
curl -s -o /dev/null -b "$COOKIE" "$loc"
r=$(result)
check "result: not ok, nothing retired" "echo '$r' | grep -q '\"ok\":false' && echo '$r' | grep -q '\"retired\":false'" || echo "$r" | head -c 1500
check "the address problems are listed" "echo '$r' | grep -q 'moved-test'"
check "WPML turned back on"             "[ \"\$(active)\" = yes ]"
check "reviews, menus, category links, orders untouched" "[ \"\$(refs)\" = '$before_refs' ]"
check "page settings untouched"         "[ \"\$($WP option get woocommerce_checkout_page_id)\" = '$HE_CHECKOUT' ]"
check "copies untouched"                "[ \"\$(copies)\" = '$before' ]"
$WP option delete shevach_test_fail_urls --quiet

echo "== A retry after an earlier run went past the point of no return"
$WP option update shevach_wpml_committed 1 --quiet
$WP option update shevach_test_force_fail 1 --quiet
loc=$(start 1)
curl -s -o /dev/null -b "$COOKIE" "$loc"
r=$(result)
check "result: not ok, past the point of no return" "echo '$r' | grep -q '\"retired\":true'"
check "WPML stays off (not turned on over moved references)" "[ \"\$(active)\" = no ]"
$WP option delete shevach_test_force_fail shevach_wpml_committed shevach_wpml_turned_off --quiet
$WP plugin activate wpml-test-stand-in --quiet

echo "== One run at a time"
$WP option update shevach_wpml_transfer.lock "$(date +%s)" --quiet
page >"$TMP/page.html"
check "screen says it is running"       "grep -q 'The transfer is running' '$TMP/page.html'"
check "no button while it runs"         "! grep -q 'name=\"backup_taken\"' '$TMP/page.html'"
start 1 >/dev/null
check "a click while it runs does nothing" "[ \"\$(active)\" = yes ]"
$WP option delete shevach_wpml_transfer.lock --quiet

echo "== The real run"
loc=$(start 1)
check "step 1 hands over to step 2"     "[[ '$loc' == *'step=run'* ]]"
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$COOKIE" "${loc/_wpnonce=/_wpnonce=x}")
check "step 2 refuses a bad nonce ($code)" "[ '$code' = 403 ]"
t0=$(date +%s)
code=$(curl -s -o "$TMP/run.html" -w '%{http_code}' -b "$COOKIE" "$loc")
echo "      step 2 took $(( $(date +%s) - t0 ))s"
r=$(result)
check "step 2 answers 302 ($code)"      "[ '$code' = 302 ]" || { head -c 600 "$TMP/run.html"; echo "$r" | head -c 1500; }
check "result: ok"                      "echo '$r' | grep -q '\"ok\":true'" || echo "$r" | head -c 3000
check "WPML stays off"                  "[ \"\$(active)\" = no ]"
check "copies retired"                  "[ \"\$(copies)\" = 0 ]"
$WP eval-file "$DIR/migration/check-wpml.php" "$TMP/expected.json" cleaned >"$TMP/out.txt" 2>&1 && ok "values and copies as expected" || { bad "values and copies as expected"; tail -5 "$TMP/out.txt"; }
check "backup file written"             "ls '$CONTENT'/shevach-wpml-backup-*.json 2>/dev/null | grep -qvxF -f '$TMP/old-backups.txt'"
check "Hebrew open"                     "[ \"\$($WP eval 'echo Shevach\\Core\\Settings::he_public() ? 1 : 0;')\" = 1 ]"
page >"$TMP/page.html"
check "screen says the Hebrew site is open" "grep -A2 'notice-success' '$TMP/page.html' | grep -q 'The Hebrew site is open.'"
check "screen offers no button now"     "! grep -q 'name=\"backup_taken\"' '$TMP/page.html'"
check "cart and checkout settings now name the English pages" "[ \"\$($WP option get woocommerce_cart_page_id)\" = '$EN_CART' ] && [ \"\$($WP option get woocommerce_checkout_page_id)\" = '$EN_CHECKOUT' ]"
check "front page setting names the English home page" "[ \"\$($WP option get page_on_front)\" = '$EN_FRONT' ]"
check "cart and checkout pages not trashed" "[ \"\$($WP post get $EN_CART --field=post_status)\" = publish ] && [ \"\$($WP post get $EN_CHECKOUT --field=post_status)\" = publish ]"
check "/he/ answers in Hebrew"          "curl -s '$BASE/he/' | grep -q 'lang=\"he-IL\"'"

$WP option patch update shevach_core_settings he_public false --format=json >/dev/null
echo
echo "hebrew-button: $pass passed, $fail failed"
[ $fail = 0 ]
