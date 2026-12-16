/**
 * Site-wide behaviour (vanilla JS, no jQuery). Loaded with defer.
 * - Off-canvas menu (<dialog>) with tabs and sub-category disclosures.
 * - Cart count badge (only when WooCommerce says the cart has items).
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

/* ---- Cart count ---- */
(function () {
  var badges = document.querySelectorAll('[data-cart-count]');
  if (!badges.length || document.cookie.indexOf('woocommerce_items_in_cart=1') === -1 || !window.fetch) {
    return;
  }
  var root = (document.querySelector('link[rel="https://api.w.org/"]') || {}).href || '/wp-json/';
  fetch(root.replace(/\/?$/, '/') + 'wc/store/v1/cart', { credentials: 'same-origin' })
    .then(function (r) { return r.ok ? r.json() : null; })
    .then(function (cart) {
      if (!cart || !cart.items_count) {
        return;
      }
      badges.forEach(function (badge) {
        badge.textContent = cart.items_count;
        badge.hidden = false;
        badge.setAttribute('aria-hidden', 'true');
        var link = badge.closest('a');
        var label = link && link.querySelector('.screen-reader-text');
        if (label) {
          label.textContent += ' (' + cart.items_count + ')';
        }
      });
    })
    .catch(function () {});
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
