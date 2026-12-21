/**
 * Product page without jQuery: quantity buttons, gallery thumbnails, variation form
 * (replaces WooCommerce's add-to-cart-variation script), sticky add-to-cart bar,
 * related products carousel.
 */
import { initCarousels, scrollBehavior } from './_carousel.js';
import { initQuantityButtons } from './_quantity.js';

(function () {
  'use strict';
  var text = window.shevachProduct || {};

  initCarousels();

  initQuantityButtons();

  /* ---- Gallery ---- */
  var gallery = document.querySelector('[data-gallery]');
  var main = gallery && gallery.querySelector('[data-gallery-main]');
  var original = main && { src: main.src, srcset: main.getAttribute('srcset') || '', sizes: main.getAttribute('sizes') || '', alt: main.alt };
  var thumbs = gallery ? Array.prototype.slice.call(gallery.querySelectorAll('[data-gallery-thumb]')) : [];

  var originalId = main ? main.getAttribute('data-image-id') : '';
  var pending = 0;

  // Swap the main image once the new one has loaded (no blank flash while it downloads).
  function showImage(src, srcset, sizes, alt) {
    if (!main || !src) {
      return;
    }
    // Every selection cancels older pending swaps, also a click back on the image already shown.
    var ticket = ++pending;
    if ((main.currentSrc || main.src) === src) {
      return;
    }
    var next = new Image();
    if (srcset) {
      next.srcset = srcset;
      next.sizes = sizes || '';
    }
    next.src = src;
    (next.decode ? next.decode() : Promise.resolve()).catch(function () {}).then(function () {
      if (ticket === pending) {
        apply(src, srcset, sizes, alt);
      }
    });
  }
  function apply(src, srcset, sizes, alt) {
    if (srcset) {
      main.setAttribute('srcset', srcset);
    } else {
      main.removeAttribute('srcset');
    }
    if (sizes) {
      main.setAttribute('sizes', sizes);
    }
    main.src = src;
    if (typeof alt === 'string' && alt) {
      main.alt = alt;
    }
  }
  // Back to the product's own image at once (already loaded), cancelling any pending swap.
  function restoreImage() {
    if (!main || !original) {
      return;
    }
    pending++;
    if (main.getAttribute('src') !== original.src) {
      apply(original.src, original.srcset, original.sizes, original.alt);
      pressThumb(0);
    }
  }
  function pressThumb(index) {
    thumbs.forEach(function (thumb, i) {
      thumb.setAttribute('aria-pressed', i === index ? 'true' : 'false');
    });
  }
  thumbs.forEach(function (thumb, i) {
    thumb.addEventListener('click', function () {
      showImage(thumb.getAttribute('data-src'), thumb.getAttribute('data-srcset'), original.sizes);
      pressThumb(i);
    });
  });

  /* ---- Variations ---- */
  var form = document.querySelector('form.variations_form');
  var stickyPrice = document.querySelector('[data-sticky-price]');
  var stickyPriceDefault = stickyPrice ? stickyPrice.innerHTML : '';
  var stickyButton = document.querySelector('[data-sticky-button]');

  function setupVariations() {
    var data;
    try {
      data = JSON.parse(form.getAttribute('data-product_variations'));
    } catch (e) {
      return;
    }
    if (!Array.isArray(data)) {
      return; // Variations load over AJAX: WooCommerce's own script handles this product.
    }
    var selects = Array.prototype.slice.call(form.querySelectorAll('.variations select'));
    var output = form.querySelector('.single_variation');
    var idInput = form.querySelector('input.variation_id');
    var button = form.querySelector('.single_add_to_cart_button');
    var qty = form.querySelector('.qty');
    var reset = form.querySelector('.reset_variations');
    var alertBox = form.querySelector('.reset_variations_alert');
    var current = null;

    if (output) {
      output.setAttribute('aria-live', 'polite');
      output.removeAttribute('role');
    }

    function chosen() {
      var values = {};
      selects.forEach(function (select) {
        values[select.name] = select.value;
      });
      return values;
    }
    function matches(variation, values) {
      return Object.keys(values).every(function (name) {
        var want = values[name];
        var has = variation.attributes[name];
        return want === '' || has === '' || has === undefined || has === want;
      });
    }
    function setButton(enabled, reason) {
      button.classList.toggle('disabled', !enabled);
      button.classList.toggle('wc-variation-selection-needed', reason === 'select');
      button.classList.toggle('wc-variation-is-unavailable', reason === 'unavailable');
      button.setAttribute('aria-disabled', enabled ? 'false' : 'true');
    }
    function updateOptions(values) {
      selects.forEach(function (select) {
        Array.prototype.forEach.call(select.options, function (option) {
          if (!option.value) {
            return;
          }
          var test = Object.assign({}, values);
          test[select.name] = option.value;
          option.disabled = !data.some(function (v) {
            return v.variation_is_active && matches(v, test);
          });
        });
      });
    }
    function render(variation) {
      var html = '';
      if (variation.variation_description) {
        html += '<div class="woocommerce-variation-description">' + variation.variation_description + '</div>';
      }
      if (variation.price_html) {
        html += '<div class="woocommerce-variation-price">' + variation.price_html + '</div>';
      }
      if (variation.availability_html) {
        html += '<div class="woocommerce-variation-availability">' + variation.availability_html + '</div>';
      }
      output.innerHTML = html;
    }
    function update() {
      var values = chosen();
      var complete = selects.every(function (select) { return select.value !== ''; });
      var any = selects.some(function (select) { return select.value !== ''; });
      updateOptions(values);
      if (reset) {
        reset.hidden = !any;
      }
      current = null;
      if (complete) {
        current = data.filter(function (v) { return matches(v, values); })[0] || null;
      }
      if (current) {
        idInput.value = current.variation_id;
        render(current);
        var ok = current.is_purchasable && current.is_in_stock && current.variation_is_visible;
        setButton(ok, ok ? '' : 'unavailable');
        if (qty) {
          qty.min = current.min_qty !== '' && current.min_qty !== undefined ? current.min_qty : 1;
          qty.max = current.max_qty !== '' && current.max_qty !== undefined && current.max_qty !== null ? current.max_qty : '';
          // Keep the entered quantity within the new variation's limits.
          var amount = parseFloat(qty.value) || parseFloat(qty.min) || 1;
          if (qty.max !== '' && amount > parseFloat(qty.max)) {
            amount = parseFloat(qty.max);
          }
          qty.value = Math.max(parseFloat(qty.min) || 1, amount);
        }
        if (current.image && current.image.src && String(current.image_id) !== originalId) {
          showImage(current.image.src, current.image.srcset, current.image.sizes || original.sizes);
          pressThumb(-1);
        } else {
          restoreImage(); // The variation uses the product's own image.
        }
        if (stickyPrice && current.price_html) {
          stickyPrice.innerHTML = current.price_html;
        }
      } else {
        idInput.value = '';
        output.innerHTML = complete && text.noMatch ? '<p class="wc-no-matching-variations woocommerce-info">' + text.noMatch + '</p>' : '';
        setButton(false, complete ? 'unavailable' : 'select');
        restoreImage();
        if (stickyPrice) {
          stickyPrice.innerHTML = stickyPriceDefault;
        }
      }
      if (stickyButton && stickyButton.hasAttribute('data-label-add')) {
        stickyButton.textContent = stickyButton.getAttribute(current ? 'data-label-add' : 'data-label-choose');
      }
      syncButtons(values);
    }

    /* Options as buttons (inc/shop.php): each one sets the hidden select; pressed again, it clears it. */
    var groups = selects.map(function (select) {
      var group = form.querySelector('.variation-buttons[data-for="' + select.id + '"]');
      if (!group) {
        return null;
      }
      // The buttons work now: the select leaves the keyboard and the accessibility tree
      // (without JavaScript it keeps both, and shows; see the <noscript> style in inc/shop.php).
      select.tabIndex = -1;
      select.setAttribute('aria-hidden', 'true');
      return { select: select, buttons: Array.prototype.slice.call(group.querySelectorAll('[data-value]')) };
    }).filter(Boolean);
    function syncButtons(values) {
      groups.forEach(function (group) {
        group.buttons.forEach(function (option) {
          var value = option.getAttribute('data-value');
          var match = Array.prototype.filter.call(group.select.options, function (o) { return o.value === value; })[0];
          var test = Object.assign({}, values);
          test[group.select.name] = value;
          var inStock = data.some(function (v) {
            return v.variation_is_active && v.is_in_stock && matches(v, test);
          });
          option.setAttribute('aria-pressed', group.select.value === value ? 'true' : 'false');
          option.disabled = !match || match.disabled;
          option.classList.toggle('is-soldout', !option.disabled && !inStock);
          // Sold out: said in words on the button itself, not only by its colour.
          var note = option.querySelector('.variation-buttons__note');
          if (!option.disabled && !inStock && text.soldOut) {
            if (!note) {
              note = document.createElement('span');
              note.className = 'variation-buttons__note';
              option.appendChild(note);
            }
            note.textContent = text.soldOut;
          } else if (note) {
            note.remove();
          }
        });
      });
    }
    groups.forEach(function (group) {
      group.buttons.forEach(function (option) {
        option.addEventListener('click', function () {
          var value = option.getAttribute('data-value');
          group.select.value = group.select.value === value ? '' : value;
          group.select.dispatchEvent(new Event('change', { bubbles: true }));
        });
      });
    });

    selects.forEach(function (select) {
      select.addEventListener('change', update);
    });
    function focusChoice(select) {
      if (!select) {
        return;
      }
      var group = groups.filter(function (g) { return g.select === select; })[0];
      var target = group && group.buttons.filter(function (b) { return !b.disabled; })[0];
      (target || select).focus();
    }
    if (reset) {
      reset.addEventListener('click', function () {
        selects.forEach(function (select) { select.value = ''; });
        update();
        if (alertBox && text.cleared) {
          alertBox.textContent = text.cleared;
          window.setTimeout(function () { alertBox.textContent = ''; }, 1000);
        }
        focusChoice(selects[0]);
      });
    }
    form.addEventListener('submit', function (event) {
      if (button.classList.contains('disabled')) {
        event.preventDefault();
        var message = button.classList.contains('wc-variation-is-unavailable') ? text.unavailable : text.selectOptions;
        if (alertBox && message) {
          alertBox.textContent = message;
        }
        var empty = selects.filter(function (select) { return !select.value; })[0];
        focusChoice(empty || selects[0]);
      }
    });
    update();
  }
  if (form) {
    setupVariations();
  }

  /* ---- Add to cart without a page reload (side cart) ---- */
  // Only plain simple/variable forms: a form with extra fields (add-ons, a plugin's
  // inputs) is submitted normally so nothing it sends is lost.
  var KNOWN = /^(quantity|add-to-cart|product_id|variation_id|attribute_.+)$/;
  var ajaxForm = document.querySelector('.summary form.cart');
  if (ajaxForm && window.shevachCart && window.shevachCart.dialog && window.FormData) {
    ajaxForm.addEventListener('submit', function (event) {
      if (event.defaultPrevented) {
        return; // Blocked above (no variation chosen yet).
      }
      var data = new FormData(ajaxForm);
      var submitter = ajaxForm.querySelector('.single_add_to_cart_button');
      var fields = [];
      data.forEach(function (value, key) { fields.push(key); });
      if (submitter && submitter.name) {
        data.append(submitter.name, submitter.value);
      }
      var id = parseInt(data.get('variation_id'), 10) || parseInt(data.get('add-to-cart') || (submitter && submitter.value), 10);
      if (!id || fields.some(function (key) { return !KNOWN.test(key); })) {
        return;
      }
      event.preventDefault();
      var variation = [];
      fields.forEach(function (key) {
        if (key.indexOf('attribute_') === 0) {
          variation.push({ attribute: key, value: data.get(key) });
        }
      });
      var title = document.querySelector('.product_title');
      window.shevachCart.load().then(function (cart) {
        cart.add({ id: id, quantity: parseFloat(data.get('quantity')) || 1, variation: variation }, submitter, title ? title.textContent.trim() : '');
      }, function () {
        // form.submit() leaves out the clicked button, which carries add-to-cart on simple products.
        if (submitter && submitter.name && !ajaxForm.querySelector('input[name="' + submitter.name + '"]')) {
          var hidden = document.createElement('input');
          hidden.type = 'hidden';
          hidden.name = submitter.name;
          hidden.value = submitter.value;
          ajaxForm.appendChild(hidden);
        }
        ajaxForm.submit();
      });
    });
  }

  /* ---- Sticky add-to-cart bar ---- */
  var bar = document.querySelector('[data-sticky-atc]');
  var cartForm = document.querySelector('.summary form.cart');
  if (bar && cartForm && 'IntersectionObserver' in window) {
    bar.hidden = false;
    new IntersectionObserver(function (entries) {
      var entry = entries[0];
      var show = !entry.isIntersecting && entry.boundingClientRect.top < 0;
      bar.classList.toggle('is-visible', show);
      document.body.classList.toggle('has-sticky-atc', show);
    }).observe(cartForm);

    stickyButton.addEventListener('click', function () {
      var mainButton = cartForm.querySelector('.single_add_to_cart_button');
      var idInput = cartForm.querySelector('input.variation_id');
      if (idInput && !idInput.value) {
        cartForm.scrollIntoView({ behavior: scrollBehavior(), block: 'center' });
        // The first option the shopper can choose: a button, or the select where there are none.
        var target = cartForm.querySelector('.variation-buttons__option:not(:disabled)') || cartForm.querySelector('.variations select');
        if (target) {
          target.focus({ preventScroll: true });
        }
        return;
      }
      if (mainButton) {
        mainButton.click();
      }
    });
  }
})();
