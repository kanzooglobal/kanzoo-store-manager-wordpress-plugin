// Browser checks for the reports screen. Throwaway harness, not plugin code.
const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const API = BASE + '/wp-json/kanzoo-store-manager/v1/';
const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

const money = (text) => Number(String(text).replace(/[^0-9.-]/g, ''));

// The chart, breakdown and best sellers are sibling titled cards since 1.3, so
// each is found by its own title rather than by where it falls on the page.
const titledCard = (title) => `section.kzsm-card:has(> .kzsm-card__header .kzsm-card__title:text-is("${title}"))`;

(async () => {
  const browser = await chromium.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
  const page = await browser.newPage({ viewport: { width: 1280, height: 950 } });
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

  // ---- The screen exists and is reachable ----
  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  const navPaths = await page.$$eval('.kzsm-nav__link', (n) => n.map((x) => x.dataset.path));
  navPaths.includes('/reports') ? pass('Reports is in the navigation') : fail('nav was ' + JSON.stringify(navPaths));

  await page.click('.kzsm-nav__link[data-path="/reports"]');
  await settle();
  await page.waitForSelector('.kzsm-chart__bar', { timeout: 6000 });

  // ---- The headline figures ----
  const figures = await page.$$eval('.kzsm-grid .kzsm-stat', (nodes) =>
    nodes.map((node) => ({
      label: node.querySelector('.kzsm-stat__label').textContent.trim(),
      value: node.querySelector('.kzsm-stat__value').textContent.trim(),
      change: (node.querySelector('.kzsm-stat__change') || {}).textContent || '',
    })));

  figures.length === 4 ? pass('four headline figures') : fail('figures were ' + JSON.stringify(figures.map((f) => f.label)));
  figures[0] && figures[0].value.startsWith('£') ? pass('sales are shown in the store currency') : fail('sales read ' + JSON.stringify(figures[0]));
  figures.every((f) => f.change.trim() !== '')
    ? pass('every figure is compared with the period before')
    : fail('a figure had no comparison: ' + JSON.stringify(figures.map((f) => f.change)));

  // WooCommerce counts an order on the day it was paid for unless the store
  // chose otherwise, so the orders figure says which date it goes by.
  const hints = await page.$$eval('.kzsm-grid .kzsm-stat__hint', (n) => n.map((x) => x.textContent.trim()));
  hints.includes('Orders paid for in this period') && !hints.some((h) => h.includes('placed'))
    ? pass('orders are said to be counted by the date they were paid for')
    : fail('hints were ' + JSON.stringify(hints));
  hints.some((h) => h.includes('less any refunded'))
    ? pass('items sold says refunded items come off')
    : fail('hints were ' + JSON.stringify(hints));

  const period = await page.textContent('.kzsm-reports__period');
  /Compared with .*\d{4}/.test(period) ? pass('the screen names the period it compares against') : fail('period read ' + JSON.stringify(period));

  // The comparison must end before the period starts, or the two overlap and
  // the percentages are measured against part of themselves.
  const summary = await (await page.request.get(API + 'reports?range=last_30_days')).json();
  summary.data.comparison.to < summary.data.range.from
    ? pass('the comparison period ends before the period begins')
    : fail(`comparison ${summary.data.comparison.to} does not precede ${summary.data.range.from}`);

  // ---- The chart ----
  const bars = await page.$$('.kzsm-chart__bar');
  bars.length === summary.data.points.length
    ? pass(`the chart draws one bar per day (${bars.length})`)
    : fail(`${bars.length} bars for ${summary.data.points.length} points`);

  const gridLabels = await page.$$eval('.kzsm-chart__gridlabel', (n) => n.map((x) => x.textContent.trim()));
  const top = money(gridLabels[0]);
  const peak = Math.max(...summary.data.points.map((p) => p.netRevenue));
  top >= peak && top % 100 === 0
    ? pass(`the scale is rounded up to a whole figure (${gridLabels[0]} over a peak of ${peak})`)
    : fail(`scale was ${JSON.stringify(gridLabels)} for a peak of ${peak}`);

  await page.hover('.kzsm-chart__bar:nth-child(6)');
  await page.waitForTimeout(150);
  const readout = await page.textContent('.kzsm-chart__readout');
  readout && readout.includes('£') && /\d{4}/.test(readout)
    ? pass('hovering a bar reads out that period and its takings')
    : fail('readout was ' + JSON.stringify(readout));

  await page.click('.kzsm-chart__details > summary');
  await page.waitForTimeout(150);
  const chartRows = await page.$$('.kzsm-chart__details tbody tr');
  chartRows.length === summary.data.points.length
    ? pass('the figures behind the chart are available as a table')
    : fail(`${chartRows.length} table rows for ${summary.data.points.length} points`);

  // ---- The breakdown adds up ----
  const lines = await page.$$eval(titledCard('How this is worked out') + ' .kzsm-table tbody tr', (rows) =>
    rows.map((row) => [row.cells[0].textContent.trim(), row.cells[1].textContent.trim()]));
  const amount = (label) => {
    const row = lines.find((l) => l[0] === label);
    return row ? Number(row[1].replace(/[^0-9.-]/g, '')) : NaN;
  };
  const near = (a, b) => Math.abs(a - b) < 0.02;

  // Read as written: the amounts carry their own signs, so the lines add up.
  // The sign belongs in front of the currency symbol, not between it and the
  // digits — "£-2,026.21" is not how any currency is written.
  const discount = (lines.find((l) => l[0] === 'Discounts') || [])[1] || '';
  amount('Discounts') < 0 && amount('Refunds') < 0 && /^-\D/.test(discount)
    ? pass(`money taken off is shown as a negative amount (${discount})`)
    : fail(`deductions read ${JSON.stringify(discount)} and ${amount('Refunds')}`);
  near(amount('Before discounts and refunds') + amount('Discounts') + amount('Refunds'), amount('Sales'))
    ? pass('the breakdown arrives at the sales figure it is under')
    : fail(`breakdown does not reconcile: ${JSON.stringify(lines)}`);
  near(amount('Sales') + amount('Tax') + amount('Delivery'), amount('Total taken from customers'))
    ? pass('the breakdown arrives at the total taken')
    : fail(`total does not reconcile: ${JSON.stringify(lines)}`);
  near(amount('Sales'), money(figures[0].value))
    ? pass('the breakdown agrees with the headline figure')
    : fail(`breakdown says ${amount('Sales')} but the headline says ${figures[0].value}`);

  // A store that counts orders on the day they were placed is told so.
  await page.route('**/v1/reports?*', async (route) => {
    const response = await route.fetch();
    const payload = await response.json();
    payload.data.dateBasis = 'placed';
    await route.fulfill({ response, json: payload });
  });
  await page.goto(BASE + '/manage/reports/', { waitUntil: 'networkidle' });
  await settle();
  await page.waitForSelector('.kzsm-grid .kzsm-stat__hint', { timeout: 6000 });
  const placedHints = await page.$$eval('.kzsm-grid .kzsm-stat__hint', (n) => n.map((x) => x.textContent.trim()));
  await page.unroute('**/v1/reports?*');
  placedHints.includes('Orders placed in this period')
    ? pass('a store counting orders by the day they were placed says placed')
    : fail('hints were ' + JSON.stringify(placedHints));

  // ---- Date ranges ----
  await page.click('.kzsm-segmented__option:has-text("Today")');
  await settle();
  await page.waitForTimeout(250);
  const todayBars = (await page.$$('.kzsm-chart__bar')).length;
  const todayPeriod = await page.textContent('.kzsm-reports__dates');
  todayBars > 1 && todayBars <= 24 && !todayPeriod.includes('–')
    ? pass(`a single day is charted by the hour (${todayBars} bars)`)
    : fail(`today gave ${todayBars} bars and read ${JSON.stringify(todayPeriod)}`);

  await page.click('.kzsm-segmented__option:has-text("Choose dates")');
  await page.waitForTimeout(250);
  await page.fill('#kzsm-report-from', '2026-09-20');
  await page.fill('#kzsm-report-to', '2026-09-07');
  await page.click('.kzsm-reports__custom .kzsm-button');
  await page.waitForTimeout(250);
  (await page.isVisible('.kzsm-reports__message'))
    ? pass('dates the wrong way round are refused before anything is asked for')
    : fail('a backwards date range was accepted');

  await page.fill('#kzsm-report-from', '2026-09-01');
  await page.click('.kzsm-reports__custom .kzsm-button');
  await settle();
  await page.waitForTimeout(250);
  const customBars = (await page.$$('.kzsm-chart__bar')).length;
  const customPeriod = await page.textContent('.kzsm-reports__dates');
  customBars === 7 && customPeriod.includes('1 Sept 2026') && customPeriod.includes('7 Sept 2026')
    ? pass('a chosen range covers both days in full')
    : fail(`custom range gave ${customBars} bars reading ${JSON.stringify(customPeriod)}`);

  // The client refusing a bad range is a convenience; the server refusing it is
  // the rule. A request that never went through the form must fail too.
  const backwards = await page.request.get(API + 'reports?range=custom&from=2026-09-30&to=2026-09-01');
  backwards.status() === 400
    ? pass('the server refuses a backwards range on its own account')
    : fail('the server answered ' + backwards.status() + ' to a backwards range');

  // ---- Best sellers ----
  await page.click('.kzsm-segmented__option:has-text("Last 30 days")');
  await settle();
  await page.waitForTimeout(250);

  const bestSellers = titledCard('Best sellers');
  const sellers = () => page.$$eval(
    bestSellers + ' .kzsm-table tbody tr td:first-child',
    (cells) => cells.map((c) => c.textContent.trim().split('SKU')[0].trim()));

  const bySales = await sellers();
  const asked = [];
  const anyReport = (url) => url.pathname.includes('/v1/reports');

  await page.route(anyReport, async (route) => { asked.push(route.request().url()); await route.continue(); });
  // The ranking belongs to the list, so it sits in the best sellers card's own header.
  await page.click(bestSellers + ' .kzsm-card__header .kzsm-segmented__option:has-text("By items sold")');
  await page.waitForTimeout(700);
  const byItems = await sellers();
  await page.unroute(anyReport);

  // A list that emptied would differ from the one before it too.
  byItems.length > 0 && JSON.stringify(bySales) !== JSON.stringify(byItems)
    ? pass('ranking by items sold reorders the list')
    : fail('the ranking did not change the order: ' + JSON.stringify(bySales) + ' became ' + JSON.stringify(byItems));
  asked.length === 1 && /reports\/products/.test(asked[0])
    ? pass('changing the ranking reloads only the list, not the whole report')
    : fail('requests were ' + JSON.stringify(asked));

  // A best sellers row can now open its product on a click anywhere on it, so
  // a row that does so is as much a link as an anchor inside it.
  const deleted = await page.$$eval(bestSellers + ' .kzsm-table tbody tr', (rows) =>
    rows.filter((r) => r.textContent.includes('no longer in your store'))
      .map((r) => !!r.querySelector('a') || r.classList.contains('kzsm-table__row--opens')));
  deleted.length === 1 && deleted[0] === false
    ? pass('a product that has since been deleted is listed, but not linked to')
    : fail('deleted product rows were ' + JSON.stringify(deleted));

  // ---- Incomplete and missing figures ----
  await page.route('**/v1/reports?*', async (route) => {
    const response = await route.fetch();
    const payload = await response.json();
    payload.data.availability = { ready: true, importing: false, pending: 1284 };
    await route.fulfill({ response, body: JSON.stringify(payload) });
  });
  await page.reload({ waitUntil: 'networkidle' });
  await settle();
  const warning = await page.textContent('.kzsm-alert--warning').catch(() => '');
  warning.includes('1,284') && /incomplete/i.test(warning)
    ? pass('orders missing from the figures are reported rather than quietly left out')
    : fail('incomplete-data warning was ' + JSON.stringify(warning));
  await page.unroute('**/v1/reports?*');

  // A store can have WooCommerce add orders to its reports on a schedule,
  // every twelve hours by default. The newest orders are then expected to be
  // missing, so it is said as information, with how often they arrive.
  for (const [pending, minutes, expected, every] of [
    [3, 720, '3 orders are not', 'every 12 hours.'],
    [1, 60, '1 order is not', 'every hour.'],
    [2, 15, '2 orders are not', 'every 15 minutes.'],
  ]) {
    await page.route('**/v1/reports?*', async (route) => {
      const response = await route.fetch();
      const payload = await response.json();
      payload.data.availability = { ready: true, importing: false, pending, scheduledMinutes: minutes };
      await route.fulfill({ response, body: JSON.stringify(payload) });
    });
    await page.reload({ waitUntil: 'networkidle' });
    await settle();
    const info = await page.textContent('.kzsm-alert--info').catch(() => '');
    info.includes(expected) && info.includes(every) && (await page.$('.kzsm-alert--warning')) === null
      ? pass(`a scheduled store is told "${ expected }" in these figures and that they arrive ${ every.slice(0, -1) }`)
      : fail('scheduled-import notice was ' + JSON.stringify(info));
    await page.unroute('**/v1/reports?*');
  }

  await page.route('**/v1/reports?*', async (route) => {
    const response = await route.fetch();
    const payload = await response.json();
    payload.data = {
      range: payload.data.range,
      comparison: payload.data.comparison,
      interval: payload.data.interval,
      totals: null, previous: null, change: {}, breakdown: null, points: [],
      topProducts: null, topProductsBy: 'net_revenue',
      availability: { ready: false, importing: false, pending: 0 },
    };
    await route.fulfill({ response, body: JSON.stringify(payload) });
  });
  await page.reload({ waitUntil: 'networkidle' });
  await settle();
  const missing = await page.textContent('.kzsm-empty__title').catch(() => '');
  const zeros = (await page.$$('.kzsm-stat__value')).length;
  /not available/i.test(missing) && zeros === 0
    ? pass('a store with no sales figures is told so, rather than shown zeroes')
    : fail(`missing-data state read ${JSON.stringify(missing)} with ${zeros} figures on screen`);
  await page.unroute('**/v1/reports?*');

  // ---- Responsive ----
  await page.reload({ waitUntil: 'networkidle' });
  await settle();

  for (const width of [1280, 1024, 768, 560, 430, 390, 375, 320]) {
    await page.setViewportSize({ width, height: 900 });
    await page.waitForTimeout(150);

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    overflow <= 1 ? pass(`no horizontal overflow at ${width}px`) : fail(`horizontal overflow of ${overflow}px at ${width}px`);

    // A chart whose labels sit on top of each other, or hang off its ends, is a
    // chart with no axis. Both are measured, because the fix for one is not the
    // fix for the other and clipping the overhang hides it rather than solving
    // it.
    const axis = await page.evaluate(() => {
      const box = document.querySelector('.kzsm-chart__axis').getBoundingClientRect();
      const ticks = [...document.querySelectorAll('.kzsm-chart__tick')]
        .filter((t) => getComputedStyle(t).display !== 'none')
        .map((t) => t.getBoundingClientRect());

      return {
        overlap: ticks.some((tick, i) => i > 0 && tick.left < ticks[i - 1].right + 4),
        outside: ticks.filter((tick) => tick.left < box.left - 0.5 || tick.right > box.right + 0.5).length,
        count: ticks.length,
      };
    });

    axis.overlap ? fail(`chart labels overlap at ${width}px`) : pass(`chart labels stay apart at ${width}px`);
    axis.count > 1 && axis.outside === 0
      ? pass(`every chart label sits inside the chart at ${width}px`)
      : fail(`${axis.outside} of ${axis.count} chart labels hang outside the chart at ${width}px`);
  }

  await page.setViewportSize({ width: 1280, height: 1200 });
  await page.waitForTimeout(200);
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/reports.png', fullPage: true });

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 5)));
  failed.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failed.slice(0, 5)));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
