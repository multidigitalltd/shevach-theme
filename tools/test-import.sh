#!/usr/bin/env bash
# The first-run import (theme/shevach-theme/inc/import.php) against a LOCAL site made to look
# like the live one before the switch: nothing in the theme's own fields, pages built with
# Elementor (own template, builder data, fallback content), Woodmart's wishlist page. Then:
# activation fills everything and keeps Elementor's data; nothing filled is overwritten;
# switching away puts every shared field back; coming back imports again.
# The database is exported first and restored at the end (also when interrupted).
# Usage: tools/test-import.sh [BASE_URL]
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
# The load after a switch, as the admin sees it: after_switch_theme, then the admin screen's
# fallback (admin_init), which imports when a background request (WooCommerce's image
# regeneration, WP-Cron) took the switch flag first.
landed() { ev 'shevach_theme_import_maybe();' >/dev/null; }

# --- The live site before the switch ------------------------------------------------
$WP theme activate twentytwentyfive >/dev/null 2>&1
ev '
foreach ( array( "about-us", "contact-us", "promotions" ) as $slug ) {
	$p = get_page_by_path( $slug );
	foreach ( array( "_shevach_import_backup", "_shevach_imported", "_shevach_he_content", "_shevach_he_title", "_thumbnail_id" ) as $k ) { delete_post_meta( $p->ID, $k ); }
	wp_update_post( array( "ID" => $p->ID, "post_content" => "<div class=\"elementor-fallback\">ELEMENTOR FALLBACK $slug</div>" ) );
	update_post_meta( $p->ID, "_wp_page_template", "elementor_header_footer" );
	update_post_meta( $p->ID, "_elementor_edit_mode", "builder" );
	update_post_meta( $p->ID, "_elementor_data", "[{\"id\":\"abc\",\"elType\":\"section\"}]" );
}
global $wpdb;
$wpdb->query( "DELETE FROM $wpdb->postmeta WHERE meta_key IN ( \"_shevach_import_backup\", \"_shevach_imported\", \"_shevach_import_ours\" )" );
delete_post_meta( get_page_by_path( "ch2" )->ID, "_yoast_wpseo_meta-robots-noindex" );
// A page converted by the 1.0.0 tools and edited by the client since: not builder content.
$a = get_page_by_path( "accessibility" );
delete_post_meta( $a->ID, "_elementor_edit_mode" );
wp_update_post( array( "ID" => $a->ID, "post_content" => "<p>CLIENT TEXT</p>" ) );
// An English privacy policy written by the client: kept, with its language.
$pp = get_page_by_path( "privacy-policy" );
delete_post_meta( $pp->ID, "_elementor_edit_mode" );
delete_post_meta( $pp->ID, "_shevach_content_lang" );
wp_update_post( array( "ID" => $pp->ID, "post_content" => "<p>CLIENT ENGLISH POLICY</p>" ) );
// Hebrew moved from WPML: builder content on about-us (replaced with the English), and the
// Hebrew the client wrote on contact-us (kept).
update_post_meta( get_page_by_path( "about-us" )->ID, "_shevach_he_content", "<div class=\"elementor elementor-12\">OLD HEBREW BUILDER</div>" );
update_post_meta( get_page_by_path( "contact-us" )->ID, "_shevach_he_content", "<p>CLIENT HEBREW</p>" );
$w = get_page_by_path( "wishlist" );
foreach ( array( "_shevach_import_backup", "_shevach_imported", "_shevach_he_title" ) as $k ) { delete_post_meta( $w->ID, $k ); }
wp_update_post( array( "ID" => $w->ID, "post_content" => "[woodmart_wishlist]" ) );
$s = (array) get_option( "shevach_core_settings" );
foreach ( array( "email", "address_en", "address_he", "hours_en", "hours_he", "map_url", "wishlist_page" ) as $k ) { unset( $s[ $k ] ); }
$s["phone"] = "03-0000000"; // Entered by the client: must be kept.
update_option( "shevach_core_settings", $s );
delete_option( "shevach_home" );
delete_option( "shevach_theme_import" );
remove_theme_mods();
$fruit = get_term_by( "slug", "fruit", "product_cat" );
delete_term_meta( $fruit->term_id, "_shevach_rail_icon" );
foreach ( array( "Shevach top bar (EN)", "Shevach top bar (HE)" ) as $m ) { $o = wp_get_nav_menu_object( $m ); if ( $o ) { wp_delete_nav_menu( $o->term_id ); } }
'
ABOUT=$(ev 'echo get_page_by_path("about-us")->ID;')
CONTACT=$(ev 'echo get_page_by_path("contact-us")->ID;')
WISH=$(ev 'echo get_page_by_path("wishlist")->ID;')

