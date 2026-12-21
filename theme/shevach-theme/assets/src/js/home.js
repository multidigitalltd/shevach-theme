/**
 * Homepage: carousels (see _carousel.js), hero dots, marquee pause,
 * YouTube facade. No autoplay anywhere.
 */
import { initCarousels, scrollBehavior } from './_carousel.js';

(function () {
  'use strict';

  initCarousels();

  /* Marquee pause button (WCAG 2.2.2). Hidden when motion is reduced, by the system or the accessibility toolbar (the strip is static then). */
  document.querySelectorAll('[data-marquee]').forEach(function (strip) {
    var button = strip.querySelector('[data-marquee-toggle]');
    if (!button || scrollBehavior() === 'auto') {
      return;
    }
    var label = button.querySelector('.screen-reader-text');
    var texts = { pause: label.textContent, play: button.getAttribute('data-label-play') };
    button.hidden = false;
    button.addEventListener('click', function () {
      var paused = strip.classList.toggle('is-paused');
      button.setAttribute('aria-pressed', paused ? 'true' : 'false');
      label.textContent = paused ? texts.play : texts.pause;
    });
  });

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
