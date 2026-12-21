/**
 * Homepage: carousels (see _carousel.js), hero dots, marquee pause,
 * YouTube facade. No autoplay anywhere.
 */
import { initCarousels, scrollBehavior } from './_carousel.js';

(function () {
  'use strict';

  initCarousels();

  /*
   * Marquee pause button (WCAG 2.2.2). Hidden while motion is reduced, by the system or the
   * accessibility toolbar (the strip is static then), and shown again as soon as motion is back.
   */
  var strips = [];
  document.querySelectorAll('[data-marquee]').forEach(function (strip) {
    var button = strip.querySelector('[data-marquee-toggle]');
    if (!button) {
      return;
    }
    var label = button.querySelector('.screen-reader-text');
    var texts = { pause: label.textContent, play: button.getAttribute('data-label-play') };
    button.addEventListener('click', function () {
      var paused = strip.classList.toggle('is-paused');
      button.setAttribute('aria-pressed', paused ? 'true' : 'false');
      label.textContent = paused ? texts.play : texts.pause;
    });
    strips.push(button);
  });
  if (strips.length) {
    var syncMarquee = function () {
      var still = scrollBehavior() === 'auto';
      strips.forEach(function (button) {
        button.hidden = still;
      });
    };
    syncMarquee();
    new MutationObserver(syncMarquee).observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
    var media = window.matchMedia('(prefers-reduced-motion: reduce)');
    if (media.addEventListener) {
      media.addEventListener('change', syncMarquee);
    }
  }

  /* YouTube facade: the player (and its cookies/scripts) loads only on click. */
  document.addEventListener('click', function (event) {
    var facade = event.target.closest('[data-yt]');
    if (!facade) {
      return;
    }
    var iframe = document.createElement('iframe');
    iframe.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(facade.getAttribute('data-yt')) + '?autoplay=1&rel=0';
    iframe.title = facade.getAttribute('data-yt-title');
    iframe.allow = 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture';
    iframe.allowFullscreen = true;
    facade.replaceWith(iframe);
    iframe.focus();
  });
})();
