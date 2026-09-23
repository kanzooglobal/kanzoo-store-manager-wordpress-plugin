// Browser checks for custom fields: the kinds a store's own fields come in,
// on products and on variations. Throwaway harness, not plugin code.
//
// Each part installs the fields it needs through the mock, so the shared
// fixture the other suites rely on is untouched.
const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const API = BASE + '/wp-json/kanzoo-store-manager/v1/';
const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  const consoleErrors = [];

  page.on('console', (m) => {
    const text = m.text();
    // A refused save is an HTTP error the browser reports on its own.
    if (m.type() === 'error' && !/Failed to load resource: the server responded with a status of [45]\d\d/.test(text)) {
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));

  const install = async (fixture) => {
    await page.request.post(API + '__reset');
    await page.request.post(API + '__fixture/custom-fields', { data: fixture });
  };

  // Collect the bodies of the writes a step makes.
  const capture = (pattern) => {
    const bodies = [];
    const listener = (request) => {
      if (['PATCH', 'POST'].includes(request.method()) && pattern.test(request.url())) {
        try { bodies.push(JSON.parse(request.postData() || '{}')); } catch (e) { bodies.push({ raw: request.postData() }); }
      }
    };
    page.on('request', listener);
    return { bodies, stop: () => page.off('request', listener) };
  };

  // ---- Variations each keep their own custom fields ----
  await install({
    fields: [
      { key: 'gift_wrap', label: 'Gift wrapped', type: 'toggle', scope: 'variation' },
      { key: 'finish_note', label: 'Finish note', type: 'text', scope: 'variation' },
    ],
    values: { 9001: { gift_wrap: false, finish_note: 'Satin' }, 9002: { gift_wrap: false, finish_note: 'Gloss' } },
  });

  await page.goto(BASE + '/manage/products/103/variations/', { waitUntil: 'networkidle' });
  await page.waitForSelector('label.kzsm-toggle:has-text("Gift wrapped")', { timeout: 6000 });

  // Each variation is a card holding its own fields; the rows are found by
  // what they contain rather than by id, since ids are what is under test.
  const rows = page.locator('.kzsm-card:has(.kzsm-savebar--inline)');
  const wrapIn = (row) => rows.nth(row).locator('label.kzsm-toggle:has-text("Gift wrapped") input');

  const ids = await page.$$eval('[id]', (nodes) => nodes.map((node) => node.id).filter((id) => /gift_wrap|finish_note/.test(id)));
  const repeated = ids.filter((id, index) => ids.indexOf(id) !== index);
  (await rows.count()) === 2 && repeated.length === 0
    ? pass('no two custom field controls on the variations screen share an id') : fail('repeated ids: ' + JSON.stringify(repeated));

  // The toggle's own box is invisible, so a person clicks its label.
  await rows.nth(1).locator('label.kzsm-toggle:has-text("Gift wrapped")').click();
  const first = await wrapIn(0).isChecked();
  const second = await wrapIn(1).isChecked();
  !first && second ? pass('clicking the second variation’s switch changes the second variation only') : fail(`first=${first} second=${second}`);

  const rowStates = await page.$$eval('.kzsm-savebar--inline .kzsm-savebar__state', (nodes) => nodes.map((node) => node.textContent.trim()));
  rowStates[0] === 'All changes saved' && rowStates[1] === 'Unsaved changes'
    ? pass('only the variation that was changed has unsaved changes') : fail('row states were ' + JSON.stringify(rowStates));

  await rows.nth(1).locator('label:has-text("Finish note")').click();
  const focusedInSecond = await rows.nth(1).locator('input[name="finish_note"]').evaluate((node) => node === document.activeElement);
  focusedInSecond ? pass('a text field’s label leads to that variation’s own box') : fail('the label led somewhere else');

  const variationWrites = capture(/variations\/\d+$/);
  const saveSecond = rows.nth(1).locator('.kzsm-savebar--inline button:has-text("Save changes")');
  if (await saveSecond.isEnabled()) {
    await saveSecond.click();
    await page.waitForTimeout(500);
  }
  variationWrites.stop();
  const variationBody = variationWrites.bodies[0] || {};
  variationWrites.bodies.length === 1 && variationBody.customFields && variationBody.customFields.gift_wrap === true
    ? pass('the change is saved to the variation it was made on') : fail('variation writes: ' + JSON.stringify(variationWrites.bodies));

  const stored = await (await page.request.get(API + 'products/103/variations')).json();
  const wrap = Object.fromEntries(stored.data.map((v) => [v.id, v.customFieldValues.gift_wrap]));
  wrap[9001] === false && wrap[9002] === true ? pass('the other variation keeps what it had') : fail('stored: ' + JSON.stringify(wrap));

  // ---- A field shown only when another has a certain value ----
  const WHEN_WARRANTY = [[{ field: 'has_warranty', operator: '==', value: '1' }]];
  await install({
    fields: [
      { key: 'has_warranty', label: 'Has warranty', type: 'toggle' },
      { key: 'warranty_years', label: 'Warranty years', type: 'number', required: true, conditional: WHEN_WARRANTY },
      { key: 'has_warranty_v', label: 'Warranty on this one', type: 'toggle', scope: 'variation' },
      { key: 'warranty_note', label: 'Warranty note', type: 'text', scope: 'variation', conditional: [[{ field: 'has_warranty_v', operator: '==', value: '1' }]] },
    ],
    values: { 100: { has_warranty: false, warranty_years: '3' } },
  });

  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-cf-has_warranty', { state: 'attached', timeout: 6000 });
  const yearsShown = () => page.isVisible('#kzsm-cf-warranty_years');

  !(await yearsShown()) ? pass('a field whose condition does not hold is hidden') : fail('warranty years showed with the warranty switched off');

  await page.click('label[for="kzsm-cf-has_warranty"]');
  (await yearsShown()) ? pass('it appears as soon as the value it depends on changes') : fail('warranty years stayed hidden');

  if (await yearsShown()) await page.fill('#kzsm-cf-warranty_years', '5');
  let productWrites = capture(/products\/100$/);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(600);
  productWrites.stop();
  const shownBody = (productWrites.bodies[0] || {}).customFields || {};
  shownBody.has_warranty === true && shownBody.warranty_years === '5'
    ? pass('a field that is showing is saved like any other') : fail('save body was ' + JSON.stringify(productWrites.bodies));

  await page.click('label[for="kzsm-cf-has_warranty"]');
  !(await yearsShown()) ? pass('switching the warranty off hides it again') : fail('warranty years still showed');
  await page.evaluate(() => {
    // Change the hidden box the way leftover typing would, to prove it is not sent.
    const box = document.querySelector('#kzsm-cf-warranty_years');
    box.value = '';
    box.dispatchEvent(new Event('input', { bubbles: true }));
  });
  productWrites = capture(/products\/100$/);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(600);
  productWrites.stop();
  const hiddenBody = (productWrites.bodies[0] || {}).customFields || {};
  hiddenBody.has_warranty === false && !('warranty_years' in hiddenBody)
    ? pass('a hidden field is not sent, even after its box was changed') : fail('save body was ' + JSON.stringify(productWrites.bodies));
  const kept = (await (await page.request.get(API + 'products/100')).json()).data.customFieldValues.warranty_years;
  kept === '5' ? pass('what a hidden field holds is kept') : fail('warranty years became ' + JSON.stringify(kept));
  (await page.textContent('.kzsm-savebar__state')).includes('All changes saved')
    ? pass('a hidden field’s change does not leave the product unsaved') : fail('save state was ' + JSON.stringify(await page.textContent('.kzsm-savebar__state')));

  // A required field that is hidden is not asked for on a new product.
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  !(await yearsShown()) ? pass('a new product starts with the dependent field hidden') : fail('warranty years showed on a new product');
  await page.fill('#kzsm-name', 'Oak stool');
  const creates = capture(/products$/);
  await page.click('.kzsm-savebar .kzsm-button--secondary');
  await page.waitForTimeout(800);
  creates.stop();
  const createBody = (creates.bodies[0] || {}).customFields || {};
  !('warranty_years' in createBody) && /\/products\/\d+\/?$/.test(page.url())
    ? pass('a required field that is hidden is neither sent nor asked for') : fail(`create body ${JSON.stringify(creates.bodies)} left at ${page.url()}`);

  // Each variation follows its own switch.
  await page.goto(BASE + '/manage/products/103/variations/', { waitUntil: 'networkidle' });
  await page.waitForSelector('label.kzsm-toggle:has-text("Warranty on this one")', { timeout: 6000 });
  const variationRows = page.locator('.kzsm-card:has(.kzsm-savebar--inline)');
  const noteShown = (row) => variationRows.nth(row).locator('input[name="warranty_note"]').isVisible();
  await variationRows.nth(1).locator('label.kzsm-toggle:has-text("Warranty on this one")').click();
  !(await noteShown(0)) && (await noteShown(1))
    ? pass('on the variations screen each row shows its own dependent field') : fail(`first shown=${await noteShown(0)} second shown=${await noteShown(1)}`);

  // Typed into, then hidden again: the only change is to a field nobody can
  // see, so there is nothing to save.
  if (await noteShown(1)) await variationRows.nth(1).locator('input[name="warranty_note"]').fill('Two years on the glaze');
  await variationRows.nth(1).locator('label.kzsm-toggle:has-text("Warranty on this one")').click();
  const secondState = (await variationRows.nth(1).locator('.kzsm-savebar__state').textContent()).trim();
  const secondSave = await variationRows.nth(1).locator('.kzsm-savebar--inline button:has-text("Save changes")').isEnabled();
  secondState === 'All changes saved' && !secondSave
    ? pass('a variation does not count, or send, a field its switch has hidden') : fail(`row said ${JSON.stringify(secondState)}, save enabled=${secondSave}`);

  return finish();

  async function finish() {
    consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + consoleErrors.join(' | '));

    await browser.close();

    let failed = 0;
    for (const [status, message] of results) {
      console.log(status, message);
      if (status === 'FAIL') failed++;
    }
    console.log(`\n${results.length - failed}/${results.length} checks passed`);
    process.exit(failed ? 1 : 0);
  }
})();
