#!/usr/bin/env bash
# Delivery page (page-templates/delivery.php) against a LOCAL site: the area list and its search
# box, the delivery options and prices read from WooCommerce shipping zones, Hebrew (page and
# shipping method titles), the 301 from the old /search-adress/ page, the settings sanitizer,
# the LiteSpeed purge.
# Adds one temporary shipping zone (deleted at the end, also on interruption), opens the Hebrew
# site for the run and closes it, and puts the area list back if it changed it.
# Needs the delivery page (tools/content/apply-pages.php) and the area list (tools/seed/seed-content.php).
# Usage: tools/test-delivery.sh [BASE_URL]
set -uo pipefail
cd "$(dirname "$0")/.."
BASE="${1:-http://localhost:8080}"
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}
count() { grep -o -- "$1" | wc -l | tr -d ' '; }

PAGE=$($WP eval 'echo shevach_theme_delivery_page();')
check "delivery page exists" "$([[ "$PAGE" -gt 0 ]] && echo yes)" "yes"
[[ "$PAGE" -gt 0 ]] || { echo "== $pass passed, $fail failed"; exit 1; }
URL=$($WP eval "echo get_permalink( $PAGE );")
AREAS=$($WP eval 'echo count( shevach_delivery_areas() );')
check "area list is set (seed)" "$([[ "$AREAS" -gt 0 ]] && echo yes)" "yes"
AREAS_WAS=$($WP eval 'echo (string) ( get_option( "shevach_core_settings" )["delivery_areas"] ?? "" );')

