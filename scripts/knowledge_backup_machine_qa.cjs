/* Local browser QA: downloads/uploads a backup for preview only, never applies restore or saves FAQ. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

async function run() {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const output = path.resolve(__dirname, '../docs/verification');
  const backups = path.resolve(__dirname, '../.codex-backups/knowledge-backup-machine-20261003/downloads');
  await fs.mkdir(output, { recursive: true });
  await fs.mkdir(backups, { recursive: true });
  const results = [];
  try {
    for (const role of ['owner', 'staff']) {
      for (const mobile of [false, true]) {
        const context = await browser.newContext({ colorScheme: mobile ? 'light' : 'dark', viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 980 } });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('response', response => { if (response.status() >= 500) errors.push(`HTTP ${response.status()}: ${new URL(response.url()).pathname}`); });
        let stage = 'login';
        try {
          await page.goto('http://127.0.0.1:8000/admin/login');
          await page.getByLabel('Alamat email').fill(role === 'owner' ? (process.env.QA_EMAIL || 'admin@laundryaku.test') : (process.env.QA_STAFF_EMAIL || 'staff@laundryaku.test'));
          await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
          await page.getByRole('button', { name: 'Masuk', exact: true }).click();
          await page.waitForURL('**/admin');
          const closeDrawer = async () => {
            const overlay = page.locator('.fi-sidebar-close-overlay');
            if (mobile && await overlay.isVisible()) {
              await overlay.click({ position: { x: 370, y: 100 } });
              await overlay.waitFor({ state: 'hidden' });
            }
          };
          await closeDrawer();
          stage = 'machine dashboard order';
          const widget = page.locator('.fi-wi-table').filter({ hasText: 'Pantauan Mesin' });
          await widget.getByText('Pantauan Mesin', { exact: true }).waitFor();
          const dashboardRows = await widget.locator('tbody tr td:first-child').allTextContents();
          const dashboardOrder = dashboardRows.map(text => text.trim().replace(/\s+/g, ' '));
          await widget.scrollIntoViewIfNeeded();
          await page.screenshot({ path: path.join(output, `machine-structure-${role}-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });

          stage = 'machine resource order';
          const menu = page.locator('aside').getByRole('link', { name: 'Mesin Laundry', exact: true });
          const machinesUrl = await menu.getAttribute('href');
          await page.goto(machinesUrl);
          await closeDrawer();
          await page.getByRole('heading', { name: 'Daftar Mesin Laundry', exact: true }).waitFor();
          const resourceRows = await page.locator('main tbody tr td:first-child').allTextContents();
          const resourceOrder = resourceRows.map(text => text.trim().replace(/\s+/g, ' '));
          assert.deepEqual(dashboardOrder, resourceOrder, 'Dashboard must follow machine resource order for the local active catalogue');

          let backupCount = null;
          if (role === 'owner') {
            stage = 'knowledge list and export';
            const knowledgeUrl = await page.locator('aside').getByRole('link', { name: 'Knowledge Base', exact: true }).getAttribute('href');
            await page.goto(knowledgeUrl);
            await closeDrawer();
            await page.getByRole('heading', { name: 'Knowledge Base Chatbot', exact: true }).waitFor();
            await page.getByRole('button', { name: 'Export', exact: true }).waitFor();
            await page.getByRole('button', { name: 'Import', exact: true }).waitFor();
            await page.screenshot({ path: path.join(output, `knowledge-backup-list-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });
            const [download] = await Promise.all([
              page.waitForEvent('download'),
              page.getByRole('button', { name: 'Export', exact: true }).click(),
            ]);
            const backupPath = path.join(backups, download.suggestedFilename());
            await download.saveAs(backupPath);
            const backup = JSON.parse(await fs.readFile(backupPath, 'utf8'));
            assert.equal(backup.format, 'laundryaku.knowledge-base');
            assert.equal(backup.version, 1);
            assert.equal(backup.count, backup.data.length);
            assert.ok(backup.data.some(row => row.needs_review), 'Export must include draft FAQs');
            backupCount = backup.count;

            stage = 'knowledge import preview';
            await page.getByRole('button', { name: 'Import', exact: true }).click();
            const dialog = page.getByRole('dialog').filter({ hasText: 'Import / restore Knowledge Base' });
            await dialog.getByRole('heading', { name: 'Import / restore Knowledge Base', exact: true }).waitFor();
            await dialog.locator('input[type=file]').setInputFiles(backupPath);
            await dialog.getByText(`Isi backup: ${backupCount} FAQ.`, { exact: false }).waitFor({ timeout: 30000 });
            const summaryText = await dialog.getByText(`Isi backup: ${backupCount} FAQ.`, { exact: false }).innerText();
            const counts = summaryText.match(/Ditambahkan: (\d+), diperbarui: (\d+), tetap: (\d+), dihapus: (\d+)/);
            assert.ok(counts, 'Import preview must include the planned changes');
            assert.equal(Number(counts[1]) + Number(counts[2]) + Number(counts[3]), backupCount);
            assert.equal(Number(counts[4]), 0, 'Merge must not remove FAQs');
            const checkbox = dialog.getByRole('checkbox');
            await checkbox.check();
            await dialog.getByRole('radio', { name: 'Pulihkan penuh', exact: false }).check();
            await dialog.getByText(`dihapus: ${backupCount}`, { exact: false }).waitFor();
            assert.equal(await checkbox.isChecked(), false, 'Changing import mode must reset confirmation');
            await page.screenshot({ path: path.join(output, `knowledge-import-preview-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });
            await dialog.getByRole('button', { name: 'Batal', exact: true }).click();
            await dialog.waitFor({ state: 'hidden' });

            stage = 'new knowledge defaults';
            await page.getByRole('link', { name: 'Buat FAQ', exact: true }).click();
            await page.getByLabel('Status FAQ', { exact: false }).waitFor();
            await closeDrawer();
            assert.equal(await page.getByLabel('Status FAQ', { exact: false }).inputValue(), 'draft');
            assert.equal(await page.getByText('Perlu verifikasi pemilik', { exact: true }).count(), 0);
            await page.screenshot({ path: path.join(output, `knowledge-publication-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });
          } else {
            assert.equal(await page.locator('aside').getByRole('link', { name: 'Knowledge Base', exact: true }).count(), 0);
          }
          assert.deepEqual(errors, [], 'No browser errors expected');
          results.push({ role, viewport: mobile ? '390x844' : '1440x980', machine_order: dashboardOrder, matches_machine_resource: true, backup_count: backupCount, restore_preview_only: role === 'owner', browser_errors: errors });
        } catch (error) {
          await page.screenshot({ path: path.join(output, 'knowledge-backup-failure.png'), fullPage: true });
          throw new Error(`${role}/${mobile ? 'mobile' : 'desktop'} ${stage}: ${error.message}`);
        } finally {
          await context.close();
        }
      }
    }
    await fs.writeFile(path.join(output, 'knowledge-backup-machine-20261003.json'), JSON.stringify({ kind: 'local_browser_export_import_preview_no_business_writes', results }, null, 2));
    console.log(JSON.stringify({ results }));
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error.stack); process.exitCode = 1; });
