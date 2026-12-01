/* Read-only UI checks against the local app; uses existing QA login credentials. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

async function run() {
  const ordersOnly = process.argv.includes('--orders-only');
  const output = path.resolve(__dirname, '../docs/verification/breadcrumb-dashboard-20261007');
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [];
  let authState;
  const errors = [];
  try {
    for (const scenario of [
      { name: 'desktop-dark', width: 1440, height: 980, theme: 'dark' },
      { name: 'mobile-dark', width: 390, height: 844, theme: 'dark' },
      { name: 'desktop-light', width: 1440, height: 980, theme: 'light' },
    ]) {
      const context = await browser.newContext({
        storageState: authState,
        colorScheme: scenario.theme,
        viewport: { width: scenario.width, height: scenario.height },
      });
      await context.addInitScript(theme => localStorage.setItem('theme', theme), scenario.theme);
      const page = await context.newPage();
      page.on('pageerror', error => errors.push(error.message));
      page.on('response', response => {
        if (response.url().startsWith('http://127.0.0.1:8000') && response.status() >= 400) {
          errors.push(`HTTP ${response.status()} ${new URL(response.url()).pathname}`);
        }
      });
      if (!authState) {
        await page.goto('http://127.0.0.1:8000/admin/login');
        await page.getByLabel('Alamat email').fill(process.env.QA_EMAIL || 'admin@laundryaku.test');
        await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
        await page.getByRole('button', { name: 'Masuk', exact: true }).click();
        await page.waitForURL('**/admin', { timeout: 15000 });
        authState = { cookies: (await context.storageState()).cookies, origins: [] };
      } else {
        await page.goto('http://127.0.0.1:8000/admin');
      }

      await page.getByText('Ringkasan Hari Ini', { exact: true }).waitFor();
      const navigation = await page.locator('aside a').evaluateAll(links => links.map(link => ({
        label: link.textContent.trim(), href: link.href,
      })));
      const quickActions = await page.locator('.fi-main a').evaluateAll(links => links
        .filter(link => ['Tambah order laundry', 'Buka data order', 'Pantau mesin laundry', 'Tambah promo', 'Tambah FAQ chatbot'].some(label => link.textContent.includes(label)))
        .map(link => ({ label: link.textContent.trim(), href: link.href })));
      assert.equal(quickActions.length, 5, 'Owner quick actions must all remain available');
      await page.screenshot({ path: path.join(output, `dashboard-${scenario.name}.png`), fullPage: false });
      results.push({ scenario: scenario.name, page: 'Dasbor', quick_actions: quickActions.length, passed: true });

      for (const [label, heading] of [
        ['Knowledge Base', 'Knowledge Base Chatbot'],
        ['Mesin Laundry', 'Daftar Mesin Laundry'],
        ['Data Order Laundry', 'Data Order Laundry'],
        ['Layanan & Harga', 'Layanan Laundry'],
        ['Biaya Tambahan', 'Biaya Tambahan'],
        ['Promo', 'Promo Laundry'],
        ['Pengaturan Outlet', 'Pengaturan Outlet'],
      ].filter(([label]) => !ordersOnly || label === 'Data Order Laundry')) {
        const target = navigation.filter(link => link.label === label);
        assert.equal(target.length, 1, `Navigation must be unique: ${label}`);
        const response = await page.goto(target[0].href);
        assert.equal(response.status(), 200, label);
        await page.getByRole('heading', { name: heading, exact: true }).waitFor();
        assert.equal(await page.locator('.fi-breadcrumbs').count(), 0, `Breadcrumb must be absent: ${label}`);
        assert.equal(await page.locator('.fi-main table').count(), 1, `Table must remain available: ${label}`);
        const overlay = page.locator('.fi-sidebar-close-overlay');
        if (await overlay.isVisible()) {
          await overlay.click({ position: { x: scenario.width - 20, y: 100 } });
          await overlay.waitFor({ state: 'hidden' });
        }
        // Search triggers a Livewire update while keeping all live records intact.
        const search = page.getByPlaceholder('Cari');
        let searchChecked = false;
        if (await search.count() === 1) {
          await Promise.all([
            page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST'),
            search.fill('QA-BREADCRUMB-NO-MATCH-20261007'),
          ]);
          await page.getByRole('heading', { name: 'Tidak ada data yang ditemukan', exact: true }).waitFor();
          assert.equal(await page.locator('.fi-breadcrumbs').count(), 0, `Breadcrumb after search: ${label}`);
          await Promise.all([
            page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST'),
            search.fill(''),
          ]);
          searchChecked = true;
        }
        await page.screenshot({ path: path.join(output, `${new URL(target[0].href).pathname.split('/').pop()}-${scenario.name}.png`), fullPage: false });
        results.push({ scenario: scenario.name, page: label, status: 200, breadcrumbs: 0, table_present: true, search_checked: searchChecked, passed: true });
        console.log(JSON.stringify(results.at(-1)));
      }
      await context.close();
    }
    assert.deepEqual(errors, [], 'Browser and HTTP errors');
    await fs.writeFile(path.join(output, ordersOnly ? 'orders-results.json' : 'results.json'), JSON.stringify({ checks: results.length, results, errors }, null, 2));
    console.log(JSON.stringify({ checks: results.length, errors, passed: true }));
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error.message); process.exitCode = 1; });
