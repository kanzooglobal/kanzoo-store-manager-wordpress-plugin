// What every screen does when the answer is nothing, or an error. Throwaway
// harness, not plugin code.
//
// These are the states nobody demonstrates and everybody eventually meets: a
// store on its first day, a server having a bad minute, a session that expired
// while somebody was at lunch. A screen that goes blank in any of them is worse
// than one that says so.
const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const API = '**/wp-json/kanzoo-store-manager/v1/**';
const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

const SCREENS = [
  ['dashboard', '/manage/', '.kzsm-stat__value'],
  ['products', '/manage/products/', '.kzsm-table'],
  ['product editor', '/manage/products/1/', '#kzsm-name'],
  ['option sets', '/manage/products/2/options/', '.kzsm-page'],
  ['variations', '/manage/products/2/variations/', '.kzsm-page'],
  ['inventory', '/manage/inventory/', '.kzsm-stock'],
  ['orders', '/manage/orders/', '.kzsm-table'],
  ['order', '/manage/orders/5000/', '.kzsm-page'],
  ['coupons', '/manage/coupons/', '.kzsm-table'],
  ['coupon editor', '/manage/coupons/7001/', '#kzsm-code'],
  ['reports', '/manage/reports/', '.kzsm-chart__bar'],
  ['account', '/manage/account/', '#kzsm-display-name'],
];

// The screens that list things, and the endpoint that fills each list.
const LISTS = [
  ['products', '/manage/products/', 'products', 'not added any products'],
  ['inventory', '/manage/inventory/', 'inventory', 'Nothing to count'],
  ['orders', '/manage/orders/', 'orders', 'No orders'],
  ['coupons', '/manage/coupons/', 'coupons', 'No coupons yet'],
];

const FAILURES = [
  ['a server error', 500, 'kzsm_unexpected_error', 'Something went wrong on our side. Please try again.', 'Try again'],
  ['an expired session', 401, 'kzsm_not_authenticated', 'Please sign in to continue.', 'Sign in again'],
  ['a refusal', 403, 'kzsm_forbidden', 'You do not have permission to do that.', 'Try again'],
  // No answer at all: the connection dropped. Status 0 aborts the request.
  ['a lost connection', 0, 'kzsm_network', 'We could not reach your store. Please check your connection and try again.', 'Try again'],
];

/**
 * What the main region is showing.
 */
const STATE = () => {
  const main = document.querySelector('[data-kzsm-main]');
  const text = (main ? main.innerText : '').replace(/\s+/g, ' ').trim();
  return {
    text,
    stuck: !!main.querySelector('.kzsm-skeleton'),
    actions: [...main.querySelectorAll('.kzsm-button')].map((b) => b.textContent.trim()),
    emptyTitle: (main.querySelector('.kzsm-empty__title') || {}).textContent || '',
  };
};

(async () => {
  const browser = await chromium.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });

  // ---- Nothing has gone wrong; there is simply nothing there ----
  for (const [name, url, route, expected] of LISTS) {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 950 } });
    const page = await ctx.newPage();

    await page.route(`**/v1/${route}?*`, (r) =>
      r.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ data: [], meta: { pagination: { page: 1, perPage: 20, total: 0, totalPages: 0 } } }),
      }));

    await page.goto(BASE + url, { waitUntil: 'networkidle' });
    await page.waitForTimeout(800);

    const state = await page.evaluate(STATE);
    const rows = await page.$$('.kzsm-table tbody tr, .kzsm-stock');

    state.emptyTitle.includes(expected) && rows.length === 0
      ? pass(`${name} with nothing in it says "${state.emptyTitle}"`)
      : fail(`${name} empty state was ${JSON.stringify(state.emptyTitle)} with ${rows.length} rows`);

    await ctx.close();
  }

  // ---- Something has gone wrong ----
  for (const [label, status, code, message, action] of FAILURES) {
    let blank = [];
    let wrongAction = [];
    let threw = [];
    let unexplained = [];

    for (const [name, url] of SCREENS) {
      const ctx = await browser.newContext({ viewport: { width: 1280, height: 950 } });
      const page = await ctx.newPage();
      const errors = [];

      page.on('pageerror', (e) => errors.push(`${name}: ${e.message}`));
      page.on('console', (m) => {
        if (m.type() === 'error' && !/status of \d{3}|net::ERR_/.test(m.text())) errors.push(`${name}: ${m.text()}`);
      });

      await page.route(API, (r) => status === 0
        ? r.abort('internetdisconnected')
        : r.fulfill({ status, contentType: 'application/json', body: JSON.stringify({ code, message, data: { status } }) }));

      await page.goto(BASE + url, { waitUntil: 'networkidle' });
      await page.waitForTimeout(800);

      const state = await page.evaluate(STATE);

      if (state.text.length < 10 || state.stuck) blank.push(name);
      if (!state.actions.includes(action)) wrongAction.push(`${name} offered ${JSON.stringify(state.actions)}`);
      if (errors.length) threw.push(errors[0]);
      // With no answer from the server, what to say comes from the portal itself.
      if (status === 0 && !state.text.includes(message)) unexplained.push(name);

      await ctx.close();
    }

    blank.length === 0
      ? pass(`every screen says something when the store answers with ${label}`)
      : fail(`blank or still loading after ${label}: ${blank.join(', ')}`);

    // The action has to be one that can work. Try again after an expired
    // session is a button that will fail for as long as the person presses it.
    wrongAction.length === 0
      ? pass(`every screen offers "${action}" after ${label}`)
      : fail(`wrong way out of ${label}: ${wrongAction.join('; ')}`);

    threw.length === 0
      ? pass(`nothing throws on ${label}`)
      : fail(`threw on ${label}: ${threw.join('; ')}`);

    if (status === 0) {
      unexplained.length === 0
        ? pass(`every screen says the store could not be reached after ${label}`)
        : fail(`no explanation after ${label}: ${unexplained.join(', ')}`);
    }
  }

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
