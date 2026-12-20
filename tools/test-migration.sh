#!/usr/bin/env bash
# Round-trip test of `wp shevach wpml` on the local site:
# back up the DB, turn the site into a WPML-style site (Hebrew copies), migrate, verify,
# clean up, check Hebrew URLs over HTTP, run the routing tests, then restore the DB.
# Usage: tools/test-migration.sh [BASE_URL]
set -u
BASE="${1:-http://localhost:8080}"
WP="${WP:-wp --allow-root --path=/home/user/wp-local/public}"
DIR="$(cd "$(dirname "$0")" && pwd)"
TMP="$(mktemp -d)"
pass=0; fail=0
ok()   { pass=$((pass+1)); echo "PASS  $1"; }
bad()  { fail=$((fail+1)); echo "FAIL  $1"; }
step() { # name command...
  local name="$1"; shift
  if "$@" >"$TMP/out.txt" 2>&1; then ok "$name"; else bad "$name"; sed 's/^/      /' "$TMP/out.txt" | tail -25; fi
}
not()  { ! "$@"; }

$WP db export "$TMP/before.sql" --quiet || { echo "DB backup failed"; exit 1; }
restore() {
  # The import does not drop tables the dump lacks: remove the WPML fixture tables first.
  $WP db query "DROP TABLE IF EXISTS $($WP db prefix)icl_translations, $($WP db prefix)icl_strings, $($WP db prefix)icl_string_translations"
  $WP db import "$TMP/before.sql" --quiet && $WP cache flush --quiet && echo "DB restored."; rm -rf "$TMP"
}
trap restore EXIT

echo "== Build a WPML-style site"
step "no WPML data before"            not $WP shevach wpml status
step "fixture"                        $WP eval-file "$DIR/migration/make-wpml-fixture.php" "$TMP/expected.json"
step "status"                         $WP shevach wpml status
grep -q "Hebrew-only" "$TMP/out.txt" && ok "status lists the Hebrew-only page" || bad "status lists the Hebrew-only page"
step "verify fails before migrate"    not $WP shevach wpml verify
step "cleanup refuses before migrate" not $WP shevach wpml cleanup --yes

echo "== Migrate"
$WP db export "$TMP/fixture.sql" --quiet
step "migrate --dry-run"              $WP shevach wpml migrate --dry-run --orders
$WP db export "$TMP/after-dry.sql" --quiet
# The dry run must not write: compare the data (dump headers carry a timestamp).
if diff <(grep -v '^-- ' "$TMP/fixture.sql") <(grep -v '^-- ' "$TMP/after-dry.sql") >/dev/null; then ok "dry run changed nothing"; else
  # Name the tables, so a background write (cron, transients) can be told from the migration.
  bad "dry run changed nothing: $(diff <(grep -v '^-- ' "$TMP/fixture.sql") <(grep -v '^-- ' "$TMP/after-dry.sql") | grep -o '^[<>] INSERT INTO `[a-z0-9_]*`' | sort -u | tr '\n' ' ')"
fi
step "migrate"                        $WP shevach wpml migrate --orders
cat "$TMP/out.txt" | sed 's/^/      /'
step "migrate again changes nothing"  $WP shevach wpml migrate --orders
grep -q "Nothing to change" "$TMP/out.txt" && ok "second run: nothing to change" || bad "second run: nothing to change"
step "values round-trip"              $WP eval-file "$DIR/migration/check-wpml.php" "$TMP/expected.json" migrated
tail -1 "$TMP/out.txt" | sed 's/^/      /'
step "verify (URLs unchanged)"        $WP shevach wpml verify --save-urls="$TMP/urls.csv"
tail -2 "$TMP/out.txt" | sed 's/^/      /'

