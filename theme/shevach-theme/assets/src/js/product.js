/**
 * Product page without jQuery: quantity buttons, gallery thumbnails, variation form
 * (replaces WooCommerce's add-to-cart-variation script), sticky add-to-cart bar,
 * related products carousel.
 */
import { initCarousels } from './_carousel.js';

(function () {
  'use strict';
  var text = window.shevachProduct || {};

  initCarousels();

  /* ---- Quantity -/+ ---- */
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
    var max = input.max === '' ? Infinity : parseFloat(input.max);
    var value = (parseFloat(input.value) || 0) + step * parseFloat(button.getAttribute('data-qty'));
    input.value = Math.min(max, Math.max(min, value));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });

  /* ---- Gallery ---- */
  var gallery = document.querySelector('[data-gallery]');
  var main = gallery && gallery.querySelector('[data-gallery-main]');
  var original = main && { src: main.src, srcset: main.getAttribute('srcset') || '', sizes: main.getAttribute('sizes') || '', alt: main.alt };
  var thumbs = gallery ? Array.prototype.slice.call(gallery.querySelectorAll('[data-gallery-thumb]')) : [];

  var originalId = main ? main.getAttribute('data-image-id') : '';
  var pending = 0;

  // Swap the main image once the new one has loaded (no blank flash while it downloads).
  function showImage(src, srcset, sizes, alt) {
    if (!main || !src || (main.currentSrc || main.src) === src) {
      return;
    }
    var ticket = ++pending;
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
    }

    selects.forEach(function (select) {
      select.addEventListener('change', update);
    });
    if (reset) {
      reset.addEventListener('click', function () {
        selects.forEach(function (select) { select.value = ''; });
        update();
        if (alertBox && text.cleared) {
          alertBox.textContent = text.cleared;
          window.setTimeout(function () { alertBox.textContent = ''; }, 1000);
        }
        if (selects[0]) {
          selects[0].focus();
        }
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
        (empty || selects[0]).focus();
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
        cartForm.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
        var select = cartForm.querySelector('.variations select');
        if (select) {
          select.focus({ preventScroll: true });
        }
        return;
      }
      if (mainButton) {
        mainButton.click();
      }
    });
  }
})();
