// Browser checks for the stock screen. Throwaway harness, not plugin code.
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

  // ---- The screen exists and is reachable ----
  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  const navPaths = await page.$$eval('.kzsm-nav__link', (n) => n.map((x) => x.dataset.path));
  navPaths.includes('/inventory') ? pass('Inventory is in the navigation') : fail('nav was ' + JSON.stringify(navPaths));

  await page.click('.kzsm-nav__link[data-path="/inventory"]');
  await settle();
  await page.waitForSelector('.kzsm-stock', { timeout: 6000 });

  const lines = (await page.$$('.kzsm-stock')).length;
  lines > 0 ? pass(`the stock screen lists ${lines} lines`) : fail('no stock lines rendered');

  // ---- A variable product's stock lives on its variations ----
  // Showing only products would show nothing useful for exactly the products
  // whose stock is hardest to keep track of.
  const childLines = (await page.$$('.kzsm-stock--child')).length;
  childLines >= 2 ? pass('a variable product opens to show its variations') : fail('child lines were ' + childLines);

  const parentSaysSo = await page.$$eval('.kzsm-stock', (nodes) =>
    nodes.some((node) => !node.classList.contains('kzsm-stock--child')
      && node.textContent.includes('Stock is kept on each variation')));
  parentSaysSo ? pass('the product line says where its stock is kept') : fail('the parent line offered a control it should not');

  // ---- Inline editing ----
  const firstQuantity = page.locator('.kzsm-stock__quantity').first();
  const firstSave = page.locator('.kzsm-stock__controls .kzsm-button--primary').first();

  await firstSave.isDisabled() ? pass('a line with no change cannot be saved') : fail('save was enabled on an untouched line');

  const before = await firstQuantity.inputValue();
  await firstQuantity.fill(String(Number(before || 0) + 7));
  await page.waitForTimeout(150);
  await firstSave.isDisabled() ? fail('save stayed disabled after typing') : pass('typing a number enables that line’s save');

  // The save carries the version token, which is what stops a stock take
  // silently undoing sales made while the screen was open.
  let stockBody = null;
  await page.route('**/v1/inventory/*', async (route) => {
    if (route.request().method() === 'PATCH') stockBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await firstSave.click();
  await settle();

  stockBody && stockBody.version && 'stockQuantity' in stockBody
    && !('regularPrice' in stockBody) && !('name' in stockBody)
    ? pass('a stock save carries the version and only stock fields')
    : fail('stock body was ' + JSON.stringify(stockBody));

  await page.unroute('**/v1/inventory/*');

  const after = await page.locator('.kzsm-stock__quantity').first().inputValue();
  after === String(Number(before || 0) + 7) ? pass('the saved number is shown back') : fail(`expected ${Number(before || 0) + 7}, got ${after}`);

  // ---- A stale save is refused ----
  await page.route('**/v1/inventory/*', async (route) => {
    if (route.request().method() !== 'PATCH') return route.continue();
    await route.fulfill({
      status: 409,
      contentType: 'application/json',
      body: JSON.stringify({ code: 'kzsm_stock_conflict', message: 'The stock for this item changed while this screen was open. Reload to see the current numbers.', data: { status: 409 } }),
    });
  });
  await page.locator('.kzsm-stock__quantity').first().fill('4');
  await page.waitForTimeout(150);
  await page.locator('.kzsm-stock__controls .kzsm-button--primary').first().click();
  await page.waitForTimeout(500);
  await page.unroute('**/v1/inventory/*');

  const conflict = await page.textContent('.kzsm-alert--warning').catch(() => '');
  conflict.includes('changed while this screen was open')
    ? pass('a stale stock save is refused and says why') : fail('conflict text was ' + JSON.stringify(conflict));

  // ---- Filters ----
  await page.goto(BASE + '/manage/inventory/', { waitUntil: 'networkidle' });
  await settle();

  await page.selectOption('#kzsm-inventory-filter', 'lowstock');
  await settle();
  const lowRows = (await page.$$('.kzsm-stock')).length;
  const lowBadges = (await page.$$('.kzsm-badge')).length;
  lowRows > 0 && lowBadges > 0 ? pass('the running-low filter narrows the list') : fail(`low filter gave ${lowRows} lines, ${lowBadges} badges`);

  await page.selectOption('#kzsm-inventory-filter', 'outofstock');
  await settle();
  const outLabels = await page.$$eval('.kzsm-stock select', (n) => n.map((x) => x.value));
  const allOut = outLabels.length === 0 || outLabels.every((v) => v === 'outofstock');
  allOut ? pass('the out-of-stock filter applies') : fail('statuses were ' + JSON.stringify(outLabels.slice(0, 4)));

  await page.selectOption('#kzsm-inventory-filter', 'all');
  await settle();

  // ---- Search reaches a variation's own code ----
  // A stock take is usually done from a code on a label, and that code often
  // belongs to the variation rather than the product.
  await page.fill('#kzsm-inventory-search', 'WS-9002');
  await settle();
  const searched = await page.$$eval('.kzsm-stock:not(.kzsm-stock--child) .kzsm-table__primary', (n) => n.map((x) => x.textContent.trim()));
  searched.length === 1 ? pass('searching a variation code finds its product') : fail('search gave ' + JSON.stringify(searched));

  await page.fill('#kzsm-inventory-search', 'zzzznothing');
  await settle();
  const emptyTitle = await page.textContent('.kzsm-empty__title').catch(() => '');
  emptyTitle.includes('Nothing matches') ? pass('an empty search says so and offers a way back') : fail('empty title was ' + JSON.stringify(emptyTitle));

  await page.click('.kzsm-empty .kzsm-button');
  await settle();
  const restored = (await page.$$('.kzsm-stock')).length;
  restored > 0 ? pass('clear filters brings the list back') : fail('nothing came back after clearing');

  // ---- Responsive ----
  for (const width of [1280, 768, 390]) {
    await page.setViewportSize({ width, height: 900 });
    await page.waitForTimeout(150);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
    overflow ? fail(`stock screen overflows at ${width}px`) : pass(`stock screen has no horizontal overflow at ${width}px`);
  }

  await page.setViewportSize({ width: 1280, height: 900 });
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/inventory.png', fullPage: false });

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 4)));
  failed.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failed.slice(0, 4)));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
