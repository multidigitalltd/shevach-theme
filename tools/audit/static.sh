#!/usr/bin/env bash
# Static compliance scan against docs/standard.md (security, code quality, PHP 8.3).
# Scans the shipped code only: theme + plugin, without vendor/, built assets and translations.
# Usage: tools/audit/static.sh        Exit code 1 when a "FAIL" check fails.
set -u
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT" || exit 1
SRC=(theme/shevach-theme plugin/shevach-core)
EXCL=(--exclude-dir=vendor --exclude-dir=node_modules --exclude-dir=dist --exclude-dir=languages)
pass=0; fail=0; warn=0
ok()   { pass=$((pass+1)); echo "PASS  $1"; }
bad()  { fail=$((fail+1)); echo "FAIL  $1"; [ -n "${2:-}" ] && echo "$2" | sed 's/^/      /'; }
note() { warn=$((warn+1)); echo "NOTE  $1"; [ -n "${2:-}" ] && echo "$2" | sed 's/^/      /'; }
hits() { grep -rnE "$1" "${SRC[@]}" "${EXCL[@]}" --include="$2" 2>/dev/null; }
none() { # name regex glob
  local out; out=$(hits "$2" "$3")
  if [ -z "$out" ]; then ok "$1"; else bad "$1" "$out"; fi
}

echo "== Security (standard §2)"
none "no eval/exec/shell_exec/system/passthru/proc_open/popen/assert" '\b(eval|exec|shell_exec|system|passthru|proc_open|popen|create_function|assert)[[:space:]]*\(' '*.php'
none "no base64 encode/decode" 'base64_(en|de)code' '*.php'
none "no backtick shell execution" '^[^/*#]*`[^`]*\$[^`]*`' '*.php'
none "redirects use wp_safe_redirect" '[^_]wp_redirect[[:space:]]*\(' '*.php'
none "no unserialize of request data" 'unserialize[[:space:]]*\([[:space:]]*\$_' '*.php'
none "no extract()" '\bextract[[:space:]]*\(' '*.php'
none "no file uploads handled (\$_FILES)" '\$_FILES' '*.php'
none "no raw SQL with SELECT *" 'SELECT \*' '*.php'

# Every REST route declares a permission_callback (within its register_rest_route call).
missing=$(for f in $(hits 'register_rest_route' '*.php' | cut -d: -f1 | sort -u); do
  awk -v f="$f" '/register_rest_route/{inside=1; depth=0; start=NR; found=0}
    inside{ n=gsub(/\(/,"("); m=gsub(/\)/,")"); depth+=n-m; if ($0 ~ /permission_callback/) found=1;
      if (depth<=0 && NR>start) { if(!found) print f":"start; inside=0 } }' "$f"
done)
routes=$(hits 'register_rest_route' '*.php' | wc -l)
[ -z "$missing" ] && ok "every REST route has a permission_callback ($routes routes)" || bad "REST routes without permission_callback" "$missing"
# No route left open with __return_true unless it is a public read (documented next to it).
open=$(hits "permission_callback'[[:space:]]*=>[[:space:]]*'__return_true'" '*.php')
[ -z "$open" ] && ok "no REST route uses __return_true" || note "public REST routes (__return_true): check each is read-only or nonce-checked" "$open"

# Data-changing handlers (admin-post, AJAX, REST callbacks) verify a nonce and, for logged-in
# actions, a capability. Heuristic: each file that registers a handler calls a nonce check.
# (Read-only GET routes such as the live search are public catalogue data and need none.)
for f in $(hits "(wp_ajax_|admin_post_|'methods'[[:space:]]*=>[[:space:]]*('(POST|PUT|PATCH|DELETE)'|\\\\?WP_REST_Server::(CREATABLE|EDITABLE|DELETABLE)))" '*.php' | cut -d: -f1 | sort -u); do
  if grep -qE 'wp_verify_nonce|check_ajax_referer|check_admin_referer|wp_rest' "$f"; then ok "nonce check in $(basename "$f")"; else bad "no nonce check in $f"; fi
done
# Admin screens that save data check a capability.
for f in $(hits "(register_setting|update_option|update_term_meta|update_post_meta)[[:space:]]*\\(" '*.php' | grep -v '/migration/' | cut -d: -f1 | sort -u); do
  if grep -qE "current_user_can|register_setting|'manage_options'" "$f"; then ok "capability check in $(basename "$f")"; else note "writes without a capability check in $(basename "$f") (check it is not user-reachable)"; fi
done

echo "== Code quality (standard §3)"
none "no var_dump/print_r/error_log/debug_print_backtrace" '\b(var_dump|print_r|error_log|debug_print_backtrace|debug_zval_dump)[[:space:]]*\(' '*.php'
none "no console.* or debugger in JS sources" '\bconsole\.(log|debug|info|warn|trace)|\bdebugger\b' '*.js'
dist_debug=$(grep -rnE 'console\.(log|debug|info|trace)|\bdebugger\b' theme/shevach-theme/assets/dist plugin/shevach-core/assets/dist 2>/dev/null)
[ -z "$dist_debug" ] && ok "no console.* or debugger in built JS" || bad "debug code in built JS" "$dist_debug"
jq=$(hits '\bjQuery\b|\$\(' '*.js' | grep -vE ':[0-9]+:[[:space:]]*(\*|//)')
[ -z "$jq" ] && ok "no jQuery in theme/plugin JS (WooCommerce's own checkout scripts aside)" || bad "jQuery in theme/plugin JS" "$jq"
none "no TODO/FIXME left" '\b(TODO|FIXME|XXX)\b' '*.php'

if vendor/bin/phpcs -q --report=summary >/tmp/shevach-phpcs.txt 2>&1; then ok "PHPCS (WordPress Coding Standards): clean"; else bad "PHPCS" "$(tail -15 /tmp/shevach-phpcs.txt)"; fi
if vendor/bin/phpcs -q --standard=PHPCompatibilityWP --runtime-set testVersion 8.3- --extensions=php "${SRC[@]}" --ignore='*/vendor/*,*/node_modules/*' --report=summary >/tmp/shevach-phpcompat.txt 2>&1; then
  ok "PHPCompatibilityWP: compatible with PHP 8.3+"
else bad "PHPCompatibilityWP 8.3+" "$(tail -15 /tmp/shevach-phpcompat.txt)"; fi
lint=$(find "${SRC[@]}" -name '*.php' -not -path '*/vendor/*' -print0 | xargs -0 -n1 php -l 2>&1 | grep -v '^No syntax errors')
[ -z "$lint" ] && ok "php -l ($(php -r 'echo PHP_VERSION;')): no syntax errors" || bad "php -l" "$lint"

echo "== Data (standard §1: autoload, tables)"
autoload=$(hits "(add|update)_option\([^;]*,[[:space:]]*true[[:space:]]*\)" '*.php')
note "options saved with autoload=true (must be small)" "${autoload:-none}"
none "no custom tables created" 'CREATE TABLE' '*.php'

echo "== Front end"
inner=$(hits 'innerHTML|insertAdjacentHTML|outerHTML' '*.js')
note "HTML injected by JS (sources must be trusted/escaped server-side)" "${inner:-none}"

echo
echo "static: $pass passed, $fail failed, $warn notes"
[ $fail = 0 ]
