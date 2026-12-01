/* UI verification only: opens and cancels delete confirmation; never deletes live FAQ. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const { expect } = require('../.codex-backups/local-qa/node_modules/playwright/test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

async function run() {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const output = path.resolve(__dirname, '../docs/verification');
  await fs.mkdir(output, { recursive: true });
  const results = [];
  let authState;
  let knowledgeUrl;
  const scenarios = [
    { name: 'desktop', width: 1440, height: 980, theme: 'dark' },
    { name: 'wide-desktop', width: 1856, height: 980, theme: 'dark' },
    { name: 'small-desktop', width: 1280, height: 900, theme: 'light' },
    { name: 'tablet', width: 1024, height: 900, theme: 'light' },
    { name: 'mobile', width: 390, height: 844, theme: 'light' },
    { name: 'small-mobile', width: 360, height: 800, theme: 'dark' },
  ];

  try {
    for (const scenario of scenarios) {
      const context = await browser.newContext({
        storageState: authState,
        colorScheme: scenario.theme,
        viewport: { width: scenario.width, height: scenario.height },
      });
      const page = await context.newPage();
      const livewireAction = async action => {
        await Promise.all([
          page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST'),
          action(),
        ]);
        await page.waitForLoadState('networkidle');
      };
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      page.on('response', response => {
        if (response.url().includes('/livewire/update') && response.status() >= 400) {
          errors.push('Livewire HTTP ' + response.status());
        }
      });
      if (!authState) {
        await page.goto('http://127.0.0.1:8000/admin/login');
        await page.getByLabel('Alamat email').fill(process.env.QA_EMAIL || 'admin@laundryaku.test');
        await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
        await page.getByRole('button', { name: 'Masuk', exact: true }).click();
        await page.waitForURL('**/admin');
        authState = { cookies: (await context.storageState()).cookies, origins: [] };
        knowledgeUrl = await page.locator('aside').getByRole('link', { name: 'Knowledge Base', exact: true }).getAttribute('href');
      }
      await page.goto(knowledgeUrl, { waitUntil: 'networkidle' });
      await page.reload({ waitUntil: 'networkidle' });
      const overlay = page.locator('.fi-sidebar-close-overlay');
      if (await overlay.isVisible()) {
        await overlay.click({ position: { x: scenario.width - 20, y: 100 } });
        await overlay.waitFor({ state: 'hidden' });
      }

      const table = page.locator('.fi-resource-knowledge-bases table');
      await table.waitFor();
      const selection = page.locator('.fi-ta-selection-indicator');
      const actions = page.getByRole('button', { name: 'Tindakan', exact: true });
      const screenshot = async (filename, fullPage = true) => {
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: path.join(output, filename), fullPage });
      };
      const checkboxes = table.locator('tbody input[type="checkbox"]');
      const initialIds = await checkboxes.evaluateAll(inputs => inputs.map(input => input.value));
      assert.equal(initialIds.length, 10);
      assert.equal(await actions.isVisible(), false);
      const tableLayout = await table.evaluate(element => getComputedStyle(element).tableLayout);
      assert.equal(tableLayout, 'fixed', 'Knowledge Base layout styles must be loaded');
      assert.equal(await page.getByRole('columnheader', { name: 'Pertanyaan', exact: true }).isVisible(), scenario.width >= 1280);
      const columns = await table.locator('thead th').evaluateAll(headers => headers
        .filter(header => header.getBoundingClientRect().width > 0)
        .map(header => ({ label: header.innerText.trim(), width: Math.round(header.getBoundingClientRect().width) })));
      assert.equal(columns[0].width, 56, 'Checkbox column must have a stable width');
      if (scenario.width >= 1280) {
        assert.ok(columns[1].width > columns[2].width * 1.5, 'Questions need more space than categories');
        assert.ok(columns[3].width > columns[2].width * 1.5, 'Answers need more space than categories');
      }
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      assert.ok(overflow <= 1, 'Page must not scroll horizontally');
      const tableOverflow = await table.evaluate(element => element.parentElement.scrollWidth - element.parentElement.clientWidth);
      assert.ok(tableOverflow <= 1, 'Table must fit the available width');
      await screenshot(`knowledge-bulk-list-${scenario.name}.png`);

      await checkboxes.nth(0).check();
      await checkboxes.nth(1).check();
      await expect(selection).toContainText('2 data dipilih');
      const selectAllText = await selection.getByRole('button', { name: /^Pilih semua \(/ }).innerText();
      const total = Number(selectAllText.match(/\(([\d.,]+)\)/)[1].replace(/[.,]/g, ''));
      assert.ok(page.url().endsWith('/admin/knowledge-bases'), 'Checkbox click must not open edit page');
      const checkboxTarget = await checkboxes.nth(0).locator('..').boundingBox();
      assert.ok(checkboxTarget.width >= 44 && checkboxTarget.height >= 44, 'Checkbox target must be comfortable on touch screens');
      await expect(actions.locator('.fi-btn-label')).toBeVisible();
      await screenshot(`knowledge-bulk-selected-${scenario.name}.png`);
      await actions.click();
      await page.getByText('Hapus terpilih', { exact: true }).waitFor();
      await page.getByText('Hapus terpilih', { exact: true }).click();
      await page.getByRole('heading', { name: 'Hapus 2 FAQ terpilih?', exact: true }).waitFor();
      const modal = page.locator('.fi-modal-window:visible');
      await expect(modal).toContainText('dihapus permanen');
      await expect(modal.getByRole('button', { name: 'Ya, hapus FAQ', exact: true })).toBeVisible();
      await screenshot(`knowledge-bulk-confirm-${scenario.name}.png`, false);
      await modal.getByRole('button', { name: 'Batal', exact: true }).click();
      await modal.waitFor({ state: 'hidden' });
      assert.deepEqual(await checkboxes.evaluateAll(inputs => inputs.map(input => input.value)), initialIds);
      await page.getByRole('button', { name: 'Batalkan semua pilihan', exact: true }).click();
      await expect(actions).toBeHidden();

      const selectPage = table.locator('thead input[type="checkbox"]');
      await selectPage.check();
      await expect(selection).toContainText('10 data dipilih');
      assert.equal(await checkboxes.locator(':scope:checked').count(), 10);
      await page.getByRole('button', { name: `Pilih semua (${total})`, exact: true }).click();
      await expect(selection).toContainText(`${total} data dipilih`);
      await page.getByRole('button', { name: 'Batalkan semua pilihan', exact: true }).click();
      await checkboxes.nth(0).check();
      const statusFilter = page.getByLabel('Status FAQ', { exact: true });
      await livewireAction(() => statusFilter.selectOption('published'));
      await expect(selection).toBeHidden();
      await expect(table).not.toContainText('Draf');
      const badgeOverflow = await table.locator('tbody .fi-badge').evaluateAll(badges => badges
        .filter(badge => badge.getBoundingClientRect().right > badge.closest('td').getBoundingClientRect().right + 1)
        .map(badge => badge.innerText));
      assert.deepEqual(badgeOverflow, [], 'Category and status badges must fit their columns');
      await screenshot(`knowledge-bulk-active-${scenario.name}.png`);

      await checkboxes.nth(0).check();
      await expect(selection).toBeVisible();
      const search = page.getByRole('searchbox', { name: 'Cari', exact: true });
      await livewireAction(() => search.fill('zz-no-faq-bulk-qa-20261007'));
      await page.getByText('Tidak ada data yang ditemukan', { exact: true }).waitFor();
      await expect(selection).toBeHidden();
      await expect(actions).toBeHidden();
      await livewireAction(() => search.fill(''));
      await table.waitFor();
      await livewireAction(() => statusFilter.selectOption(''));
      await expect(checkboxes).toHaveCount(10);
      await page.waitForLoadState('networkidle');

      await checkboxes.nth(0).check();
      await livewireAction(() => page.getByRole('button', { name: 'Selanjutnya', exact: true }).click());
      assert.ok(!initialIds.includes(await checkboxes.nth(0).inputValue()), 'Pagination must advance');
      await expect(selection).toContainText('1 data dipilih');
      await checkboxes.nth(0).check();
      await expect(selection).toContainText('2 data dipilih');
      await page.getByRole('button', { name: 'Batalkan semua pilihan', exact: true }).click();
      await expect(selection).toBeHidden();
      await table.locator('tbody .fi-ta-row').first().getByRole('link').first().click();
      await page.waitForURL('**/admin/knowledge-bases/*/edit');
      await page.getByLabel('Pertanyaan Contoh', { exact: false }).waitFor();

      assert.deepEqual(errors, [], 'Browser must not report application errors');
      results.push({ ...scenario, total, columns, overflow, tableOverflow,
        multi_select: true, cancel_preserves_records: true, select_all: true,
        filter_and_search_clear_selection: true, selection_across_pages: true,
        question_opens_edit: true, browser_errors: errors });
      console.log(scenario.name + ': passed');
      await context.close();
    }
    await fs.writeFile(path.join(output, 'knowledge-bulk-ux-20261007.json'), JSON.stringify(results, null, 2));
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error); process.exitCode = 1; });
