// All sending and data changes are restricted to the isolated inbox QA app and mock gateway.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = process.env.QA_URL || 'http://127.0.0.1:8011';
const output = path.resolve(process.env.QA_OUTPUT || path.join(__dirname, '../docs/verification/whatsapp-inbox-redesign-20261007'));

async function login(page, email = 'admin@laundryaku.test') {
  await page.goto(`${base}/admin/login`);
  await page.getByLabel('Alamat email').fill(email);
  await page.getByLabel('Kata sandi', { exact: false }).fill('password');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL(`${base}/admin`);
  try { await page.getByRole('heading', { name: 'Dasbor', exact: true }).waitFor(); }
  catch (error) {
    await page.screenshot({ path: path.join(output, 'qa-login-diagnostic.png'), fullPage: true });
    console.log('QA navigation diagnostic:', page.url(), (await page.locator('body').innerText()).slice(0, 600));
    throw error;
  }
}

async function openDetails(page) {
  if (!(await page.locator('.wa-details').isVisible())) {
    await page.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
  }
}
async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const errors = [];
  const results = [];
  try {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    page.on('pageerror', error => errors.push(error.message));
    await login(page);
    const sidebarLinks = await page.locator('aside a.fi-sidebar-item-button').evaluateAll(links => links.map(el => el.textContent.trim()));
    assert.deepEqual(sidebarLinks.slice(0, 2), ['Dasbor', 'WhatsApp']);
    await page.locator('aside').getByRole('link', { name: 'WhatsApp', exact: true }).click();
    await page.waitForURL(`${base}/admin/whatsapp`);
    await page.getByRole('heading', { name: 'Percakapan', exact: true }).waitFor();
    await page.screenshot({ path: path.join(output, 'desktop-welcome-light.png'), fullPage: true });
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
    await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).waitFor();
    await openDetails(page);
    await page.locator('.wa-order-list').getByText('ORD-QA1000', { exact: true }).waitFor();
    await page.locator('.wa-order-list').getByText('Alya Putri', { exact: true }).waitFor();
    await page.locator('.wa-order-list').getByText('Sari Wulandari', { exact: true }).waitFor();
    await page.screenshot({ path: path.join(output, 'desktop-chat-details-light.png'), fullPage: true });
    await page.getByRole('button', { name: 'Edit penanda', exact: true }).click();
    await page.getByRole('heading', { name: 'Nama penanda kontak', exact: true }).waitFor();
    await page.getByLabel('Nama penanda (opsional)', { exact: true }).and(page.locator('#wa-contact-label-input')).fill('Penanda yang dibatalkan');
    await page.getByRole('button', { name: 'Batal', exact: true }).filter({ visible: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: 'Keluarga Bu Sari', exact: true }).waitFor();
    await openDetails(page);
    await page.getByRole('button', { name: 'Edit penanda', exact: true }).click();
    await page.locator('#wa-contact-label-input').fill('Rumah Bu Sari');
    await page.getByRole('button', { name: 'Simpan penanda', exact: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: 'Rumah Bu Sari', exact: true }).waitFor();
    await page.reload();
    await page.getByRole('button', { name: 'Buka percakapan Rumah Bu Sari', exact: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: 'Rumah Bu Sari', exact: true }).waitFor();
    await openDetails(page);
    await page.getByRole('button', { name: 'Edit penanda', exact: true }).click();
    await page.locator('#wa-contact-label-input').fill('');
    await page.getByRole('button', { name: 'Simpan penanda', exact: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: '+6281234567890', exact: true }).waitFor();
    await page.getByLabel('Cari percakapan').fill('0812 3456 7890');
    await page.getByRole('button', { name: 'Buka percakapan +6281234567890', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Buka percakapan +6281234567891', exact: true }).waitFor({ state: 'hidden' });
    await page.getByLabel('Cari percakapan').fill('');
    await openDetails(page);
    await page.getByRole('button', { name: 'Tambah penanda', exact: true }).click();
    await page.locator('#wa-contact-label-input').fill('Keluarga Bu Sari');
    await page.getByRole('button', { name: 'Simpan penanda', exact: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: 'Keluarga Bu Sari', exact: true }).waitFor();
    await page.getByLabel('Cari percakapan').fill('Keluarga');
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Buka percakapan +6281234567891', exact: true }).waitFor({ state: 'hidden' });
    await page.getByLabel('Cari percakapan').fill('');
    await openDetails(page);
    results.push({ check: 'shared number has different order names; label cancel, edit, persist, clear, restore and search', passed: true });
    await page.getByRole('button', { name: 'Tutup detail', exact: true }).click();
    await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).click();
    await page.getByLabel('Tulis pesan', { exact: true }).waitFor({ state: 'visible' });
    await page.getByLabel('Tulis pesan', { exact: true }).fill('Draf Alya yang belum dikirim');
    await page.getByRole('button', { name: 'Buka percakapan +6281234567891', exact: true }).click();
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
    assert.equal(await page.getByLabel('Tulis pesan').inputValue(), 'Draf Alya yang belum dikirim');
    await page.getByLabel('Tulis pesan').fill('');
    await page.getByRole('button', { name: 'Balasan cepat', exact: true }).click();
    await page.getByRole('button', { name: 'Order siap diambil', exact: false }).click();
    await page.waitForFunction(() => document.querySelector('#wa-message').value.includes('ORD-QA1000'));
    assert.ok(!(await page.getByLabel('Tulis pesan').inputValue()).includes('Keluarga Bu Sari'));
    await page.getByLabel('Tulis pesan').fill('');
    await openDetails(page);
    await page.getByRole('button', { name: 'Siapkan balasan status ORD-QA-FAMILY', exact: true }).click();
    await page.waitForFunction(() => document.querySelector('#wa-message').value.includes('ORD-QA-FAMILY'));
    assert.ok(!(await page.getByLabel('Tulis pesan').inputValue()).includes('Keluarga Bu Sari'));
    results.push({ check: 'internal label excluded from replies; specific family order reply selected', passed: true });
    await page.getByLabel('Tulis pesan').fill('Pesan simulasi QA. Tidak dikirim ke pelanggan.');
    await page.getByRole('button', { name: 'Kirim pesan', exact: true }).click();
    await page.locator('.wa-transcript').getByText('Pesan simulasi QA. Tidak dikirim ke pelanggan.', { exact: true }).waitFor();
    await page.waitForFunction(() => document.querySelector('#wa-message').value === '');
    results.push({ check: 'sidebar ordering, SPA navigation, order context, takeover, drafts, quick replies, mock send', passed: true });
    await page.getByRole('button', { name: 'Buka percakapan Citra Maharani', exact: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: 'Citra Maharani', exact: true }).waitFor();
    assert.equal(await page.getByLabel('Tulis pesan').isDisabled(), true);
    results.push({ check: 'another staff assignment disables composer', passed: true });
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();

    const auth = { cookies: (await context.storageState()).cookies, origins: [] };
    for (const scenario of [
      { width: 1920, height: 1080, dark: false }, { width: 1440, height: 1000, dark: true },
      { width: 1024, height: 900, dark: false }, { width: 768, height: 1024, dark: false },
      { width: 390, height: 844, dark: false }, { width: 390, height: 844, dark: true },
      { width: 360, height: 780, dark: false },
    ]) {
      const ctx = await browser.newContext({ storageState: auth, viewport: scenario, hasTouch: scenario.width < 768, isMobile: scenario.width < 768 });
      const tab = await ctx.newPage();
      tab.on('pageerror', error => errors.push(error.message));
      await tab.addInitScript(dark => localStorage.setItem('theme', dark ? 'dark' : 'light'), scenario.dark);
      await tab.goto(`${base}/admin/whatsapp`);
      const isMobile = scenario.width < 768;
      await tab.getByRole('heading', { name: isMobile ? 'WhatsApp' : 'Percakapan', exact: true }).waitFor();
      if (isMobile) {
        await tab.screenshot({ path: path.join(output, `mobile-list-${scenario.width}-${scenario.dark ? 'dark' : 'light'}.png`), fullPage: true });
      }
      await tab.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
      await tab.getByLabel('Tulis pesan').waitFor({ state: 'visible' });
      assert.equal(await tab.locator('.wa-list').isVisible(), !isMobile);
      const geometry = await tab.evaluate(() => ({ width: window.innerWidth, scroll: document.documentElement.scrollWidth,
        chat: document.querySelector('.wa-workspace').getBoundingClientRect().toJSON(), composer: document.querySelector('.wa-compose-form').getBoundingClientRect().toJSON() }));
      assert.ok(geometry.scroll <= geometry.width + 1, `No horizontal overflow at ${scenario.width}`);
      assert.ok(geometry.composer.width > 200, `Usable composer at ${scenario.width}`);
      assert.ok(geometry.composer.bottom <= scenario.height, `Composer fits the viewport at ${scenario.width}`);
      await tab.screenshot({ path: path.join(output, `chat-${scenario.width}-${scenario.dark ? 'dark' : 'light'}.png`), fullPage: true });
      await openDetails(tab);
      await tab.getByRole('heading', { name: 'Kontak & order', exact: true }).waitFor();
      assert.ok((await tab.locator('.wa-details').boundingBox()).width <= scenario.width);
      await tab.screenshot({ path: path.join(output, `details-${scenario.width}-${scenario.dark ? 'dark' : 'light'}.png`), fullPage: true });
      await tab.getByRole('button', { name: 'Tutup detail', exact: true }).click();
      if (isMobile) {
        await tab.getByRole('button', { name: 'Kembali ke daftar percakapan', exact: true }).click();
        await tab.locator('.wa-list').waitFor({ state: 'visible' });
        assert.equal(await tab.locator('.wa-list').isVisible(), true);
      }
      results.push({ check: 'responsive layout and customer details', ...scenario, passed: true, geometry });
      console.log(`Layout verified: ${scenario.width}px, ${scenario.dark ? 'dark' : 'light'}`);
      await ctx.close();
    }
    await fetch('http://127.0.0.1:3012/qa/disconnect');
    await page.reload();
    await page.getByRole('heading', { name: 'Percakapan', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: 'Keluarga Bu Sari', exact: true }).waitFor();
    assert.equal(await page.getByRole('button', { name: 'Kirim pesan', exact: true }).isDisabled(), true);
    assert.equal(await page.getByLabel('Tulis pesan').isEnabled(), true);
    await page.getByLabel('Tulis pesan').fill('Draf yang disiapkan saat koneksi terputus');
    await page.screenshot({ path: path.join(output, 'desktop-offline-draft.png'), fullPage: true });
    await fetch('http://127.0.0.1:3012/qa/connect');
    await page.getByRole('button', { name: 'Hubungkan', exact: true }).click();
    await page.getByRole('heading', { name: 'Perangkat WhatsApp', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Tutup', exact: true }).and(page.locator('button.fi-btn')).click();
    assert.equal(await page.getByLabel('Tulis pesan').inputValue(), 'Draf yang disiapkan saat koneksi terputus');
    await page.getByLabel('Tulis pesan').fill('');
    results.push({ check: 'disconnected mode blocks send but preserves editable draft', passed: true });
    await page.getByRole('button', { name: 'Kembalikan ke otomatis', exact: true }).click();
    await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Selesai', exact: true }).click();
    await page.getByRole('button', { name: 'Buka percakapan Farhan Akbar', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Semua', exact: true }).click();
    await page.getByLabel('Cari percakapan').fill('0812 3456 7891');
    await page.getByRole('button', { name: 'Buka percakapan +6281234567891', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).waitFor({ state: 'hidden' });
    results.push({ check: 'return to bot, completed filter, customer search', passed: true });

    await page.getByLabel('Cari percakapan').fill('');
    await page.getByRole('button', { name: 'Percakapan baru', exact: true }).click();
    await page.getByLabel('Nomor WhatsApp', { exact: true }).fill('0812 3450 0999');
    await page.getByRole('button', { name: 'Buka percakapan', exact: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: '+6281234500999', exact: true }).waitFor();
    const countAfterCreate = await page.locator('.wa-conversation').count();
    await page.getByRole('button', { name: 'Percakapan baru', exact: true }).click();
    await page.getByLabel('Nomor WhatsApp', { exact: true }).fill('+62 812 3450 0999');
    await page.locator('#wa-custom-name').fill('Nomor uji tambahan');
    await page.getByRole('button', { name: 'Buka percakapan', exact: true }).click();
    await page.locator('.wa-chat-person').getByRole('heading', { name: 'Nomor uji tambahan', exact: true }).waitFor();
    assert.equal(await page.locator('.wa-conversation').count(), countAfterCreate);
    results.push({ check: 'new contact needs only a phone; existing number with optional label reuses conversation', passed: true });

    const staffCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const staffPage = await staffCtx.newPage();
    staffPage.on('pageerror', error => errors.push(error.message));
    await login(staffPage, 'staff@laundryaku.test');
    await staffPage.locator('aside').getByRole('link', { name: 'WhatsApp', exact: true }).click();
    await staffPage.getByRole('button', { name: 'Buka percakapan Citra Maharani', exact: true }).click();
    await staffPage.locator('.wa-chat-person').getByRole('heading', { name: 'Citra Maharani', exact: true }).waitFor();
    assert.equal(await staffPage.getByLabel('Tulis pesan').isEnabled(), true);
    results.push({ check: 'staff can use their own conversation', passed: true });
    await staffCtx.close();
    assert.deepEqual(errors, []);
  } finally {
    await fs.writeFile(path.join(output, 'results.json'), JSON.stringify({ results, errors }, null, 2));
    await browser.close();
  }
  console.log(JSON.stringify({ passed: results.length, errors }, null, 2));
}

run().catch(error => { console.error(error.stack); process.exitCode = 1; });
