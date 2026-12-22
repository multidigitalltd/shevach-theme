/**
 * Shop archives: sorting submits on change (a submit button covers no-JS).
 */
(function () {
  'use strict';
  document.querySelectorAll('[data-orderby]').forEach(function (form) {
    var select = form.querySelector('select');
    if (select) {
      select.addEventListener('change', function () {
        form.submit();
      });
    }
  });
})();

/**
 * Infinite scroll: the next page's products load as the visitor nears the end of the list.
 * A "Load more products" button does the same by keyboard; without JavaScript (or if a page
 * fails to load) the page links work as before.
 */
(function () {
  'use strict';
  var nav = document.querySelector('.woocommerce-pagination');
  var list = document.querySelector('.shop-main ul.products');
  var next = nav && nav.querySelector('a.next');
  if (!next || !list || !window.fetch || !window.DOMParser) {
    return;
  }
  var text = window.shevachShop || {};
  var url = next.href;
  var busy = false;
  var wantFocus = false;
  var wrap = document.createElement('div');
  var button = document.createElement('button');
  var status = document.createElement('p');
  wrap.className = 'shop-more';
  button.type = 'button';
  button.className = 'shop-more__btn';
  button.textContent = text.more || 'Load more products';
  status.className = 'screen-reader-text';
  status.setAttribute('role', 'status');
  wrap.appendChild(button);
  wrap.appendChild(status);
  nav.parentNode.insertBefore(wrap, nav);
  nav.hidden = true;

  var observer = 'IntersectionObserver' in window ? new IntersectionObserver(function (entries) {
    if (entries[0].isIntersecting) {
      load(false);
    }
  }, { rootMargin: '3000px 0px 800px 0px' }) : null;

  // focus: the button was pressed, so focus moves to the first new product (even when the
  // scroll had already started loading that page).
  function load(focus) {
    wantFocus = wantFocus || focus;
    if (busy || !url) {
      return;
    }
    busy = true;
    button.disabled = true;
    button.textContent = text.loading || 'Loading products…';
    var from = url;
    fetch(from, { credentials: 'same-origin' }).then(function (response) {
      if (!response.ok) {
        throw new Error(String(response.status));
      }
      return response.text();
    }).then(function (html) {
      var page = new DOMParser().parseFromString(html, 'text/html');
      var items = page.querySelectorAll('.shop-main ul.products > li');
      var first = null;
      items.forEach(function (item) {
        var node = document.importNode(item, true);
        list.appendChild(node);
        first = first || node;
      });
      // Other scripts (the wishlist hearts) update the new cards.
      document.dispatchEvent(new CustomEvent('shevach:products-added', { detail: { list: list } }));
      var more = page.querySelector('.woocommerce-pagination a.next');
      url = more ? more.href : '';
      status.textContent = (text.loaded || '%d more products loaded').replace('%d', items.length);
      busy = false;
      button.disabled = false;
      button.textContent = text.more || 'Load more products';
      if (!url) {
        button.hidden = true;
        if (observer) {
          observer.disconnect();
        }
      }
      var link = wantFocus && first && first.querySelector('.product-card__title a');
      wantFocus = false;
      if (link) {
        link.focus();
      }
    }).catch(function () {
      window.location.href = from;
    });
  }

  button.addEventListener('click', function () {
    load(true);
  });
  if (observer) {
    observer.observe(wrap);
  }
})();
