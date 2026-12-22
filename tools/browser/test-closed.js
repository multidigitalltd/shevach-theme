const { chromium, devices } = require('playwright');
const axe = require('axe-core');
/**
 * "Closed for orders" in a browser (core/includes/store/class-closed.php): the bar on the home
 * page and the note in place of "Place order" on the checkout, EN on a desktop and HE on a
 * phone: the words, a status role, size, no sideways scroll, colors; axe on each page.
 * Run by tools/test-orders.sh while the store is closed (the Hebrew site open).
 * Usage: node tools/browser/test-closed.js base product-id [screenshot-dir]
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/$/, '');
const product = process.argv[3];
const shots = process.argv[4] || '';
const AXE = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
const out = [];
process.on('unhandledRejection', (e) => { console.log(out.join('\n')); console.log('FAIL crashed: ' + String(e.message).split('\n')[0]); console.log(`crashed, ${out.filter((l) => l.startsWith('FAIL')).length + 1} failed`); process.exit(1); });
(async () => {
  const b = await chromium.launch();
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  async function audit(p, label) {
    await p.addScriptTag({ content: axe.source });
    const res = await p.evaluate(async (tags) => (await axe.run(document, { runOnly: tags })).violations.map((v) => `${v.id} (${v.impact}) x${v.nodes.length}: ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`), AXE);
    ok(`${label}: axe 0 violations ${res.length ? '\n   ' + res.join('\n   ') : ''}`, res.length === 0);
  }
  const probe = await b.newPage();
  await probe.goto(base + '/');
  const he = await probe.locator('link[rel="alternate"][hreflang="he"]').getAttribute('href');
  await probe.close();

  const runs = [
    { label: 'EN 1440', home: base + '/', ctx: { viewport: { width: 1440, height: 900 } }, words: 'not taking new orders', dir: 'ltr' },
    { label: 'HE phone', home: he, ctx: { ...devices['iPhone 13'] }, words: 'לא מקבלים הזמנות', dir: 'rtl' },
  ];
  for (const r of runs) {
    const c = await b.newContext(r.ctx);
    const p = await c.newPage();
    await p.goto(r.home, { waitUntil: 'load' });
    const bar = p.locator('.shevach-closed');
    ok(`${r.label}: one bar, a status, in the page's language`, (await bar.count()) === 1 && (await bar.getAttribute('role')) === 'status' && (await bar.innerText()).includes(r.words));
    ok(`${r.label}: the bar is the first thing on the page`, await p.evaluate(() => document.querySelector('.shevach-closed').getBoundingClientRect().top <= 1));
    ok(`${r.label}: page direction ${r.dir}`, (await p.evaluate(() => document.documentElement.dir || getComputedStyle(document.documentElement).direction)) === r.dir);
    ok(`${r.label}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    if (shots) await p.screenshot({ path: `${shots}/closed-${r.label.split(' ')[0].toLowerCase()}.png` });
    await audit(p, `${r.label} home`);
    // The checkout, with something in the cart.
    const lang = r.dir === 'rtl' ? he.replace(/\/$/, '') : base;
    await p.goto(`${lang}/?add-to-cart=${product}`, { waitUntil: 'load' });
    const checkout = await p.evaluate(() => (document.querySelector('a[href*="checkout"]') || {}).href || '');
    await p.goto(checkout || `${lang}/checkout/`, { waitUntil: 'load' });
    ok(`${r.label} checkout: no Place order button`, (await p.locator('#place_order').count()) === 0);
    ok(`${r.label} checkout: the note in its place`, (await p.locator('.shevach-closed__checkout').innerText()).includes(r.words));
    if (shots) await p.screenshot({ path: `${shots}/closed-checkout-${r.label.split(' ')[0].toLowerCase()}.png`, fullPage: true });
    await audit(p, `${r.label} checkout`);
    await c.close();
  }
  await b.close();
  console.log(out.join('\n'));
  const failed = out.filter((l) => l.startsWith('FAIL')).length;
  console.log(`${out.length - failed}/${out.length} passed`);
  process.exit(failed ? 1 : 0);
})();
