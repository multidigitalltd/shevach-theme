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

  /* ---- Products with options: choose them in a small dialog from the card ---- */
  var products = {};
  var picker = null;
  function fetchJson(url) {
    return fetch(url, { credentials: 'same-origin' }).then(function (response) {
      if (!response.ok) {
        throw new Error(text.error);
      }
      return response.json();
    });
  }
  // The product's options and its variations (price, stock), from the Store API.
  function productData(id) {
    if (!products[id]) {
      var base = shared.root + 'wc/store/v1/products';
      products[id] = Promise.all([
        fetchJson(base + '/' + id),
        fetchJson(base + '?type=variation&parent=' + id + '&per_page=100')
      ]).then(function (data) {
        var details = {};
        data[1].forEach(function (variation) { details[variation.id] = variation; });
        return {
          name: plain(data[0].name),
          attributes: (data[0].attributes || []).filter(function (attribute) { return attribute.has_variations; }),
          variations: (data[0].variations || []).map(function (variation) {
            return { id: variation.id, attributes: variation.attributes, detail: details[variation.id] };
          })
        };
      });
      products[id].catch(function () { delete products[id]; });
    }
    return products[id];
  }
  function buildPicker() {
    var box = el('dialog', 'quick-add');
    box.setAttribute('aria-labelledby', 'quick-add-title');
    var head = el('div', 'quick-add__head');
    var title = el('h2', 'quick-add__title');
    title.id = 'quick-add-title';
    var close = el('button', 'side-cart__close');
    close.type = 'button';
    close.setAttribute('aria-label', text.close);
    close.setAttribute('data-quick-close', '');
    // The side cart's close icon.
    var icon = dialog.querySelector('[data-side-cart-close] svg');
    if (icon) {
      close.appendChild(icon.cloneNode(true));
    } else {
      close.appendChild(el('span', '', '\u00d7')).setAttribute('aria-hidden', 'true');
    }
    head.appendChild(title);
    head.appendChild(close);
    var groups = el('div', 'quick-add__groups');
    var info = el('div', 'quick-add__info');
    var price = el('p', 'quick-add__price');
    var note = el('p', 'quick-add__note');
    info.appendChild(price);
    info.appendChild(note);
    var message = el('p', 'quick-add__message');
    message.setAttribute('role', 'alert');
    var row = el('div', 'quick-add__row');
    var qty = el('div', 'side-cart__qty');
    var less = el('button', 'side-cart__step', '\u2212');
    less.type = 'button';
    less.setAttribute('data-quick-step', '-1');
    var input = el('input', 'side-cart__input');
    input.type = 'number';
    input.min = '1';
    input.value = '1';
    input.inputMode = 'numeric';
    var more = el('button', 'side-cart__step', '+');
    more.type = 'button';
    more.setAttribute('data-quick-step', '1');
    qty.appendChild(less);
    qty.appendChild(input);
    qty.appendChild(more);
    var addButton = el('button', 'side-cart__btn quick-add__add', text.addToCart);
    addButton.type = 'button';
    row.appendChild(qty);
    row.appendChild(addButton);
    box.appendChild(head);
    box.appendChild(groups);
    box.appendChild(info);
    box.appendChild(message);
    box.appendChild(row);
    document.body.appendChild(box);

    var state = null;
    function key(attribute) {
      return attribute.name;
    }
    // The variation for the chosen options ('' on a variation means any value).
    function find(chosen, except, value) {
      return state.data.variations.filter(function (variation) {
        return variation.attributes.every(function (attribute) {
          var wanted = attribute.name === except ? value : chosen[attribute.name];
          return !attribute.value || wanted === undefined || wanted === attribute.value;
        });
      });
    }
    function available(variation) {
      var detail = variation.detail;
      return !detail || (detail.is_in_stock && detail.is_purchasable);
    }
    function current() {
      var complete = state.data.attributes.every(function (attribute) { return state.chosen[key(attribute)] !== undefined; });
      if (!complete) {
        return null;
      }
      var matches = find(state.chosen);
      return matches.length ? matches[0] : null;
    }
    function refresh() {
      groups.querySelectorAll('.variation-buttons__option').forEach(function (button) {
        var name = button.getAttribute('data-attribute');
        var value = button.getAttribute('data-value');
        button.setAttribute('aria-pressed', state.chosen[name] === value ? 'true' : 'false');
        var open = find(state.chosen, name, value).some(available);
        button.classList.toggle('is-soldout', !open);
        var soldNote = button.querySelector('.variation-buttons__note');
        if (!open && !soldNote) {
          button.appendChild(el('span', 'variation-buttons__note', text.soldOut));
        } else if (open && soldNote) {
          soldNote.remove();
        }
      });
      var variation = current();
      var detail = variation && variation.detail;
      price.textContent = detail ? format(detail.prices.price, detail.prices) : '';
      note.textContent = detail ? plain(detail.description).trim() : '';
      message.textContent = '';
    }
    groups.addEventListener('click', function (event) {
      var button = event.target.closest('.variation-buttons__option');
      if (!button) {
        return;
      }
      var name = button.getAttribute('data-attribute');
      var value = button.getAttribute('data-value');
      if (state.chosen[name] === value) {
        delete state.chosen[name];
      } else {
        state.chosen[name] = value;
      }
      refresh();
    });
    box.addEventListener('click', function (event) {
      if (event.target === box || event.target.closest('[data-quick-close]')) {
        box.close();
        return;
      }
      var step = event.target.closest('[data-quick-step]');
      if (step) {
        input.value = String(Math.max(1, (parseInt(input.value, 10) || 1) + parseInt(step.getAttribute('data-quick-step'), 10)));
      }
    });
    box.addEventListener('close', function () {
      document.documentElement.classList.remove('has-dialog');
      if (state && !state.adding && document.contains(state.trigger)) {
        state.trigger.focus();
      }
    });
    addButton.addEventListener('click', function () {
      var missing = state.data.attributes.filter(function (attribute) { return state.chosen[key(attribute)] === undefined; });
      if (missing.length) {
        message.textContent = text.choose.replace('%s', plain(missing[0].name));
        var first = groups.querySelector('[data-attribute="' + CSS.escape(missing[0].name) + '"]');
        if (first) {
          first.focus();
        }
        return;
      }
      var variation = current();
      if (!variation || !available(variation)) {
        message.textContent = text.unavailable;
        return;
      }
      state.adding = true;
      box.close();
      document.documentElement.classList.remove('has-dialog');
      add({
        id: variation.id,
        quantity: Math.max(1, parseInt(input.value, 10) || 1),
        variation: state.data.attributes.map(function (attribute) {
          return { attribute: attribute.taxonomy || attribute.name, value: state.chosen[key(attribute)] };
        })
      }, state.trigger, state.data.name);
    });

    return function (trigger, data) {
      state = { trigger: trigger, data: data, chosen: {}, adding: false };
      var defaults = {};
      try {
        defaults = JSON.parse(trigger.getAttribute('data-defaults') || '{}');
      } catch (e) {
        defaults = {};
      }
      title.textContent = data.name;
      groups.textContent = '';
      input.value = '1';
      input.setAttribute('aria-label', text.quantity.replace('%s', data.name));
      less.setAttribute('aria-label', text.decrease.replace('%s', data.name));
      more.setAttribute('aria-label', text.increase.replace('%s', data.name));
      data.attributes.forEach(function (attribute, n) {
        var group = el('div', 'quick-add__group');
        var label = el('p', 'quick-add__label', plain(attribute.name));
        label.id = 'quick-add-label-' + n;
        var list = el('div', 'variation-buttons');
        list.setAttribute('role', 'group');
        list.setAttribute('aria-labelledby', label.id);
        var preset = defaults[attribute.taxonomy || ''] || defaults[attribute.name.toLowerCase()];
        attribute.terms.forEach(function (term) {
          var button = el('button', 'variation-buttons__option');
          button.type = 'button';
          button.setAttribute('data-attribute', attribute.name);
          button.setAttribute('data-value', term.slug);
          var name = el('span', 'variation-buttons__name', plain(term.name));
          name.dir = 'auto';
          button.appendChild(name);
          list.appendChild(button);
        });
        // The store's default choice, or the only one there is.
        if (preset && attribute.terms.some(function (term) { return term.slug === preset; })) {
          state.chosen[attribute.name] = preset;
        } else if (attribute.terms.length === 1) {
          state.chosen[attribute.name] = attribute.terms[0].slug;
        }
        group.appendChild(label);
        group.appendChild(list);
        groups.appendChild(group);
      });
      refresh();
      box.showModal();
      document.documentElement.classList.add('has-dialog');
      var focus = groups.querySelector('[aria-pressed="true"]') || groups.querySelector('.variation-buttons__option');
      if (focus) {
        focus.focus();
      }
    };
  }
  function choose(trigger) {
    var id = parseInt(trigger.getAttribute('data-choose'), 10);
    trigger.classList.add('is-loading');
    trigger.setAttribute('aria-busy', 'true');
    return productData(id)
      .then(function (data) {
        if (!data.attributes.length || !data.variations.length) {
          throw new Error(text.error);
        }
        picker = picker || buildPicker();
        picker(trigger, data);
      })
      .catch(function () { window.location.href = trigger.href; })
      .then(function () {
        trigger.classList.remove('is-loading');
        trigger.removeAttribute('aria-busy');
      });
  }

  window.shevachSideCart = { open: open, add: add, choose: choose };
})();
