const { chromium } = require('playwright');
const axe = require('axe-core');
const { execSync } = require('child_process');
/**
 * My lists and "Order again" in a browser (core/includes/store/class-lists.php), EN on a
 * desktop and HE on a phone: the account menu, a list saved from an order, Enter saving
 * (never removing), a quantity, removing, adding a product found by name, renaming, the list
 * to the cart, saving the cart as a list, a list card's "Add to cart", "Order again" adding
 * to the cart, a product out of stock, a stale form and another customer's order changing
 * nothing, deleting, the logged-out cart; axe on every state.
 * Run by tools/test-lists.sh, which creates the orders and passes their IDs.
 * Usage: node tools/browser/test-lists.js base order other_order simple variation find
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/$/, '');
const [order, other, simple, variation, find] = process.argv.slice(3, 8).map(Number);
const user = process.env.SHEVACH_TEST_USER || '';
const pass = process.env.SHEVACH_TEST_PASS || '';
const WP = process.env.SHEVACH_WP || '';
const AXE = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
const wp = (php) => execSync(`${WP} eval '${php.replace(/'/g, "'\\''")}'`).toString().trim();

const out = [];
process.on('unhandledRejection', (e) => { console.log(out.join('\n')); console.log('FAIL crashed: ' + String(e.message).split('\n')[0]); console.log(`crashed, ${out.filter((l) => l.startsWith('FAIL')).length + 1} failed`); process.exit(1); });
(async () => {
  const b = await chromium.launch();
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  async function audit(p, label) {
    await p.addScriptTag({ content: axe.source });
    const res = await p.evaluate(async (tags) => (await axe.run(document, { runOnly: tags })).violations.map((v) => `${v.id} (${v.impact}) x${v.nodes.length}: ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`), AXE);
    ok(`${label}: axe 0 violations ${res.length ? '\n   ' + res.join('\n   ') : ''}`, res.length === 0);
  }
  const noOverflow = (p) => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  const go = async (p, action) => { await Promise.all([p.waitForNavigation({ waitUntil: 'load' }), action()]); };
  const rows = (p) => p.locator('.shevach-list__items tbody tr').count();
  const message = (p) => p.locator('.woocommerce-message, .woocommerce-error, .woocommerce-info').allTextContents().then((t) => t.join(' ').replace(/\s+/g, ' ').trim());
  const cartQty = (p, id) => p.locator(`.woocommerce-cart-form__cart-item:has(a[data-product_id="${id}"]) input.qty`).inputValue().catch(() => '');

  // The account page in each language (the Hebrew one is linked from the English).
  const probe = await b.newPage();
  await probe.goto(base + '/my-account/');
  const account = { en: base + '/my-account/', he: await probe.evaluate(() => document.querySelector('link[hreflang="he"]')?.href || '') };
  await probe.close();

  for (const [lang, width] of [['en', 1440], ['he', 393]]) {
    const label = `${lang.toUpperCase()} ${width}`;
    // A clean start: no lists, an empty saved cart.
    wp(`$u = get_user_by( 'login', '${user}' ); delete_user_meta( $u->ID, 'shevach_lists' ); delete_user_meta( $u->ID, '_woocommerce_persistent_cart_' . get_current_blog_id() ); global $wpdb; $wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => (string) $u->ID ) );`);
    const c = await b.newContext({ viewport: { width, height: 900 } });
    const p = await c.newPage();
    const errs = [];
    p.on('pageerror', (e) => errs.push(e.message));

    await p.goto(account[lang], { waitUntil: 'load' });
    await p.fill('#username', user); await p.fill('#password', pass);
    await go(p, () => p.click('button[name="login"]'));
    const nav = await p.locator('.woocommerce-MyAccount-navigation li').evaluateAll((li) => li.map((l) => [...l.classList].find((k) => k.startsWith('woocommerce-MyAccount-navigation-link--')).slice(39)));
    ok(`${label} menu: My lists after Orders, no Downloads (${nav.join(',')})`, nav.indexOf('lists') === nav.indexOf('orders') + 1 && !nav.includes('downloads'));

    // ---- From an order ----
    await p.goto(await p.getAttribute('.woocommerce-MyAccount-navigation-link--orders a', 'href'), { waitUntil: 'load' });
    const row = p.locator(`tr:has(a[href*="view-order/${order}"])`);
    ok(`${label} orders: "Order again" and "Save as list"`, (await row.locator('a.order-again').count()) === 1 && (await row.locator('a.save-list').count()) === 1);
    const saveHref = await row.locator('a.save-list').getAttribute('href');
    await audit(p, `${label} orders`);
    await go(p, () => row.locator('a.save-list').click());
    ok(`${label} from order: on the list's page`, /\/lists\/[a-z0-9]{10}\/$/.test(p.url()));
    const listUrl = p.url();
    ok(`${label} from order: 2 products, quantity 2`, (await rows(p)) === 2 && (await p.inputValue('.shevach-list__items tbody tr >> nth=0 >> input.qty')) === '2');
    ok(`${label} from order: named after the order`, (await p.inputValue('#shevach-list-name')).includes(String(order)));
    ok(`${label} from order: notice`, (await message(p)).length > 0);
    await audit(p, `${label} list page`);
    ok(`${label} list page: no overflow`, await noOverflow(p));

    // Enter in a quantity saves it, and removes nothing.
    await p.fill('.shevach-list__items tbody tr >> nth=0 >> input.qty', '3');
    await go(p, () => p.press('.shevach-list__items tbody tr >> nth=0 >> input.qty', 'Enter'));
    ok(`${label} Enter: saved, nothing removed`, (await rows(p)) === 2 && (await p.inputValue('.shevach-list__items tbody tr >> nth=0 >> input.qty')) === '3');

    // Remove the second product.
    await go(p, () => p.click('.shevach-list__items tbody tr >> nth=1 >> .shevach-list__remove-btn'));
    ok(`${label} remove: one product left`, (await rows(p)) === 1);
    ok(`${label} remove: says what was removed`, /Potato|בטטה/i.test(await message(p)));

    // Find a product by name and add it.
    await p.fill('#shevach-find', 'Carrots');
    await go(p, () => p.press('#shevach-find', 'Enter'));
    const result = p.locator(`.shevach-list__results li:has(input[name="product"][value="${find}"])`);
    ok(`${label} find: the product is found`, (await result.count()) === 1);
    await audit(p, `${label} find results`);
    await go(p, () => result.locator('button').click());
    ok(`${label} add: two products`, (await rows(p)) === 2 && p.url() === listUrl);

    // Rename and save.
    await p.fill('#shevach-list-name', 'Weekly');
    await go(p, () => p.click('button[value="save"]:not([tabindex])'));
    ok(`${label} rename: kept`, (await p.inputValue('#shevach-list-name')) === 'Weekly');

    // A stale form changes nothing.
    await p.fill('#shevach-list-name', 'Stale');
    await p.evaluate(() => { document.querySelector('.shevach-list__form input[name="_shevach_lists"]').value = 'x'; });
    await go(p, () => p.click('button[value="save"]:not([tabindex])'));
    await p.goto(listUrl, { waitUntil: 'load' });
    ok(`${label} stale form: nothing changed`, (await p.inputValue('#shevach-list-name')) === 'Weekly');

    // The list to the cart.
    await go(p, () => p.click('button[value="to_cart"]'));
    ok(`${label} to cart: on the cart page`, (await p.locator('.woocommerce-cart-form').count()) === 1);
    ok(`${label} to cart: quantities`, (await cartQty(p, simple)) === '3' && (await cartQty(p, find)) === '1');
    ok(`${label} to cart: notice`, /2/.test(await message(p)));

    // Save the cart as a list.
    ok(`${label} cart: "Save as list" shown`, await p.locator('.shevach-list-save--cart').isVisible());
    await audit(p, `${label} cart`);
    ok(`${label} cart: no overflow`, await noOverflow(p));
    await p.fill('#shevach-cart-list', 'From cart');
    await go(p, () => p.click('.shevach-list-save--cart button'));
    ok(`${label} from cart: a list of 2`, /\/lists\/[a-z0-9]{10}\/$/.test(p.url()) && p.url() !== listUrl && (await rows(p)) === 2 && (await p.inputValue('#shevach-list-name')) === 'From cart');

    // All lists: a card's "Add to cart" adds up.
    await go(p, () => p.click('.shevach-list__back'));
    ok(`${label} lists: 2 cards`, (await p.locator('.shevach-lists__card').count()) === 2);
    await audit(p, `${label} lists`);
    await go(p, () => p.locator('.shevach-lists__card:has-text("Weekly") button').click());
    ok(`${label} card to cart: added to what was there`, (await cartQty(p, simple)) === '6');

    // Order again adds to the cart (it keeps what is there).
    await p.goto(account[lang] + 'orders/', { waitUntil: 'load' });
    await go(p, () => p.locator(`tr:has(a[href*="view-order/${order}"]) a.order-again`).click());
    ok(`${label} order again: added to the cart (${await cartQty(p, simple)})`, (await cartQty(p, simple)) === '8' && (await cartQty(p, find)) === '2' && (await p.locator('.woocommerce-cart-form__cart-item').count()) === 3);
    ok(`${label} order again: no "unavailable" error for a line already in the cart, and the cart-filled message`, (await p.locator('.woocommerce-error').count()) === 0 && (await p.locator('.woocommerce-message').count()) >= 1);
    // Again: every line is already in the cart now.
    await p.goto(account[lang] + 'orders/', { waitUntil: 'load' });
    await go(p, () => p.locator(`tr:has(a[href*="view-order/${order}"]) a.order-again`).click());
    ok(`${label} order again, all lines in the cart: added, no error, the message (${await cartQty(p, simple)})`, (await cartQty(p, simple)) === '10' && (await cartQty(p, find)) === '2' && (await p.locator('.woocommerce-error').count()) === 0 && (await p.locator('.woocommerce-message').count()) >= 1);

    // The order page: "Order again" and "Save as list".
    await p.goto(account[lang] + `view-order/${order}/`, { waitUntil: 'load' });
    ok(`${label} order page: both buttons`, (await p.locator('.order-again a, a.order-again').count()) >= 1 && (await p.locator('.shevach-list-save button').count()) === 1);
    await audit(p, `${label} order page`);

    // Another customer's order: no list.
    const lists = () => p.goto(account[lang] + 'lists/', { waitUntil: 'load' }).then(() => p.locator('.shevach-lists__card').count());
    await p.goto(saveHref.replace(`order=${order}`, `order=${other}`), { waitUntil: 'load' });
    ok(`${label} another's order: no list`, (await lists()) === 2);

    // Out of stock: marked on the list, left out of the cart.
    wp(`$p = wc_get_product( ${find} ); $p->set_stock_status( 'outofstock' ); $p->save();`);
    await p.goto(listUrl, { waitUntil: 'load' });
    ok(`${label} out of stock: marked`, (await p.locator('.is-unavailable .shevach-list__badge').count()) === 1);
    await go(p, () => p.click('button[value="to_cart"]'));
    ok(`${label} out of stock: named, not added`, /Carrots|גזר/i.test(await message(p)));
    wp(`$p = wc_get_product( ${find} ); $p->set_stock_status( 'instock' ); $p->save();`);

    // Delete.
    await p.goto(listUrl, { waitUntil: 'load' });
    await go(p, () => p.click('.shevach-list__delete-btn'));
    ok(`${label} delete: one list left`, (await p.locator('.shevach-lists__card').count()) === 1 && /Weekly/.test(await message(p)));

    ok(`${label}: no JS errors ${errs.join(' | ')}`, errs.length === 0);
    await c.close();
  }

  // Logged out: the cart says how to save it.
  const c = await b.newContext();
  const p = await c.newPage();
  await p.goto(`${base}/?add-to-cart=${simple}&quantity=1`, { waitUntil: 'load' });
  await p.goto(await p.evaluate(() => window.wc_add_to_cart_params?.cart_url || '') || base + '/cart-2/', { waitUntil: 'load' });
  ok('logged out cart: "Log in to save it"', (await p.locator('.shevach-list-save--cart a').count()) === 1 && (await p.locator('.shevach-list-save--cart form').count()) === 0);
  await c.close();

  await b.close();
  console.log(out.join('\n'));
  const failed = out.filter((l) => l.startsWith('FAIL')).length;
  console.log(`${out.length - failed}/${out.length} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