# A temporary zone next to the existing ones: four enabled methods and a disabled one.
ZONE=$($WP eval '
  $z = new WC_Shipping_Zone();
  $z->set_zone_name( "Shevach test zone" );
  $z->add_location( "00000", "postcode" );
  $z->save();
  $set = static function ( int $instance, string $id, array $values ) {
    $m = WC_Shipping_Zones::get_shipping_method( $instance );
    update_option( $m->get_instance_option_key(), array_merge( (array) $m->instance_settings, $values ) );
  };
  $set( $z->add_shipping_method( "flat_rate" ), "flat_rate", array( "title" => "Test courier", "cost" => "12.5", "shevach_title_he" => "שליח בדיקה" ) );
  $set( $z->add_shipping_method( "flat_rate" ), "flat_rate", array( "title" => "Test per item", "cost" => "10 * [qty]" ) );
  $set( $z->add_shipping_method( "free_shipping" ), "free_shipping", array( "title" => "Test free", "requires" => "min_amount", "min_amount" => "200" ) );
  $set( $z->add_shipping_method( "local_pickup" ), "local_pickup", array( "title" => "Test pickup", "cost" => "" ) );
  $set( $z->add_shipping_method( "free_shipping" ), "free_shipping", array( "title" => "Test free both", "requires" => "both", "min_amount" => "200" ) );
  $set( $z->add_shipping_method( "free_shipping" ), "free_shipping", array( "title" => "Test free either", "requires" => "either", "min_amount" => "200" ) );
  $set( $z->add_shipping_method( "free_shipping" ), "free_shipping", array( "title" => "Test free coupon", "requires" => "coupon", "min_amount" => "" ) );
  $set( $z->add_shipping_method( "flat_rate" ), "flat_rate", array( "title" => "Test class cost", "cost" => "", "no_class_cost" => "25" ) );
  $off = $z->add_shipping_method( "flat_rate" );
  $set( $off, "flat_rate", array( "title" => "Test disabled", "cost" => "5" ) );
  global $wpdb;
  $wpdb->update( $wpdb->prefix . "woocommerce_shipping_zone_methods", array( "is_enabled" => 0 ), array( "instance_id" => $off ) );
  WC_Cache_Helper::get_transient_version( "shipping", true );
  echo $z->get_id();
')
restore() {
  [[ -n "${RATE:-}" ]] && tax_restore
  OLD_ID=$($WP eval '$p = get_page_by_path( "search-adress", OBJECT, "page" ); echo $p ? $p->ID : 0;')
  [[ "$OLD_ID" -gt 0 ]] && $WP post meta update "$OLD_ID" _shevach_redirect_to "$PAGE" >/dev/null
  ZONE="$ZONE" $WP eval '$id = (int) getenv( "ZONE" ); if ( $id ) { ( new WC_Shipping_Zone( $id ) )->delete(); }' >/dev/null
  AREAS_WAS="$AREAS_WAS" $WP eval '$s = (array) get_option( "shevach_core_settings", array() ); $s["delivery_areas"] = (string) getenv( "AREAS_WAS" ); update_option( "shevach_core_settings", $s );' >/dev/null
  $WP option patch update shevach_core_settings he_public false --format=json >/dev/null
}
trap restore EXIT
check "temporary zone created" "$([[ "$ZONE" -gt 0 ]] && echo yes)" "yes"

# English page.
code=$(curl -s -o /dev/null -w '%{http_code}' "$URL"); body=$(curl -s "$URL")
check "page: 200"                           "$code" "200"
check "page: one H1 (the title)"            "$(echo "$body" | count '<h1')/$(echo "$body" | grep -c '<h1 class="page-title delivery-page__title">Delivery</h1>')" "1/1"
check "page: delivery bundle, no other template bundle" "$(echo "$body" | grep -o 'dist/\(css\|js\)/[a-z-]*\.\(css\|js\)' | sort -u | grep -v -e '/base\.' -e '/side-cart\.' | tr '\n' ' ')" "dist/css/delivery.css dist/js/delivery.js "
check "areas: one item per line"            "$(echo "$body" | sed -n '/id="delivery-area-list"/,/<\/ul>/p' | count '<li>')" "$AREAS"
check "areas: Hebrew names marked he/rtl"   "$(echo "$body" | count '<span lang="he" dir="rtl">')" "$AREAS"
check "areas: search box hidden until JS"   "$(echo "$body" | grep -c 'class="delivery-check" data-delivery-check hidden')" "1"
check "areas: labelled search box"          "$(echo "$body" | grep -c '<label for="delivery-search">')/$(echo "$body" | grep -c 'id="delivery-search"')" "1/1"
check "areas: result is a status message"   "$(echo "$body" | grep -c 'id="delivery-result" class="delivery-check__result" role="status"')" "1"
PHONE=$($WP eval 'echo shevach_site_info( "phone" );')
check "areas: phone link when missing"      "$(echo "$body" | sed -n '/class="delivery-areas__missing"/,/<\/p>/p' | grep -c "href=\"tel:$(echo "$PHONE" | tr -dc '0-9+')\"")" "1"

options=$(echo "$body" | sed -n '/class="delivery-options"/,/<\/section>/p')
row() { echo "$options" | tr -d '\n\t' | grep -o "<li class=\"delivery-option\"><span class=\"delivery-option__title\">$1</span>.*" | sed 's#</li>.*##'; }
price() { row "$1" | grep -o '<span class="delivery-option__price">.*' | sed 's#<span class="delivery-option__note">.*##' | sed 's/<[^>]*>//g'; }
WC_12=$($WP eval 'echo wp_strip_all_tags( wc_price( 12.5 ) );')
WC_200=$($WP eval 'echo wp_strip_all_tags( wc_price( 200 ) );')
check "options: zone names when several zones" "$(echo "$options" | grep -c '<h3>Shevach test zone</h3>')" "1"
check "options: fixed cost as a price"     "$(price 'Test courier')" "$WC_12"
check "options: formula -> at checkout"    "$(price 'Test per item')" "Calculated at checkout"
check "options: free shipping"             "$(price 'Test free')" "Free"
check "options: free shipping threshold"   "$(row 'Test free' | grep -o 'delivery-option__note">[^<]*' | cut -d'>' -f2)" "On orders of $WC_200 or more"
check "options: no cost -> free"           "$(price 'Test pickup')" "Free"
note() { row "$1" | grep -o 'delivery-option__note">[^<]*' | cut -d'>' -f2; }
check "options: free with amount AND coupon" "$(note 'Test free both')" "On orders of $WC_200 or more, with a free delivery coupon"
check "options: free with amount OR coupon"  "$(note 'Test free either')" "On orders of $WC_200 or more, or with a free delivery coupon"
check "options: free with a coupon only"     "$(note 'Test free coupon')" "With a free delivery coupon"
check "options: shipping-class cost -> at checkout" "$(price 'Test class cost')" "Calculated at checkout"
check "options: disabled method left out"  "$(echo "$options" | grep -c 'Test disabled')" "0"
check "options: existing zone still listed" "$(echo "$options" | grep -c 'delivery-option__title')" "$($WP eval '$n = 0; foreach ( WC_Shipping_Zones::get_zones() as $z ) { $n += count( ( new WC_Shipping_Zone( $z["zone_id"] ) )->get_shipping_methods( true ) ); } $n += count( ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods( true ) ); echo $n;')"
check "steps: four steps"                  "$(echo "$body" | count 'class="delivery-step"')" "4"

