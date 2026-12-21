/**
 * Cart, checkout and account pages. WooCommerce's own scripts (jQuery) run here, because
 * payment and delivery plugins depend on them; this file only adds:
 * - quantity -/+ buttons in the cart,
 * - automatic cart update after a quantity change (the "Update cart" button stays for no-JS),
 * - the "Home delivery / Store pickup" choice on the checkout (see _pickup.js),
 * - names for WooCommerce's country and neighborhood lists (see _select-names.js),
 * - the delivery date and time (see _slots.js).
 */
import { initQuantityButtons } from './_quantity.js';
import { initPickup } from './_pickup.js';
import { initSelectNames } from './_select-names.js';
import { initSlots } from './_slots.js';

(function () {
  'use strict';

  initQuantityButtons();
  initPickup();
  initSelectNames();
  initSlots();

  if (!document.body.classList.contains('woocommerce-cart')) {
    return;
  }
  document.documentElement.classList.add('js-auto-update'); // Normally already set in <head>.

  var timer;
  function update() {
    // WooCommerce's cart.js replaces the form after each update, so look it up each time.
    var button = document.querySelector('.woocommerce-cart-form button[name="update_cart"]');
    if (button) {
      button.disabled = false;
      button.removeAttribute('aria-disabled');
      button.click();
    }
  }

  document.addEventListener('change', function (event) {
    if (!event.target.matches('.woocommerce-cart-form .qty')) {
      return;
    }
    clearTimeout(timer);
    // Short pause so several -/+ taps become one update.
    timer = setTimeout(update, 700);
  });

  // Enter in a quantity field updates at once (WooCommerce would otherwise apply the coupon field's submit).
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Enter' && event.target.matches('.woocommerce-cart-form .qty')) {
      event.preventDefault();
      clearTimeout(timer);
      update();
    }
  });
})();
