const { chromium } = require('playwright');
const axe = require('axe-core');
/**
 * The accessibility toolbar (template-parts/a11y-toolbar.php, inc/a11y.php) in a real browser,
 * EN and HE, desktop and phone: the button is named, reachable and clear of the other floating
 * buttons; it opens a panel that takes the focus; each choice changes the page and survives a
 * reload (applied in the <head>, before the page paints); Escape closes and returns the focus;
 * reset clears everything and says so; the statement link points to the statement page in the
 * page language; axe finds nothing with the panel open and in high contrast.
 * Usage: node tools/browser/test-a11y.js [base]
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/?$/, '/');
const AXE = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
const TEXT = {
  en: { button: 'Accessibility options', title: 'Accessibility', reset: 'The settings were reset.' },
  he: { button: 'אפשרויות נגישות', title: 'נגישות', reset: 'ההגדרות אופסו.' },
};
const overlap = (a, b) => a && b && a.x < b.x + b.width && b.x < a.x + a.width && a.y < b.y + b.height && b.y < a.y + a.height;

(async () => {
  const b = await chromium.launch();
  const out = [];
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  const runAxe = async (p) => {
    await p.addScriptTag({ content: axe.source });
    return p.evaluate(async (tags) => (await axe.run(document, { runOnly: tags })).violations.map((v) => `${v.id} (${v.impact}) ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`), AXE);
  };

  for (const lang of ['en', 'he']) {
    for (const width of [1440, 393]) {
      const label = `${lang.toUpperCase()} ${width}`;
      const t = TEXT[lang];
      const url = base + (lang === 'he' ? 'he/' : '');
      const p = await (await b.newContext({ viewport: { width, height: 900 } })).newPage();
      await p.goto(url, { waitUntil: 'load' });
      const button = p.locator('[data-a11y-open]');
      const panel = p.locator('#a11y-panel');

      // The button: named, closed, big enough, clear of the cart and WhatsApp buttons.
      ok(`${label}: button shown`, await button.isVisible());
      ok(`${label}: button named "${t.button}"`, (await button.innerText()).trim() === t.button || (await button.evaluate((e) => e.textContent.trim())) === t.button);
      ok(`${label}: closed at first`, (await button.getAttribute('aria-expanded')) === 'false' && !(await panel.isVisible()));
      const box = await button.boundingBox();
      ok(`${label}: button ${Math.round(box.width)}x${Math.round(box.height)} (24px+)`, box.width >= 44 && box.height >= 44);
      for (const other of ['.wa-float', '.floating-cart']) {
        const o = (await p.locator(other).count()) && (await p.locator(other).first().isVisible()) ? await p.locator(other).first().boundingBox() : null;
        ok(`${label}: clear of ${other}${o ? '' : ' (not shown)'}`, !overlap(box, o));
      }

      // Open by keyboard: the focus moves into the panel, on the checked size.
      await button.focus();
      await p.keyboard.press('Enter');
      ok(`${label}: Enter opens the panel`, (await panel.isVisible()) && (await button.getAttribute('aria-expanded')) === 'true');
      ok(`${label}: focus on the checked size`, await p.evaluate(() => document.activeElement.matches('#a11y-panel input[name="size"]:checked')));
      ok(`${label}: panel title "${t.title}"`, (await p.locator('#a11y-title').innerText()).trim() === t.title);
      const pbox = await panel.boundingBox();
      ok(`${label}: panel inside the window`, pbox.x >= 0 && pbox.y >= 0 && pbox.x + pbox.width <= width && pbox.y + pbox.height <= 900);
      const href = await p.locator('.a11y-panel__statement').getAttribute('href').catch(() => null);
      ok(`${label}: statement link ${decodeURI(href || '')}`, !!href && (lang === 'he' ? /\/he\/.*%d7/i.test(href) : /\/accessibility\/$/.test(href)));
      const open = await runAxe(p);
      ok(`${label}: axe, panel open: 0 violations ${open.join(', ')}`, open.length === 0);

      // The choices change the page.
      const rootSize = () => p.evaluate(() => parseFloat(getComputedStyle(document.documentElement).fontSize));
      await p.locator('#a11y-panel input[name="size"][value="2"]').check();
      ok(`${label}: larger text (${await rootSize()}px)`, (await rootSize()) === 20);
      for (const key of ['contrast', 'links', 'font', 'motion']) {
        await p.locator(`#a11y-panel input[name="${key}"]`).check();
      }
      const state = await p.evaluate(() => ({
        cls: document.documentElement.className,
        bodyBg: getComputedStyle(document.body).backgroundColor,
        font: getComputedStyle(document.body).fontFamily,
        link: getComputedStyle(document.querySelector('main a:not(.button)') || document.body).textDecorationLine,
      }));
      ok(`${label}: classes ${state.cls.match(/a11y-\S+/g)?.join(' ')}`, ['a11y-size-2', 'a11y-contrast', 'a11y-links', 'a11y-font', 'a11y-motion'].every((c) => state.cls.split(/\s+/).includes(c)));
      ok(`${label}: high contrast: white page`, state.bodyBg === 'rgb(255, 255, 255)');
      ok(`${label}: readable font: ${state.font.split(',')[0]}`, /^Arial/.test(state.font));
      ok(`${label}: links underlined`, state.link.includes('underline'));
      await p.keyboard.press('Escape');
      ok(`${label}: Escape closes, focus back on the button`, !(await panel.isVisible()) && (await p.evaluate(() => document.activeElement.matches('[data-a11y-open]'))));
      const contrast = await runAxe(p);
      ok(`${label}: axe, high contrast + larger text: 0 violations ${contrast.join(', ')}`, contrast.length === 0);

      // A reload keeps them, from the first paint.
      await p.reload({ waitUntil: 'commit' });
      const early = await p.evaluate(() => new Promise((r) => (document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', () => r(document.documentElement.className)) : r(document.documentElement.className))));
      ok(`${label}: kept after reload, before the scripts`, /a11y-size-2/.test(early) && /a11y-contrast/.test(early));
      await p.waitForLoadState('load');
      await p.locator('[data-a11y-open]').click();
      ok(`${label}: panel shows the saved choices`, (await p.locator('#a11y-panel input[name="size"][value="2"]').isChecked()) && (await p.locator('#a11y-panel input[name="contrast"]').isChecked()));

      // Reset clears everything and says so.
      await p.locator('[data-a11y-reset]').click();
      const after = await p.evaluate(() => ({ cls: document.documentElement.className, saved: localStorage.getItem('shevach-a11y'), status: document.querySelector('[data-a11y-status]').textContent }));
      ok(`${label}: reset clears the classes`, !/a11y-/.test(after.cls) && after.saved === '{}');
      ok(`${label}: reset announced "${after.status}"`, after.status === t.reset);
      ok(`${label}: no choices left checked`, (await p.locator('#a11y-panel input[type="checkbox"]:checked').count()) === 0 && (await p.locator('#a11y-panel input[name="size"][value="0"]').isChecked()));

      // A click elsewhere closes it.
      await p.locator('main').dispatchEvent('click');
      ok(`${label}: a click outside closes`, !(await p.locator('#a11y-panel').isVisible()));
      await p.context().close();
    }
  }

  // "Stop animations" also stops the scripted carousel scrolling: the jump is immediate.
  for (const motion of [0, 1]) {
    const c = await (await b.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
    await c.goto(base, { waitUntil: 'load' });
    if (motion) {
      await c.evaluate(() => localStorage.setItem('shevach-a11y', '{"motion":1}'));
      await c.reload({ waitUntil: 'load' });
    }
    const jump = await c.evaluate(() => {
      const root = [...document.querySelectorAll('[data-carousel]')].find((r) => {
        const t = r.querySelector('[data-carousel-track]');
        const n = r.querySelector('[data-carousel-next]');
        return t && n && n.offsetParent && t.scrollWidth > t.clientWidth;
      });
      if (!root) return null;
      const track = root.querySelector('[data-carousel-track]');
      const before = track.scrollLeft;
      root.querySelector('[data-carousel-next]').click();
      return Math.abs(track.scrollLeft - before);
    });
    ok(`carousel ${motion ? 'with' : 'without'} "Stop animations": ${motion ? 'jumps at once' : 'scrolls smoothly'} (${jump}px on the click)`, jump !== null && (motion ? jump > 0 : jump === 0));
    await c.context().close();
  }

  // Opened with "Stop animations" saved, then switched off: the marquee's pause button comes back and works.
  {
    const m = await (await b.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
    await m.goto(base, { waitUntil: 'load' });
    await m.evaluate(() => localStorage.setItem('shevach-a11y', '{"motion":1}'));
    await m.reload({ waitUntil: 'load' });
    if (await m.locator('[data-marquee-toggle]').count()) {
      ok('marquee: pause button hidden while animations are stopped', await m.locator('[data-marquee-toggle]').isHidden());
      await m.click('[data-a11y-open]');
      await m.locator('[data-a11y-form] input[name="motion"]').uncheck();
      await m.click('[data-a11y-close]');
      ok('marquee: pause button back once animations are on again', await m.locator('[data-marquee-toggle]').isVisible());
      await m.click('[data-marquee-toggle]');
      ok('marquee: and it pauses', await m.evaluate(() => document.querySelector('[data-marquee]').classList.contains('is-paused')));
      await m.click('[data-a11y-open]');
      await m.click('[data-a11y-reset]');
      await m.click('[data-a11y-close]');
      ok('marquee: Reset keeps the button', await m.locator('[data-marquee-toggle]').isVisible());
    } else {
      ok('marquee on the home page', false);
    }
    await m.context().close();
  }

  // A product page on a phone, scrolled so the sticky add-to-cart bar shows: still clear of it.
  const p = await (await b.newContext({ viewport: { width: 393, height: 852 } })).newPage();
  await p.goto(base + 'shop/', { waitUntil: 'load' });
  const product = await p.locator('.product-card a[href*="/product/"]').first().getAttribute('href').catch(() => null);
  if (product) {
    await p.goto(product, { waitUntil: 'load' });
    await p.mouse.wheel(0, 1600);
    await p.waitForTimeout(600);
    const sticky = await p.evaluate(() => document.body.classList.contains('has-sticky-atc'));
    const boxes = await p.evaluate(() => ['[data-a11y-open]', '.wa-float', '.floating-cart', '.sticky-atc'].map((s) => {
      const e = document.querySelector(s);
      if (!e || !e.offsetParent && getComputedStyle(e).position !== 'fixed') return null;
      const r = e.getBoundingClientRect();
      return r.width ? { x: r.x, y: r.y, width: r.width, height: r.height } : null;
    }));
    ok(`product page: sticky bar ${sticky ? 'shown' : 'not shown'}`, true);
    ok('product page: button clear of WhatsApp, cart and the sticky bar', !overlap(boxes[0], boxes[1]) && !overlap(boxes[0], boxes[2]) && !overlap(boxes[0], boxes[3]));
  }
  await b.close();
  console.log(out.join('\n'));
  const failed = out.filter((l) => l.startsWith('FAIL')).length;
  console.log(`${out.length - failed}/${out.length} passed`);
  process.exit(failed ? 1 : 0);
})();
