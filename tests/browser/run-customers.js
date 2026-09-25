// Browser checks for the customers screen. Throwaway harness, not plugin code.
//
// The screen is read-only and narrow on purpose, so most of what is worth
// checking is what it does *not* do: no editing, no account details, and no
// figure that disagrees with the orders it was worked out from.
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
  await page.goto(BASE + '/manage/customers/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 });

  const navPaths = await page.$$eval('.kzsm-sidebar a[data-path]', (nodes) => nodes.map((n) => n.dataset.path));
  navPaths.includes('/customers') ? pass('Customers is in the navigation') : fail('nav was ' + JSON.stringify(navPaths));

  const rows = (await page.$$('.kzsm-table tbody tr')).length;
  rows > 0 ? pass(`the customers screen lists ${rows} people`) : fail('no customers were listed');

  // ---- The figures agree with the orders they came from ----
  const first = await page.$eval('.kzsm-table tbody tr', (row) => ({
    name: (row.querySelector('.kzsm-table__primary') || {}).textContent || '',
    email: (row.querySelector('a[href^="mailto:"]') || {}).textContent || '',
    orders: (row.querySelector('td[data-column="orders"]') || {}).textContent || '',
    spent: (row.querySelector('td[data-column="spent"]') || {}).textContent || '',
  }));

  first.email.includes('@') ? pass('a customer is shown with the address they ordered with') : fail('no email in the first row');

  // Highest spend first is the default, so the list should be descending.
  const spends = await page.$$eval('.kzsm-table tbody td[data-column="spent"]', (cells) =>
    cells.map((cell) => Number((cell.textContent || '').replace(/[^0-9.]/g, ''))));
  spends.length > 1 && spends.every((v, i) => i === 0 || spends[i - 1] >= v)
    ? pass('the biggest spenders are at the top') : fail('spends were ' + JSON.stringify(spends));

  // The orders behind the figure are the same orders the orders screen lists.
  const detail = await page.request.get(BASE + '/wp-json/kanzoo-store-manager/v1/customers?per_page=1');
  const top = (await detail.json()).data[0];
  const one = await page.request.get(BASE + '/wp-json/kanzoo-store-manager/v1/customers/' + top.id);
  const full = (await one.json()).data;

  full.orderList.length === top.orders
    ? pass('the order count matches the orders behind it')
    : fail(`counted ${top.orders} but listed ${full.orderList.length}`);

  const summed = full.orderList.reduce((total, order) => total + order.total, 0);
  Math.abs(summed - top.spent) < 0.011
    ? pass('the total spent matches those orders added up')
    : fail(`total said ${top.spent} but the orders add to ${summed}`);

  // ---- Opening somebody's orders ----
  await page.locator('.kzsm-table tbody tr').first().getByRole('button', { name: 'Order history' }).click();
  await page.waitForTimeout(700);

  const listed = await page.$$('.kzsm-customer-orders__list li');
  listed.length === top.orders ? pass('their orders open under their name') : fail('opened ' + listed.length + ' orders');

  const orderLink = await page.$eval('.kzsm-customer-orders__list a', (a) => a.dataset.path || '');
  /^\/orders\/\d+$/.test(orderLink) ? pass('each one links to the order itself') : fail('the link went to ' + orderLink);

  // The panel opens inside the wide column, so nothing in it is cut off.
  const clipped = await page.$eval('.kzsm-customer-orders', (panel) => {
    const cell = panel.closest('td');
    return !cell || panel.getBoundingClientRect().right > cell.getBoundingClientRect().right + 1;
  });
  clipped ? fail('the open orders were cut off by their column') : pass('nothing in the open list is cut off');

  await page.locator('.kzsm-table tbody tr').first().getByRole('button', { name: 'Order history' }).click();
  await page.waitForTimeout(300);
  await page.$('.kzsm-customer-orders:not([hidden])')
    ? fail('pressing again left the list open') : pass('pressing again closes it');

  // ---- Search ----
  await page.fill('#kzsm-customer-search', top.email);
  await settle();
  await page.waitForTimeout(500);

  const found = await page.$$eval('.kzsm-table tbody tr', (nodes) => nodes.length);
  found === 1 ? pass('searching an address finds that one person') : fail('the search found ' + found);

  await page.fill('#kzsm-customer-search', 'nobody-by-this-name');
  await settle();
  await page.waitForTimeout(500);

  const emptyText = await page.textContent('.kzsm-empty').catch(() => '');
  emptyText.includes('No customers match')
    ? pass('a search with no matches says so') : fail('the empty state said ' + JSON.stringify(emptyText));

  await page.getByRole('button', { name: 'Clear search' }).click();
  await settle();
  await page.waitForTimeout(400);
  (await page.$$('.kzsm-table tbody tr')).length > 1
    ? pass('clearing the search brings everyone back') : fail('the list did not come back');

  // ---- What it deliberately does not offer ----
  const editable = await page.$$eval('.kzsm-page input:not([type="search"]), .kzsm-page textarea', (n) => n.length);
  editable === 0 ? pass('there is nothing on this screen to edit') : fail(editable + ' editable controls were offered');

  const body = (await page.textContent('.kzsm-page')) || '';
  !/role|capabilit|password|username/i.test(body)
    ? pass('no account details are shown') : fail('the screen mentioned account details');

  // ---- Responsive ----
  for (const width of [1280, 768, 390]) {
    await page.setViewportSize({ width, height: 900 });
    await page.waitForTimeout(150);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    overflow ? fail(`customers screen overflows at ${width}px`) : pass(`customers screen has no horizontal overflow at ${width}px`);
  }

  await page.setViewportSize({ width: 1280, height: 900 });
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/customers.png', fullPage: false });

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 4)));
  failed.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failed.slice(0, 4)));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
