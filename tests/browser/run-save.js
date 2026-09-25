// Browser checks for how a product save behaves when something is wrong.
// Throwaway harness, not plugin code.
const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const API = BASE + '/wp-json/kanzoo-store-manager/v1/';
const FAILING = '__cannot_store__';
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

  const productCount = async () => {
    const response = await page.request.get(API + 'products?per_page=100');
    return (await response.json()).meta.pagination.total;
  };
  const fieldError = async (selector) => page.$eval(selector, (node) => {
    const field = node.closest('.kzsm-field');
    const error = field && field.querySelector('.kzsm-error');
    return error && !error.hidden ? error.textContent.trim() : '';
  }).catch(() => '');
  const state = async () => (await page.textContent('.kzsm-savebar__state')).trim();

  // Every save is pressed straight after the last one's toast, as a person
  // would: a toast that lay over the buttons would make the click fail here.
  const press = async (variant) => {
    await page.click('.kzsm-savebar .kzsm-button--' + variant, { timeout: 5000 });
  };

  await page.request.post(API + '__reset');

  // ---- A new product starts with its custom fields ----
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  (await page.$('#kzsm-cf-material')) ? pass('a new product shows the approved custom fields before its first save') : fail('no custom fields on a new product');

  // ---- Every problem at once, and nothing made ----
  const before = await productCount();
  await page.fill('#kzsm-cf-batch', '0');
  await press('secondary');
  await page.waitForTimeout(600);

  const nameError = await fieldError('#kzsm-name');
  const batchError = await fieldError('#kzsm-cf-batch');
  nameError && batchError
    ? pass('a product field and a custom field are reported together')
    : fail(`name error=${JSON.stringify(nameError)} batch error=${JSON.stringify(batchError)}`);
  (await productCount()) === before ? pass('a refused create makes nothing') : fail('a product was created anyway');
  page.url().endsWith('/manage/products/new/') ? pass('the form stays where it is') : fail('left the form for ' + page.url());

  // Putting the fields right and saving again is the next thing anybody does,
  // so the toast about the refusal must not be lying on the save bar's buttons.
  const covered = await page.$$eval('.kzsm-savebar .kzsm-button', (buttons) => buttons.filter((button) => {
    const box = button.getBoundingClientRect();
    return !button.contains(document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2));
  }).map((button) => button.textContent.trim()));
  covered.length === 0 ? pass('the save buttons are still within reach after a refused save') : fail('covered after a refused save: ' + JSON.stringify(covered));

  // ---- A custom field that cannot be stored ----
  await page.fill('#kzsm-name', 'Stoneware jug');
  await page.fill('#kzsm-cf-batch', '3');
  await page.fill('#kzsm-cf-material', FAILING);
  await press('secondary');
  await page.waitForTimeout(700);

  const toasts = await page.$$eval('.kzsm-toast', (n) => n.map((x) => x.textContent.trim()));
  toasts.some((t) => t.includes('Nothing was saved')) ? pass('a failed create says plainly that nothing was saved') : fail('toasts were ' + JSON.stringify(toasts));
  (await productCount()) === before ? pass('nothing is left behind by a create that failed part way') : fail('a half-made product was left behind');
  (await page.inputValue('#kzsm-name')) === 'Stoneware jug' ? pass('everything typed is still there to try again') : fail('the form lost what was typed');
  (await fieldError('#kzsm-cf-material')) ? pass('the field that could not be stored is marked') : fail('the failing field was not marked');
  (await state()) === 'Could not save' ? pass('the save bar says the save failed') : fail('save bar said ' + JSON.stringify(await state()));

  // ---- An update that cannot be finished changes nothing ----
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  const originalName = await page.inputValue('#kzsm-name');

  await page.fill('#kzsm-name', 'Renamed jug');
  await page.fill('#kzsm-cf-material', FAILING);
  await press('primary');
  await page.waitForTimeout(700);

  const stored = await (await page.request.get(API + 'products/100')).json();
  stored.data.name === originalName ? pass('a save that could not be finished changed nothing') : fail('the name was saved as ' + JSON.stringify(stored.data.name));
  (await state()) === 'Could not save' ? pass('and the save bar says so') : fail('save bar said ' + JSON.stringify(await state()));

  // ---- While it saves ----
  // On a product that may be trashed, so the bar has something else to press.
  await page.goto(BASE + '/manage/products/106/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  await page.route('**/v1/products/106', async (route) => {
    if (route.request().method() === 'PATCH') await new Promise((resolve) => setTimeout(resolve, 900));
    await route.continue();
  });
  await page.fill('#kzsm-name', 'Slow jug');
  await press('primary');
  await page.waitForTimeout(250);

  (await state()) === 'Saving…' ? pass('the save bar says it is saving') : fail('while saving it said ' + JSON.stringify(await state()));
  const trash = page.locator('.kzsm-savebar .kzsm-button--danger-quiet');
  (await trash.count()) === 1 && (await trash.isDisabled()) ? pass('nothing else on the bar can start during a save') : fail('trash was usable during a save');

  await page.waitForTimeout(1100);
  await page.unroute('**/v1/products/106');
  (await state()) === 'All changes saved' ? pass('and says it is saved when it is') : fail('after saving it said ' + JSON.stringify(await state()));

  // ---- A reply the page cannot read ----
  // Something printed into the reply, a PHP warning shown on screen, after the
  // save went through. The page must not take the missing answer as a success.
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  await page.route('**/v1/products', async (route) => {
    if (route.request().method() === 'POST') {
      await route.fulfill({ status: 200, contentType: 'text/html', body: '<br /><b>Warning</b>: something printed on screen<br />{"data":' });
      return;
    }
    await route.continue();
  });
  const errorsBefore = consoleErrors.length;
  await page.fill('#kzsm-name', 'Garbled reply jug');
  await press('secondary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products');

  const garbled = await page.$$eval('.kzsm-toast', (n) => n.map((x) => x.textContent.trim()));
  garbled.some((t) => t.includes('may already be saved'))
    ? pass('an unreadable reply says the save may have happened') : fail('toasts were ' + JSON.stringify(garbled));
  consoleErrors.length === errorsBefore ? pass('and the screen does not break on it') : fail('errors: ' + consoleErrors.slice(errorsBefore).join(' | '));
  (await state()) !== 'Could not save' ? pass('the save bar does not claim it failed') : fail('the save bar said it was not saved');
  (await page.inputValue('#kzsm-name')) === 'Garbled reply jug' ? pass('what was typed is still there') : fail('the form lost what was typed');

  // ---- WordPress's own answer to a fatal error ----
  // A paragraph of HTML about troubleshooting WordPress; it is not shown as tags.
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  await page.route('**/v1/products/100', async (route) => {
    if (route.request().method() === 'PATCH') {
      await route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({
        code: 'internal_server_error',
        message: '<p>There has been a critical error on this website.</p><p><a href="https://wordpress.org/documentation/article/faq-troubleshooting/">Learn more about troubleshooting WordPress.</a></p>',
        data: { status: 500 },
      }) });
      return;
    }
    await route.continue();
  });
  await page.fill('#kzsm-name', 'Fatal jug');
  await press('primary');
  await page.waitForTimeout(600);
  await page.unroute('**/v1/products/100');

  const fatalToasts = await page.$$eval('.kzsm-toast', (n) => n.map((x) => x.textContent.trim()));
  fatalToasts.some((t) => t.includes('Something went wrong')) && !fatalToasts.some((t) => t.includes('<p>') || t.includes('troubleshooting'))
    ? pass('a WordPress fatal error is reported in plain words, not as its HTML') : fail('toasts were ' + JSON.stringify(fatalToasts));

  // ---- Typed while a save is on its way ----
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  await page.route('**/v1/products/100', async (route) => {
    if (route.request().method() === 'PATCH') await new Promise((resolve) => setTimeout(resolve, 900));
    await route.continue();
  });
  await page.fill('#kzsm-name', 'First jug');
  await press('primary');
  await page.waitForTimeout(200);
  await page.fill('#kzsm-name', 'Second jug');
  await page.waitForTimeout(1200);

  (await state()) === 'Unsaved changes'
    ? pass('a change typed while a save runs is still counted as unsaved') : fail('after the save the bar said ' + JSON.stringify(await state()));
  (await page.inputValue('#kzsm-name')) === 'Second jug' ? pass('and it is still in the box') : fail('the box lost what was typed');

  let secondBody = null;
  await page.unroute('**/v1/products/100');
  await page.route('**/v1/products/100', async (route) => {
    if (route.request().method() === 'PATCH') secondBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await press('primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/100');
  secondBody && secondBody.name === 'Second jug' ? pass('and the next save sends it') : fail('the next save sent ' + JSON.stringify(secondBody));

  // ---- A value the store tidies on the way in ----
  await page.fill('#kzsm-cf-batch', '3.50');
  await press('primary');
  await page.waitForTimeout(700);
  (await state()) === 'All changes saved'
    ? pass('a value stored in a tidier form does not leave the screen unsaved') : fail('after saving 3.50 the bar said ' + JSON.stringify(await state()));

  // ---- What the store kept, shown ----
  // A customer bought one while the editor was open. The price save still goes
  // through, and its answer carries the number now stored. The stock box has
  // to show it: a delivery counted from the number loaded would otherwise be
  // saved over the sale, on a version that no longer objects.
  await page.goto(BASE + '/manage/products/102/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-stockQuantity', { timeout: 6000 });
  const loadedStock = Number(await page.inputValue('#kzsm-stockQuantity'));
  await page.route('**/v1/products/102', async (route) => {
    if (route.request().method() !== 'PATCH') return route.continue();
    const response = await route.fetch();
    const payload = await response.json();
    payload.data.stockQuantity = String(Number(payload.data.stockQuantity) - 1);
    // WooCommerce files a product left in no category under the shop's default.
    if (payload.data.categories.length === 0) payload.data.categories = [11];
    await route.fulfill({ response, json: payload });
  });
  await page.fill('#kzsm-regularPrice', '19.00');
  await page.uncheck('#kzsm-category-13');
  await press('primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/102');

  Number(await page.inputValue('#kzsm-stockQuantity')) === loadedStock - 1
    ? pass('after a save the stock box shows the number the store now holds')
    : fail(`the stock box still said ${await page.inputValue('#kzsm-stockQuantity')}, the store held ${loadedStock - 1}`);
  (await page.isChecked('#kzsm-category-11')) && !(await page.isChecked('#kzsm-category-13'))
    ? pass('and the categories are ticked as the store filed it') : fail('the category boxes do not match what was stored');
  (await state()) === 'All changes saved' ? pass('with nothing left to save') : fail('after the save the bar said ' + JSON.stringify(await state()));

  // ---- Extra details that could not be read back after a save ----
  // The save went through, but reading the custom fields back failed, so the
  // answer leaves them out and says so. The screen keeps what it knew of
  // them rather than taking every one as empty.
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-cf-material', { timeout: 6000 });
  const unreadable = async (route) => {
    if (route.request().method() !== 'PATCH') return route.continue();
    const response = await route.fetch();
    const payload = await response.json();
    Object.assign(payload.data, { customFields: [], customFieldSections: [], customFieldValues: {}, customFieldMedia: {}, customFieldsUnavailable: true });
    await route.fulfill({ response, json: payload });
  };
  await page.route('**/v1/products/100', unreadable);
  await page.fill('#kzsm-cf-care', 'Wipe clean');
  await press('primary');
  await page.waitForTimeout(700);

  (await state()) === 'All changes saved'
    ? pass('a save whose extra details could not be read back leaves the screen saved') : fail('after the save the bar said ' + JSON.stringify(await state()));
  ((await page.textContent('.kzsm-editor__main').catch(() => '')) || '').includes('could not be read back')
    ? pass('and says the extra details on screen may not be what is stored') : fail('no warning about the extra details');

  let afterUnread = null;
  await page.unroute('**/v1/products/100');
  await page.route('**/v1/products/100', async (route) => {
    if (route.request().method() === 'PATCH') afterUnread = JSON.parse(route.request().postData() || '{}');
    await unreadable(route);
  });
  await page.fill('#kzsm-name', 'Unread jug');
  await press('primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/100');
  afterUnread && afterUnread.name === 'Unread jug' && !('customFields' in afterUnread)
    ? pass('and the next save sends only what was changed') : fail('the next save sent ' + JSON.stringify(afterUnread));

  // ---- A custom field the store holds differently after a save ----
  // Somebody changed it in wp-admin, and a price save was let through; the box
  // has to show what the store now holds, not what it held when opened.
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-cf-material', { timeout: 6000 });
  await page.route('**/v1/products/100', async (route) => {
    if (route.request().method() !== 'PATCH') { await route.continue(); return; }
    const response = await route.fetch();
    const json = await response.json();
    json.data.customFieldValues = { ...(json.data.customFieldValues || {}), material: 'Changed in wp-admin' };
    await route.fulfill({ response, json });
  });
  await page.fill('#kzsm-name', 'Jug after a change elsewhere');
  await press('primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/100');
  (await page.inputValue('#kzsm-cf-material')) === 'Changed in wp-admin' && (await state()) === 'All changes saved'
    ? pass('a custom field the store holds differently is shown as it now is')
    : fail('the box showed ' + JSON.stringify(await page.inputValue('#kzsm-cf-material')) + ', bar ' + JSON.stringify(await state()));

  // ---- A stale screen, changing only a custom field ----
  await page.goto(BASE + '/manage/products/101/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });

  // Somebody else saves the product meanwhile.
  const current = await (await page.request.get(API + 'products/101')).json();
  await page.request.patch(API + 'products/101', { data: { name: 'Changed elsewhere', version: current.data.version } });

  await page.fill('#kzsm-cf-care', 'Hand wash only');
  await press('primary');
  await page.waitForTimeout(600);

  // This product also carries a warning about its price from the start, so
  // the one that counts is the one about the other person's change.
  const conflict = await page.$$eval('.kzsm-alert--warning', (n) => n.map((x) => x.textContent.trim()).join(' | '));
  conflict.includes('Someone else changed this product')
    ? pass('a stale screen cannot save even a custom field over newer work') : fail('the stale custom-field save was accepted; warnings were ' + JSON.stringify(conflict));

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + consoleErrors.join(' | '));

  await browser.close();

  let failed = 0;
  for (const [status, message] of results) {
    console.log(status, message);
    if (status === 'FAIL') failed++;
  }
  console.log(`\n${results.length - failed}/${results.length} checks passed`);
  process.exit(failed ? 1 : 0);
})();
