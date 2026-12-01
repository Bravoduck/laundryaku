// Uses a copied SQLite QA fixture and fake WhatsApp sockets. No customer messages.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const { spawn } = require('node:child_process');
const { EventEmitter } = require('node:events');
const fs = require('node:fs/promises');
const path = require('node:path');
const http = require('node:http');
const assert = require('node:assert/strict');
const { createDeviceManager } = require('../backend-whatsapp/device');
const { createDeviceHandler } = require('../backend-whatsapp/device-http');
const { createInboxRealtime } = require('../backend-whatsapp/realtime');
const { qrDataUrl } = require('../backend-whatsapp/inbox');
const root = path.resolve(__dirname, '..');
const output = path.join(root, 'docs/verification/whatsapp-device-redesign-20261009');
const base = 'http://127.0.0.1:18209';
const checks = [], errors = [];
const delay = ms => new Promise(resolve => setTimeout(resolve, ms));
let auth = false, saved = {}, current;
const realtime = createInboxRealtime({ token: 'qa-device-only' });
const device = createDeviceManager({
  reasons: { loggedOut: 401, badSession: 500, multideviceMismatch: 411, connectionReplaced: 440, forbidden: 403, restartRequired: 515 },
  encodeQr: qrDataUrl, publish: type => realtime.publish(type),
  schedule: (fn, ms) => setTimeout(fn, ms === 2000 ? 5000 : ms),
  store: { read: async () => saved, write: async value => { saved = value; }, hasAuth: async () => auth, clearAuth: async () => { auth = false; } },
  openSocket: async () => {
    current = { ev: new EventEmitter(), user: { id: '6281234500000:4@s.whatsapp.net' },
      end() { this.ev.emit('connection.update', { connection: 'close' }); },
      async logout() { this.ev.emit('connection.update', { connection: 'close', lastDisconnect: { error: { output: { statusCode: 401 } } } }); },
    };
    const sock = current;
    setTimeout(() => sock.ev.emit('connection.update', auth ? { connection: 'open' } : { qr: 'LOCAL-QA-NOT-A-WHATSAPP-CREDENTIAL' }), 100);
    return { socket: sock, registered: auth, phone: auth ? '6281234500000' : null, saveCreds: async () => {} };
  },
});
const handler = createDeviceHandler({ device, token: 'qa-device-only' });
const gateway = http.createServer(async (req, res) => {
  if (realtime.handle(req, res)) return;
  if (req.url === '/qa/open') { auth = true; current.ev.emit('connection.update', { connection: 'open' }); res.end('{}'); return; }
  if (req.url === '/qa/drop') { current.ev.emit('connection.update', { connection: 'close', lastDisconnect: { error: { output: { statusCode: 408 } } } }); res.end('{}'); return; }
  if (await handler(req, res)) return;
  res.writeHead(404); res.end('{}');
});
async function run() {
  await fs.mkdir(output, { recursive: true });
  const qa = path.join(root, '.codex-backups/whatsapp-device-20261009'); await fs.mkdir(qa, { recursive: true });
  const database = path.join(qa, 'qa.sqlite');
  await fs.copyFile(path.join(root, '.codex-backups/whatsapp-inbox-20261007/qa-redesign.sqlite'), database);
  const env = { ...process.env, APP_ENV: 'testing', APP_URL: base, DB_CONNECTION: 'sqlite', DB_DATABASE: database,
    DB_URL: '', CACHE_STORE: 'array', SESSION_DRIVER: 'file',
    LAUNDRYAKU_WHATSAPP_OUTBOUND_URL: 'http://127.0.0.1:30209/send-message', LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN: 'qa-device-only',
    LAUNDRYAKU_WHATSAPP_AUTOSTART: 'false', LAUNDRYAKU_WHATSAPP_INBOX_ENABLED: 'true', LAUNDRYAKU_WHATSAPP_INBOX_REALTIME_ENABLED: 'true' };
  const server = spawn('php', ['-S', '127.0.0.1:18209', path.join(root, 'backend-laravel/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
    { cwd: path.join(root, 'backend-laravel/public'), env, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] });
  const logs = [];
  server.stderr.on('data', data => logs.push(data.toString()));
  await new Promise(resolve => gateway.listen(30209, '127.0.0.1', resolve));
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    for (let attempt = 0; attempt < 20; attempt++) { try { if ((await fetch(`${base}/admin/login`)).status === 200) break; } catch {} await delay(200); }
    for (const variant of [
      { role: 'owner', email: 'admin@laundryaku.test', width: 1440, dark: false },
      { role: 'owner', email: 'admin@laundryaku.test', width: 1440, dark: true },
      { role: 'staff', email: 'staff@laundryaku.test', width: 390, dark: false },
      { role: 'staff', email: 'staff@laundryaku.test', width: 390, dark: true },
    ]) {
      const name = `${variant.role}-${variant.width}-${variant.dark ? 'dark' : 'light'}`;
      const context = await browser.newContext({ viewport: { width: variant.width, height: variant.width === 390 ? 667 : 1000 } });
      const page = await context.newPage(); page.setDefaultTimeout(18000);
      page.on('pageerror', error => errors.push(error.message));
      await page.goto(`${base}/admin/login`);
      await page.getByLabel('Alamat email').fill(variant.email);
      await page.getByLabel('Kata sandi', { exact: false }).fill('password');
      await page.getByRole('button', { name: 'Masuk', exact: true }).click();
      await page.waitForURL(`${base}/admin`); await page.goto(`${base}/admin/whatsapp`);
      await page.getByRole('heading', { name: 'WhatsApp', exact: true }).waitFor();
      if (variant.dark) await page.evaluate(() => { localStorage.setItem('theme', 'dark'); document.documentElement.classList.add('dark'); });
      await page.locator('.wa-topline').getByRole('button').click();
      await page.getByRole('button', { name: 'Hubungkan WhatsApp', exact: true }).click();
      await page.getByRole('img', { name: 'QR untuk menghubungkan WhatsApp outlet' }).waitFor();
      await page.screenshot({ path: path.join(output, `${name}-pairing.png`), fullPage: true });
      assert.equal(await page.locator('.wa-qr').evaluate(el => el.complete && el.naturalWidth > 0), true);
      const pairingBounds = await page.evaluate(() => {
        const dialog = document.querySelector('.wa-device-close').closest('.fi-modal-window').getBoundingClientRect();
        const footer = document.querySelector('.wa-device-footer').getBoundingClientRect();
        return { top: dialog.top, bottom: dialog.bottom, footerBottom: footer.bottom, height: innerHeight };
      });
      assert.ok(pairingBounds.top >= 0 && pairingBounds.bottom <= pairingBounds.height && pairingBounds.footerBottom <= pairingBounds.height);
      // Observe every 40ms across slow Livewire requests to catch transient close-button changes.
      await page.route('**/livewire/update', async route => { await delay(400); await route.continue(); });
      await page.evaluate(() => {
        const close = document.querySelector('.wa-device-close');
        window.closeSamples = []; window.originalClose = close;
        window.closeTimer = setInterval(() => {
          const el = document.querySelector('.wa-device-close'), box = el.getBoundingClientRect(), style = getComputedStyle(el);
          window.closeSamples.push({ same: el === window.originalClose, disabled: el.disabled, width: box.width,
            opacity: style.opacity, visible: style.visibility !== 'hidden' && style.display !== 'none', icon: !!el.querySelector('svg') });
        }, 40);
      });
      await delay(5500);
      const samples = await page.evaluate(() => { clearInterval(window.closeTimer); return window.closeSamples; });
      assert.ok(samples.length > 80);
      assert.ok(samples.every(s => s.same && !s.disabled && s.visible && s.icon && s.width === samples[0].width && s.opacity === samples[0].opacity));
      await page.unrouteAll({ behavior: 'wait' });
      checks.push({ variant: name, close_stable_samples: samples.length });
      await page.getByRole('button', { name: 'Tutup perangkat WhatsApp', exact: true }).click();
      await page.locator('.wa-topline').getByRole('button').click();
      await fetch('http://127.0.0.1:30209/qa/open');
      await page.locator('.wa-device-summary').getByText('Terhubung', { exact: true }).waitFor();
      await Promise.all([
        page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().postData()?.includes('reconnectDevice')),
        page.getByRole('button', { name: 'Pulihkan koneksi', exact: true }).click(),
      ]);
      await page.locator('.wa-device-summary').getByText('Terhubung', { exact: true }).waitFor();
      await fetch('http://127.0.0.1:30209/qa/drop');
      await page.getByRole('heading', { name: 'Memulihkan koneksi otomatis…', exact: true }).waitFor();
      await page.locator('.wa-device-summary').getByText('Terhubung', { exact: true }).waitFor();
      const layout = await page.evaluate(() => {
        const modal = document.querySelector('.wa-device-close').closest('.fi-modal-window');
        const bounds = modal.getBoundingClientRect();
        return { left: bounds.left, right: bounds.right, top: bounds.top, bottom: bounds.bottom, width: innerWidth, height: innerHeight,
          modalWidth: bounds.width, scrollWidth: modal.scrollWidth, clientWidth: modal.clientWidth,
          actions: modal.querySelectorAll('.wa-device-action').length,
          status: modal.querySelector('.wa-device-status')?.textContent?.trim() };
      });
      assert.equal(layout.actions, 2);
      assert.equal(layout.status, 'Terhubung');
      assert.ok(layout.left >= 0 && layout.right <= layout.width && layout.top >= 0 && layout.bottom <= layout.height);
      assert.ok(layout.scrollWidth <= layout.clientWidth + 1);
      await page.screenshot({ path: path.join(output, `${name}-connected.png`), fullPage: true });
      await page.getByRole('button', { name: 'Logout perangkat', exact: true }).click();
      await page.getByRole('button', { name: 'Batal', exact: true }).filter({ visible: true }).click();
      assert.equal(device.status().state, 'connected');
      await page.getByRole('button', { name: 'Logout perangkat', exact: true }).click();
      await page.getByRole('button', { name: 'Ya, logout', exact: true }).waitFor();
      await page.screenshot({ path: path.join(output, `${name}-logout-confirm.png`), fullPage: true });
      await page.getByRole('button', { name: 'Ya, logout', exact: true }).click();
      await page.getByRole('heading', { name: 'Perangkat sudah logout', exact: true }).waitFor();
      assert.equal(device.status().state, 'logged_out'); assert.equal(device.status().qr, null); assert.equal(saved.paused, true);
      assert.equal(await page.getByRole('img', { name: 'QR untuk menghubungkan WhatsApp outlet' }).count(), 0);
      const size = await page.evaluate(() => {
        const modal = document.querySelector('.wa-device-close').closest('.fi-modal-window').getBoundingClientRect();
        return { left: modal.left, right: modal.right, top: modal.top, bottom: modal.bottom, width: innerWidth, height: innerHeight };
      });
      assert.ok(size.left >= 0 && size.right <= size.width && size.top >= 0 && size.bottom <= size.height);
      await page.getByRole('button', { name: 'Hubungkan WhatsApp', exact: true }).click();
      await page.getByRole('img', { name: 'QR untuk menghubungkan WhatsApp outlet' }).waitFor();
      // Cancel pairing before testing the other role.
      await page.getByRole('button', { name: 'Batalkan penautan', exact: true }).click();
      await page.getByRole('button', { name: 'Ya, batalkan', exact: true }).click();
      await page.getByRole('heading', { name: 'Perangkat sudah logout', exact: true }).waitFor();
      checks.push({ variant: name, connect: true, reconnect: true, network_recovery: true, logout_cancel: true,
        logout: true, pair_again: true, fits_viewport: true });
      await context.close();
    }
    assert.deepEqual(errors, []);
    await fs.writeFile(path.join(output, 'browser-report.json'), JSON.stringify({ checks, errors }, null, 2));
    console.log(JSON.stringify({ checks, errors }, null, 2));
  } catch (error) {
    await fs.writeFile(path.join(output, 'browser-failure.log'), `${error.stack}\n${logs.join('')}`); throw error;
  } finally {
    await browser.close(); server.kill(); realtime.close?.(); await device.close(); gateway.closeAllConnections();
    await new Promise(resolve => gateway.close(resolve));
  }
}
run().catch(error => { console.error(error.stack); process.exitCode = 1; });
