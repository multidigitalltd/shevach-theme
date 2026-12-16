/* Appearance > Homepage: media picker for image fields. */
(function () {
  'use strict';
  document.addEventListener('click', function (event) {
    var pick = event.target.closest('[data-shv-pick]');
    var clear = event.target.closest('[data-shv-clear]');
    var box = (pick || clear) && (pick || clear).closest('[data-shv-media]');
    if (!box) {
      return;
    }
    var input = box.querySelector('input');
    var preview = box.querySelector('img');
    if (clear) {
      input.value = '';
      preview.hidden = true;
      return;
    }
    var frame = window.wp.media({ library: { type: 'image' }, multiple: false });
    frame.on('select', function () {
      var file = frame.state().get('selection').first().toJSON();
      input.value = file.id;
      preview.src = (file.sizes && file.sizes.thumbnail ? file.sizes.thumbnail.url : file.url);
      preview.hidden = false;
    });
    frame.open();
  });
})();
