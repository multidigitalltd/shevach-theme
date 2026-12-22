#!/usr/bin/env bash
# A product picture next to each item in the order emails (1.9.14), against a LOCAL site: the
# store's new-order email and the customer's receipt, in WooCommerce's classic and new email
# designs. Renders the emails without sending them; puts the design setting back.
# Usage: tools/test-email-images.sh
set -uo pipefail
WP="wp --allow-root --path=${WP_PATH:-/home/user/wp-local/public}"
pass=0; fail=0
check() { # name, got, want
  if [[ "$2" == "$3" ]]; then echo "PASS  $1"; pass=$((pass+1)); else echo "FAIL  $1 -> got '$2' want '$3'"; fail=$((fail+1)); fi
}
DESIGN_BEFORE=$($WP option get woocommerce_feature_email_improvements_enabled 2>/dev/null || true)
trap 'if [ -n "$DESIGN_BEFORE" ]; then $WP option update woocommerce_feature_email_improvements_enabled "$DESIGN_BEFORE" >/dev/null; else $WP option delete woocommerce_feature_email_improvements_enabled >/dev/null 2>&1; fi' EXIT
# An order whose products have pictures.
ORDER=$($WP eval 'foreach ( wc_get_orders( array( "limit" => 50, "return" => "objects" ) ) as $o ) { $ok = count( $o->get_items() ) > 0; foreach ( $o->get_items() as $i ) { $p = $i->get_product(); $ok = $ok && $p && $p->get_image_id(); } if ( $ok ) { echo $o->get_id(); break; } }')
check "an order whose products have pictures" "$([ -n "$ORDER" ] && echo found)" "found"
render() { # email class -> number of product pictures and the picture width
  $WP eval "\$m = WC()->mailer()->get_emails()['$1']; \$m->object = wc_get_order( $ORDER ); \$h = \$m->style_inline( \$m->get_content() ); preg_match_all( '/<img[^>]*wp-content\/uploads[^>]*>/', \$h, \$x ); preg_match( '/width=\"(\d+)\"/', \$x[0][0] ?? '', \$w ); echo count( \$x[0] ), ' ', \$w[1] ?? 0;"
}
ITEMS=$($WP eval "echo count( wc_get_order( $ORDER )->get_items() );")
for design in no yes; do
  $WP option update woocommerce_feature_email_improvements_enabled "$design" >/dev/null
  name=$([ "$design" = no ] && echo classic || echo new)
  read -r n w <<< "$(render WC_Email_New_Order)"
  check "$name design, store's new-order email: a picture per item" "$n" "$ITEMS"
  read -r n2 w2 <<< "$(render WC_Email_Customer_Processing_Order)"
  check "$name design, customer's receipt: a picture per item" "$n2" "$ITEMS"
  if [ "$design" = no ]; then check "classic design: picture 64px wide" "$w" "64"; fi
done
echo "$pass passed, $fail failed"
[ "$fail" -eq 0 ]
