// The portal in a real browser, on a real store (see run.sh).
//
// The browser harness in tests/browser drives the portal against a mock API,
// which is how it can test failures on demand. This drives it against real
// WordPress, WooCommerce and ACF: signing in through wp-login.php, creating a
// simple product and a product with variations with the portal's own screens,
// editing an ACF field, and every main screen at seven widths from a desktop
// to a small phone. What it saves is checked through WooCommerce's public
// Store API, not through the portal that saved it.
//
// Run by run.sh when KZSM_IT_BROWSER is set. KZSM_IT_SHOTS names a directory
// for screenshots of every screen at every width.

const fs = require('fs');
const path = require('path');
const { chromium } = require(path.join(__dirname, '../../browser/node_modules/playwright'));

const BASE = (process.env.KZSM_IT_URL || 'http://127.0.0.1:8890').replace(/\/$/, '');
const SHOTS = process.env.KZSM_IT_SHOTS || '';
const WIDTHS = [1440, 1280, 1024, 768, 430, 390, 375];

const failures = [];
let passed = 0;
const check = (ok, label, detail) => {
  if (ok) {
    passed++;
  } else {
    failures.push(label + (detail === undefined ? '' : ' — saw: ' + String(typeof detail === 'string' ? detail : JSON.stringify(detail)).slice(0, 300)));
  }
  return ok;
};

