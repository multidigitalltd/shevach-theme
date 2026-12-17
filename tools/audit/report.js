/**
 * Judge the runtime audit: browser results + server probe log + PHP debug log.
 * Prints PASS / FAIL / NOTE lines and writes a Markdown table.
 *
 * Usage: node tools/audit/report.js <results.json> <probe.jsonl> <debug-new.log> <report.md>
 * Exit code 1 when a FAIL check fails.
 */
const fs = require('fs');

const [, , resultsFile, probeFile, debugFile, mdFile] = process.argv;
const results = JSON.parse(fs.readFileSync(resultsFile, 'utf8'));
const probe = fs.existsSync(probeFile)
  ? fs.readFileSync(probeFile, 'utf8').trim().split('\n').filter(Boolean).map((l) => JSON.parse(l))
  : [];
const debugLog = fs.existsSync(debugFile) ? fs.readFileSync(debugFile, 'utf8') : '';

let pass = 0; let fail = 0; let notes = 0;
const ok = (m) => { pass++; console.log('PASS  ' + m); };
const bad = (m, d) => { fail++; console.log('FAIL  ' + m + (d ? '\n      ' + d : '')); };
const noteList = [];
const note = (m, d) => { notes++; noteList.push(m); console.log('NOTE  ' + m + (d ? '\n      ' + d : '')); };
const check = (cond, m, d) => (cond ? ok(m) : bad(m, d));

const label = (r) => `${r.lang.toUpperCase()} ${r.name}`;
const decode = (u) => { try { return decodeURI(u); } catch (e) { return u; } };
const pathOf = (u) => decode(new URL(u).pathname);
const WOO_JQ = ['cart', 'checkout', 'account']; // WooCommerce's own scripts (jQuery) run there.

