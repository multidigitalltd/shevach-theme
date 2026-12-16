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
