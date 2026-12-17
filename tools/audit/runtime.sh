#!/usr/bin/env bash
# Runtime compliance audit of the local site (standard: performance, security headers, SEO,
# accessibility basics, PHP notices, query counts). Hebrew is opened for the run and closed after.
# Usage: tools/audit/runtime.sh [report.md]
set -u
DIR="$(cd "$(dirname "$0")" && pwd)"
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
CONTENT="$($WP eval 'echo WP_CONTENT_DIR;')"
OUT="${1:-$DIR/../../docs/phase8/runtime-report.md}"
TMP="$(mktemp -d)"
PROBE="$CONTENT/mu-plugins/zz-shevach-audit-probe.php"
LOG="$CONTENT/debug.log"

cleanup() {
  rm -f "$PROBE" "$CONTENT/shevach-audit.jsonl"
  $WP option patch update shevach_core_settings he_public false --format=json >/dev/null
  rm -rf "$TMP"
}
trap cleanup EXIT

cp "$DIR/probe.php" "$PROBE"
rm -f "$CONTENT/shevach-audit.jsonl"
before=$( [ -f "$LOG" ] && wc -c <"$LOG" || echo 0 )
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
$WP transient delete --all >/dev/null 2>&1

$WP eval-file "$DIR/pages.php" >"$TMP/pages.json" || exit 1
NODE_PATH="$(npm root -g)" node "$DIR/runtime.js" "$TMP/pages.json" "$TMP/results.json" || exit 1
[ -f "$LOG" ] && tail -c +"$((before + 1))" "$LOG" >"$TMP/debug-new.log" || : >"$TMP/debug-new.log"

mkdir -p "$(dirname "$OUT")"
node "$DIR/report.js" "$TMP/results.json" "$CONTENT/shevach-audit.jsonl" "$TMP/debug-new.log" "$OUT"
