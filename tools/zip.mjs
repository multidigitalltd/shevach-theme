/**
 * Package the theme and the plugin as installable zips in dist/.
 * Sources (assets/src) and dev files are left out; run `npm run build` first.
 *
 * Usage: node tools/zip.mjs
 */
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(path.dirname(new URL(import.meta.url).pathname), '..');
const out = path.join(root, 'dist');
fs.mkdirSync(out, { recursive: true });

const version = (file, re) => fs.readFileSync(file, 'utf8').match(re)[1];
const packages = [
  { dir: 'theme', slug: 'shevach-theme', ver: version(path.join(root, 'theme/shevach-theme/style.css'), /Version:\s*([\d.]+)/) },
  { dir: 'plugin', slug: 'shevach-core', ver: version(path.join(root, 'plugin/shevach-core/shevach-core.php'), /Version:\s*([\d.]+)/) },
];

for (const p of packages) {
  const zip = path.join(out, `${p.slug}-${p.ver}.zip`);
  fs.rmSync(zip, { force: true });
  execFileSync('zip', ['-rq', zip, p.slug, '-x', `${p.slug}/assets/src/*`, '-x', '*.DS_Store', '-x', '*.map'], {
    cwd: path.join(root, p.dir),
    stdio: 'inherit',
  });
  console.log(`${path.relative(root, zip)}  ${(fs.statSync(zip).size / 1024).toFixed(1)} KB`);
}
