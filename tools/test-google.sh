#!/usr/bin/env bash
# Log in with Google (core/includes/account/class-google-login.php), end to end over HTTP:
# the button, the start (state cookie, PKCE, WP Social's keys and address), the return
# (state checks, token exchange, verified email), which account logs in (linked here, linked
# by WP Social, same email, new customer), refusals (staff, other Google account, cancelled,
# Google error), the theme's own keys, the switch, WP Social still active, the settings.
# Google's servers are mocked inside WordPress (pre_http_request): no request leaves.
# LOCAL site only: the database is exported first and restored at the end.
# Usage: tools/test-google.sh
set -uo pipefail
cd "$(dirname "$0")/.."
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
BASE="${BASE:-http://localhost:8080}"
MU="$WP_PATH/wp-content/mu-plugins/zz-test-google.php"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { rm -f "$MU"; $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ev() { $WP eval "$1" 2>/dev/null; }

mkdir -p "$(dirname "$MU")"
cat > "$MU" <<'PHP'
<?php
// Test only (tools/test-google.sh): Google's token and userinfo endpoints, answered here.
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$t = get_option( 'shevach_test_google' );
		if ( ! is_array( $t ) ) {
			return $pre;
		}
		$reply = static fn( int $code, $body ) => array( 'headers' => array(), 'body' => wp_json_encode( $body ), 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
		if ( str_starts_with( $url, 'https://oauth2.googleapis.com/token' ) ) {
			update_option( 'shevach_test_google_token', $args['body'] );
			return 200 === ( $t['token'] ?? 200 ) ? $reply( 200, array( 'access_token' => 'test-access', 'token_type' => 'Bearer' ) ) : $reply( 400, array( 'error' => 'invalid_grant' ) );
		}
		if ( str_starts_with( $url, 'https://openidconnect.googleapis.com/v1/userinfo' ) ) {
			return 'Bearer test-access' === ( $args['headers']['Authorization'] ?? '' ) ? $reply( 200, $t['profile'] ) : $reply( 401, array() );
		}
		return $pre;
	},
	10,
	3
);
if ( get_option( 'shevach_test_wp_social' ) && ! class_exists( 'WP_Social', false ) ) {
	class WP_Social {} // phpcs:ignore
}
PHP

ROUTE="$BASE/wp-json/wslu-social-login/type/google"
ACCOUNT="$BASE/my-account/"
# Google answers with this profile (sub, email, verified).
profile() { SUB="$1" EMAIL="$2" VERIFIED="${3:-true}" TOKEN="${4:-200}" ev 'update_option( "shevach_test_google", array( "token" => (int) getenv( "TOKEN" ), "profile" => array( "sub" => getenv( "SUB" ), "email" => getenv( "EMAIL" ), "email_verified" => "true" === getenv( "VERIFIED" ), "given_name" => "Test", "family_name" => "Google" ) ) );'; }
# Start a login in a fresh cookie jar; sets START (headers) and STATE.
start() { rm -f "$TMP/jar"; START=$(curl -s -o /dev/null -D - -c "$TMP/jar" "$ROUTE?redirect_to=$(python3 -c 'import sys,urllib.parse; print(urllib.parse.quote(sys.argv[1], safe=""))' "${1:-$ACCOUNT}")"); STATE=$(echo "$START" | tr -d '\r' | grep -i '^location:' | python3 -c 'import sys,urllib.parse; u=sys.stdin.read().split(" ",1)[-1].strip(); print(urllib.parse.parse_qs(urllib.parse.urlparse(u).query).get("state",[""])[0])'); }
# Come back from Google; sets BACK (headers).
finish() { BACK=$(curl -s -o /dev/null -D - -b "$TMP/jar" -c "$TMP/jar" "$ROUTE?${1:-code=test-code&state=$STATE}"); }
loc() { echo "$1" | tr -d '\r' | grep -i '^location:' | head -1 | cut -d' ' -f2-; }
# The login cookie's user, or "none".
who() { grep -o 'wordpress_logged_in_[a-f0-9]*[[:space:]]*[^[:space:]]*' "$TMP/jar" | awk '{print $2}' | python3 -c 'import sys,urllib.parse; v=sys.stdin.read().strip(); print(urllib.parse.unquote(v).split("|")[0] if v else "none")'; }
ADMIN=$($WP user list --role=administrator --field=user_email | head -1)
CUSTOMER_ID=$($WP user list --role=customer --field=ID | head -1)
CUSTOMER=$($WP user get "$CUSTOMER_ID" --field=user_login)
CUSTOMER_EMAIL=$($WP user get "$CUSTOMER_ID" --field=user_email)
$WP option delete shevach_google_login >/dev/null 2>&1
$WP option update xs_provider_data '{"google":{"enable":1,"id":"wps-client-id","secret":"wps-secret"}}' --format=json >/dev/null

