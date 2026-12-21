# Shevach Fruit Store — custom theme

Lightweight custom WooCommerce theme for shevachfruitstore.co.il, replacing Woodmart + Elementor.
Built to the Multi Digital development standard (see `docs/standard.md`).

## Layout

| Path | What |
|---|---|
| `theme/shevach-theme/` | The WordPress theme: everything, no companion plugin |
| `theme/shevach-theme/core/` | Shevach Core, built in: bilingual EN/HE engine, side cart data, labels, wishlist, WhatsApp, contact form, redirects, emails, WPML migration, preflight (until 1.0.0 a separate plugin) |
| `theme/shevach-theme/import/` | The live site's content, imported on activation (`inc/import.php`): homepage, business details, clean pages |
| `docs/` | Plans, phase reports, reference screenshots of the live site |
| `tools/` | Dev scripts (inventory fetch, reference screenshots, perf/a11y checks) |

## Phases

0. Reference & baseline — `docs/phase0/`
1. Theme + plugin skeleton, language engine — `docs/phase1/`
2. Header, footer, homepage, contact form — `docs/phase2/`
3. Shop / category / product, live search — `docs/phase3/`
4. Side cart, wishlist, product labels, WhatsApp — `docs/phase4/`
5. Cart, checkout, account (PayPlus / delivery slots verified on staging) — `docs/phase5/`
6. Content pages: About, Contact, accessibility statement, privacy policy, 404 — `docs/phase6/`
7. WPML → built-in languages: `wp shevach wpml` (status / migrate / verify / cleanup), Hebrew attribute names — `docs/phase7/`
8. Standard compliance audit (static, runtime, Lighthouse, security review), `wp shevach preflight`, launch runbook — `docs/phase8/`
9. Customer emails in the order language (saved on the order, WPML orders included) — `docs/phase9/`
10. Promotions page: products with a sale price and the "Sale" category, in the shop layout — `docs/phase10/`
11. Delivery page: area search, options and prices from the shipping settings, Hebrew shipping method titles — `docs/phase11/`
12. Woodmart leftover pages (ch2, menu, all-products, home, 404-2, the empty blog) 301 to their replacements — `docs/phase12/`
13. Release candidate 1.0.0: second security review (phases 9–12) and its fixes, checkout terms checkbox test, launch-day steps, full test run, one install zip — `docs/release/`
14. 1.1.0: Shevach Core built into the theme (no plugin; the 1.0.0 plugin is retired by itself), first-run import of the live content, non-destructive (switching back restores every shared field) — `docs/release/1.1.0.md`
15. 1.2.0: Tools › Hebrew site — one button moves the Hebrew from WPML (rolls back if the URL check fails), opens /he/; admin screens fully in Hebrew — `docs/release/1.2.md`
16. 1.2.1: cart, checkout and my account show WooCommerce's own forms over Elementor/Woodmart content; the transfer relinks WooCommerce page settings before retiring copies — `docs/release/1.2.md`
17. 1.2.2: Hebrew cart and checkout get the same repair; the transfer's URL check knows the front page — `docs/release/1.2.md`
18. 1.3.0: the live site's Code Snippets in the theme: Jerusalem neighborhoods at checkout, minimum order, store pickup before the address (no jQuery), store emails in Hebrew with Hebrew product names; each waits while its snippet is on; 1.3.1 tidies the checkout form; 1.3.2 replaces Checkout Field Editor (same field names, EN/HE) — `docs/release/1.3.md`
19. 1.4.0: kashrut logos on the product page from JetEngine's own meta (JetEngine can go), a light accessibility toolbar in place of OneTap (choices kept in the browser, applied before the first paint, cache-safe); order-screen notes and card as real text areas — `docs/release/1.4.md`
20. 1.5.0: delivery date and time slots at checkout in place of Iconic Delivery Slots (its settings are read on upgrade; orders keep its meta keys, so old orders still show their slot) — `docs/release/1.5.md`
21. 1.6.0: product options as buttons instead of a dropdown; a sold-out option says so on the button — `docs/release/1.6.md`