# Hebrew.
$WP option patch update shevach_core_settings he_public true --format=json >/dev/null
HE_URL=$($WP eval "\\Shevach\\Core\\I18n\\Language::switch_to( 'he' ); echo get_permalink( $PAGE );")
he=$(curl -s "$HE_URL"); he_code=$(curl -s -o /dev/null -w '%{http_code}' "$HE_URL")
he_options=$(echo "$he" | sed -n '/class="delivery-options"/,/<\/section>/p')
check "he: 200 under /he/"                  "$he_code/$([[ "$HE_URL" == "$BASE/he/"* ]] && echo prefix)" "200/prefix"
check "he: rtl document"                    "$(echo "$he" | grep -c '<html dir="rtl" lang="he-IL"')" "1"
check "he: Hebrew title"                    "$(echo "$he" | grep -c '<h1 class="page-title delivery-page__title">משלוחים</h1>')" "1"
check "he: Hebrew headings"                 "$(echo "$he" | grep -c -e 'לאן אנחנו מגיעים' -e 'אפשרויות משלוח ומחירים' -e 'איך זה עובד')" "3"
check "he: English names marked en/ltr"     "$(echo "$he" | count '<span lang="en" dir="ltr">')" "$AREAS"
check "he: method's Hebrew title"           "$(echo "$he_options" | grep -c '<span class="delivery-option__title">שליח בדיקה</span>')" "1"
check "he: no Hebrew title -> own title"    "$(echo "$he_options" | grep -c '<span class="delivery-option__title">Test per item</span>')" "1"
check "he: Hebrew price words"              "$(echo "$he_options" | grep -c 'delivery-option__price">מחושב בקופה<')/$(echo "$he_options" | grep -c "delivery-option__note\">בהזמנה מ-$WC_200 ומעלה<")/$(echo "$he_options" | grep -c "delivery-option__note\">בהזמנה מ-$WC_200 ומעלה, או עם קופון למשלוח חינם<")" "2/1/1"
check "he: Hebrew search messages"          "$(echo "$he" | grep -c 'data-msg-many="%d אזורים מתאימים."')" "1"

