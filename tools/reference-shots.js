/**
 * Capture full-page reference screenshots of a site (desktop + mobile).
 * Usage: node tools/reference-shots.js BASE_URL OUT_DIR [pages.json]
 * pages.json: [{ "name": "home", "path": "/" }, ...]
 */
const { chromium, devices } = require('playwright');
const fs = require('fs');
const path = require('path');

const [base, outDir, pagesFile] = process.argv.slice(2);
const only = process.env.ONLY ? process.env.ONLY.split(',') : null;
const pages = JSON.parse(fs.readFileSync(pagesFile || path.join(__dirname, 'pages.json'), 'utf8'))
  .filter((p) => !only || only.includes(p.name));
const views = {
  desktop: { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 },
  mobile: { ...devices['Pixel 5'], deviceScaleFactor: 1 },
};

(async () => {
  fs.mkdirSync(outDir, { recursive: true });
  const browser = await chromium.launch();
  for (const [view, opts] of Object.entries(views)) {
    const ctx = await browser.newContext(opts);
    const page = await ctx.newPage();
    for (const p of pages) {
      try {
        await page.goto(base + p.path, { waitUntil: 'domcontentloaded', timeout: 60000 });
        await page.waitForLoadState('load', { timeout: 30000 }).catch(() => {});
        // Scroll through the page so lazy images load.
        await page.evaluate(async () => {
          for (let y = 0; y < document.body.scrollHeight; y += 600) {
            window.scrollTo(0, y);
            await new Promise((r) => setTimeout(r, 120));
          }
          window.scrollTo(0, 0);
        });
        // Park the mouse away from hover menus (the top-left corner opens the category menu).
        await page.mouse.move(opts.viewport.width - 5, opts.viewport.height - 5);
        await page.waitForTimeout(1200);
        const file = path.join(outDir, `${p.name}-${view}.jpg`);
        await page.screenshot({ path: file, fullPage: true, type: 'jpeg', quality: 70 });
        console.log('ok', view, p.name, page.url());
      } catch (e) {
        console.log('fail', view, p.name, e.message.split('\n')[0]);
      }
    }
    await ctx.close();
  }
  await browser.close();
})();
