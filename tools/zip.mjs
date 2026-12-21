/**
 * Package the theme as one installable zip in dist/: everything is in it (the store
 * features and the English/Hebrew engine live in theme/shevach-theme/core). Sources
 * (assets/src) and dev files are left out; run `npm run build` first.
 *
 * Usage: node tools/zip.mjs
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(path.dirname(new URL(import.meta.url).pathname), '..');
const out = path.join(root, 'dist');
fs.mkdirSync(out, { recursive: true });

const slug = 'shevach-theme';
const ver = fs.readFileSync(path.join(root, 'theme', slug, 'style.css'), 'utf8').match(/Version:\s*([\d.]+)/)[1];
const fnVer = fs.readFileSync(path.join(root, 'theme', slug, 'functions.php'), 'utf8').match(/SHEVACH_THEME_VERSION', '([\d.]+)'/)[1];
if (ver !== fnVer) {
  console.error(`style.css ${ver} and functions.php ${fnVer} versions differ: bump both.`);
  process.exit(1);
}

const zip = path.join(out, `${slug}-${ver}.zip`);
fs.rmSync(zip, { force: true });
execFileSync('zip', ['-rq', zip, slug, '-x', `${slug}/assets/src/*`, '-x', '*.DS_Store', '-x', '*.map'], { cwd: path.join(root, 'theme'), stdio: 'inherit' });
console.log(`${path.relative(root, zip)}  ${(fs.statSync(zip).size / 1024).toFixed(1)} KB`);
