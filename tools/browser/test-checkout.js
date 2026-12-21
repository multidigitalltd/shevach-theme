const { chromium } = require('playwright');
const axe = require('axe-core');
const { execSync } = require('child_process');
/**
 * Phase 5 cart / checkout / account in a real browser (EN/HE, desktop/mobile): empty cart,
 * quantity auto-update, coupon, checkout validation (errors above the form, fields marked),
 * a cash-on-delivery order and its thank-you page, login and account sections; axe on every state.
 * Needs the Hebrew site open, coupon "test10" (tools/seed/seed-checkout.php) and a customer
 * login in SHEVACH_TEST_USER / SHEVACH_TEST_PASS (tools/test-browser.sh sets them).
 * Places real orders in the local database. Usage: node tools/browser/test-checkout.js [base]
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/$/, '');
const user = process.env.SHEVACH_TEST_USER || '';
const pass = process.env.SHEVACH_TEST_PASS || '';
const AXE = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
(async () => {
  const b = await chromium.launch();
  const out = [];
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  async function audit(p, label) {
    await p.addScriptTag({ content: axe.source });
    const res = await p.evaluate(async (tags) => (await axe.run(document, { runOnly: tags })).violations.map(v => `${v.id} (${v.impact}) x${v.nodes.length}: ${v.nodes.slice(0, 3).map(n => n.target.join(' ')).join(' | ')}`), AXE);
    ok(`${label}: axe 0 violations ${res.length ? '\n   ' + res.join('\n   ') : ''}`, res.length === 0);
  }
  const noOverflow = (p) => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  const idle = (p) => p.waitForFunction(() => !document.querySelector('.blockUI'), null, { timeout: 15000 }).catch(() => {});

  const probe = await b.newPage();
  const urls = { en: { cart: base + '/cart-2/', account: base + '/my-account/', simple: base + '/product/jacquet-burger-buns/' }, he: {} };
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

      // ---- Empty cart ----
      await p.goto(urls[lang].cart, { waitUntil: 'load' });
      ok(`${label} empty cart: empty state`, await p.locator('.cart-empty-state').isVisible());
      ok(`${label} empty cart: one h1`, (await p.locator('h1').count()) === 1);
      ok(`${label} empty cart: shop link in the same language`, lang === 'en' ? !(await p.getAttribute('.cart-empty-state .button', 'href')).includes('/he/') : (await p.getAttribute('.cart-empty-state .button', 'href')).includes('/he/'));
      await audit(p, `${label} empty cart`);

      // ---- Cart with a product ----
      await p.goto(urls[lang].simple, { waitUntil: 'load' });
      await p.click('.single_add_to_cart_button');
      await p.waitForSelector('.side-cart__item', { timeout: 8000 }).catch(() => {});
      await p.waitForTimeout(500);
      await p.goto(urls[lang].cart, { waitUntil: 'load' });
      ok(`${label} cart: one line`, (await p.locator('.woocommerce-cart-form .cart_item').count()) === 1);
      ok(`${label} cart: thumbnail visible`, await p.evaluate(() => (document.querySelector('.cart_item .product-thumbnail img')?.getBoundingClientRect().width || 0) >= 60));
      if (width > 767) ok(`${label} cart: name column gets the spare width`, await p.evaluate(() => { const r = document.querySelector('.cart_item'); return r.querySelector('.product-name').getBoundingClientRect().width > 3 * r.querySelector('.product-remove').getBoundingClientRect().width; }));
      ok(`${label} cart: update button hidden (auto update)`, await p.evaluate(() => document.documentElement.classList.contains('js-auto-update')));
      ok(`${label} cart: no overflow`, await noOverflow(p));
      await audit(p, `${label} cart`);
      const before = (await p.textContent('.cart_item .product-subtotal')).trim();
      await p.click('.cart_item .qty-btn[data-qty="1"]');
      await p.waitForFunction((t) => document.querySelector('.cart_item .product-subtotal')?.textContent.trim() !== t, before, { timeout: 15000 }).catch(() => {});
      await idle(p);
      ok(`${label} cart: + updates the cart by itself`, (await p.inputValue('.cart_item .qty')) === '2' && (await p.textContent('.cart_item .product-subtotal')).trim() !== before);
      await p.fill('#coupon_code', 'test10');
      await p.click('button[name="apply_coupon"]');
      await p.waitForSelector('.cart-discount', { timeout: 15000 }).catch(() => {});
      await idle(p);
      ok(`${label} cart: coupon applied`, (await p.locator('.cart_totals .cart-discount').count()) === 1);
      await audit(p, `${label} cart with coupon`);

      // ---- Checkout ----
      await p.click('.checkout-button');
      await p.waitForSelector('form.woocommerce-checkout', { timeout: 15000 }).catch(() => {});
      await idle(p);
      ok(`${label} checkout: language kept`, lang === 'he' ? p.url().includes('/he/') : !p.url().includes('/he/'));
      ok(`${label} checkout: one h1`, (await p.locator('h1').count()) === 1);
      ok(`${label} checkout: no overflow`, await noOverflow(p));
      await audit(p, `${label} checkout`);
      const orderButton = (await p.locator('#place_order').textContent() || '').trim();
      ok(`${label} checkout: the button says "${orderButton}"`, orderButton === (lang === 'he' ? 'המשך לתשלום' : 'Continue to payment'));
      await p.click('#place_order');
      await p.waitForSelector('.woocommerce-NoticeGroup-checkout', { timeout: 15000 }).catch(() => {});
      await idle(p);
      ok(`${label} checkout errors: shown above the form`, await p.evaluate(() => {
        const n = document.querySelector('.woocommerce-NoticeGroup-checkout');
        const f = document.getElementById('customer_details');
        return !!n && !!f && n.getBoundingClientRect().bottom <= f.getBoundingClientRect().top + 1;
      }));
      ok(`${label} checkout errors: fields marked invalid`, (await p.locator('#billing_first_name[aria-invalid="true"]').count()) === 1);
      await audit(p, `${label} checkout errors`);
      await p.fill('#billing_first_name', 'Test'); await p.fill('#billing_last_name', 'Customer');
      await p.fill('#billing_address_1', 'Ma\'avor HaMitla'); await p.fill('#billing_street_number', '5');
      await p.fill('#billing_phone', '0501234567');
      // The delivery fields (Store\Fields): apartment, floor, entrance, elevator, the recipient's phone.
      await p.fill('#billing_apt', '3'); await p.fill('#billing_floor', '2'); await p.fill('#billing_entrance', 'A');
      await p.check('#billing_elevator_yes'); await p.fill('#billing_city', '0527654321');
      await p.selectOption('#billing_state', 'IL_CUSTOM23'); // Neighborhood: required for delivery.
      await p.fill('#billing_email', 'test@example.com');
      await p.selectOption('#shevach_slot_date', { index: 1 }); // Delivery date (Store\Slots); the time takes the day's first slot.
      await idle(p);
      // Shipping method titles in the page language (Hebrew: the method's "Title (Hebrew)").
      const shipping = (await p.locator('#shipping_method label').allTextContents()).join(' | ');
      ok(`${label} checkout: shipping titles in the page language (${shipping})`, lang === 'he' ? /משלוח/.test(shipping) && !/Delivery/.test(shipping) : /Delivery/.test(shipping) && !/[\u0590-\u05FF]/.test(shipping));
      await p.check('#payment_method_cod');
      await idle(p);
      await p.click('#place_order');
      await p.waitForURL(/order-received/, { timeout: 20000 }).catch(() => {});
      ok(`${label} order: thank-you page in the same language`, /order-received/.test(p.url()) && (lang === 'he') === p.url().includes('/he/'));
      // The order remembers its language (customer emails follow it). Needs WP-CLI: SHEVACH_WP.
      const orderId = (p.url().match(/order-received\/(\d+)/) || [])[1];
      if (process.env.SHEVACH_WP && orderId) {
        const saved = execSync(`${process.env.SHEVACH_WP} eval 'echo wc_get_order(${Number(orderId)})->get_meta("_shevach_lang");'`).toString().trim();
        ok(`${label} order: language saved on the order (${saved})`, saved === lang);
        const method = execSync(`${process.env.SHEVACH_WP} eval 'echo wc_get_order(${Number(orderId)})->get_shipping_method();'`).toString().trim();
        ok(`${label} order: shipping title as the customer saw it (${method})`, shipping.includes(method) && method !== '');
      }
      ok(`${label} order: overview shown`, (await p.locator('.woocommerce-order-overview').count()) === 1);
      ok(`${label} order: one h1`, (await p.locator('h1').count()) === 1);
      await audit(p, `${label} thank-you`);

      // ---- Account ----
      await p.goto(urls[lang].account, { waitUntil: 'load' });
      ok(`${label} login: one h1`, (await p.locator('h1').count()) === 1);
      await audit(p, `${label} login`);
      if (user && pass) {
        await p.fill('#username', user); await p.fill('#password', pass);
        await Promise.all([p.waitForNavigation({ waitUntil: 'load' }).catch(() => {}), p.click('button[name="login"]')]);
        ok(`${label} account: logged in`, (await p.locator('.woocommerce-MyAccount-navigation').count()) === 1);
        await audit(p, `${label} account dashboard`);
        const ordersHref = await p.getAttribute('.woocommerce-MyAccount-navigation-link--orders a', 'href');
        const res = await p.goto(ordersHref, { waitUntil: 'load' });
        ok(`${label} account: orders section opens`, res.status() === 200 && (await p.locator('.woocommerce-MyAccount-content').count()) === 1);
        ok(`${label} account: no overflow`, await noOverflow(p));
        await audit(p, `${label} account orders`);
      } else {
        ok(`${label} account: SHEVACH_TEST_USER / SHEVACH_TEST_PASS set`, false);
      }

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
