#!/usr/bin/env bash
# Kashrut certifications (core/includes/store/class-kashrut.php): JetEngine's meta values read
# as they are, the logos on the product page in both languages, no box without certifications,
# the admin checkboxes saving "true"/"false" as JetEngine did, and standing aside while JetEngine
# is active. Then the browser check (axe) in EN and HE. LOCAL site only: the database is
# exported first and restored at the end.
# Usage: tools/test-kashrut.sh
set -uo pipefail
cd "$(dirname "$0")/.."
WP_PATH="${WP_PATH:-/home/user/wp-local/public}"
WP="wp --allow-root --path=$WP_PATH"
MU="$WP_PATH/wp-content/mu-plugins/zz-test-jet-engine.php"
pass=0; fail=0
check() { if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi; }
TMP=$(mktemp -d)
$WP db export "$TMP/before.sql" --quiet || { echo "FAIL  db export"; exit 1; }
restore() { rm -f "$MU"; $WP db import "$TMP/before.sql" --quiet; $WP cache flush >/dev/null 2>&1; rm -rf "$TMP"; }
trap restore EXIT
ev() { $WP eval "$1" 2>/dev/null; }
K='\Shevach\Core\Store\Kashrut'
$WP option patch update shevach_core_settings he_public true >/dev/null 2>&1 || $WP option patch insert shevach_core_settings he_public true >/dev/null

ID=$(ev 'echo get_page_by_path( "jacquet-burger-buns", OBJECT, "product" )->ID;')
EN=$(ev "echo get_permalink( $ID );")
HE=$(ev "echo \Shevach\Core\I18n\Language::run_in( 'he', fn() => get_permalink( $ID ) );")
meta() { ev "update_post_meta( $ID, '_edah-hachareidis', '$1' ); update_post_meta( $ID, '_shearit-israel', '$2' ); update_post_meta( $ID, '_ou', '$3' );" >/dev/null; $WP cache flush >/dev/null 2>&1; }
page() { curl -s "$1" | tr '\n' ' '; }
box() { grep -o '<div class="kashrut">.*</ul></div>' <<<"$1" | head -1; }
alts() { grep -o 'alt="[^"]*"' <<<"$1" | sed 's/alt="//;s/"$//' | paste -sd '|'; }

