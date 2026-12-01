// Run against the isolated SQLite QA app and mock WhatsApp gateway only.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

const base = 'http://127.0.0.1:8015';
const output = path.resolve(__dirname, '../docs/verification/order-whatsapp-navigation-20261008');

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const errors = [];
  const results = [];
  try {
    for (const [role, viewport] of [['owner', { width: 1440, height: 1000 }], ['staff', { width: 390, height: 844 }]]) {
      const context = await browser.newContext({ viewport });
      const page = await context.newPage();
      page.on('pageerror', error => errors.push(error.message));
      await page.goto(`${base}/admin/login`);
      await page.getByLabel('Alamat email').fill(`${role}@order-whatsapp.test`);
      await page.getByLabel('Kata sandi', { exact: false }).fill('password');
      await page.getByRole('button', { name: 'Masuk', exact: true }).click();
      await page.waitForURL(`${base}/admin`);
      await page.goto(`${base}/admin/orders`);

      for (const [number, phone, title] of [['ORD-WA0001', '6281234567890', 'Kontak Keluarga QA'],
        ['ORD-WA0002', '6281234567890', 'Kontak Keluarga QA'], ['ORD-WA0003', '6281234567899', '+6281234567899']]) {
        const sidebarOverlay = page.locator('.fi-sidebar-close-overlay');
        if (await sidebarOverlay.isVisible()) {
          await sidebarOverlay.click({ position: { x: viewport.width - 20, y: 100 } });
          await sidebarOverlay.waitFor({ state: 'hidden' });
        }
        const row = page.getByRole('row').filter({ hasText: number });
        await row.waitFor();
        assert.equal(await row.count(), 1);
        const link = row.locator(`a[href="${base}/admin/whatsapp?phone=${phone}"]`);
        assert.equal(await link.count(), 1);
        assert.notEqual(await link.getAttribute('target'), '_blank');
        await link.click();
        await page.waitForURL(`${base}/admin/whatsapp?phone=${phone}`);
        await page.locator('.wa-chat-header h2').getByText(title, { exact: true }).waitFor();
        assert.equal(context.pages().length, 1);
        assert.ok(await page.locator('.wa-chat').isVisible());
        assert.equal(await page.locator('.wa-conversation.is-selected').getAttribute('aria-current'), 'true');
        if (phone === '6281234567890') {
          await page.locator('.wa-chat').getByText('Riwayat pelanggan terpilih', { exact: true }).waitFor();
        }
        results.push({ role, order: number, phone, same_tab: true, selected_chat: title, passed: true });
        await page.screenshot({ path: path.join(output, `${role}-${number}.png`), fullPage: true });
        // A refresh must retain the chat selected by the order link.
        await page.reload();
        await page.locator('.wa-chat-header h2').getByText(title, { exact: true }).waitFor();
        if (role === 'owner' && number === 'ORD-WA0003') {
          const previousSends = await (await fetch('http://127.0.0.1:3012/qa/sends')).json();
          const claim = page.getByRole('button', { name: 'Ambil alih chat', exact: true });
          if (await claim.count()) await claim.click();
          const composer = page.getByRole('textbox', { name: 'Tulis pesan', exact: true });
          await composer.waitFor();
          await page.waitForFunction(() => document.querySelector('#wa-message')?.disabled === false);
          await composer.fill('Pesan QA hanya melalui gateway tiruan.');
          const send = page.getByRole('button', { name: 'Kirim pesan', exact: true });
          await send.click();
          await page.waitForFunction(() => document.querySelector('#wa-message')?.value === '');
          const allSends = await (await fetch('http://127.0.0.1:3012/qa/sends')).json();
          const sends = allSends.slice(previousSends.length);
          assert.equal(sends.length, 1);
          assert.equal(sends[0].number, phone);
          assert.equal(sends[0].text, 'Pesan QA hanya melalui gateway tiruan.');
          results.push({ check: 'send from selected chat uses internal gateway and correct number', passed: true });
        }
        await page.goBack();
        await page.waitForURL(`${base}/admin/orders`);
        await page.getByRole('heading', { name: 'Data Order Laundry', exact: true }).waitFor();
      }
      await page.goto(`${base}/admin/whatsapp?phone=invalid`);
      await page.getByText('Nomor WhatsApp tidak valid', { exact: true }).waitFor();
      await page.getByRole('region', { name: 'Daftar percakapan', exact: true }).waitFor();
      assert.equal(await page.locator('.wa-conversation.is-selected').count(), 0);
      results.push({ role, check: 'invalid link leaves inbox usable', passed: true });
      await context.close();
    }
    assert.deepEqual(errors, []);
    await fs.writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ results, javascript_errors: errors }, null, 2));
    console.log(JSON.stringify({ results, javascript_errors: errors }, null, 2));
  } catch (error) {
    for (const context of browser.contexts()) {
      for (const page of context.pages()) {
        console.error('Diagnostic URL:', page.url());
        console.error(await page.locator('main').ariaSnapshot().catch(() => 'No main element'));
        await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }).catch(() => {});
      }
    }
    throw error;
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error); process.exitCode = 1; });
