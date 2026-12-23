#!/usr/bin/env bash
# Hebrew category names (1.9.13) against a LOCAL site: once, the English categories get the
# old site's Hebrew names where theirs is empty (a name filled in by hand is kept), a WPML
# Hebrew twin with the same slug is left alone, and the Hebrew site then shows Hebrew in the
# rail, the menu and on the category page. Puts the names and the setting back as they were.
# Usage: tools/test-category-names.sh [BASE_URL]
set -uo pipefail
BASE="${1:-http://localhost:8080}"
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}
he_public() { $WP option patch update shevach_core_settings he_public "$1" --format=json >/dev/null; }
he_name() { $WP eval "\$t = shevach_theme_english_category( '$1' ); echo \$t ? get_term_meta( \$t->term_id, '_shevach_he_name', true ) : 'none';"; }
NAMES_BEFORE=$($WP eval '$o = array(); foreach ( get_terms( array( "taxonomy" => "product_cat", "hide_empty" => false ) ) as $t ) { $o[ $t->term_id ] = get_term_meta( $t->term_id, "_shevach_he_name", true ); } echo wp_json_encode( $o );')
FLAG_BEFORE=$($WP option get shevach_theme_category_names_he 2>/dev/null || true)
cleanup() {
  $WP eval 'foreach ( array( "test-he-twin", "test-he-only" ) as $s ) { foreach ( get_terms( array( "taxonomy" => "product_cat", "hide_empty" => false, "meta_key" => "_shevach_test", "meta_value" => $s ) ) as $t ) { wp_delete_term( $t->term_id, "product_cat" ); } }' >/dev/null
  NAMES="$NAMES_BEFORE" $WP eval 'foreach ( json_decode( getenv( "NAMES" ), true ) as $id => $v ) { if ( "" === $v ) { delete_term_meta( (int) $id, "_shevach_he_name" ); } else { update_term_meta( (int) $id, "_shevach_he_name", $v ); } } shevach_theme_flush_category_tree();' >/dev/null
  if [ -n "$FLAG_BEFORE" ]; then $WP option update shevach_theme_category_names_he "$FLAG_BEFORE" >/dev/null; else $WP option delete shevach_theme_category_names_he >/dev/null 2>&1; fi
  he_public false
}
trap cleanup EXIT

# As on the live site: no Hebrew names on the English categories, a WPML Hebrew twin that
# shares the slug "vegetables", and a Hebrew-only category.
$WP eval 'foreach ( get_terms( array( "taxonomy" => "product_cat", "hide_empty" => false ) ) as $t ) { delete_term_meta( $t->term_id, "_shevach_he_name" ); }' >/dev/null
$WP eval 'global $wpdb;
  $twin = wp_insert_term( "ירקות", "product_cat", array( "slug" => "test-he-twin" ) );
  $wpdb->update( $wpdb->terms, array( "slug" => "vegetables" ), array( "term_id" => $twin["term_id"] ) ); clean_term_cache( $twin["term_id"], "product_cat" );
  add_term_meta( $twin["term_id"], "_shevach_test", "test-he-twin" );
  $only = wp_insert_term( "רק בעברית", "product_cat", array( "slug" => "test-he-only" ) );
  add_term_meta( $only["term_id"], "_shevach_test", "test-he-only" );' >/dev/null
check "twin: two categories share the slug vegetables" "$($WP eval 'echo count( get_terms( array( "taxonomy" => "product_cat", "slug" => "vegetables", "hide_empty" => false ) ) );')" "2"
check "a Hebrew-only category is not taken as English" "$($WP eval 'echo shevach_theme_english_category( "test-he-only" ) ? "found" : "none";')" "none"
# A Hebrew name somebody already typed in.
$WP eval '$t = shevach_theme_english_category( "platters" ); update_term_meta( $t->term_id, "_shevach_he_name", "מגשים שלנו" );' >/dev/null

# A visitor does not run it; the first admin visit (here WP-CLI) does, once.
$WP option delete shevach_theme_category_names_he >/dev/null 2>&1
curl -s -o /dev/null "$BASE/"
check "a visit does not fill the names" "$(he_name fruit)" ""
$WP eval 'shevach_theme_adopt_category_names();' >/dev/null
check "Fruit -> פירות" "$(he_name fruit)" "פירות"
check "Groceries & Drinks -> מכולת ומשקאות" "$(he_name baking-pantry-basics)" "מכולת ומשקאות"
check "Cut Up & Washed Fruit -> פירות חתוכים ושטופים" "$(he_name fresh-fruit)" "פירות חתוכים ושטופים"
check "Vegetables (English one of the twins) -> ירקות" "$(he_name vegetables)" "ירקות"
check "the Hebrew twin is left alone" "$($WP eval 'foreach ( get_terms( array( "taxonomy" => "product_cat", "slug" => "vegetables", "hide_empty" => false ) ) as $t ) { if ( preg_match( "/\p{Hebrew}/u", $t->name ) ) { echo get_term_meta( $t->term_id, "_shevach_he_name", true ) ? "changed" : "untouched"; } }')" "untouched"
check "a Hebrew name filled in by hand is kept" "$(he_name platters)" "מגשים שלנו"
missing=$($WP eval '$names = require SHEVACH_THEME_DIR . "/import/category-names-he.php"; $m = array(); foreach ( $names as $slug => $n ) { $t = shevach_theme_english_category( $slug ); if ( $t && "" === get_term_meta( $t->term_id, "_shevach_he_name", true ) ) { $m[] = $slug; } } echo implode( ",", $m );')
check "every category of the list has its Hebrew name" "$missing" ""
$WP eval '$t = shevach_theme_english_category( "fruit" ); delete_term_meta( $t->term_id, "_shevach_he_name" );' >/dev/null
$WP eval 'shevach_theme_adopt_category_names();' >/dev/null
check "done once only" "$(he_name fruit)" ""
$WP eval '$t = shevach_theme_english_category( "fruit" ); update_term_meta( $t->term_id, "_shevach_he_name", "פירות" ); shevach_theme_flush_category_tree();' >/dev/null

# The Hebrew site.
he_public true
HE_HOME=$(curl -s "$BASE/" | grep -o 'hreflang="he" href="[^"]*"' | head -1 | sed 's/.*href="//; s/"$//')
page=$(curl -s "$HE_HOME?x=$RANDOM")
check "HE rail: first icon says פירות" "$(printf '%s' "$page" | grep -o 'class="rail__link"[^>]*data-tip="[^"]*"' | head -1 | sed 's/.*data-tip="//; s/"$//')" "פירות"
check "HE menu: first group says פירות" "$(printf '%s' "$page" | tr '\n' ' ' | grep -o 'class="oc-cats__link"[^>]*>[^<]*<img[^>]*>[^<]*' | head -1 | sed 's/.*>//; s/^[[:space:]]*//; s/[[:space:]]*$//')" "פירות"
HE_CAT=$(curl -s "$BASE/product-category/fruit/" | grep -o 'hreflang="he" href="[^"]*"' | head -1 | sed 's/.*href="//; s/"$//')
check "HE category page: heading פירות" "$(curl -s "$HE_CAT?x=$RANDOM" | tr '\n' ' ' | grep -o 'id="archive-title".\{0,600\}' | sed 's/<[^>]*>/|/g' | tr -s '| ' | cut -d'|' -f2 | sed 's/^ *//; s/ *$//')" "פירות"
check "EN category page keeps English" "$(curl -s "$BASE/product-category/fruit/?x=$RANDOM" | grep -o '<title>[^<]*' | sed 's/<title>//; s/ [-&].*//')" "Fruit"

echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
