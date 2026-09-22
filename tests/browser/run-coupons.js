// Browser checks for the coupon screens. Throwaway harness, not plugin code.
const { chromium } = require('playwright');

const BASE = 'http://localhost:8765';
const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  const consoleErrors = [];
  const failed = [];

  page.on('console', (m) => {
    const text = m.text();
    if (m.type() === 'error' && !/Failed to load resource: the server responded with a status of 4\d\d/.test(text)) {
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

  const addAction = await page.textContent('.kzsm-topbar__actions .kzsm-button').catch(() => '');
  addAction.includes('Add coupon') ? pass('Add coupon is the contextual action') : fail('top bar action was ' + JSON.stringify(addAction));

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
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);

  const codeError = await page.evaluate(() => {
    const control = document.querySelector('#kzsm-code');
    const wrapper = control && control.closest('.kzsm-field');
    const error = wrapper && wrapper.querySelector('.kzsm-error');
    return error && !error.hidden ? error.textContent.trim() : '';
  });
  codeError.includes('already uses that code')
    ? pass('a duplicate code is refused against that field') : fail('code error was ' + JSON.stringify(codeError));

  // A percentage above a hundred is always a typo, and WooCommerce would
  // happily store it and take the whole order off.
  await page.fill('#kzsm-code', 'autumn30');
  await page.fill('#kzsm-amount', '150');
  await page.click('.kzsm-savebar .kzsm-button--primary');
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
  await page.click('.kzsm-savebar .kzsm-button--primary');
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
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/coupons/7001');

  saveBody && saveBody.usageLimit === '25' && saveBody.version
    && !('code' in saveBody) && !('amount' in saveBody)
    ? pass('a save carries only what changed, with its version')
    : fail('save body was ' + JSON.stringify(saveBody));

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
