const { chromium } = require('playwright');
const axe = require('axe-core');
/**
 * Phase 4 store features in a real browser (EN/HE, desktop/mobile): side cart (add, quantity,
 * remove, focus, Esc), add to cart without reload on product pages, wishlist hearts, wishlist
 * page, product labels, WhatsApp button; axe on every state.
 * Needs the Hebrew site open (tools/test-browser.sh does that). Usage: node tools/browser/test-features.js [base]
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/$/, '');
const AXE = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
(async () => {
  const b = await chromium.launch();
  const out = [];
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  async function audit(p, label, include) {
    await p.addScriptTag({ content: axe.source });
    const res = await p.evaluate(async ([tags, sel]) => (await axe.run(sel ? document.querySelector(sel) : document, { runOnly: tags })).violations.map(v => `${v.id} (${v.impact}) x${v.nodes.length}: ${v.nodes.slice(0, 3).map(n => n.target.join(' ')).join(' | ')}`), [AXE, include || null]);
    ok(`${label}: axe 0 violations ${res.length ? '\n   ' + res.join('\n   ') : ''}`, res.length === 0);
  }
  const focused = (p) => p.evaluate(() => (document.activeElement.getAttribute('aria-label') || document.activeElement.className || document.activeElement.tagName).toString());
  const cookie = async (ctx) => (await ctx.cookies()).find(c => c.name === 'shevach_wishlist')?.value || '';
  const status = (p) => p.evaluate(() => [...document.querySelectorAll('[role=status]')].map(e => e.textContent.trim()).filter(Boolean).join(' / '));

  const probe = await b.newPage();
  const urls = { en: { home: base + '/', variable: base + '/product/japanese-sweet-potato/', simple: base + '/product/jacquet-burger-buns/', wishlist: base + '/wishlist/' }, he: {} };
  for (const k of Object.keys(urls.en)) {
    await probe.goto(urls.en[k]);
    urls.he[k] = await probe.evaluate(() => document.querySelector('link[hreflang="he"]')?.href || '');
  }
  await probe.close();

  for (const lang of ['en', 'he']) {
    for (const width of [1440, 393]) {
      const label = `${lang.toUpperCase()} ${width}`;
      const errs = [];
      const ctx = await b.newContext({ viewport: { width, height: 900 } });
      const p = await ctx.newPage();
      p.on('pageerror', e => errs.push(e.message));
      p.on('console', m => { if (m.type() === 'error' && !/ytimg|youtube|wordpress\.org|Failed to load resource/.test(m.text())) errs.push(m.text()); });

      // ---- Side cart from a homepage card ----
      await p.goto(urls[lang].home, { waitUntil: 'load' });
      const btn = p.locator('.product-card__btn[data-product-id]').first();
      await btn.focus();
      await btn.press('Enter');
      const opened = await p.waitForSelector('#side-cart.is-open', { timeout: 8000 }).then(() => true, () => false);
      ok(`${label} side cart: opens on add`, opened);
      await p.waitForSelector('.side-cart__item', { timeout: 5000 }).catch(() => {});
      ok(`${label} side cart: one item`, (await p.locator('.side-cart__item').count()) === 1);
      ok(`${label} side cart: "added" announced`, /\S/.test(await p.textContent('[data-side-cart-notice]')));
      ok(`${label} side cart: dialog is modal`, await p.evaluate(() => document.getElementById('side-cart').matches(':modal')));
      await audit(p, `${label} side cart`, '#side-cart');
      await p.click('.side-cart__step[data-step="1"]');
      await p.waitForFunction(() => document.querySelector('.side-cart__input')?.value === '2', null, { timeout: 5000 }).catch(() => {});
      ok(`${label} side cart: quantity + works`, (await p.inputValue('.side-cart__input')) === '2');
      ok(`${label} side cart: product link in the page language`, (await p.getAttribute('.side-cart__item a', 'href')).includes('/he/') === (lang === 'he'));
      // A typed quantity still waiting to be sent must not undo a later click on +.
      const sent = [];
      const onReq = (r) => { if (r.url().includes('/update-item')) sent.push(JSON.parse(r.postData() || '{}').quantity); };
      p.on('request', onReq);
      await p.fill('.side-cart__input', '4');
      await p.click('.side-cart__step[data-step="1"]');
      await p.waitForTimeout(1500);
      p.off('request', onReq);
      ok(`${label} side cart: typed then + sends only the newest quantity`, sent.join(',') === '5' && (await p.inputValue('.side-cart__input')) === '5');
      await p.fill('.side-cart__input', '2');
      await p.locator('.side-cart__input').press('Tab');
      await p.waitForFunction(() => document.querySelector('.side-cart__input')?.value === '2' && !document.getElementById('side-cart').classList.contains('is-busy'), null, { timeout: 5000 }).catch(() => {});
      await p.waitForTimeout(800);
      await p.keyboard.press('Escape');
      await p.waitForTimeout(300);
      ok(`${label} side cart: Esc closes`, await p.evaluate(() => !document.getElementById('side-cart').open));
      ok(`${label} side cart: focus returns to the button`, await p.evaluate(() => document.activeElement.classList.contains('product-card__btn')));
      const badge = width > 1024 ? '.header-actions [data-cart-count]' : '.floating-cart [data-cart-count]';
      ok(`${label} cart count badge shows 2`, (await p.textContent(badge)).trim() === '2');

      // ---- Wishlist heart on a card ----
      const heart = p.locator('.product-card [data-wishlist]').first();
      const hid = await heart.getAttribute('data-wishlist');
      await heart.click();
      await p.waitForTimeout(200);
      ok(`${label} wishlist: heart pressed`, (await heart.getAttribute('aria-pressed')) === 'true');
      ok(`${label} wishlist: cookie saved`, decodeURIComponent(await cookie(ctx)) === hid);
      ok(`${label} wishlist: announced`, /\S/.test(await status(p)));
      ok(`${label} wishlist: same product synced everywhere`, (await p.locator(`[data-wishlist="${hid}"][aria-pressed="false"]`).count()) === 0);

      // ---- WhatsApp ----
      const wa = p.locator('.wa-float');
      const href = (await wa.getAttribute('href')) || '';
      ok(`${label} WhatsApp: wa.me link with message`, /^https:\/\/wa\.me\/\d+\?text=.+/.test(href));
      ok(`${label} WhatsApp: opens a new tab, says so`, (await wa.getAttribute('target')) === '_blank' && /\(/.test(await wa.textContent()));
      ok(`${label} WhatsApp: not over the floating cart`, await p.evaluate(() => {
        const a = document.querySelector('.wa-float').getBoundingClientRect();
        const c = document.querySelector('.floating-cart')?.getBoundingClientRect();
        return !c || c.width === 0 || a.right <= c.left || c.right <= a.left;
      }));
      await audit(p, `${label} home with features`);

      // ---- Variable product: add without reload ----
      await p.goto(urls[lang].variable, { waitUntil: 'load' });
      const select = p.locator('.variations select').first();
      const value = await select.evaluate(s => [...s.options].find(o => o.value)?.value);
      await select.selectOption(value);
      await p.click('.single_add_to_cart_button');
      ok(`${label} product: side cart opens without reload`, await p.waitForSelector('#side-cart.is-open', { timeout: 8000 }).then(() => !p.url().includes('add-to-cart'), () => false));
      await p.waitForTimeout(300);
      ok(`${label} product: variation shown in cart`, (await p.locator('.side-cart__meta').count()) > 0);
      const before = await p.locator('.side-cart__item').count();
      await p.click('.side-cart__remove >> nth=0');
      await p.waitForFunction((n) => document.querySelectorAll('.side-cart__item').length === n - 1, before, { timeout: 5000 }).catch(() => {});
      ok(`${label} side cart: remove works`, (await p.locator('.side-cart__item').count()) === before - 1);
      ok(`${label} side cart: focus kept inside after remove`, await p.evaluate(() => !!document.activeElement.closest('#side-cart')));
      await p.keyboard.press('Escape');

      // ---- Simple product: labels and the text heart ----
      await p.goto(urls[lang].simple, { waitUntil: 'load' });
      ok(`${label} product: labels on the gallery`, (await p.locator('.product-labels--gallery .product-label').count()) > 0);
      const text = p.locator('.wishlist-btn--text');
      ok(`${label} product: "Add to wishlist" button`, (await text.count()) === 1);
      await text.click();
      await p.waitForTimeout(150);
      ok(`${label} product: sticky bar heart synced`, (await p.locator('.sticky-atc [data-wishlist]').getAttribute('aria-pressed')) === 'true');
      await audit(p, `${label} product with features`);

      // ---- Wishlist page ----
      await p.goto(urls[lang].wishlist, { waitUntil: 'load' });
      ok(`${label} wishlist page: two saved products`, (await p.locator('[data-wishlist-page] li').count()) === 2);
      ok(`${label} wishlist page: one h1`, (await p.locator('h1').count()) === 1);
      ok(`${label} wishlist page: no overflow`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
      await audit(p, `${label} wishlist page`);
      await p.locator('[data-wishlist-page] [data-wishlist]').first().click();
      await p.waitForTimeout(150);
      ok(`${label} wishlist page: unsaved product leaves, focus moves on`, (await p.locator('[data-wishlist-page] li').count()) === 1 && (await p.evaluate(() => document.activeElement.hasAttribute('data-wishlist'))));
      await p.locator('[data-wishlist-page] [data-wishlist]').first().click();
      await p.waitForTimeout(150);
      ok(`${label} wishlist page: empty state, focus on its link`, (await p.locator('[data-wishlist-empty]').isVisible()) && (await p.evaluate(() => document.activeElement.closest('[data-wishlist-empty]') !== null)));
      ok(`${label} wishlist page: cookie cleared`, (await cookie(ctx)) === '');

      ok(`${label}: no JS errors ${errs.join(' | ')}`, errs.length === 0);
      await ctx.close();
    }
  }
  await b.close();
  console.log(out.join('\n'));
  const failed = out.filter(l => l.startsWith('FAIL')).length;
  console.log(`${out.length - failed}/${out.length} passed`);
  process.exit(failed ? 1 : 0);
})();
