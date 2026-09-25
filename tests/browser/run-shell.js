const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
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
  await page.waitForSelector('.kzsm-dashboard__tiles .kzsm-stat__value', { timeout: 5000 }).catch(() => {});

  // Scoped to the stat tiles: the sales card above them carries figures of
  // its own, and an unscoped count would read them as stats and drift. The
  // tiles lead with what needs doing, so the catalogue size comes last.
  const statValues = await page.$$eval('.kzsm-dashboard__tiles .kzsm-stat__value', (n) => n.map((x) => x.textContent.trim()));
  statValues.join(',') === '7,4,2,128' ? pass('dashboard stats render from the API') : fail('stats were ' + JSON.stringify(statValues));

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

  // The Quick actions panel was removed on purpose: what it offered lives in
  // the page header now, where every screen keeps its actions.
  const cardTitles = await page.$$eval('.kzsm-page .kzsm-card__title', (n) => n.map((x) => x.textContent.trim()));
  const headerActions = await page.$$eval('.kzsm-page .kzsm-button', (n) => n.map((x) => ({
    label: x.textContent.trim(),
    path: x.dataset.path || null,
    inHeader: Boolean(x.closest('header.kzsm-page-header .kzsm-page-header__actions')),
  })).filter((x) => x.inHeader));
  const addProduct = headerActions.find((a) => a.label === 'Add product');
  addProduct && addProduct.path === '/products/new'
    ? pass('the page header offers Add product now that Products is available')
    : fail('header actions were ' + JSON.stringify(headerActions));
  headerActions.map((a) => a.label).join(', ') === 'Refresh, Create coupon, Add product'
    ? pass('the page header carries Refresh, Create coupon and Add product')
    : fail('header actions were ' + JSON.stringify(headerActions));

  // Derived from the sections the portal actually registered, not from a list
  // written here: a hardcoded one goes stale the moment a module is added, and
  // then reports a working link as a dead one. The storefront link in the
  // sidebar footer leaves the portal, so it is not a section.
  const sections = await page.$$eval('.kzsm-nav__link[data-path]', (n) => n.map((x) => x.dataset.path));
  const deadLinks = await page.$$eval('.kzsm-page a[data-path]', (n) => n.map((x) => x.dataset.path));
  const known = deadLinks.every((path) =>
    path === '/' || path === '/account' || sections.some((section) => path === section || path.startsWith(section + '/')));
  known
    ? pass(`dashboard links only point at sections that exist (${sections.join(', ')})`)
    : fail('dashboard links to ' + JSON.stringify(deadLinks) + ' but sections are ' + JSON.stringify(sections));
  const listTitles = await page.$$eval('.kzsm-dashboard__lists .kzsm-card__title', (n) => n.map((x) => x.textContent.trim()));
  listTitles.includes('Recent orders') && listTitles.includes('Inventory alerts') ? pass('orders and inventory sections present') : fail('dashboard lists were ' + JSON.stringify(listTitles));
  cardTitles.includes('Sales in the last 30 days') ? pass('the sales panel is on the dashboard') : fail('sales panel missing: ' + JSON.stringify(cardTitles));

  const outBadge = await page.$$eval('.kzsm-badge--danger', (n) => n.map((x) => x.textContent.trim()));
  outBadge.includes('Out of stock') ? pass('out-of-stock alert badged as danger') : fail('danger badges were ' + JSON.stringify(outBadge));

  const docTitle = await page.title();
  docTitle.startsWith('Dashboard') ? pass('document title follows the route') : fail('title was ' + docTitle);

  // --- Header actions go where they say ---
  const refetched = page.waitForResponse((r) => /\/v1\/dashboard\?/.test(r.url()), { timeout: 5000 }).then(() => true, () => false);
  await page.click('.kzsm-page-header__actions button:has-text("Refresh")');
  const refreshed = await refetched;
  await page.waitForSelector('.kzsm-dashboard__tiles .kzsm-stat__value', { timeout: 5000 }).catch(() => {});
  refreshed && new URL(page.url()).pathname === '/manage/' && (await page.$$('.kzsm-dashboard__tiles .kzsm-stat__value')).length === 4
    ? pass('Refresh fetches the dashboard again without leaving it')
    : fail('Refresh: refetched=' + refreshed + ' url=' + page.url());

  for (const [label, target, title] of [['Add product', '/manage/products/new/', 'Add product'], ['Create coupon', '/manage/coupons/new/', 'Add coupon']]) {
    await page.click(`.kzsm-page-header__actions a:has-text("${label}")`);
    await page.waitForURL((u) => u.pathname === target, { timeout: 5000 }).catch(() => {});
    await page.waitForFunction((t) => (document.querySelector('h1') || {}).textContent === t, title, { timeout: 5000 }).catch(() => {});
    // Let the editor finish loading before leaving, or leaving aborts it.
    await page.waitForSelector('.kzsm-page [aria-busy="true"]', { timeout: 600 }).catch(() => {});
    await page.waitForFunction(() => !document.querySelector('.kzsm-page [aria-busy="true"]'), null, { timeout: 8000 }).catch(() => {});
    const arrived = { url: new URL(page.url()).pathname, h1: await page.textContent('h1').catch(() => '') };
    arrived.url === target && arrived.h1 === title
      ? pass(`${label} in the header opens ${target}`)
      : fail(`${label} in the header led to ` + JSON.stringify(arrived));
    await page.goBack();
    await page.waitForSelector('.kzsm-dashboard__tiles .kzsm-stat__value', { timeout: 5000 }).catch(() => {});
  }

  // --- Client-side navigation ---
  await page.click('a[data-path="/account"]');
  await page.waitForSelector('#kzsm-display-name', { timeout: 5000 }).catch(() => {});
  const url = page.url();
  url.endsWith('/manage/account/') ? pass('navigation pushes the real URL') : fail('url after nav was ' + url);

  // The top bar only carries the title as breadcrumb text; the heading is the
  // page header's h1.
  const accountHeadings = await page.$$eval('h1, h2, h3, h4, h5, h6', (n) => n.map((x) => x.textContent.trim()));
  const accountH1 = await page.$$eval('header.kzsm-page-header h1.kzsm-page__title', (n) => n.map((x) => x.textContent.trim()));
  accountHeadings.filter((t) => t === 'Your account').length === 1 && accountH1.join() === 'Your account'
    ? pass('account title appears once, as the page heading')
    : fail('account headings were ' + JSON.stringify(accountHeadings));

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
  await page.waitForSelector('.kzsm-dashboard__tiles .kzsm-stat__value', { timeout: 5000 }).catch(() => {});
  (await page.$$('.kzsm-dashboard__tiles .kzsm-stat__value')).length === 4 ? pass('browser back returns to the dashboard') : fail('back did not restore the dashboard');

  // --- Direct deep link / refresh ---
  await page.goto(BASE + '/manage/account/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-display-name', { timeout: 5000 }).catch(() => {});
  (await page.$('#kzsm-display-name')) ? pass('direct deep link to /manage/account/ works') : fail('deep link did not render the account screen');

  // --- Unknown route ---
  await page.goto(BASE + '/manage/nowhere/', { waitUntil: 'networkidle' });
  const notFound = await page.textContent('.kzsm-empty__title').catch(() => '');
  notFound.includes('could not find') ? pass('unknown route shows the not-found screen') : fail('not-found text was ' + JSON.stringify(notFound));
  // One h1 per page: here it is the not-found message itself, and the page
  // name stays in the top bar as plain breadcrumb text, not a second heading.
  const notFoundHeadings = await page.$$eval('h1, h2, h3, h4, h5, h6', (n) => n.map((x) => x.tagName + '.' + x.className + ':' + x.textContent.trim()));
  const notFoundCrumb = await page.$eval('[data-kzsm-page-title]', (x) => ({ tag: x.tagName, text: x.textContent.trim(), current: x.getAttribute('aria-current') })).catch(() => null);
  notFoundHeadings.filter((h) => h.startsWith('H1')).join() === 'H1.kzsm-empty__title:We could not find that page'
    && !notFoundHeadings.some((h) => h.endsWith(':Page not found'))
    && notFoundCrumb && notFoundCrumb.tag === 'SPAN' && notFoundCrumb.text === 'Page not found' && notFoundCrumb.current === null
    ? pass('page title is not repeated in the body')
    : fail('the page title appears more than once: headings ' + JSON.stringify(notFoundHeadings) + ', crumb ' + JSON.stringify(notFoundCrumb));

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

  // The drawer is for going somewhere, so tap a link in it the way a thumb
  // would: whatever is on top at that point is what receives the tap.
  await page.click('[data-kzsm-open-nav]');
  await page.waitForTimeout(300);
  const ordersLink = page.locator('#kzsm-sidebar .kzsm-nav__link[data-path="/orders"]');
  const onTop = await ordersLink.evaluate((link) => {
    const box = link.getBoundingClientRect();
    const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
    return Boolean(hit && link.contains(hit));
  });
  onTop ? pass('a link in the open drawer is on top, not under the dimmed page') : fail('something covers the links in the open drawer');
  await ordersLink.click({ timeout: 3000 }).catch(() => {});
  await page.waitForURL(/\/manage\/orders\/?$/, { timeout: 5000 }).catch(() => {});
  /\/manage\/orders\/?$/.test(page.url()) ? pass('tapping a link in the drawer goes there') : fail('tapping Orders in the drawer stayed on ' + page.url());
  (await page.evaluate(() => !document.getElementById('kzsm-app').classList.contains('is-nav-open'))) ? pass('the drawer closes once somewhere is chosen') : fail('the drawer stayed open after navigating');
  // Let the orders list finish loading before leaving, or leaving aborts it.
  await page.waitForSelector('.kzsm-page [aria-busy="true"]', { timeout: 600 }).catch(() => {});
  await page.waitForFunction(() => !document.querySelector('.kzsm-page [aria-busy="true"]'), null, { timeout: 8000 }).catch(() => {});
  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });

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
      // Account and the storefront link both sit in the footer; either can pick up the accent.
      footerLinks: Array.from(document.querySelectorAll('.kzsm-sidebar__footer .kzsm-nav__link'), (n) => getComputedStyle(n).color),
      accent: getComputedStyle(document.documentElement).getPropertyValue('--kzsm-accent').trim(),
    };
  });
  chromeColours.brand === 'rgb(18, 22, 31)' && chromeColours.footerLinks.length === 2 && chromeColours.footerLinks.every((c) => c === 'rgb(92, 101, 117)')
    ? pass('chrome links keep their own colours, not the accent')
    : fail('chrome colours were ' + JSON.stringify(chromeColours));

  const unlabelled = await page.$$eval('button', (n) => n.filter((b) => !b.textContent.trim() && !b.getAttribute('aria-label')).length);
  unlabelled === 0 ? pass('every button has an accessible name') : fail(unlabelled + ' buttons have no accessible name');

  const current = await page.$$eval('[aria-current="page"]', (n) => n.length);
  current === 1 ? pass('current navigation item marked with aria-current') : fail('aria-current count is ' + current);

  // --- Where the client goes for help ---
  await page.click('[data-kzsm-account-trigger]');
  const help = await page.$$eval('[data-kzsm-account-menu] .kzsm-menu__item', (n) => n.map((x) => ({ text: x.textContent.trim(), href: x.getAttribute('href') })));
  const helpItem = help.find((item) => item.text === 'Ask Willow & Stone');
  helpItem && helpItem.href === 'https://example.test/support'
    ? pass('the account menu offers the store\'s own help link')
    : fail('account menu was ' + JSON.stringify(help));
  await page.keyboard.press('Escape');

  // The browser tab icon is not the logo: a wide logo shrunk into a tab is a
  // smudge, so the portal uses a square icon or none at all.
  const icons = await page.$$eval('link[rel="icon"]', (n) => n.map((x) => x.getAttribute('href')));
  icons.length === 0 ? pass('no tab icon is claimed when the store has not set one') : fail('tab icons were ' + JSON.stringify(icons));

  // --- Branding cannot make the portal unreadable ---
  // The accent colour is the one setting that can quietly break legibility
  // everywhere at once, and the shipped default failed this in dark mode.
  for (const [name, accent] of [['the default', '#4338ca'], ['pale yellow', '#ffd400'], ['near black', '#050608']]) {
    for (const scheme of ['light', 'dark']) {
      const themed = await browser.newContext({ colorScheme: scheme, viewport: { width: 1280, height: 900 } });
      const themedPage = await themed.newPage();

      await themedPage.goto(BASE + '/manage/?accent=' + encodeURIComponent(accent), { waitUntil: 'networkidle' });
      await themedPage.waitForTimeout(300);

      const measured = await themedPage.evaluate(() => {
        const parse = (c) => { const n = c.match(/[\d.]+/g).map(Number); return { r: n[0], g: n[1], b: n[2], a: n.length > 3 ? n[3] : 1 }; };
        const over = (top, bottom) => ({
          r: top.r * top.a + bottom.r * (1 - top.a),
          g: top.g * top.a + bottom.g * (1 - top.a),
          b: top.b * top.a + bottom.b * (1 - top.a),
          a: 1,
        });

        // Composite every translucent layer onto the first opaque one: the
        // current-section pill is a tint of the brand colour over the sidebar,
        // and reading its background alone would flatter it.
        const behind = (node) => {
          const layers = [];
          let el = node;
          while (el) {
            const c = parse(getComputedStyle(el).backgroundColor);
            if (c.a > 0) { layers.push(c); if (c.a === 1) break; }
            el = el.parentElement;
          }
          let base = layers.pop() || { r: 255, g: 255, b: 255, a: 1 };
          while (layers.length) base = over(layers.pop(), base);
          return [base.r, base.g, base.b];
        };

        const lum = ([r, g, b]) => {
          const c = [r, g, b].map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
          return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
        };
        const ratio = (a, b) => { const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };

        const out = {};
        const text = (key, node) => { if (node) { const fg = parse(getComputedStyle(node).color); out[key] = { need: 4.5, got: ratio([fg.r, fg.g, fg.b], behind(node)) }; } };

        text('link', document.querySelector('.kzsm-table a[data-path]') || document.querySelector('.kzsm-page a'));
        text('current section', document.querySelector('.kzsm-nav__link.is-active'));

        const button = document.querySelector('.kzsm-button--primary');
        if (button) {
          const cs = getComputedStyle(button);
          const label = parse(cs.color);
          const fill = parse(cs.backgroundColor);
          const edge = parse(cs.borderTopColor);
          out['button label'] = { need: 4.5, got: ratio([label.r, label.g, label.b], [fill.r, fill.g, fill.b]) };
          out['button edge'] = { need: 3, got: ratio([edge.r, edge.g, edge.b], behind(button.parentElement)) };
        }

        const bar = document.querySelector('.kzsm-chart__fill');
        if (bar) {
          const f = parse(getComputedStyle(bar).backgroundColor);
          out['chart bar'] = { need: 3, got: ratio([f.r, f.g, f.b], behind(bar.parentElement.parentElement.parentElement)) };
        }

        return out;
      });

      const short = Object.entries(measured).filter(([, v]) => v.got < v.need);
      const counted = Object.keys(measured).length;

      counted >= 5 && short.length === 0
        ? pass(`${name} stays readable in ${scheme} mode (${counted} things measured)`)
        : fail(`${name} in ${scheme}: ` + (counted < 5 ? `only ${counted} things measured` : short.map(([k, v]) => `${k} ${v.got.toFixed(2)}:1 needs ${v.need}`).join(', ')));

      await themed.close();
    }
  }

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

  // ---- Every module is served with the plugin's version on it ----
  // Only the entry point used to be. Everything it imports is a bare relative
  // specifier, so a host with long cache headers kept serving the previous
  // portal after an update while the new PHP ran underneath it — the
  // navigation changed and the screens did not, which is the worst shape a
  // caching bug can take, because the plugin looks updated.
  const moduleRequests = [];
  page.on('request', (r) => {
    if (/\/assets\/js\/.*\.js/.test(r.url())) moduleRequests.push(r.url().split('/assets/js/')[1]);
  });

  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await page.waitForTimeout(600);
  await page.waitForTimeout(500);

  const unversioned = moduleRequests.filter((u) => !/\?ver=/.test(u));

  moduleRequests.length > 5 && unversioned.length === 0
    ? pass(`all ${moduleRequests.length} modules are served with a version`)
    : fail('served without a version: ' + JSON.stringify(unversioned.slice(0, 5)));

  // The version served has to be the plugin's own, not one written twice.
  const headerVersion = (await (await page.request.get(BASE + '/plugin/kanzoo-store-manager.php')).text())
    .match(/^ \* Version:\s+([0-9A-Za-z.-]+)/m);
  const servedVersion = (moduleRequests[0] || '').match(/\?ver=([0-9A-Za-z.-]+)/);

  headerVersion && servedVersion && headerVersion[1] === servedVersion[1]
    ? pass(`the version served (${servedVersion[1]}) is the one in the plugin header`)
    : fail(`header says ${headerVersion && headerVersion[1]}, served ${servedVersion && servedVersion[1]}`);

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 5)));
  failedRequests.length === 0 ? pass('no failed network requests') : fail('failed requests: ' + JSON.stringify(failedRequests.slice(0, 5)));
  dialogs.length === 0 ? pass('no script dialogs triggered (no XSS execution)') : fail('dialogs fired: ' + JSON.stringify(dialogs));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
