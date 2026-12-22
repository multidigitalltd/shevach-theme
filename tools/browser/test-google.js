const { chromium, devices } = require('playwright');
const axe = require('axe-core');
/**
 * Log in with Google in a browser (core/includes/account/class-google-login.php): the button
 * under the My account login form, EN on a desktop and HE on a phone: its name, size, focus
 * by keyboard, no sideways scroll, where it leads, a failed login's message; axe on each.
 * Run by tools/test-google.sh (Google keys set, the Hebrew site open).
 * Usage: node tools/browser/test-google.js base [screenshot-dir]
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/$/, '');
const shots = process.argv[3] || '';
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
  await probe.goto(base + '/my-account/');
  const he = await probe.locator('link[rel="alternate"][hreflang="he"]').getAttribute('href');
  await probe.close();

  const runs = [
    { label: 'EN 1440', url: base + '/my-account/', ctx: { viewport: { width: 1440, height: 900 } }, name: 'Continue with Google', staff: 'log in with their password' },
    { label: 'HE phone', url: he, ctx: { ...devices['iPhone 13'] }, name: 'המשך עם Google', staff: 'מתחברים עם סיסמה' },
  ];
  for (const r of runs) {
    const c = await b.newContext(r.ctx);
    const p = await c.newPage();
    await p.goto(r.url, { waitUntil: 'load' });
    const btn = p.getByRole('link', { name: r.name });
    ok(`${r.label}: one button, named "${r.name}"`, (await btn.count()) === 1);
    const box = await btn.boundingBox();
    ok(`${r.label}: at least 44px tall and as wide as the form`, box && box.height >= 44 && box.width >= 250);
    ok(`${r.label}: the logo is hidden from screen readers`, (await p.locator('.shevach-google__logo').getAttribute('aria-hidden')) === 'true');
    ok(`${r.label}: no sideways scroll`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    const href = await btn.getAttribute('href');
    ok(`${r.label}: starts at WP Social's address, back to this page`, href.startsWith(base + '/wp-json/wslu-social-login/type/google?redirect_to=') && decodeURIComponent(href.split('redirect_to=')[1]) === r.url);
    await p.locator('#password, input[name="password"]').first().focus();
    let reached = false;
    for (let i = 0; i < 6 && !reached; i++) {
      await p.keyboard.press('Tab');
      reached = await p.evaluate(() => document.activeElement && document.activeElement.classList.contains('shevach-google__button'));
    }
    ok(`${r.label}: reached by keyboard after the login form`, reached);
    const ring = await p.evaluate(() => { const s = getComputedStyle(document.activeElement); return s.outlineStyle !== 'none' || s.boxShadow !== 'none'; });
    ok(`${r.label}: a visible focus ring`, ring);
    if (shots) await p.screenshot({ path: `${shots}/google-${r.label.split(' ')[0].toLowerCase()}.png`, fullPage: false });
    await audit(p, `${r.label} login form`);
    await p.goto(r.url + (r.url.includes('?') ? '&' : '?') + 'shevach_google=staff', { waitUntil: 'load' });
    ok(`${r.label}: a failed login's message`, (await p.locator('.woocommerce-error').innerText()).includes(r.staff));
    await audit(p, `${r.label} message`);
    await c.close();
  }
  await b.close();
  console.log(out.join('\n'));
  const failed = out.filter((l) => l.startsWith('FAIL')).length;
  console.log(`${out.length - failed}/${out.length} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