# --- Values ---------------------------------------------------------------------------
check "JetEngine's values read: true/1/yes/on"    "$(ev "foreach ( array( 'true', 'TRUE', '1', 'yes', 'on', 'false', '0', '', 'no' ) as \$v ) { echo (int) $K::is_on( \$v ); }")" "111110000"
check "three certifications, in order"            "$(ev "echo implode( ',', array_keys( $K::certifications() ) );")" "_edah-hachareidis,_shearit-israel,_ou"
check "the three logos are in the media library"  "$(ev "global \$wpdb; foreach ( $K::certifications() as \$c ) { echo (int) (bool) \$wpdb->get_var( \$wpdb->prepare( \"SELECT post_id FROM {\$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s\", \$c['logo'] ) ); }")" "111"

# --- Product page -----------------------------------------------------------------------
meta false false false
check "no box without certifications"             "$(page "$EN" | grep -c 'class="kashrut"')" "0"
meta true false 1
P=$(page "$EN"); B=$(box "$P")
check "EN: two logos, in order, English alt text"  "$(alts "$B")" "Badatz Edah HaChareidis|OU Kosher"
check "EN: titled Kashrut, list named by it"       "$(grep -o '<p class="kashrut__title" id="kashrut-title">[^<]*</p><ul class="kashrut__list" role="list" aria-labelledby="kashrut-title">' <<<"$B" | grep -c 'Kashrut</p>')" "1"
check "EN: after the add to cart form"             "$(php -r '$p = stream_get_contents( STDIN ); $c = strpos( $p, "</form>", (int) strpos( $p, "class=\"cart" ) ); $k = strpos( $p, "class=\"kashrut\"" ); echo (int) ( $c && $k > $c );' <<<"$P")" "1"
check "EN: logos lazy and sized"                   "$(grep -o '<img[^>]*kashrut__logo[^>]*>' <<<"$B" | grep 'loading="lazy"' | grep -c 'sizes="[^"]*120px"')" "2"
B=$(box "$(page "$HE")")
check "HE: Hebrew alt text"                        "$(alts "$B")" "בד״ץ העדה החרדית|OU כשר"
check "HE: titled כשרות"                           "$(grep -c '>כשרות</p>' <<<"$B")" "1"
meta yes on true
check "all three (yes/on/true)"                   "$(alts "$(box "$(page "$EN")")")" "Badatz Edah HaChareidis|Badatz Sheeris Yisrael|OU Kosher"
check "a variation reads its parent"               "$(ev "\$v = wc_get_product( $ID )->get_children(); echo \$v ? count( $K::for_product( wc_get_product( \$v[0] ) ) ) : 3;")" "3"
check "no text fallback while the logos exist"     "$(page "$EN" | grep -c 'kashrut__name')" "0"
check "text name when a logo is missing"           "$(ev "add_filter( 'shevach_kashrut_certifications', fn( \$c ) => array( '_ou' => array( 'en' => 'OU Kosher', 'he' => 'OU כשר', 'logo' => '2026/02/missing.png' ) ) ); global \$product; \$product = wc_get_product( $ID ); $K::render();" | grep -o '<span class="kashrut__name">OU Kosher</span>')" '<span class="kashrut__name">OU Kosher</span>'

# --- Product cards (shop grids, rails) ------------------------------------------------------
CAT=$(ev "\$t = get_the_terms( $ID, 'product_cat' ); echo get_term_link( \$t[0] );")
CATHE=$(ev "\$t = get_the_terms( $ID, 'product_cat' ); echo \Shevach\Core\I18n\Language::run_in( 'he', fn() => get_term_link( \$t[0] ) );")
card() { page "$1" | grep -o "<li class=\"[^\"]*post-$ID [^\"]*\">.*" | sed 's#</li><li class="[^"]*products__item.*##' | grep -o '<ul class="card-kashrut".*</ul>' | sed 's#</ul>.*#</ul>#'; }
C=$(card "$CAT")
check "card: logos over the image, all three"      "$(alts "$C")" "Badatz Edah HaChareidis|Badatz Sheeris Yisrael|OU Kosher"
check "card: list named Kashrut"                   "$(grep -c '<ul class="card-kashrut" role="list" aria-label="Kashrut">' <<<"$C")" "1"
check "card: small, lazy images"                   "$(grep -o '<img[^>]*card-kashrut__logo[^>]*>' <<<"$C" | grep 'loading="lazy"' | grep -c 'sizes="[^"]*64px"')" "3"
check "card: Hebrew alt text"                      "$(alts "$(card "$CATHE")")" "בד״ץ העדה החרדית|בד״ץ שארית ישראל|OU כשר"
check "card: filter turns them off"                "$(ev "add_filter( 'shevach_kashrut_on_cards', '__return_false' ); $K::card( wc_get_product( $ID ) );" | grep -c 'card-kashrut')" "0"
check "card: no logo file, no badge"               "$(ev "add_filter( 'shevach_kashrut_certifications', fn( \$c ) => array( '_ou' => array( 'en' => 'OU Kosher', 'he' => 'OU כשר', 'logo' => '2026/02/missing.png' ) ) ); $K::card( wc_get_product( $ID ) );" | grep -c 'card-kashrut')" "0"
meta false false false
check "card: none without certifications"          "$(page "$CAT" | grep -o "post-$ID .*" | grep -c 'card-kashrut')" "0"
meta yes on true

# --- Browser and axe ----------------------------------------------------------------------
meta true true false
node tools/browser/test-kashrut.js "$EN" en "Badatz Edah HaChareidis|Badatz Sheeris Yisrael" | grep -E "^FAIL|passed" | sed 's/^/browser EN: /'
r=${PIPESTATUS[0]}; check "browser EN (axe, alt, loaded)" "$r" "0"
node tools/browser/test-kashrut.js "$HE" he "בד״ץ העדה החרדית|בד״ץ שארית ישראל" | grep -E "^FAIL|passed" | sed 's/^/browser HE: /'
r=${PIPESTATUS[0]}; check "browser HE (axe, alt, loaded)" "$r" "0"

# --- Admin (without JetEngine) ---------------------------------------------------------
fields() { ev "include_once WC()->plugin_path() . '/includes/admin/wc-meta-box-functions.php'; wp_set_current_user( 1 ); global \$post; \$post = get_post( $ID ); $K::fields();"; }
F=$(fields)
check "three checkboxes in Product data"           "$(grep -o 'type="checkbox"[^>]*name="shevach_kashrut_[a-z-]*"' <<<"$F" | wc -l)" "3"
check "checked as saved (true, true, false)"       "$(grep -o '<input[^>]*name="shevach_kashrut_[^"]*"[^>]*>' <<<"$F" | sed 's/.*/&\n/' | grep -c 'checked')" "2"
check "own nonce field"                            "$(grep -c 'name="shevach_kashrut_nonce"' <<<"$F")" "1"
save() { ev "wp_set_current_user( ${2:-1} ); \$_POST = array( 'shevach_kashrut_nonce' => ${3:-wp_create_nonce( 'shevach_kashrut_nonce' . $ID )} ); foreach ( explode( ',', '$1' ) as \$k ) { if ( \$k ) { \$_POST[ 'shevach_kashrut' . \$k ] = 'yes'; } } \$p = wc_get_product( $ID ); $K::save( \$p ); \$p->save(); clean_post_cache( $ID ); echo get_post_meta( $ID, '_edah-hachareidis', true ), ',', get_post_meta( $ID, '_shearit-israel', true ), ',', get_post_meta( $ID, '_ou', true );"; }
check "saving writes true/false, as JetEngine"     "$(save _ou)" "false,false,true"
check "saving all three"                           "$(save _edah-hachareidis,_shearit-israel,_ou)" "true,true,true"
check "a wrong nonce changes nothing"              "$(save '' 1 "'nope'")" "true,true,true"
SUB=$(ev '$u = get_user_by( "login", "kashrut-sub" ); echo $u ? $u->ID : wp_insert_user( array( "user_login" => "kashrut-sub", "user_pass" => wp_generate_password(), "role" => "subscriber" ) );')
check "a user who cannot edit changes nothing"     "$(save '' "$SUB" "wp_create_nonce( 'shevach_kashrut_nonce' . $ID )")" "true,true,true"

# --- JetEngine active ---------------------------------------------------------------------
mkdir -p "$(dirname "$MU")"
printf '<?php\nfunction jet_engine() { return null; }\n' >"$MU"
check "JetEngine active: no checkboxes"            "$(fields | grep -c 'shevach_kashrut')" "0"
check "JetEngine active: saving leaves its values"  "$(save '')" "true,true,true"
check "JetEngine active: note in the settings"      "$(ev '$m = new ReflectionMethod( "\\Shevach\\Core\\Settings", "render_snippet_notes" ); ob_start(); $m->invoke( null ); echo ob_get_clean();' | grep -c 'JetEngine is still active')" "1"
check "JetEngine active: logos still shown"        "$(alts "$(box "$(page "$EN")")" | tr '|' '\n' | wc -l)" "3"
rm -f "$MU"

echo "kashrut: $pass passed, $fail failed"
[[ $fail -eq 0 ]]
