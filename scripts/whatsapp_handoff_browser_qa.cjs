// Synthetic time and sends use isolated SQLite and the mock gateway, never customer WhatsApp.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { execFile, spawn } = require('node:child_process');
const root = path.resolve(__dirname, '..');
const output = path.join(root, 'docs/verification/whatsapp-handoff-20261007');
const env = { ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_URL: '',
  DB_DATABASE: path.join(root, '.codex-backups/whatsapp-inbox-20261007/qa-redesign.sqlite'), CACHE_STORE: 'array',
  LAUNDRYAKU_WHATSAPP_OUTBOUND_URL: 'http://127.0.0.1:3012/send-message', LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN: 'inbox-qa',
  LAUNDRYAKU_WHATSAPP_INBOX_ENABLED: 'true' };
function state(mode) {
  return new Promise((resolve, reject) => execFile('php', [path.join(__dirname, 'whatsapp_handoff_qa_state.php'), mode],
    { cwd: path.join(root, 'backend-laravel'), env, windowsHide: true },
    (error, stdout, stderr) => error ? reject(new Error(stderr || stdout)) : resolve(JSON.parse(stdout))));
}
async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const errors = [], checks = [];
  let timerWorker;
  try {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await page.goto('http://127.0.0.1:8011/admin/login');
    await page.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await page.getByLabel('Kata sandi', { exact: false }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL('http://127.0.0.1:8011/admin');
    await state('normal');
    await page.goto('http://127.0.0.1:8011/admin/whatsapp');
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
    await page.getByText('Ditangani oleh Anda', { exact: false }).waitFor();
    await page.getByRole('button', { name: 'Tambah 8 menit', exact: true }).click();
    await page.waitForFunction(() => /^1[56]:/.test(document.querySelector('.wa-countdown > span').textContent));
    checks.push('Adding 8 minutes increases the existing deadline');
    await page.getByRole('button', { name: 'Tangani khusus 30 menit', exact: true }).click();
    await page.getByText('Penanganan khusus ·', { exact: false }).waitFor();
    await page.getByRole('button', { name: 'Perlu admin', exact: true }).click();
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Semua', exact: true }).click();
    await page.screenshot({ path: path.join(output, 'special-desktop-light.png'), fullPage: true });
    checks.push('Special hold is visible and remains in the Perlu admin filter');
    await state('reminder');
    await page.locator('.wa-handoff-alert').waitFor();
    await page.screenshot({ path: path.join(output, 'waiting-four-minutes.png'), fullPage: true });
    checks.push('Internal customer waiting reminder appears at four minutes');
    await state('warning');
    await page.locator('.wa-countdown.is-warning').waitFor();
    await page.getByText('Perpanjang bila masih menangani pelanggan.', { exact: true }).waitFor();
    await page.screenshot({ path: path.join(output, 'warning-desktop-light.png'), fullPage: true });
    checks.push('Warning is visible in the last two minutes');
    await page.getByLabel('Tulis pesan', { exact: true }).fill('Draf yang tetap tersimpan setelah waktu habis');
    await state('near-expiry');
    await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).waitFor();
    assert.equal(await page.getByLabel('Tulis pesan', { exact: true }).inputValue(), 'Draf yang tetap tersimpan setelah waktu habis');
    assert.equal(await page.getByLabel('Tulis pesan', { exact: true }).isDisabled(), true);
    await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).click();
    await page.getByRole('button', { name: 'Tambah 8 menit', exact: true }).waitFor();
    assert.equal(await page.getByLabel('Tulis pesan', { exact: true }).inputValue(), 'Draf yang tetap tersimpan setelah waktu habis');
    checks.push('Live countdown expires automatically, locks sending, and preserves draft across retake');
    const storageState = await context.storageState();
    for (const scenario of [
      { width: 320, height: 640, dark: false }, { width: 390, height: 844, dark: true },
      { width: 844, height: 390, dark: true }, { width: 1366, height: 768, dark: false },
    ]) {
      await state('warning');
      const mobile = scenario.width < 1024;
      const screen = await browser.newContext({ storageState, viewport: scenario, hasTouch: mobile, isMobile: mobile });
      const sample = await screen.newPage();
      sample.on('pageerror', error => errors.push(error.message));
      await sample.addInitScript(dark => localStorage.setItem('theme', dark ? 'dark' : 'light'), scenario.dark);
      await sample.goto('http://127.0.0.1:8011/admin/whatsapp');
      await sample.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
      await sample.locator('.wa-countdown.is-warning').waitFor();
      await sample.waitForFunction(() => document.querySelector('.wa-workspace').getBoundingClientRect().height > 200);
      const geometry = await sample.evaluate(() => ({ width: innerWidth, scroll: document.documentElement.scrollWidth,
        transcript: document.querySelector('.wa-transcript').getBoundingClientRect().height,
        composer: document.querySelector('.wa-composer').getBoundingClientRect().toJSON(),
        send: document.querySelector('.wa-send-button').getBoundingClientRect().toJSON(), height: visualViewport.height }));
      assert.ok(geometry.scroll <= geometry.width + 1, `No horizontal overflow at ${scenario.width}`);
      assert.ok(geometry.transcript >= 25, `Transcript is usable at ${scenario.width}x${scenario.height}`);
      assert.ok(geometry.send.bottom <= geometry.height + 1, 'Send control remains visible');
      await sample.screenshot({ path: path.join(output, `warning-${scenario.width}-${scenario.dark ? 'dark' : 'light'}.png`), fullPage: true });
      checks.push(`Responsive countdown and controls at ${scenario.width}x${scenario.height}`);
      await screen.close();
    }
    await context.close();
    await state('near-expiry');
    timerWorker = spawn('php', [path.join(root, 'backend-laravel/artisan'), 'whatsapp:maintain-inbox', '--watch', '--no-send'],
      { cwd: path.join(root, 'backend-laravel'), env, windowsHide: true, stdio: 'ignore' });
    const until = Date.now() + 15000;
    let inspection;
    do {
      inspection = await state('inspect');
      if (inspection.assigned === null) break;
      await new Promise(resolve => setTimeout(resolve, 250));
    } while (Date.now() < until);
    assert.equal(inspection.assigned, null, 'Worker expires takeover with all browser contexts closed');
    assert.equal(inspection.closed, false);
    checks.push('Background worker returns to bot with every panel closed');
    assert.deepEqual(errors, []);
    checks.push('No browser JavaScript errors');
    await fs.writeFile(path.join(output, 'report.json'), JSON.stringify({ passed: true, checks, errors }, null, 2));
    console.log(JSON.stringify({ passed: true, checks }, null, 2));
  } finally { timerWorker?.kill(); await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
