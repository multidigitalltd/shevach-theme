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
- `WP_HTTP_BLOCK_EXTERNAL=true` (no update checks from the container).
- Server: `PHP_CLI_SERVER_WORKERS=6 php -S 127.0.0.1:8080 -t public router.php`. The router gzips text and
  sets cache headers like LiteSpeed/Cloudflare do, so Lighthouse numbers are comparable to production.
- `wp-content/mu-plugins/local-mail-sink.php` writes outgoing mail to `wp-content/mail.log` (local only, not in the repo).

Seed data comes from the **public** Store API / REST of the live site (no customers, no orders):

```bash
python3 -I tools/fetch_inventory.py DATA_DIR          # products, categories, pages (EN + HE)
python3 -I tools/seed/download_images.py DATA_DIR     # product images
wp eval-file tools/seed/seed.php DATA_DIR             # refuses to run unless environment is "local"
```

Homepage content, menus, rail icons and business details (from the live homepage; design images must already be
in `wp-content/uploads` at their live paths):

```bash
wp eval-file tools/seed/seed-home.php
```

Store features (phase 4): the wishlist page (with its Hebrew title and slug) and a sample product label:

```bash
wp eval-file tools/seed/seed-features.php
```

Cart, checkout and account (phase 5): classic shortcode pages as on the live site (cart at `/cart-2/`), their
Hebrew titles and slugs, Israel-only selling, a sample shipping zone, cash on delivery and bank transfer standing in
for PayPlus, and the test coupon `test10`:

```bash
wp eval-file tools/seed/seed-checkout.php
```

Content pages (phase 6): business details for the contact page and the accessibility statement (opening
hours, mobile, store accessibility arrangements, from the live site's public pages), category images and the About
artwork (fetched with curl, since local WordPress blocks outside HTTP), then the clean page content:

```bash
wp eval-file tools/seed/seed-content.php
```

The clean content itself lives in `tools/content/` (`pages.json` + `pages/*.html`) and is applied by
`tools/content/apply-pages.php`, which also runs on staging in phase 7 (on production only with `allow-production`, on launch day). It replaces the
Elementor content of About, Contact, Accessibility and Privacy Policy, sets the Contact page template and the
About artwork, and stores the Hebrew text in the Shevach Core fields. `wp eval-file tools/content/apply-pages.php dry-run` lists what would change (WP-CLI takes no `--flags` after
`eval-file`, so the options are plain words).

`tools/seed/he-map.json` maps English slugs to today's Hebrew slugs (categories and pages). It is also the
cross-check for the WPML migration in phase 7.

## Translations (he_IL)

Theme/plugin UI strings are in English in the code and translated in `.po` files:
`theme/shevach-theme/languages/he_IL.po` and `plugin/shevach-core/languages/shevach-core-he_IL.po`.
After changing strings:

```bash
tools/i18n/build.sh   # .pot -> .po (dictionary in tools/i18n/fill-he.py) -> .mo + .l10n.php
```

## Tests

```bash
tools/test-i18n.sh http://localhost:8080      # language engine (37 checks)
tools/test-contact.sh http://localhost:8080   # contact form: nonce, honeypot, rate limit, message + opt-in, no-JS fallback
tools/test-features.sh http://localhost:8080  # wishlist caching and cookie, WhatsApp link, label saving rules
tools/test-migration.sh http://localhost:8080 # WPML migration round trip: builds a WPML-style copy of the local DB, migrates, verifies, cleans up, restores the DB
tools/test-browser.sh http://localhost:8080   # Playwright + axe: homepage, shop pages, side cart, wishlist, content pages and 404, cart/checkout/account (places local orders, resets the customer-test password); EN/HE, desktop/mobile
                                              # (uses the preinstalled Playwright; npm install adds axe-core)
```
