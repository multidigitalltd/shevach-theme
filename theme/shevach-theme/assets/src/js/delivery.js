/**
 * Delivery page: filter the area list as the visitor types, and say how many areas match.
 * Without JavaScript the full list is shown and the search box stays hidden.
 */
(() => {
  const box = document.querySelector('[data-delivery-check]');
  const list = document.getElementById('delivery-area-list');
  if (!box || !list) return;
  const input = box.querySelector('input');
  const result = box.querySelector('.delivery-check__result');
  const items = Array.from(list.children);

  // Case, Hebrew vowel marks, geresh/apostrophes, hyphens and extra spaces do not matter.
  // Apostrophes go (Sha'arei = Shaarei); hyphens become spaces (בית-וגן = בית וגן).
  const normalize = (text) =>
    text
      .toLowerCase()
      .normalize('NFD')
      .replace(/[-\u2010-\u2015\u05BE]/g, ' ')
      .replace(/[\u0591-\u05C7\u0300-\u036f]/g, '')
      .replace(/['"`\u05F3\u05F4\u2019\u2018]/g, '')
      .replace(/\s+/g, ' ')
      .trim();
  const keys = items.map((li) => normalize(li.textContent));

  let timer;
  const update = () => {
    const query = normalize(input.value);
    let shown = 0;
    let last = null;
    items.forEach((li, i) => {
      const match = !query || keys[i].includes(query);
      li.hidden = !match;
      if (match) {
        shown += 1;
        last = li;
      }
    });
    clearTimeout(timer);
    // Wait for a pause in typing, so screen readers announce one message, not one per key.
    timer = setTimeout(() => {
      if (!query) result.textContent = '';
      else if (!shown) result.textContent = box.dataset.msgNone;
      else if (shown === 1) result.textContent = box.dataset.msgOne.replace('%s', last.textContent.trim());
      else result.textContent = box.dataset.msgMany.replace('%d', String(shown));
    }, 400);
  };

  input.addEventListener('input', update);
  box.hidden = false;
})();
