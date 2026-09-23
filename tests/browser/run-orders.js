// Browser checks for the orders screens. Throwaway harness, not plugin code.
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
  await page.goto(BASE + '/manage/orders/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 });

  const rows = (await page.$$('.kzsm-table tbody tr')).length;
  rows === 14 ? pass(`the orders list shows ${rows} orders`) : fail('row count was ' + rows);

  // A list row carries who, when and how much — not the customer's address.
  const listText = await page.textContent('.kzsm-table');
  !listText.includes('Mill Lane') && !listText.includes('@example.com')
    ? pass('the list carries no addresses or emails')
    : fail('the list leaked customer detail');

  const statuses = await page.$$eval('.kzsm-table tbody .kzsm-badge', (n) => n.map((x) => x.textContent.trim()));
  statuses.length === 14 ? pass('every order shows its status') : fail('status badges were ' + statuses.length);

  // ---- Filters ----
  await page.selectOption('#kzsm-orders-status', 'completed');
  await settle();
  const completed = await page.$$eval('.kzsm-table tbody .kzsm-badge', (n) => n.map((x) => x.textContent.trim()));
  completed.length > 0 && completed.every((s) => s === 'Completed')
    ? pass('the status filter applies') : fail('filtered statuses were ' + JSON.stringify(completed));

  await page.selectOption('#kzsm-orders-status', '');
  await settle();

  await page.fill('#kzsm-orders-from', '2026-09-08');
  await settle();
  const dated = (await page.$$('.kzsm-table tbody tr')).length;
  dated > 0 && dated < 14 ? pass(`the date filter narrows the list to ${dated}`) : fail('date filter gave ' + dated + ' rows');

  await page.fill('#kzsm-orders-from', '');
  await settle();

  // ---- Search ----
  await page.fill('#kzsm-orders-search', 'aisha');
  await settle();
  const searched = await page.$$eval('.kzsm-table tbody td:nth-child(2) .kzsm-table__primary', (n) => n.map((x) => x.textContent.trim()));
  searched.length > 0 && searched.every((t) => t === 'Aisha Rahman')
    ? pass('searching by customer name works') : fail('search results were ' + JSON.stringify(searched));

  await page.fill('#kzsm-orders-search', 'zzzznothing');
  await settle();
  const emptyTitle = await page.textContent('.kzsm-empty__title').catch(() => '');
  emptyTitle.includes('No orders match') ? pass('an empty search says so') : fail('empty title was ' + JSON.stringify(emptyTitle));

  await page.click('.kzsm-empty .kzsm-button');
  await settle();
  (await page.$$('.kzsm-table tbody tr')).length === 14 ? pass('clear filters restores the list') : fail('clearing did not restore the list');

  // ---- The order screen ----
  await page.click('.kzsm-table tbody tr:first-child td:first-child a');
  await page.waitForSelector('#kzsm-order-status', { timeout: 6000 });

  const title = await page.textContent('.kzsm-topbar__title');
  /Order #\d+/.test(title) ? pass('the order screen is titled by its number') : fail('title was ' + JSON.stringify(title));

  const sections = await page.$$eval('.kzsm-section__title', (n) => n.map((x) => x.textContent.trim()));
  ['What was bought', 'History and notes', 'Where this order is', 'Customer'].every((s) => sections.includes(s))
    ? pass('the order screen groups what it shows') : fail('sections were ' + JSON.stringify(sections));

  const address = await page.textContent('.kzsm-address').catch(() => '');
  address.includes('Mill Lane') ? pass('the address is shown on the order itself') : fail('address was ' + JSON.stringify(address));

  const lines = (await page.$$('.kzsm-table tbody tr')).length;
  lines > 0 ? pass(`the order lists ${lines} purchased lines`) : fail('no order lines rendered');

  // From here on, a known order: which statuses are offered depends on the one
  // the order is already in, and the first row's status shifts with the date
  // sort. Order 5000 is processing, so cancelling and completing are both open.
  await page.goto(BASE + '/manage/orders/5000/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-order-status', { timeout: 6000 });

  // ---- Statuses the portal will not set ----
  // Marking an order refunded without refunding money is a lie told to whoever
  // reads it next, so the portal does not offer it.
  const offered = await page.$$eval('#kzsm-order-status option', (n) => n.map((x) => x.value).filter(Boolean));
  !offered.includes('refunded') && !offered.includes('failed') && offered.includes('completed')
    ? pass('refunded and failed are not offered; the fulfilment statuses are')
    : fail('statuses offered were ' + JSON.stringify(offered));

  // ---- The consequences are stated before the press ----
  await page.selectOption('#kzsm-order-status', 'cancelled');
  await page.waitForTimeout(150);
  const warning = await page.textContent('#kzsm-order-status ~ .kzsm-help, .kzsm-fieldset .kzsm-help:last-of-type').catch(() => '');
  const bodyText = await page.textContent('.kzsm-editor__side');
  bodyText.includes('put back') && bodyText.includes('emailed')
    ? pass('cancelling says it puts stock back and may email the customer')
    : fail('consequence text was ' + JSON.stringify(warning || bodyText.slice(0, 160)));

  await page.selectOption('#kzsm-order-status', 'completed');
  await page.waitForTimeout(150);
  const completeText = await page.textContent('.kzsm-editor__side');
  completeText.includes('taken off your shelves')
    ? pass('completing says it takes stock off the shelves') : fail('completion text did not mention stock');

  // ---- Applying a status confirms first ----
  await page.click('.kzsm-editor__side .kzsm-button--primary');
  await page.waitForSelector('.kzsm-modal', { timeout: 4000 });
  const dialogText = await page.textContent('.kzsm-modal__text');
  dialogText.includes('taken off your shelves') ? pass('the confirmation repeats what will happen') : fail('dialog said ' + JSON.stringify(dialogText));

  let statusBody = null;
  await page.route('**/v1/orders/*', async (route) => {
    if (route.request().method() === 'PATCH') statusBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await page.click('.kzsm-modal__actions .kzsm-button--primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/orders/*');

  statusBody && statusBody.status === 'completed' && statusBody.version
    ? pass('the status change carries the version token') : fail('status body was ' + JSON.stringify(statusBody));

  const nowSays = await page.textContent('.kzsm-editor__side');
  nowSays.includes('currently Completed') ? pass('the screen shows the new status') : fail('status text did not update');

  // ---- A stale change is refused ----
  await page.route('**/v1/orders/*', async (route) => {
    if (route.request().method() !== 'PATCH') return route.continue();
    await route.fulfill({
      status: 409,
      contentType: 'application/json',
      body: JSON.stringify({ code: 'kzsm_order_conflict', message: 'This order changed while you were looking at it. Reload to see where it is now.', data: { status: 409 } }),
    });
  });
  await page.selectOption('#kzsm-order-status', 'on-hold');
  await page.click('.kzsm-editor__side .kzsm-button--primary');
  await page.waitForSelector('.kzsm-modal', { timeout: 4000 });
  await page.click('.kzsm-modal__actions .kzsm-button--primary');
  await page.waitForTimeout(600);
  await page.unroute('**/v1/orders/*');

  const conflict = await page.textContent('.kzsm-alert--warning').catch(() => '');
  conflict.includes('changed while you were looking')
    ? pass('a stale status change is refused and says why') : fail('conflict text was ' + JSON.stringify(conflict));

  // ---- Notes ----
  await page.goto(BASE + '/manage/orders/5000/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-order-note', { timeout: 6000 });

  await page.fill('#kzsm-order-note', 'Called the customer about delivery.');
  await page.click('.kzsm-editor__main .kzsm-button--secondary');
  await page.waitForTimeout(700);

  const notes = await page.$$eval('.kzsm-note p:first-child', (n) => n.map((x) => x.textContent.trim()));
  notes.includes('Called the customer about delivery.')
    ? pass('a note is added and shown in the history') : fail('notes were ' + JSON.stringify(notes));

  const customerFlagOff = await page.$$eval('.kzsm-note--customer', (n) => n.length);
  customerFlagOff === 0 ? pass('a team note is not marked as sent to the customer') : fail('the note was marked as emailed');

  // ---- Working through the run, rather than back to the list each time ----
  await page.goto(BASE + '/manage/orders/5003/', { waitUntil: 'networkidle' });
  await settle();

  (await page.$$('.kzsm-orderbar__queue')).length === 0
    ? pass('an order reached by a link is offered no place in a run')
    : fail('a deep link claimed a position in a queue it could not know');

  await page.goto(BASE + '/manage/orders/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr');

  const listedIds = await page.$$eval('.kzsm-table tbody a[data-path^="/orders/"]', (links) =>
    links.map((a) => a.dataset.path));

  await page.locator('.kzsm-table tbody a[data-path^="/orders/"]').nth(1).click();
  await settle();
  await page.waitForTimeout(400);

  const place = (await page.textContent('.kzsm-orderbar__queue')) || '';
  place.includes('2 of ' + listedIds.length)
    ? pass('an order opened from the list knows where it sits in it')
    : fail('the position said ' + JSON.stringify(place.trim()));

  await page.getByRole('link', { name: 'Next' }).click();
  await settle();
  await page.waitForTimeout(400);

  page.url().includes(listedIds[2].replace(/^\//, ''))
    ? pass('Next moves to the next order in that run')
    : fail('Next went to ' + page.url());

  await page.getByRole('link', { name: 'Previous' }).click();
  await settle();
  await page.waitForTimeout(400);

  page.url().includes(listedIds[1].replace(/^\//, ''))
    ? pass('Previous comes back') : fail('Previous went to ' + page.url());

  // A filtered list is a different run, and the run is what the list showed.
  await page.goto(BASE + '/manage/orders/', { waitUntil: 'networkidle' });
  await settle();
  await page.selectOption('#kzsm-orders-status', 'processing');
  await settle();
  await page.waitForTimeout(500);

  const processingCount = (await page.$$('.kzsm-table tbody tr')).length;

  await page.locator('.kzsm-table tbody a[data-path^="/orders/"]').first().click();
  await settle();
  await page.waitForTimeout(400);

  const filteredPlace = (await page.textContent('.kzsm-orderbar__queue')) || '';
  filteredPlace.includes('1 of ' + processingCount) && /Processing/i.test(filteredPlace)
    ? pass('filtering the list changes the run, and the screen says which run')
    : fail('the filtered position said ' + JSON.stringify(filteredPlace.trim()));

  // ---- Printing ----
  (await page.getByRole('button', { name: 'Print' }).count()) === 1
    ? pass('an order offers to print itself') : fail('no print button on the order');

  const chromeIsDropped = await page.evaluate(() =>
    Array.from(document.styleSheets).some((sheet) => {
      try {
        return Array.from(sheet.cssRules).some((rule) =>
          rule.conditionText === 'print' &&
          Array.from(rule.cssRules || []).some((inner) =>
            inner.selectorText && inner.selectorText.includes('.kzsm-orderbar')));
      } catch (error) {
        return false;
      }
    }));
  chromeIsDropped
    ? pass('the screen\'s own chrome is dropped from the printed page')
    : fail('the order bar would print on the packing slip');

  // ---- Responsive ----
  for (const width of [1280, 768, 390]) {
    await page.setViewportSize({ width, height: 900 });
    await page.waitForTimeout(150);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    overflow ? fail(`order screen overflows at ${width}px`) : pass(`order screen has no horizontal overflow at ${width}px`);
  }

  await page.setViewportSize({ width: 1280, height: 900 });
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/orders.png', fullPage: false });

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 4)));
  failed.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failed.slice(0, 4)));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