console.log('== Pages (' + results.length + ')');
for (const r of results) {
  const L = label(r);
  if (r.fatal) { bad(`${L}: page failed to load`, r.fatal); continue; }
  const expect = r.kind === '404' ? 404 : 200;
  check(r.status === expect, `${L}: HTTP ${r.status}`, `expected ${expect}`);
  check(r.consoleErrors.length === 0, `${L}: no console or page errors`, r.consoleErrors.join(' | '));
  check(r.h1 === 1, `${L}: exactly one H1 (${r.h1})`);
  if (r.headingSkips) note(`${L}: heading levels skip ${r.headingSkips}×`);
  const wantLang = r.lang === 'he' ? 'he-IL' : 'en-US';
  const wantDir = r.lang === 'he' ? 'rtl' : 'ltr';
  check(r.htmlLang === wantLang && r.dir === wantDir, `${L}: lang="${r.htmlLang}" dir="${r.dir}"`, `expected ${wantLang} ${wantDir}`);
  check(r.main === 1 && r.skipLink, `${L}: one <main> and a skip link`);
  check(r.dupIds.length === 0, `${L}: no duplicate ids`, r.dupIds.join(', '));
  check(r.autoplay === 0, `${L}: no autoplay media`);
  check(!!r.title, `${L}: <title> set`);

  // Caching: anonymous public pages must be cacheable (no cookies); cart/checkout/account must not be.
  if (r.kind === 'public' || r.kind === '404') {
    check(!r.headers.setCookie, `${L}: no Set-Cookie (page cache friendly)`, r.headers.setCookie.slice(0, 160));
    // WordPress itself sends no-cache with every 404.
    if (r.kind === 'public') check(!/no-store|no-cache|private/i.test(r.headers.cacheControl), `${L}: cacheable Cache-Control`, r.headers.cacheControl);
  } else {
    check(/no-store|no-cache/i.test(r.headers.cacheControl), `${L}: not cacheable (${r.headers.cacheControl || 'none'})`);
  }

  // Scripts: deferred; jQuery only on WooCommerce's own cart/checkout/account pages.
  const blocking = r.scripts.filter((s) => !s.defer);
  if (WOO_JQ.includes(r.kind)) {
    if (blocking.length) note(`${L}: ${blocking.length} scripts without defer (WooCommerce)`, blocking.map((s) => s.src).join(' '));
  } else {
    check(blocking.length === 0, `${L}: all scripts deferred (${r.scripts.length})`, blocking.map((s) => s.src).join(' '));
    check(!r.jquery, `${L}: no jQuery`);
  }

  // Images.
  const noAlt = r.imgs.filter((i) => !i.alt);
  check(noAlt.length === 0, `${L}: every image has alt (${r.imgs.length})`, noAlt.map((i) => i.src).join(' '));
  const eager = r.imgs.filter((i) => i.below && i.visible && !i.lazy);
  if (eager.length) note(`${L}: ${eager.length} images below the fold without lazy loading`, eager.map((i) => i.src).slice(0, 4).join(' '));
  const unsized = r.imgs.filter((i) => i.visible && !i.size && !i.svg);
  if (unsized.length) note(`${L}: ${unsized.length} images without width/height`, unsized.map((i) => i.src).slice(0, 4).join(' '));
  const raster = r.imgs.filter((i) => i.visible && !i.svg);
  const notWebp = raster.filter((i) => !i.webp);
  if (raster.length && notWebp.length) note(`${L}: ${notWebp.length}/${raster.length} images not WebP/AVIF (media library; converted on live by the image optimiser)`);
  for (const f of r.iframes) check(f.lazy && f.title, `${L}: iframe lazy + title`, f.src);

  // SEO.
  if (r.kind === 'public') {
    const archive = /shop|category|search/.test(r.name);
    if (archive && !r.canonical) note(`${L}: no canonical (WordPress prints it on single pages only; Yoast adds it on live)`);
    else check(!!r.canonical, `${L}: canonical link`, r.canonical);
    const hreflang = r.hreflang.includes('he') && r.hreflang.includes('en') && r.hreflang.includes('x-default');
    if (r.name === 'search' && !hreflang) note(`${L}: no hreflang on search results (not indexed)`);
    else check(hreflang, `${L}: hreflang en/he/x-default`, r.hreflang.join(','));
    if (/product \(/.test(r.name)) check(r.jsonld.some((t) => /Product/.test(t)), `${L}: Product schema (JSON-LD)`, r.jsonld.join(','));
    if (/product \(|category|shop/.test(r.name)) {
      if (!r.jsonld.some((t) => /BreadcrumbList/.test(t))) note(`${L}: no BreadcrumbList schema (Yoast adds it on live)`);
    }
    if (!r.description) { notes++; noteList.push(`${L}: no meta description (Yoast adds it on live)`); }
  }
  if (r.kind === 'cart' || r.kind === 'checkout' || r.kind === 'account') {
    check(/noindex/.test(r.robots), `${L}: noindex`, r.robots);
  }
}

console.log('== Server (probe: queries, PHP errors)');
const ours = (e) => /themes\/shevach-theme|plugins\/shevach-core/.test(e.file);
const byUri = {};
for (const p of probe) {
  if (p.method !== 'GET') continue;
  byUri[p.uri] = p;
}
const pageProbes = results.map((r) => {
  const u = new URL(r.url);
  return { r, p: byUri[u.pathname + u.search] };
});
for (const { r, p } of pageProbes) {
  if (!p) { note(`${label(r)}: no probe record`); continue; }
  r.queries = p.queries; r.ours = p.ours; r.ms = p.ms; r.mem = p.mem_mb;
  const mine = p.errors.filter(ours);
  check(mine.length === 0, `${label(r)}: no PHP notices from theme/plugin`, mine.map((e) => `${e.msg} ${e.file}:${e.line}`).join(' | '));
  const theirs = p.errors.filter((e) => !ours(e));
  if (theirs.length) note(`${label(r)}: ${theirs.length} PHP notices from core/plugins`, theirs.slice(0, 2).map((e) => `${e.msg.slice(0, 100)} ${e.file}`).join(' | '));
  const repeatedOurs = p.repeated.filter((q) => /shevach/i.test(q.caller));
  check(repeatedOurs.length === 0, `${label(r)}: no repeated queries from theme/plugin (N+1)`, repeatedOurs.map((q) => `${q.n}× ${q.sql.slice(0, 90)} <- ${q.caller.slice(-120)}`).join(' | '));
}
const allErrors = probe.flatMap((p) => p.errors.filter(ours).map((e) => `${p.uri}: ${e.msg} ${e.file}:${e.line}`));
check(allErrors.length === 0, `all ${probe.length} requests (pages + AJAX/REST): no PHP notices from theme/plugin`, [...new Set(allErrors)].slice(0, 5).join(' | '));
const fatal = /PHP (Fatal|Parse) error/.test(debugLog);
check(!fatal, 'debug.log: no fatal errors during the audit');
const logOurs = debugLog.split('\n').filter((l) => /shevach-(theme|core)/.test(l) && /PHP (Warning|Notice|Deprecated|Fatal)/.test(l));
check(logOurs.length === 0, 'debug.log: nothing from theme/plugin', logOurs.slice(0, 3).join(' | '));

// Markdown table.
const rows = results.filter((r) => !r.fatal).map((r) => `| ${r.lang.toUpperCase()} | ${r.name} | ${r.status} | ${r.h1} | ${r.scripts.length} | ${r.styles.length} | ${r.requests} | ${r.kb} | ${r.queries ?? '?'} | ${r.ours ?? '?'} | ${r.ms ?? '?'} |`);
const md = ['| Lang | Page | HTTP | H1 | Scripts | CSS | Requests | KB | DB queries | Ours | Server ms |',
  '|---|---|---|---|---|---|---|---|---|---|---|', ...rows].join('\n');
// Notes grouped by what they say (the page label before ':' removed, numbers kept apart).
const groups = new Map();
for (const n of noteList) {
  const i = n.indexOf(': ');
  const key = (i > 0 ? n.slice(i + 2) : n).replace(/^\d+(\/\d+)? /, '');
  const g = groups.get(key) || [];
  g.push(i > 0 ? n.slice(0, i) : '');
  groups.set(key, g);
}
const noteMd = [...groups].map(([text, pages]) => `- ${text} — ${pages.length}× (${pages.slice(0, 6).join(', ')}${pages.length > 6 ? ', …' : ''})`);
fs.writeFileSync(mdFile, md + `\n\n**${pass} passed, ${fail} failed, ${notes} notes.**\n\nNotes:\n\n` + noteMd.join('\n') + '\n');

console.log(`\nruntime: ${pass} passed, ${fail} failed, ${notes} notes`);
process.exit(fail ? 1 : 0);
