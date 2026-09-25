// Browser checks for the orders screens. Throwaway harness, not plugin code.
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

  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');

  // ---- The list ----
  await page.goto(BASE + '/manage/orders/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 });

  const rows = (await page.$$('.kzsm-table tbody tr')).length;
  rows === 14 ? pass(`the orders list shows ${rows} orders`) : fail('row count was ' + rows);

  // Most orders are one thing. "1 items" is what a real store showed.
  const counts = await page.$$eval('.kzsm-table tbody .kzsm-table__meta', (n) => n.map((x) => x.textContent.trim()));
  counts.includes('1 item') && counts.some((t) => /^[2-9] items$/.test(t)) && !counts.includes('1 items')
    ? pass('an order of one thing says "1 item", and more say "items"') : fail('item counts were ' + JSON.stringify(counts));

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
  const searched = await page.$$eval('.kzsm-table tbody td[data-column="customer"] .kzsm-orders__customer', (n) => n.map((x) => x.textContent.trim()));
  searched.length > 0 && searched.every((t) => t === 'Aisha Rahman')
    ? pass('searching by customer name works') : fail('search results were ' + JSON.stringify(searched));

  await page.fill('#kzsm-orders-search', 'zzzznothing');
  await settle();
  const emptyTitle = await page.textContent('.kzsm-empty__title').catch(() => '');
  emptyTitle.includes('No orders match') ? pass('an empty search says so') : fail('empty title was ' + JSON.stringify(emptyTitle));

  await page.click('.kzsm-empty .kzsm-button');
  await settle();
  (await page.$$('.kzsm-table tbody tr')).length === 14 ? pass('clear filters restores the list') : fail('clearing did not restore the list');

  // ---- Getting into an order ----
  // A store manager reported being unable to open an order on a list where
  // every order number was already a link. It was a link the colour of the
  // text beside it, in a row that did nothing, next to no other way in.
  //
  // Links in rows are deliberately not accent-coloured in 1.3 (UI standard,
  // Tables): the number is set apart by weight, and the row shows it opens by
  // underlining it under the pointer. So that is what is asserted, rather
  // than a colour the standard now forbids.
  const numberSel = '.kzsm-table tbody tr:first-child td:first-child a.kzsm-table__primary';
  const lookOf = (sel) => page.$eval(sel, (n) => {
    const style = getComputedStyle(n);
    return { weight: Number(style.fontWeight), line: style.textDecorationLine };
  });
  const linkLook = await lookOf(numberSel);
  const textLook = await lookOf('.kzsm-table tbody tr:first-child td[data-column="customer"] .kzsm-orders__customer');
  await page.hover('.kzsm-table tbody tr:first-child td[data-column="status"]');
  const hoveredLook = await lookOf(numberSel);
  await page.mouse.move(0, 0);
  linkLook.weight > textLook.weight && !/underline/.test(linkLook.line) && /underline/.test(hoveredLook.line)
    ? pass('the order number is drawn as a link, not as body text')
    : fail('the order number looked like ' + JSON.stringify({ atRest: linkLook, rowHovered: hoveredLook }) +
      ' beside text ' + JSON.stringify(textLook));

  const rowCursor = await page.$eval('.kzsm-table tbody tr:first-child', (n) => getComputedStyle(n).cursor);
  rowCursor === 'pointer' ? pass('a row that opens an order shows it under the pointer') : fail('row cursor was ' + rowCursor);

  const openers = await page.$$eval('.kzsm-table tbody td[data-column="actions"] a.kzsm-button', (n) =>
    n.map((x) => ({ text: x.textContent.trim(), label: x.getAttribute('aria-label') }))
  );
  openers.length === 14 && openers.every((o) => o.text === 'Open')
    ? pass('every row offers a button that says what it does')
    : fail('open buttons were ' + JSON.stringify(openers.slice(0, 3)));
  openers.every((o) => /^Open order \S+$/.test(o.label || ''))
    ? pass('each open button names its own order')
    : fail('open button labels were ' + JSON.stringify(openers.map((o) => o.label).slice(0, 3)));

  const firstNumber = (await page.textContent('.kzsm-table tbody tr:first-child td:first-child a')).trim();

  // Clicking the row is what people try first, so the row has to answer.
  await page.click('.kzsm-table tbody tr:first-child td[data-column="total"]');
  await page.waitForSelector('#kzsm-order-status', { timeout: 6000 }).catch(() => {});
  const fromRow = await page.textContent('h1.kzsm-page__title').catch(() => '');
  fromRow.includes(firstNumber)
    ? pass('clicking anywhere in the row opens that order')
    : fail('a row click landed on ' + JSON.stringify(fromRow) + ', not ' + firstNumber);

  // Back to the list by address, not by history: a click that did nothing
  // leaves the history somewhere else, and the suite should report that check
  // as failed rather than walk off the screen and die.
  await page.goto(BASE + '/manage/orders/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 });

  const openButton = page.locator('.kzsm-table tbody tr:first-child td[data-column="actions"] a');

  if ((await openButton.count()) === 1) {
    await openButton.click();
    await page.waitForSelector('#kzsm-order-status', { timeout: 6000 }).catch(() => {});
    const fromButton = await page.textContent('h1.kzsm-page__title').catch(() => '');
    fromButton.includes(firstNumber)
      ? pass('the open button opens that order')
      : fail('the open button landed on ' + JSON.stringify(fromButton));

    // One click is one step. A row that answered a click meant for the button
    // inside it would navigate twice, and Back would then go nowhere.
    await page.goBack();
    await settle();
    // The order's own items are a table too, so the address says which page Back reached.
    (await page.$('.kzsm-table tbody tr')) !== null && /\/manage\/orders\/$/.test(page.url())
      ? pass('opening from the button leaves one step to come back through')
      : fail('Back from the order did not return to the list');
  } else {
    fail('the row carries no button to open the order');
  }

  await page.goto(BASE + '/manage/orders/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 });

  // A held modifier means "somewhere else", so the row must keep its hands off.
  await page.click('.kzsm-table tbody tr:first-child td[data-column="total"]', { modifiers: [ 'Control' ] });
  await page.waitForTimeout(250);
  /\/manage\/orders\/$/.test(page.url())
    ? pass('a modified click on a row is left alone')
    : fail('a Ctrl-click on the row went to ' + page.url());

  // Dragging across a customer's name to copy it is not a request to leave the
  // page being copied from, so a click that ends a selection must not open one.
  const nameBox = await page
    .locator('.kzsm-table tbody tr:first-child td[data-column="customer"] .kzsm-orders__customer')
    .boundingBox();
  await page.mouse.move(nameBox.x + 2, nameBox.y + nameBox.height / 2);
  await page.mouse.down();
  await page.mouse.move(nameBox.x + nameBox.width - 2, nameBox.y + nameBox.height / 2, { steps: 10 });
  await page.mouse.up();
  await page.waitForTimeout(250);

  const dragged = await page.evaluate(() => String(window.getSelection() || ''));
  dragged.length > 0 && /\/manage\/orders\/$/.test(page.url())
    ? pass('selecting text in a row copies it rather than opening the order')
    : fail(dragged.length === 0 ? 'the drag selected nothing, so the check proved nothing' : 'selecting text opened the order');

  /*
   * A row that opens a record must still let the controls inside it answer
   * their own clicks. Nothing in an order row is such a control today, so the
   * rule is proved against one put there for the purpose — the next screen to
   * use a clickable row will have checkboxes and menus in it.
   */
  await page.evaluate(() => {
    // Drop the selection the drag above left behind, so this check stands on
    // its own rule rather than passing on the one before it.
    const selection = window.getSelection();

    if (selection) {
      selection.removeAllRanges();
    }

    const cell = document.querySelector('.kzsm-table tbody tr:first-child td[data-column="total"]');
    const probe = document.createElement('button');

    probe.id = 'kzsm-probe';
    probe.type = 'button';
    probe.textContent = 'probe';
    probe.addEventListener('click', () => {
      window.__probeClicked = true;
    });
    cell.appendChild(probe);
  });

  await page.click('#kzsm-probe');
  await page.waitForTimeout(250);

  const probeClicked = await page.evaluate(() => window.__probeClicked === true);
  const probeUrl = page.url();
  probeClicked && /\/manage\/orders\/$/.test(probeUrl)
    ? pass('a control inside a row answers its own click, and the row stays put')
    : fail('a click on a control in the row ' + (probeClicked ? 'also went to ' + probeUrl : 'never reached the control'));

  await page.goto(BASE + '/manage/orders/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr', { timeout: 6000 });

  // ---- The order screen ----
  await page.click('.kzsm-table tbody tr:first-child td:first-child a');
  await page.waitForSelector('#kzsm-order-status', { timeout: 6000 });

  const title = await page.textContent('h1.kzsm-page__title');
  /Order #\d+/.test(title) ? pass('the order screen is titled by its number') : fail('title was ' + JSON.stringify(title));

  // What was bought and what happened to it lead; the facts about the order
  // sit beside them.
  const cardTitles = (column) => page.$$eval(column + ' .kzsm-card__title', (n) => n.map((x) => x.textContent.trim()));
  const mainCards = await cardTitles('.kzsm-editor__main');
  const sideCards = await cardTitles('.kzsm-editor__side');
  ['Items', 'History and notes'].every((s) => mainCards.includes(s)) &&
  ['Status', 'Customer', 'Payment', 'Addresses'].every((s) => sideCards.includes(s))
    ? pass('the order screen groups what it shows')
    : fail('cards were ' + JSON.stringify({ main: mainCards, side: sideCards }));

  // The customer card uses the same block for the email, so read the address
  // from the card that is about addresses.
  const address = await page
    .locator('.kzsm-editor__side .kzsm-card', { has: page.locator('.kzsm-card__title', { hasText: /^Addresses$/ }) })
    .locator('.kzsm-address')
    .allTextContents()
    .then((n) => n.join(' | '))
    .catch(() => '');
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
  conflict.includes('Someone else changed this order') && !conflict.includes('product')
    ? pass('an order changed elsewhere is called an order') : fail('conflict text was ' + JSON.stringify(conflict));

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

  // ---- A change saved but not shown is not offered again ----
  // The store made the change and only showing the order afterwards failed.
  // Called a failure, it invites the same change again, and a note sent to the
  // customer would reach them twice. The store makes the change here (the
  // request goes through) and the page is told it could not be shown.
  const savedNotShown = JSON.stringify({
    code: 'kzsm_saved_not_shown',
    message: 'Your change was saved, but this page could not show it. Reload the page to see it, rather than making the change again.',
    data: { status: 500 },
  });
  const unreadable = JSON.stringify({ code: 'kzsm_unexpected_error', message: 'Something went wrong.', data: { status: 500 } });
  const toastText = () => page.$$eval('.kzsm-toast__body', (n) => n.map((x) => x.textContent.trim()).join(' | '));
  let orderReadFails = false;
  let notePosts = 0;

  provokingServerErrors = true;

  await page.route('**/v1/orders/5000**', async (route) => {
    const request = route.request();

    if (request.method() === 'GET') {
      return orderReadFails
        ? route.fulfill({ status: 500, contentType: 'application/json', body: unreadable })
        : route.continue();
    }

    if (request.url().endsWith('/notes')) notePosts++;

    await route.fetch();
    await route.fulfill({ status: 500, contentType: 'application/json', body: savedNotShown });
  });

  await page.goto(BASE + '/manage/orders/5000/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-order-status', { timeout: 6000 });

  const moveTo = async (status) => {
    await page.selectOption('#kzsm-order-status', status);
    await page.click('.kzsm-editor__side .kzsm-button--primary');
    await page.waitForSelector('.kzsm-modal', { timeout: 4000 });
    await page.click('.kzsm-modal__actions .kzsm-button--primary');
    await page.waitForTimeout(700);
  };

  await moveTo('on-hold');

  const shownAfterSave = await page.textContent('.kzsm-editor__side');
  const alertsAfterSave = await page.$$eval('.kzsm-alert', (n) => n.map((x) => x.textContent).join(' | '));
  shownAfterSave.includes('currently On hold') && !alertsAfterSave.includes('could not be saved') && (await toastText()).includes('Order updated')
    ? pass('a status change saved but not shown is read back and shown as made')
    : fail('after a saved-but-not-shown status change the side said ' + JSON.stringify(shownAfterSave.slice(0, 120)) + ', alerts ' + JSON.stringify(alertsAfterSave));

  orderReadFails = true;
  await moveTo('processing');

  const savedNotice = await page.textContent('.kzsm-page .kzsm-alert').catch(() => '');
  savedNotice.includes('Your change was saved') && !savedNotice.includes('could not be saved')
    ? pass('when the order still cannot be read, the page says the change was saved')
    : fail('the notice read ' + JSON.stringify(savedNotice));

  // A note, with the order read back.
  orderReadFails = false;
  await page.goto(BASE + '/manage/orders/5000/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-order-note', { timeout: 6000 });

  await page.fill('#kzsm-order-note', 'Parcel handed to the courier.');
  await page.check('#kzsm-order-note-customer');
  await page.click('.kzsm-editor__main .kzsm-button--secondary');
  await page.waitForTimeout(700);

  const courierNotes = await page.$$eval('.kzsm-note p:first-child', (n) => n.map((x) => x.textContent.trim()).filter((t) => t === 'Parcel handed to the courier.'));
  courierNotes.length === 1 && (await page.inputValue('#kzsm-order-note')) === '' && (await toastText()).includes('Note added')
    ? pass('a note saved but not shown is read back, shown once, and the box is emptied')
    : fail('notes matching: ' + courierNotes.length + ', box ' + JSON.stringify(await page.inputValue('#kzsm-order-note')));

  // A note, with the order still unreadable afterwards: nothing is left to
  // send a second time.
  orderReadFails = true;
  notePosts = 0;
  await page.fill('#kzsm-order-note', 'Refund on its way.');
  await page.check('#kzsm-order-note-customer');
  await page.click('.kzsm-editor__main .kzsm-button--secondary');
  await page.waitForTimeout(700);

  const boxAfter = await page.inputValue('#kzsm-order-note');
  const tickedAfter = await page.isChecked('#kzsm-order-note-customer');
  const noteNotice = await page.textContent('.kzsm-page .kzsm-alert').catch(() => '');

  await page.click('.kzsm-editor__main .kzsm-button--secondary');
  await page.waitForTimeout(500);

  boxAfter === '' && !tickedAfter && noteNotice.includes('Your change was saved') && notePosts === 1
    ? pass('a note saved but not shown cannot be sent to the customer a second time')
    : fail('box ' + JSON.stringify(boxAfter) + ', ticked ' + tickedAfter + ', notice ' + JSON.stringify(noteNotice) + ', posts ' + notePosts);

  await page.unroute('**/v1/orders/5000**');
  provokingServerErrors = false;

  // ---- Working through the run, rather than back to the list each time ----
  await page.goto(BASE + '/manage/orders/5003/', { waitUntil: 'networkidle' });
  await settle();

  (await page.$$('.kzsm-orderbar__queue')).length === 0
    ? pass('an order reached by a link is offered no place in a run')
    : fail('a deep link claimed a position in a queue it could not know');

  await page.goto(BASE + '/manage/orders/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-table tbody tr');

  const listedIds = await page.$$eval('.kzsm-table tbody td:first-child a[data-path^="/orders/"]', (links) =>
    links.map((a) => a.dataset.path));

  await page.locator('.kzsm-table tbody td:first-child a[data-path^="/orders/"]').nth(1).click();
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

  await page.locator('.kzsm-table tbody td:first-child a[data-path^="/orders/"]').first().click();
  await settle();
  await page.waitForTimeout(400);

  const filteredPlace = (await page.textContent('.kzsm-orderbar__queue')) || '';
  filteredPlace.includes('1 of ' + processingCount) && /Processing/i.test(filteredPlace)
    ? pass('filtering the list changes the run, and the screen says which run')
    : fail('the filtered position said ' + JSON.stringify(filteredPlace.trim()));

  // ---- Printing ----
  (await page.getByRole('button', { name: 'Print' }).count()) === 1
    ? pass('an order offers to print itself') : fail('no print button on the order');

  // The order bar is gone: its back link, place in the run and Print button
  // now live in the page header, so those are what must stay off paper. Laid
  // out as print, rather than read from the stylesheet, so a rule naming an
  // element that no longer exists cannot pass for one that hides it.
  await page.emulateMedia({ media: 'print' });
  const printedChrome = await page.evaluate(() =>
    ['.kzsm-page-header__back', '.kzsm-orderbar__queue', '.kzsm-page-header__actions']
      .map((sel) => {
        const node = document.querySelector(sel);
        return { sel, present: !!node, printed: !!node && node.getClientRects().length > 0 };
      }));
  const printedTitle = await page.evaluate(() => {
    const h1 = document.querySelector('h1.kzsm-page__title');
    return !!h1 && h1.getClientRects().length > 0;
  });
  await page.emulateMedia({ media: 'screen' });
  printedChrome.every((c) => c.present && !c.printed) && printedTitle
    ? pass('the screen\'s own chrome is dropped from the printed page')
    : fail('on paper: ' + JSON.stringify(printedChrome) + ', order number printed ' + printedTitle);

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
