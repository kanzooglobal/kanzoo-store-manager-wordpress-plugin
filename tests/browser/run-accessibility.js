// Every screen, checked against WCAG with axe, then walked with the keyboard.
// Throwaway harness, not plugin code.
//
// axe is thorough about the things a machine can decide — labels, roles, names,
// contrast, heading order — and silent about the things it cannot, so the
// keyboard walk afterwards covers what it misses: whether a person who never
// touches a mouse can reach everything and always see where they are.
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const BASE = 'http://localhost:' + (process.env.KZSM_PORT || 8765);
const AXE = fs.readFileSync(path.join(__dirname, 'node_modules/axe-core/axe.min.js'), 'utf8');

const results = [];
const pass = (m) => results.push(['ok  ', m]);
const fail = (m) => results.push(['FAIL', m]);

const SCREENS = [
  ['dashboard', '/manage/'],
  ['products', '/manage/products/'],
  // The mock's products are numbered from 100. Until 1.3 these four entries
  // pointed at 1 and 2, so axe was checking the not-found and failure screens
  // and never the editor, the option sets or the variations themselves.
  ['product editor', '/manage/products/100/'],
  ['product with variations', '/manage/products/103/'],
  ['add product', '/manage/products/new/'],
  ['option sets', '/manage/products/103/options/'],
  ['variations', '/manage/products/103/variations/'],
  ['a lone variation, open', '/manage/products/114/variations/'],
  ['product not found', '/manage/products/1/'],
  ['a screen that could not load', '/manage/products/2/options/'],
  ['inventory', '/manage/inventory/'],
  ['orders', '/manage/orders/'],
  ['order', '/manage/orders/5000/'],
  ['customers', '/manage/customers/'],
  ['coupons', '/manage/coupons/'],
  ['coupon editor', '/manage/coupons/7001/'],
  ['add coupon', '/manage/coupons/new/'],
  ['reports', '/manage/reports/'],
  ['account', '/manage/account/'],
  ['not found', '/manage/nowhere/'],
];

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice'];

(async () => {
  const browser = await chromium.launch({ args: ['--no-sandbox', '--disable-dev-shm-usage'] });

  // ---- WCAG, on every screen, in both colour schemes ----
  for (const scheme of ['light', 'dark']) {
    const ctx = await browser.newContext({ colorScheme: scheme, viewport: { width: 1280, height: 950 } });
    const page = await ctx.newPage();
    const broken = [];

    // Start from the fixtures every time. Without this the run inherits
    // whatever the previous suite left behind, and a screen that another suite
    // emptied or broke reports as an accessibility failure here — which is both
    // a false alarm and, worse, order-dependent: the same code passes or fails
    // depending on what ran before it.
    await page.request.post(BASE + '/wp-json/kanzoo-store-manager/v1/__reset');

    for (const [name, url] of SCREENS) {
      await page.goto(BASE + url, { waitUntil: 'networkidle' });
      await page.waitForTimeout(700);
      await page.addScriptTag({ content: AXE });

      const report = await page.evaluate(
        async (tags) => await window.axe.run(document, { runOnly: { type: 'tag', values: tags } }),
        TAGS
      );

      for (const violation of report.violations) {
        const first = violation.nodes[0];
        broken.push(`${name}: ${violation.id} (${violation.nodes.length}) ${first.target.join(' ')} — ${(first.any[0] || first.all[0] || {}).message || violation.help}`);
      }
    }

    broken.length === 0
      ? pass(`no accessibility violations on ${SCREENS.length} screens in ${scheme} mode`)
      : fail(`${scheme} mode: ${broken.slice(0, 6).join(' | ')}${broken.length > 6 ? ` (and ${broken.length - 6} more)` : ''}`);

    await ctx.close();
  }

  // ---- The keyboard ----
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 950 } });
  const page = await ctx.newPage();

  for (const [name, url] of [['dashboard', '/manage/'], ['products', '/manage/products/'], ['add product', '/manage/products/new/'], ['product editor', '/manage/products/100/'], ['variations', '/manage/products/103/variations/'], ['reports', '/manage/reports/']]) {
    await page.goto(BASE + url, { waitUntil: 'networkidle' });
    await page.waitForTimeout(700);

    const walk = [];
    let trapped = false;

    for (let step = 0; step < 120; step += 1) {
      await page.keyboard.press('Tab');

      const stop = await page.evaluate(() => {
        const node = document.activeElement;
        if (!node || node === document.body) return null;

        const style = getComputedStyle(node);
        const box = node.getBoundingClientRect();

        // A form control takes its name from its label, not from what is typed
        // into it, so the name has to be resolved the way a screen reader
        // would rather than read off the element.
        const named = (el) => {
          if (el.getAttribute('aria-label')) return el.getAttribute('aria-label');
          const by = el.getAttribute('aria-labelledby');
          if (by) return by.split(/\s+/).map((id) => (document.getElementById(id) || {}).textContent || '').join(' ');
          if (el.id) {
            const label = document.querySelector(`label[for="${CSS.escape(el.id)}"]`);
            if (label) return label.textContent;
          }
          const wrapping = el.closest('label');
          if (wrapping) return wrapping.textContent;
          return el.getAttribute('title') || el.textContent || '';
        };

        return {
          id: (node.tagName + '.' + (typeof node.className === 'string' ? node.className : '')).slice(0, 60),
          name: named(node).trim().slice(0, 30),
          // A focused control has to be findable: it either draws its own ring,
          // or it is off screen because it is a skip link waiting to be used.
          ring: style.outlineStyle !== 'none' || style.boxShadow !== 'none' || node.classList.contains('kzsm-skip-link'),
          onScreen: box.width > 0 && box.height > 0,
          disabled: node.disabled === true,
        };
      });

      if (!stop) break;

      if (walk.length && walk[0].id === stop.id && walk[0].name === stop.name && step > 3) break;
      if (step === 119) trapped = true;

      walk.push(stop);
    }

    const nameless = walk.filter((s) => s.onScreen && !s.name && !s.disabled);
    const unringed = walk.filter((s) => s.onScreen && !s.ring);

    walk.length > 3 ? pass(`${name} has ${walk.length} keyboard stops`) : fail(`${name} had only ${walk.length} keyboard stops`);
    trapped ? fail(`${name} traps the keyboard`) : pass(`${name} does not trap the keyboard`);
    nameless.length === 0
      ? pass(`${name}: every keyboard stop announces itself`)
      : fail(`${name}: ${nameless.length} stops with no accessible name, e.g. ${nameless[0].id}`);
    unringed.length === 0
      ? pass(`${name}: every keyboard stop shows where focus is`)
      : fail(`${name}: ${unringed.length} stops draw no focus indicator, e.g. ${unringed[0].id}`);
  }

  await ctx.close();
  await browser.close();

  const failures = results.filter((r) => r[0] === 'FAIL');
  results.forEach(([s, m]) => console.log(s + ' ' + m));
  console.log('\n' + (results.length - failures.length) + '/' + results.length + ' checks passed');
  process.exit(failures.length ? 1 : 0);
})();
