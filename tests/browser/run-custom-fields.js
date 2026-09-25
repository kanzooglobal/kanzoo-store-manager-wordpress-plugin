// Browser checks for custom fields: the kinds a store's own fields come in,
// on products and on variations. Throwaway harness, not plugin code.
//
// Each part installs the fields it needs through the mock, so the shared
// fixture the other suites rely on is untouched.
const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const API = BASE + '/wp-json/kanzoo-store-manager/v1/';
const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  const consoleErrors = [];

  page.on('console', (m) => {
    const text = m.text();
    // A refused save is an HTTP error the browser reports on its own.
    if (m.type() === 'error' && !/Failed to load resource: the server responded with a status of [45]\d\d/.test(text)) {
      consoleErrors.push(text);
    }
  });
  page.on('pageerror', (e) => consoleErrors.push('pageerror: ' + e.message));

  const install = async (fixture) => {
    await page.request.post(API + '__reset');
    await page.request.post(API + '__fixture/custom-fields', { data: fixture });
  };

  // Collect the bodies of the writes a step makes.
  const capture = (pattern) => {
    const bodies = [];
    const listener = (request) => {
      if (['PATCH', 'POST'].includes(request.method()) && pattern.test(request.url())) {
        const raw = request.postDataBuffer() ? request.postDataBuffer().toString('utf8') : '';
        try { bodies.push(JSON.parse(raw || '{}')); } catch (e) { bodies.push({ raw }); }
      }
    };
    page.on('request', listener);
    return { bodies, stop: () => page.off('request', listener) };
  };

  // ---- Variations each keep their own custom fields ----
  await install({
    fields: [
      { key: 'gift_wrap', label: 'Gift wrapped', type: 'toggle', scope: 'variation' },
      { key: 'finish_note', label: 'Finish note', type: 'text', scope: 'variation' },
    ],
    values: { 9001: { gift_wrap: false, finish_note: 'Satin' }, 9002: { gift_wrap: false, finish_note: 'Gloss' } },
  });

  await page.goto(BASE + '/manage/products/103/variations/', { waitUntil: 'networkidle' });
  await page.waitForSelector('label.kzsm-toggle:has-text("Gift wrapped")', { state: 'attached', timeout: 6000 });

  // Each variation is a row holding its own fields; the rows are found by
  // what they contain rather than by id, since ids are what is under test.
  const rows = page.locator('.kzsm-variation:has(.kzsm-savebar--inline)');
  const wrapIn = (row) => rows.nth(row).locator('label.kzsm-toggle:has-text("Gift wrapped") input');
  // A row's form stays folded until the row is opened, as a person would.
  const openRow = async (list, row) => {
    const summary = list.nth(row).locator('.kzsm-variation__summary');
    if ((await summary.getAttribute('aria-expanded')) !== 'true') await summary.click();
  };
  await openRow(rows, 1);

  const ids = await page.$$eval('[id]', (nodes) => nodes.map((node) => node.id).filter((id) => /gift_wrap|finish_note/.test(id)));
  const repeated = ids.filter((id, index) => ids.indexOf(id) !== index);
  (await rows.count()) === 2 && repeated.length === 0
    ? pass('no two custom field controls on the variations screen share an id') : fail('repeated ids: ' + JSON.stringify(repeated));

  // The toggle's own box is invisible, so a person clicks its label.
  await rows.nth(1).locator('label.kzsm-toggle:has-text("Gift wrapped")').click();
  const first = await wrapIn(0).isChecked();
  const second = await wrapIn(1).isChecked();
  !first && second ? pass('clicking the second variation’s switch changes the second variation only') : fail(`first=${first} second=${second}`);

  const rowStates = await page.$$eval('.kzsm-savebar--inline .kzsm-savebar__state', (nodes) => nodes.map((node) => node.textContent.trim()));
  rowStates[0] === 'All changes saved' && rowStates[1] === 'Unsaved changes'
    ? pass('only the variation that was changed has unsaved changes') : fail('row states were ' + JSON.stringify(rowStates));

  await rows.nth(1).locator('label:has-text("Finish note")').click();
  const focusedInSecond = await rows.nth(1).locator('input[name="finish_note"]').evaluate((node) => node === document.activeElement);
  focusedInSecond ? pass('a text field’s label leads to that variation’s own box') : fail('the label led somewhere else');

  const variationWrites = capture(/variations\/\d+$/);
  const saveSecond = rows.nth(1).locator('.kzsm-savebar--inline button:has-text("Save changes")');
  if (await saveSecond.isEnabled()) {
    await saveSecond.click();
    await page.waitForTimeout(500);
  }
  variationWrites.stop();
  const variationBody = variationWrites.bodies[0] || {};
  variationWrites.bodies.length === 1 && variationBody.customFields && variationBody.customFields.gift_wrap === true
    ? pass('the change is saved to the variation it was made on') : fail('variation writes: ' + JSON.stringify(variationWrites.bodies));

  const stored = await (await page.request.get(API + 'products/103/variations')).json();
  const wrap = Object.fromEntries(stored.data.map((v) => [v.id, v.customFieldValues.gift_wrap]));
  wrap[9001] === false && wrap[9002] === true ? pass('the other variation keeps what it had') : fail('stored: ' + JSON.stringify(wrap));

  // ---- A field shown only when another has a certain value ----
  const WHEN_WARRANTY = [[{ field: 'has_warranty', operator: '==', value: '1' }]];
  await install({
    fields: [
      { key: 'has_warranty', label: 'Has warranty', type: 'toggle' },
      { key: 'warranty_years', label: 'Warranty years', type: 'number', required: true, conditional: WHEN_WARRANTY },
      { key: 'has_warranty_v', label: 'Warranty on this one', type: 'toggle', scope: 'variation' },
      { key: 'warranty_note', label: 'Warranty note', type: 'text', scope: 'variation', conditional: [[{ field: 'has_warranty_v', operator: '==', value: '1' }]] },
    ],
    values: { 100: { has_warranty: false, warranty_years: '3' } },
  });

  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-cf-has_warranty', { state: 'attached', timeout: 6000 });
  const yearsShown = () => page.isVisible('#kzsm-cf-warranty_years');

  !(await yearsShown()) ? pass('a field whose condition does not hold is hidden') : fail('warranty years showed with the warranty switched off');

  await page.click('label[for="kzsm-cf-has_warranty"]');
  (await yearsShown()) ? pass('it appears as soon as the value it depends on changes') : fail('warranty years stayed hidden');

  if (await yearsShown()) await page.fill('#kzsm-cf-warranty_years', '5');
  let productWrites = capture(/products\/100$/);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(600);
  productWrites.stop();
  const shownBody = (productWrites.bodies[0] || {}).customFields || {};
  shownBody.has_warranty === true && shownBody.warranty_years === '5'
    ? pass('a field that is showing is saved like any other') : fail('save body was ' + JSON.stringify(productWrites.bodies));

  await page.click('label[for="kzsm-cf-has_warranty"]');
  !(await yearsShown()) ? pass('switching the warranty off hides it again') : fail('warranty years still showed');
  await page.evaluate(() => {
    // Change the hidden box the way leftover typing would, to prove it is not sent.
    const box = document.querySelector('#kzsm-cf-warranty_years');
    box.value = '';
    box.dispatchEvent(new Event('input', { bubbles: true }));
  });
  productWrites = capture(/products\/100$/);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(600);
  productWrites.stop();
  const hiddenBody = (productWrites.bodies[0] || {}).customFields || {};
  hiddenBody.has_warranty === false && !('warranty_years' in hiddenBody)
    ? pass('a hidden field is not sent, even after its box was changed') : fail('save body was ' + JSON.stringify(productWrites.bodies));
  const kept = (await (await page.request.get(API + 'products/100')).json()).data.customFieldValues.warranty_years;
  kept === '5' ? pass('what a hidden field holds is kept') : fail('warranty years became ' + JSON.stringify(kept));
  (await page.textContent('.kzsm-savebar__state')).includes('All changes saved')
    ? pass('a hidden field’s change does not leave the product unsaved') : fail('save state was ' + JSON.stringify(await page.textContent('.kzsm-savebar__state')));

  // A required field that is hidden is not asked for on a new product.
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  !(await yearsShown()) ? pass('a new product starts with the dependent field hidden') : fail('warranty years showed on a new product');
  await page.fill('#kzsm-name', 'Oak stool');
  const creates = capture(/products$/);
  await page.click('.kzsm-savebar .kzsm-button--secondary');
  await page.waitForTimeout(800);
  creates.stop();
  const createBody = (creates.bodies[0] || {}).customFields || {};
  !('warranty_years' in createBody) && /\/products\/\d+\/?$/.test(page.url())
    ? pass('a required field that is hidden is neither sent nor asked for') : fail(`create body ${JSON.stringify(creates.bodies)} left at ${page.url()}`);

  // Each variation follows its own switch.
  await page.goto(BASE + '/manage/products/103/variations/', { waitUntil: 'networkidle' });
  await page.waitForSelector('label.kzsm-toggle:has-text("Warranty on this one")', { state: 'attached', timeout: 6000 });
  const variationRows = page.locator('.kzsm-variation:has(.kzsm-savebar--inline)');
  const noteShown = (row) => variationRows.nth(row).locator('input[name="warranty_note"]').isVisible();
  await openRow(variationRows, 1);
  await variationRows.nth(1).locator('label.kzsm-toggle:has-text("Warranty on this one")').click();
  // The first row is opened too (the changed second one stays open), so its
  // note is hidden by its own switch rather than by a folded row.
  await openRow(variationRows, 0);
  const firstOpen = await variationRows.nth(0).locator('label.kzsm-toggle:has-text("Warranty on this one")').isVisible();
  firstOpen && !(await noteShown(0)) && (await noteShown(1))
    ? pass('on the variations screen each row shows its own dependent field') : fail(`first open=${firstOpen} first shown=${await noteShown(0)} second shown=${await noteShown(1)}`);

  // Typed into, then hidden again: the only change is to a field nobody can
  // see, so there is nothing to save.
  if (await noteShown(1)) await variationRows.nth(1).locator('input[name="warranty_note"]').fill('Two years on the glaze');
  await variationRows.nth(1).locator('label.kzsm-toggle:has-text("Warranty on this one")').click();
  const secondState = (await variationRows.nth(1).locator('.kzsm-savebar__state').textContent()).trim();
  const secondSave = await variationRows.nth(1).locator('.kzsm-savebar--inline button:has-text("Save changes")').isEnabled();
  secondState === 'All changes saved' && !secondSave
    ? pass('a variation does not count, or send, a field its switch has hidden') : fail(`row said ${JSON.stringify(secondState)}, save enabled=${secondSave}`);

  // ---- A chain of conditions reads a hidden field as stored ----
  // The server reads a field it will not be sent at its stored value. The
  // screen has to read it the same way, or it shows a field the save skips.
  await install({
    fields: [
      { key: 'has_warranty', label: 'Has warranty', type: 'toggle' },
      { key: 'warranty_type', label: 'Warranty type', type: 'select', options: [{ value: 'standard', label: 'Standard' }, { value: 'extended', label: 'Extended' }],
        conditional: [[{ field: 'has_warranty', operator: '==', value: '1' }]] },
      { key: 'extended_years', label: 'Extra years', type: 'number', conditional: [[{ field: 'warranty_type', operator: '==', value: 'extended' }]] },
    ],
    values: { 100: { has_warranty: true, warranty_type: 'standard', extended_years: '' } },
  });
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-cf-has_warranty', { state: 'attached', timeout: 6000 });
  await page.selectOption('#kzsm-cf-warranty_type', 'extended');
  (await page.isVisible('#kzsm-cf-extended_years')) ? pass('choosing the extended warranty shows the extra years') : fail('extra years stayed hidden');
  await page.fill('#kzsm-cf-extended_years', '5');
  await page.click('label[for="kzsm-cf-has_warranty"]');
  !(await page.isVisible('#kzsm-cf-warranty_type')) && !(await page.isVisible('#kzsm-cf-extended_years'))
    ? pass('switching the warranty off hides the type and what depends on it') : fail('a field depending on a hidden one still showed');
  const chainWrites = capture(/products\/100$/);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(600);
  chainWrites.stop();
  const chainBody = (chainWrites.bodies[0] || {}).customFields || {};
  chainBody.has_warranty === false && !('warranty_type' in chainBody) && !('extended_years' in chainBody)
    ? pass('neither hidden field is sent') : fail('save body was ' + JSON.stringify(chainWrites.bodies));

  // ---- Every kind of field shows what it holds ----
  const PHOTO = { id: 901, url: '/plugin/assets/images/placeholder.svg', preview: '/plugin/assets/images/placeholder.svg', alt: 'Mug', title: 'Mug', filename: 'mug.jpg', mime: 'image/jpeg' };
  await install({
    fields: [
      { key: 'finish', label: 'Finish', type: 'select', options: [{ value: 'matte', label: 'Matte' }, { value: 'gloss', label: 'Gloss' }] },
      { key: 'rooms', label: 'Rooms', type: 'checkbox_group', options: [{ value: 'kitchen', label: 'Kitchen' }, { value: 'living', label: 'Living room' }] },
      { key: 'mystery', label: 'Something new', type: 'hologram' },
      { key: 'story', label: 'The story', type: 'richtext' },
      { key: 'opens', label: 'Opens at', type: 'text', validation: { format: 'time', pattern: '^([01][0-9]|2[0-3]):[0-5][0-9](:[0-5][0-9])?$', message: 'Please enter a time as hours and minutes, such as 14:30.' } },
      { key: 'glaze', label: 'Glaze colour', type: 'text', validation: { format: 'color', pattern: '^#([0-9A-Fa-f]{3}){1,2}$', message: 'Please enter a colour as a code such as #336699.' } },
      { key: 'label_photo', label: 'Label photo', type: 'image' },
    ],
    values: { 100: { finish: 'satin', rooms: ['kitchen', 'attic'], mystery: 'keep me', story: '<p>Thrown <strong>by hand</strong>.</p>', opens: '14:30:00', glaze: '#369', label_photo: 901 } },
    media: { 100: { label_photo: PHOTO } },
  });

  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-cf-finish', { timeout: 6000 });

  const finishValue = await page.inputValue('#kzsm-cf-finish');
  const finishLabel = await page.$eval('#kzsm-cf-finish', (node) => (node.selectedIndex >= 0 ? node.options[node.selectedIndex].textContent.trim() : ''));
  finishValue === 'satin' && finishLabel === 'satin (no longer offered)'
    ? pass('a choice taken off the list is still shown, and said to be no longer offered') : fail(`finish showed ${finishValue} / ${finishLabel}`);

  const roomBoxes = await page.$$eval('[role="group"][aria-label="Rooms"] label', (nodes) => nodes.map((node) => [node.textContent.trim(), node.querySelector('input').checked]));
  JSON.stringify(roomBoxes) === JSON.stringify([['Kitchen', true], ['Living room', false], ['attic (no longer offered)', true]])
    ? pass('a ticked choice taken off the list is shown ticked, so it can be unticked') : fail('rooms showed ' + JSON.stringify(roomBoxes));

  (await page.$('[name="mystery"]')) === null && (await page.textContent('body')).includes('This can only be changed in the WordPress admin.')
    ? pass('a kind of field the screen cannot draw is shown as not editable here') : fail('the unknown field was drawn as a control, or not explained');

  (await page.$('#kzsm-cf-story[contenteditable="true"]')) && (await page.$('.kzsm-field:has(#kzsm-cf-story) .kzsm-richtext__toolbar'))
    ? pass('a formatted text field gets the formatting editor') : fail('the formatted field was a plain box');

  const opens = await page.$eval('#kzsm-cf-opens', (node) => [node.type, node.value]);
  opens[0] === 'time' && opens[1].startsWith('14:30') ? pass('a time is shown in a time box, holding its stored time') : fail('opens was ' + JSON.stringify(opens));

  const chooser = await page.$('.kzsm-field:has(#kzsm-cf-glaze) input[type="color"]');
  const chooserValue = chooser ? await chooser.inputValue() : '';
  (await page.inputValue('#kzsm-cf-glaze')) === '#369' && chooserValue === '#336699'
    ? pass('a colour keeps its code in the box, with a colour chooser beside it') : fail(`glaze box ${await page.inputValue('#kzsm-cf-glaze')} chooser ${chooserValue}`);

  // Untick the retired choice, pick a colour and take the photo away.
  const retired = page.locator('[role="group"][aria-label="Rooms"] label:has-text("attic (no longer offered)")');
  if (await retired.count()) await retired.click();
  if (chooser) await chooser.evaluate((node) => { node.value = '#aa0000'; node.dispatchEvent(new Event('input', { bubbles: true })); });
  await page.click('.kzsm-field:has-text("Label photo") button[aria-label="Remove photo"], .kzsm-field:has-text("Label photo") button:has-text("Remove photo")');
  await page.locator('#kzsm-cf-story').click();
  await page.keyboard.press('End');
  await page.keyboard.type(' Fired twice.');

  const kindsWrites = capture(/products\/100$/);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(700);
  kindsWrites.stop();
  const kinds = (kindsWrites.bodies[0] || {}).customFields || {};
  JSON.stringify(kinds.rooms) === JSON.stringify(['kitchen']) ? pass('unticking a retired choice saves the list without it') : fail('rooms sent ' + JSON.stringify(kinds.rooms));
  kinds.glaze === '#aa0000' ? pass('the colour chooser writes a code the field stores') : fail('glaze sent ' + JSON.stringify(kinds.glaze));
  kinds.label_photo === '' ? pass('removing a photo sends no photo, not a photo numbered 0') : fail('label photo sent ' + JSON.stringify(kinds.label_photo));
  typeof kinds.story === 'string' && kinds.story.includes('<strong>by hand</strong>') && kinds.story.includes('Fired twice.')
    ? pass('formatted text is sent with its formatting') : fail('story sent ' + JSON.stringify(kinds.story));
  !('mystery' in kinds) && !('finish' in kinds) && !('opens' in kinds)
    ? pass('fields nobody changed, and fields that cannot be edited here, are not sent') : fail('sent ' + JSON.stringify(Object.keys(kinds)));
  (await page.textContent('.kzsm-savebar__state')).includes('All changes saved')
    ? pass('the save goes through') : fail('save state was ' + JSON.stringify(await page.textContent('.kzsm-savebar__state')));

  // A new product sends every field it can draw, and none it cannot.
  await page.goto(BASE + '/manage/products/new/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-name', { timeout: 6000 });
  await page.fill('#kzsm-name', 'Glazed jug');
  const newWrites = capture(/products$/);
  await page.click('.kzsm-savebar .kzsm-button--secondary');
  await page.waitForTimeout(800);
  newWrites.stop();
  const newFields = (newWrites.bodies[0] || {}).customFields || {};
  'finish' in newFields && !('mystery' in newFields)
    ? pass('a new product never sends a field the screen could not draw') : fail('create sent ' + JSON.stringify(Object.keys(newFields)));

  // ---- A gallery can be put in order, and says when a photo has gone ----
  const library = (await (await page.request.get(API + 'media?per_page=24')).json()).data;
  const byId = (id) => library.find((photo) => photo.id === id);
  await install({
    fields: [{ key: 'process', label: 'How it is made', type: 'gallery' }],
    values: { 100: { process: [900, 901, 999] } },
    media: { 100: { process: [byId(900), byId(901), { id: 999, missing: true }] } },
  });

  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('#kzsm-cf-process', { timeout: 6000 });
  const tiles = page.locator('#kzsm-cf-process .kzsm-photo-grid__item');

  (await tiles.count()) === 3 && (await tiles.nth(2).textContent()).includes('no longer in your library')
    ? pass('a photo the library no longer has keeps its place, and says it has gone') : fail(`tiles=${await tiles.count()}`);
  const galleryButton = (label) => page.locator(`#kzsm-cf-process button[aria-label="${label}"]`);
  const pressIfThere = async (label) => { if (await galleryButton(label).count()) await galleryButton(label).click(); };
  (await galleryButton('Move photo 1 earlier').count()) && (await galleryButton('Move photo 3 later').count())
    && (await galleryButton('Move photo 1 earlier').isDisabled()) && (await galleryButton('Move photo 3 later').isDisabled())
    ? pass('the first photo cannot move earlier, nor the last later') : fail('the end photos could still move outwards');

  await pressIfThere('Move photo 2 earlier');
  let galleryWrites = capture(/products\/100$/);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(600);
  galleryWrites.stop();
  JSON.stringify(((galleryWrites.bodies[0] || {}).customFields || {}).process) === JSON.stringify([901, 900, 999])
    ? pass('moving a photo earlier changes the order that is saved, keeping the missing one') : fail('gallery sent ' + JSON.stringify(galleryWrites.bodies));
  const galleryError = await page.$eval('#kzsm-cf-process', (node) => {
    const error = node.querySelector('.kzsm-error');
    return error && !error.hidden ? error.textContent.trim() : '';
  });
  galleryError.includes('no longer in your library') ? pass('saving with a missing photo explains what to do on the field') : fail('field error was ' + JSON.stringify(galleryError));

  await pressIfThere('Remove photo 3');
  galleryWrites = capture(/products\/100$/);
  await page.click('.kzsm-savebar .kzsm-button--primary');
  await page.waitForTimeout(600);
  galleryWrites.stop();
  JSON.stringify(((galleryWrites.bodies[0] || {}).customFields || {}).process) === JSON.stringify([901, 900])
    && (await page.textContent('.kzsm-savebar__state')).includes('All changes saved')
    ? pass('once the missing photo is removed, the new order saves') : fail('gallery sent ' + JSON.stringify(galleryWrites.bodies));

  // The product's own gallery uses the same counted labels.
  const ownLabels = await page.$$eval('.kzsm-media-editor__gallery .kzsm-photo-grid button[aria-label]', (nodes) => nodes.map((node) => node.getAttribute('aria-label')));
  ownLabels.length > 0 && ownLabels.every((label) => !label.includes('%')) && ownLabels.includes('Move photo 1 later')
    ? pass('photo buttons say which photo they move') : fail('labels were ' + JSON.stringify(ownLabels));

  // ---- A file field takes a file, and shows it as one ----
  await install({
    fields: [{ key: 'care_sheet', label: 'Care sheet', type: 'file', validation: { mimeTypes: ['pdf'], maxSize: 2097152 } }],
    values: { 100: { care_sheet: '' } },
  });

  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-label:text-is("Care sheet")', { timeout: 6000 });
  const fileField = page.locator('.kzsm-field', { has: page.locator('.kzsm-label:text-is("Care sheet")') }).first();
  const fileInput = fileField.locator('input[type="file"]');
  const fileError = () => fileField.locator('.kzsm-error').evaluate((node) => (node.hidden ? '' : node.textContent.trim()));

  (await fileField.locator('input[type="text"], input[type="number"]').count()) === 0
    && (await fileField.textContent()).includes('No file chosen yet') && (await fileField.textContent()).includes('Takes PDF files.')
    ? pass('a file field is not a box for a number, and says what it takes') : fail('file field was ' + (await fileField.textContent()));
  if ((await fileInput.count()) === 0) {
    fail('the file field has no file chooser, so nothing else about it can be checked');
  } else {
    (await fileInput.getAttribute('accept')) === '.pdf' ? pass('the file chooser offers the kinds the field takes') : fail('accept was ' + (await fileInput.getAttribute('accept')));

    const pdf = (name, size = 2000) => ({ name, mimeType: 'application/pdf', buffer: Buffer.alloc(size, 'a') });
    await fileInput.setInputFiles(pdf('care.pdf'));
    await page.waitForTimeout(600);
    const asked = ((await (await page.request.get(API + '__fixture/uploads')).json()).data || [])[0] || {};
    asked.kind === 'file' && asked.types === 'pdf' && asked.maxSize === '2097152' && asked.filename === 'care.pdf'
      ? pass('an upload for a file field asks for a file, of the kinds and size the field takes') : fail('upload asked for ' + JSON.stringify(asked));
    const shown = await fileField.textContent();
    shown.includes('care.pdf') && shown.includes('PDF file') && (await fileField.locator('a[href$="care.pdf"]').count()) === 1
      ? pass('an uploaded file is shown by name and kind, with a link to open it') : fail('after upload the field showed ' + shown);

    let fileWrites = capture(/products\/100$/);
    await page.click('.kzsm-savebar .kzsm-button--primary');
    await page.waitForTimeout(600);
    fileWrites.stop();
    const firstId = ((fileWrites.bodies[0] || {}).customFields || {}).care_sheet;
    typeof firstId === 'number' && firstId > 0 ? pass('the file is saved to the field by its id') : fail('save sent ' + JSON.stringify(fileWrites.bodies));

    // Something that could run is refused, and what was there stays.
    await fileInput.setInputFiles({ name: 'shell.php', mimeType: 'application/x-php', buffer: Buffer.from('<?php echo 1;') });
    await page.waitForTimeout(600);
    (await fileError()).includes('cannot be added here') && (await fileField.textContent()).includes('care.pdf')
      ? pass('a file of a kind the field does not take is refused, saying so, and the file stays') : fail('error was ' + JSON.stringify(await fileError()));

    await fileInput.setInputFiles(pdf('huge.pdf', 3 * 1024 * 1024));
    await page.waitForTimeout(600);
    (await fileError()).includes('too large') ? pass('a file too large says it is too large') : fail('error was ' + JSON.stringify(await fileError()));

    // A web server can refuse a large upload before the store sees it, with a
    // page of its own. That is still a file too large, not "something went wrong".
    await page.route('**/v1/media', (route) => (route.request().method() === 'POST'
      ? route.fulfill({ status: 413, contentType: 'text/html', body: '<html><body><h1>413 Request Entity Too Large</h1></body></html>' })
      : route.continue()));
    await fileInput.setInputFiles(pdf('scan.pdf'));
    await page.waitForTimeout(600);
    await page.unroute('**/v1/media');
    (await fileError()).includes('too large for this store') && (await fileField.textContent()).includes('care.pdf')
      ? pass('a file the web server refuses as too large says so, and the file stays') : fail('error was ' + JSON.stringify(await fileError()));

    // Replaced, then removed.
    await fileInput.setInputFiles(pdf('care-v2.pdf'));
    await page.waitForTimeout(600);
    (await fileField.textContent()).includes('care-v2.pdf') && (await fileError()) === ''
      ? pass('a file can be replaced, and the error goes') : fail('after replacing the field showed ' + (await fileField.textContent()));
    await fileField.locator('button:has-text("Remove file")').click();
    fileWrites = capture(/products\/100$/);
    await page.click('.kzsm-savebar .kzsm-button--primary');
    await page.waitForTimeout(600);
    fileWrites.stop();
    ((fileWrites.bodies[0] || {}).customFields || {}).care_sheet === ''
      ? pass('removing the file saves the field empty') : fail('save sent ' + JSON.stringify(fileWrites.bodies));

    // Chosen from the files already in the library.
    await fileField.locator('button:has-text("Choose from your files")').click();
    await page.waitForSelector('[role="dialog"] [role="option"]', { timeout: 4000 });
    const offered = await page.$$eval('[role="dialog"] [role="option"]', (nodes) => nodes.map((node) => node.textContent));
    offered.some((text) => text.includes('care-guide.pdf')) && !offered.some((text) => text.includes('warranty.docx'))
      ? pass('choosing from the library lists the files the field takes') : fail('offered ' + JSON.stringify(offered));
    await page.click('[role="dialog"] [role="option"]:has-text("care-guide.pdf")');
    await page.click('[role="dialog"] button:has-text("Use this file")');
    await page.waitForTimeout(300);
    (await fileField.textContent()).includes('care-guide.pdf') ? pass('a file from the library can be chosen') : fail('after choosing the field showed ' + (await fileField.textContent()));
  }

  // ---- A photo can be described only by somebody who may change it ----
  await page.request.post(API + '__reset');
  const describe = () => page.locator('.kzsm-photo__actions button:has-text("Describe this photo")').count();
  await page.goto(BASE + '/manage/products/100/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-photo__actions', { timeout: 6000 });
  (await describe()) === 1 ? pass('a photo the person may change can be described') : fail('no describe button on a photo they may change');
  await page.goto(BASE + '/manage/products/103/', { waitUntil: 'networkidle' });
  await page.waitForSelector('.kzsm-photo__actions', { timeout: 6000 });
  (await describe()) === 0 && (await page.locator('.kzsm-photo__actions button:has-text("Replace photo")').count()) === 1
    ? pass('a photo somebody else uploaded is not offered for describing, though it can still be replaced') : fail('the describe button was offered on a photo the person may not change');

  return finish();

  async function finish() {
    consoleErrors.length === 0 ? pass('no console errors') : fail('console errors: ' + consoleErrors.join(' | '));

    await browser.close();

    let failed = 0;
    for (const [status, message] of results) {
      console.log(status, message);
      if (status === 'FAIL') failed++;
    }
    console.log(`\n${results.length - failed}/${results.length} checks passed`);
    process.exit(failed ? 1 : 0);
  }
})();