# --- Activate: the next load imports --------------------------------------------------
$WP theme activate shevach-theme >/dev/null
landed
check "import ran on activation"                 "$(ev '$o=get_option("shevach_theme_import"); echo (int)($o["version"]??0);')" "1"
check "homepage filled"                          "$(ev '$h=(array)get_option("shevach_home"); $n=static fn($a)=>count(array_filter((array)$a, static fn($i)=>!empty($i["image"]))); echo $n($h["hero"]["items"]??array()), "/", $n($h["hechsher"]["items"]??array());')" "2/3"
check "homepage images found"                    "$(ev '$h=(array)get_option("shevach_home"); echo $h["hero"]["items"][0]["image"]>0 ? "yes":"no";')" "yes"
curl -s "$BASE/" -o "${DEBUG_DIR:-$TMP}/home.html"
check "home page shows the banners"              "$(grep -q 'Fruit Platters' "${DEBUG_DIR:-$TMP}/home.html" && echo yes)" "yes"
check "business details filled"                  "$(ev '$s=get_option("shevach_core_settings"); echo $s["email"], "|", $s["hours_en"]!==""?"hours":"";')" "shevachfruitstore358@gmail.com|hours"
check "client's phone kept"                      "$(ev 'echo get_option("shevach_core_settings")["phone"];')" "03-0000000"
check "logo set"                                 "$(ev 'echo get_theme_mod("custom_logo")>0?"yes":"no";')" "yes"
check "category icon set"                        "$(ev 'echo get_term_meta(get_term_by("slug","fruit","product_cat")->term_id,"_shevach_rail_icon",true)>0?"yes":"no";')" "yes"
check "top menus assigned (EN, HE)"              "$(ev '$l=get_theme_mod("nav_menu_locations"); echo !empty($l["top"]) && !empty($l["top_he"]) ? "yes":"no";')" "yes"
check "about: clean content"                     "$(ev "echo str_contains(get_post_field('post_content',$ABOUT),'ELEMENTOR FALLBACK')?'old':'new';")" "new"
check "contact: our template"                    "$(ev "echo get_post_meta($CONTACT,'_wp_page_template',true);")" "page-templates/contact.php"
check "Elementor data untouched"                 "$(ev "echo get_post_meta($ABOUT,'_elementor_data',true);")" '[{"id":"abc","elType":"section"}]'
check "Elementor mode kept for the editor"       "$(ev "global \$wpdb; echo \$wpdb->get_var(\$wpdb->prepare(\"SELECT meta_value FROM \$wpdb->postmeta WHERE post_id=%d AND meta_key='_elementor_edit_mode'\", $ABOUT));")" "builder"
check "about page shows the clean content"       "$(curl -s "$BASE/about-us/" | grep -c 'ELEMENTOR FALLBACK')" "0"
check "about: Hebrew text filled"                "$(ev "echo get_post_meta($ABOUT,'_shevach_he_content',true)!==''?'yes':'no';")" "yes"
check "about: Hebrew builder content replaced"   "$(ev "echo str_contains(get_post_meta($ABOUT,'_shevach_he_content',true),'OLD HEBREW')?'old':'new';")" "new"
check "contact: client's Hebrew kept"            "$(ev "echo get_post_meta($CONTACT,'_shevach_he_content',true);")" "<p>CLIENT HEBREW</p>"
A11Y=$(ev 'echo get_page_by_path("accessibility")->ID;')
check "converted page edited by the client kept" "$(ev "echo get_post_field('post_content',$A11Y);")" "<p>CLIENT TEXT</p>"
PP=$(ev 'echo get_page_by_path("privacy-policy")->ID;')
check "client's English policy kept"             "$(ev "echo get_post_field('post_content',$PP);")" "<p>CLIENT ENGLISH POLICY</p>"
check "kept policy keeps its language"           "$(ev "echo get_post_meta($PP,'_shevach_content_lang',true);")" ""
check "kept policy not shown as Hebrew"          "$(curl -s "$BASE/privacy-policy/" | grep -c 'lang=\"he\" dir=\"rtl\"')" "0"
check "wishlist: our shortcode, set in settings" "$(ev "echo get_post_field('post_content',$WISH), '|', get_option('shevach_core_settings')['wishlist_page'];")" "[shevach_wishlist]|$WISH"
check "retired page redirects (/ch2/ 301)"       "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/ch2/")" "301"
curl -s "$BASE/contact-us/" -o "${DEBUG_DIR:-$TMP}/contact.html"
check "contact page shows the address"          "$(grep -q 'HaMitla' "${DEBUG_DIR:-$TMP}/contact.html" && echo yes)" "yes"

