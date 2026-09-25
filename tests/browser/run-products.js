const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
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

  const addButton = await page.textContent('.kzsm-page-header__actions .kzsm-button').catch(() => '');
  addButton.includes('Add product') ? pass('Add product is the contextual primary action') : fail('page header action was ' + JSON.stringify(addButton));

  // With more than one page the pagination shows the range, so the count line
  // is left to screen readers rather than said twice on screen.
  const countText = await page.textContent('p.kzsm-sr-only[role="status"]').catch(() => '');
  countText.includes('25') ? pass('result count reported (' + countText.trim() + ')') : fail('count text was ' + countText);

  const pager = await page.$('.kzsm-pagination');
  pager ? pass('pagination rendered for 25 products') : fail('no pagination');

  // ---- Search ----
  await page.fill('#kzsm-product-search', 'linen');
  await settle();
  const searchRows = await page.$$eval('.kzsm-table tbody tr td[data-column="name"]', (n) => n.map((x) => x.textContent));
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
  const statuses = await page.$$eval('.kzsm-table tbody tr td[data-column="status"]', (n) => n.map((x) => x.textContent.trim()));
  statuses.length > 0 && statuses.every((s) => s === 'Draft') ? pass('status filter applied') : fail('statuses were ' + JSON.stringify(statuses));

  await page.selectOption('#kzsm-filter-status', '');
  await page.selectOption('#kzsm-filter-stock', 'outofstock');
  await settle();
  const stockCells = await page.$$eval('.kzsm-table tbody tr td[data-column="stock"]', (n) => n.map((x) => x.textContent.trim()));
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

  const raceRows = await page.$$eval('.kzsm-table tbody tr td[data-column="name"]', (n) => n.map((x) => x.textContent.toLowerCase()));
  const raceSearch = await page.inputValue('#kzsm-product-search');
  raceRows.length > 0 && raceRows.every((t) => t.includes('linen')) && raceSearch === 'linen'
    ? pass('a superseded search does not overwrite the newer results')
    : fail(`search box read "${raceSearch}" while rows were ` + JSON.stringify(raceRows.slice(0, 3)));

  await page.unroute('**/v1/products?*');
  await page.fill('#kzsm-product-search', '');
  await settle();

  // ---- Sorting ----
  await page.click('th[data-column="name"] .kzsm-sort');
  await settle();
  const sorted = await page.$$eval('.kzsm-table tbody tr td[data-column="name"] .kzsm-table__primary', (n) => n.map((x) => x.textContent));
  const ascending = sorted.every((v, i) => i === 0 || sorted[i - 1].localeCompare(v) <= 0);
  ascending ? pass('sorting by product name works') : fail('sorted names were ' + JSON.stringify(sorted.slice(0, 4)));

  // aria-sort is only supported on a header cell. On the button inside it,
  // assistive technology ignores it and the sort is announced as nothing.
  const ariaSort = await page.getAttribute('th[data-column="name"]', 'aria-sort');
  const ariaSortOnButton = await page.getAttribute('th[data-column="name"] .kzsm-sort', 'aria-sort');
  ariaSort === 'ascending' && ariaSortOnButton === null
    ? pass('sorted column header reports aria-sort')
    : fail(`aria-sort was ${ariaSort} on the header and ${ariaSortOnButton} on the button`);

  // Price and stock are sorted by SQL clauses the plugin adds itself, because
  // WP_Query silently drops an orderby it does not recognise rather than
  // failing. A wrong order here looks like no sorting at all.
  const sortByHeader = async (column) => {
    await page.click(`th[data-column="${column}"] .kzsm-sort`);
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
      '.kzsm-table tbody tr td[data-column="price"]',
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

  await sortByHeader('price');
  const prices = await readPrices('first');
  prices.length > 3 && prices.every((v, i) => i === 0 || prices[i - 1] <= v)
    ? pass('sorting by price works') : fail('prices were ' + JSON.stringify(prices.slice(0, 6)));

  await sortByHeader('price');
  const pricesDesc = await readPrices('last');
  pricesDesc.length > 3 && pricesDesc.every((v, i) => i === 0 || pricesDesc[i - 1] >= v)
    ? pass('price sort reverses') : fail('descending prices were ' + JSON.stringify(pricesDesc.slice(0, 6)));

  await sortByHeader('stock');
  const stockHeaderSort = await page.getAttribute('th[data-column="stock"]', 'aria-sort');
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

  // The name heads the page and ends the breadcrumb in the top bar.
  const editorTitle = await page.textContent('h1.kzsm-page__title').catch(() => '');
  const editorCrumb = await page.isVisible('.kzsm-crumbs__current[data-kzsm-page-title]')
    ? await page.textContent('.kzsm-crumbs__current[data-kzsm-page-title]') : '(hidden)';
  editorTitle === nameValue && editorCrumb === nameValue
    ? pass('page heading and breadcrumb show the product name') : fail(`heading was "${editorTitle}", breadcrumb "${editorCrumb}"`);

  const editorNav = await page.$$eval('.kzsm-nav__link.is-active', (n) => n.map((x) => x.dataset.path));
  editorNav.join() === '/products' ? pass('Products stays highlighted while editing a product') : fail('active nav in editor was ' + JSON.stringify(editorNav));

  const back = await page.textContent('.kzsm-page-header__back').catch(() => '');
  back.includes('Back to products') ? pass('editor offers a way back to the list') : fail('back link was ' + JSON.stringify(back));

  const sections = await page.$$eval('.kzsm-card__title', (n) => n.map((x) => x.textContent.trim()));
  ['Product information', 'Pricing', 'Inventory', 'Status', 'Organization'].every((s) => sections.includes(s))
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

  // A dialog dims the whole page, the sidebar included. The sidebar is raised
  // above the phone menu's dimmed layer, so a dialog's own has to be higher.
  const dimmed = await page.evaluate(() => {
    const scrim = document.querySelector('body > .kzsm-scrim--modal');
    const sidebar = document.getElementById('kzsm-sidebar');
    return Boolean(scrim && sidebar) && Number(getComputedStyle(scrim).zIndex) > Number(getComputedStyle(sidebar).zIndex);
  });
  dimmed ? pass('a dialog dims the sidebar too') : fail('the sidebar sat above the dialog\'s dimmed layer');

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
  const describedBy = ((await page.getAttribute('#kzsm-name', 'aria-describedby')) || '').split(/\s+/);
  describedBy.includes('kzsm-name-error') ? pass('the field is described by its error, so a screen reader says why') : fail('aria-describedby was ' + JSON.stringify(describedBy));

  // Correcting the field and pressing Save again is the very next thing
  // anybody does, so the toast reporting the refusal must not lie over Save.
  const saveReachable = await page.$eval('.kzsm-savebar .kzsm-button--primary', (button) => {
    const r = button.getBoundingClientRect();
    return button.contains(document.elementFromPoint((r.left + r.right) / 2, (r.top + r.bottom) / 2));
  });
  saveReachable ? pass('Save can be pressed again after a refused save') : fail('the toast reporting the refusal covered the Save button');

  await page.fill('#kzsm-name', 'Renamed by the portal');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(900);
  const clearedBy = ((await page.getAttribute('#kzsm-name', 'aria-describedby')) || '').split(/\s+/);
  !clearedBy.includes('kzsm-name-error') && (await page.getAttribute('#kzsm-name', 'aria-invalid')) === null
    ? pass('a corrected field is no longer described by an error') : fail('after correcting, aria-describedby was ' + JSON.stringify(clearedBy));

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

  // Not every refusal of this kind is somebody else's edit. A product whose
  // kind is looked after by a plugin that is not running is refused the same
  // way, and telling the person to reload would not help.
  await page.route('**/v1/products/101', async (route) => {
    if (route.request().method() !== 'PATCH') return route.continue();
    await route.fulfill({
      status: 409,
      contentType: 'application/json',
      body: JSON.stringify({ code: 'kzsm_product_type_unavailable', message: 'Another part of your store looks after this product, and it is not available at the moment. Please try again shortly.', data: { status: 409 } }),
    });
  });
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/101');

  const unavailable = await page.$$eval('.kzsm-alert--warning', (n) => n.map((x) => x.textContent).join(' '));
  unavailable.includes('Another part of your store looks after this product') && !unavailable.includes('changed somewhere else') && !unavailable.includes('Someone else')
    ? pass('a refusal that is not a conflict shows its own reason') : fail('the alert said ' + JSON.stringify(unavailable));

  // ---- Custom fields ----
  // An administrator approved these, so the editor renders them from the
  // schema the server sent and reports values back under the same keys.
  await page.goto(BASE + '/manage/products/102/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });

  const fieldSections = await page.$$eval('.kzsm-card__title', (n) => n.map((x) => x.textContent.trim()));
  fieldSections.includes('Artisan Information')
    ? pass('custom fields are grouped under the section they were given')
    : fail('sections were ' + JSON.stringify(fieldSections));

  const materialValue = await page.inputValue('#kzsm-cf-material').catch(() => null);
  materialValue === 'Stoneware' ? pass('a custom field shows its stored value') : fail('material was ' + JSON.stringify(materialValue));

  const makerOptions = await page.$$eval('#kzsm-cf-maker option', (n) => n.map((x) => x.textContent.trim()));
  makerOptions.includes('Anna') && makerOptions.includes('Not set')
    ? pass('a choice field offers its own options and a way to clear it')
    : fail('maker options were ' + JSON.stringify(makerOptions));

  // A field the server marks read-only is shown but cannot be typed into.
  const readOnlyDisabled = await page.isDisabled('#kzsm-cf-certified').catch(() => false);
  readOnlyDisabled ? pass('a read-only custom field cannot be edited') : fail('the read-only field was editable');

  const cleanBefore = await page.textContent('.kzsm-savebar__state');
  cleanBefore.includes('All changes saved') ? pass('custom fields alone do not mark the product unsaved') : fail('save state was ' + JSON.stringify(cleanBefore));

  // Editing one marks the form dirty and sends it in its own namespace, so a
  // field named like a WooCommerce property can never collide with one.
  await page.fill('#kzsm-cf-material', 'Hand-glazed porcelain');
  await page.waitForTimeout(150);
  const dirtyFromCustom = await page.textContent('.kzsm-savebar__state');
  dirtyFromCustom.includes('Unsaved changes') ? pass('editing a custom field marks the product unsaved') : fail('after edit: ' + JSON.stringify(dirtyFromCustom));

  let customBody = null;
  await page.route('**/v1/products/102', async (route) => {
    if (route.request().method() === 'PATCH') customBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);

  customBody && customBody.customFields && customBody.customFields.material === 'Hand-glazed porcelain'
    && Object.keys(customBody.customFields).length === 1 && !('material' in customBody)
    ? pass('a custom field is sent under its own key, and only when changed')
    : fail('save body was ' + JSON.stringify(customBody));

  const cleanAfter = await page.textContent('.kzsm-savebar__state');
  cleanAfter.includes('All changes saved') ? pass('the editor settles after saving a custom field') : fail('after save: ' + JSON.stringify(cleanAfter));

  // A server-side error on a custom field lands on that field, not in a toast
  // telling the person to check fields that are not highlighted.
  await page.fill('#kzsm-cf-batch', '0');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/102');

  const batchError = await page.textContent('#kzsm-cf-batch').catch(() => '');
  const batchFieldError = await page.evaluate(() => {
    const control = document.querySelector('#kzsm-cf-batch');
    const wrapper = control && control.closest('.kzsm-field');
    const error = wrapper && wrapper.querySelector('.kzsm-error');
    return error && !error.hidden ? error.textContent.trim() : '';
  });
  batchFieldError.includes('1 or more')
    ? pass('a custom field error is shown against that field')
    : fail('batch error was ' + JSON.stringify(batchFieldError) + ' / ' + JSON.stringify(batchError));

  // ---- Option sets ----
  // Product 103 is variable, with a shared colour set used for variations and
  // a custom finish set that is not.
  await page.goto(BASE + '/manage/products/103/options/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-card', { timeout: 6000 });

  const setTitles = await page.$$eval('.kzsm-card__title', (n) => n.map((x) => x.textContent.trim()));
  setTitles.includes('Colour') && setTitles.includes('Finish')
    ? pass('both kinds of option set are listed') : fail('option sets were ' + JSON.stringify(setTitles));

  // A shared set offers the store's values from a dropdown, never a text box:
  // typing a new value there would add it to the whole catalogue, and the
  // endpoint refuses it, so offering the box would offer something that fails.
  const sharedHasSelect = await page.isVisible('#kzsm-add-value-pa_colour');
  const sharedHasTextBox = await page.$$eval('#kzsm-add-value-pa_colour', (n) => n.map((x) => x.tagName));
  sharedHasSelect && sharedHasTextBox[0] === 'SELECT'
    ? pass('a shared set offers the store values, not a free text box')
    : fail('shared control was ' + JSON.stringify(sharedHasTextBox));

  const ownIsTextBox = await page.$$eval('#kzsm-add-value-Finish', (n) => n.map((x) => x.tagName));
  ownIsTextBox[0] === 'INPUT' ? pass('a product’s own set takes free text') : fail('own control was ' + JSON.stringify(ownIsTextBox));

  // Adding one of the store's remaining values works and is not yet saved.
  const colourValuesBefore = (await page.$$('.kzsm-card:first-of-type .kzsm-chip')).length;
  await page.selectOption('#kzsm-add-value-pa_colour', 'moss');
  await page.waitForTimeout(200);
  const colourValuesAfter = (await page.$$('.kzsm-card:first-of-type .kzsm-chip')).length;
  colourValuesAfter === colourValuesBefore + 1
    ? pass('a value can be added to a shared set') : fail(`values went ${colourValuesBefore} -> ${colourValuesAfter}`);

  // The whole list is sent on save, because WooCommerce replaces it wholesale.
  let optionsBody = null;
  await page.route('**/v1/products/103/attributes', async (route) => {
    if (route.request().method() === 'PATCH') optionsBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);

  optionsBody && optionsBody.attributes && optionsBody.attributes.length === 2
    && optionsBody.attributes[0].options.includes('moss')
    ? pass('saving sends every option set, not only the changed one')
    : fail('options body was ' + JSON.stringify(optionsBody));

  // Removing a set the variations are built from is refused, and the reason is
  // put on the page rather than in a toast, because it needs reading.
  await page.click('.kzsm-card:first-of-type .kzsm-card__header .kzsm-icon-button');
  await page.waitForSelector('.kzsm-modal');
  await page.click('.kzsm-modal__actions .kzsm-button--danger');
  await page.waitForTimeout(300);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/103/attributes');

  const refusal = await page.textContent('.kzsm-alert--warning').catch(() => '');
  refusal.includes('still being used')
    ? pass('an option set the variations use cannot be removed')
    : fail('refusal text was ' + JSON.stringify(refusal));

  // ---- Variations ----
  await page.goto(BASE + '/manage/products/103/variations/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-variation', { timeout: 6000 });

  const variationTitles = await page.$$eval('.kzsm-variation__name .kzsm-table__primary', (n) => n.map((x) => x.textContent.trim()));
  variationTitles.length === 2 && variationTitles[0].includes('Indigo')
    ? pass('each variation is listed by its combination') : fail('variations were ' + JSON.stringify(variationTitles));

  // Each row saves itself: a mistake in one must not lose the others' work.
  const saveButtons = (await page.$$('.kzsm-savebar--inline .kzsm-button--primary')).length;
  saveButtons === 2 ? pass('every variation has its own save') : fail('found ' + saveButtons + ' save buttons');

  const firstSave = page.locator('.kzsm-savebar--inline .kzsm-button--primary').first();
  await firstSave.isDisabled() ? pass('a row with no changes cannot be saved') : fail('save was enabled on a clean row');

  // With more than one variation every row starts folded to its summary line.
  await page.click('.kzsm-variation:nth-child(1) .kzsm-variation__summary');
  await page.fill('#kzsm-v9001-regularPrice', '31.50');
  await page.waitForTimeout(200);
  await firstSave.isDisabled() ? fail('save stayed disabled after an edit') : pass('editing a row enables its save');

  const otherState = await page.textContent('.kzsm-variation:nth-child(2) .kzsm-savebar__state');
  otherState.includes('All changes saved')
    ? pass('editing one variation leaves the others clean') : fail('the other row read ' + JSON.stringify(otherState));

  let variationBody = null;
  await page.route('**/v1/products/103/variations/9001', async (route) => {
    if (route.request().method() === 'PATCH') variationBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await firstSave.click();
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/103/variations/9001');

  variationBody && variationBody.regularPrice === '31.50' && variationBody.version
    && !('sku' in variationBody) && !('description' in variationBody)
    ? pass('a variation save carries only what changed, with its version')
    : fail('variation body was ' + JSON.stringify(variationBody));

  // A sale price at or above the regular price is refused against that field.
  await page.fill('#kzsm-v9001-salePrice', '99.00');
  await page.waitForTimeout(200);
  await page.locator('.kzsm-savebar--inline .kzsm-button--primary').first().click();
  await page.waitForTimeout(700);

  const saleError = await page.evaluate(() => {
    const control = document.querySelector('#kzsm-v9001-salePrice');
    const wrapper = control && control.closest('.kzsm-field');
    const error = wrapper && wrapper.querySelector('.kzsm-error');
    return error && !error.hidden ? error.textContent.trim() : '';
  });
  saleError.includes('lower than the regular price')
    ? pass('a variation field error lands on that field') : fail('sale error was ' + JSON.stringify(saleError));

  // ---- New product ----
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 }).catch(() => {});
  const newTitle = await page.textContent('h1.kzsm-page__title').catch(() => '');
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

  // ---- Order matters for photos, not for categories ----
  // Un-ticking a category and ticking it again is not a change: the set is the
  // same even though the array order is not. The gallery is the opposite case,
  // checked below, and getting either backwards is a bug in the other.
  await page.goto(BASE + '/manage/products/101/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });

  const firstCategory = '.kzsm-checkbox-list input[type="checkbox"]';
  await page.check(firstCategory);
  await page.waitForTimeout(150);
  const afterTick = await page.textContent('.kzsm-savebar__state');

  await page.uncheck(firstCategory);
  await page.waitForTimeout(150);
  const afterUntick = await page.textContent('.kzsm-savebar__state');

  afterTick.includes('Unsaved changes') && afterUntick.includes('All changes saved')
    ? pass('re-ticking a category leaves the product clean')
    : fail(`after tick "${afterTick.trim()}", after untick "${afterUntick.trim()}"`);

  // ---- Photographs ----
  // A product with photos shows them; the editor holds the records but saves
  // only the ids, so the two must not drift apart.
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });

  const mainPhoto = await page.getAttribute('.kzsm-photo__frame img', 'src').catch(() => null);
  mainPhoto && mainPhoto.startsWith('data:image/svg') ? pass('the main photo is shown') : fail('main photo src was ' + String(mainPhoto).slice(0, 40));

  const extraPhotos = (await page.$$('.kzsm-photo-grid__item')).length;
  extraPhotos === 2 ? pass('the extra photos are shown') : fail('extra photo count was ' + extraPhotos);

  const cleanOnLoad = await page.textContent('.kzsm-savebar__state');
  cleanOnLoad.includes('All changes saved') ? pass('photos alone do not mark the product unsaved') : fail('save state on load was ' + JSON.stringify(cleanOnLoad));

  // Reordering is available without a drag, which a touch screen and a
  // keyboard both need.
  const firstBefore = await page.getAttribute('.kzsm-photo-grid__item:first-child img', 'src');
  await page.click('.kzsm-photo-grid__item:nth-child(2) .kzsm-photo-grid__actions .kzsm-icon-button:first-child');
  await page.waitForTimeout(150);
  const firstAfter = await page.getAttribute('.kzsm-photo-grid__item:first-child img', 'src');
  firstBefore !== firstAfter ? pass('extra photos can be reordered without dragging') : fail('reordering did not change the order');

  const dirtyAfterReorder = await page.textContent('.kzsm-savebar__state');
  dirtyAfterReorder.includes('Unsaved changes') ? pass('reordering counts as a change') : fail('after reorder: ' + JSON.stringify(dirtyAfterReorder));

  // Removing the main photo clears it rather than leaving a dangling frame.
  await page.click('.kzsm-photo__actions .kzsm-button:last-child');
  await page.waitForTimeout(150);
  const emptied = await page.isVisible('.kzsm-photo__frame--empty');
  emptied ? pass('the main photo can be removed') : fail('removing the main photo left the frame filled');

  // The picker lists the library, and a chosen photo becomes the main one.
  await page.click('.kzsm-photo__actions .kzsm-button:first-child');
  await page.waitForSelector('.kzsm-media-tile', { timeout: 6000 });
  const tileCount = (await page.$$('.kzsm-media-tile')).length;
  tileCount === 8 ? pass('the picker lists the photo library') : fail('picker showed ' + tileCount + ' photos');

  const useButton = page.locator('.kzsm-modal__actions .kzsm-button--primary');
  await useButton.isDisabled() ? pass('nothing can be used until something is chosen') : fail('the use button was enabled with no selection');

  // A different photo from the one the product started with, so the save has
  // a real change to send and the assertion below means something.
  await page.click('.kzsm-media-tile:nth-child(4)');
  const chosenState = await page.getAttribute('.kzsm-media-tile:nth-child(4)', 'aria-selected');
  chosenState === 'true' ? pass('choosing a photo marks it selected') : fail('aria-selected was ' + chosenState);

  await useButton.click();
  await page.waitForTimeout(250);
  const refilled = await page.isVisible('.kzsm-photo__frame img');
  refilled ? pass('the chosen photo becomes the main one') : fail('the main photo was not set');

  // A web server can refuse a large upload before the store sees it, with a
  // page of its own. That is a photo too large, not "something went wrong".
  await page.click('.kzsm-photo__actions .kzsm-button:first-child');
  await page.waitForSelector('.kzsm-media-tile');
  await page.route('**/v1/media', (route) => (route.request().method() === 'POST'
    ? route.fulfill({ status: 413, contentType: 'text/html', body: '<html><body><h1>413 Request Entity Too Large</h1></body></html>' })
    : route.continue()));
  await page.setInputFiles('#kzsm-media-upload', { name: 'huge.jpg', mimeType: 'image/jpeg', buffer: Buffer.alloc(2048, 1) });
  await page.waitForTimeout(500);
  await page.unroute('**/v1/media');

  const refusedUpload = await page.textContent('.kzsm-modal .kzsm-alert').catch(() => '');
  refusedUpload.includes('too large for this store')
    ? pass('an upload the web server refuses as too large says so')
    : fail('the refused upload said ' + JSON.stringify(refusedUpload));
  await page.click('.kzsm-modal__actions .kzsm-button--secondary');
  await page.waitForTimeout(200);

  // Searching the library narrows it, and a search with no matches says so
  // rather than showing an empty grid.
  await page.click('.kzsm-photo__actions .kzsm-button:first-child');
  await page.waitForSelector('.kzsm-media-tile');
  await page.fill('#kzsm-media-search', 'basket');
  await page.waitForTimeout(600);
  const searched = (await page.$$('.kzsm-media-tile')).length;
  searched === 1 ? pass('the picker can be searched') : fail('search left ' + searched + ' photos');

  await page.fill('#kzsm-media-search', 'zzzznothing');
  await page.waitForTimeout(600);
  const pickerEmpty = await page.textContent('.kzsm-modal .kzsm-empty__title').catch(() => '');
  pickerEmpty.includes('Nothing matches') ? pass('an empty picker search says so') : fail('picker empty title was ' + JSON.stringify(pickerEmpty));

  await page.keyboard.press('Escape');
  await page.waitForTimeout(200);
  const pickerClosed = !(await page.isVisible('.kzsm-modal'));
  pickerClosed ? pass('Escape closes the picker') : fail('Escape left the picker open');

  // A save sends the ids, never the rendered records.
  let savedBody = null;
  await page.route('**/v1/products/100', async (route) => {
    if (route.request().method() === 'PATCH') savedBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);
  await page.unroute('**/v1/products/100');

  savedBody && Array.isArray(savedBody.galleryIds) && typeof savedBody.imageId === 'number'
    && !('gallery' in savedBody) && !('image' in savedBody) && !('name' in savedBody)
    ? pass('saving sends only the changed photo ids, not the rendered records')
    : fail('saved body was ' + JSON.stringify(savedBody));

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

  // The list itself must not push the page sideways. A table wider than the
  // screen is meant to scroll inside its own wrapper; when an absolutely
  // positioned descendant escapes that wrapper, the whole document scrolls
  // instead and the navigation slides off. That shipped unnoticed.
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 });

  for (const width of [1280, 768, 390]) {
    await page.setViewportSize({ width, height: 900 });
    await page.waitForTimeout(150);
    const scrolled = await page.evaluate(() => {
      window.scrollTo(9999, 0);
      const x = window.scrollX;
      window.scrollTo(0, 0);
      return x;
    });
    scrolled === 0
      ? pass(`the products list does not scroll the page sideways at ${width}px`)
      : fail(`the products list scrolled the page ${scrolled}px at ${width}px`);
  }

  // ---- Descriptions read as words, not as tags ----
  await page.goto(BASE + '/manage/products/121/', { waitUntil: 'networkidle' });
  await settle();

  const descSurface = page.locator('#kzsm-description');

  (await page.locator('.kzsm-richtext__toolbar').count()) === 2
    ? pass('both descriptions get a formatting bar') : fail('formatting bars were ' + await page.locator('.kzsm-richtext__toolbar').count());

  const shown = (await descSurface.textContent()) || '';
  !shown.includes('<p>') && shown.includes('The full description')
    ? pass('the description reads as words rather than as tags') : fail('the description showed ' + JSON.stringify(shown));

  // Formatting a selection changes the stored markup, not just the look.
  await descSurface.click();
  await page.keyboard.press('Home');
  await page.keyboard.down('Shift');
  for (let i = 0; i < 4; i += 1) await page.keyboard.press('ArrowRight');
  await page.keyboard.up('Shift');
  await page.locator('#kzsm-description').evaluate(() => {});
  await page.locator('.kzsm-richtext__toolbar').last().getByRole('button', { name: 'Bold' }).click();
  await page.waitForTimeout(200);

  const bolded = await descSurface.innerHTML();
  /<(b|strong)>/i.test(bolded) ? pass('the bold button marks the words up') : fail('after bolding the markup was ' + JSON.stringify(bolded));

  // The code is still reachable for anyone who wants it.
  await page.locator('.kzsm-richtext__source').last().click();
  await page.waitForTimeout(200);

  const sourceValue = await page.locator('.kzsm-richtext').last().locator('textarea').inputValue();
  sourceValue.includes('<p>') ? pass('the code is there for anyone who wants it') : fail('the code box held ' + JSON.stringify(sourceValue));

  // ---- Content that relied on WordPress to add its paragraphs ----
  // A great many descriptions are stored as runs of text with blank lines and
  // no <p> anywhere, because WordPress inserts the paragraphs on the way out.
  // HTML collapses those newlines to spaces, so without this the two paragraphs
  // would show as one run-on line and saving would lose the break the customer
  // currently sees.
  const paragraphs = await page.evaluate(async () => {
    const m = await import('/plugin/assets/js/ui/richtext.js');

    return {
      blankLines: m.toEditable('<em>One</em>\n\nTwo'),
      alreadyBlocks: m.toEditable('<p>One</p><p>Two</p>'),
      singleLine: m.toEditable('Just one line'),
      singleNewline: m.toEditable('One\nTwo'),
      blankInsideTag: m.toEditable('One\n\n<a title="x\n\ny" href="/a">Two</a>\nThree\n'),
    };
  });

  paragraphs.blankLines === '<p><em>One</em></p><p>Two</p>'
    ? pass('a blank line becomes a paragraph, as WordPress would render it')
    : fail('blank lines gave ' + JSON.stringify(paragraphs.blankLines));

  paragraphs.alreadyBlocks === '<p>One</p><p>Two</p>'
    ? pass('markup that already says where its paragraphs are is left alone')
    : fail('block markup was rewritten to ' + JSON.stringify(paragraphs.alreadyBlocks));

  paragraphs.singleLine === 'Just one line'
    ? pass('a single line is not wrapped in anything') : fail('one line gave ' + JSON.stringify(paragraphs.singleLine));

  paragraphs.blankInsideTag === '<p>One</p><p><a title="x\n\ny" href="/a">Two</a><br>Three</p>'
    ? pass('a blank line inside a tag is left where it is')
    : fail('a blank line inside a tag gave ' + JSON.stringify(paragraphs.blankInsideTag));

  paragraphs.singleNewline === '<p>One<br>Two</p>'
    ? pass('a single newline becomes a line break, as WordPress would render it')
    : fail('a newline gave ' + JSON.stringify(paragraphs.singleNewline));

  // ---- A description this cannot rebuild is left alone ----
  await page.goto(BASE + '/manage/products/104/', { waitUntil: 'networkidle' });
  await settle();

  const builderNote = await page.textContent('.kzsm-richtext--plain .kzsm-help').catch(() => '');
  builderNote.includes('built with something else')
    ? pass('a page-builder description keeps the plain box, and says why')
    : fail('the page-builder note was ' + JSON.stringify(builderNote));

  const builderRaw = await page.locator('#kzsm-description').inputValue();
  builderRaw.includes('elementor-widget')
    ? pass('and its markup is shown exactly as stored') : fail('the stored markup was ' + JSON.stringify(builderRaw));

  // ---- Saving something else never rewrites a description ----
  await page.goto(BASE + '/manage/products/120/', { waitUntil: 'networkidle' });
  await settle();

  let renameBody = null;
  await page.route('**/v1/products/120', async (route) => {
    if (route.request().method() !== 'GET') renameBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });

  await page.fill('#kzsm-name', 'Stitched leather coaster, renamed');
  await page.locator('.kzsm-savebar .kzsm-button--primary').click();
  await settle();
  await page.unroute('**/v1/products/120');

  renameBody && 'name' in renameBody && !( 'description' in renameBody ) && !( 'shortDescription' in renameBody )
    ? pass('renaming a product does not rewrite its description')
    : fail('the save carried ' + JSON.stringify(Object.keys(renameBody || {})));

  // ---- Bulk actions on the list ----
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await settle();

  const bulkbar = page.locator('.kzsm-stock-savebar');
  const boxes = page.locator('.kzsm-table tbody input[type=checkbox]');

  await bulkbar.isHidden() ? pass('the bulk bar stays away until something is ticked') : fail('the bulk bar was showing with nothing ticked');

  await boxes.nth(0).check();
  await boxes.nth(1).check();
  await page.waitForTimeout(200);

  (await bulkbar.textContent() || '').includes('2 products selected')
    ? pass('the bulk bar counts what is ticked') : fail('the bar said ' + JSON.stringify(await bulkbar.textContent()));

  // The header box reflects a part-selected page rather than claiming all or none.
  const headerState = await page.locator('#kzsm-select-all').evaluate((node) => ({ checked: node.checked, mixed: node.indeterminate }));
  !headerState.checked && headerState.mixed
    ? pass('the header box shows the page as part-selected') : fail('header box was ' + JSON.stringify(headerState));

  // Nothing happens until it says what it is about to do.
  await bulkbar.locator('.kzsm-select').selectOption('draft');
  await bulkbar.getByRole('button', { name: 'Apply' }).click();
  await page.waitForTimeout(400);

  const confirmText = await page.textContent('.kzsm-modal').catch(() => '');
  confirmText.includes('2 products') && confirmText.includes('Draft')
    ? pass('a bulk change says how many and to what before doing it')
    : fail('the confirmation said ' + JSON.stringify(confirmText));

  let bulkBody = null;
  await page.route('**/v1/products/batch', async (route) => {
    bulkBody = JSON.parse(route.request().postData() || '{}');
    await route.continue();
  });

  await page.locator('.kzsm-modal').getByRole('button', { name: 'Apply' }).click();
  await settle();
  await page.unroute('**/v1/products/batch');

  const sentItems = (bulkBody && bulkBody.items) || [];
  bulkBody && bulkBody.action === 'status' && bulkBody.status === 'draft'
    && sentItems.length === 2 && sentItems.every((item) => item.id && item.version)
    ? pass('every ticked product goes in one request, each carrying its own version')
    : fail('bulk body was ' + JSON.stringify(bulkBody));

  const drafts = await page.$$eval('.kzsm-table tbody tr', (rows) =>
    rows.slice(0, 2).map((row) => (row.textContent || '').includes('Draft')));
  drafts.every(Boolean) ? pass('both products show their new status') : fail('statuses were ' + JSON.stringify(drafts));

  await bulkbar.isHidden() ? pass('the bulk bar clears once the change is done') : fail('the bar stayed after a clean run');

  // ---- One refusal does not cost the rest ----
  await boxes.nth(0).check();
  await boxes.nth(1).check();
  await boxes.nth(2).check();
  await page.waitForTimeout(200);

  await page.route('**/v1/products/batch', async (route) => {
    const body = JSON.parse(route.request().postData() || '{}');
    const [first, ...rest] = body.items || [];

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ data: {
        action: body.action,
        done: rest.map((item) => Number(item.id)),
        failed: [ { id: Number(first.id), code: 'kzsm_product_conflict',
          message: 'This product was changed somewhere else while you were editing it.' } ],
      } }),
    });
  });

  await bulkbar.locator('.kzsm-select').selectOption('publish');
  await bulkbar.getByRole('button', { name: 'Apply' }).click();
  await page.waitForTimeout(300);
  await page.locator('.kzsm-modal').getByRole('button', { name: 'Apply' }).click();
  await page.waitForTimeout(600);
  await page.unroute('**/v1/products/batch');

  const partial = await page.textContent('.kzsm-alert--warning').catch(() => '');
  partial.includes('changed somewhere else')
    ? pass('a product that could not be changed is named, with the reason')
    : fail('the partial-failure message was ' + JSON.stringify(partial));

  (await bulkbar.textContent() || '').includes('1 product selected')
    ? pass('only the refused product stays ticked; the rest were done')
    : fail('after a partial run the bar said ' + JSON.stringify(await bulkbar.textContent()));

  await bulkbar.getByRole('button', { name: 'Clear selection' }).click();
  await settle();
  await bulkbar.isHidden() ? pass('clearing the selection puts the bar away') : fail('the bar stayed after clearing');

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

  // On a phone each row is drawn as a card and the header row is only there
  // for screen readers, so what a row still shows is what the card holds.
  const mobileColumns = await page.$$eval('.kzsm-table tbody tr:first-child td', (n) =>
    n.filter((x) => getComputedStyle(x).display !== 'none' && x.getBoundingClientRect().width > 0).map((x) => x.dataset.column));
  const keeps = ['name', 'price', 'stock', 'status'];
  keeps.every((h) => mobileColumns.includes(h))
    ? pass('phone keeps the columns that matter (' + mobileColumns.join(', ') + ')')
    : fail('phone columns were ' + JSON.stringify(mobileColumns));

  !mobileColumns.some((m) => m === 'type' || m === 'updatedAt')
    ? pass('phone drops the secondary columns') : fail('secondary columns still shown: ' + JSON.stringify(mobileColumns));

  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/products-mobile.png', fullPage: false });

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 4)));
  failed.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failed.slice(0, 4)));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
