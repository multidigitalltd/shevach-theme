/**
 * Build theme assets: bundle + minify CSS (lightningcss) and JS (esbuild).
 *
 * Every file directly in assets/src/css/ or assets/src/js/ (not starting with "_")
 * becomes one bundle in assets/dist/. Partials start with "_" and are @import-ed.
 *
 * Usage: node tools/build.mjs [--watch]
 */
import { bundle, browserslistToTargets } from 'lightningcss';
import browserslist from 'browserslist';
import * as esbuild from 'esbuild';
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(path.dirname(new URL(import.meta.url).pathname), '..');
const theme = path.join(root, 'theme/shevach-theme/assets');
const src = path.join(theme, 'src');
const dist = path.join(theme, 'dist');
const targets = browserslistToTargets(browserslist(null, { path: root }));
const entries = (dir, ext) =>
  fs.existsSync(dir) ? fs.readdirSync(dir).filter((f) => f.endsWith(ext) && !f.startsWith('_')) : [];

function buildCss() {
  fs.mkdirSync(path.join(dist, 'css'), { recursive: true });
  for (const file of entries(path.join(src, 'css'), '.css')) {
    const { code } = bundle({ filename: path.join(src, 'css', file), minify: true, targets });
    fs.writeFileSync(path.join(dist, 'css', file), code);
    console.log(`css  ${file.padEnd(16)} ${(code.length / 1024).toFixed(1)} KB`);
  }
}

async function buildJs() {
  const files = entries(path.join(src, 'js'), '.js').map((f) => path.join(src, 'js', f));
  if (!files.length) return;
  const result = await esbuild.build({
    entryPoints: files,
    outdir: path.join(dist, 'js'),
    bundle: true,
    minify: true,
    format: 'iife',
    target: ['es2019'],
    metafile: true,
    legalComments: 'none',
    drop: ['console', 'debugger'],
  });
  for (const [out, meta] of Object.entries(result.metafile.outputs)) {
    console.log(`js   ${path.basename(out).padEnd(16)} ${(meta.bytes / 1024).toFixed(1)} KB`);
  }
}

await buildJs();
buildCss();

if (process.argv.includes('--watch')) {
  let timer;
  fs.watch(src, { recursive: true }, () => {
    clearTimeout(timer);
    timer = setTimeout(() => buildJs().then(buildCss).catch((e) => console.error(e.message)), 150);
  });
  console.log('watching…');
}