# The button.
PAGE=$(curl -s "$ACCOUNT")
check "button on My account (WP Social's keys)" "$(echo "$PAGE" | grep -c 'shevach-google__button')" "1"
check "button starts at WP Social's address" "$(echo "$PAGE" | grep -o 'href="[^"]*wslu-social-login/type/google?redirect_to=[^"]*"' | wc -l | tr -d ' ')" "1"

# The start.
start
check "start: to Google" "$(loc "$START" | cut -d'?' -f1)" "https://accounts.google.com/o/oauth2/v2/auth"
Q=$(loc "$START" | python3 -c 'import sys,urllib.parse,json; print(json.dumps({k:v[0] for k,v in urllib.parse.parse_qs(urllib.parse.urlparse(sys.stdin.read().strip()).query).items()}))')
check "start: client ID from WP Social" "$(echo "$Q" | python3 -c 'import sys,json; print(json.load(sys.stdin)["client_id"])')" "wps-client-id"
check "start: the same redirect URI as WP Social" "$(echo "$Q" | python3 -c 'import sys,json; print(json.load(sys.stdin)["redirect_uri"])')" "$ROUTE"
check "start: scope, PKCE S256, account chooser" "$(echo "$Q" | python3 -c 'import sys,json; d=json.load(sys.stdin); print(d["scope"], d["code_challenge_method"], d["prompt"], len(d["code_challenge"]))')" "openid email profile S256 select_account 43"
check "start: the state is in an HttpOnly cookie" "$(echo "$START" | tr -d '\r' | grep -i "^set-cookie: shevach_google_state=$STATE;" | grep -ci 'httponly')" "1"
check "start: not cached" "$(echo "$START" | tr -d '\r' | grep -i '^cache-control:' | grep -c 'no-store')" "1"

# A new customer.
profile "1000001" "new.google@example.com"
CHALLENGE=$(echo "$Q" | python3 -c 'import sys,json; print(json.load(sys.stdin)["code_challenge"])')
finish
check "new: back to My account" "$(loc "$BACK")" "$ACCOUNT"
check "new: logged in as the new account" "$(who)" "$($WP user get new.google@example.com --field=user_login 2>/dev/null)"
check "new: a customer, named, linked" "$($WP user get new.google@example.com --field=roles) $($WP user meta get new.google@example.com first_name) $($WP user meta get new.google@example.com shevach_google_sub)" "customer Test 1000001"
TOKEN_BODY=$(ev 'echo wp_json_encode( get_option( "shevach_test_google_token" ) );')
check "token request: secret, code, redirect URI" "$(echo "$TOKEN_BODY" | python3 -c 'import sys,json; d=json.load(sys.stdin); print(d["client_secret"], d["code"], d["grant_type"], d["redirect_uri"])')" "wps-secret test-code authorization_code $ROUTE"
check "token request: the PKCE verifier matches the challenge" "$(echo "$TOKEN_BODY" | python3 -c 'import sys,json,hashlib,base64; v=json.load(sys.stdin)["code_verifier"]; print(base64.urlsafe_b64encode(hashlib.sha256(v.encode()).digest()).decode().rstrip("="))')" "$CHALLENGE"
check "the state cookie is cleared" "$(grep -c "shevach_google_state[[:space:]]*$STATE" "$TMP/jar")" "0"
check "the same state twice: refused" "$(curl -s -o /dev/null -D - -b "shevach_google_state=$STATE" "$ROUTE?code=test-code&state=$STATE" | tr -d '\r' | grep -i '^location:' | grep -o 'shevach_google=[a-z]*')" "shevach_google=state"
check "again: the same account, no second one" "$(start; finish; who) $($WP user list --search='new.google@example.com' --search-columns=user_email --format=count)" "$($WP user get new.google@example.com --field=user_login) 1"

# State checks.
start
check "no cookie: refused" "$(curl -s -o /dev/null -D - "$ROUTE?code=test-code&state=$STATE" | tr -d '\r' | grep -i '^location:' | grep -o 'shevach_google=[a-z]*')" "shevach_google=state"
start
check "another state than the cookie: refused" "$(finish "code=test-code&state=wrong$STATE"; loc "$BACK" | grep -o 'shevach_google=[a-z]*') $(who)" "shevach_google=state none"
start
check "cancelled at Google" "$(finish "error=access_denied&state=$STATE"; loc "$BACK" | grep -o 'shevach_google=[a-z]*')" "shevach_google=cancelled"
start; profile "1000002" "x@example.com" true 400
check "Google refuses the code" "$(finish; loc "$BACK" | grep -o 'shevach_google=[a-z]*') $(who)" "shevach_google=google none"
start; profile "1000003" "unverified@example.com" false
check "email not verified: refused, no account" "$(finish; loc "$BACK" | grep -o 'shevach_google=[a-z]*') $($WP user list --search='unverified@example.com' --search-columns=user_email --format=count)" "shevach_google=email 0"

