const { chromium } = require('playwright');
const axe = require('axe-core');
/**
 * Phase 6 content pages in a real browser (EN/HE, desktop/mobile): About (artwork), Contact page
 * (form with message and marketing opt-in, opening hours, details), accessibility statement,
 * privacy policy (Hebrew text marked lang="he" on the English site), promotions, delivery (area search,
 * also without JavaScript) and the 404 page (category carousel). One h1, language and direction, no sideways scroll, axe on every page.
 * Needs the Hebrew site open and tools/seed/seed-content.php. Usage: node tools/browser/test-content.js [base]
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

  // Hebrew URLs come from each page's hreflang link, as visitors would follow them.
  const probe = await b.newPage();
  const urls = { en: { about: '/about-us/', contact: '/contact-us/', a11y: '/accessibility/', privacy: '/privacy-policy/', promo: '/promotions/', delivery: '/delivery/' }, he: {} };
  for (const [k, path] of Object.entries(urls.en)) {
    urls.en[k] = base + path;
    await probe.goto(urls.en[k]);
    urls.he[k] = await probe.evaluate(() => document.querySelector('link[hreflang="he"]')?.href || '');
    ok(`HE url for ${k} found`, urls.he[k].includes('/he/'));
  }
  urls.en.missing = base + '/no-such-page-' + Date.now() + '/';
  urls.he.missing = base + '/he/no-such-page-' + Date.now() + '/';
  await probe.close();

  for (const lang of ['en', 'he']) {
    for (const width of [1440, 393]) {
      const label = `${lang.toUpperCase()} ${width}`;
      const errs = [];
      const ctx = await b.newContext({ viewport: { width, height: 900 } });
      const p = await ctx.newPage();
      p.on('pageerror', e => errs.push(e.message));
      p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errs.push(m.text()); });

      for (const key of ['about', 'contact', 'a11y', 'privacy', 'promo', 'delivery', 'missing']) {
        const res = await p.goto(urls[lang][key], { waitUntil: 'load' });
        const info = await p.evaluate(() => ({
          h1: document.querySelectorAll('h1').length,
          lang: document.documentElement.lang,
          dir: document.dir || 'ltr',
          overflow: document.documentElement.scrollWidth - innerWidth,
          bundle: [...document.querySelectorAll('link[rel="stylesheet"]')].map(l => l.href).filter(h => h.includes('/dist/css/')).map(h => h.split('/').pop().split('?')[0]),
        }));
        const l = `${label} ${key}`;
        ok(`${l}: status ${key === 'missing' ? 404 : 200}`, res.status() === (key === 'missing' ? 404 : 200));
        ok(`${l}: one h1`, info.h1 === 1);
        ok(`${l}: lang/dir`, lang === 'he' ? info.lang.startsWith('he') && info.dir === 'rtl' : info.lang.startsWith('en') && info.dir === 'ltr');
        ok(`${l}: no sideways scroll`, info.overflow <= 0);
        ok(`${l}: template bundle`, info.bundle.includes({ missing: 'notfound.css', promo: 'shop.css', delivery: 'delivery.css' }[key] || 'page.css'));

        if (key === 'about') {
          ok(`${l}: artwork is decorative and lazy`, await p.evaluate(() => { const i = document.querySelector('.page-content__art'); return !!i && i.alt === '' && i.loading === 'lazy'; }));
          ok(`${l}: text in the page language`, await p.evaluate((he) => /[\u0590-\u05FF]/.test(document.querySelector('.entry-content').textContent) === he, lang === 'he'));
        }
        if (key === 'contact') {
          const form = '.contact-page .contact-form';
          ok(`${l}: message box labelled`, await p.evaluate((f) => { const t = document.querySelector(f + ' textarea[name="message"]'); return !!t && !!document.querySelector(`label[for="${t.id}"]`); }, form));
          ok(`${l}: email required (no phone field)`, await p.evaluate((f) => document.querySelector(f + ' input[name="email"]').required && !document.querySelector(f + ' input[name="phone"]'), form));
          ok(`${l}: marketing opt-in separate and unticked`, await p.evaluate((f) => { const c = document.querySelector(f + ' input[name="marketing"]'); return !!c && !c.checked && !c.required; }, form));
          ok(`${l}: opening hours listed`, (await p.locator('.contact-page__info li').count()) >= 4);
          ok(`${l}: phone links`, (await p.locator('.contact-page__info a[href^="tel:"]').count()) >= 1);
          // Submit without consent: the browser blocks it and nothing is sent.
          let posted = false;
          p.on('request', r => { if (r.method() === 'POST' && r.url().includes('/shevach/v1/contact')) posted = true; });
          await p.fill(form + ' input[name="name"]', 'Browser Test');
          await p.fill(form + ' input[name="email"]', 'browser-test@example.com');
          await p.fill(form + ' textarea[name="message"]', 'Hello from the content test');
          await p.click(form + ' .contact-form__submit');
          await p.waitForTimeout(300);
          ok(`${l}: consent required before sending`, !posted);
          await p.check(form + ' input[name="consent"]');
          await p.check(form + ' input[name="marketing"]');
          const [resp] = await Promise.all([
            p.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('/shevach/v1/contact'), { timeout: 8000 }).catch(() => null),
            p.click(form + ' .contact-form__submit'),
          ]);
          ok(`${l}: sent through the REST API`, !!resp && resp.status() === 200);
          await p.waitForFunction((f) => document.querySelector(f + ' .contact-form__status').textContent.trim() !== '' && !document.querySelector(f + ' [type="submit"]').disabled, form, { timeout: 5000 }).catch(() => {});
          ok(`${l}: success announced and form reset`, await p.evaluate((f) => { const s = document.querySelector(f + ' .contact-form__status'); return s.getAttribute('role') === 'status' && s.textContent.trim().length > 5 && document.querySelector(f + ' textarea').value === ''; }, form));
          ok(`${l}: footer form untouched`, await p.evaluate(() => document.querySelector('.footer-contact .contact-form__status').textContent.trim() === ''));
        }
        if (key === 'promo') {
          // The local site has nothing on sale: the empty state (the grid is the shop's, tested there).
          const empty = await p.locator('.empty-state').count();
          ok(`${l}: products or the empty state`, empty === 1 || (await p.locator('.products__item').count()) > 0);
          if (empty) {
            ok(`${l}: empty state links to the shop in the same language`, ((await p.getAttribute('.empty-state .button', 'href')) || '').includes('/he/') === (lang === 'he'));
          }
        }
        if (key === 'delivery') {
          const all = await p.locator('#delivery-area-list li').count();
          const shown = () => p.locator('#delivery-area-list li:not([hidden])').count();
          const status = async () => { await p.waitForTimeout(550); return (await p.textContent('#delivery-result')).trim(); };
          ok(`${l}: areas listed`, all >= 10);
          ok(`${l}: search box shown with JS`, await p.isVisible('#delivery-search'));
          await p.fill('#delivery-search', lang === 'he' ? 'רמת' : 'ramat');
          ok(`${l}: partial name filters the list`, (await shown()) === 2);
          ok(`${l}: match count announced`, (await status()).includes('2'));
          await p.fill('#delivery-search', lang === 'he' ? 'בית-וגן' : 'BAYIT  vegan');
          ok(`${l}: case, hyphens and spaces ignored`, (await shown()) === 1);
          ok(`${l}: single match named`, (await status()).includes('Bayit Vegan'));
          await p.fill('#delivery-search', 'Sha’arei');
          ok(`${l}: typographic apostrophe matches`, (await shown()) === 1);
          await p.fill('#delivery-search', 'shaarei');
          ok(`${l}: apostrophe can be left out`, (await shown()) === 1);
          await p.fill('#delivery-search', 'בית\u05BEוגן');
          ok(`${l}: Hebrew maqaf counts as a space`, (await shown()) === 1);
          await p.fill('#delivery-search', 'zzzz');
          ok(`${l}: no match: list empty, contact message`, (await shown()) === 0 && (await status()) === (await p.getAttribute('[data-delivery-check]', 'data-msg-none')));
          await p.fill('#delivery-search', '');
          ok(`${l}: cleared: full list, no message`, (await shown()) === all && (await status()) === '');
          ok(`${l}: prices from the shipping settings`, (await p.locator('.delivery-option').count()) >= 1);
        }
        if (key === 'a11y') {
          const heads = await p.locator('.a11y-statement h2').count();
          ok(`${l}: statement sections`, heads >= 5);
          ok(`${l}: coordinator contact links`, (await p.locator('.a11y-statement__contact a[href^="tel:"]').count()) === 1 && (await p.locator('.a11y-statement__contact a[href^="mailto:"]').count()) === 1);
          ok(`${l}: last updated date`, await p.evaluate(() => /^\d{4}-\d{2}-\d{2}$/.test(document.querySelector('.a11y-statement__updated time')?.getAttribute('datetime') || '')));
          ok(`${l}: statement in the page language`, await p.evaluate((he) => /[\u0590-\u05FF]/.test(document.querySelector('.a11y-statement h2').textContent) === he, lang === 'he'));
          ok(`${l}: store arrangements listed`, (await p.locator('.a11y-statement h2 + ul li').count()) >= 7);
        }
        if (key === 'privacy') {
          const marked = await p.evaluate(() => { const c = document.querySelector('.entry-content'); return [c.getAttribute('lang'), c.getAttribute('dir')]; });
          ok(`${l}: Hebrew text marked ${lang === 'en' ? 'lang="he" dir="rtl"' : 'as page language'}`, lang === 'en' ? marked[0] === 'he' && marked[1] === 'rtl' : marked[0] === null);
          ok(`${l}: numbered sections are headings`, (await p.locator('.entry-content h2').count()) >= 10);
        }
        if (key === 'missing') {
          ok(`${l}: search form`, (await p.locator('.not-found .search-pill input[type="search"]').count()) === 1);
          ok(`${l}: category links in the page language`, await p.evaluate((he) => { const a = [...document.querySelectorAll('.nf-cats__link')]; return a.length >= 4 && a.every(x => x.href.includes('/he/') === he); }, lang === 'he'));
          ok(`${l}: category images decorative`, await p.evaluate(() => [...document.querySelectorAll('.nf-cats__img')].every(i => i.alt === '')));
          if (width > 599) {
            const before = await p.evaluate(() => Math.abs(document.querySelector('.nf-cats__track').scrollLeft));
            ok(`${l}: previous disabled at start`, await p.evaluate(() => document.querySelector('.nf-cats [data-carousel-prev]').disabled));
            await p.click('.nf-cats [data-carousel-next]');
            await p.waitForTimeout(700);
            const after = await p.evaluate(() => Math.abs(document.querySelector('.nf-cats__track').scrollLeft));
            ok(`${l}: next button scrolls the categories`, after > before);
          }
        }
        await audit(p, l);
      }
      ok(`${label}: no JS errors ${errs.join(' | ')}`, errs.length === 0);
      await ctx.close();
    }
  }
  // Without JavaScript: the whole list, no search box that does nothing.
  const nojs = await b.newContext({ javaScriptEnabled: false });
  const np = await nojs.newPage();
  await np.goto(urls.en.delivery);
  ok('no JS delivery: search box hidden', !(await np.isVisible('#delivery-search')));
  ok('no JS delivery: every area visible', (await np.locator('#delivery-area-list li:visible').count()) === (await np.locator('#delivery-area-list li').count()));
  await nojs.close();
  await b.close();
  const failed = out.filter(x => x.startsWith('FAIL'));
  console.log(out.join('\n'));
  console.log(`== ${out.length - failed.length} passed, ${failed.length} failed`);
  process.exit(failed.length ? 1 : 0);
})();
