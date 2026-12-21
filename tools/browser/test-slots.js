const { chromium } = require('playwright');
const axe = require('axe-core');
/**
 * Delivery date and time at checkout (core/includes/store/class-slots.php, _slots.js), EN and HE,
 * desktop and phone: the section is named, the time waits for a date, Friday gets its own
 * slots, a weekday keeps the chosen time when it has it, the times read left to right in
 * Hebrew, store pickup renames the section, the keyboard reaches both lists, axe finds nothing.
 * Run by tools/test-slots.sh (the local site, with an empty minimum order).
 * Usage: node tools/browser/test-slots.js [base] [simple product ID] (with no minimum order)
 */
const base = (process.argv[2] || 'http://localhost:8080').replace(/\/?$/, '/');
const AXE = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'];
const TEXT = {
  en: { legend: 'Delivery date and time', pickup: 'Pickup date and time', choose: 'Choose a date' },
  he: { legend: 'מועד המשלוח', pickup: 'מועד האיסוף', choose: 'בחירת תאריך' },
};

(async () => {
  const b = await chromium.launch();
  const out = [];
  const ok = (name, cond) => out.push((cond ? 'PASS ' : 'FAIL ') + name);
  // A simple product (tools/test-slots.sh passes one), else the shop's first "Add to cart".
  let product = process.argv[3];
  if (!product) {
    const start = await (await b.newContext()).newPage();
    await start.goto(base + 'shop/', { waitUntil: 'load' });
    product = await start.locator('.add_to_cart_button.ajax_add_to_cart[data-product_id]').first().getAttribute('data-product_id').catch(() => null);
    await start.context().close();
  }

  for (const lang of ['en', 'he']) {
    for (const width of [1440, 393]) {
      const label = `${lang.toUpperCase()} ${width}`;
      const t = TEXT[lang];
      const c = await b.newContext({ viewport: { width, height: 900 } });
      const p = await c.newPage();
      const errs = [];
      p.on('pageerror', (e) => errs.push(e.message));
      await p.goto(`${base}?add-to-cart=${product}&quantity=3`, { waitUntil: 'load' });
      await p.goto(base + (lang === 'he' ? 'he/' : '') + 'checkout/', { waitUntil: 'networkidle' });
      if (lang === 'he' && !(await p.locator('#shevach-slot').count())) {
        // The Hebrew checkout has its own address: follow the language switch.
        const he = await p.locator('a[hreflang="he"], a[lang="he"]').first().getAttribute('href').catch(() => null);
        if (he) await p.goto(he, { waitUntil: 'networkidle' });
      }
      const box = p.locator('#shevach-slot');
      ok(`${label}: section shown`, await box.isVisible());
      ok(`${label}: named "${t.legend}"`, (await box.locator('legend').textContent()).trim() === t.legend);
      const dates = await p.locator('#shevach_slot_date option').evaluateAll((os) => os.map((o) => [o.value, o.textContent]));
      ok(`${label}: ${dates.length - 1} dates, none chosen`, dates.length > 5 && dates[0][0] === '' && dates[0][1] === t.choose && (await p.inputValue('#shevach_slot_date')) === '');
      ok(`${label}: no Saturday`, dates.every(([v]) => !v || new Date(v + 'T12:00').getDay() !== 6));
      ok(`${label}: time waits for a date`, await p.locator('#shevach_slot_time').isDisabled());

      // Friday: its own slots, the first one chosen.
      const friday = dates.find(([v]) => v && new Date(v + 'T12:00').getDay() === 5)[0];
      await p.selectOption('#shevach_slot_date', friday);
      const fri = await p.locator('#shevach_slot_time option').evaluateAll((os) => os.map((o) => o.value).filter(Boolean));
      ok(`${label}: Friday slots ${fri.join(', ')}`, fri.join(',') === '09:00-15:00,11:00-13:30,13:30-15:00' && (await p.inputValue('#shevach_slot_time')) === '09:00-15:00');
      // A weekday keeps 11:00-13:30 (it has it); 13:30-15:00 is Friday's only, so it moves to the day's first.
      await p.selectOption('#shevach_slot_time', '11:00-13:30');
      const weekday = dates.find(([v]) => v && new Date(v + 'T12:00').getDay() === 2)[0];
      await p.selectOption('#shevach_slot_date', weekday);
      ok(`${label}: weekday keeps 11:00-13:30`, (await p.inputValue('#shevach_slot_time')) === '11:00-13:30');
      await p.selectOption('#shevach_slot_date', friday);
      await p.selectOption('#shevach_slot_time', '13:30-15:00');
      await p.selectOption('#shevach_slot_date', weekday);
      ok(`${label}: Friday-only time moves to the day's first`, (await p.inputValue('#shevach_slot_time')) === '09:00-20:00');
      ok(`${label}: four weekday slots`, (await p.locator('#shevach_slot_time option').count()) === 5);

      // Hebrew: the time range keeps its order (isolated left to right).
      const shown = await p.locator('#shevach_slot_time option[value="11:00-13:30"]').textContent();
      ok(`${label}: time isolated left to right`, shown.startsWith('\u2066') && shown.endsWith('\u2069') && shown.includes('11:00–13:30'));

      // Keyboard: Tab reaches the date and then the time.
      await p.focus('#shevach_slot_date');
      await p.keyboard.press('Tab');
      ok(`${label}: Tab from the date reaches the time`, await p.evaluate(() => document.activeElement.id === 'shevach_slot_time'));

      // Labels and required marks.
      const named = await p.evaluate(() => ['shevach_slot_date', 'shevach_slot_time'].every((id) => document.querySelector(`label[for="${id}"]`)?.textContent.trim().length > 1));
      ok(`${label}: both lists labelled`, named);

      // Store pickup renames the section.
      const pick = p.locator('#shevach-pickup input[value=pickup]');
      if (await pick.count()) {
        await pick.check();
        await p.waitForTimeout(300);
        ok(`${label}: pickup: "${t.pickup}"`, (await box.locator('legend').textContent()).trim() === t.pickup);
        // Back to the checkout with pickup kept: the heading says pickup from the start.
        await p.waitForTimeout(1500); // The shipping choice is saved with the checkout update.
        await p.reload({ waitUntil: 'load' });
        await p.waitForTimeout(800);
        const kept = await p.locator('#shevach-pickup input[value=pickup]').isChecked().catch(() => false);
        ok(`${label}: back with pickup chosen: "${t.pickup}"`, !kept || (await box.locator('legend').textContent()).trim() === t.pickup);
        await p.locator('#shevach-pickup input[value=delivery]').check();
        await p.waitForTimeout(300);
        ok(`${label}: delivery again: "${t.legend}"`, (await box.locator('legend').textContent()).trim() === t.legend);
      }

      await p.addScriptTag({ content: axe.source });
      const res = await p.evaluate(async (tags) => (await axe.run(document.getElementById('shevach-slot'), { runOnly: tags })).violations.map((v) => `${v.id} (${v.impact})`), AXE);
      ok(`${label}: axe 0 violations ${res.join(', ')}`, res.length === 0);
      const fits = await p.evaluate(() => document.getElementById('shevach-slot').getBoundingClientRect().right <= window.innerWidth + 1);
      ok(`${label}: fits the screen`, fits);
      ok(`${label}: no JS errors ${errs.join(' | ')}`, errs.length === 0);
      await c.close();
    }
  }
  await b.close();
  console.log(out.join('\n'));
  const failed = out.filter((l) => l.startsWith('FAIL')).length;
  console.log(`${out.length - failed}/${out.length} passed`);
  process.exit(failed ? 1 : 0);
})();
