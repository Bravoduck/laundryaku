// Verifies real local startup/pairing; never logs or saves QR or sends messages.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const dotenv = require('../backend-whatsapp/node_modules/dotenv');
const fs = require('node:fs/promises');
const path = require('node:path');
const assert = require('node:assert/strict');
async function run() {
  const root = path.resolve(__dirname, '..');
  const env = dotenv.parse(await fs.readFile(path.join(root, 'backend-laravel/.env')));
  const url = (env.LAUNDRYAKU_WHATSAPP_OUTBOUND_URL || 'http://127.0.0.1:3001/send-message').replace(/\/send-message\/?$/, '/inbox/status');
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.goto('http://127.0.0.1:8000/admin/login');
    await page.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await page.getByLabel('Kata sandi', { exact: false }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL('http://127.0.0.1:8000/admin');
    await page.goto('http://127.0.0.1:8000/admin/whatsapp');
    await page.locator('.wa-topline').getByRole('button').click();
    await page.getByRole('heading', { name: 'Perangkat WhatsApp' }).waitFor();
    const state = async () => {
      const response = await fetch(url, { headers: { Authorization: `Bearer ${env.LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN}` } });
      assert.equal(response.status, 200); return response.json();
    };
    let status;
    for (let attempt = 0; attempt < 20; attempt++) {
      try { status = await state(); break; } catch { await new Promise(resolve => setTimeout(resolve, 500)); }
    }
    assert.ok(status, 'Panel must start the local gateway automatically');
    if (['idle', 'logged_out', 'qr_expired'].includes(status.state)) {
      await page.getByRole('button', { name: 'Hubungkan WhatsApp', exact: true }).click();
    }
    await page.locator('.wa-device-summary, .wa-qr').filter({ visible: true }).waitFor({ timeout: 30000 });
    status = await state();
    if (status.state === 'connected') {
      await page.locator('.wa-device-summary').getByText('Terhubung', { exact: true }).waitFor();
    } else {
      const qr = page.getByRole('img', { name: 'QR untuk menghubungkan WhatsApp outlet' });
      await qr.waitFor({ timeout: 30000 });
      assert.equal(await qr.evaluate(el => el.complete && el.naturalWidth > 0), true);
      status = await state(); assert.equal(await qr.getAttribute('src'), status.qr);
    }
    const report = { gateway_reachable: true, state: status.state, qr_matches_gateway: status.state === 'pairing',
      close_button_enabled: await page.getByRole('button', { name: 'Tutup perangkat WhatsApp', exact: true }).isEnabled(), errors };
    assert.deepEqual(errors, []);
    await page.getByRole('button', { name: 'Tutup perangkat WhatsApp', exact: true }).click();
    const output = path.join(root, 'docs/verification/whatsapp-device-20261009/live-report.json');
    await fs.writeFile(output, JSON.stringify(report, null, 2)); console.log(JSON.stringify(report, null, 2));
  } finally { await browser.close(); }
}
run().catch(error => { console.error(error.stack); process.exitCode = 1; });
