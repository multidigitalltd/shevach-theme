/**
 * Package the theme as one installable zip in dist/, with the Shevach Core plugin inside
 * (shevach-theme/bundled/shevach-core): the theme installs and activates it
 * (theme/shevach-theme/inc/bundled-core.php). The plugin's own zip is built too, for a
 * manual install. Sources (assets/src) and dev files are left out; run `npm run build` first.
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

const exclude = (slug) => ['-x', `${slug}/assets/src/*`, '-x', '*.DS_Store', '-x', '*.map'];
const [theme, plugin] = packages;
if (theme.ver !== plugin.ver) {
  console.error(`Theme ${theme.ver} and plugin ${plugin.ver} versions differ: bump both.`);
  process.exit(1);
}

// The plugin on its own (manual install, or a site that must not let the theme write files).
const pluginZip = path.join(out, `${plugin.slug}-${plugin.ver}.zip`);
fs.rmSync(pluginZip, { force: true });
execFileSync('zip', ['-rq', pluginZip, plugin.slug, ...exclude(plugin.slug)], { cwd: path.join(root, plugin.dir), stdio: 'inherit' });

// The theme, with the plugin inside: staged in a temporary folder.
const stage = fs.mkdtempSync(path.join(out, '.stage-'));
try {
  fs.cpSync(path.join(root, theme.dir, theme.slug), path.join(stage, theme.slug), { recursive: true, dereference: true });
  fs.rmSync(path.join(stage, theme.slug, 'bundled'), { recursive: true, force: true });
  fs.cpSync(path.join(root, plugin.dir, plugin.slug), path.join(stage, theme.slug, 'bundled', plugin.slug), { recursive: true, dereference: true });
  const themeZip = path.join(out, `${theme.slug}-${theme.ver}.zip`);
  fs.rmSync(themeZip, { force: true });
  execFileSync('zip', ['-rq', themeZip, theme.slug, ...exclude(theme.slug), '-x', `${theme.slug}/bundled/${plugin.slug}/assets/src/*`], { cwd: stage, stdio: 'inherit' });
  console.log(`${path.relative(root, themeZip)}  ${(fs.statSync(themeZip).size / 1024).toFixed(1)} KB  (theme + Shevach Core: the one to upload)`);
} finally {
  fs.rmSync(stage, { recursive: true, force: true });
}
console.log(`${path.relative(root, pluginZip)}  ${(fs.statSync(pluginZip).size / 1024).toFixed(1)} KB  (plugin alone, only for a manual install)`);