# Existing accounts.
start; profile "1000004" "$CUSTOMER_EMAIL"
check "same verified email: the existing customer" "$(finish; who)" "$CUSTOMER"
$WP user meta delete "$CUSTOMER_ID" shevach_google_sub >/dev/null
CUSTOMER_ID=$CUSTOMER_ID ev '$c = get_option( "_wps__user_cache__Google", array() ); $c["G2000001"] = array( "id" => (int) getenv( "CUSTOMER_ID" ), "username" => "x" ); update_option( "_wps__user_cache__Google", $c );'
start; profile "2000001" "changed.address@example.com"
check "linked by WP Social: that account" "$(finish; who)" "$CUSTOMER"
start; profile "3000001" "$CUSTOMER_EMAIL"
check "email linked to another Google account: refused" "$(finish; loc "$BACK" | grep -o 'shevach_google=[a-z]*') $(who)" "shevach_google=linked none"
start; profile "4000001" "$ADMIN"
check "staff (admin) email: refused" "$(finish; loc "$BACK" | grep -o 'shevach_google=[a-z]*') $(who)" "shevach_google=staff none"

# Where back goes.
start "https://evil.example/steal"; profile "1000001" "new.google@example.com"
check "an outside address to go back to: My account" "$(finish; loc "$BACK")" "$ACCOUNT"
start "$BASE/cart-2/"
check "back to the page it started from" "$(finish; loc "$BACK")" "$BASE/cart-2/"
start "$BASE/he/"
check "from the Hebrew site: Google in Hebrew" "$(loc "$START" | grep -o 'hl=[a-z]*')" "hl=iw"

# The theme's own keys, the switch, WP Social active.
ev 'update_option( "shevach_google_login", array( "enabled" => true, "id" => "theme-client-id", "secret" => "theme-secret" ) );'
start
check "theme's own keys come first" "$(loc "$START" | grep -o 'client_id=[a-z-]*')" "client_id=theme-client-id"
ev 'update_option( "shevach_google_login", array( "enabled" => false, "id" => "theme-client-id", "secret" => "theme-secret" ) );'
check "switched off: no button" "$(curl -s "$ACCOUNT" | grep -c 'shevach-google__button')" "0"
check "switched off: the address says so" "$(start; loc "$START" | grep -o 'shevach_google=[a-z]*')" "shevach_google=off"
ev 'delete_option( "shevach_google_login" ); delete_option( "xs_provider_data" );'
check "no keys anywhere: no button" "$(curl -s "$ACCOUNT" | grep -c 'shevach-google__button')" "0"
$WP option update xs_provider_data '{"google":{"enable":1,"id":"wps-client-id","secret":"wps-secret"}}' --format=json >/dev/null
$WP option update shevach_test_wp_social 1 >/dev/null
check "WP Social active: no button" "$(curl -s "$ACCOUNT" | grep -c 'shevach-google__button')" "0"
check "WP Social active: the theme leaves its address" "$(curl -s "$ROUTE" | python3 -c 'import sys,json; print(json.load(sys.stdin).get("code"))')" "rest_no_route"
$WP option delete shevach_test_wp_social >/dev/null
check "another provider: not found" "$(curl -s "$BASE/wp-json/wslu-social-login/type/facebook" | python3 -c 'import sys,json; print(json.load(sys.stdin).get("code"))')" "rest_no_route"

# The message, and the settings.
check "the message above the login form" "$(curl -s "$ACCOUNT?shevach_google=staff" | grep -c 'log in with their password')" "1"
check "an unknown message code: nothing" "$(curl -s "$ACCOUNT?shevach_google=%3Cscript%3E" | grep -c 'woocommerce-error')" "0"
check "settings: an empty secret keeps the saved one" "$(ev 'update_option( "shevach_google_login", array( "enabled" => true, "id" => "a", "secret" => "kept" ) ); echo \Shevach\Core\Account\Google_Login::sanitize( array( "enabled" => "1", "id" => " b ", "secret" => "" ) )["secret"];')" "kept"
check "settings: remove the secret" "$(ev 'echo "[", \Shevach\Core\Account\Google_Login::sanitize( array( "id" => "b", "secret" => "", "forget" => "1" ) )["secret"], "]";')" "[]"

# In a browser: EN on a desktop, HE on a phone (the Hebrew site open, Google keys set).
$WP option update xs_provider_data '{"google":{"enable":1,"id":"wps-client-id","secret":"wps-secret"}}' --format=json >/dev/null
ev 'delete_option( "shevach_google_login" ); $s = get_option( "shevach_core_settings", array() ); $s["he_public"] = true; update_option( "shevach_core_settings", $s );'
if node tools/browser/test-google.js "$BASE" "${SHOTS:-}" > "$TMP/browser.txt" 2>&1; then B=0; else B=1; fi
grep -E "^FAIL|passed|^   " "$TMP/browser.txt"
check "browser: the button and the message" "$B" "0"

echo "google: $pass passed, $fail failed"
[ "$fail" -eq 0 ]
