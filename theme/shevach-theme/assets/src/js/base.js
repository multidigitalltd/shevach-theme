/**
 * Site-wide behaviour (vanilla JS, no jQuery). Loaded with defer.
 * - Off-canvas menu (<dialog>) with tabs and sub-category disclosures.
 * - Cart count badge (only when WooCommerce says the cart has items) and side cart loader.
 * - Live search.
 */
document.documentElement.classList.add('js');

/* ---- Off-canvas ---- */
(function () {
  var dialog = document.getElementById('offcanvas');
  if (!dialog || typeof dialog.showModal !== 'function') {
    return;
  }
  var opener = null;
  var tabs = Array.prototype.slice.call(dialog.querySelectorAll('[role="tab"]'));

  function selectTab(tab, focus) {
    tabs.forEach(function (t) {
      var on = t === tab;
      t.setAttribute('aria-selected', on ? 'true' : 'false');
      t.tabIndex = on ? 0 : -1;
      document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
    });
    if (focus) {
      tab.focus();
    }
  }

  function close() {
    dialog.close();
  }

  document.addEventListener('click', function (event) {
    var open = event.target.closest('[data-offcanvas-open]');
    if (open) {
      opener = open;
      var tab = document.getElementById('oc-tab-' + open.getAttribute('data-offcanvas-open'));
      if (tab) {
        selectTab(tab, false);
      }
      dialog.showModal();
      document.documentElement.classList.add('has-dialog');
      open.setAttribute('aria-expanded', 'true');
      return;
    }
    if (event.target.closest('[data-offcanvas-close]') || event.target === dialog) {
      close(); // A click on the backdrop targets the dialog itself.
      return;
    }
    var toggle = event.target.closest('.oc-cats__toggle');
    if (toggle) {
      var expanded = toggle.getAttribute('aria-expanded') === 'true';
      toggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      document.getElementById(toggle.getAttribute('aria-controls')).hidden = expanded;
    }
  });

  dialog.addEventListener('close', function () {
    document.documentElement.classList.remove('has-dialog');
    if (opener) {
      opener.setAttribute('aria-expanded', 'false');
      opener.focus();
    }
  });

  tabs.forEach(function (tab, i) {
    tab.addEventListener('click', function () {
      selectTab(tab, false);
    });
    tab.addEventListener('keydown', function (event) {
      var rtl = document.dir === 'rtl';
      var next = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, Home: -i, End: tabs.length - 1 - i }[event.key];
      if (next !== undefined) {
        event.preventDefault();
        selectTab(tabs[(i + next + tabs.length) % tabs.length], true);
      }
    });
  });
})();

