/**
 * Checkout: "Home delivery / Store pickup" above the address (replaces the live site's snippet
 * 128, without jQuery). Settings and words come from the server (window.shevachPickup).
 *
 * - Pickup selects WooCommerce's local pickup rate and hides the address fields (their
 *   "required" marks come back with delivery). The server checks the choice again.
 * - Delivery selects the first delivery rate; with none yet, a hint asks for a neighborhood.
 * - WooCommerce redraws the rates after each update: a MutationObserver on the order review
 *   catches that (WooCommerce's own events are jQuery-only). Selecting a rate dispatches a
 *   native "change", which WooCommerce's checkout script handles like a click.
 */
export function initPickup() {
  var cfg = window.shevachPickup;
  var form = document.querySelector('form.checkout.woocommerce-checkout');
  if (!cfg || !form || document.getElementById('shevach-pickup')) {
    return;
  }
  var state = form.querySelector('#billing_state_field');
  if (!state) {
    return;
  }
  var words = cfg.words || {};
  var selector = 'input[name="shipping_method[0]"]';
  var rowSelector = cfg.fields
    .concat(['country'])
    .map(function (key) { return '#billing_' + key + '_field'; })
    .concat(['#ship-to-different-address', '.shipping_address'])
    .join(',');

  // The choice: a fieldset with a legend and two radio buttons.
  var box = document.createElement('fieldset');
  box.id = 'shevach-pickup';
  box.className = 'delivery-choice';
  box.hidden = true;
  var legend = document.createElement('legend');
  legend.textContent = words.legend || '';
  box.appendChild(legend);
  var choices = {};
  ['delivery', 'pickup'].forEach(function (mode) {
    var label = document.createElement('label');
    label.className = 'delivery-choice__option';
    var input = document.createElement('input');
    input.type = 'radio';
    input.name = cfg.name;
    input.value = mode;
    var text = document.createElement('span');
    var strong = document.createElement('strong');
    strong.textContent = words[mode] || mode;
    text.appendChild(strong);
    if (mode === 'pickup' && words.address) {
      var small = document.createElement('small');
      small.textContent = words.address;
      text.appendChild(small);
    }
    label.appendChild(input);
    label.appendChild(text);
    box.appendChild(label);
    choices[mode] = input;
  });
  var hint = document.createElement('p');
  hint.className = 'delivery-choice__hint';
  hint.setAttribute('role', 'status');
  box.appendChild(hint);

  // In place of the live site's "Delivery method" heading (Checkout Field Editor) when it has
  // one, else before the neighborhood. WooCommerce re-sorts the rows by data-priority when the
  // country loads (rows without one go to the top), so the choice takes its neighbour's
  // priority: the sort is stable and keeps it next to that row.
  var anchor = form.querySelector('#billing_delivery_method_field');
  var next = anchor || state;
  box.classList.add('form-row');
  box.setAttribute('data-priority', next.getAttribute('data-priority') || '');
  if (anchor) {
    anchor.after(box);
    anchor.hidden = true;
  } else {
    state.before(box);
  }

  var mode = '';
  var autoTarget = '';

  function isPickup(input) {
    return /^local_pickup:\d+$/.test(input.value);
  }

  function rates() {
    return Array.prototype.filter.call(form.querySelectorAll(selector), function (input) {
      return !input.disabled && (input.type === 'radio' || input.type === 'hidden');
    });
  }

  function hideFields(pickup) {
    form.querySelectorAll(rowSelector).forEach(function (row) {
      if (pickup) {
        if (!row.classList.contains('delivery-away')) {
          row.dataset.shevachRequired = ['validate-required', 'thwcfd-required']
            .filter(function (c) { return row.classList.contains(c); })
            .join(' ');
        }
        row.classList.add('delivery-away');
        row.classList.remove('validate-required', 'thwcfd-required', 'woocommerce-invalid', 'woocommerce-invalid-required-field');
        row.querySelectorAll('input,select,textarea').forEach(function (field) {
          if (!('shevachBefore' in field.dataset)) {
            field.dataset.shevachBefore = JSON.stringify({
              required: field.required,
              aria: field.getAttribute('aria-required'),
            });
          }
          field.required = false;
          field.removeAttribute('aria-required');
        });
      } else if (row.classList.contains('delivery-away')) {
        row.classList.remove('delivery-away');
        (row.dataset.shevachRequired || '').split(' ').filter(Boolean).forEach(function (c) {
          row.classList.add(c);
        });
        delete row.dataset.shevachRequired;
        row.querySelectorAll('input,select,textarea').forEach(function (field) {
          if (!('shevachBefore' in field.dataset)) {
            return;
          }
          var before = JSON.parse(field.dataset.shevachBefore);
          delete field.dataset.shevachBefore;
          field.required = before.required;
          if (before.aria !== null) {
            field.setAttribute('aria-required', before.aria);
          }
        });
      }
    });
    if (pickup) {
      var other = form.querySelector('#ship-to-different-address-checkbox');
      if (other && other.checked) {
        other.checked = false;
        other.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
  }

  function setDisabled(disabled) {
    Object.keys(choices).forEach(function (key) {
      choices[key].disabled = disabled;
    });
  }

  function sync() {
    var all = rates();
    var pickup = all.filter(isPickup)[0];
    var delivery = all.filter(function (input) { return !isPickup(input); });
    var current = all.filter(function (input) { return input.checked || input.type === 'hidden'; })[0];
    var otherPackages = form.querySelector('input[name^="shipping_method["]:not([name="shipping_method[0]"]),select.shipping_method');
    if (!pickup || otherPackages) {
      box.hidden = true;
      setDisabled(true);
      hideFields(false);
      mode = '';
      autoTarget = '';
      return;
    }
    if (!mode) {
      mode = current === pickup && delivery.length ? 'pickup' : 'delivery';
    }
    var active = mode === 'pickup';
    box.hidden = false;
    setDisabled(false);
    Object.keys(choices).forEach(function (key) {
      choices[key].checked = mode === key;
      choices[key].parentNode.classList.toggle('is-chosen', mode === key);
    });
    var showHint = !active && !delivery.length;
    var hintText = showHint ? words.hint || '' : '';
    if (hint.textContent !== hintText) {
      hint.textContent = hintText;
    }
    hint.hidden = !showHint;
    hideFields(active);
    // Let WooCommerce recalculate the total and tell the delivery-slot and payment plugins.
    var target = active ? pickup : (delivery.indexOf(current) >= 0 ? current : delivery[0]);
    if (target && target !== current && target.type === 'radio') {
      if (autoTarget === target.value) {
        return;
      }
      autoTarget = target.value;
      target.checked = true;
      target.dispatchEvent(new Event('change', { bubbles: true }));
    } else {
      autoTarget = '';
    }
  }

  box.addEventListener('change', function (event) {
    mode = event.target.value;
    autoTarget = '';
    sync();
  });
  form.addEventListener('change', function (event) {
    var input = event.target;
    if (!input.matches(selector) || !input.checked || input.value === autoTarget) {
      return;
    }
    mode = isPickup(input) ? 'pickup' : 'delivery';
    sync();
  });

  // The rates are redrawn inside the order review after each update.
  var queued = false;
  function later() {
    if (queued) {
      return;
    }
    queued = true;
    window.requestAnimationFrame(function () {
      queued = false;
      sync();
    });
  }
  // Only the order review: our own changes to the form must not wake the observer.
  var review = document.getElementById('order_review');
  if (review && 'MutationObserver' in window) {
    new MutationObserver(later).observe(review, { childList: true, subtree: true });
  }
  window.addEventListener('pageshow', later);
  sync();
}
