/**
 * Quantity -/+ buttons around WooCommerce's number field (product page, cart).
 * The buttons are hidden from assistive tech; the number field itself is the control.
 */
export function initQuantityButtons() {
  document.addEventListener('click', function (event) {
    var button = event.target.closest('.qty-btn');
    if (!button) {
      return;
    }
    var input = button.closest('.quantity').querySelector('.qty');
    if (!input || input.disabled || input.readOnly) {
      return;
    }
    var step = parseFloat(input.step) || 1;
    var min = input.min === '' ? 1 : parseFloat(input.min);
    // The cart allows 0 (remove), but the minus button stops at one item: removing has its own button.
    if (min <= 0) {
      min = step;
    }
    var max = input.max === '' ? Infinity : parseFloat(input.max);
    var value = (parseFloat(input.value) || 0) + step * parseFloat(button.getAttribute('data-qty'));
    var next = Math.min(max, Math.max(min, value));
    if (String(next) === input.value) {
      return;
    }
    input.value = next;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });
}