/* ---- Cart: count badge, side cart loader ---- */
(function () {
  var badges = document.querySelectorAll('[data-cart-count]');
  var dialog = document.getElementById('side-cart');
  // The dialog carries the REST root in the page's language, so cart items come back translated.
  var root = ((dialog && dialog.getAttribute('data-rest')) || '/wp-json/').replace(/\/?$/, '/');
  var loading = null;

  function setCount(count) {
    badges.forEach(function (badge) {
      var link = badge.closest('a');
      var label = link && link.querySelector('.screen-reader-text');
      if (label && !label.hasAttribute('data-label')) {
        label.setAttribute('data-label', label.textContent);
      }
      badge.textContent = count;
      badge.hidden = !count;
      badge.setAttribute('aria-hidden', 'true');
      if (label) {
        label.textContent = label.getAttribute('data-label') + (count ? ' (' + count + ')' : '');
      }
    });
  }

  // The side cart script is loaded on first use (or when the pointer/focus gets close).
  function load() {
    if (!dialog || typeof dialog.showModal !== 'function' || !window.fetch) {
      return Promise.reject(new Error('unsupported'));
    }
    if (!loading) {
      loading = new Promise(function (resolve, reject) {
        var script = document.createElement('script');
        script.src = dialog.getAttribute('data-src');
        script.onload = function () {
          if (window.shevachSideCart) {
            resolve(window.shevachSideCart);
          } else {
            reject(new Error('side cart missing'));
          }
        };
        script.onerror = function () {
          loading = null;
          reject(new Error('side cart failed to load'));
        };
        document.head.appendChild(script);
      });
    }
    return loading;
  }

  window.shevachCart = { root: root, setCount: setCount, load: load, dialog: dialog };

  if (badges.length && window.fetch && document.cookie.indexOf('woocommerce_items_in_cart=1') !== -1) {
    fetch(root + 'wc/store/v1/cart', { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (cart) {
        if (cart) {
          setCount(cart.items_count);
        }
      })
      .catch(function () {});
  }

  if (!dialog || typeof dialog.showModal !== 'function') {
    return; // Cart and checkout pages, old browsers: plain links and forms.
  }
  document.querySelectorAll('[data-cart-link]').forEach(function (link) {
    link.setAttribute('aria-haspopup', 'dialog');
  });
  function warm(event) {
    if (event.target.closest && event.target.closest('[data-cart-link], .product-card__btn[data-product-id], .product-card__btn[data-choose], .single_add_to_cart_button')) {
      load().catch(function () {});
    }
  }
  document.addEventListener('pointerover', warm, { passive: true });
  document.addEventListener('focusin', warm);
  document.addEventListener('click', function (event) {
    var link = event.target.closest('[data-cart-link]');
    if (link) {
      event.preventDefault();
      load().then(function (cart) { cart.open(link); }, function () { window.location.href = link.href; });
      return;
    }
    var choose = event.target.closest('.product-card__btn[data-choose]');
    if (choose && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
      event.preventDefault();
      load().then(function (cart) { cart.choose(choose); }, function () { window.location.href = choose.href; });
      return;
    }
    var add = event.target.closest('.product-card__btn[data-product-id]');
    if (add && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
      event.preventDefault();
      var card = add.closest('.product-card');
      var title = card && card.querySelector('.product-card__title');
      load().then(function (cart) {
        cart.add({ id: parseInt(add.getAttribute('data-product-id'), 10), quantity: 1 }, add, title ? title.textContent.trim() : '');
      }, function () { window.location.href = add.href; });
    }
  });
})();

/* ---- Live search (combobox + listbox, WAI-ARIA APG pattern) ---- */
(function () {
  var forms = document.querySelectorAll('form[data-suggest]');
  if (!forms.length || !window.fetch) {
    return;
  }
  forms.forEach(function (form, n) {
    var input = form.querySelector('input[type="search"]');
    var endpoint = form.getAttribute('data-suggest');
    if (!input || !endpoint) {
      return;
    }
    var list = document.createElement('ul');
    var status = document.createElement('div');
    var label = form.querySelector('label');
    var timer;
    var controller;
    var options = [];
    var active = -1;

    list.id = 'search-suggest-' + n;
    list.className = 'search-suggest';
    list.setAttribute('role', 'listbox');
    if (label) {
      list.setAttribute('aria-label', label.textContent.trim());
    }
    list.hidden = true;
    status.className = 'screen-reader-text';
    status.setAttribute('role', 'status');
    form.appendChild(list);
    form.appendChild(status);
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', list.id);

    function close() {
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      active = -1;
    }
    function open() {
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }
    function highlight(index) {
      options.forEach(function (option, i) {
        option.setAttribute('aria-selected', i === index ? 'true' : 'false');
      });
      active = index;
      if (index < 0) {
        input.removeAttribute('aria-activedescendant');
        return;
      }
      input.setAttribute('aria-activedescendant', options[index].id);
      options[index].scrollIntoView({ block: 'nearest' });
    }
    function option(id, url, className) {
      var li = document.createElement('li');
      li.id = list.id + '-' + id;
      li.className = 'search-suggest__item' + (className ? ' ' + className : '');
      li.setAttribute('role', 'option');
      li.setAttribute('aria-selected', 'false');
      li.setAttribute('data-url', url);
      return li;
    }
    function render(data) {
      list.textContent = '';
      options = [];
      active = -1;
      data.items.forEach(function (item, i) {
        var li = option(i, item.url);
        if (item.image) {
          var img = document.createElement('img');
          img.src = item.image;
          img.alt = '';
          img.width = 44;
          img.height = 44;
          img.className = 'search-suggest__img';
          li.appendChild(img);
        }
        var name = document.createElement('span');
        name.className = 'search-suggest__name';
        name.textContent = item.name;
        li.appendChild(name);
        if (item.price) {
          var price = document.createElement('span');
          price.className = 'search-suggest__price';
          price.textContent = item.price;
          li.appendChild(price);
        }
        list.appendChild(li);
        options.push(li);
      });
      if (data.items.length) {
        var all = option('all', data.all, 'search-suggest__all');
        all.textContent = form.getAttribute('data-label-all');
        list.appendChild(all);
        options.push(all);
        status.textContent = form.getAttribute('data-label-results').replace('%d', data.items.length);
      } else {
        var none = document.createElement('li');
        none.className = 'search-suggest__none';
        none.setAttribute('role', 'presentation');
        none.textContent = form.getAttribute('data-label-none');
        list.appendChild(none);
        status.textContent = form.getAttribute('data-label-none');
      }
      open();
    }
    function search() {
      var q = input.value.trim();
      if (q.length < 2) {
        close();
        status.textContent = '';
        return;
      }
      if (controller) {
        controller.abort();
      }
      controller = window.AbortController ? new AbortController() : null;
      fetch(endpoint + (endpoint.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(q), {
        signal: controller ? controller.signal : undefined,
        credentials: 'omit',
      })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (data) {
          if (data && Array.isArray(data.items) && input.value.trim() === q) {
            render(data);
          }
        })
        .catch(function () {});
    }

    input.addEventListener('input', function () {
      window.clearTimeout(timer);
      timer = window.setTimeout(search, 220);
    });
    input.addEventListener('keydown', function (event) {
      var expanded = !list.hidden && options.length;
      if (event.key === 'ArrowDown' && expanded) {
        event.preventDefault();
        highlight(active + 1 >= options.length ? 0 : active + 1);
      } else if (event.key === 'ArrowUp' && expanded) {
        event.preventDefault();
        highlight(active <= 0 ? options.length - 1 : active - 1);
      } else if (event.key === 'Enter' && expanded && active >= 0) {
        event.preventDefault();
        window.location.href = options[active].getAttribute('data-url');
      } else if (event.key === 'Escape' && !list.hidden) {
        event.preventDefault();
        close();
      }
    });
    list.addEventListener('mousedown', function (event) {
      event.preventDefault(); // Keep focus in the field.
    });
    list.addEventListener('click', function (event) {
      var li = event.target.closest('[data-url]');
      if (li) {
        window.location.href = li.getAttribute('data-url');
      }
    });
    input.addEventListener('blur', function () {
      window.setTimeout(close, 150);
    });
    input.addEventListener('focus', function () {
      if (options.length && input.value.trim().length >= 2) {
        open();
      }
    });
  });
})();

/* ---- Accessibility toolbar (template-parts/a11y-toolbar.php) ---- */
(function () {
  var button = document.querySelector('[data-a11y-open]');
  var panel = document.getElementById('a11y-panel');
  var form = panel && panel.querySelector('[data-a11y-form]');
  if (!button || !form) {
    return;
  }
  var KEY = 'shevach-a11y';
  var root = document.documentElement;
  var status = form.querySelector('[data-a11y-status]');
  var prefs = {};
  try {
    prefs = JSON.parse(localStorage.getItem(KEY) || '{}') || {};
  } catch (e) {
    prefs = {};
  }

  // Classes on <html>, as the early script in the <head> sets them.
  function apply() {
    root.className = root.className.replace(/(^|\s)a11y-\S+/g, '').trim();
    Object.keys(prefs).forEach(function (key) {
      if (prefs[key]) {
        root.classList.add('a11y-' + key + (key === 'size' ? '-' + prefs[key] : ''));
      }
    });
    try {
      localStorage.setItem(KEY, JSON.stringify(prefs));
    } catch (e) {
      // Private mode: the choices last for this page only.
    }
  }

  function sync() {
    Array.prototype.forEach.call(form.elements, function (field) {
      if (field.type === 'radio') {
        field.checked = String(prefs.size || 0) === field.value;
      } else if (field.type === 'checkbox') {
        field.checked = !!prefs[field.name];
      }
    });
  }

  function open(show) {
    panel.hidden = !show;
    button.setAttribute('aria-expanded', show ? 'true' : 'false');
    if (show) {
      sync();
      (form.querySelector('input:checked') || form.querySelector('input')).focus();
    }
  }

  button.addEventListener('click', function () {
    open(panel.hidden);
  });
  panel.querySelector('[data-a11y-close]').addEventListener('click', function () {
    open(false);
    button.focus();
  });
  form.addEventListener('change', function (event) {
    var field = event.target;
    prefs[field.name] = field.type === 'radio' ? Number(field.value) : (field.checked ? 1 : 0);
    status.textContent = '';
    apply();
  });
  form.querySelector('[data-a11y-reset]').addEventListener('click', function () {
    prefs = {};
    sync();
    apply();
    status.textContent = status.getAttribute('data-text');
  });
  // Escape closes the panel and returns to its button; so does a click elsewhere on the page.
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !panel.hidden) {
      open(false);
      button.focus();
    }
  });
  document.addEventListener('click', function (event) {
    if (!panel.hidden && !panel.contains(event.target) && !button.contains(event.target)) {
      open(false);
    }
  });
})();
