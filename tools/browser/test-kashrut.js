const { chromium } = require('playwright');
const axe = require('axe-core');
/**
 * The kashrut logos on a product page in a real browser (core/includes/store/class-kashrut.php):
 * the box is visible, every logo loaded and has its name as alt text, the list is named by its
 * title, axe finds nothing. Run by tools/test-kashrut.sh, which sets the product's meta first.
 * Usage: node tools/browser/test-kashrut.js <product url> <lang> <expected alt texts, "|" separated>
 */
const [url, lang, expected] = process.argv.slice(2);
const AXE = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
(async () => {
  const b = await chromium.launch();
  const out = [];
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  for (const width of [1440, 393]) {
    const label = `${lang.toUpperCase()} ${width}`;
    const p = await (await b.newContext({ viewport: { width, height: 900 } })).newPage();
    await p.goto(url, { waitUntil: 'load' });
    // The logos are lazy: on a phone they sit below the fold until scrolled to.
    await p.locator('.kashrut').scrollIntoViewIfNeeded().catch(() => {});
    await p.waitForFunction(() => [...document.querySelectorAll('.kashrut img')].every((i) => i.complete && i.naturalWidth > 0), null, { timeout: 10000 }).catch(() => {});
    const box = await p.evaluate(() => {
      const el = document.querySelector('.kashrut');
      if (!el) return null;
      const list = el.querySelector('ul');
      const title = document.getElementById(list.getAttribute('aria-labelledby'));
      return {
        shown: el.offsetParent !== null,
        title: title ? title.textContent.trim() : '',
        alts: [...el.querySelectorAll('img')].map((i) => i.alt),
        loaded: [...el.querySelectorAll('img')].every((i) => i.complete && i.naturalWidth > 0),
        height: Math.round(el.querySelector('img')?.getBoundingClientRect().height || 0),
      };
    });
    ok(`${label}: kashrut box shown`, !!box && box.shown);
    if (!box) continue;
    ok(`${label}: list named "${box.title}"`, box.title === (lang === 'he' ? 'כשרות' : 'Kashrut'));
    ok(`${label}: alt texts ${box.alts.join(', ')}`, box.alts.join('|') === expected);
    ok(`${label}: logos loaded (${box.height}px high)`, box.loaded && box.height > 30 && box.height <= 64);
    await p.addScriptTag({ content: axe.source });
    const res = await p.evaluate(async (tags) => (await axe.run(document.querySelector('.kashrut'), { runOnly: tags })).violations.map((v) => `${v.id} (${v.impact})`), AXE);
    ok(`${label}: axe 0 violations ${res.join(', ')}`, res.length === 0);
  }
  await b.close();
  console.log(out.join('\n'));
  const failed = out.filter((l) => l.startsWith('FAIL')).length;
  console.log(`${out.length - failed}/${out.length} passed`);
  process.exit(failed ? 1 : 0);
})();
