/* UI verification uses unsaved form changes; it does not change business settings. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const output = path.resolve(__dirname, '../docs/verification');
  await fs.mkdir(output, { recursive: true });
  const results = [];
  try {
    for (const mobile of [false, true]) {
      const size = mobile ? 'mobile' : 'desktop';
      const context = await browser.newContext({ colorScheme: 'dark', viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 980 } });
      const page = await context.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      const update = async action => {
        await Promise.all([
          page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST'),
          action(),
        ]);
        await page.waitForLoadState('networkidle');
      };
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
      await page.getByRole('link', { name: 'Pengaturan Outlet', exact: true }).click();
      await page.waitForLoadState('networkidle');
      await page.reload({ waitUntil: 'networkidle' });
      await closeDrawer();
      await page.getByRole('columnheader', { name: 'Status Saat Ini', exact: true }).waitFor();
      await page.getByRole('columnheader', { name: 'Jadwal Hari Ini', exact: true }).waitFor();
      const row = page.getByRole('row').filter({ has: page.getByRole('button', { name: 'Status Buka / Tutup', exact: true }) });
      const editLink = await row.getByRole('cell').first().getByRole('link').getAttribute('href');
      await page.screenshot({ path: path.join(output, `outlet-status-list-${size}.png`), fullPage: true });
      await update(() => page.getByRole('button', { name: 'Status Buka / Tutup', exact: true }).click());
      const modal = page.getByRole('dialog').filter({ has: page.getByRole('heading', { name: 'Atur Status Outlet', exact: true }) });
      await modal.getByRole('heading', { name: 'Atur Status Outlet', exact: true }).waitFor();
      const status = modal.getByLabel('Status Outlet', { exact: false });
      assert.equal(await status.inputValue(), 'open');
      assert.deepEqual(await status.locator('option').evaluateAll(items => items.filter(item => item.value).map(item => item.value)), ['open', 'closed']);
      await status.selectOption('closed');
      await modal.locator('.fi-modal-window').evaluate(async node => {
        await Promise.allSettled(node.getAnimations({ subtree: true }).map(animation => animation.finished));
      });
      await page.screenshot({ path: path.join(output, `outlet-status-modal-${size}.png`), fullPage: true });
      await modal.getByRole('button', { name: 'Batal', exact: true }).click();
      await modal.getByRole('heading', { name: 'Atur Status Outlet', exact: true }).waitFor({ state: 'hidden' });
      await page.goto(editLink, { waitUntil: 'networkidle' });
      await page.reload({ waitUntil: 'networkidle' });
      await closeDrawer();
      const hours = page.locator('section.fi-section').filter({ has: page.getByRole('heading', { name: 'Jam Operasional', exact: true }) });
      const special = page.locator('section.fi-section').filter({ has: page.getByRole('heading', { name: 'Jadwal Khusus & Hari Libur', exact: true }) });
      await hours.waitFor();
      assert.equal(await hours.getByRole('switch', { name: 'Libur / Tutup', exact: true }).count(), 7);
      const opening = hours.getByLabel('Jam Buka', { exact: false });
      const closing = hours.getByLabel('Jam Tutup', { exact: false });
      assert.equal(await opening.count(), 7);
      assert.equal(await closing.count(), 7);
      const times = await opening.evaluateAll(items => items.map(item => ({ id: item.id, value: item.value })));
      assert.ok(times.every(item => /^\d{2}:\d{2}$/.test(item.value)));
      await hours.screenshot({ path: path.join(output, `outlet-daily-hours-${size}.png`), style: '.fi-topbar { visibility: hidden; }' });
      const mondayOpen = page.locator('[id="data.weekly_hours.monday.opens_at"]');
      const mondayToggle = hours.getByRole('switch', { name: 'Libur / Tutup', exact: true }).nth(0);
      const value = await mondayOpen.inputValue();
      await update(() => mondayToggle.click());
      assert.equal(await mondayOpen.isDisabled(), true);
      assert.equal(await mondayOpen.inputValue(), value);
      await update(() => mondayToggle.click());
      assert.equal(await mondayOpen.isEnabled(), true);
      await update(() => special.getByRole('button', { name: 'Tambah tanggal khusus', exact: true }).click());
      assert.equal(await special.getByLabel('Tanggal', { exact: false }).filter({ visible: true }).count(), 1);
      const specialOpen = special.getByLabel('Jam Buka', { exact: false });
      assert.equal(await specialOpen.isDisabled(), true);
      await update(() => special.getByRole('switch', { name: 'Libur / Tutup', exact: true }).click());
      assert.equal(await specialOpen.isEnabled(), true);
      await special.screenshot({ path: path.join(output, `outlet-special-hours-${size}.png`) });
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth > innerWidth);
      assert.equal(overflow, false, 'Form must fit the viewport');
      assert.deepEqual(errors, []);
      results.push({ size, day_count: 7, times, status_modal: true, holiday_disables_times: true, special_date_controls: true, no_horizontal_overflow: true, errors, saved_business_data: false });
      await context.close();
    }
    await fs.writeFile(path.join(output, 'outlet-operating-hours-20261003.json'), JSON.stringify(results, null, 2));
    console.log('Outlet UI: desktop and mobile passed; no business settings saved.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
