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
