const { chromium } = require('playwright');
const axe = require('axe-core');
/**
 * Checkout "terms and conditions" checkbox (WooCommerce › Settings › Advanced › Terms page), EN/HE:
 * shown with a visible label and a link to the terms page in the same language, the order is
 * refused (and the box marked) until it is ticked, then goes through; axe on both states.
 * tools/test-browser.sh sets a terms page for the run and restores the setting afterwards.
 * Places real orders in the local database. Usage: node tools/browser/test-terms.js [base]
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
  }
  const idle = (p) => p.waitForFunction(() => !document.querySelector('.blockUI'), null, { timeout: 15000 }).catch(() => {});

  const probe = await b.newPage();
  await probe.goto(base + '/product/jacquet-burger-buns/');
  const product = { en: base + '/product/jacquet-burger-buns/', he: await probe.evaluate(() => document.querySelector('link[hreflang="he"]')?.href || '') };
  await probe.close();

  for (const lang of ['en', 'he']) {
    const label = `${lang.toUpperCase()} terms`;
    const errs = [];
    const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } });
    const p = await ctx.newPage();
    p.on('pageerror', e => errs.push(e.message));
    await p.goto(product[lang], { waitUntil: 'load' });
    await p.click('.single_add_to_cart_button');
    await p.waitForSelector('.side-cart__item', { timeout: 8000 }).catch(() => {});
    const checkout = lang === 'he' ? base + '/he/' + encodeURIComponent('תשלום') + '/' : base + '/checkout/';
    await p.goto(checkout, { waitUntil: 'load' });
    await p.waitForSelector('form.woocommerce-checkout', { timeout: 15000 }).catch(() => {});
    await idle(p);

    const box = p.locator('#terms');
    ok(`${label}: checkbox shown`, (await box.count()) === 1 && await box.isVisible().catch(() => false));
    ok(`${label}: checkbox has a visible label`, await p.evaluate(() => {
      const l = document.querySelector('label[for="terms"]') || document.getElementById('terms')?.closest('label');
      return !!l && l.textContent.trim().length > 5 && l.getBoundingClientRect().width > 0;
    }));
    const href = await p.evaluate(() => document.querySelector('.woocommerce-terms-and-conditions-checkbox-text a, .woocommerce-form__label-for-checkbox a')?.href || '');
    ok(`${label}: links to the terms page in the same language (${decodeURIComponent(href)})`, !!href && (lang === 'he') === href.includes('/he/'));
    await audit(p, label);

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
    await p.check('#payment_method_cod');
    await idle(p);
    await p.click('#place_order');
    await p.waitForSelector('.woocommerce-NoticeGroup-checkout', { timeout: 15000 }).catch(() => {});
    await idle(p);
    ok(`${label}: order refused until the box is ticked`, !/order-received/.test(p.url()) && (await p.locator('.woocommerce-NoticeGroup-checkout [data-id="terms"], .woocommerce-NoticeGroup-checkout li').count()) >= 1);
    // WooCommerce's own message: Hebrew only with its he_IL language pack (SHEVACH_WC_HE=1, set by test-browser.sh).
    if (lang === 'en' || process.env.SHEVACH_WC_HE === '1') {
      ok(`${label}: error message in the page language`, await p.evaluate((he) => {
        const t = document.querySelector('.woocommerce-NoticeGroup-checkout')?.textContent || '';
        return he ? /[\u0590-\u05FF]/.test(t) : /terms/i.test(t);
      }, lang === 'he'));
    }
    await audit(p, `${label} error`);

    await p.check('#terms');
    await p.click('#place_order');
    await p.waitForURL(/order-received/, { timeout: 20000 }).catch(() => {});
    ok(`${label}: order goes through once ticked`, /order-received/.test(p.url()));
    ok(`${label}: no JS errors ${errs.join(' | ')}`, errs.length === 0);
    await ctx.close();
  }
  await b.close();
  console.log(out.join('\n'));
  const failed = out.filter(l => l.startsWith('FAIL')).length;
  console.log(`${out.length - failed}/${out.length} passed`);
  process.exit(failed ? 1 : 0);
})();
