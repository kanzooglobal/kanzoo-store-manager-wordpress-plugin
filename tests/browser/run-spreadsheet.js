// Browser checks for taking the catalogue out to a spreadsheet and bringing
// numbers back. Throwaway harness, not plugin code.
//
// The parser is checked here rather than in a unit test because it is browser
// code, and the cases that matter are the ones a real catalogue produces: a
// comma inside a product name, a quote inside a description, a file saved by
// Excel on Windows.
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

(async () => {
  const browser = await chromium.launch();
  const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, acceptDownloads: true });
  const page = await context.newPage();
  const consoleErrors = [];

  page.on('console', (m) => {
    const text = m.text();
    if (m.type() === 'error' && !/Failed to load resource: the server responded with a status of 4\d\d/.test(text)) {
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));

  const busy = '.kzsm-page [aria-busy="true"]';
  const settle = async () => {
    await page.waitForSelector(busy, { timeout: 600 }).catch(() => {});
    await page.waitForFunction((sel) => !document.querySelector(sel), busy, { timeout: 8000 }).catch(() => {});
  };

  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await settle();

  // ---- The parser, on the files a real catalogue produces ----
  const parsed = await page.evaluate(async () => {
    const { parseCsv, readCsv, buildCsv } = await import('/plugin/assets/js/core/csv.js');

    return {
      // A comma in a name, a line break in a note, an escaped quote, and CRLF.
      tricky: parseCsv('sku,name,note\r\nWS-1,"Bowl, large","one\ntwo"\r\nWS-2,"He said ""hi""",\r\n'),
      keyed: readCsv('sku,regularPrice\nWS-1,9.50\n').rows,
      // Round trip: what is written comes back the same.
      roundTrip: readCsv(buildCsv(['sku', 'name'], [{ sku: 'WS-1', name: 'Bowl, large' }])).rows,
      // The same file with and without a trailing blank line must parse the
      // same: a file that ends with a newline is not a product with no code.
      trailing: parseCsv('sku\nWS-1\n\n').length,
      tight: parseCsv('sku\nWS-1').length,
    };
  });

  JSON.stringify(parsed.tricky[1]) === JSON.stringify(['WS-1', 'Bowl, large', 'one\ntwo'])
    ? pass('a comma in a name and a line break in a note survive') : fail('parsed ' + JSON.stringify(parsed.tricky[1]));

  JSON.stringify(parsed.tricky[2]) === JSON.stringify(['WS-2', 'He said "hi"', ''])
    ? pass('a quote inside a field survives') : fail('parsed ' + JSON.stringify(parsed.tricky[2]));

  JSON.stringify(parsed.keyed) === JSON.stringify([{ sku: 'WS-1', regularPrice: '9.50' }])
    ? pass('rows are keyed by the heading row') : fail('keyed ' + JSON.stringify(parsed.keyed));

  parsed.roundTrip[0] && parsed.roundTrip[0].name === 'Bowl, large'
    ? pass('what is written comes back the same') : fail('round trip gave ' + JSON.stringify(parsed.roundTrip));

  parsed.trailing === parsed.tight && parsed.tight === 2
    ? pass('a file that ends with blank lines parses the same as one that does not')
    : fail(`with trailing blank lines: ${parsed.trailing}, without: ${parsed.tight}`);

  // ---- Export ----
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Export' }).click(),
  ]);

  const saved = path.join('/tmp', 'kzsm-export-check.csv');
  await download.saveAs(saved);

  const text = fs.readFileSync(saved, 'utf8');
  const lines = text.replace('﻿', '').trim().split('\n');

  download.suggestedFilename() === 'products.csv'
    ? pass('the file is named for what is in it') : fail('the file was called ' + download.suggestedFilename());

  text.charCodeAt(0) === 0xFEFF
    ? pass('it carries the mark that stops Excel mangling accented names')
    : fail('no byte order mark, so Excel will read it as the system encoding');

  lines[0] === 'sku,name,type,status,regularPrice,salePrice,manageStock,stockQuantity,stockStatus,categories,tags,updatedAt'
    ? pass('the heading row names every column') : fail('heading was ' + JSON.stringify(lines[0]));

  lines.length - 1 === 25 ? pass('every product in the catalogue is in it') : fail('exported ' + (lines.length - 1) + ' products');

  // What is exported is what is filtered, not the whole catalogue.
  await page.selectOption('#kzsm-filter-status', 'draft');
  await settle();
  await page.waitForTimeout(400);

  const listed = (await page.$$('.kzsm-table tbody tr')).length;

  const [filtered] = await Promise.all([
    page.waitForEvent('download'),
    page.getByRole('button', { name: 'Export' }).click(),
  ]);

  const filteredPath = path.join('/tmp', 'kzsm-export-drafts.csv');
  await filtered.saveAs(filteredPath);

  const draftLines = fs.readFileSync(filteredPath, 'utf8').replace('﻿', '').trim().split('\n');

  draftLines.length - 1 === listed
    ? pass('exporting a filtered list exports only what is listed')
    : fail(`the list showed ${listed} but the file held ${draftLines.length - 1}`);

  await page.selectOption('#kzsm-filter-status', '');
  await settle();

  // ---- Import ----
  const priceList = path.join('/tmp', 'kzsm-price-list.csv');

  // A supplier's price list: two columns and nothing else. The absent stock
  // column is the point — it must not empty the shop's stock.
  fs.writeFileSync(priceList, 'sku,regularPrice\nWS-0100,9.50\nNOPE-1,3.00\n');

  const before = await page.request.get(BASE + '/wp-json/kanzoo-store-manager/v1/products?search=WS-0100');
  const beforeRow = (await before.json()).data[0];

  await page.setInputFiles('#kzsm-import-file', priceList);
  await page.waitForTimeout(1200);

  const preview = (await page.textContent('.kzsm-modal')) || '';

  preview.includes('Nothing has changed yet')
    ? pass('a file is previewed before anything is written') : fail('the preview said ' + JSON.stringify(preview.slice(0, 120)));

  preview.includes('9.50') && preview.includes(String(beforeRow.price.regular))
    ? pass('the preview shows the old price and the new one') : fail('the preview did not show both prices');

  preview.includes('only updates products that already exist')
    ? pass('a code that matches nothing is named, and says nothing was created')
    : fail('an unmatched code was not explained');

  const unchanged = await page.request.get(BASE + '/wp-json/kanzoo-store-manager/v1/products?search=WS-0100');
  Number((await unchanged.json()).data[0].price.regular) === Number(beforeRow.price.regular)
    ? pass('previewing changes nothing') : fail('the preview wrote to the product');

  await page.getByRole('button', { name: 'Make these changes' }).click();
  await settle();
  await page.waitForTimeout(1000);

  const after = await page.request.get(BASE + '/wp-json/kanzoo-store-manager/v1/products?search=WS-0100');
  const afterRow = (await after.json()).data[0];

  Number(afterRow.price.regular) === 9.5
    ? pass('applying the file changes the price') : fail('the price is now ' + afterRow.price.regular);

  // The column that was not in the file must not have been touched.
  JSON.stringify(afterRow.stock) === JSON.stringify(beforeRow.stock)
    ? pass('a column absent from the file changed nothing')
    : fail('stock went from ' + JSON.stringify(beforeRow.stock) + ' to ' + JSON.stringify(afterRow.stock));

  // ---- A quantity on a product that is not counting stock ----
  // WS-0100 does not count stock in the fixtures, so a quantity for it is a
  // change that would change nothing. Reporting it as done would be worse than
  // refusing it: somebody would believe the shelf had been counted.
  const stockFile = path.join('/tmp', `kzsm-stock-take-count-${process.env.KZSM_PORT || 8765}.csv`);
  fs.writeFileSync(stockFile, 'sku,regularPrice,stockQuantity\nWS-0100,9.50,40\nWS-0103,40.00,12\n');

  await page.setInputFiles('#kzsm-import-file', stockFile);
  await page.waitForTimeout(1200);

  const stockPreview = (await page.textContent('.kzsm-modal')) || '';
  stockPreview.includes('not counting stock')
    ? pass('a quantity for a product that does not count stock is refused, with the reason')
    : fail('the preview said ' + JSON.stringify(stockPreview.slice(0, 160)));

  // WS-0103 has variations and does not count stock, so the row loses both its
  // price and its quantity. The price's reason used to replace the quantity's,
  // and the count dropped from the row went unmentioned.
  const bothNote = await page.evaluate(() => {
    const row = Array.from(document.querySelectorAll('.kzsm-modal tr')).find(tr => tr.textContent.includes('WS-0103'));
    return row ? row.textContent : '';
  });
  bothNote.includes('not counting stock') && bothNote.includes('set on each of its variations')
    ? pass('a row that loses its quantity and its price says both were left out')
    : fail('the row said ' + JSON.stringify(bothNote.slice(0, 240)));

  await page.getByRole('button', { name: 'Cancel' }).click();
  await page.waitForTimeout(400);

  // ---- A stock take that crosses a sale ----
  // A quantity in the file is the number to hold, not a change to it, so a
  // sale made between the preview and "Make these changes" used to be written
  // over. And a variation's code, which is what a label carries, used to be
  // reported as a code nothing on the store has.
  await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');
  await page.goto(BASE + '/manage/products/', { waitUntil: 'networkidle' });
  await settle();

  const takeFile = path.join('/tmp', `kzsm-stock-take-${process.env.KZSM_PORT || 8765}.csv`);
  fs.writeFileSync(takeFile, 'sku,stockQuantity\nWS-0101,7\nWS-9001,3\n');

  await page.setInputFiles('#kzsm-import-file', takeFile);
  await page.waitForTimeout(1200);

  const takePreview = (await page.textContent('.kzsm-modal')) || '';
  takePreview.includes('belongs to one option of a product') && !takePreview.includes('only updates products that already exist')
    ? pass("a variation's code is recognised, and the row says where its stock is changed")
    : fail('the preview said ' + JSON.stringify(takePreview.slice(0, 200)));

  // A customer buys one of the runners while the preview is on screen.
  await page.request.patch(BASE + '/wp-json/kanzoo-store-manager/v1/inventory/101', { data: { stockQuantity: '1' } });

  let applyBody = null;
  await page.route('**/v1/products/import', async (route) => {
    const sent = JSON.parse(route.request().postData() || '{}');
    if (sent.apply) applyBody = sent;
    await route.continue();
  });

  await page.getByRole('button', { name: 'Make these changes' }).click();
  await page.waitForTimeout(1000);
  await page.unroute('**/v1/products/import');

  applyBody && applyBody.rows[0].previewed && applyBody.rows[0].previewed.stockQuantity === '2'
    ? pass('applying sends back the quantity each row was previewed against')
    : fail('the apply sent ' + JSON.stringify(applyBody && applyBody.rows));

  const afterSale = (await page.textContent('.kzsm-modal').catch(() => '')) || '';
  afterSale.includes('changed after the preview')
    ? pass('a row whose stock moved after the preview is left alone, and the answer stays on screen to say so')
    : fail('after applying the screen said ' + JSON.stringify(afterSale.slice(0, 200)));

  const runner = await page.request.get(BASE + '/wp-json/kanzoo-store-manager/v1/inventory?search=WS-0101');
  const runnerStock = ((await runner.json()).data[0] || {}).stock || {};
  runnerStock.quantity === '1' ? pass('the sale stands') : fail('the stock is now ' + JSON.stringify(runnerStock.quantity));

  const closeAnswer = page.getByRole('button', { name: 'Close' });

  if (await closeAnswer.count()) {
    await closeAnswer.click();
    await page.waitForTimeout(400);
    (await page.$('.kzsm-modal')) === null ? pass('Close dismisses the answer') : fail('the dialog stayed open');
  } else {
    fail('there was no Close button on the answer');
  }

  // ---- A file that cannot be used says so ----
  const noSku = path.join('/tmp', 'kzsm-no-sku.csv');
  fs.writeFileSync(noSku, 'name,regularPrice\nSomething,9.50\n');

  await page.setInputFiles('#kzsm-import-file', noSku);
  await page.waitForTimeout(800);

  const toast = (await page.textContent('.kzsm-toasts').catch(() => '')) || '';
  toast.includes('column called sku')
    ? pass('a file with no product codes says what it is missing') : fail('the message was ' + JSON.stringify(toast));

  consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + JSON.stringify(consoleErrors.slice(0, 4)));

  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
