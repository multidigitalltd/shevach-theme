/**
 * Scroll-snap carousels: prev/next buttons, progress bar and dots on top of native scrolling.
 * Used by the homepage rails and the product page's related products. No autoplay.
 */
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

/**
 * 'auto' when motion should stop (the system setting, or "Stop animations" in the accessibility
 * toolbar), else 'smooth'. Checked at each scroll, so a change in the toolbar applies at once.
 */
export function scrollBehavior() {
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.contains('a11y-motion') ? 'auto' : 'smooth';
}

export function initCarousels() {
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
      track.scrollBy({ left: dir * step(track) * (rtl ? -1 : 1), behavior: scrollBehavior() });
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
        track.scrollTo({ left: i * track.clientWidth * (rtl ? -1 : 1), behavior: scrollBehavior() });
      });
    });
    track.addEventListener('scroll', function () {
      window.requestAnimationFrame(update);
    }, { passive: true });
    window.addEventListener('resize', update);
    update();
  });
}
