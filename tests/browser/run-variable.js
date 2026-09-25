// Browser checks for creating a product with variations, end to end.
// Throwaway harness, not plugin code.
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
    if (m.type() === 'error' && !/Failed to load resource: the server responded with a status of 4\d\d/.test(text)) {
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));

  const settle = async () => {
    await page.waitForSelector('.kzsm-page [aria-busy="true"]', { timeout: 500 }).catch(() => {});
    await page.waitForFunction(() => !document.querySelector('.kzsm-page [aria-busy="true"]'), null, { timeout: 8000 }).catch(() => {});
    await page.waitForTimeout(250);
  };
  const lastCreated = async () => {
    const response = await page.request.get(API + '__created');
    const log = (await response.json()).data;
    return log[log.length - 1] || null;
  };

  await page.request.post(API + '__reset');

  // ---- Choosing the kind of product ----
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });

  const choices = await page.$$eval('.kzsm-segmented__option', (n) => n.map((x) => ({ label: x.textContent.trim(), pressed: x.getAttribute('aria-pressed') })));
  choices.length === 2 && choices[0].label === 'Simple product' && choices[1].label === 'Product with variations'
    ? pass('a new product offers the two kinds it can be') : fail('choices were ' + JSON.stringify(choices));
  choices[0] && choices[0].pressed === 'true' ? pass('a new product starts as a simple one') : fail('the default was not simple');
  (await page.isVisible('#kzsm-regularPrice')) ? pass('a simple product shows its price') : fail('no price field on a simple product');

  // Something typed into the price survives a change of mind.
  await page.fill('#kzsm-regularPrice', '24.00');

  await page.click('.kzsm-segmented__option:has-text("Product with variations")');
  await page.waitForTimeout(150);

  (await page.isHidden('#kzsm-regularPrice')) ? pass('a product with variations hides the price, which lives on its variations') : fail('the price was still shown');
  (await page.isVisible('#kzsm-sku')) ? pass('a product with variations keeps its reference code') : fail('the reference code was hidden');
  (await page.isHidden('#kzsm-stockStatus')) ? pass('availability is not offered, because it is worked out from the variations') : fail('availability was offered');

  const primaryLabel = (await page.textContent('.kzsm-savebar .kzsm-button--primary')).trim();
  primaryLabel === 'Save and add options' ? pass('the main button says what happens next') : fail('the main button said ' + JSON.stringify(primaryLabel));
  (await page.isHidden('.kzsm-savebar .kzsm-button--secondary')) ? pass('there is no separate draft button, because it is always saved as a draft') : fail('a draft button was still offered');

  const help = await page.textContent('#kzsm-type-help');
  help.includes('size or colour') ? pass('the choice explains itself') : fail('help was ' + JSON.stringify(help));

  // Back to simple and the price is still there.
  await page.click('.kzsm-segmented__option:has-text("Simple product")');
  await page.waitForTimeout(150);
  (await page.inputValue('#kzsm-regularPrice')) === '24.00'
    ? pass('changing your mind keeps what you typed') : fail('the price was lost');
  await page.click('.kzsm-segmented__option:has-text("Product with variations")');
  await page.waitForTimeout(150);

  // ---- Creating it ----
  await page.fill('#kzsm-name', 'Linen apron');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForURL(/\/manage\/products\/\d+\/options\/?$/, { timeout: 6000 }).catch(() => {});
  await settle();

  const sent = await lastCreated();
  sent && sent.type === 'variable' ? pass('the create request asks for a product with variations') : fail('create body was ' + JSON.stringify(sent));
  sent && sent.status === 'draft' ? pass('it is created as a draft') : fail('status sent was ' + JSON.stringify(sent && sent.status));
  sent && !('regularPrice' in sent) && !('salePrice' in sent) && !('stockStatus' in sent)
    ? pass('nothing the product does not have is sent, not even the price typed earlier')
    : fail('create body carried ' + JSON.stringify(sent && Object.keys(sent)));

  const url = page.url();
  const match = url.match(/products\/(\d+)\/options/);
  match ? pass('saving goes straight on to the options') : fail('landed on ' + url);

  // Everything after this needs the product to exist, so stop and report.
  if (!match) {
    const refused = await page.$$eval('.kzsm-error:not([hidden]), .kzsm-alert', (n) => n.map((x) => x.textContent.trim()).filter(Boolean));
    fail('the product was not created: ' + JSON.stringify(refused));
    return finish();
  }

  const id = match[1];

  // ---- Options ----
  // The next step is a header action. It is not the primary button any more:
  // the save bar's Save is this screen's one primary action (UI standard, principle 4).
  const next = await page.$$eval('.kzsm-page-header__actions .kzsm-button', (n) => n.map((x) => ({ text: x.textContent.trim(), path: x.dataset.path || '' })));
  next.some((b) => b.text === 'Next: create the variations' && b.path === `/products/${id}/variations`)
    ? pass('the options screen points to the next step') : fail('header actions were ' + JSON.stringify(next));

  await page.fill('#kzsm-own-name', 'Size');
  await page.click('button:has-text("Add")');
  await page.waitForTimeout(200);
  await page.fill('#kzsm-add-value-Size', 'Small');
  await page.press('#kzsm-add-value-Size', 'Enter');
  await page.fill('#kzsm-add-value-Size', 'Large');
  await page.press('#kzsm-add-value-Size', 'Enter');
  await page.waitForTimeout(200);

  const usedFor = await page.$('input#kzsm-variation-0');
  usedFor && (await usedFor.isChecked())
    ? pass('a new option set on a product with variations is used for them') : fail('the option set was not marked for variations');

  let attributeBody = null;
  await page.route(`**/v1/products/${id}/attributes`, async (route) => {
    if (route.request().method() === 'PATCH') attributeBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);
  await page.unroute(`**/v1/products/${id}/attributes`);

  attributeBody && attributeBody.attributes && attributeBody.attributes[0]
    && attributeBody.attributes[0].variation === true && attributeBody.attributes[0].options.length === 2
    ? pass('the option set is saved for variations') : fail('attribute body was ' + JSON.stringify(attributeBody));

  // ---- The product before it has variations ----
  await page.goto(BASE + `/manage/products/${id}/`, { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });

  const warning = await page.textContent('.kzsm-alert--warning').catch(() => '');
  warning.includes('No variations yet') ? pass('a product with no variations says customers cannot buy it yet') : fail('warning was ' + JSON.stringify(warning));
  (await page.$('#kzsm-regularPrice')) === null ? pass('the saved product draws no price of its own') : fail('a price field was drawn');
  (await page.$('.kzsm-segmented__option')) === null ? pass('an existing product cannot change kind') : fail('the kind could still be changed');

  // ---- Variations ----
  await page.goto(BASE + `/manage/products/${id}/variations/`, { waitUntil: 'networkidle' });
  await settle();
  const create = page.locator('button:has-text("Create the variations")');
  (await create.count()) > 0 ? pass('the variations screen offers to create them') : fail('no create button');
  if ((await create.count()) > 0) {
    await create.first().click();
    await page.waitForTimeout(800);
  }
  const cards = await page.$$eval('.kzsm-variation .kzsm-variation__name .kzsm-table__primary', (n) => n.map((x) => x.textContent.trim()));
  cards.length === 2 ? pass('one variation per value was created') : fail('variation rows were ' + JSON.stringify(cards));
  const toolbarCount = (await page.textContent('.kzsm-page-header .kzsm-page__subtitle[role="status"]').catch(() => '')) || '';
  /^2 of /.test(toolbarCount.trim()) ? pass('the count above the list follows what was created') : fail('the count said ' + JSON.stringify(toolbarCount));

  await page.goto(BASE + `/manage/products/${id}/`, { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  const afterWarning = await page.$$eval('.kzsm-alert--warning', (n) => n.map((x) => x.textContent));
  !afterWarning.some((t) => t.includes('No variations yet')) ? pass('the warning goes once variations exist') : fail('the warning stayed');
  // The count now rides on the Variations tab rather than a side card.
  const count = await page.textContent('nav.kzsm-tabs a[data-path$="/variations"] .kzsm-tabs__count').catch(() => '');
  count.trim() === '2' ? pass('the product says how many variations it has') : fail('the Variations tab counted ' + JSON.stringify(count));

  // ---- A simple product still works the way it did ----
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  await page.fill('#kzsm-name', 'Plain mug');
  await page.fill('#kzsm-regularPrice', '12.00');
  await page.click('.kzsm-savebar .kzsm-button--secondary');
  await page.waitForURL(/\/manage\/products\/\d+\/?$/, { timeout: 6000 }).catch(() => {});
  const simpleSent = await lastCreated();
  simpleSent && simpleSent.type === 'simple' && simpleSent.regularPrice === '12.00' && simpleSent.status === 'draft'
    ? pass('a simple product is created with its price') : fail('simple create body was ' + JSON.stringify(simpleSent));

  // ---- Copying ----
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await settle();
  await page.selectOption('#kzsm-filter-type', 'variable');
  await settle();
  await page.click('.kzsm-table tbody tr:first-child .kzsm-menu-button, .kzsm-table tbody tr:first-child [aria-haspopup="menu"]');
  await page.waitForTimeout(200);
  const variableMenu = await page.$$eval('[role="menuitem"]', (n) => n.map((x) => x.textContent.trim()));
  !variableMenu.includes('Duplicate') ? pass('a product with variations is not offered as something to copy') : fail('menu was ' + JSON.stringify(variableMenu));
  await page.keyboard.press('Escape');

  await page.selectOption('#kzsm-filter-type', 'simple');
  await settle();
  await page.click('.kzsm-table tbody tr:first-child .kzsm-menu-button, .kzsm-table tbody tr:first-child [aria-haspopup="menu"]');
  await page.waitForTimeout(200);
  const simpleMenu = await page.$$eval('[role="menuitem"]', (n) => n.map((x) => x.textContent.trim()));
  simpleMenu.includes('Duplicate') ? pass('a simple product can still be copied') : fail('menu was ' + JSON.stringify(simpleMenu));
  await page.keyboard.press('Escape');

  // ---- An option set on a simple product ----
  const simpleId = (await page.$eval('.kzsm-table tbody tr:first-child a[data-path^="/products/"]', (a) => a.dataset.path)).split('/')[2];
  await page.goto(BASE + `/manage/products/${simpleId}/options/`, { waitUntil: 'networkidle' });
  await settle();
  await page.fill('#kzsm-own-name', 'Glaze');
  await page.click('button:has-text("Add")');
  await page.waitForTimeout(200);
  (await page.$('[id^="kzsm-variation-"]')) === null
    ? pass('a simple product is not offered "used for variations", which would do nothing') : fail('the variations switch was offered on a simple product');

  // ---- A stale options screen ----
  // Somebody else adds an option set while this screen is open.
  const current = (await (await page.request.get(API + `products/${simpleId}/attributes`)).json()).data;
  await page.request.patch(API + `products/${simpleId}/attributes`, {
    data: {
      attributes: [...current.attributes.map((a) => ({ name: a.name, options: a.options.map((o) => o.value), visible: a.visible, variation: a.variation })),
        { name: 'Material', options: ['Stoneware'], visible: true, variation: false }],
      version: current.version,
    },
  });
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(600);

  const staleNotice = await page.textContent('.kzsm-alert--warning').catch(() => '');
  staleNotice.includes('changed somewhere else')
    ? pass('a stale options screen is told the options changed') : fail('notice was ' + JSON.stringify(staleNotice));
  const afterStale = (await (await page.request.get(API + `products/${simpleId}/attributes`)).json()).data.attributes.map((a) => a.name);
  afterStale.includes('Material') && !afterStale.includes('Glaze')
    ? pass('and the option set added meanwhile is kept') : fail('option sets are now ' + JSON.stringify(afterStale));

  // ---- A variation drawing on the product's stock ----
  // Oak salad servers count stock on the product. Small draws on that number;
  // Large counts its own. The editor used to show the product's number on
  // Small with "count stock" on, and a save wrote it where nothing reads it.
  await page.request.post(API + '__reset');
  await page.goto(BASE + '/manage/products/114/variations/', { waitUntil: 'networkidle' });
  await settle();

  const cardOf = (id) => page.locator('.kzsm-variation', { has: page.locator(`#kzsm-v${id}-manageStock`) });
  // A variation is one folded line until it is opened, so each is opened the
  // way a person would before its form is read or used.
  const openRow = async (id) => {
    const summary = page.locator(`.kzsm-variation__summary[aria-controls="kzsm-v${id}-panel"]`);
    if ((await summary.getAttribute('aria-expanded')) !== 'true') await summary.click();
  };

  await openRow(9011);
  const smallText = (await cardOf(9011).textContent()) || '';

  smallText.includes('Stock is counted on the product')
    ? pass('a variation drawing on the product says where its stock is kept') : fail('no notice on the drawing variation');
  (await page.$('#kzsm-v9011-stockQuantity')) === null && (await page.$('#kzsm-v9011-stockStatus')) === null
    ? pass('it offers no quantity and no availability of its own') : fail('the drawing variation offered stock controls');
  (await page.isChecked('#kzsm-v9011-manageStock')) === false
    ? pass('its "count stock" switch is off, because it counts nothing itself') : fail('the switch showed counting on');

  await openRow(9012);
  (await page.inputValue('#kzsm-v9012-stockQuantity')) === '4' && (await page.isChecked('#kzsm-v9012-manageStock'))
    ? pass('a variation counting its own stock shows its own number') : fail('the counting variation did not show its number');
  ((await cardOf(9012).textContent()) || '').includes('Stock is counted on the product')
    ? fail('the counting variation carried the notice') : pass('and carries no notice');

  // Giving Small a count of its own.
  let variationBody = null;
  await page.route('**/v1/products/114/variations/*', async (route) => {
    if (route.request().method() === 'PATCH') variationBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });

  await openRow(9011);
  await page.click('label[for="kzsm-v9011-manageStock"]');
  await page.waitForTimeout(150);
  (await page.$('#kzsm-v9011-stockQuantity')) && !((await cardOf(9011).textContent()) || '').includes('Stock is counted on the product')
    ? pass('switching counting on offers a number of its own') : fail('no quantity after switching counting on');

  await page.fill('#kzsm-v9011-stockQuantity', '6');
  await cardOf(9011).locator('.kzsm-savebar .kzsm-button--primary').click();
  await settle();

  variationBody && variationBody.manageStock === true && variationBody.stockQuantity === '6'
    ? pass('the save turns counting on and sends the number together') : fail('body was ' + JSON.stringify(variationBody));

  // Large stops counting its own: it then draws on the product, so none of
  // its own stock fields are sent — not even a number typed just before the
  // switch was turned off, which WooCommerce would store where nothing reads.
  variationBody = null;
  await openRow(9012);
  await page.fill('#kzsm-v9012-stockQuantity', '9');
  await page.click('label[for="kzsm-v9012-manageStock"]');
  await page.waitForTimeout(150);

  ((await cardOf(9012).textContent()) || '').includes('Stock is counted on the product') && (await page.$('#kzsm-v9012-stockStatus')) === null
    ? pass('switching counting off shows where the stock will be kept, with no availability to set')
    : fail('switching counting off did not show the notice');

  await cardOf(9012).locator('.kzsm-savebar .kzsm-button--primary').click();
  await settle();

  variationBody && variationBody.manageStock === false
    && !['stockQuantity', 'backorders', 'stockStatus', 'lowStockAmount'].some((key) => key in variationBody)
    ? pass('switching counting off sends no stock of its own') : fail('body was ' + JSON.stringify(variationBody));

  const alerts = await page.$$eval('.kzsm-alert--danger, .kzsm-alert--warning', (n) => n.map((x) => x.textContent));
  alerts.length === 0 ? pass('both saves went through') : fail('alerts: ' + JSON.stringify(alerts));

  await page.unroute('**/v1/products/114/variations/*');

  // ---- A variation's price typed while its save runs ----
  const rowState = async (id) => ((await cardOf(id).locator('.kzsm-savebar__state').textContent()) || '').trim();
  await page.route('**/v1/products/114/variations/*', async (route) => {
    if (route.request().method() === 'PATCH') await new Promise((resolve) => setTimeout(resolve, 900));
    await route.continue();
  });
  await page.fill('#kzsm-v9012-regularPrice', '12');
  await cardOf(9012).locator('.kzsm-savebar .kzsm-button--primary').click();
  await page.waitForTimeout(200);
  await page.fill('#kzsm-v9012-regularPrice', '13');
  await page.waitForTimeout(1200);
  await page.unroute('**/v1/products/114/variations/*');

  (await rowState(9012)) === 'Unsaved changes' && (await page.inputValue('#kzsm-v9012-regularPrice')) === '13'
    ? pass('a variation price typed while its save runs is kept and still unsaved')
    : fail('the row said ' + JSON.stringify(await rowState(9012)) + ' with ' + JSON.stringify(await page.inputValue('#kzsm-v9012-regularPrice')));

  // ---- A refusal that is not somebody else's change ----
  await page.route('**/v1/products/114/variations/*', async (route) => {
    if (route.request().method() === 'PATCH') {
      await route.fulfill({ status: 409, contentType: 'application/json', body: JSON.stringify({
        code: 'kzsm_variations_elsewhere',
        message: 'The variations of this kind of product have settings this screen cannot show, so they cannot be changed here.',
        data: { status: 409 },
      }) });
      return;
    }
    await route.continue();
  });
  await page.fill('#kzsm-v9012-regularPrice', '14');
  await cardOf(9012).locator('.kzsm-savebar .kzsm-button--primary').click({ timeout: 3000 }).catch(() => fail('the variation could not be saved again'));
  await page.waitForTimeout(500);
  await page.unroute('**/v1/products/114/variations/*');

  const refusal = (await page.$$eval('.kzsm-alert', (n) => n.map((x) => x.textContent).join(' | ')).catch(() => ''));
  refusal.includes('That could not be saved') && !refusal.includes('Someone else changed')
    ? pass('a refusal that is not a conflict is not titled as somebody else\'s change') : fail('the alert said ' + JSON.stringify(refusal));

  // ---- A variation whose extra details could not be read back ----
  await page.request.post(API + '__reset');
  await page.request.post(API + '__fixture/custom-fields', { data: {
    fields: [
      { key: 'finish_note', label: 'Finish note', type: 'text', scope: 'variation' },
      { key: 'kiln', label: 'Kiln', type: 'text', scope: 'variation' },
    ],
    values: { 9001: { finish_note: 'Satin', kiln: 'North' }, 9002: { finish_note: 'Gloss', kiln: 'South' } },
  } });
  await page.goto(BASE + '/manage/products/103/variations/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-v9001-cf-finish_note', { state: 'attached', timeout: 6000 });
  await openRow(9001);
  const unreadable = async (route) => {
    if (route.request().method() !== 'PATCH') return route.continue();
    const response = await route.fetch();
    const payload = await response.json();
    Object.assign(payload.data, { customFields: [], customFieldSections: [], customFieldValues: {}, customFieldMedia: {}, customFieldsUnavailable: true });
    await route.fulfill({ response, json: payload });
  };
  await page.route('**/v1/products/103/variations/*', unreadable);
  await page.fill('#kzsm-v9001-cf-finish_note', 'Matte');
  await cardOf(9001).locator('.kzsm-savebar .kzsm-button--primary').click();
  await page.waitForTimeout(700);

  (await rowState(9001)) === 'All changes saved'
    ? pass('a variation whose extra details could not be read back is left saved') : fail('the row said ' + JSON.stringify(await rowState(9001)));
  ((await cardOf(9001).textContent()) || '').includes('could not be read back')
    ? pass('and the row says its extra details may not be what is stored') : fail('no warning on the row');

  let unreadBody = null;
  await page.unroute('**/v1/products/103/variations/*');
  await page.route('**/v1/products/103/variations/*', async (route) => {
    if (route.request().method() === 'PATCH') unreadBody = JSON.parse(route.request().postData() || '{}');
    await unreadable(route);
  });
  await page.fill('#kzsm-v9001-regularPrice', '25');
  await cardOf(9001).locator('.kzsm-savebar .kzsm-button--primary').click();
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/103/variations/*');
  unreadBody && unreadBody.regularPrice === '25' && !('customFields' in unreadBody)
    ? pass('and its next save sends only what was changed') : fail('the next save sent ' + JSON.stringify(unreadBody));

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
