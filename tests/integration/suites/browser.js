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
  // What the window holds before any of the page's scripts run, so that what
  // they add to it can be told apart.
  await context.addInitScript(() => {
    Object.defineProperty(window, '__kzsmBaseline', { value: Object.getOwnPropertyNames(window), enumerable: false });
  });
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

    // Each variation is a row that opens to its own form and its own Save.
    const rows = page.locator('.kzsm-variation');
    for (let i = 0; i < await rows.count(); i++) {
      const row = rows.nth(i);
      const summary = row.locator('.kzsm-variation__summary');
      if (await summary.getAttribute('aria-expanded') !== 'true') await summary.click();
      await row.locator('[id^="kzsm-v"][id$="-regularPrice"]').fill(String(20 + i * 5));
      await row.locator('.kzsm-savebar .kzsm-button--primary').click();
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
    // A group limited to ACF's back end, empty on this product: shown, and empty.
    check(await page.locator('#kzsm-cf-back_note').count() === 1, 'An approved field from a group limited to the back end is on the product screen');
    check(await page.inputValue('#kzsm-cf-back_note').catch(() => 'missing') === '', 'An approved field with nothing stored is shown empty');
    check(await page.locator('#kzsm-cf-front_note, #kzsm-cf-admin_only_note, [id="kzsm-cf-_trade_code"]').count() === 0, 'Fields the portal does not show are not on the product screen');
    check(await page.locator('#kzsm-cf-trade_password').count() === 0, 'A password field is not on the product screen');
    check(!(await page.content()).includes('S3cret-Trade-Pass'), 'A password value is nowhere in the page');

    await page.fill('#kzsm-cf-sub_title', 'Edited in the browser');
    await page.click('.kzsm-savebar .kzsm-button--primary');
    await settle();
    await page.reload({ waitUntil: 'networkidle' });
    await page.waitForSelector('#kzsm-cf-sub_title', { timeout: 15000 }).catch(() => {});
    check(await page.inputValue('#kzsm-cf-sub_title').catch(() => '') === 'Edited in the browser', 'The ACF value is still there after a reload');
  }

  // ---- Descriptions written outside the portal ------------------------------

  // Stored straight into the database by products.php, the way an importer or
  // an administrator allowed unfiltered HTML would leave them.
  const dialogs = [];
  page.on('dialog', (dialog) => {
    dialogs.push(dialog.message());
    dialog.dismiss().catch(() => {});
  });
  const productId = async (name) => {
    const found = await store('products?search=' + encodeURIComponent(name));
    return (found.find((p) => p.name === name) || {}).id || 0;
  };
  const portalApi = (route, options = {}) => page.evaluate(async ({ route, options }) => {
    const boot = JSON.parse(document.getElementById('kzsm-bootstrap').textContent);
    const response = await fetch(boot.restUrl + route, {
      ...options,
      headers: { 'X-WP-Nonce': boot.nonce, 'Content-Type': 'application/json' },
      credentials: 'same-origin',
    });
    return { status: response.status, body: await response.json().catch(() => null) };
  }, { route, options });

  const hostileId = await productId('Hostile Markup');

  if (check(hostileId > 0, 'The product with hostile markup in its description is in the shop')) {
    await page.goto(BASE + `/manage/products/${ hostileId }/`, { waitUntil: 'networkidle' });
    await page.waitForSelector('#kzsm-description', { timeout: 15000 }).catch(() => {});
    await page.waitForTimeout(1200);

    const ran = await page.evaluate(() => window.__kzsmPwned || 0);
    check(ran === 0 && dialogs.length === 0, 'Opening it runs none of the scripts, handlers, links or frames stored in it', { ran, dialogs });
    check(await page.locator('#kzsm-main iframe, #kzsm-main svg[onload], #kzsm-main img[onerror]').count() === 0, 'None of its frames, images or drawings is put in the page');
    check(await page.locator('#kzsm-description.kzsm-richtext__surface').count() === 0, 'A description the formatting editor cannot hold safely is shown as plain text');
  }

  const allowedId = await productId('Allowed Markup');

  if (check(allowedId > 0, 'The product with harmless formatting in its description is in the shop')) {
    await page.goto(BASE + `/manage/products/${ allowedId }/`, { waitUntil: 'networkidle' });
    await page.waitForSelector('#kzsm-description', { timeout: 15000 }).catch(() => {});
    const surface = page.locator('#kzsm-description.kzsm-richtext__surface');

    if (check(await surface.count() === 1, 'Harmless formatting opens in the formatting editor')) {
      const shown = await surface.innerHTML();
      check(/<strong>thrown<\/strong>/.test(shown) && /<li>Oven safe<\/li>/.test(shown) && /href="https:\/\/example\.test\/care"/.test(shown), 'Bold text, a list and a link are shown as formatting', shown.slice(0, 300));

      await surface.click();
      await page.keyboard.press('Control+End');
      await page.keyboard.type(' Made in Devon.');
      await page.click('.kzsm-savebar .kzsm-button--primary');
      await settle();

      const saved = await portalApi(`products/${ allowedId }`);
      const stored = String(((saved.body || {}).data || {}).description || '');
      check(stored.includes('Made in Devon.'), 'The edit is saved', stored.slice(0, 300));
      check(stored.includes('<strong>thrown</strong>') && stored.includes('<li>Oven safe</li>') && stored.includes('href="https://example.test/care"'), 'Saving from the editor keeps the formatting', stored.slice(0, 300));
    }
  }

  // ---- The page's globals ----------------------------------------------------

  await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
  await settle();
  const added = await page.evaluate(() => Object.getOwnPropertyNames(window).filter((name) => name !== '__kzsmBaseline' && !window.__kzsmBaseline.includes(name)));
  check(added.length === 0, 'The portal adds nothing to the page\'s global scope', added);

  // ---- The portal's accessibility on a real store ----------------------------

  const AXE = fs.readFileSync(path.join(__dirname, '../../browser/node_modules/axe-core/axe.min.js'), 'utf8');
  const axeScreens = [
    ['dashboard', '/manage/'],
    ['products', '/manage/products/'],
    ['a product', `/manage/products/${ teapotId }/`],
    ['a product with ACF fields', `/manage/products/${ boardId }/`],
    ['variations', `/manage/products/${ scarfId }/variations/`],
    ['orders', '/manage/orders/'],
    ['inventory', '/manage/inventory/'],
    ['coupons', '/manage/coupons/'],
    ['customers', '/manage/customers/'],
    ['reports', '/manage/reports/'],
    ['account', '/manage/account/'],
  ];

  for (const [name, route] of axeScreens) {
    await page.goto(BASE + route, { waitUntil: 'networkidle' });
    await settle();
    await page.addScriptTag({ content: AXE });
    const report = await page.evaluate(async () => await window.axe.run(document, { runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'] } }));
    const found = report.violations.map((v) => `${ v.id } (${ v.nodes.length }) ${ v.nodes[0].target.join(' ') }`);
    check(found.length === 0, `${ name } has no accessibility violations on a real store`, found.slice(0, 4));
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
        // The top bar names the screen and the screen opens with its own heading.
        heading: Boolean(document.querySelector('[data-kzsm-page-title]') && document.querySelector('[data-kzsm-page-title]').textContent.trim())
          && document.querySelectorAll('#kzsm-main h1').length === 1
          && Boolean(document.querySelector('#kzsm-main h1').textContent.trim())
          && Boolean(document.querySelector('#kzsm-main .kzsm-page, #kzsm-main .kzsm-editor, #kzsm-main table')),
        failure: Boolean(document.querySelector('.kzsm-page .kzsm-alert--danger')),
      }));

      check(layout.overflow <= 1, `${ name } at ${ width }px has no sideways scroll`, layout.overflow + 'px too wide');
      check(layout.heading, `${ name } at ${ width }px draws its screen`);
      check(!layout.failure, `${ name } at ${ width }px loads without an error`);

      if (SHOTS) await page.screenshot({ path: path.join(SHOTS, `${ name }-${ width }.png`), fullPage: false });
    }
  }

  // ---- Phones: the menu, dialogs and the product form ------------------------

  // Whether a tap at the middle of each element would reach it, rather than
  // something drawn over it.
  const untappable = (selector) => page.evaluate((sel) => [...document.querySelectorAll(sel)]
    .filter((node) => node.offsetParent !== null)
    .filter((node) => {
      const box = node.getBoundingClientRect();
      const x = box.left + Math.min(box.width / 2, 40);
      const y = box.top + box.height / 2;
      if (y < 0 || y > window.innerHeight) return false;
      const hit = document.elementFromPoint(x, y);
      return !(hit && (hit === node || node.contains(hit)));
    })
    .map((node) => node.textContent.trim() || node.outerHTML.slice(0, 60)), selector);

  for (const width of [430, 390, 375]) {
    await page.setViewportSize({ width, height: 844 });
    await page.goto(BASE + '/manage/', { waitUntil: 'networkidle' });
    await settle();

    const toggle = page.locator('[aria-controls="kzsm-sidebar"]').first();
    if (!check(await toggle.isVisible().catch(() => false), `A phone at ${ width }px gets a menu button`)) continue;

    await toggle.click();
    await page.waitForTimeout(350);
    check(await toggle.getAttribute('aria-expanded') === 'true', `The menu opens at ${ width }px`);
    const blocked = await untappable('#kzsm-sidebar .kzsm-nav__link');
    check(blocked.length === 0, `Every menu link at ${ width }px can be tapped`, blocked);

    // A tap beside the menu, on the dimmed page, closes it.
    await page.mouse.click(width - 6, 420);
    await page.waitForTimeout(350);
    check(await toggle.getAttribute('aria-expanded') === 'false' && await page.locator('[data-kzsm-scrim]').isHidden(), `Tapping beside the menu at ${ width }px closes it`);

    await toggle.click();
    await page.waitForTimeout(350);
    await page.keyboard.press('Escape');
    await page.waitForTimeout(350);
    check(await toggle.getAttribute('aria-expanded') === 'false', `Escape closes the menu at ${ width }px`);

    await toggle.click();
    await page.waitForTimeout(350);
    await page.locator('#kzsm-sidebar .kzsm-nav__link[data-path="/orders"]').first().click({ timeout: 5000 }).catch(() => {});
    await page.waitForURL(/\/manage\/orders\/?$/, { timeout: 10000 }).catch(() => {});
    check(/\/manage\/orders\/?$/.test(page.url()), `The menu at ${ width }px reaches Orders`, page.url());
    check(await toggle.getAttribute('aria-expanded') === 'false', `The menu at ${ width }px closes once a screen is chosen`);

    // A dialog is drawn over everything, the menu included.
    await page.goto(BASE + '/manage/coupons/', { waitUntil: 'networkidle' });
    await settle();
    await page.locator('.kzsm-row-menu > button').first().click({ timeout: 5000 }).catch(() => {});
    await page.locator('.kzsm-menu:not([hidden]) .kzsm-menu__item--danger').first().click({ timeout: 5000 }).catch(() => {});

    if (check(await page.waitForSelector('.kzsm-modal', { timeout: 5000 }).then(() => true).catch(() => false), `A dialog opens at ${ width }px`)) {
      const stacking = await page.evaluate(() => {
        const layer = (node) => {
          for (let at = node; at && at !== document.body; at = at.parentElement) {
            const z = getComputedStyle(at).zIndex;
            if (z !== 'auto') return Number(z);
          }
          return 0;
        };
        return { dialog: layer(document.querySelector('.kzsm-modal')), menu: layer(document.getElementById('kzsm-sidebar')) };
      });
      check(stacking.dialog > stacking.menu, `A dialog at ${ width }px sits above the menu`, stacking);
      const covered = await untappable('.kzsm-modal button');
      check(covered.length === 0, `Every button in a dialog at ${ width }px can be tapped`, covered);
      await page.locator('.kzsm-modal__actions .kzsm-button:not(.kzsm-button--danger)').first().click();
      await page.waitForTimeout(300);
      check(await page.locator('.kzsm-modal').count() === 0, `Cancelling the dialog at ${ width }px closes it`);
    }
  }

  // A product made on a phone, from the form to the shop.
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 15000 });
  await page.fill('#kzsm-name', 'Phone Teapot');
  await page.fill('#kzsm-regularPrice', '18.00');
  await page.fill('#kzsm-cf-batch_code', 'B-PHONE-1').catch(() => {});
  await page.selectOption('#kzsm-status', 'publish').catch(() => {});
  const phoneForm = await page.evaluate(() => ({ overflow: document.documentElement.scrollWidth - window.innerWidth }));
  check(phoneForm.overflow <= 1, 'The product form at 390px has no sideways scroll', phoneForm.overflow);
  const saveCovered = await untappable('.kzsm-savebar .kzsm-button--primary');
  check(saveCovered.length === 0, 'The save button at 390px can be tapped', saveCovered);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForURL(/\/manage\/products\/\d+\/?$/, { timeout: 20000 }).catch(() => {});
  await settle();
  const phoneTeapot = await store('products/' + ((page.url().match(/products\/(\d+)/) || [])[1] || 0)).catch(() => ({}));
  check(phoneTeapot.name === 'Phone Teapot' && phoneTeapot.prices && phoneTeapot.prices.price === '1800', 'A product made on a phone is in the shop at its price', { name: phoneTeapot.name, prices: phoneTeapot.prices });

  // ---- A customer through the Cart and Checkout blocks -----------------------

  // A separate, signed-out browser: a shopper, with the coupon the portal made
  // in coupons.php, through the blocks WooCommerce puts on a new store.
  const shopper = await browser.newContext({ viewport: { width: 1280, height: 950 } });
  const buyer = await shopper.newPage();
  const buyerErrors = [];
  buyer.on('pageerror', (e) => buyerErrors.push(e.message));
  const checkoutAnswers = [];
  buyer.on('response', async (r) => {
    if (r.request().method() === 'POST' && /\/wc\/store\/v1\/checkout/.test(r.url())) {
      checkoutAnswers.push(r.status() + ' ' + (await r.text().catch(() => '')).slice(0, 300));
    }
  });
  const vaseId = await productId('Glass Vase');

  await buyer.goto(BASE + '/?add-to-cart=' + vaseId, { waitUntil: 'networkidle' });
  await buyer.goto(BASE + '/cart/', { waitUntil: 'networkidle' });
  check(await buyer.locator('.wp-block-woocommerce-cart').count() > 0, 'The cart is the Cart block');
  await buyer.waitForSelector('.wc-block-cart-items, .wc-block-cart__main', { timeout: 20000 }).catch(() => {});

  await buyer.getByRole('button', { name: /add coupons?/i }).first().click({ timeout: 10000 }).catch(() => {});
  await buyer.getByLabel(/enter code/i).first().fill('SPRING10', { timeout: 10000 }).catch(() => {});
  await buyer.getByRole('button', { name: /^apply$/i }).first().click({ timeout: 10000 }).catch(() => {});
  await buyer.waitForSelector('.wc-block-components-totals-discount', { timeout: 20000 }).catch(() => {});
  const cartDiscount = await buyer.locator('.wc-block-components-totals-discount').first().textContent().catch(() => '');
  check(/7\.50/.test(cartDiscount), 'The Cart block takes the coupon made in the portal', cartDiscount);

  await buyer.goto(BASE + '/checkout/', { waitUntil: 'networkidle' });
  check(await buyer.locator('.wp-block-woocommerce-checkout').count() > 0, 'The checkout is the Checkout block');
  await buyer.waitForSelector('.wc-block-checkout__form, form.wc-block-checkout__form', { timeout: 20000 }).catch(() => {});

  const fillField = async (label, value) => {
    const box = buyer.getByLabel(label, { exact: true }).first();
    if (await box.count()) await box.fill(value);
  };

  await fillField('Email address', 'ada@example.test');
  await fillField('First name', 'Ada');
  await fillField('Last name', 'Lovelace');
  await fillField('Address', '12 Analytical Row');
  await fillField('City', 'London');
  // Optional, but WooCommerce's checkout sometimes flags it as invalid when
  // left empty while it recalculates the address, and refuses the order.
  await fillField('County (optional)', 'Greater London');
  await fillField('Postcode', 'SW1A 2AA');
  await fillField('Phone (optional)', '01234 567891');

  // The totals are filled in once the checkout has worked out shipping.
  await buyer.waitForFunction(() => /\d/.test((document.querySelector('.wc-block-components-totals-footer-item') || {}).textContent || ''), null, { timeout: 20000 }).catch(() => {});
  const checkoutTotal = await buyer.locator('.wc-block-components-totals-footer-item').first().textContent().catch(() => '');
  check(/42\.50/.test(checkoutTotal), 'The Checkout block charges the discounted total', checkoutTotal);

  // Leave the last field and let the checkout send the address first, as a
  // person does by the time they reach the button. Clicking while that is
  // still pending sends the address and drops the click.
  await buyer.keyboard.press('Tab');
  await buyer.waitForLoadState('networkidle').catch(() => {});
  await buyer.waitForTimeout(800);
  await buyer.getByRole('button', { name: /place order/i }).first().click({ timeout: 10000 }).catch(() => {});
  await buyer.waitForURL(/order-received/, { timeout: 30000 }).catch(() => {});
  const placedId = Number((buyer.url().match(/order-received\/(\d+)/) || [])[1] || 0);
  const refusal = placedId ? '' : await buyer.locator('.wc-block-components-notice-banner, .wc-block-components-validation-error').allTextContents().catch(() => []);
  if (!placedId && SHOTS) await buyer.screenshot({ path: path.join(SHOTS, 'checkout-refused.png'), fullPage: true });
  check(placedId > 0, 'The customer places the order through the Checkout block', { url: buyer.url(), refusal, answers: checkoutAnswers });
  check(buyerErrors.length === 0, 'No script errors in the cart or the checkout', buyerErrors.slice(0, 3));

  if (placedId) {
    const placed = await portalApi(`orders/${ placedId }`);
    const order = (placed.body || {}).data || {};
    check(placed.status === 200, 'The order opens in the portal', placed.status);
    check(Number(order.total) === 42.5 && Number((order.totals || {}).discount) === 7.5, 'The portal shows its discounted total', { total: order.total, totals: order.totals });
  }

  await shopper.close();

  // ---- The Diagnostics tab's field check, as an administrator ---------------

  if (boardId) {
    const office = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const admin = await office.newPage();
    const adminErrors = [];
    admin.on('pageerror', (error) => adminErrors.push(String(error)));
    await admin.goto(BASE + '/wp-login.php');
    await admin.fill('#user_login', 'admin');
    await admin.fill('#user_pass', 'admin-password');
    await Promise.all([admin.waitForNavigation(), admin.click('#wp-submit')]);
    await admin.goto(BASE + '/wp-admin/admin.php?page=kzsm-settings&tab=diagnostics');
    await admin.fill('#kzsm-field-check-id', String(boardId));
    await admin.click('#kzsm-field-check-run');
    const drawn = await admin.waitForSelector('.kzsm-field-check-table', { timeout: 15000 }).then(() => true).catch(() => false);

    if (check(drawn, 'The field check draws its answer on the Diagnostics tab', await admin.textContent('#kzsm-field-check-result').catch(() => ''))) {
      const cells = (key) => admin.$eval(`tr[data-kzsm-field-key="${ key }"]`, (row) => Array.from(row.cells).map((cell) => cell.textContent)).catch(() => []);
      const back = await cells('field_it_back_note');
      const front = await cells('field_it_front_note');
      check(back[5] === 'Shown', 'It shows the back-end field as shown', back);
      check(/Current User is Viewing front end/.test(front[5] || ''), 'It names the rule that stops the front-end field', front);
      check(/admin_only|field_it_admin_only/.test(await admin.textContent('#kzsm-field-check-result')), 'It names the field ACF does not load for the portal');
      check(!(await admin.content()).includes('S3cret-Trade-Pass'), 'It never puts a stored value in the page');
    }

    check(adminErrors.length === 0, 'The Diagnostics tab runs without a script error', adminErrors);
    await office.close();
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