# Taxable shipping, prices shown including tax: the cost with tax and the "incl." note, as at
# checkout. Taxes on for this block only (18%, all countries), then put back.
TAX_WAS=$($WP eval 'echo wp_json_encode( array( get_option( "woocommerce_calc_taxes" ), get_option( "woocommerce_tax_display_cart" ), get_option( "woocommerce_prices_include_tax" ) ) );')
RATE=$(ZONE="$ZONE" $WP eval '
  update_option( "woocommerce_calc_taxes", "yes" ); update_option( "woocommerce_tax_display_cart", "incl" ); update_option( "woocommerce_prices_include_tax", "no" );
  foreach ( ( new WC_Shipping_Zone( (int) getenv( "ZONE" ) ) )->get_shipping_methods() as $m ) {
    if ( "Test courier" === $m->get_title() ) { update_option( $m->get_instance_option_key(), array_merge( (array) $m->instance_settings, array( "tax_status" => "taxable" ) ) ); }
  }
  echo WC_Tax::_insert_tax_rate( array( "tax_rate_country" => "", "tax_rate" => "18.0000", "tax_rate_name" => "Shevach test VAT", "tax_rate_shipping" => 1, "tax_rate_class" => "" ) );
')
tax_restore() {
  RATE="$RATE" TAX_WAS="$TAX_WAS" $WP eval '
    WC_Tax::_delete_tax_rate( (int) getenv( "RATE" ) );
    $was = json_decode( (string) getenv( "TAX_WAS" ), true );
    update_option( "woocommerce_calc_taxes", $was[0] ); update_option( "woocommerce_tax_display_cart", $was[1] ); update_option( "woocommerce_prices_include_tax", $was[2] );
  ' >/dev/null
}
WANT_INCL=$($WP eval 'echo wp_strip_all_tags( wc_price( 14.75 ) ), " ", WC()->countries->inc_tax_or_vat();')
taxed=$(curl -s "$URL" | sed -n '/class="delivery-options"/,/<\/section>/p')
options="$taxed"
check "tax: taxable cost shown with tax and the incl. note" "$(price 'Test courier' | sed 's/  */ /g')" "$WANT_INCL"
check "tax: untaxed method unchanged"                      "$(price 'Test pickup')" "Free"
tax_restore; RATE=""
check "tax: settings put back" "$($WP eval 'echo get_option( "woocommerce_calc_taxes" );')" "$(echo "$TAX_WAS" | php -r 'echo json_decode( stream_get_contents( STDIN ), true )[0];')"

# The old area-list page (/search-adress/) redirects here, in both languages, with the query string.
OLD=$($WP eval '$p = get_page_by_path( "search-adress", OBJECT, "page" ); echo $p ? $p->ID : 0;')
if [[ "$OLD" -gt 0 ]]; then
  OLD_EN=$($WP eval "echo get_permalink( $OLD );")
  OLD_HE=$($WP eval "\\Shevach\\Core\\I18n\\Language::switch_to( 'he' ); echo get_permalink( $OLD );")
  check "old page: 301 to the delivery page, query kept" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "${OLD_EN}?utm_source=t&x=1")" "301 ${URL}?utm_source=t&x=1"
  check "old page: Hebrew 301 to the Hebrew page"        "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$OLD_HE" | tr 'A-F' 'a-f')" "301 $(echo "$HE_URL" | tr 'A-F' 'a-f')"
  check "old page: noindex for Yoast, state in the page list" "$($WP eval "echo get_post_meta( $OLD, '_yoast_wpseo_meta-robots-noindex', true ), '|', implode( ',', \\Shevach\\Core\\Content\\Redirects::post_state( array(), get_post( $OLD ) ) );")" "1|Redirects to: Delivery"
  $WP post meta update "$OLD" _shevach_redirect_to 999999 >/dev/null
  check "old page: target gone -> no redirect" "$(curl -s -o /dev/null -w '%{http_code}' "$OLD_EN")" "200"
  $WP post meta update "$OLD" _shevach_redirect_to "$PAGE" >/dev/null
else
  echo "NOTE  no search-adress page: redirect not checked"
fi

