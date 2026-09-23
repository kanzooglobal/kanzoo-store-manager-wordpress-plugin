// Browser checks that stored markup cannot run in the portal.
// Throwaway harness, not plugin code.
const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const API = BASE + '/wp-json/kanzoo-store-manager/v1/';
const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  const dialogs = [];

  page.on('dialog', async (dialog) => {
    dialogs.push(dialog.message());
    await dialog.dismiss();
  });

  await page.request.post(API + '__reset');

  /*
   * A description written somewhere the portal's own filtering never saw —
   * wp-admin by someone allowed unfiltered HTML, an importer, the WooCommerce
   * API. The mock stores whatever it is sent, which is exactly that case.
   */
  const plant = async (id, description) => {
    const current = await (await page.request.get(API + `products/${id}`)).json();
    await page.request.patch(API + `products/${id}`, { data: { description, version: current.data.version } });
  };

  await plant(102, '<p>Lovely jug.</p><img src="x-missing.png" onerror="window.__ran = (window.__ran || 0) + 1">');
  await page.goto(BASE + '/manage/products/102/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  await page.waitForTimeout(800);

  const ranOnOpen = await page.evaluate(() => window.__ran || 0);
  ranOnOpen === 0 ? pass('opening a product does not run markup stored in its description') : fail('stored markup ran ' + ranOnOpen + ' time(s)');
  (await page.$('#kzsm-description.kzsm-richtext__surface')) === null
    ? pass('markup the formatting editor cannot hold is shown as text') : fail('the unsafe description was put in the formatting editor');

  await plant(103, '<p>See <a href="javascript:window.__ran=(window.__ran||0)+1">here</a>.</p>');
  await page.goto(BASE + '/manage/products/103/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  (await page.$('#kzsm-description.kzsm-richtext__surface')) === null
    ? pass('a link that runs code keeps a description out of the formatting editor') : fail('a javascript: link was accepted into the formatting editor');

  /*
   * Content the visual editor can hold, with a blank line inside an attribute.
   * Parsed whole it is a link with a title; cut at its blank lines and put
   * back together as paragraphs, the title's text becomes an image of its own.
   */
  await plant(104, 'Intro\n\n<a title=\n\n<img/src="z-missing.png"/onerror=window.__ran=(window.__ran||0)+1>hi</a>');
  await page.goto(BASE + '/manage/products/104/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  await page.waitForTimeout(800);

  const ranFromParagraphs = await page.evaluate(() => window.__ran || 0);
  ranFromParagraphs === 0
    ? pass('making paragraphs of a description cannot turn an attribute into markup that runs')
    : fail('markup hidden in an attribute ran ' + ranFromParagraphs + ' time(s) once paragraphs were made');
  (await page.$$eval('#kzsm-description img', (n) => n.length).catch(() => 0)) === 0
    ? pass('and nothing inside the editor became an image') : fail('an image appeared in the formatting editor');

  // Something typed into the HTML view is checked before it goes back.
  await plant(105, '<p>A plain description.</p>');
  await page.goto(BASE + '/manage/products/105/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-description.kzsm-richtext__surface', { timeout: 6000 }).catch(() => {});
  const toggle = page.locator('.kzsm-richtext__source').last();

  if ((await toggle.count()) > 0) {
    await toggle.click();
    await page.fill('textarea#kzsm-description', '<p>Hi</p><img src="y-missing.png" onerror="window.__ran = (window.__ran || 0) + 1">');
    await toggle.click();
    await page.waitForTimeout(800);

    const ranFromSource = await page.evaluate(() => window.__ran || 0);
    ranFromSource === 0 ? pass('markup typed into the HTML view does not run when switching back') : fail('typed markup ran');
    (await page.isVisible('textarea#kzsm-description')) ? pass('it stays in the HTML view, where it is only text') : fail('it was handed to the formatting editor');
  } else {
    fail('the description had no HTML view to test');
  }

  dialogs.length === 0 ? pass('no script dialogs') : fail('dialogs opened: ' + dialogs.join(' | '));

  await browser.close();

  let failed = 0;
  for (const [status, message] of results) {
    console.log(status, message);
    if (status === 'FAIL') failed++;
  }
  console.log(`\n${results.length - failed}/${results.length} checks passed`);
  process.exit(failed ? 1 : 0);
})();
