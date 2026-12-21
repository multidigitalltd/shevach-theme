/**
 * Contact form: submit through the REST API with a fresh nonce (pages are cached).
 * Without JS the form still posts to admin-post.php.
 */
(function () {
  'use strict';
  document.querySelectorAll('form.contact-form[data-endpoint]').forEach(function (form) {
    var status = form.querySelector('.contact-form__status');
    var button = form.querySelector('[type="submit"]');
    var endpoint = form.getAttribute('data-endpoint');

    form.addEventListener('submit', function (event) {
      if (!window.fetch || !window.FormData) {
        return;
      }
      event.preventDefault();
      if (!form.reportValidity()) {
        return;
      }
      button.disabled = true;
      status.textContent = form.getAttribute('data-msg-sending');

      fetch(endpoint + '/token', { credentials: 'omit', cache: 'no-store' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          var body = new FormData(form);
          body.set('token', data.token);
          return fetch(endpoint, { method: 'POST', body: body, credentials: 'omit' });
        })
        .then(function (r) { return r.json().catch(function () { return {}; }); })
        .then(function (data) {
          var code = data && data.status ? data.status : 'error';
          status.textContent = form.getAttribute('data-msg-' + code) || form.getAttribute('data-msg-error');
          if (code === 'sent') {
            form.reset();
          }
        })
        .catch(function () {
          status.textContent = form.getAttribute('data-msg-error');
        })
        .then(function () {
          button.disabled = false;
        });
    });
  });
})();
