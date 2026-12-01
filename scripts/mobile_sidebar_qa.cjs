/* Run against the isolated SQLite QA server; no business records are changed. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

const base = process.env.QA_URL || 'http://127.0.0.1:8010';
const baseline = process.argv.includes('--baseline');
const output = path.resolve(__dirname, '../docs/verification/mobile-sidebar-20261007');

async function run() {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [];
  const errors = [];
  let auth;
  try {
    for (const scenario of baseline ? [{ width: 390, touch: false }] : [
      { width: 390, touch: false },
      { width: 390, touch: true },
      { width: 1023, touch: false, keyboard: true },
      { width: 1024, touch: false },
      { width: 1440, touch: false },
    ]) {
      const mobile = scenario.width < 1024;
      const context = await browser.newContext({
        storageState: auth, viewport: { width: scenario.width, height: 844 },
        hasTouch: scenario.touch, isMobile: scenario.touch,
      });
      const page = await context.newPage();
      page.setDefaultTimeout(15000);
      page.on('pageerror', error => errors.push(error.message));
      await page.goto(`${base}/admin`);
      if (!auth) {
        await page.getByLabel('Alamat email').fill(process.env.QA_EMAIL || 'admin@laundryaku.test');
        await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
        await page.getByRole('button', { name: 'Masuk', exact: true }).click();
        await page.waitForURL(`${base}/admin`);
        auth = { cookies: (await context.storageState()).cookies, origins: [] };
      }
      await page.getByRole('heading', { name: 'Dasbor', exact: true }).waitFor();
      const links = await page.locator('aside a.fi-sidebar-item-button').evaluateAll(elements =>
        elements.map(el => ({ label: el.textContent.trim(), href: el.href })));
      assert.ok(links.length >= 9);
      let documents = 0;
      page.on('request', request => {
        if (request.isNavigationRequest() && request.frame() === page.mainFrame()) documents++;
      });
      const destinations = [...links.filter(link => !link.href.endsWith('/admin')), ...links.filter(link => link.href.endsWith('/admin'))];
      for (const warm of baseline ? [true] : [false, true]) {
        // Reload to discard prefetched responses before each round.
        await page.reload();
        await page.getByRole('heading', { name: 'Dasbor', exact: true }).waitFor();
        for (const destination of baseline ? destinations.slice(0, 1) : destinations) {
          await page.mouse.move(scenario.width - 5, 5);
          if (mobile && await page.locator('.fi-topbar-open-sidebar-btn').isVisible()) {
            await page.locator('.fi-topbar-open-sidebar-btn').click();
          }
          const link = page.locator('aside').getByRole('link', { name: destination.label, exact: true });
          if (warm) {
            const responsePromise = page.waitForResponse(response => response.url() === destination.href && response.request().resourceType() === 'fetch');
            await link.hover();
            const response = await responsePromise;
            assert.equal(response.status(), 200);
            await response.finished();
            await page.mouse.move(scenario.width - 5, 5);
          }
          const previousDocuments = documents;
          if (scenario.keyboard) {
            await link.focus();
            await link.press('Enter');
          } else if (scenario.touch) {
            await link.tap();
          } else {
            await link.click();
          }
          await page.waitForURL(destination.href);
          await page.waitForFunction(() => document.querySelector('.fi-header-heading')?.textContent.trim());
          const isOpen = await page.evaluate(() => Alpine.store('sidebar').isOpen);
          results.push({ ...scenario, warm, page: destination.label, sidebar_open: isOpen, passed: isOpen === !mobile });
          console.log(JSON.stringify(results.at(-1)));
          assert.equal(isOpen, !mobile, `Sidebar state after ${destination.label}, width ${scenario.width}, warm ${warm}`);
          if (mobile) await page.locator('.fi-sidebar-close-overlay').waitFor({ state: 'hidden' });
          assert.equal(documents, previousDocuments, 'Sidebar navigation must remain SPA');
        }
      }
      if (mobile && !baseline) {
        await page.locator('.fi-topbar-open-sidebar-btn').click();
        await page.locator('aside').getByRole('link', { name: 'Dasbor', exact: true }).click();
        await page.waitForFunction(() => !Alpine.store('sidebar').isOpen);
        results.push({ ...scenario, check: 'current page closes sidebar', passed: true });
      }
      await context.close();
    }
    assert.deepEqual(errors, []);
  } finally {
    await fs.mkdir(output, { recursive: true });
    await fs.writeFile(path.join(output, baseline ? 'before.json' : 'after.json'), JSON.stringify({ results, errors }, null, 2));
    await browser.close();
  }
}

run().catch(error => { console.error(error.stack); process.exitCode = 1; });
