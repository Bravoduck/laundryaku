// Read-only live pairing verification. Never sends messages or prints/saves the QR payload.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const dotenv = require('../backend-whatsapp/node_modules/dotenv');
const fs = require('node:fs/promises');
const path = require('node:path');
async function run() {
  const env = dotenv.parse(await fs.readFile(path.resolve(__dirname, '../backend-laravel/.env')));
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    page.setDefaultTimeout(15000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('http://127.0.0.1:8000/admin/login');
    await page.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await page.getByLabel('Kata sandi', { exact: false }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL('http://127.0.0.1:8000/admin');
    await page.getByRole('heading', { name: 'Dasbor', exact: true }).waitFor();
    await page.locator('.fi-sidebar').getByRole('link', { name: 'WhatsApp', exact: true }).click();
    await page.getByRole('heading', { name: 'WhatsApp', exact: true }).waitFor();
    await page.locator('.wa-topline').getByRole('button').click();
    const statusUrl = (env.LAUNDRYAKU_WHATSAPP_OUTBOUND_URL || 'http://127.0.0.1:3001/send-message').replace(/\/send-message\/?$/, '/inbox/status');
    let response = await fetch(statusUrl, { headers: { Authorization: `Bearer ${env.LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN}` } });
    let status = await response.json();
    if (status.state === 'connected') {
      await page.locator('.wa-device-summary').getByText('Terhubung', { exact: true }).waitFor();
      console.log(JSON.stringify({ live_gateway_status: response.status, live_state: status.state, panel_matches_backend: true, browser_errors: errors }, null, 2));
      if (errors.length) process.exitCode = 1;
      return;
    }
    const image = page.getByRole('img', { name: 'QR untuk menghubungkan WhatsApp outlet', exact: true });
    await image.waitFor();
    const imageLoaded = await image.evaluate(el => el.complete && el.naturalWidth > 0);
    response = await fetch(statusUrl, { headers: { Authorization: `Bearer ${env.LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN}` } });
    status = await response.json();
    const sameQr = await image.getAttribute('src') === status.qr;
    const report = { live_gateway_status: response.status, live_state: status.state, qr_rendered: imageLoaded, panel_qr_matches_backend: sameQr, browser_errors: errors };
    console.log(JSON.stringify(report, null, 2));
    if (!imageLoaded || !sameQr || errors.length) process.exitCode = 1;
  } finally { await browser.close(); }
}
run().catch(error => { console.error(error.message); process.exitCode = 1; });
