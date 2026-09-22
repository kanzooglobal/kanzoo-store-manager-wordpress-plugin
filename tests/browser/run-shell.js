const { chromium } = require('playwright');

const BASE = 'http://localhost:8765';
const results = [];
const fail = (m) => { results.push(['FAIL', m]); };
const pass = (m) => { results.push(['ok  ', m]); };

(async () => {
  const browser = await chromium.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();

  const consoleErrors = [];
  const failedRequests = [];
  const dialogs = [];
  page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
  page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));
  page.on('requestfailed', (r) => failedRequests.push(r.url() + ' ' + (r.failure() || {}).errorText));
  page.on('dialog', async (d) => { dialogs.push(d.message()); await d.dismiss(); });

  // --- Dashboard ---
  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-stat__value', { timeout: 5000 }).catch(() => {});

  // Scoped to the operational grid: the sales panel above it carries figures of
  // its own, and an unscoped count would read them as stats and drift.
  const statValues = await page.$$eval('.kzsm-page > .kzsm-grid .kzsm-stat__value', (n) => n.map((x) => x.textContent.trim()));
  statValues.join(',') === '128,7,4,2' ? pass('dashboard stats render from the API') : fail('stats were ' + JSON.stringify(statValues));

  const revenue = await page.$$eval('.kzsm-revenue__figures .kzsm-stat', (nodes) => nodes.map((node) => ({
    label: node.querySelector('.kzsm-stat__label').textContent.trim(),
    value: node.querySelector('.kzsm-stat__value').textContent.trim(),
    change: (node.querySelector('.kzsm-stat__change') || {}).textContent || '',
  })));
  revenue.length === 3 && revenue[0].value.startsWith('£') && revenue.every((r) => r.change.trim() !== '')
    ? pass('the dashboard shows how the store has been trading, against the period before')
    : fail('revenue panel was ' + JSON.stringify(revenue));

  (await page.$$('.kzsm-revenue .kzsm-chart__bar')).length === 30
    ? pass('the dashboard charts the last thirty days')
    : fail('dashboard chart had ' + (await page.$$('.kzsm-revenue .kzsm-chart__bar')).length + ' bars');

  const heading = await page.textContent('.kzsm-page__title').catch(() => '');
  heading.includes('Sarah') ? pass('greeting uses the signed-in first name') : fail('greeting was ' + JSON.stringify(heading));

  const money = await page.$$eval('.kzsm-table__numeric', (n) => n.map((x) => x.textContent.trim()));
  money.includes('£245.50') ? pass('totals use the store currency settings') : fail('money cells were ' + JSON.stringify(money));

  const xssCell = await page.$$eval('.kzsm-table td', (n) => n.map((x) => x.textContent));
  const hostile = xssCell.find((t) => t.includes('onerror'));
  const injected = await page.$$('.kzsm-table img[src="x"]');
  hostile && injected.length === 0 ? pass('hostile customer name rendered as text, not markup') : fail('XSS check: text=' + !!hostile + ' injectedImgs=' + injected.length);

  const sectionTitles = await page.$$eval('.kzsm-section__title', (n) => n.map((x) => x.textContent.trim()));
  sectionTitles.includes('Quick actions') ? pass('quick actions appear now that Products is available') : fail('quick actions missing: ' + JSON.stringify(sectionTitles));

  const quickLabels = await page.$$eval('.kzsm-section .kzsm-row .kzsm-button', (n) => n.map((x) => x.textContent.trim()));
  quickLabels.includes('Add product') ? pass('quick actions offer Add product') : fail('quick actions were ' + JSON.stringify(quickLabels));

  // Derived from the sections the portal actually registered, not from a list
  // written here: a hardcoded one goes stale the moment a module is added, and
  // then reports a working link as a dead one.
  const sections = await page.$$eval('.kzsm-nav__link', (n) => n.map((x) => x.dataset.path));
  const deadLinks = await page.$$eval('.kzsm-page a[data-path]', (n) => n.map((x) => x.dataset.path));
  const known = deadLinks.every((path) =>
    path === '/' || path === '/account' || sections.some((section) => path === section || path.startsWith(section + '/')));
  known
    ? pass(`dashboard links only point at sections that exist (${sections.join(', ')})`)
    : fail('dashboard links to ' + JSON.stringify(deadLinks) + ' but sections are ' + JSON.stringify(sections));
  sectionTitles.includes('Recent orders') && sectionTitles.includes('Inventory alerts') ? pass('orders and inventory sections present') : fail('sections were ' + JSON.stringify(sectionTitles));
  sectionTitles.includes('Sales in the last 30 days') ? pass('the sales panel is on the dashboard') : fail('sales panel missing: ' + JSON.stringify(sectionTitles));

  const outBadge = await page.$$eval('.kzsm-badge--danger', (n) => n.map((x) => x.textContent.trim()));
  outBadge.includes('Out of stock') ? pass('out-of-stock alert badged as danger') : fail('danger badges were ' + JSON.stringify(outBadge));

  const docTitle = await page.title();
  docTitle.startsWith('Dashboard') ? pass('document title follows the route') : fail('title was ' + docTitle);

  // --- Client-side navigation ---
  await page.click('a[data-path="/account"]');
  await page.waitForSelector('#kzsm-display-name', { timeout: 5000 }).catch(() => {});
  const url = page.url();
  url.endsWith('/manage/account/') ? pass('navigation pushes the real URL') : fail('url after nav was ' + url);

  const accountHeadings = await page.$$eval('h1, h2', (n) => n.map((x) => x.textContent.trim()));
  accountHeadings.filter((t) => t === 'Your account').length === 1 ? pass('account title appears once, in the top bar') : fail('account headings were ' + JSON.stringify(accountHeadings));

  const formWidth = await page.evaluate(() => document.querySelector('#kzsm-email').getBoundingClientRect().width);
  formWidth <= 780 ? pass(`form fields kept to a readable width (${ Math.round( formWidth ) }px)`) : fail('form field width is ' + Math.round(formWidth) + 'px');

  const emailValue = await page.inputValue('#kzsm-email').catch(() => '');
  emailValue === 'sarah@example.com' ? pass('account form loads current values') : fail('email input was ' + JSON.stringify(emailValue));

  const pwHidden = await page.isHidden('#kzsm-current-password-email');
  pwHidden ? pass('email confirmation field hidden until the email changes') : fail('confirmation field visible too early');
  await page.fill('#kzsm-email', 'new@example.com');
  const pwShown = await page.isVisible('#kzsm-current-password-email');
  pwShown ? pass('email confirmation field appears when the email changes') : fail('confirmation field did not appear');

  const activeNav = await page.$$eval('.kzsm-nav__link.is-active', (n) => n.map((x) => x.dataset.path));
  activeNav.length === 1 && activeNav[0] === '/account' ? pass('active navigation item follows the route') : fail('active items were ' + JSON.stringify(activeNav));

  // --- Browser back ---
  await page.goBack();
  await page.waitForSelector('.kzsm-stat__value', { timeout: 5000 }).catch(() => {});
  (await page.$$('.kzsm-page > .kzsm-grid .kzsm-stat__value')).length === 4 ? pass('browser back returns to the dashboard') : fail('back did not restore the dashboard');

  // --- Direct deep link / refresh ---
  await page.goto(BASE + '/manage/account/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-display-name', { timeout: 5000 }).catch(() => {});
  (await page.$('#kzsm-display-name')) ? pass('direct deep link to /manage/account/ works') : fail('deep link did not render the account screen');

  // --- Unknown route ---
  await page.goto(BASE + '/manage/nowhere/', { waitUntil: 'networkidle' });
  const notFound = await page.textContent('.kzsm-empty__title').catch(() => '');
  notFound.includes('could not find') ? pass('unknown route shows the not-found screen') : fail('not-found text was ' + JSON.stringify(notFound));
  (await page.$$('h1, h2, h3')).length && (await page.$$eval('h1, h2', (n) => n.map((x) => x.textContent.trim()))).filter((t) => t === 'Page not found').length === 1
    ? pass('page title is not repeated in the body') : fail('the page title appears more than once');

  // --- Account menu keyboard behaviour ---
  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  await page.click('[data-kzsm-account-trigger]');
  (await page.isVisible('[data-kzsm-account-menu]')) ? pass('account menu opens') : fail('account menu did not open');
  await page.keyboard.press('Escape');
  (await page.isHidden('[data-kzsm-account-menu]')) ? pass('Escape closes the account menu') : fail('Escape did not close the menu');
  const focused = await page.evaluate(() => document.activeElement && document.activeElement.dataset.kzsmAccountTrigger !== undefined);
  focused ? pass('focus returns to the menu button') : fail('focus was not returned to the trigger');

  // --- Responsive ---
  for (const width of [1440, 1280, 1024, 768, 430, 390, 375]) {
    await page.setViewportSize({ width, height: 900 });
    await page.waitForTimeout(120);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    overflow <= 1 ? pass(`no horizontal overflow at ${width}px`) : fail(`horizontal overflow of ${overflow}px at ${width}px`);
  }

  // --- Mobile drawer ---
  await page.setViewportSize({ width: 390, height: 844 });
  await page.waitForTimeout(150);
  (await page.isVisible('[data-kzsm-open-nav]')) ? pass('menu button appears on mobile') : fail('menu button missing on mobile');
  await page.click('[data-kzsm-open-nav]');
  await page.waitForTimeout(300);
  (await page.evaluate(() => document.getElementById('kzsm-app').classList.contains('is-nav-open'))) ? pass('mobile drawer opens') : fail('drawer did not open');
  (await page.evaluate(() => document.body.style.overflow === 'hidden')) ? pass('background scroll locked while the drawer is open') : fail('background scroll not locked');
  await page.keyboard.press('Escape');
  await page.waitForTimeout(300);
  (await page.evaluate(() => !document.getElementById('kzsm-app').classList.contains('is-nav-open'))) ? pass('Escape closes the drawer') : fail('Escape did not close the drawer');

  // --- Accessibility basics ---
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  await page.keyboard.press('Tab');
  const skip = await page.evaluate(() => document.activeElement && document.activeElement.className);
  String(skip).includes('kzsm-skip-link') ? pass('first tab stop is the skip link') : fail('first tab stop was ' + skip);

  const headings = await page.$$eval('h1, h2, h3', (n) => n.map((x) => x.tagName + ':' + x.textContent.trim().slice(0, 28)));
  headings[0] && headings[0].startsWith('H1') ? pass('page starts with a single h1') : fail('headings were ' + JSON.stringify(headings.slice(0, 4)));
  (await page.$$('h1')).length === 1 ? pass('exactly one h1 on the page') : fail('h1 count is ' + (await page.$$('h1')).length);

  const mobileChrome = await page.evaluate(() => {
    const menu = document.querySelector('[data-kzsm-open-nav]');
    const close = document.querySelector('[data-kzsm-close-nav]');
    return { menu: getComputedStyle(menu).display, close: getComputedStyle(close).display };
  });
  mobileChrome.menu === 'none' && mobileChrome.close === 'none' ? pass('mobile-only chrome hidden on desktop') : fail('desktop shows mobile chrome: ' + JSON.stringify(mobileChrome));

  const brandVisible = await page.isVisible('.kzsm-brand__store');
  brandVisible ? pass('store identity visible in the sidebar') : fail('store identity not rendered');

  await page.mouse.move(700, 500);
  await page.waitForTimeout(120);
  const chromeColours = await page.evaluate(() => {
    const colour = (sel) => { const n = document.querySelector(sel); return n ? getComputedStyle(n).color : 'missing'; };
    return {
      brand: colour('.kzsm-brand'),
      footerLink: colour('.kzsm-sidebar__footer .kzsm-nav__link'),
      accent: getComputedStyle(document.documentElement).getPropertyValue('--kzsm-accent').trim(),
    };
  });
  chromeColours.brand === 'rgb(18, 22, 31)' && chromeColours.footerLink === 'rgb(92, 101, 117)'
    ? pass('chrome links keep their own colours, not the accent')
    : fail('chrome colours were ' + JSON.stringify(chromeColours));

  const unlabelled = await page.$$eval('button', (n) => n.filter((b) => !b.textContent.trim() && !b.getAttribute('aria-label')).length);
  unlabelled === 0 ? pass('every button has an accessible name') : fail(unlabelled + ' buttons have no accessible name');

  const current = await page.$$eval('[aria-current="page"]', (n) => n.length);
  current === 1 ? pass('current navigation item marked with aria-current') : fail('aria-current count is ' + current);

  // --- Dark mode renders ---
  const dark = await browser.newContext({ colorScheme: 'dark', viewport: { width: 1280, height: 800 } });
  const darkPage = await dark.newPage();
  await darkPage.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  const bg = await darkPage.evaluate(() => getComputedStyle(document.body).backgroundColor);
  bg !== 'rgb(246, 247, 249)' ? pass('dark mode applies a different canvas (' + bg + ')') : fail('dark mode did not change the canvas');
  await darkPage.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/portal-dark.png', fullPage: true });
  await dark.close();

  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  await page.waitForTimeout(400);
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/portal-dashboard.png', fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.waitForTimeout(150);
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/portal-mobile.png', fullPage: true });
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto(BASE + '/manage/account/', { waitUntil: 'networkidle' });
  await page.waitForTimeout(300);
  await page.screenshot({ path: (process.env.KZSM_SHOT_DIR || __dirname) + '/portal-account.png', fullPage: true });

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 5)));
  failedRequests.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failedRequests.slice(0, 5)));
  dialogs.length === 0 ? pass('no script dialogs triggered (no XSS execution)') : fail('dialogs fired: ' + JSON.stringify(dialogs));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
