/**
 * Side cart: a <dialog> filled from WooCommerce's Store API (no jQuery, no cart fragments).
 * Loaded on demand by base.js. Exposes window.shevachSideCart = { open, add }.
 */
(function () {
  'use strict';
  var shared = window.shevachCart;
  var dialog = shared && shared.dialog;
  if (!dialog) {
    return;
  }
  var api = shared.root + 'wc/store/v1/cart';
  var text = JSON.parse(dialog.getAttribute('data-labels') || '{}');
  var taxIncl = dialog.hasAttribute('data-tax-incl');
  // Minor-unit amount plus its tax when the store displays cart prices with tax.
  function withTax(amount, tax) {
    return String((parseInt(amount, 10) || 0) + (taxIncl ? parseInt(tax, 10) || 0 : 0));
  }
  var body = dialog.querySelector('[data-side-cart-body]');
  var foot = dialog.querySelector('[data-side-cart-foot]');
  var empty = dialog.querySelector('[data-side-cart-empty]');
  var subtotal = dialog.querySelector('[data-side-cart-subtotal]');
  var notice = dialog.querySelector('[data-side-cart-notice]');
  var nonce = '';
  var opener = null;
  var busy = false;
  var timers = {};
  // Cart changes run one after another, so a slower request can never undo a newer one.
  var queue = Promise.resolve();
  function enqueue(task) {
    queue = queue.then(task, task);
    return queue;
  }
  // A click on −/+ or remove replaces any typed quantity still waiting to be sent for that item.
  function cancelPending(key) {
    window.clearTimeout(timers[key]);
    delete timers[key];
  }

  function format(minor, currency) {
    var unit = Math.pow(10, currency.currency_minor_unit || 0);
    var value = parseInt(minor, 10) / unit;
    // Like the live site: "50 ₪", "14.90 ₪".
    var fixed = value % 1 === 0 ? String(value) : value.toFixed(currency.currency_minor_unit || 2);
    var parts = fixed.split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, currency.currency_thousand_separator || '');
    return (currency.currency_prefix || '') + parts.join(currency.currency_decimal_separator || '.') + (currency.currency_suffix || '');
  }
  function plain(html) {
    return new DOMParser().parseFromString(html || '', 'text/html').body.textContent || '';
  }
  function say(message, isError) {
    notice.textContent = '';
    notice.classList.toggle('is-error', !!isError);
    notice.setAttribute('role', isError ? 'alert' : 'status');
    // Re-set on the next frame so the same message is announced again.
    window.requestAnimationFrame(function () {
      notice.textContent = message;
    });
  }

  function request(path, data, retried) {
    var options = { credentials: 'same-origin', headers: { 'Content-Type': 'application/json' } };
    if (data) {
      options.method = 'POST';
      options.body = JSON.stringify(data);
      options.headers.Nonce = nonce;
    }
    return fetch(api + path, options).then(function (response) {
      nonce = response.headers.get('Nonce') || nonce;
      return response.json().then(function (json) {
        // An expired nonce (page served from cache): fetch a fresh one once and retry.
        if (!response.ok && json && json.code === 'woocommerce_rest_invalid_nonce' && !retried) {
          return request('', null).then(function () { return request(path, data, true); });
        }
        if (!response.ok) {
          var error = new Error(plain(json && json.message) || text.error);
          error.cart = json && json.data && json.data.cart;
          throw error;
        }
        return json;
      });
    });
  }

  function el(tag, className, content) {
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (content) {
      node.textContent = content;
    }
    return node;
  }

  function render(cart) {
    shared.setCount(cart.items_count);
    body.textContent = '';
    foot.hidden = !cart.items.length;
    empty.hidden = !!cart.items.length;
    if (!cart.items.length) {
      return;
    }
    var list = el('ul', 'side-cart__items');
    list.setAttribute('role', 'list');
    cart.items.forEach(function (item) {
      var name = plain(item.name);
      var li = el('li', 'side-cart__item');
      li.setAttribute('data-key', item.key);

      var image = item.images && item.images[0];
      if (image) {
        var img = el('img', 'side-cart__img');
        img.src = image.thumbnail;
        img.alt = '';
        img.width = 64;
        img.height = 64;
        img.loading = 'lazy';
        li.appendChild(img);
      }
      var info = el('div', 'side-cart__info');
      var link = el('a', 'side-cart__name', name);
      link.href = item.permalink;
      info.appendChild(link);
      if (item.variation && item.variation.length) {
        info.appendChild(el('p', 'side-cart__meta', item.variation.map(function (v) {
          return plain(v.attribute) + ': ' + plain(v.value);
        }).join(', ')));
      }
      info.appendChild(el('p', 'side-cart__price', format(item.prices.price, item.prices)));

      var row = el('div', 'side-cart__row');
      var limits = item.quantity_limits || {};
      var qty = el('div', 'side-cart__qty');
      var minus = el('button', 'side-cart__step', '−');
      var input = el('input', 'side-cart__input');
      var plus = el('button', 'side-cart__step', '+');
      var id = 'side-cart-qty-' + item.key;
      var label = el('label', 'screen-reader-text', text.quantity.replace('%s', name));
      label.htmlFor = id;
      input.id = id;
      input.type = 'number';
      input.inputMode = 'numeric';
      input.min = limits.minimum || 1;
      input.max = limits.maximum || '';
      input.step = limits.multiple_of || 1;
      input.value = item.quantity;
      input.disabled = limits.editable === false;
      minus.type = plus.type = 'button';
      minus.setAttribute('aria-label', text.decrease.replace('%s', name));
      plus.setAttribute('aria-label', text.increase.replace('%s', name));
      minus.setAttribute('data-step', '-1');
      plus.setAttribute('data-step', '1');
      minus.disabled = input.disabled || item.quantity <= (limits.minimum || 1);
      plus.disabled = input.disabled || (limits.maximum && item.quantity >= limits.maximum);
      qty.appendChild(label);
      qty.appendChild(minus);
      qty.appendChild(input);
      qty.appendChild(plus);
      row.appendChild(qty);
      row.appendChild(el('p', 'side-cart__total', format(withTax(item.totals.line_subtotal, item.totals.line_subtotal_tax), item.totals)));
      info.appendChild(row);
      li.appendChild(info);

      var remove = el('button', 'side-cart__remove');
      remove.type = 'button';
      remove.setAttribute('aria-label', text.remove.replace('%s', name));
      remove.setAttribute('data-remove', item.key);
      remove.setAttribute('data-name', name);
      remove.innerHTML = '<svg width="18" height="18" aria-hidden="true" focusable="false"><use href="#i-close"></use></svg>';
      li.appendChild(remove);
      list.appendChild(li);
    });
    body.appendChild(list);
    subtotal.textContent = format(withTax(cart.totals.total_items, cart.totals.total_items_tax), cart.totals);
  }

  function setBusy(on) {
    busy = on;
    body.setAttribute('aria-busy', on ? 'true' : 'false');
    dialog.classList.toggle('is-busy', on);
  }

  function show(trigger) {
    if (trigger) {
      opener = trigger;
    }
    if (!dialog.open) {
      dialog.showModal();
      document.documentElement.classList.add('has-dialog');
      window.requestAnimationFrame(function () {
        dialog.classList.add('is-open');
      });
    }
  }

  function open(trigger) {
    show(trigger);
    if (!body.children.length) {
      body.appendChild(el('p', 'side-cart__loading', text.loading));
    }
    setBusy(true);
    return request('', null)
      .then(render)
      .catch(function (error) { say(error.message, true); })
      .then(function () { setBusy(false); });
  }

  function add(payload, trigger, name) {
    if (trigger) {
      trigger.classList.add('is-loading');
      trigger.setAttribute('aria-busy', 'true');
    }
    var ready = nonce ? Promise.resolve() : request('', null);
    return ready
      .then(function () { return request('/add-item', payload); })
      .then(function (cart) {
        show(trigger);
        render(cart);
        say(text.added.replace('%s', name || ''));
      })
      .catch(function (error) {
        show(trigger);
        if (error.cart) {
          render(error.cart);
        } else if (!body.children.length) {
          request('', null).then(render).catch(function () {});
        }
        say(error.message, true);
      })
      .then(function () {
        if (trigger) {
          trigger.classList.remove('is-loading');
          trigger.removeAttribute('aria-busy');
        }
      });
  }

  function update(key, quantity) {
    setBusy(true);
    return request('/update-item', { key: key, quantity: quantity })
      .then(function (cart) {
        render(cart);
        var input = document.getElementById('side-cart-qty-' + key);
        if (input) {
          input.focus();
        }
        say(text.updated);
      })
      .catch(function (error) {
        if (error.cart) {
          render(error.cart);
        }
        say(error.message, true);
      })
      .then(function () { setBusy(false); });
  }

  function remove(button) {
    var item = button.closest('.side-cart__item');
    var next = item.nextElementSibling || item.previousElementSibling;
    var nextKey = next && next.getAttribute('data-key');
    var name = button.getAttribute('data-name');
    setBusy(true);
    return request('/remove-item', { key: button.getAttribute('data-remove') })
      .then(function (cart) {
        render(cart);
        // Keep focus in the panel: the next item's remove button, else the close button.
        var target = nextKey && dialog.querySelector('[data-remove="' + nextKey + '"]');
        (target || dialog.querySelector('[data-side-cart-close]')).focus();
        say(text.removed.replace('%s', name));
      })
      .catch(function (error) { say(error.message, true); })
      .then(function () { setBusy(false); });
  }

  dialog.addEventListener('click', function (event) {
    if (event.target === dialog || event.target.closest('[data-side-cart-close]')) {
      dialog.close(); // A click on the backdrop targets the dialog itself.
      return;
    }
    if (busy) {
      return;
    }
    var step = event.target.closest('[data-step]');
    if (step) {
      var input = step.parentNode.querySelector('input');
      var stepKey = step.closest('.side-cart__item').getAttribute('data-key');
      var value = (parseInt(input.value, 10) || 0) + parseInt(step.getAttribute('data-step'), 10) * (parseInt(input.step, 10) || 1);
      cancelPending(stepKey);
      enqueue(function () { return update(stepKey, Math.max(parseInt(input.min, 10) || 1, value)); });
      return;
    }
    var removeButton = event.target.closest('[data-remove]');
    if (removeButton) {
      cancelPending(removeButton.getAttribute('data-remove'));
      enqueue(function () { return remove(removeButton); });
    }
  });
  dialog.addEventListener('change', function (event) {
    var input = event.target.closest('.side-cart__input');
    if (!input) {
      return;
    }
    var key = input.closest('.side-cart__item').getAttribute('data-key');
    window.clearTimeout(timers[key]);
    timers[key] = window.setTimeout(function () {
      delete timers[key];
      var value = parseInt(input.value, 10);
      if (value > 0) {
        enqueue(function () { return update(key, value); });
      }
    }, 300);
  });
  dialog.addEventListener('close', function () {
    dialog.classList.remove('is-open');
    document.documentElement.classList.remove('has-dialog');
    notice.textContent = '';
    if (opener && document.contains(opener)) {
      opener.focus();
    }
    opener = null;
  });

  window.shevachSideCart = { open: open, add: add };
})();
