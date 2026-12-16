const { chromium } = require('playwright');
const axe = require('axe-core');
/**
 * Homepage in a real browser (EN/HE, desktop/mobile): axe, one H1, overflow, JS errors,
 * off-canvas dialog, tabs, carousels, video facade, marquee pause, reduced motion.
 * Usage: node tools/browser/test-home.js [base]
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/?$/, '/');
(async () => {
  const b = await chromium.launch();
  const out = [];
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  for (const [label, url, width] of [['EN desktop', base, 1440], ['EN mobile', base, 393], ['HE desktop', base + 'he/', 1440], ['HE mobile', base + 'he/', 393]]) {
    const p = await b.newPage({ viewport: { width, height: 900 } });
    const errs = [];
    p.on('pageerror', e => errs.push(e.message));
    await p.goto(url, { waitUntil: 'load' });
    await p.addScriptTag({ content: axe.source });
    const res = await p.evaluate(async () => (await axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'] })).violations.map(v => `${v.id} (${v.impact}) x${v.nodes.length}: ${v.nodes.slice(0, 3).map(n => n.target.join(' ')).join(' | ')}`));
    ok(`${label}: axe 0 violations ${res.length ? '\n   ' + res.join('\n   ') : ''}`, res.length === 0);
    const h1 = await p.locator('h1').count();
    ok(`${label}: one h1 (${h1})`, h1 === 1);
    ok(`${label}: no horizontal overflow`, await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    ok(`${label}: no JS errors ${errs.join(';')}`, errs.length === 0);

    if (label.startsWith('EN desktop') || label.startsWith('HE mobile')) {
      // Off-canvas: keyboard open, tabs, disclosure, Esc returns focus.
      const opener = width > 1024 ? '.mainbar__cats' : '.mainbar__menu-btn';
      await p.focus(opener);
      await p.keyboard.press('Enter');
      ok(`${label}: off-canvas opens`, await p.evaluate(() => document.getElementById('offcanvas').open));
      ok(`${label}: focus inside dialog`, await p.evaluate(() => document.getElementById('offcanvas').contains(document.activeElement)));
      await p.click('.oc-cats__toggle >> nth=0');
      ok(`${label}: subcategories expand`, await p.evaluate(() => !document.querySelector('.oc-cats__sub').hidden));
      await p.focus('#oc-tab-categories');
      await p.keyboard.press(width > 1024 ? 'ArrowRight' : 'ArrowLeft');
      ok(`${label}: arrow key switches tab`, await p.evaluate(() => !document.getElementById('oc-panel-menu').hidden && document.activeElement.id === 'oc-tab-menu'));
      await p.keyboard.press('Escape');
      ok(`${label}: Esc closes + focus returns`, await p.evaluate(o => !document.getElementById('offcanvas').open && document.activeElement.matches(o), opener));
      // Carousel
      const track = '.product-rail__track >> nth=0';
      const before = await p.locator(track).evaluate(t => Math.abs(t.scrollLeft));
      await p.locator(track).evaluate(t => t.scrollBy({ left: (document.dir === 'rtl' ? -1 : 1) * 300 }));
      await p.waitForTimeout(400);
      ok(`${label}: product rail scrolls`, (await p.locator(track).evaluate(t => Math.abs(t.scrollLeft))) > before);
      // Video facade
      await p.click('[data-carousel-next]');
      await p.waitForTimeout(400);
      await p.locator('.yt-facade >> nth=0').evaluate(el => el.click());
      ok(`${label}: video facade -> iframe (nocookie)`, await p.evaluate(() => /youtube-nocookie\.com\/embed\//.test(document.querySelector('.videos__item iframe')?.src || '')));
      // Marquee pause
      await p.click('[data-marquee-toggle]');
      ok(`${label}: marquee pause`, await p.evaluate(() => document.querySelector('[data-marquee]').classList.contains('is-paused') && document.querySelector('[data-marquee-toggle]').getAttribute('aria-pressed') === 'true'));
    }
    await p.close();
  }
  // Reduced motion: no animation, no toggle.
  const ctx = await b.newContext({ reducedMotion: 'reduce' });
  const p = await ctx.newPage();
  await p.goto(base);
  ok('reduced motion: marquee static, toggle hidden', await p.evaluate(() => getComputedStyle(document.querySelector('.marquee__track')).animationName === 'none' && document.querySelector('[data-marquee-toggle]').hidden));
  console.log(out.join('\n'));
  const passed = out.filter(l => l.startsWith('PASS')).length;
  console.log(`\n${passed}/${out.length} passed`);
  process.exitCode = passed === out.length ? 0 : 1;
  await b.close();
})();
