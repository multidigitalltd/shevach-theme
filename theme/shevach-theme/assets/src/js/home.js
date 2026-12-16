/**
 * Homepage: carousels (scroll-snap + buttons/progress), hero dots, marquee pause,
 * YouTube facade. No autoplay anywhere.
 */
(function () {
  'use strict';
  var rtl = document.dir === 'rtl';

  function step(track) {
    var item = track.querySelector('[data-carousel-item]');
    var gap = parseFloat(getComputedStyle(track).columnGap) || 0;
    return item ? item.getBoundingClientRect().width + gap : track.clientWidth;
  }
  // scrollLeft is negative in RTL; normalise to 0..max.
  function position(track) {
    return Math.abs(track.scrollLeft);
  }

  document.querySelectorAll('[data-carousel]').forEach(function (root) {
    var track = root.querySelector('[data-carousel-track]');
    if (!track) {
      return;
    }
    var prev = root.querySelector('[data-carousel-prev]');
    var next = root.querySelector('[data-carousel-next]');
    var bar = root.querySelector('[data-carousel-progress]');
    var dots = Array.prototype.slice.call(root.querySelectorAll('[data-carousel-dot]'));

    function go(dir) {
      track.scrollBy({ left: dir * step(track) * (rtl ? -1 : 1), behavior: 'smooth' });
    }
    function update() {
      var max = track.scrollWidth - track.clientWidth;
      var pos = position(track);
      if (prev) {
        prev.disabled = pos <= 1;
      }
      if (next) {
        next.disabled = pos >= max - 1;
      }
      if (bar) {
        var size = track.clientWidth / track.scrollWidth;
        bar.parentNode.hidden = size >= 1;
        bar.style.setProperty('--progress-size', size * 100 + '%');
        bar.style.setProperty('--progress-offset', (rtl ? -1 : 1) * (max > 0 ? (pos / max) * ((1 - size) / size) * 100 : 0) + '%');
      }
      if (dots.length) {
        var index = Math.round(pos / track.clientWidth);
        dots.forEach(function (dot, i) {
          if (i === index) {
            dot.setAttribute('aria-current', 'true');
          } else {
            dot.removeAttribute('aria-current');
          }
        });
      }
    }

    if (prev) {
      prev.addEventListener('click', function () { go(-1); });
    }
    if (next) {
      next.addEventListener('click', function () { go(1); });
    }
    dots.forEach(function (dot, i) {
      dot.addEventListener('click', function () {
        track.scrollTo({ left: i * track.clientWidth * (rtl ? -1 : 1), behavior: 'smooth' });
      });
    });
    track.addEventListener('scroll', function () {
      window.requestAnimationFrame(update);
    }, { passive: true });
    window.addEventListener('resize', update);
    update();
  });

  /* Marquee pause button (WCAG 2.2.2). Hidden when motion is reduced (strip is static then). */
  document.querySelectorAll('[data-marquee]').forEach(function (strip) {
    var button = strip.querySelector('[data-marquee-toggle]');
    if (!button || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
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
