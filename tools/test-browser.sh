#!/usr/bin/env bash
# Browser checks (Playwright + axe) for the homepage, shop pages, store features, content
# pages, cart/checkout/account, the delivery/pickup choice and the checkout terms checkbox, EN and HE. Opens the Hebrew site for the run and closes it again.
# Local sites only: resets the password of the test customer "customer-test" and places orders.
# Usage: tools/test-browser.sh [base]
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
# The content test sends the contact form four times: start with an empty rate limit.
$WP transient delete --all >/dev/null
node tools/browser/test-content.js "$BASE" | grep -E "^FAIL|^   |passed" || status=1
# Test customer with a fresh random password, handed over in the environment only.
SHEVACH_TEST_USER=customer-test
SHEVACH_TEST_PASS=$(openssl rand -hex 16)
if $WP user get "$SHEVACH_TEST_USER" --field=ID >/dev/null 2>&1; then
  $WP user update "$SHEVACH_TEST_USER" --user_pass="$SHEVACH_TEST_PASS" --skip-email >/dev/null
else
  $WP user create "$SHEVACH_TEST_USER" customer-test@example.com --role=customer --first_name=Test --last_name=Customer --user_pass="$SHEVACH_TEST_PASS" >/dev/null
fi
export SHEVACH_TEST_USER SHEVACH_TEST_PASS
# The cart/checkout test buys less than the minimum order: no minimum for it, then as it was.
min_before=$($WP eval 'echo \Shevach\Core\Settings::get( "min_order" );')
$WP eval '$s = (array) get_option( "shevach_core_settings" ); $s["min_order"] = 0; update_option( "shevach_core_settings", $s );'
SHEVACH_WP="$WP" node tools/browser/test-checkout.js "$BASE" | grep -E "^FAIL|^   |passed" || status=1
MIN="$min_before" $WP eval '$s = (array) get_option( "shevach_core_settings" ); $s["min_order"] = (float) getenv( "MIN" ); update_option( "shevach_core_settings", $s );'
SHEVACH_WP="$WP" node tools/browser/test-pickup.js "$BASE" | grep -E "^FAIL|^   |passed" || status=1
# Terms checkbox at checkout: a terms page for the run (the privacy policy stands in), then the setting comes back.
terms_before=$($WP option get woocommerce_terms_page_id 2>/dev/null || true)
$WP option update woocommerce_terms_page_id "$($WP post list --post_type=page --name=privacy-policy --field=ID)" >/dev/null
wc_he=0; [ -f "$($WP eval 'echo WP_LANG_DIR;')/plugins/woocommerce-he_IL.mo" ] && wc_he=1
$WP eval '$s = (array) get_option( "shevach_core_settings" ); $s["min_order"] = 0; update_option( "shevach_core_settings", $s );'
SHEVACH_WC_HE=$wc_he node tools/browser/test-terms.js "$BASE" | grep -E "^FAIL|^   |passed" || status=1
MIN="$min_before" $WP eval '$s = (array) get_option( "shevach_core_settings" ); $s["min_order"] = (float) getenv( "MIN" ); update_option( "shevach_core_settings", $s );'
if [ -n "$terms_before" ]; then $WP option update woocommerce_terms_page_id "$terms_before" >/dev/null; else $WP option delete woocommerce_terms_page_id >/dev/null; fi
exit $status
