// Destructive browser checks are restricted to the dedicated QA SQLite server.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

const baseUrl = 'http://127.0.0.1:8017';
const fixturePath = path.resolve(__dirname, '../.codex-backups/machine-edit-delete-20261007/fixtures.json');
const output = path.resolve(__dirname, '../docs/verification/machine-management-20261007');

function expect(locator) {
  return {
    toBeVisible: () => locator.waitFor({ state: 'visible' }),
    toBeHidden: () => locator.waitFor({ state: 'hidden' }),
    toBeEnabled: async () => {
      await locator.waitFor({ state: 'visible' });
      assert.equal(await locator.isEnabled(), true);
    },
    toBeDisabled: async () => {
      await locator.waitFor({ state: 'visible' });
      assert.equal(await locator.isDisabled(), true);
    },
    toHaveCount: async count => assert.equal(await locator.count(), count),
    toHaveValue: async value => assert.equal(await locator.inputValue(), value),
  };
}

async function run() {
  const fixtures = JSON.parse(await fs.readFile(fixturePath, 'utf8'));
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [];
  try {
    for (const scenario of ['desktop', 'mobile', 'staff']) {
      const mobile = scenario === 'mobile';
      const context = await browser.newContext({
        colorScheme: mobile ? 'light' : 'dark',
        viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 980 },
      });
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      page.on('response', response => {
        if (response.status() >= 500) errors.push(`HTTP ${response.status()} ${new URL(response.url()).pathname}`);
      });
      let stage = 'login';
      const closeSidebar = async () => {
        const overlay = page.locator('.fi-sidebar-close-overlay');
        if (mobile && await overlay.isVisible()) {
          await overlay.click({ position: { x: 370, y: 100 } });
          await expect(overlay).toBeHidden();
        }
      };
      const openMachine = async id => {
        await page.goto(`${baseUrl}/admin/machines/${id}/edit`);
        await expect(page.getByRole('heading', { name: 'Ubah Mesin Laundry', exact: true })).toBeVisible();
        await closeSidebar();
      };
      const checkWidth = async () => {
        const dimensions = await page.evaluate(() => ({ width: document.documentElement.clientWidth, content: document.documentElement.scrollWidth }));
        assert.ok(dimensions.content <= dimensions.width + 1, 'Machine editor must fit the viewport');
      };
      const deleteMachine = async id => {
        await openMachine(id);
        assert.match(await page.getByLabel('Nama Mesin', { exact: false }).inputValue(), /^QA Mesin /, 'Only QA machines may be deleted');
        await expect(page.getByRole('button', { name: 'Hapus', exact: true })).toBeEnabled();
        await page.getByRole('button', { name: 'Hapus', exact: true }).click();
        await expect(page.getByText('Mesin akan dihapus dari daftar dan tidak dapat digunakan untuk order baru. Riwayat proses pada order sebelumnya tetap tersimpan.', { exact: true })).toBeVisible();
        const dialog = page.getByRole('dialog').filter({ has: page.getByRole('button', { name: 'Hapus', exact: true }) });
        await expect(dialog).toHaveCount(1);
        await dialog.getByRole('button', { name: 'Hapus', exact: true }).click();
        await page.waitForURL(`${baseUrl}/admin/machines`);
        await expect(page.getByRole('heading', { name: 'Daftar Mesin Laundry', exact: true })).toBeVisible();
        const response = await context.request.get(`${baseUrl}/admin/machines/${id}/edit`);
        assert.equal(response.status(), 404, 'Deleted machines must no longer be editable');
      };
      try {
        await page.goto(`${baseUrl}/admin/login`);
        await page.getByLabel('Alamat email').fill(scenario === 'staff' ? 'staff@machine-qa.test' : 'owner@machine-qa.test');
        await page.getByLabel('Kata sandi', { exact: false }).fill('qa-password');
        await page.getByRole('button', { name: 'Masuk', exact: true }).click();
        await page.waitForURL(`${baseUrl}/admin`);

        if (scenario === 'staff') {
          stage = 'staff edit and permissions';
          await openMachine(7);
          await expect(page.getByRole('button', { name: 'Hapus', exact: true })).toHaveCount(0);
          await expect(page.getByLabel('Nama Mesin', { exact: false })).toBeEnabled();
          await page.getByLabel('Nama Mesin', { exact: false }).fill('QA Mesin staf diperbarui');
          await page.getByRole('button', { name: 'Simpan', exact: true }).click();
          await page.waitForURL(`${baseUrl}/admin/machines`);
          await openMachine(7);
          await expect(page.getByLabel('Nama Mesin', { exact: false })).toHaveValue('QA Mesin staf diperbarui');
          await page.screenshot({ path: path.join(output, 'staff-permissions.png'), fullPage: true });
        } else {
          const fixture = fixtures[scenario];
          stage = 'busy machine guards';
          await openMachine(fixture.occupied);
          await expect(page.getByLabel('Nama Mesin', { exact: true })).toHaveValue(fixture.occupied_name);
          for (const label of ['Nama Mesin', 'Kapasitas (Kg)', 'Tipe', 'Status', 'Aktif']) {
            await expect(page.getByLabel(label, { exact: true })).toBeDisabled();
          }
          await expect(page.getByRole('button', { name: 'Hapus', exact: true })).toBeDisabled();
          await expect(page.getByRole('button', { name: 'Simpan', exact: true })).toHaveCount(0);
          await expect(page.getByText('Mesin sedang digunakan', { exact: true })).toBeVisible();
          await checkWidth();
          await page.screenshot({ path: path.join(output, `${scenario}-busy.png`), fullPage: true });

          stage = 'edit and delete empty machine';
          await openMachine(fixture.idle);
          await expect(page.getByLabel('Nama Mesin', { exact: false })).toHaveValue(fixture.idle_name);
          await page.getByLabel('Nama Mesin', { exact: false }).fill(`${fixture.idle_name} diperbarui`);
          await page.getByLabel('Kapasitas (Kg)', { exact: false }).fill('12');
          await page.getByRole('button', { name: 'Simpan', exact: true }).click();
          await page.waitForURL(`${baseUrl}/admin/machines`);
          await openMachine(fixture.idle);
          await expect(page.getByLabel('Nama Mesin', { exact: false })).toHaveValue(`${fixture.idle_name} diperbarui`);
          await expect(page.getByLabel('Kapasitas (Kg)', { exact: false })).toHaveValue('12');
          await checkWidth();
          await deleteMachine(fixture.idle);

          stage = 'delete machine with history';
          await openMachine(fixture.history);
          await expect(page.getByRole('button', { name: 'Hapus', exact: true })).toBeEnabled();
          await page.screenshot({ path: path.join(output, `${scenario}-history-edit.png`), fullPage: true });
          await deleteMachine(fixture.history);
          await page.goto(`${baseUrl}/admin/orders`);
          const historyOrderRow = page.locator(`tr[wire\\:key$=".table.records.${fixture.history_order_id}"]`);
          await expect(historyOrderRow).toBeVisible();
          const historyOrderLinks = historyOrderRow.locator('a[href*="/admin/orders/"]');
          assert.ok(await historyOrderLinks.count() > 0);
          const historyOrderUrl = await historyOrderLinks.first().getAttribute('href');
          assert.match(historyOrderUrl, /\/admin\/orders\/ORD-[A-Z0-9]{6}\/edit$/);
          await page.goto(historyOrderUrl);
          await expect(page.getByRole('heading', { name: 'Ubah Order Laundry', exact: true })).toBeVisible();

          stage = 'finish process then edit and delete';
          await page.goto(`${baseUrl}/admin/machines`);
          await closeSidebar();
          const row = page.getByRole('row').filter({ hasText: fixture.occupied_name });
          await expect(row).toHaveCount(1);
          await row.getByRole('button', { name: 'Selesaikan Cuci', exact: true }).click();
          await expect(page.getByRole('heading', { name: 'Selesaikan Cuci', exact: true })).toBeVisible();
          await page.getByRole('button', { name: 'Konfirmasi', exact: true }).click();
          await expect(row.getByText('Tersedia', { exact: true })).toBeVisible();
          await openMachine(fixture.occupied);
          await expect(page.getByLabel('Nama Mesin', { exact: false })).toBeEnabled();
          await expect(page.getByRole('button', { name: 'Simpan', exact: true })).toBeVisible();
          await deleteMachine(fixture.occupied);
          await page.screenshot({ path: path.join(output, `${scenario}-after-delete.png`), fullPage: true });
        }
        assert.deepEqual(errors, [], 'Browser must have no JavaScript errors or HTTP 500 responses');
        results.push({ scenario, passed: true, errors });
      } catch (error) {
        await page.screenshot({ path: path.join(output, `${scenario}-failure.png`), fullPage: true });
        results.push({ scenario, passed: false, stage, error: error.message, errors });
        throw error;
      } finally {
        await context.close();
      }
    }
  } finally {
    await fs.writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2));
    await browser.close();
    console.log(JSON.stringify(results, null, 2));
  }
}

run().catch(error => { console.error(error.message); process.exitCode = 1; });