# Rate labels in the cart and checkout.
got=$(ZONE="$ZONE" $WP eval '
  $z = new WC_Shipping_Zone( (int) getenv( "ZONE" ) );
  $courier = 0; $other = 0;
  foreach ( $z->get_shipping_methods() as $m ) {
    if ( "Test courier" === $m->get_title() ) { $courier = $m->get_instance_id(); }
    if ( "Test per item" === $m->get_title() ) { $other = $m->get_instance_id(); }
  }
  $rate = static fn( int $id, string $method ) => new WC_Shipping_Rate( "$method:$id", "Label EN", 10, array(), $method, $id );
  $out = array( $rate( $courier, "flat_rate" )->get_label() );
  \Shevach\Core\I18n\Language::switch_to( "he" );
  $out[] = $rate( $courier, "flat_rate" )->get_label();
  $out[] = $rate( $other, "flat_rate" )->get_label();
  $out[] = $rate( $courier, "free_shipping" )->get_label();
  \Shevach\Core\I18n\Language::restore();
  echo implode( "|", $out );
')
check "rate label: English page keeps the label"     "${got%%|*}" "Label EN"
check "rate label: Hebrew title, empty, mismatch"   "${got#*|}" "שליח בדיקה|Label EN|Label EN"
check "admin: Hebrew title field after the title" "$($WP eval 'foreach ( array( "flat_rate", "free_shipping", "local_pickup" ) as $id ) { $k = array_keys( WC()->shipping()->get_shipping_methods()[ $id ]->get_instance_form_fields() ); echo $k[ array_search( "title", $k, true ) + 1 ] ?? "-", " "; }')" "shevach_title_he shevach_title_he shevach_title_he "

# Purge requests (LiteSpeed): shipping method settings and the area list.
got=$(ZONE="$ZONE" $WP eval '
  $seen = array();
  add_action( "litespeed_purge_post", static function ( $id ) use ( &$seen ) { $seen[] = (int) $id; } );
  $m = current( ( new WC_Shipping_Zone( (int) getenv( "ZONE" ) ) )->get_shipping_methods() );
  update_option( $m->get_instance_option_key(), array_merge( (array) $m->instance_settings, array( "cost" => "13" ) ) );
  $a = count( $seen );
  $s = (array) get_option( "shevach_core_settings" ); $s["delivery_areas"] .= "\nPurge check"; update_option( "shevach_core_settings", $s );
  $b = count( $seen );
  update_option( "blogname", get_option( "blogname" ) . " " ); update_option( "blogname", rtrim( get_option( "blogname" ) ) );
  echo $a, " ", $b, " ", count( $seen ), " ", implode( ",", array_unique( $seen ) );
')
check "purge: method settings, area list, nothing else" "$got" "1 2 2 $PAGE"

# Settings sanitizer: plain text, at most 200 lines.
got=$($WP eval '$in = "<b>Bold</b> area - <script>x</script>Area\n\n" . str_repeat( "Line\n", 250 ); $s = \Shevach\Core\Settings::sanitize( array( "delivery_areas" => $in ) ); $l = explode( "\n", $s["delivery_areas"] ); echo count( $l ), "|", $l[0];')
check "settings: tags stripped, 200 lines max" "$got" "200|Bold area - Area"

# The search box is shown while the page is drawn (an inline script right after it), not later: no layout shift.
check "search box revealed inline (no layout shift)" "$(curl -s "$URL" | tr -d '\n\t' | grep -c "</div><script>document.querySelector('\[data-delivery-check\]').hidden=false;</script><ul id=\"delivery-area-list\"")" "1"

# No areas: the section goes, the page stays.
$WP eval '$s = (array) get_option( "shevach_core_settings" ); $s["delivery_areas"] = ""; update_option( "shevach_core_settings", $s );' >/dev/null
empty=$(curl -s "$URL")
check "no areas: no area section, page still 200" "$(echo "$empty" | grep -c 'class="delivery-areas"')/$(curl -s -o /dev/null -w '%{http_code}' "$URL")" "0/200"

# A method that is not WooCommerce's own (table rates, couriers) has no plain "cost": priced at checkout, never "Free".
check "other method types: calculated at checkout" "$($WP eval 'class Shevach_Test_Courier extends WC_Shipping_Method { public function __construct() { $this->id = "test_courier"; $this->title = "Courier"; } } echo shevach_theme_delivery_method( new Shevach_Test_Courier() )["price"];')" "Calculated at checkout"

echo "== $pass passed, $fail failed"
[[ $fail -eq 0 ]]