(async () => {
  const browser = await chromium.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });
  const context = await browser.newContext({ viewport: { width: 1440, height: 950 } });
  const page = await context.newPage();

  const consoleErrors = [];
  const serverErrors = [];
  const elsewhere = new Set();
  page.on('request', (r) => {
    if (!r.url().startsWith(BASE) && /^https?:/.test(r.url())) elsewhere.add(new URL(r.url()).host);
  });
  // A request to another site that this sandbox cannot reach fails with a
  // proxy error. What the portal asks other sites for is reported below; it
  // is not the portal's error that the sandbox has no internet.
  page.on('console', (m) => {
    if (m.type() === 'error' && !/Failed to load resource: (the server responded with a status of 4\d\d|net::ERR_TUNNEL_CONNECTION_FAILED|net::ERR_PROXY)/.test(m.text())) {
      consoleErrors.push(m.text());
    }
  });
  page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));
  page.on('response', (r) => {
    if (r.url().startsWith(BASE) && r.status() >= 500) serverErrors.push(r.status() + ' ' + r.url());
  });

  const store = async (route) => (await page.request.get(BASE + '/wp-json/wc/store/v1/' + route)).json();
  const busy = '.kzsm-page [aria-busy="true"]';
  const settle = async () => {
    await page.waitForSelector(busy, { timeout: 600 }).catch(() => {});
    await page.waitForFunction((sel) => !document.querySelector(sel), busy, { timeout: 10000 }).catch(() => {});
    await page.waitForLoadState('networkidle').catch(() => {});
  };

  // ---- Signing in ------------------------------------------------------------

  await page.goto(BASE + '/manage/');
  check(page.url().includes('wp-login.php'), 'Opening the portal signed out asks to sign in', page.url());
  check(await page.locator('body.kzsm-login').count() === 1, 'The sign-in screen carries the store\'s branding');

  await page.fill('#user_login', 'manager');
  await page.fill('#user_pass', 'manager-password');
  await Promise.all([page.waitForURL(/\/manage\/?$/, { timeout: 20000 }).catch(() => {}), page.click('#wp-submit')]);
  check(/\/manage\/?$/.test(page.url()), 'Signing in lands on the portal', page.url());
  await settle();
  check(await page.locator('#kzsm-main').isVisible(), 'The dashboard is drawn');
  check(await page.locator('#wpadminbar').count() === 0, 'The WordPress toolbar is not shown');

  // ---- A simple product, made on the portal's own screen -------------------

  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 15000 });
  await page.fill('#kzsm-name', 'Browser Teapot');
  await page.fill('#kzsm-regularPrice', '30.00');
  await page.fill('#kzsm-sku', 'BR-TEA-1');
  await page.click('label[for="kzsm-manageStock"]');
  await page.fill('#kzsm-stockQuantity', '9');
  await page.selectOption('#kzsm-status', 'publish').catch(() => {});

  // The store's ACF group has a required field (see acf.php). Saving without
  // it is refused, on the field, and nothing is created.
  const required = page.locator('#kzsm-cf-batch_code');
  check(await required.count() === 1, 'A required ACF field is on the new product screen');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await settle();
  check(/\/manage\/products\/new\/?$/.test(page.url()), 'A new product without its required field is not saved', page.url());
  const fieldError = await page.locator('#kzsm-cf-batch_code').evaluate((box) => {
    const described = (box.getAttribute('aria-describedby') || '').split(/\s+/).map((id) => document.getElementById(id)).filter(Boolean);
    return box.getAttribute('aria-invalid') === 'true' && described.some((node) => node.textContent.trim() !== '');
  }).catch(() => false);
  check(fieldError, 'The required field says what is wrong with it');
  const found = await store('products?search=' + encodeURIComponent('Browser Teapot'));
  check(Array.isArray(found) && found.length === 0, 'Nothing reached the shop', found);

  await required.fill('B-BROWSER-1');
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForURL(/\/manage\/products\/\d+\/?$/, { timeout: 20000 }).catch(() => {});
  await settle();

  const teapotId = Number((page.url().match(/products\/(\d+)/) || [])[1] || 0);
  check(teapotId > 0, 'Saving a new product opens it', page.url());

  if (teapotId) {
    const teapot = await store('products/' + teapotId);
    check(teapot.name === 'Browser Teapot', 'The shop has the product under its name', teapot.name);
    check(teapot.prices && teapot.prices.price === '3000', 'The shop charges its price', teapot.prices);
    check(teapot.sku === 'BR-TEA-1', 'The shop has its SKU', teapot.sku);
    check(teapot.is_purchasable === true && teapot.is_in_stock === true, 'A customer can buy it', { purchasable: teapot.is_purchasable, stock: teapot.is_in_stock });
  }

  // ---- A product with variations, made on the portal's own screens ----------

  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 15000 });
  await page.click('.kzsm-segmented__option:has-text("Product with variations")');
  await page.fill('#kzsm-name', 'Browser Scarf');
  await page.fill('#kzsm-cf-batch_code', 'B-BROWSER-2').catch(() => {});
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForURL(/\/manage\/products\/\d+\/options\/?$/, { timeout: 20000 }).catch(() => {});
  await settle();

  const scarfId = Number((page.url().match(/products\/(\d+)\/options/) || [])[1] || 0);
  check(scarfId > 0, 'Saving a product with variations goes on to its options', page.url());

  if (scarfId) {
    await page.fill('#kzsm-own-name', 'Colour');
    await page.click('button:has-text("Add")');
    await page.waitForSelector('#kzsm-add-value-Colour', { timeout: 10000 });
    for (const value of ['Red', 'Blue']) {
      await page.fill('#kzsm-add-value-Colour', value);
      await page.press('#kzsm-add-value-Colour', 'Enter');
    }
    await page.click('.kzsm-savebar .kzsm-button--primary');
    await settle();

    await page.goto(BASE + `/manage/products/${ scarfId }/variations/`, { waitUntil: 'networkidle' });
    await settle();
    await page.locator('button:has-text("Create the variations")').first().click({ timeout: 15000 }).catch(() => check(false, 'The variations screen offers to create them'));
    await settle();

    const priceBoxes = page.locator('[id^="kzsm-v"][id$="-regularPrice"]');
    check(await priceBoxes.count() === 2, 'One variation is made for each colour', await priceBoxes.count());

    for (let i = 0; i < await priceBoxes.count(); i++) {
      const box = priceBoxes.nth(i);
      const id = (await box.getAttribute('id')).match(/kzsm-v(\d+)-/)[1];
      await box.fill(String(20 + i * 5));
      await page.locator('.kzsm-card', { has: page.locator(`#kzsm-v${ id }-regularPrice`) }).locator('.kzsm-savebar .kzsm-button--primary').click();
      await settle();
    }

    await page.goto(BASE + `/manage/products/${ scarfId }/`, { waitUntil: 'networkidle' });
    await page.waitForSelector('#kzsm-status', { timeout: 15000 });
    await page.selectOption('#kzsm-status', 'publish');
    await page.click('.kzsm-savebar .kzsm-button--primary');
    await settle();

    const scarf = await store('products/' + scarfId);
    check(scarf.type === 'variable', 'The shop has it as a product with variations', scarf.type);
    check((scarf.variations || []).length === 2, 'The shop has both variations', scarf.variations);
    check(scarf.prices && scarf.prices.price_range && scarf.prices.price_range.min_amount === '2000' && scarf.prices.price_range.max_amount === '2500', 'The shop shows the range of their prices', scarf.prices);
    check(scarf.is_purchasable === true, 'A customer can buy it', scarf.is_purchasable);
  }

  // ---- An ACF field, edited on the product screen ---------------------------

  const boards = await store('products?search=' + encodeURIComponent('Oak Board'));
  const boardId = boards[0] && boards[0].id;

  if (check(Boolean(boardId), 'The product with ACF fields is in the shop', boards)) {
    await page.goto(BASE + `/manage/products/${ boardId }/`, { waitUntil: 'networkidle' });
    await page.waitForSelector('#kzsm-cf-sub_title', { timeout: 15000 }).catch(() => {});
    check(await page.locator('#kzsm-cf-sub_title').count() === 1, 'An approved ACF field is on the product screen');
    check(await page.locator('#kzsm-cf-trade_password').count() === 0, 'A password field is not on the product screen');
    check(!(await page.content()).includes('S3cret-Trade-Pass'), 'A password value is nowhere in the page');

    await page.fill('#kzsm-cf-sub_title', 'Edited in the browser');
    await page.click('.kzsm-savebar .kzsm-button--primary');
    await settle();
    await page.reload({ waitUntil: 'networkidle' });
    await page.waitForSelector('#kzsm-cf-sub_title', { timeout: 15000 }).catch(() => {});
    check(await page.inputValue('#kzsm-cf-sub_title').catch(() => '') === 'Edited in the browser', 'The ACF value is still there after a reload');
  }

  // ---- Every main screen, at every width ------------------------------------

  const screens = [
    ['dashboard', '/manage/'],
    ['products', '/manage/products/'],
    ['product', `/manage/products/${ teapotId }/`],
    ['variations', `/manage/products/${ scarfId }/variations/`],
    ['orders', '/manage/orders/'],
    ['inventory', '/manage/inventory/'],
    ['coupons', '/manage/coupons/'],
    ['customers', '/manage/customers/'],
    ['reports', '/manage/reports/'],
    ['account', '/manage/account/'],
  ];

  if (SHOTS) fs.mkdirSync(SHOTS, { recursive: true });

  for (const width of WIDTHS) {
    await page.setViewportSize({ width, height: width < 800 ? 844 : 900 });

    for (const [name, route] of screens) {
      await page.goto(BASE + route, { waitUntil: 'networkidle' });
      await settle();

      const layout = await page.evaluate(() => ({
        overflow: document.documentElement.scrollWidth - window.innerWidth,
        heading: Boolean(document.querySelector('[data-kzsm-page-title]') && document.querySelector('[data-kzsm-page-title]').textContent.trim())
          && Boolean(document.querySelector('#kzsm-main .kzsm-page, #kzsm-main .kzsm-editor, #kzsm-main table')),
        failure: Boolean(document.querySelector('.kzsm-page .kzsm-alert--danger')),
      }));

      check(layout.overflow <= 1, `${ name } at ${ width }px has no sideways scroll`, layout.overflow + 'px too wide');
      check(layout.heading, `${ name } at ${ width }px draws its screen`);
      check(!layout.failure, `${ name } at ${ width }px loads without an error`);

      if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `${ name }-${ width }.png`), fullPage: false });
    }
  }

  // ---- A phone's navigation --------------------------------------------------

  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  const toggle = page.locator('[aria-controls="kzsm-sidebar"]').first();
  if (check(await toggle.isVisible().catch(() => false), 'A phone gets a menu button')) {
    await toggle.click();
    await page.locator('#kzsm-sidebar .kzsm-nav__link[data-path="/orders"]').first().click({ timeout: 5000 }).catch(() => {});
    await page.waitForURL(/\/manage\/orders\/?$/, { timeout: 10000 }).catch(() => {});
    check(/\/manage\/orders\/?$/.test(page.url()), 'The menu on a phone reaches Orders', page.url());
  }

  // ---- What loading the portal costs -----------------------------------------

  await page.setViewportSize({ width: 1440, height: 900 });
  const timing = await page.evaluate(async () => {
    const started = performance.now();
    await fetch(location.origin + '/manage/', { credentials: 'same-origin' });
    return Math.round(performance.now() - started);
  });
  const perf = await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' }).then(() => page.evaluate(() => {
    const entries = performance.getEntriesByType('resource').filter((e) => e.name.includes('/kanzoo-store-manager/assets/'));
    const nav = performance.getEntriesByType('navigation')[0];
    return {
      files: entries.length,
      kilobytes: Math.round(entries.reduce((sum, e) => sum + (e.transferSize || e.encodedBodySize || 0), 0) / 1024),
      domContentLoaded: Math.round(nav.domContentLoadedEventEnd),
      load: Math.round(nav.loadEventEnd),
    };
  }));

  console.log(`  portal page: ${ timing } ms to answer, ${ perf.domContentLoaded } ms to DOMContentLoaded, ${ perf.load } ms to load; ${ perf.files } portal files, ${ perf.kilobytes } KB (local server, no network latency)`);

  console.log('  other sites the portal asked for: ' + ([...elsewhere].join(', ') || 'none'));
  check(consoleErrors.length === 0, 'No script errors anywhere', consoleErrors.slice(0, 5));
  check(serverErrors.length === 0, 'No server errors anywhere', serverErrors.slice(0, 5));

  await browser.close();

  for (const failure of failures) console.log('  FAIL ' + failure);
  console.log(`browser: ${ passed }/${ passed + failures.length } checks passed`);
  process.exit(failures.length ? 1 : 0);
})().catch((error) => {
  console.log('  FAIL the browser suite stopped: ' + error.message);
  console.log(`browser: ${ passed }/${ passed + failures.length + 1 } checks passed`);
  process.exit(1);
});
