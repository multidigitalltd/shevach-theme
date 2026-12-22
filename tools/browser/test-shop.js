const { chromium } = require('playwright');
const axe = require('axe-core');
/**
 * Shop pages in a real browser (EN/HE, desktop/mobile): axe, one H1, no overflow, no JS
 * errors, sorting, variation form, quantity, sticky bar, add to cart (side cart), live search.
 * Needs the Hebrew site open (tools/test-browser.sh does that). Usage: node tools/browser/test-shop.js [base]
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/$/, '');
const AXE = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
(async () => {
  const b = await chromium.launch();
  const out = [];
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  async function audit(p, label) {
    await p.addScriptTag({ content: axe.source });
    const res = await p.evaluate(async (tags) => (await axe.run(document, { runOnly: tags })).violations.map(v => `${v.id} (${v.impact}) x${v.nodes.length}: ${v.nodes.slice(0, 3).map(n => n.target.join(' ')).join(' | ')}`), AXE);
    ok(`${label}: axe 0 violations ${res.length ? '\n   ' + res.join('\n   ') : ''}`, res.length === 0);
    const h1 = await p.locator('h1').count();
    ok(`${label}: one h1 (${h1})`, h1 === 1);
    ok(`${label}: no horizontal overflow`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
  }
  async function page(width, errs) {
    const ctx = await b.newContext({ viewport: { width, height: 900 } });
    const p = await ctx.newPage();
    p.on('pageerror', e => errs.push(e.message));
    p.on('console', m => { if (m.type() === 'error' && !/ytimg|youtube|wordpress\.org/.test(m.text())) errs.push(m.text()); });
    return p;
  }
  // Hebrew URLs from the hreflang links.
  const probe = await b.newPage();
  const urls = { en: { cat: base + '/product-category/fruit/', big: base + '/product-category/baking-pantry-basics/', variable: base + '/product/japanese-sweet-potato/', veg: base + '/product-category/vegetables/fresh-vegetables/', simple: base + '/product/sliced-pineapple/' }, he: {} };
  for (const k of Object.keys(urls.en)) {
    await probe.goto(urls.en[k]);
    urls.he[k] = await probe.evaluate(() => document.querySelector('link[hreflang="he"]')?.href || '');
  }
  await probe.close();

  for (const lang of ['en', 'he']) {
    if (!urls[lang].cat) { ok(`${lang}: hreflang URLs found`, false); continue; }
    for (const width of [1440, 393]) {
      const label = `${lang.toUpperCase()} ${width}`;
      const errs = [];
      const p = await page(width, errs);

      // ---- Category ----
      await p.goto(urls[lang].cat, { waitUntil: 'load' });
      await audit(p, `${label} category`);
      ok(`${label} category: 4/3/2 col grid has products`, (await p.locator('.products-grid > li').count()) > 4);
      ok(`${label} category: breadcrumb current`, (await p.locator('.breadcrumb [aria-current="page"]').count()) === 1);
      await Promise.all([p.waitForURL(/orderby=price/, { timeout: 8000 }).catch(() => {}), p.selectOption('.woocommerce-ordering select', 'price')]);
      await p.waitForLoadState('load');
      ok(`${label} category: sort submits on change`, /orderby=price/.test(p.url()));
      const prices = await p.$$eval('.products-grid .product-card__price', els => els.slice(0, 6).map(e => parseFloat((e.textContent.match(/[\d.]+/) || ['0'])[0])));
      ok(`${label} category: sorted by price (${prices.join(',')})`, prices.every((v, i) => i === 0 || v >= prices[i - 1]));

      // ---- Add to cart on every card, infinite scroll (1.9.7) ----
      // A product from page 2 already in the wishlist: its heart must show as pressed once loaded.
      const page2 = await (await p.request.get(urls[lang].big.replace(/\/?$/, '/') + 'page/2/')).text();
      const saved = (page2.match(/data-wishlist="(\d+)"/) || [])[1] || '';
      await p.context().addCookies([{ name: 'shevach_wishlist', value: saved, url: base }]);
      await p.goto(urls[lang].big, { waitUntil: 'load' });
      const cards = await p.locator('.products-grid > li').count();
      ok(`${label} big category: a button on every card (${cards})`, cards > 0 && (await p.locator('.products-grid .product-card__btn').count()) === cards);
      ok(`${label} big category: page links hidden, load more button shown`, (await p.locator('.woocommerce-pagination').isHidden()) && (await p.locator('.shop-more__btn').isVisible()));
      await p.locator('.shop-more__btn').scrollIntoViewIfNeeded();
      await p.waitForFunction((n) => document.querySelectorAll('.products-grid > li').length > n, cards, { timeout: 15000 }).catch(() => {});
      const more = await p.locator('.products-grid > li').count();
      ok(`${label} big category: scrolling loads the next page (${cards} -> ${more})`, more === cards * 2);
      ok(`${label} big category: wishlist hearts updated on loaded products (${saved})`, !!saved && (await p.locator(`[data-wishlist="${saved}"]`).first().getAttribute('aria-pressed')) === 'true');
      await p.context().clearCookies({ name: 'shevach_wishlist' });
      ok(`${label} big category: loaded products announced`, /\d/.test(await p.locator('.shop-more [role=status]').textContent()));
      const names = await p.$$eval('.product-card__title a', a => a.map(x => x.textContent.trim()));
      ok(`${label} big category: no product twice`, new Set(names).size === names.length);
      await p.locator('.shop-more__btn').focus();
      await p.keyboard.press('Enter');
      await p.waitForFunction((n) => document.querySelectorAll('.products-grid > li').length > n, more, { timeout: 15000 }).catch(() => {});
      ok(`${label} big category: the button loads by keyboard and moves focus to the new products`, await p.evaluate(() => !!document.activeElement.closest('.product-card__title')));
      await audit(p, `${label} big category after loading`);

      // ---- Products with options: "Add to cart" on the card opens the options (1.9.11) ----
      await p.goto(urls[lang].veg, { waitUntil: 'load' });
      ok(`${label} options card: no "Select options" link left on in-stock cards`, (await p.locator('.products-grid .product-card__btn--more').count()) === (await p.locator('.products-grid .product-card.is-out-of-stock').count()));
      let chooser = p.locator('.product-card:has(a[href*="japanese-sweet-potato"]) .product-card__btn[data-choose]').first();
      if (!(await chooser.count())) chooser = p.locator('.product-card__btn[data-choose]').first();
      const cardName = (await chooser.locator('xpath=ancestor::article').locator('.product-card__title').textContent()).trim();
      await chooser.click();
      await p.waitForSelector('.quick-add[open]', { timeout: 10000 }).catch(() => {});
      ok(`${label} options card: the options dialog opens`, (await p.locator('.quick-add[open]').count()) === 1);
      ok(`${label} options card: dialog titled with the product (${cardName})`, (await p.locator('.quick-add__title').textContent()).trim() === cardName);
      ok(`${label} options card: focus inside the dialog`, await p.evaluate(() => !!document.activeElement.closest('.quick-add')));
      ok(`${label} options card: option buttons shown`, (await p.locator('.quick-add .variation-buttons__option').count()) > 0);
      if (process.env.SHEVACH_SOLD_OUT && /sweet potato|בטטה/i.test(cardName)) {
        ok(`${label} options card: the sold out option is marked`, (await p.locator('.quick-add .variation-buttons__option.is-soldout').count()) >= 1);
      }
      if (await p.locator('.quick-add [aria-pressed="true"]').count()) {
        ok(`${label} options card: the default option shows its price`, /\d/.test(await p.locator('.quick-add__price').textContent()));
      }
      await audit(p, `${label} options dialog`);
      await p.keyboard.press('Escape');
      ok(`${label} options card: Escape closes and focus returns to the card button`, (await p.locator('.quick-add[open]').count()) === 0 && await p.evaluate(() => document.activeElement.hasAttribute('data-choose')));
      await chooser.click();
      await p.waitForSelector('.quick-add[open]', { timeout: 10000 }).catch(() => {});
      // Nothing chosen yet: Add says what is missing.
      for (const pressed of await p.locator('.quick-add [aria-pressed="true"]').all()) await pressed.click();
      await p.locator('.quick-add__add').click();
      ok(`${label} options card: adding without a choice says what to choose`, (await p.locator('.quick-add__message').textContent()).trim().length > 0 && (await p.locator('.quick-add[open]').count()) === 1);
      await p.locator('.quick-add .variation-buttons__option:not(.is-soldout)').first().click();
      ok(`${label} options card: choosing shows the price`, /\d/.test(await p.locator('.quick-add__price').textContent()));
      await p.locator('.quick-add__step, .quick-add [data-quick-step="1"]').first().click();
      await p.locator('.quick-add__add').click();
      await p.waitForSelector('#side-cart[open] .side-cart__item', { timeout: 10000 }).catch(() => {});
      const line = p.locator('#side-cart .side-cart__item').filter({ hasText: cardName }).first();
      ok(`${label} options card: added to the cart with its option and quantity 2`, (await line.count()) === 1 && (await line.locator('.side-cart__meta').count()) === 1 && (await line.locator('.side-cart__input').inputValue()) === '2');
      ok(`${label} options card: options dialog closed`, (await p.locator('.quick-add[open]').count()) === 0);
      if (await line.count()) {
        await line.locator('[data-remove]').click();
        await p.waitForFunction((n) => ![...document.querySelectorAll('#side-cart .side-cart__name')].some(a => a.textContent.trim() === n), cardName, { timeout: 10000 }).catch(() => {});
      }
      await p.keyboard.press('Escape');

      // ---- Variable product ----
      await p.goto(urls[lang].variable, { waitUntil: 'load' });
      await audit(p, `${label} variable`);
      const choice = '.variation-buttons__option:not(:disabled):not(.is-soldout)';
      ok(`${label} variable: options as buttons, the select out of sight`, (await p.locator('.variation-buttons__option').count()) > 0 && (await p.locator('select[data-has-buttons]').count()) > 0 && (await p.evaluate(() => { const r = document.querySelector('select[data-has-buttons]').getBoundingClientRect(); return r.width <= 1 && r.height <= 1; })) && (await p.locator('.variation-buttons[role="group"][aria-label]').count()) > 0);
      if (process.env.SHEVACH_SOLD_OUT && process.env.SHEVACH_SOLD_OUT !== '0') {
        const sold = await p.evaluate(() => {
          const b = document.querySelector('.variation-buttons__option.is-soldout');
          if (!b) return null;
          const name = b.querySelector('.variation-buttons__name');
          const note = b.querySelector('.variation-buttons__note');
          return { note: note ? note.textContent.trim() : '', strike: getComputedStyle(name).textDecorationLine, border: getComputedStyle(b).borderStyle, visible: !!(note && note.offsetHeight) };
        });
        ok(`${label} variable: sold-out option marked in words, struck and dashed (${sold && sold.note})`, !!sold && sold.visible && sold.note.length > 0 && sold.strike.includes('line-through') && sold.border === 'dashed');
      }
      ok(`${label} variable: with JavaScript the select leaves the keyboard and the a11y tree`, await p.evaluate(() => { const s = document.querySelector('select[data-has-buttons]'); return s.tabIndex === -1 && s.getAttribute('aria-hidden') === 'true'; }));
      // The sticky bar with nothing chosen: focus on the first option button, not the hidden select.
      await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight / 2));
      await p.waitForTimeout(400);
      if (await p.evaluate(() => document.querySelector('[data-sticky-atc]').classList.contains('is-visible'))) {
        await p.click('[data-sticky-button]');
        await p.waitForTimeout(500);
        ok(`${label} variable: sticky bar without a choice focuses an option button`, await p.evaluate(() => document.activeElement.matches('.variation-buttons__option')));
      }
      await p.evaluate(() => window.scrollTo(0, 0));
      await p.waitForTimeout(300);
      await p.click('.single_add_to_cart_button', { force: true });
      ok(`${label} variable: submit blocked without choice + message`, (await p.evaluate(() => document.querySelector('.reset_variations_alert').textContent.length > 0)) && p.url().indexOf('add-to-cart') === -1);
      ok(`${label} variable: focus moved to the first option button`, await p.evaluate(() => document.activeElement.matches('.variation-buttons__option')));
      await p.keyboard.press('Enter');
      ok(`${label} variable: Enter on a button chooses it`, (await p.inputValue('input.variation_id')) !== '' && (await p.evaluate(() => document.activeElement.getAttribute('aria-pressed'))) === 'true');
      await p.keyboard.press('Enter');
      ok(`${label} variable: pressed again, the choice is cleared`, (await p.inputValue('input.variation_id')) === '' && (await p.locator('.variation-buttons__option[aria-pressed="true"]').count()) === 0);
      const value = await p.locator(choice).first().getAttribute('data-value');
      await p.click(`${choice}[data-value="${value}"]`);
      ok(`${label} variable: the select follows the button`, (await p.inputValue('select[data-has-buttons]')) === value);
      ok(`${label} variable: variation_id set`, (await p.inputValue('input.variation_id')) !== '');
      ok(`${label} variable: variation price shown`, await p.evaluate(() => !!document.querySelector('.single_variation .woocommerce-variation-price .amount')));
      ok(`${label} variable: button enabled`, await p.evaluate(() => !document.querySelector('.single_add_to_cart_button').classList.contains('disabled')));
      ok(`${label} variable: clear button visible`, await p.isVisible('.reset_variations'));
      await audit(p, `${label} variable (chosen)`);
      await p.click('.reset_variations');
      ok(`${label} variable: clear resets`, (await p.inputValue('input.variation_id')) === '' && !(await p.isVisible('.reset_variations')) && (await p.locator('.variation-buttons__option[aria-pressed="true"]').count()) === 0);
      await p.click(`${choice}[data-value="${value}"]`);
      await p.click('.qty-btn[data-qty="1"]');
      ok(`${label} variable: qty + works`, (await p.inputValue('.quantity .qty')) === '2');
      await p.click('.qty-btn[data-qty="-1"]');
      ok(`${label} variable: qty - works`, (await p.inputValue('.quantity .qty')) === '1');
      await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight / 2));
      await p.waitForTimeout(400);
      ok(`${label} variable: sticky bar appears`, await p.evaluate(() => document.querySelector('[data-sticky-atc]').classList.contains('is-visible')));
      await p.evaluate(() => window.scrollTo(0, 0));
      await p.waitForTimeout(400);
      ok(`${label} variable: sticky bar hides at top`, await p.evaluate(() => !document.querySelector('[data-sticky-atc]').classList.contains('is-visible') && getComputedStyle(document.querySelector('[data-sticky-atc]')).visibility === 'hidden'));
      // Phase 4: added in place (Store API), the side cart opens instead of a reload.
      await p.click('.single_add_to_cart_button');
      ok(`${label} variable: added, side cart opens`, await p.waitForSelector('#side-cart.is-open', { timeout: 8000 }).then(() => true, () => false));
      await p.keyboard.press('Escape');
      await p.waitForTimeout(300);
      ok(`${label} variable: cart count badge`, await p.evaluate(() => { const b = document.querySelector('[data-cart-count]'); return b && !b.hidden && +b.textContent > 0; }));

      if (label.startsWith('EN 1440')) {
        const nojs = await (await b.newContext({ javaScriptEnabled: false, viewport: { width: 1440, height: 900 } })).newPage();
        await nojs.goto(urls[lang].variable, { waitUntil: 'load' });
        const state = await nojs.evaluate(() => { const s = document.querySelector('select[data-has-buttons]'); const g = document.querySelector('.variation-buttons'); return s && { w: s.getBoundingClientRect().width, tab: s.tabIndex, hidden: s.getAttribute('aria-hidden'), buttons: g ? getComputedStyle(g).display : 'none' }; });
        ok(`${label} variable without JavaScript: the select shows and is reachable, the buttons hide (${JSON.stringify(state)})`, !!state && state.w > 50 && state.tab === 0 && state.hidden === null && state.buttons === 'none');
        await nojs.context().close();
      }

      // ---- Simple product via sticky bar ----
      await p.goto(urls[lang].simple, { waitUntil: 'load' });
      await audit(p, `${label} simple`);
      await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight / 2));
      await p.waitForTimeout(400);
      await p.click('[data-sticky-button]');
      ok(`${label} simple: sticky bar adds to cart`, await p.waitForSelector('#side-cart.is-open', { timeout: 8000 }).then(() => true, () => false));
      await p.keyboard.press('Escape');
      await p.waitForTimeout(300);

      // ---- Live search ----
      const input = width > 1024 ? '.mainbar__search input[type="search"]' : 'header input[type="search"] >> visible=true';
      await p.locator(input).first().click();
      await p.keyboard.type(lang === 'he' ? 'לחמניות' : 'apple', { delay: 30 });
      await p.waitForSelector('.search-suggest:not([hidden])', { timeout: 4000 }).catch(() => {});
      const count = await p.locator('.search-suggest:not([hidden]) [role="option"]').count();
      ok(`${label} search: suggestions shown (${count})`, count > 1);
      if (count < 2) { await p.context().close(); continue; }
      ok(`${label} search: aria-expanded`, (await p.locator(input).first().getAttribute('aria-expanded')) === 'true');
      await audit(p, `${label} search open`);
      await p.keyboard.press('ArrowDown');
      ok(`${label} search: activedescendant`, !!(await p.locator(input).first().getAttribute('aria-activedescendant')));
      const target = await p.evaluate(() => document.querySelector('.search-suggest [aria-selected="true"]')?.getAttribute('data-url'));
      await Promise.all([p.waitForNavigation(), p.keyboard.press('Enter')]);
      ok(`${label} search: Enter opens product`, decodeURI(p.url()) === decodeURI(target));
      ok(`${label}: no JS errors ${errs.join(';')}`, errs.length === 0);
      await p.context().close();
    }
  }
  await b.close();
  console.log(out.join('\n'));
  const passed = out.filter(l => l.startsWith('PASS')).length;
  console.log(`\n${passed}/${out.length} passed`);
  process.exitCode = passed === out.length ? 0 : 1;
})();
