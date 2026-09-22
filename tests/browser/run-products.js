const { chromium } = require('playwright');

const BASE = 'http://localhost:8765';
const results = [];
const fail = (m) => results.push(['FAIL', m]);
const pass = (m) => results.push(['ok  ', m]);

(async () => {
  const browser = await chromium.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
  const context = await browser.newContext({ viewport: { width: 1440, height: 950 } });
  const page = await context.newPage();

  const consoleErrors = [];
  const failed = [];
  // The browser logs every non-2xx fetch. The suite deliberately provokes a
  // 422 to test validation, so that one line is expected noise rather than a
  // defect; genuine script errors are still collected strictly.
  page.on('console', (m) => {
    const text = m.text();
    if (m.type() === 'error' && !/Failed to load resource: the server responded with a status of 4\d\d/.test(text)) {
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));
  // A superseded list request is aborted on purpose -- the newest filter or
  // search wins -- so an abort is not a failure to report.
  page.on('requestfailed', (r) => {
    const reason = (r.failure() || {}).errorText || '';
    if (!/ERR_ABORTED/.test(reason)) failed.push(r.url() + ' (' + reason + ')');
  });

  // The results region carries aria-busy while a request is outstanding, so
  // waiting for it to clear is exact where a fixed delay is a guess: under
  // load a slow response arrives after the guess expires, the assertion reads
  // the previous results, and the next interaction aborts the request that was
  // still on its way.
  const busy = '.kzsm-page [aria-busy="true"]';
  const settle = async () => {
    // First give the request a chance to start: the search box debounces, so
    // the region is not busy the instant a key is typed. Then wait for it to
    // finish. A request that never starts just costs the grace period.
    await page.waitForSelector(busy, { timeout: 600 }).catch(() => {});
    await page.waitForFunction((sel) => !document.querySelector(sel), busy, { timeout: 8000 }).catch(() => {});
  };

  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');

  // ---- List ----
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 }).catch(() => {});

  const rowCount = (await page.$$('.kzsm-table tbody tr')).length;
  rowCount === 20 ? pass('first page shows a full page of products') : fail('row count was ' + rowCount);

  const navActive = await page.$$eval('.kzsm-nav__link.is-active', (n) => n.map((x) => x.dataset.path));
  navActive.join() === '/products' ? pass('Products is the active navigation item') : fail('active nav was ' + navActive);

  const addButton = await page.textContent('.kzsm-topbar__actions .kzsm-button').catch(() => '');
  addButton.includes('Add product') ? pass('Add product is the contextual primary action') : fail('top bar action was ' + JSON.stringify(addButton));

  const countText = await page.textContent('.kzsm-toolbar__count[role="status"]');
  countText.includes('25') ? pass('result count reported (' + countText.trim() + ')') : fail('count text was ' + countText);

  const pager = await page.$('.kzsm-pagination');
  pager ? pass('pagination rendered for 25 products') : fail('no pagination');

  // ---- Search ----
  await page.fill('#kzsm-product-search', 'linen');
  await settle();
  const searchRows = await page.$$eval('.kzsm-table tbody tr td:nth-child(2)', (n) => n.map((x) => x.textContent));
  searchRows.length > 0 && searchRows.every((t) => t.toLowerCase().includes('linen'))
    ? pass(`search narrowed to ${ searchRows.length } matching rows`) : fail('search results were ' + JSON.stringify(searchRows));

  await page.fill('#kzsm-product-search', 'zzzznothing');
  await settle();
  const emptyTitle = await page.textContent('.kzsm-empty__title').catch(() => '');
  emptyTitle.includes('Nothing matches') ? pass('no-results empty state distinguishes itself from an empty store') : fail('empty title was ' + JSON.stringify(emptyTitle));

  await page.click('.kzsm-empty .kzsm-button');
  await settle();
  const restored = (await page.$$('.kzsm-table tbody tr')).length;
  const searchValue = await page.inputValue('#kzsm-product-search');
  restored === 20 && searchValue === '' ? pass('clear filters resets the search box too') : fail(`after clear: ${restored} rows, search="${searchValue}"`);

  // ---- Filters ----
  await page.selectOption('#kzsm-filter-status', 'draft');
  await settle();
  const statuses = await page.$$eval('.kzsm-table tbody tr td:nth-child(6)', (n) => n.map((x) => x.textContent.trim()));
  statuses.length > 0 && statuses.every((s) => s === 'Draft') ? pass('status filter applied') : fail('statuses were ' + JSON.stringify(statuses));

  await page.selectOption('#kzsm-filter-status', '');
  await page.selectOption('#kzsm-filter-stock', 'outofstock');
  await settle();
  const stockCells = await page.$$eval('.kzsm-table tbody tr td:nth-child(5)', (n) => n.map((x) => x.textContent.trim()));
  stockCells.length > 0 && stockCells.every((s) => s === 'Out of stock') ? pass('stock filter applied') : fail('stock cells were ' + JSON.stringify(stockCells));
  await page.selectOption('#kzsm-filter-stock', '');
  await settle();

  // ---- Stale responses ----
  // Every refresh used to be unabortable and unsequenced, so the table showed
  // whichever response landed last. A slow search followed by a fast one left
  // the box reading the new term and the rows showing the old one, with
  // nothing on screen to say so.
  await page.route('**/v1/products?*', async (route) => {
    const slow = route.request().url().includes('search=mug');
    if (slow) await new Promise((r) => setTimeout(r, 1500));
    await route.continue();
  });

  await page.fill('#kzsm-product-search', 'mug');
  await page.waitForTimeout(400);
  await page.fill('#kzsm-product-search', 'linen');
  await page.waitForTimeout(2500);

  const raceRows = await page.$$eval('.kzsm-table tbody tr td:nth-child(2)', (n) => n.map((x) => x.textContent.toLowerCase()));
  const raceSearch = await page.inputValue('#kzsm-product-search');
  raceRows.length > 0 && raceRows.every((t) => t.includes('linen')) && raceSearch === 'linen'
    ? pass('a superseded search does not overwrite the newer results')
    : fail(`search box read "${raceSearch}" while rows were ` + JSON.stringify(raceRows.slice(0, 3)));

  await page.unroute('**/v1/products?*');
  await page.fill('#kzsm-product-search', '');
  await settle();

  // ---- Sorting ----
  await page.click('th:nth-child(2) .kzsm-sort');
  await settle();
  const sorted = await page.$$eval('.kzsm-table tbody tr td:nth-child(2) .kzsm-table__primary', (n) => n.map((x) => x.textContent));
  const ascending = sorted.every((v, i) => i === 0 || sorted[i - 1].localeCompare(v) <= 0);
  ascending ? pass('sorting by product name works') : fail('sorted names were ' + JSON.stringify(sorted.slice(0, 4)));

  // aria-sort is only supported on a header cell. On the button inside it,
  // assistive technology ignores it and the sort is announced as nothing.
  const ariaSort = await page.getAttribute('th:nth-child(2)', 'aria-sort');
  const ariaSortOnButton = await page.getAttribute('th:nth-child(2) .kzsm-sort', 'aria-sort');
  ariaSort === 'ascending' && ariaSortOnButton === null
    ? pass('sorted column header reports aria-sort')
    : fail(`aria-sort was ${ariaSort} on the header and ${ariaSortOnButton} on the button`);

  // Price and stock are sorted by SQL clauses the plugin adds itself, because
  // WP_Query silently drops an orderby it does not recognise rather than
  // failing. A wrong order here looks like no sorting at all.
  const sortByHeader = async (index) => {
    await page.click(`th:nth-child(${index}) .kzsm-sort`);
    await settle();
  };

  // A cell may hold a range ("£23.20 – £58.00"), a sale price beside a struck
  // regular one, or no price at all, so read the first figure in each and skip
  // the cells that carry none.
  // Ascending sorts on the bottom of a product's range and descending on the
  // top, because a variable product is a range and "most expensive first"
  // means the top of it. So read the first figure in a cell going up and the
  // last going down, which is the same asymmetry WooCommerce itself applies.
  const readPrices = (edge) =>
    page.$$eval(
      '.kzsm-table tbody tr td:nth-child(4)',
      (cells, which) =>
        cells
          .map((cell) => {
            // The struck-through regular price beside a sale price is not part
            // of what the product sorts on, so take it out before reading.
            const copy = cell.cloneNode(true);
            copy.querySelectorAll('s').forEach((node) => node.remove());

            const matches = copy.textContent.match(/[0-9][0-9,]*(\.[0-9]+)?/g);
            if (!matches) return null;
            const picked = which === 'last' ? matches[matches.length - 1] : matches[0];
            return Number(picked.replace(/,/g, ''));
          })
          .filter((value) => value !== null),
      edge
    );

  await sortByHeader(4);
  const prices = await readPrices('first');
  prices.length > 3 && prices.every((v, i) => i === 0 || prices[i - 1] <= v)
    ? pass('sorting by price works') : fail('prices were ' + JSON.stringify(prices.slice(0, 6)));

  await sortByHeader(4);
  const pricesDesc = await readPrices('last');
  pricesDesc.length > 3 && pricesDesc.every((v, i) => i === 0 || pricesDesc[i - 1] >= v)
    ? pass('price sort reverses') : fail('descending prices were ' + JSON.stringify(pricesDesc.slice(0, 6)));

  await sortByHeader(5);
  const stockHeaderSort = await page.getAttribute('th:nth-child(5)', 'aria-sort');
  stockHeaderSort === 'ascending' ? pass('stock column is sortable') : fail('stock aria-sort was ' + stockHeaderSort);

  // ---- Pagination ----
  const nextButton = page.locator('.kzsm-pagination__controls .kzsm-button').last();
  await nextButton.click();
  await settle();
  const pageText = await page.textContent('.kzsm-pagination__controls .kzsm-pagination__status');
  pageText.includes('2') ? pass('next page works (' + pageText.trim() + ')') : fail('page text was ' + pageText);

  // ---- Row actions ----
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-table tbody tr');
  // A one-row result is the case that bit: with the table wrapper only as tall
  // as a single row, a menu anchored inside it had nowhere to go.
  await page.fill('#kzsm-product-search', 'butter');
  await settle();
  const narrowRows = (await page.$$('.kzsm-table tbody tr')).length;
  narrowRows === 1 ? pass('search narrowed to a single row for the menu check') : fail('narrow search gave ' + narrowRows + ' rows');

  const rowTrigger = page.locator('.kzsm-table tbody tr:first-child .kzsm-row-menu > button');
  const menuId = await rowTrigger.getAttribute('aria-controls');
  // While open the menu is moved to the document body, so it is addressed by
  // its own id rather than through the row that owns it.
  const menuSelector = `#${menuId}`;
  await rowTrigger.click();
  const menuOpen = await page.isVisible(menuSelector);
  menuOpen ? pass('row actions menu opens') : fail('row menu did not open');

  const menuLabels = await page.$$eval(`${menuSelector} [role="menuitem"]`, (n) => n.map((x) => x.textContent.trim()));
  menuLabels.join('|').includes('Edit') && menuLabels.join('|').includes('Move to trash')
    ? pass('row menu offers edit and trash (' + menuLabels.join(', ') + ')') : fail('menu items were ' + JSON.stringify(menuLabels));

  // Every item has to be on screen. The menu sits inside the table wrapper,
  // which scrolls sideways on a phone and therefore clips vertically too, so
  // on a one-row result three of the four actions were cut off and could not
  // be clicked at all.
  const menuVisible = await page.$$eval(`${menuSelector} [role="menuitem"]`, (nodes) =>
    nodes.map((node) => {
      const r = node.getBoundingClientRect();
      const mid = document.elementFromPoint((r.left + r.right) / 2, (r.top + r.bottom) / 2);
      return r.height > 0 && r.bottom <= window.innerHeight && r.top >= 0 && node.contains(mid);
    }));
  menuVisible.length === 4 && menuVisible.every(Boolean)
    ? pass('every row action is on screen and clickable') : fail('menu item visibility was ' + JSON.stringify(menuVisible));

  await page.keyboard.press('Escape');
  const menuClosed = await page.isHidden(menuSelector);
  menuClosed ? pass('Escape closes the row menu') : fail('Escape did not close the row menu');

  await page.fill('#kzsm-product-search', '');
  await settle();

  // ---- Editor: existing product ----
  await page.click('.kzsm-table tbody tr:first-child .kzsm-table__primary');
  await page.waitForSelector('#kzsm-name', { timeout: 6000 }).catch(() => {});
  const nameValue = await page.inputValue('#kzsm-name').catch(() => '');
  nameValue ? pass(`editor loaded the product (“${ nameValue }”)`) : fail('editor did not load a product name');

  const editorTitle = await page.textContent('.kzsm-topbar__title');
  editorTitle === nameValue ? pass('top bar shows the product name') : fail(`top bar was "${editorTitle}"`);

  const editorNav = await page.$$eval('.kzsm-nav__link.is-active', (n) => n.map((x) => x.dataset.path));
  editorNav.join() === '/products' ? pass('Products stays highlighted while editing a product') : fail('active nav in editor was ' + JSON.stringify(editorNav));

  const back = await page.textContent('.kzsm-backlink').catch(() => '');
  back.includes('Back to products') ? pass('editor offers a way back to the list') : fail('back link was ' + JSON.stringify(back));

  const sections = await page.$$eval('.kzsm-section__title', (n) => n.map((x) => x.textContent.trim()));
  ['Basic information', 'Pricing', 'Inventory', 'Publishing', 'Organization'].every((s) => sections.includes(s))
    ? pass('editor groups fields into the specified sections') : fail('sections were ' + JSON.stringify(sections));

  const saveState = await page.textContent('.kzsm-savebar__state');
  saveState.includes('All changes saved') ? pass('save bar starts clean') : fail('save state was ' + JSON.stringify(saveState));

  // Dirty tracking
  await page.fill('#kzsm-name', nameValue + ' updated');
  await page.waitForTimeout(150);
  const dirtyState = await page.textContent('.kzsm-savebar__state');
  dirtyState.includes('Unsaved changes') ? pass('editing marks the form unsaved') : fail('dirty state was ' + JSON.stringify(dirtyState));

  // Revert restores the clean state, proving it diffs rather than latching.
  await page.fill('#kzsm-name', nameValue);
  await page.waitForTimeout(150);
  const revertedState = await page.textContent('.kzsm-savebar__state');
  revertedState.includes('All changes saved') ? pass('reverting a field clears the unsaved flag') : fail('after revert: ' + JSON.stringify(revertedState));

  // ---- Unsaved-changes guard ----
  await page.fill('#kzsm-name', 'Temporarily changed');
  await page.waitForTimeout(150);
  await page.click('.kzsm-nav__link[data-path="/products"]');
  await page.waitForTimeout(400);
  const dialogOpen = await page.isVisible('.kzsm-modal');
  dialogOpen ? pass('leaving with unsaved changes asks first') : fail('no confirmation appeared');

  if (dialogOpen) {
    await page.click('.kzsm-modal__actions .kzsm-button--secondary');
    await page.waitForTimeout(300);
    const stillEditing = await page.isVisible('#kzsm-name');
    stillEditing ? pass('Keep editing stays on the product') : fail('declined navigation still left the editor');

    await page.click('.kzsm-nav__link[data-path="/products"]');
    await page.waitForTimeout(400);
    await page.click('.kzsm-modal__actions .kzsm-button--danger');
    await page.waitForTimeout(700);
    const leftEditor = await page.isVisible('.kzsm-table');
    leftEditor ? pass('Leave without saving does leave') : fail('confirming still did not navigate');
  }

  // ---- Saving ----
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-table tbody tr');
  await page.click('.kzsm-table tbody tr:first-child .kzsm-table__primary');
  await page.waitForSelector('#kzsm-name');
  await page.fill('#kzsm-name', 'Renamed by the portal');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(900);
  const toast = await page.textContent('.kzsm-toast__body').catch(() => '');
  toast.includes('saved') ? pass('saving reports success') : fail('toast was ' + JSON.stringify(toast));
  const afterSave = await page.textContent('.kzsm-savebar__state');
  afterSave.includes('All changes saved') ? pass('save bar returns to clean after saving') : fail('after save: ' + JSON.stringify(afterSave));

  // ---- Validation ----
  await page.fill('#kzsm-name', '');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);
  const nameError = await page.textContent('#kzsm-name-error').catch(() => '');
  nameError.includes('name') ? pass('server validation shows a field-level error') : fail('name error was ' + JSON.stringify(nameError));
  const invalidAttr = await page.getAttribute('#kzsm-name', 'aria-invalid');
  invalidAttr === 'true' ? pass('invalid field is marked aria-invalid') : fail('aria-invalid was ' + invalidAttr);

  // ---- Conflict and stale price ----
  await page.goto(BASE + '/manage/products/101/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 }).catch(() => {});

  const staleWarning = await page.$$eval('.kzsm-alert--warning', (n) => n.map((x) => x.textContent).join(' '));
  staleWarning.includes('out of date') ? pass('a price left behind by a sale schedule is explained') : fail('stale price warning was ' + JSON.stringify(staleWarning));

  // Someone else saves the product while this tab has it open.
  await page.evaluate(async () => {
    await fetch('/wp-json/kanzoo-store-manager/v1/products/101', {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': 'test-nonce' },
      body: JSON.stringify({ name: 'Changed by somebody else' }),
    });
  });

  await page.fill('#kzsm-name', 'My change');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(900);

  const conflict = await page.$$eval('.kzsm-alert--warning', (n) => n.map((x) => x.textContent).join(' '));
  conflict.includes('changed somewhere else') ? pass('a product changed elsewhere refuses the save and says why') : fail('conflict alert was ' + JSON.stringify(conflict));

  const stillDirty = await page.textContent('.kzsm-savebar__state');
  stillDirty.includes('Unsaved changes') ? pass('the refused edit is still held, not discarded') : fail('after conflict: ' + JSON.stringify(stillDirty));

  // ---- New product ----
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 }).catch(() => {});
  const newTitle = await page.textContent('.kzsm-topbar__title');
  newTitle === 'Add product' ? pass('new product screen titled correctly') : fail('new title was ' + JSON.stringify(newTitle));

  const newButtons = await page.$$eval('.kzsm-savebar .kzsm-button', (n) => n.map((x) => x.textContent.trim()));
  newButtons.includes('Save draft') && newButtons.includes('Publish')
    ? pass('new product offers Save draft and Publish') : fail('buttons were ' + JSON.stringify(newButtons));

  await page.fill('#kzsm-name', 'Brand new product');
  await page.fill('#kzsm-regularPrice', '19.99');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(900);
  const createdUrl = page.url();
  /\/manage\/products\/\d+\//.test(createdUrl) ? pass('creating navigates to the saved product') : fail('url after create was ' + createdUrl);

  // Publish and Save draft used to do exactly the same thing: the primary
  // button applied no status, so a new product saved with the blank record's
  // status of draft while the person was told it was on sale.
  const createdStatus = await page.inputValue('#kzsm-status').catch(() => '');
  createdStatus === 'publish' ? pass('Publish publishes rather than saving a draft') : fail('status after Publish was ' + JSON.stringify(createdStatus));

  // ---- Conditional inventory controls ----
  const trackedHiddenBefore = await page.isHidden('#kzsm-stockQuantity');
  trackedHiddenBefore ? pass('stock quantity hidden while stock is not counted') : fail('stock quantity visible with tracking off');
  await page.click('label[for="kzsm-manageStock"]');
  await page.waitForTimeout(200);
  const trackedVisible = await page.isVisible('#kzsm-stockQuantity');
  const statusHidden = await page.isHidden('#kzsm-stockStatus');
  trackedVisible && statusHidden ? pass('turning on stock counting swaps the controls') : fail(`tracked=${trackedVisible} statusHidden=${statusHidden}`);

  // ---- Variable product is protected ----
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await page.selectOption('#kzsm-filter-type', 'variable');
  await page.waitForTimeout(700);
  await page.click('.kzsm-table tbody tr:first-child .kzsm-table__primary');
  await page.waitForSelector('#kzsm-name', { timeout: 6000 }).catch(() => {});
  const notice = await page.textContent('.kzsm-alert').catch(() => '');
  notice.includes('options') ? pass('variable product explains why pricing is not editable') : fail('notice was ' + JSON.stringify(notice));
  const pricingShown = await page.$('#kzsm-regularPrice');
  pricingShown === null ? pass('variable product hides parent pricing fields') : fail('pricing fields shown on a variable product');
  const nameEditable = await page.isEnabled('#kzsm-name');
  nameEditable ? pass('variable product still allows editing what is safe') : fail('name not editable on a variable product');

  const stockStatusOffered = await page.$('#kzsm-stockStatus');
  const stockStatusVisible = stockStatusOffered ? await page.isVisible('#kzsm-stockStatus') : false;
  !stockStatusVisible ? pass('variable product hides the availability control WooCommerce would discard') : fail('availability control offered on a variable product');

  // ---- Responsive ----
  for (const width of [1440, 1280, 1024, 768, 430, 390, 375]) {
    await page.setViewportSize({ width, height: 900 });
    await page.waitForTimeout(150);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    overflow <= 1 ? pass(`editor has no horizontal overflow at ${width}px`) : fail(`overflow of ${overflow}px at ${width}px in the editor`);
  }

  await page.setViewportSize({ width: 1440, height: 1100 });
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await settle();
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/products-list.png', fullPage: false });
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await settle();
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/products-editor.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await settle();

  const mobileHeaders = await page.$$eval('.kzsm-table th', (n) =>
    n.filter((x) => getComputedStyle(x).display !== 'none').map((x) => x.textContent.trim()).filter(Boolean));
  const keeps = ['Product', 'Price', 'Stock', 'Status'];
  keeps.every((h) => mobileHeaders.some((m) => m.startsWith(h)))
    ? pass('phone keeps the columns that matter (' + mobileHeaders.join(', ') + ')')
    : fail('phone columns were ' + JSON.stringify(mobileHeaders));

  !mobileHeaders.some((m) => m.startsWith('Type') || m.startsWith('Last updated'))
    ? pass('phone drops the secondary columns') : fail('secondary columns still shown: ' + JSON.stringify(mobileHeaders));

  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/products-mobile.png', fullPage: false });

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 4)));
  failed.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failed.slice(0, 4)));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
