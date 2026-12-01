/* Read-only local UX verification: no business FAQ or nominal is saved. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('fs/promises');
const path = require('path');

async function run() {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const output = path.resolve(__dirname, '../docs/verification');
  await fs.mkdir(output, { recursive: true });
  const results = [];
  try {
    for (const mobile of [false, true]) {
      const context = await browser.newContext({ colorScheme: mobile ? 'light' : 'dark', viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 980 } });
      const page = await context.newPage();
      const errors = [];
      let stage = 'login';
      page.on('pageerror', error => {
        errors.push({ stage, message: error.message });
        console.error('Browser error:', mobile ? 'mobile' : 'desktop', stage, error.message);
      });
      const closeDrawer = async () => {
        const overlay = page.locator('.fi-sidebar-close-overlay');
        if (mobile && await overlay.isVisible()) {
          await overlay.click({ position: { x: 370, y: 100 } });
          await overlay.waitFor({ state: 'hidden' });
        }
      };
      await page.goto('http://127.0.0.1:8000/admin/login');
      await page.getByLabel('Alamat email').fill(process.env.QA_EMAIL || 'admin@laundryaku.test');
      await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
      await page.getByRole('button', { name: 'Masuk', exact: true }).click();
      await page.waitForURL('**/admin');
      const kbUrl = await page.locator('aside').getByRole('link', { name: 'Knowledge Base', exact: true }).getAttribute('href');
      await page.goto(kbUrl, { waitUntil: 'networkidle' });
      await page.reload({ waitUntil: 'networkidle' });
      await closeDrawer();
      if (mobile) await page.getByRole('columnheader', { name: 'FAQ dan sumber jawaban' }).waitFor();
      else {
        await page.getByRole('columnheader', { name: 'Status', exact: true }).waitFor();
        await page.getByRole('columnheader', { name: 'Sumber jawaban' }).waitFor();
      }
      assert.equal(await page.getByRole('tab').count(), 0, 'FAQ list should not require switching tabs');
      const statusFilter = page.getByLabel('Status FAQ', { exact: true });
      await statusFilter.waitFor();
      assert.equal(await statusFilter.inputValue(), '');
      assert.deepEqual(await statusFilter.locator('option').evaluateAll(options => options.map(option => option.textContent.trim())), ['Semua status', 'Aktif', 'Draf', 'Nonaktif']);
      const selectStatus = async value => {
        await Promise.all([
          page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST'),
          statusFilter.selectOption(value),
        ]);
        await page.waitForLoadState('networkidle');
      };
      if ((await page.locator('table').innerText()).match(/\bRp\s*[\d.,]+/i)) throw new Error('List duplicates a monetary amount');
      await page.screenshot({ path: path.join(output, `knowledge-nominal-list-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });

      await selectStatus('draft');
      await page.locator('table').getByText(mobile ? 'Teks FAQ · Draf' : 'Draf belum ditinjau. Buka FAQ untuk memeriksa isi sebelum publikasi.', { exact: true }).first().waitFor();
      if ((await page.locator('table').innerText()).match(/\bRp\s*[\d.,]+/i)) throw new Error('Archive list displays old price as customer answer');
      await page.screenshot({ path: path.join(output, `knowledge-nominal-archive-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });

      await selectStatus('published');
      await page.locator('table').getByText(mobile ? 'Harga layanan aktif · Aktif' : 'Aktif', { exact: true }).first().waitFor();
      assert.equal(await page.locator('table').getByText('Draf', { exact: true }).count(), 0);
      await page.screenshot({ path: path.join(output, `knowledge-status-active-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });

      stage = 'open create form';
      await page.getByRole('link', { name: 'Buat FAQ', exact: true }).click();
      await page.getByLabel('Pertanyaan Contoh', { exact: false }).waitFor();
      await closeDrawer();
      const formStatus = page.getByLabel('Status FAQ', { exact: false });
      assert.equal(await formStatus.inputValue(), 'draft');
      assert.deepEqual(await formStatus.locator('option').evaluateAll(options => options.map(option => option.value)), ['draft', 'published', 'inactive']);
      await page.getByLabel('Pertanyaan Contoh', { exact: false }).fill('Berapa harga setrika saja?');
      await page.getByLabel('Pertanyaan Contoh', { exact: false }).press('Tab');
      await page.waitForLoadState('networkidle');
      await page.getByLabel('Kategori', { exact: false }).selectOption('harga');
      const sources = [];
      for (const source of ['prices', 'fees', 'promos']) {
        stage = 'select source ' + source;
        await Promise.all([
          page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST'),
          page.getByLabel('Sumber jawaban', { exact: false }).selectOption(source),
        ]);
        await page.waitForLoadState('networkidle');
        const master = page.getByRole('link', { name: { prices: 'Kelola Layanan & Harga', fees: 'Kelola Biaya Tambahan', promos: 'Kelola Promo' }[source], exact: true });
        await master.waitFor();
        await page.getByText('Nominal otomatis dari database', { exact: true }).waitFor();
        await page.getByLabel('Teks jawaban FAQ', { exact: false }).waitFor({ state: 'detached' });
        const details = page.locator('details').filter({ hasText: 'Pratinjau jawaban dari database' });
        if (await details.getAttribute('open') === null) await page.getByText('Pratinjau jawaban dari database', { exact: true }).click();
        assert.equal(await page.getByLabel('Pertanyaan Contoh', { exact: false }).inputValue(), 'Berapa harga setrika saja?');
        await page.getByText('Contoh berdasarkan pertanyaan utama', { exact: false }).waitFor();
        sources.push({ source, master_url: await master.getAttribute('href'), manual_answer_hidden: true });
        if (source === 'prices') await page.screenshot({ path: path.join(output, `knowledge-nominal-form-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });
        await page.getByText('Pratinjau jawaban dari database', { exact: true }).click();
      }
      stage = 'switch to manual answer';
      await page.getByLabel('Sumber jawaban', { exact: false }).selectOption('');
      await page.getByLabel('Teks jawaban FAQ', { exact: false }).waitFor();
      assert.equal(await page.getByLabel('Teks jawaban FAQ', { exact: false }).inputValue(), '');
      if (errors.length) throw new Error(JSON.stringify(errors));
      results.push({ viewport: mobile ? '390x844' : '1440x980', default_all_faq_list: true, no_status_tabs: true, status_options: ['Aktif', 'Draf', 'Nonaktif'], active_filter_excludes_drafts: true, archive_amounts_hidden: true, sources, switching_to_text_clears_answer: true, browser_errors: errors });
      await context.close();
    }
    await fs.writeFile(path.join(output, 'knowledge-nominal-ux-20261003.json'), JSON.stringify({ kind: 'local_read_only_browser_no_business_writes', results }, null, 2));
    console.log('Knowledge Base nominal UX passed on desktop and mobile.');
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error.stack); process.exitCode = 1; });
