# Local development setup

Dev-only. Nothing here touches staging or the live site.

## Tooling

```bash
composer install   # PHPCS + WPCS + PHPCompatibilityWP (registers standards via post-install)
npm install        # esbuild + lightningcss
npm run build      # assets/src -> assets/dist (minified)
npm run zip        # dist/shevach-theme-x.y.z.zip + dist/shevach-core-x.y.z.zip
vendor/bin/phpcs   # coding standard check (must be clean before delivery)
```

## Local WordPress (as used in the cloud dev container)

- WordPress 7.2 + WooCommerce 11.3.2, MariaDB, PHP 8.3 built-in server on `http://localhost:8080`.
- Theme and plugin are symlinked from this repo into `wp-content/`.
- `WP_ENVIRONMENT_TYPE=local`, `WP_DEBUG_LOG=true` (log must stay clean).

Seed data comes from the **public** Store API / REST of the live site (no customers, no orders):

```bash
python3 -I tools/fetch_inventory.py DATA_DIR          # products, categories, pages (EN + HE)
python3 -I tools/seed/download_images.py DATA_DIR     # product images
wp eval-file tools/seed/seed.php DATA_DIR             # refuses to run unless environment is "local"
```

`tools/seed/he-map.json` maps English slugs to today's Hebrew slugs (categories and pages). It is also the
cross-check for the WPML migration in phase 7.

## Tests

```bash
tools/test-i18n.sh http://localhost:8080
```
