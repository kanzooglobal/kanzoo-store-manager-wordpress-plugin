// Browser checks for the coupon screens. Throwaway harness, not plugin code.
const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  const consoleErrors = [];
  const failed = [];

  // The browser logs every non-2xx answer. 4xx ones are expected throughout;
  // 500s only while a check below provokes them on purpose.
  let provokingServerErrors = false;

  page.on('console', (m) => {
    const text = m.text();
    const expected = provokingServerErrors ? /status of [45]\d\d/ : /status of 4\d\d/;
    if (m.type() === 'error' && !(/Failed to load resource/.test(text) && expected.test(text))) {
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));
  page.on('requestfailed', (r) => {
    const reason = (r.failure() || {}).errorText || '';
    if (!/ERR_ABORTED/.test(reason)) failed.push(r.url() + ' (' + reason + ')');
  });

  const busy = '.kzsm-page [aria-busy="true"]';
  const settle = async () => {
    await page.waitForSelector(busy, { timeout: 600 }).catch(() => {});
    await page.waitForFunction((sel) => !document.querySelector(sel), busy, { timeout: 8000 }).catch(() => {});
  };

  // Every save is pressed straight after the last one's toast, as a person
  // would: a toast that lay over Save would make the click fail here.
  const save = async () => {
    await page.click('.kzsm-savebar .kzsm-button--primary', { timeout: 5000 });
  };

  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');

  // ---- The list ----
  await page.goto(BASE + '/manage/coupons/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 });

  const rows = (await page.$$('.kzsm-table tbody tr')).length;
  rows === 5 ? pass(`the coupon list shows ${rows} coupons`) : fail('row count was ' + rows);

  // A code stops working for two different reasons, and the list says which.
  const states = await page.$$eval('.kzsm-table tbody .kzsm-badge', (n) => n.map((x) => x.textContent.trim()));
  states.includes('Past its date') && states.includes('Used up') && states.includes('Still running')
    ? pass('the list distinguishes expired from used up')
    : fail('states were ' + JSON.stringify(states));

  const addAction = await page.textContent('.kzsm-page-header__actions .kzsm-button').catch(() => '');
  addAction.includes('Add coupon') ? pass('Add coupon is the contextual action') : fail('page header action was ' + JSON.stringify(addAction));

  // ---- Filters ----
  await page.selectOption('#kzsm-coupon-filter', 'expired');
  await settle();
  const expired = await page.$$eval('.kzsm-table tbody .kzsm-badge', (n) => n.map((x) => x.textContent.trim()));
  expired.length > 0 && expired.every((s) => s === 'Past its date')
    ? pass('the expired filter applies') : fail('filtered states were ' + JSON.stringify(expired));

  await page.selectOption('#kzsm-coupon-filter', 'all');
  await settle();

  await page.fill('#kzsm-coupon-search', 'summer');
  await settle();
  const searched = await page.$$eval('.kzsm-table tbody .kzsm-code', (n) => n.map((x) => x.textContent.trim()));
  searched.join() === 'summer20' ? pass('searching by code works') : fail('search results were ' + JSON.stringify(searched));

  await page.fill('#kzsm-coupon-search', 'zzzznothing');
  await settle();
  const emptyTitle = await page.textContent('.kzsm-empty__title').catch(() => '');
  emptyTitle.includes('No coupons match') ? pass('an empty search says so') : fail('empty title was ' + JSON.stringify(emptyTitle));

  await page.click('.kzsm-empty .kzsm-button');
  await settle();
  (await page.$$('.kzsm-table tbody tr')).length === 5 ? pass('clear filters restores the list') : fail('clearing did not restore the list');

  // ---- Creating one ----
  await page.goto(BASE + '/manage/coupons/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-code', { timeout: 6000 });

  const help = await page.textContent('.kzsm-fieldset');
  help.includes('lower case')
    ? pass('the editor says codes are stored in lower case')
    : fail('the code help did not mention lower case');

  // A duplicate code is refused, because WooCommerce would resolve the clash
  // by date and the older coupon would silently stop working.
  await page.fill('#kzsm-code', 'SUMMER20');
  await page.fill('#kzsm-amount', '15');
  await save();
  await page.waitForTimeout(700);

  const codeError = await page.evaluate(() => {
    const control = document.querySelector('#kzsm-code');
    const wrapper = control && control.closest('.kzsm-field');
    const error = wrapper && wrapper.querySelector('.kzsm-error');
    return error && !error.hidden ? error.textContent.trim() : '';
  });
  codeError.includes('already uses that code')
    ? pass('a duplicate code is refused against that field') : fail('code error was ' + JSON.stringify(codeError));

  // Fixing the code and pressing Save again is the next thing anybody does,
  // so the toast about the refusal must not be lying on the button.
  const onSave = await page.evaluate(() => {
    const button = document.querySelector('.kzsm-savebar .kzsm-button--primary');
    const box = button.getBoundingClientRect();
    const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
    return button.contains(hit) ? '' : (hit && hit.closest('.kzsm-toast') ? 'a toast' : String(hit && hit.className));
  });
  onSave === '' ? pass('the save button is still within reach after a refused save') : fail('the save button was covered by ' + onSave);

  // A percentage above a hundred is always a typo, and WooCommerce would
  // happily store it and take the whole order off.
  await page.fill('#kzsm-code', 'autumn30');
  await page.fill('#kzsm-amount', '150');
  await save();
  await page.waitForTimeout(700);

  const amountError = await page.evaluate(() => {
    const control = document.querySelector('#kzsm-amount');
    const wrapper = control && control.closest('.kzsm-field');
    const error = wrapper && wrapper.querySelector('.kzsm-error');
    return error && !error.hidden ? error.textContent.trim() : '';
  });
  amountError.includes('more than 100')
    ? pass('a percentage over 100 is refused') : fail('amount error was ' + JSON.stringify(amountError));

  // A code typed in capitals comes back lower case, as WooCommerce stores it.
  await page.fill('#kzsm-amount', '30');
  await save();
  await page.waitForTimeout(900);

  /\/manage\/coupons\/\d+\//.test(page.url()) ? pass('creating navigates to the saved coupon') : fail('url after create was ' + page.url());

  const storedCode = await page.inputValue('#kzsm-code');
  storedCode === 'autumn30' ? pass('the stored code is shown back') : fail('stored code was ' + JSON.stringify(storedCode));

  // ---- Editing ----
  await page.goto(BASE + '/manage/coupons/7001/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-code', { timeout: 6000 });

  const clean = await page.textContent('.kzsm-savebar');
  clean.includes('All changes saved') ? pass('the editor starts clean') : fail('save bar read ' + JSON.stringify(clean));

  await page.fill('#kzsm-usageLimit', '25');
  await page.waitForTimeout(150);
  const dirty = await page.textContent('.kzsm-savebar');
  dirty.includes('Unsaved changes') ? pass('editing marks the coupon unsaved') : fail('after edit: ' + JSON.stringify(dirty));

  let saveBody = null;
  await page.route('**/v1/coupons/7001', async (route) => {
    if (route.request().method() === 'PATCH') saveBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await save();
  await page.waitForTimeout(700);
  await page.unroute('**/v1/coupons/7001');

  saveBody && saveBody.usageLimit === '25' && saveBody.version
    && !('code' in saveBody) && !('amount' in saveBody)
    ? pass('a save carries only what changed, with its version')
    : fail('save body was ' + JSON.stringify(saveBody));

  // ---- The kind and the amount are checked as a pair ----
  const fieldError = (selector) => page.evaluate((sel) => {
    const control = document.querySelector(sel);
    const wrapper = control && control.closest('.kzsm-field');
    const error = wrapper && wrapper.querySelector('.kzsm-error');
    return error && !error.hidden ? error.textContent.trim() : '';
  }, selector);

  // 150 off is a fine fixed amount.
  await page.fill('#kzsm-amount', '150');
  await save();
  await page.waitForTimeout(700);

  // Switching to a percentage sends only the kind, because the amount has not
  // changed; the 150 already there is still too much for a percentage.
  let kindBody = null;
  await page.route('**/v1/coupons/7001', async (route) => {
    if (route.request().method() === 'PATCH') kindBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await page.selectOption('#kzsm-discountType', 'percent');
  await save();
  await page.waitForTimeout(700);
  await page.unroute('**/v1/coupons/7001');

  const kindError = await fieldError('#kzsm-amount');
  kindBody && kindBody.discountType === 'percent' && !('amount' in kindBody) && kindError.includes('more than 100')
    ? pass('switching to a percentage checks the amount already there')
    : fail('body was ' + JSON.stringify(kindBody) + ', amount error ' + JSON.stringify(kindError));

  // A decimal comma is read the way the store writes prices.
  await page.fill('#kzsm-amount', '7,5');
  await save();
  await page.waitForTimeout(700);

  const commaError = await fieldError('#kzsm-amount');
  const storedAmount = await page.evaluate(async () => {
    const response = await fetch('/wp-json/kanzoo-store-manager/v1/coupons/7001', { headers: { 'X-WP-Nonce': 'test-nonce' } });
    return ((await response.json()).data || {}).amount;
  });
  commaError === '' && storedAmount === '7.5'
    ? pass('an amount with a decimal comma is accepted as that number')
    : fail('amount error ' + JSON.stringify(commaError) + ', stored ' + JSON.stringify(storedAmount));

  // ---- A coupon changed elsewhere says so, about a coupon ----
  await page.route('**/v1/coupons/7001', async (route) => {
    if (route.request().method() !== 'PATCH') return route.continue();
    await route.fulfill({
      status: 409,
      contentType: 'application/json',
      body: JSON.stringify({ code: 'kzsm_coupon_conflict', message: 'This coupon changed while you were editing it. Reload to see the current values.', data: { status: 409 } }),
    });
  });
  await page.fill('#kzsm-usageLimit', '30');
  await save();
  await page.waitForTimeout(700);
  await page.unroute('**/v1/coupons/7001');

  const couponConflict = await page.textContent('.kzsm-alert--warning').catch(() => '');
  couponConflict.includes('Someone else changed this coupon') && !couponConflict.includes('product')
    ? pass('a coupon changed elsewhere is called a coupon')
    : fail('conflict alert was ' + JSON.stringify(couponConflict));

  // ---- A save that was made but could not be shown ----
  // The store saved the coupon and only showing it afterwards failed. Left on
  // the form, an edited coupon still says it is unsaved and a new one invites
  // being created again, so the page goes to what was stored. The request goes
  // through, so the store really makes the change, and the page is told it
  // could not be shown.
  const savedNotShown = JSON.stringify({
    code: 'kzsm_saved_not_shown',
    message: 'Your change was saved, but this page could not show it. Reload the page to see it, rather than making the change again.',
    data: { status: 500 },
  });
  const answerSavedNotShown = (method) => async (route) => {
    if (route.request().method() !== method) return route.continue();
    await route.fetch();
    await route.fulfill({ status: 500, contentType: 'application/json', body: savedNotShown });
  };
  const toastText = () => page.$$eval('.kzsm-toast__body', (n) => n.map((x) => x.textContent.trim()).join(' | '));

  provokingServerErrors = true;

  await page.goto(BASE + '/manage/coupons/7001/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-code', { timeout: 6000 });
  await page.route('**/v1/coupons/7001', answerSavedNotShown('PATCH'));
  await page.fill('#kzsm-usageLimit', '40');
  await save();
  await page.waitForTimeout(900);
  await page.unroute('**/v1/coupons/7001');

  const editedBar = await page.textContent('.kzsm-savebar').catch(() => '');
  const editedLimit = await page.inputValue('#kzsm-usageLimit').catch(() => '');
  editedBar.includes('All changes saved') && editedLimit === '40' && (await toastText()).includes('Coupon saved')
    ? pass('an edit saved but not shown is read back and no longer called unsaved')
    : fail('save bar ' + JSON.stringify(editedBar) + ', limit ' + JSON.stringify(editedLimit) + ', toasts ' + JSON.stringify(await toastText()));

  await page.goto(BASE + '/manage/coupons/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-code', { timeout: 6000 });
  await page.route('**/v1/coupons', answerSavedNotShown('POST'));
  await page.fill('#kzsm-code', 'winter10');
  await page.fill('#kzsm-amount', '10');
  await save();
  await settle();
  await page.waitForTimeout(700);
  await page.unroute('**/v1/coupons');

  const listedCodes = await page.$$eval('.kzsm-table tbody .kzsm-code', (n) => n.map((x) => x.textContent.trim())).catch(() => []);
  /\/manage\/coupons\/$/.test(page.url()) && listedCodes.includes('winter10') && (await toastText()).includes('Coupon created')
    ? pass('a new coupon saved but not shown leaves the form for the list, where it is')
    : fail('after creating, url ' + page.url() + ', codes ' + JSON.stringify(listedCodes));

  provokingServerErrors = false;

  // ---- A used-up coupon explains itself ----
  await page.goto(BASE + '/manage/coupons/7003/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-code', { timeout: 6000 });
  const usedUp = await page.textContent('.kzsm-alert').catch(() => '');
  usedUp.includes('as many times as it is allowed')
    ? pass('a used-up coupon says why it has stopped working') : fail('notice was ' + JSON.stringify(usedUp));

  // ---- Removing one ----
  await page.goto(BASE + '/manage/coupons/', { waitUntil: 'networkidle' });
  await settle();
  const before = (await page.$$('.kzsm-table tbody tr')).length;

  await page.click('.kzsm-table tbody tr:nth-child(2) .kzsm-row-menu > button');
  await page.waitForTimeout(200);
  const menuItems = await page.$$eval('.kzsm-menu:not([hidden]) [role="menuitem"]', (n) => n.map((x) => x.textContent.trim()));
  menuItems.some((t) => t.includes('trash')) ? pass('a coupon can be removed from its row') : fail('menu items were ' + JSON.stringify(menuItems));

  await page.click('.kzsm-menu:not([hidden]) .kzsm-menu__item--danger');
  await page.waitForSelector('.kzsm-modal', { timeout: 4000 });
  const dialog = await page.textContent('.kzsm-modal__text');
  dialog.includes('trash') ? pass('removing says where it goes') : fail('dialog said ' + JSON.stringify(dialog));

  await page.click('.kzsm-modal__actions .kzsm-button--danger');
  await settle();
  const after = (await page.$$('.kzsm-table tbody tr')).length;
  after === before - 1 ? pass('the coupon is gone from the list') : fail(`rows went ${before} -> ${after}`);

  // ---- Which products and categories a code applies to ----
  // They are the rarer restrictions, folded under More restrictions while this
  // coupon uses none of them.
  await page.goto(BASE + '/manage/coupons/7001/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('#kzsm-more-restrictions', { timeout: 6000 });
  if ((await page.getAttribute('#kzsm-more-restrictions', 'aria-expanded')) !== 'true') await page.click('#kzsm-more-restrictions');
  await page.waitForSelector('.kzsm-picker', { timeout: 6000 });

  const visiblePickers = () => page.$$eval('.kzsm-picker', (nodes) => nodes.filter((n) => n.checkVisibility()).length);
  (await visiblePickers()) === 4
    ? pass('both product lists and both category lists can be edited')
    : fail('found ' + (await visiblePickers()) + ' pickers');

  // A catalogue is thousands of things, so products are searched for.
  await page.fill('#kzsm-products-search', 'cotton');
  await page.waitForTimeout(800);

  const offered = await page.$$eval('.kzsm-picker__option', (nodes) => nodes.map((n) => n.textContent));
  offered.length > 0 && offered.every((text) => /cotton/i.test(text))
    ? pass('searching offers the products that match') : fail('the search offered ' + JSON.stringify(offered));

  await page.locator('.kzsm-picker__option').first().click();
  await page.waitForTimeout(300);

  const chosen = await page.$$eval('.kzsm-chosen__item', (nodes) => nodes.map((n) => n.textContent.trim()));
  chosen.length === 1 && /cotton/i.test(chosen[0])
    ? pass('choosing one shows it by name, not by number') : fail('chips were ' + JSON.stringify(chosen));

  // The whole point: the choice has to reach the server.
  const pickerDirty = await page.textContent('.kzsm-savebar');
  /unsaved/i.test(pickerDirty)
    ? pass('choosing a product counts as a change') : fail('the save bar said ' + JSON.stringify(pickerDirty));

  let couponBody = null;
  await page.route('**/v1/coupons/7001', async (route) => {
    if (route.request().method() !== 'GET') couponBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });

  await save();
  await settle();
  await page.waitForTimeout(500);
  await page.unroute('**/v1/coupons/7001');

  couponBody && Array.isArray(couponBody.products) && couponBody.products.length === 1
    ? pass('the chosen product is sent when the coupon is saved')
    : fail('the save carried ' + JSON.stringify(couponBody));

  // Opened again, the product is still shown by name. The names arrive as a
  // list of {id, name}, and reading that list by product id is a different
  // thing from reading it by position. A restriction in use keeps More
  // restrictions open, so it is on screen, not merely in the page.
  await page.goto(BASE + '/manage/coupons/7001/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-picker', { state: 'attached', timeout: 6000 });
  const reopened = await page.$$eval('.kzsm-chosen__item', (nodes) => nodes.filter((n) => n.checkVisibility()).map((n) => n.textContent.trim()));
  reopened.length === 1 && /cotton/i.test(reopened[0])
    ? pass('a saved product restriction is shown by name when the coupon is opened again')
    : fail('reopened chips were ' + JSON.stringify(reopened));

  // Categories are a few dozen things, so they are offered whole.
  await page.selectOption('#kzsm-categories-choose', { index: 1 });
  await page.waitForTimeout(300);

  (await page.$$('.kzsm-chosen__item')).length === 2
    ? pass('a category can be added from the list') : fail('adding a category did not add a chip');

  // Removing puts it back, and that is a change too.
  await page.locator('.kzsm-chosen__remove').last().click();
  await page.waitForTimeout(300);

  (await page.$$('.kzsm-chosen__item')).length === 1
    ? pass('removing one takes it off the list') : fail('removing did not take the chip off');

  // ---- Responsive ----
  for (const width of [1280, 768, 390]) {
    await page.setViewportSize({ width, height: 900 });
    await page.waitForTimeout(150);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    overflow ? fail(`coupon screen overflows at ${width}px`) : pass(`coupon screen has no horizontal overflow at ${width}px`);
  }

  await page.setViewportSize({ width: 1280, height: 900 });
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/coupons.png', fullPage: false });

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 4)));
  failed.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failed.slice(0, 4)));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
