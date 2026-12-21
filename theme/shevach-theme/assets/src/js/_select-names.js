/**
 * WooCommerce draws the country and neighborhood lists with selectWoo, whose visible box
 * (role="textbox") has no accessible name. Give each one its field's label, again whenever
 * WooCommerce redraws the list (after a country change). Only attributes are set, so the
 * observer does not wake itself.
 */
export function initSelectNames() {
  var forms = document.querySelectorAll('form.checkout, form.woocommerce-cart-form, .woocommerce-address-fields, .woocommerce-shipping-calculator');
  if (!forms.length) {
    return;
  }
  function name() {
    document.querySelectorAll('.select2-selection__rendered[role="textbox"][id^="select2-"]').forEach(function (box) {
      var id = box.id.replace(/^select2-/, '').replace(/-container$/, '');
      var label = document.querySelector('label[for="' + CSS.escape(id) + '"]');
      if (!label) {
        return;
      }
      var text = label.textContent.replace(/\*/g, '').replace(/\s+/g, ' ').trim();
      if (text && box.getAttribute('aria-label') !== text) {
        box.setAttribute('aria-label', text);
      }
    });
  }
  if ('MutationObserver' in window) {
    var observer = new MutationObserver(name);
    forms.forEach(function (form) {
      observer.observe(form, { childList: true, subtree: true });
    });
  }
  name();
}
