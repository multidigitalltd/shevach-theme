#!/usr/bin/env node
/**
 * Lighthouse matrix: every page type from pages.php, mobile + desktop, judged against the
 * standard (performance mobile >= 90, desktop >= 95; accessibility >= 95; LCP < 2.5s; CLS < 0.1).
 *
 * Usage: node lighthouse.js pages.json out-dir report.md
 * Env:   LIGHTHOUSE (CLI command, default "npx --yes lighthouse@12"), CHROME_PATH.
 * Cart / checkout pages run on a browser profile that has the product in the cart.
 */
const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');
const { chromium } = require('playwright');

const [pagesFile, outDir, reportFile] = process.argv.slice(2);
const pages = JSON.parse(fs.readFileSync(pagesFile, 'utf8'));
const LH = process.env.LIGHTHOUSE || 'npx --yes lighthouse@12';
const ONLY = process.env.LH_ONLY ? new RegExp(process.env.LH_ONLY) : null;
fs.mkdirSync(outDir, { recursive: true });

const TARGET = { mobile: 90, desktop: 95 };
const shell = (s) => `'${String(s).replace(/'/g, `'\\''`)}'`;

// A browser profile with the product in the cart (cookies set by WooCommerce itself, as for a
// shopper). Lighthouse then runs on that profile without clearing storage. A fixed Cookie
// header does not work: WooCommerce rotates the session and the checkout reports it expired.
async function cartProfile(url, productId) {
  const origin = new URL(url).origin;
  const dir = fs.mkdtempSync(path.join(outDir, 'profile-'));
  const ctx = await chromium.launchPersistentContext(dir, { headless: true, executablePath: process.env.CHROME_PATH || undefined });
  const page = await ctx.newPage();
  await page.goto(`${origin}/?add-to-cart=${productId}`);
  await page.goto(url); // shows (and clears) the "added to cart" notice
  await ctx.close();
  return dir;
}

function runLighthouse(url, form, file, profile) {
  const flags = ['--headless=new', '--no-sandbox'];
  if (profile) flags.push(`--user-data-dir=${profile}`);
  const args = [
    shell(url),
    '--quiet',
    '--output=json',
    `--output-path=${shell(file)}`,
    '--only-categories=performance,accessibility,best-practices,seo',
    `--chrome-flags=${shell(flags.join(' '))}`,
  ];
  if (form === 'desktop') args.push('--preset=desktop');
  if (profile) args.push('--disable-storage-reset');
  execSync(`${LH} ${args.join(' ')}`, { stdio: ['ignore', 'ignore', 'inherit'], timeout: 180000 });
}

(async () => {
  const rows = [];
  let pass = 0;
  let fail = 0;
  const lines = [];
  const judge = (ok, label) => {
    if (ok) pass++;
    else fail++;
    lines.push(`${ok ? 'PASS' : 'FAIL'}  ${label}`);
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${label}`);
  };

  for (const page of pages) {
    const label = `${page.lang.toUpperCase()} ${page.name}`;
    if (ONLY && !ONLY.test(label)) continue;
    // Lighthouse stops on a non-2xx document, so the 404 page cannot be scored (correct status).
    if (page.kind === '404') continue;
    for (const form of ['mobile', 'desktop']) {
      const slug = `${page.lang}-${page.name}-${form}`.replace(/[^a-z0-9]+/gi, '-').toLowerCase();
      const file = path.join(outDir, `${slug}.json`);
      const profile = page.addToCart ? await cartProfile(page.url, page.addToCart) : '';
      try {
        runLighthouse(page.url, form, file, profile);
      } catch (e) {
        judge(false, `${label} ${form}: Lighthouse did not finish (${e.message.split('\n')[0]})`);
        continue;
      }
      if (profile) fs.rmSync(profile, { recursive: true, force: true });
      const lhr = JSON.parse(fs.readFileSync(file, 'utf8'));
      const score = (k) => Math.round((lhr.categories[k]?.score ?? 0) * 100);
      const num = (k) => lhr.audits[k]?.numericValue ?? 0;
      const r = {
        label,
        form,
        kind: page.kind,
        perf: score('performance'),
        a11y: score('accessibility'),
        bp: score('best-practices'),
        seo: score('seo'),
        lcp: num('largest-contentful-paint') / 1000,
        tbt: num('total-blocking-time'),
        cls: num('cumulative-layout-shift'),
        req: lhr.audits['network-requests']?.details?.items?.length ?? 0,
        kb: Math.round(num('total-byte-weight') / 1024),
        a11yFails: Object.values(lhr.audits)
          .filter((a) => lhr.categories.accessibility.auditRefs.some((ref) => ref.id === a.id && ref.weight > 0) && a.score === 0)
          .map((a) => a.id),
      };
      rows.push(r);
      const t = `${label} ${form}`;
      judge(r.perf >= TARGET[form], `${t}: performance ${r.perf} (target ${TARGET[form]})`);
      judge(r.a11y >= 95, `${t}: accessibility ${r.a11y}${r.a11yFails.length ? ' [' + r.a11yFails.join(', ') + ']' : ''}`);
      judge(r.cls < 0.1, `${t}: CLS ${r.cls.toFixed(3)}`);
      judge(r.lcp < 2.5, `${t}: LCP ${r.lcp.toFixed(2)}s`);
      // Cart, checkout, account and search results are noindex on purpose, which Lighthouse SEO penalises.
      if (page.kind === 'public' && page.name !== 'search') judge(r.seo >= 90, `${t}: SEO ${r.seo}`);
    }
  }

  const md = [
    '| Page | Device | Performance | Accessibility | Best practices | SEO | LCP | TBT | CLS | Requests | KB |',
    '|---|---|---|---|---|---|---|---|---|---|---|',
    ...rows.map((r) =>
      `| ${r.label} | ${r.form} | ${r.perf} | ${r.a11y} | ${r.bp} | ${r.seo} | ${r.lcp.toFixed(2)}s | ${Math.round(r.tbt)}ms | ${r.cls.toFixed(3)} | ${r.req} | ${r.kb} |`
    ),
    '',
    `**${pass} passed, ${fail} failed.**`,
    '',
    '```',
    ...lines.filter((l) => l.startsWith('FAIL')),
    '```',
  ].join('\n');
  fs.writeFileSync(reportFile, md + '\n');
  console.log(`\nlighthouse: ${pass} passed, ${fail} failed -> ${reportFile}`);
  process.exit(fail ? 1 : 0);
})();
