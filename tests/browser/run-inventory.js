// Browser checks for the stock screen. Throwaway harness, not plugin code.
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

  // ---- Inline editing, saved as a shelf rather than a line at a time ----
  const savebar = page.locator('.kzsm-stock-savebar');
  const saveAll = savebar.locator('.kzsm-button--primary');
  // Discard is a quiet ghost button since 1.3, so Save stays the one thing the bar leads with.
  const discardAll = savebar.locator('.kzsm-savebar .kzsm-button--ghost');

  await savebar.isHidden() ? pass('the save bar stays away until something is edited') : fail('the save bar was showing on an untouched screen');

  const quantities = page.locator('.kzsm-stock__quantity');
  const firstQuantity = quantities.first();
  const before = await firstQuantity.inputValue();

  await firstQuantity.fill(String(Number(before || 0) + 7));
  await page.waitForTimeout(150);

  await savebar.isVisible() ? pass('editing a line brings up the save bar') : fail('the save bar did not appear');
  (await savebar.textContent() || '').includes('1 line to save')
    ? pass('the bar says how many lines are waiting') : fail('the bar said ' + JSON.stringify(await savebar.textContent()));

  await firstQuantity.evaluate((node) => node.classList.contains('is-dirty'))
    ? pass('an edited line is marked as unsaved') : fail('the edited line looked the same as the rest');

  // A second line, because saving a shelf in one press is the whole point.
  const second = quantities.nth(1);
  const secondBefore = await second.inputValue();
  await second.fill(String(Number(secondBefore || 0) + 3));
  await page.waitForTimeout(150);

  (await savebar.textContent() || '').includes('2 lines to save')
    ? pass('a second edited line is counted too') : fail('the bar said ' + JSON.stringify(await savebar.textContent()));

  // Every line carries its own version, which is what stops a stock take
  // silently undoing sales made while the screen was open.
  let batchBody = null;
  await page.route('**/v1/inventory/batch', async (route) => {
    if (route.request().method() === 'POST') batchBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });

  await saveAll.click();
  await settle();
  await page.unroute('**/v1/inventory/batch');

  const sent = (batchBody && batchBody.items) || [];
  sent.length === 2 && sent.every((item) => item.version && 'stockQuantity' in item)
    && !sent.some((item) => 'regularPrice' in item || 'name' in item)
    ? pass('both lines go in one request, each with its own version and only stock fields')
    : fail('batch body was ' + JSON.stringify(batchBody));

  const after = await page.locator('.kzsm-stock__quantity').first().inputValue();
  after === String(Number(before || 0) + 7) ? pass('the saved number is shown back') : fail(`expected ${Number(before || 0) + 7}, got ${after}`);

  await savebar.isHidden() ? pass('the bar goes away once everything is saved') : fail('the bar stayed after a clean save');

  // ---- One stale line does not cost the rest of the shelf ----
  const thirdBefore = await quantities.first().inputValue();
  await quantities.first().fill(String(Number(thirdBefore || 0) + 1));
  await quantities.nth(1).fill('12');
  await page.waitForTimeout(150);

  const staleId = await page.locator('.kzsm-stock__quantity').first().evaluate((node) => node.id.replace('kzsm-stock-', ''));

  await page.route('**/v1/inventory/batch', async (route) => {
    const body = JSON.parse(route.request().postData() || '{}');
    const others = (body.items || []).filter((item) => String(item.id) !== staleId).map((item) => Number(item.id));

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ data: {
        saved: others,
        failed: [ { id: Number(staleId), code: 'kzsm_stock_conflict',
          message: 'The stock for this item changed while this screen was open. Reload to see the current numbers.' } ],
        rows: [],
      } }),
    });
  });

  await saveAll.click();
  await page.waitForTimeout(600);
  await page.unroute('**/v1/inventory/batch');

  const conflict = await page.textContent('.kzsm-alert--warning').catch(() => '');
  conflict.includes('changed while this screen was open')
    ? pass('a stale line is refused and says why, on that line') : fail('conflict text was ' + JSON.stringify(conflict));

  (await savebar.textContent() || '').includes('1 line to save')
    ? pass('only the refused line is still waiting; the rest of the shelf saved')
    : fail('after a partial save the bar said ' + JSON.stringify(await savebar.textContent()));

  // ---- Discarding goes back to what the shop actually holds ----
  await discardAll.click();
  await settle();

  await savebar.isHidden() ? pass('discarding clears the waiting lines') : fail('the bar stayed after discarding');

  // ---- Stock shown where WooCommerce keeps it ----
  // Oak salad servers count stock on the product itself: its line holds the
  // number, the variation drawing on it says so, and the one counting its own
  // keeps its own number. The screen used to show no number anywhere for such
  // a product, and two messages that contradicted each other.
  await page.fill('#kzsm-inventory-search', 'Oak salad');
  await settle();

  const oakText = (await page.textContent('.kzsm-card')) || '';
  (await page.$('#kzsm-stock-114')) && !oakText.includes('Stock is kept on each variation')
    ? pass('a product counting its own stock shows its number on its own line')
    : fail('the product line was ' + JSON.stringify(oakText.slice(0, 160)));
  (await page.$('#kzsm-stock-9011')) === null && oakText.includes('Counted on the product')
    ? pass('its variation drawing on that number says so, with no control') : fail('the drawing variation offered a control');
  (await page.$('#kzsm-stock-9012')) ? pass('its variation counting its own keeps its own number') : fail('the counting variation lost its control');

  // A grouped product keeps no stock of its own; it says where the stock is.
  await page.fill('#kzsm-inventory-search', 'Woven storage');
  await settle();
  const groupedText = (await page.textContent('.kzsm-card')) || '';
  groupedText.includes('Stock is kept on each product in this group')
    && (await page.$('#kzsm-stock-105')) === null && (await page.$('#kzsm-status-105')) === null
    ? pass('a grouped product offers no control, and says why') : fail('the grouped line was ' + JSON.stringify(groupedText.slice(0, 160)));

  // External products and products with no variations yet, as the server
  // describes them: neither is offered a control WooCommerce would refuse or
  // overwrite.
  await page.route('**/v1/inventory?*', async (route) => {
    const blank = { managed: false, quantity: '', status: 'instock', statusLabel: 'In stock', backorders: 'no', lowStockAmount: '', isLow: false };
    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ data: [
        { id: 801, name: 'Pottery course voucher', sku: '', type: 'external', typeLabel: 'External/Affiliate product', status: 'publish', image: null,
          holdsStock: false, stockNote: 'external', stock: blank, version: '1:n', canEdit: true, variations: [] },
        { id: 802, name: 'Linen shirt', sku: '', type: 'variable', typeLabel: 'Variable product', status: 'draft', image: null,
          holdsStock: false, stockNote: 'noVariations', stock: { ...blank, status: 'outofstock' }, version: '1:n', canEdit: true, variations: [] },
      ], meta: { pagination: { page: 1, perPage: 20, total: 2 } } }),
    });
  });
  await page.fill('#kzsm-inventory-search', 'described');
  await settle();
  const described = (await page.textContent('.kzsm-page')) || '';
  described.includes('Sold on another website') && described.includes('no variations yet')
    && (await page.$('#kzsm-status-801')) === null && (await page.$('#kzsm-status-802')) === null
    ? pass('an external product and one with no variations say why they have no control')
    : fail('the page said ' + JSON.stringify(described.slice(0, 200)));
  await page.unroute('**/v1/inventory?*');

  // ---- After a partial save, the saved lines carry on from what was saved ----
  // The saved lines used to keep the version they were drawn with, so the next
  // change to one of them was refused as somebody else's, and typing one back
  // to its old number was not seen as a change at all.
  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');
  await page.goto(BASE + '/manage/inventory/', { waitUntil: 'networkidle' });
  await settle();

  // Somebody else changes the picture hooks while the screen is open.
  await page.request.patch(BASE + '/wp-json/kanzoo-store-manager/v1/inventory/111', { data: { stockQuantity: '9' } });

  await page.fill('#kzsm-stock-111', '40');
  await page.fill('#kzsm-stock-9012', '7');
  await page.waitForTimeout(150);
  await saveAll.click();
  await page.waitForTimeout(800);

  (await savebar.textContent() || '').includes('1 line to save')
    ? pass('the stale line is refused and the variation beside it saves') : fail('after the save the bar said ' + JSON.stringify(await savebar.textContent()));

  await page.fill('#kzsm-stock-9012', '4');
  await page.waitForTimeout(150);
  (await savebar.textContent() || '').includes('2 lines to save')
    ? pass('typing a saved line back to its old number counts as a change') : fail('the bar said ' + JSON.stringify(await savebar.textContent()));

  // The variation's save moved its product's version on too. The product's
  // line was not edited, and must still save.
  await page.fill('#kzsm-stock-9012', '8');
  await page.fill('#kzsm-stock-114', '5');
  await page.waitForTimeout(150);

  let secondResult = null;
  page.on('response', async (response) => {
    if (response.url().includes('/v1/inventory/batch') && response.request().method() === 'POST') {
      secondResult = (await response.json().catch(() => ({}))).data || null;
    }
  });
  await saveAll.click();
  await page.waitForTimeout(800);

  secondResult && JSON.stringify(secondResult.failed.map((f) => f.id)) === '[111]'
    && secondResult.saved.includes(114) && secondResult.saved.includes(9012)
    ? pass('the saved variation and its product save again; only the stale line is still refused')
    : fail('the second save gave ' + JSON.stringify(secondResult && { saved: secondResult.saved, failed: secondResult.failed }));

  await discardAll.click();
  await settle();

  // ---- Filters ----
  await page.goto(BASE + '/manage/inventory/', { waitUntil: 'networkidle' });
  await settle();

  await page.selectOption('#kzsm-inventory-filter', 'lowstock');
  await settle();
  const lowRows = (await page.$$('.kzsm-stock')).length;
  // Lines now carry a badge for sold out and backorder too, so only the
  // low-stock ones say the filter kept the lines it is named for.
  const lowBadges = await page.$$eval('.kzsm-stock-list .kzsm-badge', (n) => n.filter((x) => x.textContent.trim() === 'Low stock').length);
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

  // ---- A stock take: count one item, search for the next ----
  // Every search used to rebuild the rows and throw away what was typed.
  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');
  await page.goto(BASE + '/manage/inventory/', { waitUntil: 'networkidle' });
  await settle();

  await page.fill('#kzsm-stock-111', '41');
  await page.fill('#kzsm-inventory-search', 'Oak salad');
  await settle();
  (await savebar.isVisible()) && (await savebar.textContent() || '').includes('1 line to save')
    ? pass('a count typed before a search is still waiting after it') : fail('after searching the bar said ' + JSON.stringify(await savebar.textContent()));

  await page.fill('#kzsm-stock-9012', '6');
  await page.fill('#kzsm-inventory-search', '');
  await settle();
  (await page.inputValue('#kzsm-stock-111').catch(() => '')) === '41'
    ? pass('the line shows what was typed when it comes back into view') : fail('the line came back showing ' + JSON.stringify(await page.inputValue('#kzsm-stock-111').catch(() => '')));

  let takeBody = null;
  await page.route('**/v1/inventory/batch', async (route) => {
    if (route.request().method() === 'POST') takeBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await saveAll.click({ timeout: 3000 }).catch(() => fail('there was nothing left to save'));
  await settle();
  await page.unroute('**/v1/inventory/batch');

  const takeItems = ((takeBody && takeBody.items) || []).map((item) => `${item.id}:${item.stockQuantity}`).sort();
  JSON.stringify(takeItems) === JSON.stringify(['111:41', '9012:6'])
    ? pass('both counts are saved together, including the one no longer on screen') : fail('the save sent ' + JSON.stringify(takeItems));

  // Leaving with a count waiting asks first.
  await page.fill('#kzsm-stock-111', '43');
  await page.click('.kzsm-nav__link[data-path="/products"]');
  await page.waitForTimeout(300);
  const leaveAsked = await page.isVisible('.kzsm-modal');
  leaveAsked ? pass('leaving with a count waiting asks first') : fail('the screen was left without asking');
  if (leaveAsked) {
    await page.click('.kzsm-modal__actions .kzsm-button--secondary');
    await page.waitForTimeout(200);
    page.url().includes('/manage/inventory') && (await page.inputValue('#kzsm-stock-111')) === '43'
      ? pass('Keep editing stays with the count intact') : fail('declining still left the screen');
  }
  await discardAll.click({ timeout: 3000 }).catch(() => {});
  await settle();

  // ---- A stock take of more than a hundred lines ----
  // The server refuses a save of more than 100 items outright, and counts are
  // now kept from one search to the next, so a stock take passes that easily.
  // The whole take used to go in one request, and none of it could be saved.
  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');

  const tooMany = await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/inventory/batch', {
    data: { items: Array.from({ length: 101 }, (unused, index) => ({ id: 101 + index, stockQuantity: '1' })) },
  });
  tooMany.status() === 400 && ((await tooMany.json()).code === 'kzsm_too_many_items')
    ? pass('the harness refuses more than 100 lines in one save, as the server does')
    : fail('a save of 101 lines gave ' + tooMany.status());

  // Named to come before the salad servers, so that product is counted after
  // a hundred other lines.
  for (let index = 1; index <= 95; index++) {
    await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/products', {
      data: { name: `Counted item ${String(index).padStart(3, '0')}`, sku: `CI-${index}`, status: 'publish', manageStock: true, stockQuantity: '5' },
    });
  }

  await page.goto(BASE + '/manage/inventory/', { waitUntil: 'networkidle' });
  await settle();

  // One of the salad servers' variations is counted first, and the product,
  // which counts its own stock, much later.
  await page.fill('#kzsm-inventory-search', 'Oak salad');
  await settle();
  await page.fill('#kzsm-stock-9012', '9');
  await page.fill('#kzsm-inventory-search', '');
  await settle();

  const countEveryLine = async (value) => {
    for (;;) {
      const ids = await page.$$eval('.kzsm-stock__quantity:not([disabled])', (nodes) => nodes.map((node) => node.id));
      for (const id of ids) {
        if (id !== 'kzsm-stock-9012') await page.fill('#' + id, value);
      }
      const next = page.locator('.kzsm-pagination__controls .kzsm-button').last();
      if (!(await next.count()) || await next.isDisabled()) break;
      await next.click();
      await settle();
    }
  };

  await countEveryLine('123');
  const waitingText = (await savebar.textContent()) || '';
  const waitingCount = Number((waitingText.match(/(\d+) lines to save/) || [])[1] || 0);
  waitingCount > 100 ? pass(`a stock take waits with ${waitingCount} lines`) : fail('the bar said ' + JSON.stringify(waitingText));

  const takeRequests = [];
  await page.route('**/v1/inventory/batch', async (route) => {
    if (route.request().method() === 'POST') takeRequests.push(JSON.parse(route.request().postData() || '{}').items || []);
    await route.continue();
  });
  await saveAll.click();
  await page.waitForFunction(() => document.querySelector('.kzsm-stock-savebar').hidden, null, { timeout: 15000 }).catch(() => {});
  await settle();
  await page.unroute('**/v1/inventory/batch');

  const takeSent = takeRequests.flat().map((item) => Number(item.id));
  takeRequests.length >= 2 && takeRequests.every((items) => items.length <= 100) && takeSent.length === waitingCount
    ? pass('the take is sent a hundred lines at a time, every line once')
    : fail('the requests carried ' + JSON.stringify(takeRequests.map((items) => items.length)));

  takeSent.indexOf(9012) === takeSent.length - 1
    ? pass('every product line is sent before any variation line')
    : fail('the variation went at ' + takeSent.indexOf(9012) + ' of ' + takeSent.length);

  const oakAfter = await (await page.request.get(BASE + '/wp-json/kanzoo-store-manager/v1/inventory?search=Oak%20salad')).json();
  const oakRow = oakAfter.data[0] || {};
  const oakLarge = (oakRow.variations || []).find((variation) => variation.id === 9012) || {};
  await savebar.isHidden() && (oakRow.stock || {}).quantity === '123' && (oakLarge.stock || {}).quantity === '9'
    ? pass('the whole take is saved, the product counting its own stock included')
    : fail('after the save the bar said ' + JSON.stringify(await savebar.textContent()) + '; the servers hold '
      + JSON.stringify((oakRow.stock || {}).quantity) + ' and the large ones ' + JSON.stringify((oakLarge.stock || {}).quantity));

  // A later request failing does not lose what the earlier ones saved.
  await page.fill('#kzsm-inventory-search', 'Oak salad');
  await settle();
  await page.fill('#kzsm-stock-9012', '10');
  await page.fill('#kzsm-inventory-search', '');
  await settle();
  await countEveryLine('124');

  let takeCalls = 0;
  await page.route('**/v1/inventory/batch', async (route) => {
    takeCalls += 1;
    if (takeCalls === 2) {
      await route.abort('aborted');
    } else {
      await route.continue();
    }
  });
  await saveAll.click();
  await page.waitForTimeout(1500);
  await page.unroute('**/v1/inventory/batch');

  const afterStop = (await page.textContent('.kzsm-savebar__state')) || '';
  const stopMessage = (await page.textContent('.kzsm-stock-savebar .kzsm-alert--danger').catch(() => '')) || '';
  afterStop === `${waitingCount - 100} lines to save` && stopMessage.includes('could not be saved')
    ? pass('when a later request fails, the lines already saved stop waiting and the rest keep their counts')
    : fail('the bar said ' + JSON.stringify(afterStop) + ' and the message ' + JSON.stringify(stopMessage));

  await saveAll.click();
  await page.waitForFunction(() => document.querySelector('.kzsm-stock-savebar').hidden, null, { timeout: 15000 }).catch(() => {});
  await settle();
  await savebar.isHidden() ? pass('saving again saves the rest') : fail('after saving again the bar said ' + JSON.stringify(await savebar.textContent()));

  // ---- A line typed into again while its save is on its way ----
  // It kept the version the first save was sent with, so every later save of
  // it was refused as somebody else's change.
  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');
  await page.goto(BASE + '/manage/inventory/', { waitUntil: 'networkidle' });
  await settle();

  await page.fill('#kzsm-stock-111', '40');
  await page.route('**/v1/inventory/batch', async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 700));
    await route.continue();
  });
  await saveAll.click();
  await page.waitForTimeout(200);
  await page.fill('#kzsm-stock-111', '41');
  await page.waitForTimeout(1200);
  await settle();
  await page.unroute('**/v1/inventory/batch');

  (await page.inputValue('#kzsm-stock-111')) === '41' && ((await savebar.textContent()) || '').includes('1 line to save')
    ? pass('a count typed during a save is still waiting after it') : fail('the line showed ' + JSON.stringify(await page.inputValue('#kzsm-stock-111')));

  let retypedResult = null;
  const onRetyped = async (response) => {
    if (response.url().includes('/v1/inventory/batch') && response.request().method() === 'POST') {
      retypedResult = (await response.json().catch(() => ({}))).data || null;
    }
  };
  page.on('response', onRetyped);
  await saveAll.click();
  await page.waitForTimeout(800);
  await settle();
  page.off('response', onRetyped);

  retypedResult && retypedResult.saved.includes(111) && retypedResult.failed.length === 0
    ? pass('and it saves, rather than being refused as somebody else\'s change')
    : fail('saving it gave ' + JSON.stringify(retypedResult && retypedResult.failed));

  // The same after a save that was only partly made: the line stays as typed,
  // and is compared with what its save stored, not the number before it.
  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');
  await page.goto(BASE + '/manage/inventory/', { waitUntil: 'networkidle' });
  await settle();

  await page.request.patch(BASE + '/wp-json/kanzoo-store-manager/v1/inventory/111', { data: { stockQuantity: '9' } });
  await page.fill('#kzsm-stock-111', '40');
  await page.fill('#kzsm-stock-9012', '7');
  await page.route('**/v1/inventory/batch', async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 700));
    await route.continue();
  });
  await saveAll.click();
  await page.waitForTimeout(200);
  await page.fill('#kzsm-stock-9012', '8');
  await page.waitForTimeout(1200);
  await page.unroute('**/v1/inventory/batch');

  (await page.inputValue('#kzsm-stock-9012')) === '8'
    && await page.locator('#kzsm-stock-9012').evaluate((node) => node.classList.contains('is-dirty'))
    ? pass('after a partial save, a line typed into during it still shows what was typed')
    : fail('the line showed ' + JSON.stringify(await page.inputValue('#kzsm-stock-9012')));

  await page.fill('#kzsm-stock-9012', '4');
  await page.waitForTimeout(150);
  ((await page.textContent('.kzsm-savebar__state')) || '') === '2 lines to save'
    ? pass('after a partial save, typing a line back to the number before its save still counts as a change')
    : fail('the bar said ' + JSON.stringify(await savebar.textContent()));

  await discardAll.click();
  await settle();

  // ---- A refused line, off screen when the answer comes ----
  // Its reason was written into a copy of the line no longer on the page, and
  // it kept its old version, so it was refused on every save until Discard.
  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');
  await page.goto(BASE + '/manage/inventory/', { waitUntil: 'networkidle' });
  await settle();

  await page.fill('#kzsm-stock-111', '40');
  await page.fill('#kzsm-inventory-search', 'Oak salad');
  await settle();
  await page.fill('#kzsm-stock-9012', '6');

  // A customer buys picture hooks while the counting goes on.
  await page.request.patch(BASE + '/wp-json/kanzoo-store-manager/v1/inventory/111', { data: { stockQuantity: '9' } });

  await saveAll.click();
  await page.waitForTimeout(800);

  const refusedSummary = (await page.textContent('.kzsm-stock-savebar .kzsm-alert--warning').catch(() => '')) || '';
  refusedSummary.includes('Brass picture hook: The stock for this item changed')
    ? pass('the summary names the refused line, with its reason, when it is off screen')
    : fail('the summary said ' + JSON.stringify(refusedSummary));

  await page.fill('#kzsm-inventory-search', '');
  await settle();

  const hookLine = await page.locator('#kzsm-stock-111').evaluate((node) => node.closest('.kzsm-stock').textContent).catch(() => '');
  (await page.inputValue('#kzsm-stock-111')) === '40' && hookLine.includes('changed while this screen was open')
    ? pass('back in view, the refused line keeps its count and says why') : fail('the line said ' + JSON.stringify(hookLine));
  hookLine.includes('In the store now: 9')
    ? pass('and says what the store holds now') : fail('the line did not show the number in the store: ' + JSON.stringify(hookLine));

  let refusedResult = null;
  const onRefused = async (response) => {
    if (response.url().includes('/v1/inventory/batch') && response.request().method() === 'POST') {
      refusedResult = (await response.json().catch(() => ({}))).data || null;
    }
  };
  page.on('response', onRefused);
  await saveAll.click();
  await page.waitForTimeout(800);
  await settle();
  page.off('response', onRefused);

  const hooksNow = ((await (await page.request.get(BASE + '/wp-json/kanzoo-store-manager/v1/inventory?search=WS-0111')).json()).data[0] || {}).stock || {};
  refusedResult && refusedResult.saved.includes(111) && hooksNow.quantity === '40'
    ? pass('saving it again, having seen the number, saves it') : fail('saving it again gave ' + JSON.stringify(refusedResult && refusedResult.failed));

  // A count the store already holds by the time the line is back in view has
  // nothing left to save.
  await page.fill('#kzsm-stock-111', '12');
  await page.fill('#kzsm-inventory-search', 'Oak salad');
  await settle();
  await page.request.patch(BASE + '/wp-json/kanzoo-store-manager/v1/inventory/111', { data: { stockQuantity: '12' } });
  await page.fill('#kzsm-inventory-search', '');
  await settle();
  await savebar.isHidden() && !(await page.locator('#kzsm-stock-111').evaluate((node) => node.classList.contains('is-dirty')))
    ? pass('a line whose count the store already holds stops waiting') : fail('the bar said ' + JSON.stringify(await savebar.textContent()));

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
