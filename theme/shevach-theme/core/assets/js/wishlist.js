/**
 * Shevach Core: wishlist toggle buttons.
 *
 * The list is a cookie of product IDs (newest first). Pages are cached, so the
 * pressed state is applied here, not on the server.
 */
(function () {
  'use strict';

  var cfg = window.shevachWishlist || {};
  var name = cfg.cookie || 'shevach_wishlist';
  var max = cfg.max || 100;
  var live;

  function read() {
    var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    if (!match) {
      return [];
    }
    return decodeURIComponent(match[1]).split(',').map(Number).filter(function (id, i, all) {
      return id > 0 && all.indexOf(id) === i;
    });
  }

  function write(ids) {
    var secure = location.protocol === 'https:' ? '; Secure' : '';
    var value = ids.slice(0, max).join(',');
    var age = value ? 31536000 : 0;
    document.cookie = name + '=' + encodeURIComponent(value) + '; Max-Age=' + age + '; Path=' + (cfg.path || '/') + '; SameSite=Lax' + secure;
  }

  function announce(message) {
    if (!live) {
      live = document.createElement('p');
      live.className = 'screen-reader-text';
      live.setAttribute('role', 'status');
      document.body.appendChild(live);
    }
    live.textContent = '';
    // A fresh text node makes repeated messages announce again.
    setTimeout(function () {
      live.textContent = message;
    }, 50);
  }

  function sync() {
    var ids = read();
    document.querySelectorAll('[data-wishlist]').forEach(function (button) {
      button.setAttribute('aria-pressed', ids.indexOf(Number(button.dataset.wishlist)) > -1 ? 'true' : 'false');
    });
  }

  function productName(button) {
    var card = button.closest('.product-card');
    var title = card && card.querySelector('.product-card__title');
    if (title) {
      return title.textContent.trim();
    }
    var heading = document.querySelector('.product_title, h1');
    return heading ? heading.textContent.trim() : '';
  }

  function toggle(button) {
    var id = Number(button.dataset.wishlist);
    var ids = read();
    var on = ids.indexOf(id) === -1;
    ids = ids.filter(function (item) {
      return item !== id;
    });
    if (on) {
      ids.unshift(id);
    }
    write(ids);
    sync();
    announce(((on ? cfg.added : cfg.gone) || '').replace('%s', productName(button)));

    // On the wishlist page an unsaved product leaves the list.
    var page = button.closest('[data-wishlist-page]');
    var item = page && !on && button.closest('li');
    if (item) {
      var next = item.nextElementSibling || item.previousElementSibling;
      item.remove();
      var target = next && next.querySelector('[data-wishlist]');
      if (target) {
        target.focus();
      } else {
        var empty = document.querySelector('[data-wishlist-empty]');
        if (empty) {
          page.hidden = true;
          empty.hidden = false;
          var link = empty.querySelector('a');
          if (link) {
            link.focus();
          }
        }
      }
    }
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-wishlist]');
    if (button) {
      event.preventDefault();
      toggle(button);
    }
  });

  // Back/forward cache and other tabs: re-read the cookie when the page is shown again.
  window.addEventListener('pageshow', sync);
  // Products added to the page later (the shop's infinite scroll).
  document.addEventListener('shevach:products-added', sync);
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) {
      sync();
    }
  });
  sync();
})();
