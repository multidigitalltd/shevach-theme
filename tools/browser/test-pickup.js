const { chromium } = require('playwright');
const axe = require('axe-core');
const { execSync } = require('child_process');
/**
 * The "Home delivery / Store pickup" choice at checkout (assets/src/js/_pickup.js) in a real
 * browser, EN/HE, desktop/mobile: the choice, pickup hiding the address and selecting local
 * pickup, a pickup order without an address, delivery bringing the address back with its
 * required marks, the neighborhood list, keyboard use, axe. Places real orders in the LOCAL
 * database (tools/test-browser.sh restores nothing: run it on the local site only).
 * Usage: SHEVACH_WP="wp --allow-root --path=..." node tools/browser/test-pickup.js [base]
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
  const visible = (p, sel) => p.evaluate((s) => { const e = document.querySelector(s); return !!e && e.offsetParent !== null; }, sel);
  const checked = (p) => p.evaluate(() => document.querySelector('input[name="shipping_method[0]"]:checked')?.value || '');

  // From WordPress: with an empty cart the checkout redirects to the cart.
  const wp = (code) => execSync(`${process.env.SHEVACH_WP} eval '${code}'`).toString().trim();
  const urls = {
    en: wp('echo wc_get_checkout_url();'),
    he: wp('echo \\Shevach\\Core\\I18n\\Language::run_in( "he", fn() => wc_get_checkout_url() );'),
  };
  const product = execSync(`${process.env.SHEVACH_WP} eval 'echo get_page_by_path( "jacquet-burger-buns", OBJECT, "product" )->ID;'`).toString().trim();

  for (const lang of ['en', 'he']) {
    for (const width of [1440, 393]) {
      const label = `${lang.toUpperCase()} ${width}`;
      const errs = [];
      const ctx = await b.newContext({ viewport: { width, height: 900 } });
      const p = await ctx.newPage();
      p.on('pageerror', e => errs.push(e.message));
      p.on('console', m => { if (m.type() === 'error' && !/ytimg|youtube|wordpress\.org|Failed to load resource/.test(m.text())) errs.push(m.text()); });

      await p.goto(`${base}/?add-to-cart=${product}&quantity=8`, { waitUntil: 'load' });
      await p.goto(urls[lang], { waitUntil: 'load' });
      await idle(p);

      // ---- The choice ----
      ok(`${label}: the choice is shown`, await visible(p, '#shevach-pickup'));
      ok(`${label}: a fieldset with a legend in the page language`, await p.evaluate((he) => {
        const l = document.querySelector('#shevach-pickup > legend');
        return !!l && (he ? l.textContent === 'שיטת אספקה' : l.textContent === 'Delivery method');
      }, lang === 'he'));
      // WooCommerce re-sorts the rows by data-priority when the country loads: the choice stays right before the neighborhood.
      ok(`${label}: right before the neighborhood after WooCommerce sorts the rows`, await p.evaluate(() => document.getElementById('shevach-pickup').nextElementSibling?.id === 'billing_state_field'));
      ok(`${label}: two choices, delivery chosen`, (await p.locator('#shevach-pickup input[type=radio]').count()) === 2 && await p.isChecked('#shevach-pickup input[value=delivery]'));
      ok(`${label}: pickup shows the store address from the settings`, await p.evaluate(() => {
        const a = window.shevachPickup.words.address;
        const small = document.querySelector('#shevach-pickup small');
        return a ? !!small && small.textContent === a : !small;
      }));
      ok(`${label}: neighborhood field (${lang === 'he' ? 'שכונה' : 'Neighborhood'})`, (await p.textContent('#billing_state_field label')).includes(lang === 'he' ? 'שכונה' : 'Neighborhood'));
      ok(`${label}: 47 neighborhoods to choose from`, (await p.locator('#billing_state option[value^="IL_"]').count()) === 47);
      await audit(p, `${label} checkout with the choice`);

      // ---- Pickup ----
      await p.click('#shevach-pickup input[value=pickup]');
      await p.waitForFunction(() => /^local_pickup/.test(document.querySelector('input[name="shipping_method[0]"]:checked')?.value || ''), null, { timeout: 15000 }).catch(() => {});
      await idle(p);
      ok(`${label} pickup: local pickup rate selected`, /^local_pickup/.test(await checked(p)));
      ok(`${label} pickup: address hidden`, !(await visible(p, '#billing_address_1_field')) && !(await visible(p, '#billing_state_field')) && !(await visible(p, '#billing_city_field')));
      ok(`${label} pickup: name and phone still asked`, await visible(p, '#billing_first_name_field') && await visible(p, '#billing_phone_field'));
      ok(`${label} pickup: hidden fields not required`, await p.evaluate(() => !document.querySelector('#billing_address_1_field').classList.contains('validate-required')));
      ok(`${label} pickup: still chosen after WooCommerce redraws`, await p.isChecked('#shevach-pickup input[value=pickup]'));
      await audit(p, `${label} pickup`);

      // ---- Back to delivery: the address returns, required again ----
      await p.click('#shevach-pickup input[value=delivery]');
      await p.waitForFunction(() => /^flat_rate/.test(document.querySelector('input[name="shipping_method[0]"]:checked')?.value || ''), null, { timeout: 15000 }).catch(() => {});
      await idle(p);
      ok(`${label} delivery: delivery rate selected`, /^flat_rate/.test(await checked(p)));
      ok(`${label} delivery: address back`, await visible(p, '#billing_address_1_field') && await visible(p, '#billing_state_field'));
      ok(`${label} delivery: required again`, await p.evaluate(() => document.querySelector('#billing_address_1_field').classList.contains('validate-required') && document.querySelector('#billing_state_field').classList.contains('validate-required')));

      // ---- Keyboard: the arrow keys move between the choices ----
      await p.focus('#shevach-pickup input[value=delivery]');
      await p.keyboard.press('ArrowDown');
      await p.waitForFunction(() => /^local_pickup/.test(document.querySelector('input[name="shipping_method[0]"]:checked')?.value || ''), null, { timeout: 15000 }).catch(() => {});
      await idle(p);
      ok(`${label} keyboard: arrow key chooses pickup`, await p.isChecked('#shevach-pickup input[value=pickup]') && /^local_pickup/.test(await checked(p)));

      // ---- A pickup order with no address ----
      if (width === 1440) {
        await p.fill('#billing_first_name', 'Pickup'); await p.fill('#billing_last_name', 'Customer');
        await p.fill('#billing_phone', '0501234567'); await p.fill('#billing_email', 'pickup@example.com');
        await p.selectOption('#shevach_slot_date', { index: 1 }); // Delivery date (Store\Slots); the time takes the day's first slot.
        await p.check('#payment_method_cod');
        await idle(p);
        await p.click('#place_order');
        await p.waitForURL(/order-received/, { timeout: 20000 }).catch(() => {});
        const id = (p.url().match(/order-received\/(\d+)/) || [])[1];
        ok(`${label} order: placed without an address`, !!id);
        if (id) {
          const saved = execSync(`${process.env.SHEVACH_WP} eval '$o = wc_get_order(${Number(id)}); echo current( $o->get_shipping_methods() )->get_method_id(), "|", $o->get_billing_address_1();'`).toString().trim();
          ok(`${label} order: local pickup, no address (${saved})`, saved === 'local_pickup|');
        }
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