# --- Nothing filled is overwritten, a second run does nothing ------------------------
ev '$h=get_option("shevach_home"); $h["popular"]["title_en"]="Client title"; update_option("shevach_home",$h);' >/dev/null
check "second run: nothing to import"            "$($WP shevach-theme import 2>&1 | grep -c 'Nothing to import')" "1"
check "client's homepage edit kept"              "$(ev 'echo get_option("shevach_home")["popular"]["title_en"];')" "Client title"

# --- import --force: Hebrew builder content on a page with no bundled Hebrew is cleared ---
A11Y_HE="$(ev "update_post_meta($A11Y,'_shevach_he_content','[vc_row]OLD HEBREW[/vc_row]'); update_post_meta($PP,'_shevach_he_content','<p>CLIENT HEBREW POLICY</p>');" >/dev/null; $WP shevach-theme import --force >/dev/null 2>&1; ev "echo get_post_meta($A11Y,'_shevach_he_content',true);")"
check "force: builder Hebrew cleared (statement)" "$A11Y_HE" ""
check "force: the statement shows in Hebrew"     "$(curl -s "$(ev "echo \\Shevach\\Core\\I18n\\Language::run_in('he', fn() => get_permalink($A11Y));")" | grep -c 'OLD HEBREW')" "0"
check "force: client's Hebrew policy kept"       "$(ev "echo get_post_meta($PP,'_shevach_he_content',true);")" "<p>CLIENT HEBREW POLICY</p>"

# --- Switch away: every shared field back as it was -----------------------------------
ev "global \$wpdb; \$wpdb->update(\$wpdb->posts, array('post_content'=>'<p>EDITED AFTER IMPORT</p>'), array('ID'=>$ABOUT)); clean_post_cache($ABOUT);" >/dev/null
$WP theme activate twentytwentyfive >/dev/null
check "away: about content restored"             "$(ev "echo get_post_field('post_content',$ABOUT);")" '<div class="elementor-fallback">ELEMENTOR FALLBACK about-us</div>'
check "away: template restored"                  "$(ev "echo get_post_meta($CONTACT,'_wp_page_template',true);")" "elementor_header_footer"
check "away: wishlist shortcode restored"        "$(ev "echo get_post_field('post_content',$WISH);")" "[woodmart_wishlist]"
check "away: added featured image removed"       "$(ev "echo has_post_thumbnail($ABOUT)?'yes':'no';")" "no"
check "away: Yoast noindex put back"             "$(ev 'echo metadata_exists("post", get_page_by_path("ch2")->ID, "_yoast_wpseo_meta-robots-noindex") ? "set":"unset";')" "unset"
check "away: Elementor data untouched"           "$(ev "echo get_post_meta($ABOUT,'_elementor_data',true);")" '[{"id":"abc","elType":"section"}]'
check "away: no backups left"                    "$(ev 'global $wpdb; echo (int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key=\"_shevach_import_backup\"");')" "0"

# --- Back again: imported again -------------------------------------------------------
$WP theme activate shevach-theme >/dev/null
landed
check "back: page template as in this theme"    "$(ev "echo get_post_meta($CONTACT,'_wp_page_template',true);")" "page-templates/contact.php"
check "back: client's edit after import kept"   "$(ev "echo get_post_field('post_content',$ABOUT);")" "<p>EDITED AFTER IMPORT</p>"
check "back: away again restores the original"  "$($WP theme activate twentytwentyfive >/dev/null; ev "echo get_post_field('post_content',$ABOUT);"; $WP theme activate shevach-theme >/dev/null; landed)" '<div class="elementor-fallback">ELEMENTOR FALLBACK about-us</div>'
check "back: a renamed page keeps its edit"     "$(ev "wp_update_post(array('ID'=>$ABOUT,'post_name'=>'about-renamed'));"; $WP theme activate twentytwentyfive >/dev/null; $WP theme activate shevach-theme >/dev/null; landed; ev "echo get_post_field('post_content',$ABOUT);")" "<p>EDITED AFTER IMPORT</p>"
check "back again: the edit still kept"         "$(ev "echo get_post_field('post_content',$ABOUT);")" "<p>EDITED AFTER IMPORT</p>"
check "back: home page 200"                      "$(curl -s -o /dev/null -w '%{http_code}' "$BASE/")" "200"

echo "== $pass passed, $fail failed"
[[ $fail -eq 0 ]]
