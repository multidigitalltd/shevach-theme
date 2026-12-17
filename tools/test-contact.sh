#!/usr/bin/env bash
# Contact form checks against a LOCAL site (mail goes to the local PHP mail() sink).
# Usage: tools/test-contact.sh [BASE_URL]
set -uo pipefail
BASE="${1:-http://localhost:8080}"
API="$BASE/wp-json/shevach/v1/contact"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}
token() { curl -s "$API/token" | sed -E 's/.*"token":"([^"]+)".*/\1/'; }
post() { curl -s -o /dev/null -w '%{http_code}' -X POST "$API" "$@"; }

# Fresh start for the rate limit.
wp --allow-root --path="${WP_PATH:-/home/user/wp-local/public}" transient delete --all >/dev/null 2>&1

check "token endpoint not cacheable" "$(curl -s -D - -o /dev/null "$API/token" | grep -i '^cache-control' | grep -c no-store)" "1"
check "no token -> 400"          "$(post --form-string name=A --form-string phone=0501234567 --form-string consent=1)" "400"
check "bad token -> 401"         "$(post --form-string token=bad --form-string name=A --form-string phone=0501234567 --form-string consent=1)" "401"
T=$(token)
check "missing consent -> 400"   "$(post --form-string token="$T" --form-string name=A --form-string phone=0501234567)" "400"
check "no email/phone -> 400"    "$(post --form-string token="$T" --form-string name=A --form-string consent=1)" "400"
check "honeypot -> 200 (silent)" "$(post --form-string token="$T" --form-string name=A --form-string phone=0501234567 --form-string consent=1 --form-string company=spam)" "200"
check "valid -> 200"             "$(post --form-string token="$T" --form-string name='Test <b>User</b>' --form-string email=test@example.com --form-string phone=0501234567 --form-string consent=1)" "200"
# Contact page form: message box and a separate marketing opt-in.
MAIL="${WP_PATH:-/home/user/wp-local/public}/wp-content/mail.log"
: > "$MAIL"
check "message + opt-in -> 200" "$(post --form-string token="$T" --form-string name=Dana --form-string email=dana@example.com --form-string message=$'Line one\n<script>x</script>Line two' --form-string consent=1 --form-string marketing_offered=1 --form-string marketing=1)" "200"
check "mail has the message"      "$(grep -c 'Line one' "$MAIL")" "1"
check "mail strips tags"          "$(grep -c '<script>' "$MAIL")" "0"
check "mail records opt-in yes"   "$(grep -c 'Agrees to receive promotional emails: Yes' "$MAIL")" "1"
: > "$MAIL"
post --form-string token="$T" --form-string name=Dana --form-string email=dana@example.com --form-string consent=1 --form-string marketing_offered=1 >/dev/null
check "mail records opt-in no"    "$(grep -c 'Agrees to receive promotional emails: No' "$MAIL")" "1"
for i in 4 5; do post --form-string token="$T" --form-string name=A --form-string phone=0501234567 --form-string consent=1 >/dev/null; done
check "6th in 10 min -> 429"     "$(post --form-string token="$T" --form-string name=A --form-string phone=0501234567 --form-string consent=1)" "429"

# No-JS fallback (admin-post.php): bad nonce redirects back with ?contact=expired.
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -e "$BASE/" -X POST "$BASE/wp-admin/admin-post.php" --form-string action=shevach_contact --form-string token=bad --form-string name=A)
check "no-JS bad nonce -> expired" "$(echo "$loc" | grep -c 'contact=expired&cf=contact#contact')" "1"
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -e "$BASE/contact-us/" -X POST "$BASE/wp-admin/admin-post.php" --form-string action=shevach_contact --form-string token=bad --form-string anchor=contact-page)
check "no-JS returns to the page form" "$(echo "$loc" | grep -c 'cf=contact-page#contact-page')" "1"
check "status only in that form" "$(curl -s "$BASE/contact-us/?contact=expired&cf=contact-page" | grep -c 'The form expired')" "1"
loc=$(curl -s -o /dev/null -w '%{redirect_url}' -e "https://evil.example/" -X POST "$BASE/wp-admin/admin-post.php" --form-string action=shevach_contact --form-string token=bad)
check "no-JS foreign referer -> stays on site" "$(echo "$loc" | grep -c "^$BASE")" "1"
check "status message shown" "$(curl -s "$BASE/?contact=expired" | grep -c 'The form expired')" "1"
check "unknown status ignored" "$(curl -s "$BASE/?contact=%3Cscript%3E" | grep -c '&lt;script\|<script>alert')" "0"

wp --allow-root --path="${WP_PATH:-/home/user/wp-local/public}" transient delete --all >/dev/null 2>&1
echo "== $pass passed, $fail failed"
[[ $fail -eq 0 ]]