echo "== Clean up"
step "cleanup --dry-run"              $WP shevach wpml cleanup --dry-run
step "cleanup refuses on production"  not $WP shevach wpml cleanup --yes --require="$DIR/migration/as-production.php"
step "cleanup"                        $WP shevach wpml cleanup --yes --backup="$TMP/backup.json"
[ -s "$TMP/backup.json" ] && ok "backup written" || bad "backup written"
step "copies retired"                 $WP eval-file "$DIR/migration/check-wpml.php" "$TMP/expected.json" cleaned
tail -1 "$TMP/out.txt" | sed 's/^/      /'
step "verify after cleanup"           $WP shevach wpml verify
step "cleanup again: nothing to do"   $WP shevach wpml cleanup --yes
step "migrate after cleanup"          $WP shevach wpml migrate --orders
grep -q "copied" "$TMP/out.txt" && bad "migrate after cleanup copies nothing" || ok "migrate after cleanup copies nothing"
step "values intact after re-run"     $WP eval-file "$DIR/migration/check-wpml.php" "$TMP/expected.json" migrated

echo "== Hebrew URLs over HTTP"
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
$WP rewrite flush --quiet
total=0; good=0
while IFS=, read -r old new; do
  [ "$old" = "old" ] && continue
  new="${new//\"/}"; old="${old//\"/}"
  total=$((total+1))
  # Sample: every page and term, every 25th product.
  case "$new" in */product/*) [ $((total % 25)) = 0 ] || continue;; esac
  out=$(curl -g -s -o /dev/null -w '%{http_code} %{redirect_url}' "$new"); code="${out%% *}"; loc="${out#* }"
  # Checkout with an empty cart sends you to the (Hebrew) cart: fine. A retired page
  # (pages.json "redirect_to", e.g. the old area list) 301s to its Hebrew replacement, which must answer 200.
  if [ "$code" = 301 ] && case "$loc" in "$BASE/he/"*) true;; *) false;; esac; then
    code=$(curl -g -s -o /dev/null -w '%{http_code}' "$loc")
    [ "$code" = 200 ] || code="301 -> $code"
  fi
  if [ "$code" = 200 ] || { [ "$code" = 302 ] && case "$loc" in "$BASE/he/"*) true;; *) false;; esac; }; then good=$((good+1)); else bad "HE URL $new -> $code"; fi
done < "$TMP/urls.csv"
[ "$good" -gt 0 ] && ok "HE URLs answer 200 ($good sampled of $total)" || bad "HE URLs sampled"
$WP option patch update shevach_core_settings he_public false --format=json >/dev/null

echo "== Hebrew attribute names"
step "attribute name field"           $WP eval-file "$DIR/migration/check-attributes.php"
sed 's/^/      /' "$TMP/out.txt"
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
url=$($WP eval 'Shevach\Core\I18n\Attributes::set("sizes","גדלים"); $i=get_posts(["post_type"=>"product","numberposts"=>1,"fields"=>"ids","tax_query"=>[["taxonomy"=>"product_type","field"=>"slug","terms"=>"variable"]]]); echo $i?get_permalink($i[0]):"";')
if [ -n "$url" ]; then
  curl -sL "${url/$BASE\//$BASE/he/}" | grep -q 'for="pa_sizes">גדלים' && ok "HE product shows the Hebrew attribute name" || bad "HE product shows the Hebrew attribute name"
  curl -s "$url" | grep -q 'for="pa_sizes">Sizes' && ok "EN product keeps the English name" || bad "EN product keeps the English name"
fi
$WP option patch update shevach_core_settings he_public false --format=json >/dev/null

echo "== Routing tests on the migrated site"
if bash "$DIR/test-i18n.sh" "$BASE" >"$TMP/i18n.txt" 2>&1; then ok "test-i18n.sh: $(tail -1 "$TMP/i18n.txt")"; else bad "test-i18n.sh"; grep FAIL "$TMP/i18n.txt" | sed 's/^/      /'; fi

echo
echo "migration: $pass passed, $fail failed"
[ $fail = 0 ]
