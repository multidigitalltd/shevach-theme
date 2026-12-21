/**
 * Runtime audit of every page type, as an anonymous visitor (Playwright, real browser).
 *
 * Per page: response headers (cookies, caching), console/page errors, one H1, lang/dir,
 * canonical/hreflang/robots/JSON-LD, scripts (defer, no jQuery outside WooCommerce's own
 * cart/checkout/account pages), stylesheets, images (alt, size, lazy below the fold), iframes,
 * autoplay media, duplicate ids, skip link, request count and transfer size.
 *
 * Usage: node tools/audit/runtime.js <pages.json> <out.json>
 *   pages.json: [{ "name": "...", "url": "...", "kind": "public|cart|checkout|account|404", "lang": "en|he" }]
 */
const fs = require('fs');
const { chromium } = require('playwright');

const [, , pagesFile, outFile] = process.argv;
const pages = JSON.parse(fs.readFileSync(pagesFile, 'utf8'));
const BASE = new URL(pages[0].url).origin;

async function auditPage(browser, page, setup) {
  const context = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const tab = await context.newPage();
  const consoleErrors = [];
  const requests = [];
  tab.on('console', (m) => {
    if (m.type() !== 'error') return;
    const where = (m.location() || {}).url || '';
    // Resources from other hosts are blocked in this sandbox; the 404 page itself logs its status.
    if (/Failed to load resource/.test(m.text()) && (!where.startsWith(BASE) || where === tab.url())) return;
    consoleErrors.push(m.text() + (where ? ' @ ' + where : ''));
  });
  tab.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));
  tab.on('requestfinished', async (r) => {
    const size = await r.sizes().then((s) => s.responseBodySize + s.responseHeadersSize).catch(() => 0);
    requests.push({ url: r.url(), type: r.resourceType(), size });
  });
  tab.on('requestfailed', (r) => {
    // External hosts are blocked in this sandbox (e.g. video thumbnails): not a site error.
    if (r.url().startsWith(BASE)) consoleErrors.push('requestfailed: ' + r.url());
  });
  if (setup) await setup(tab);
  const response = await tab.goto(page.url, { waitUntil: 'load' });
  await tab.waitForTimeout(400);
  const headers = response ? await response.allHeaders() : {};
  const status = response ? response.status() : 0;

  const dom = await tab.evaluate(() => {
    const q = (s) => Array.from(document.querySelectorAll(s));
    const vh = window.innerHeight;
    const imgs = q('img').map((img) => {
      const r = img.getBoundingClientRect();
      return {
        src: (img.currentSrc || img.src || '').slice(-80),
        alt: img.hasAttribute('alt'),
        size: img.hasAttribute('width') && img.hasAttribute('height'),
        lazy: img.loading === 'lazy',
        below: r.top > vh * 1.2,
        visible: r.width > 0 && r.height > 0,
        webp: /\.(webp|avif)(\?|$)/i.test(img.currentSrc || img.src || '') || (img.currentSrc || '').startsWith('data:'),
        svg: /\.svg(\?|$)/i.test(img.currentSrc || img.src || ''),
      };
    });
    const ids = q('[id]').map((e) => e.id);
    const dupIds = [...new Set(ids.filter((id, i) => ids.indexOf(id) !== i))];
    const ld = q('script[type="application/ld+json"]').flatMap((s) => {
      try {
        const data = JSON.parse(s.textContent);
        const items = Array.isArray(data) ? data : (data['@graph'] || [data]);
        return items.map((i) => [].concat(i['@type'] || []).join('/'));
      } catch (e) { return ['INVALID']; }
    });
    const headings = q('h1,h2,h3,h4,h5,h6').filter((h) => h.offsetParent !== null || h.closest('.screen-reader-text, .sr-only'))
      .map((h) => Number(h.tagName[1]));
    let skips = 0;
    for (let i = 1; i < headings.length; i++) if (headings[i] > headings[i - 1] + 1) skips++;
    return {
      htmlLang: document.documentElement.lang,
      dir: document.documentElement.dir || 'ltr',
      title: document.title,
      h1: q('h1').length,
      headingSkips: skips,
      description: !!document.querySelector('meta[name="description"]'),
      canonical: (document.querySelector('link[rel="canonical"]') || {}).href || '',
      hreflang: q('link[rel="alternate"][hreflang]').map((l) => l.hreflang),
      robots: (document.querySelector('meta[name="robots"]') || {}).content || '',
      og: !!document.querySelector('meta[property="og:title"]'),
      jsonld: ld,
      scripts: q('script[src]').map((s) => ({ src: s.src.replace(location.origin, ''), defer: s.defer || s.async || s.type === 'module' })),
      inlineScripts: q('script:not([src])').filter((s) => !s.type || s.type === 'text/javascript').length,
      styles: q('link[rel="stylesheet"]').map((l) => l.href.replace(location.origin, '')),
      jquery: typeof window.jQuery !== 'undefined',
      imgs,
      iframes: q('iframe').map((f) => ({ src: f.src.slice(0, 80), lazy: f.loading === 'lazy', title: !!f.title })),
      autoplay: q('video[autoplay], audio[autoplay]').length,
      dupIds,
      skipLink: !!document.querySelector('a[href="#main"], a[href="#content"], .skip-link'),
      main: q('main').length,
    };
  });
  await context.close();
  const own = requests.filter((r) => r.url.startsWith(BASE));
  return {
    ...page,
    status,
    headers: {
      setCookie: headers['set-cookie'] || '',
      cacheControl: headers['cache-control'] || '',
      contentType: headers['content-type'] || '',
      xRobots: headers['x-robots-tag'] || '',
    },
    consoleErrors,
    requests: own.length,
    externalRequests: requests.length - own.length,
    kb: Math.round(own.reduce((a, r) => a + r.size, 0) / 1024),
    ...dom,
  };
}

(async () => {
  const browser = await chromium.launch();
  const results = [];
  for (const page of pages) {
    let setup = null;
    if (page.addToCart) {
      // Put a product in the cart first (cart and checkout with content).
      setup = async (tab) => {
        await tab.goto(`${BASE}/?add-to-cart=${page.addToCart}`, { waitUntil: 'load' });
      };
    }
    try {
      results.push(await auditPage(browser, page, setup));
      process.stdout.write('.');
    } catch (e) {
      results.push({ ...page, fatal: e.message });
      process.stdout.write('x');
    }
  }
  await browser.close();
  fs.writeFileSync(outFile, JSON.stringify(results, null, 1));
  process.stdout.write('\n');
})();
