// Browser checks use isolated SQLite and the mock gateway; no customer is contacted.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { spawn } = require('node:child_process');
const root = path.resolve(__dirname, '..');
const base = 'http://127.0.0.1:8011';
const output = path.join(root, 'docs/verification/whatsapp-inbox-realtime-20261007');
const env = { ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_URL: '',
  DB_DATABASE: path.join(root, '.codex-backups/whatsapp-inbox-20261007/qa-redesign.sqlite'),
  CACHE_STORE: 'array', LAUNDRYAKU_WHATSAPP_OUTBOUND_URL: 'http://127.0.0.1:3012/send-message',
  LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN: 'inbox-qa', LAUNDRYAKU_WHATSAPP_INBOX_ENABLED: 'true' };

function inject(event) {
  return new Promise((resolve, reject) => {
    const child = spawn('php', [path.join(__dirname, 'whatsapp_inbox_qa_event.php')], { cwd: path.join(root, 'backend-laravel'), env, windowsHide: true });
    let text = '';
    child.stdout.on('data', value => text += value);
    child.stderr.on('data', value => text += value);
    child.on('error', reject);
    child.on('close', code => code === 0 ? resolve(text) : reject(new Error(text)));
    child.stdin.end(JSON.stringify(event));
  });
}
async function login(page, email = 'admin@laundryaku.test') {
  await page.goto(`${base}/admin/login`);
  await page.getByLabel('Alamat email').fill(email);
  await page.getByLabel('Kata sandi', { exact: false }).fill('password');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL(`${base}/admin`);
  await page.goto(`${base}/admin/whatsapp`);
  await page.getByText('Pembaruan langsung aktif', { exact: true }).waitFor();
}
async function focusStyle(page, selector) {
  await page.locator(selector).focus();
  return page.locator(selector).evaluate(el => {
    const style = getComputedStyle(el);
    return { outline: style.outlineColor, shadow: style.boxShadow, border: style.borderColor, focused: document.activeElement === el };
  });
}
async function openDetails(page) {
  if (!(await page.locator('.wa-details').isVisible())) {
    await page.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
  }
}
async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [], errors = [];
  try {
    const context = await browser.newContext({ viewport: { width: 1920, height: 1000 }, permissions: ['clipboard-read', 'clipboard-write'] });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await login(page);
    await page.getByRole('button', { name: 'Buka percakapan +6281234567891', exact: true }).click();
    assert.equal(await page.locator('.wa-chat-person').innerText(), '+6281234567891');
    await openDetails(page);
    assert.equal(await page.locator('.wa-customer-card h3').innerText(), '+6281234567891');
    assert.equal(await page.locator('.wa-details').getByText('Nomor WhatsApp', { exact: true }).count(), 0);
    assert.equal(await page.locator('.wa-details').getByText('Nama penanda', { exact: true }).count(), 0);
    await page.getByRole('button', { name: 'Salin nomor WhatsApp', exact: true }).click();
    await page.getByText('Disalin', { exact: true }).waitFor();
    assert.equal(await page.evaluate(() => navigator.clipboard.readText()), '+6281234567891');
    await page.screenshot({ path: path.join(output, 'contact-without-label-light.png') });
    await page.getByRole('button', { name: 'Tambah penanda', exact: true }).click();
    await page.locator('#wa-contact-label-input').waitFor({ state: 'visible' });
    const focus = [];
    for (const dark of [false, true]) {
      await page.evaluate(value => document.documentElement.classList.toggle('dark', value), dark);
      const style = await focusStyle(page, '#wa-contact-label-input');
      assert.equal(style.shadow, 'none');
      assert.equal(style.outline, dark ? 'rgb(168, 175, 184)' : 'rgb(138, 146, 155)');
      focus.push({ field: 'contactLabel', dark, ...style });
      await page.screenshot({ path: path.join(output, `optional-label-focus-${dark ? 'dark' : 'light'}.png`) });
    }
    await page.getByRole('button', { name: 'Batal', exact: true }).filter({ visible: true }).click();
    await page.evaluate(() => document.documentElement.classList.remove('dark'));
    await page.getByRole('button', { name: 'Percakapan baru', exact: true }).click();
    await page.locator('#wa-phone').waitFor({ state: 'visible' });
    for (const dark of [false, true]) {
      await page.evaluate(value => document.documentElement.classList.toggle('dark', value), dark);
      for (const field of ['#wa-phone', '#wa-custom-name']) {
        const style = await focusStyle(page, field);
        assert.equal(style.shadow, 'none');
        assert.equal(style.outline, dark ? 'rgb(168, 175, 184)' : 'rgb(138, 146, 155)');
        focus.push({ field, dark, ...style });
      }
      await page.screenshot({ path: path.join(output, `new-chat-focus-${dark ? 'dark' : 'light'}.png`) });
    }
    await page.getByRole('button', { name: 'Batal', exact: true }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
    await page.locator('.wa-chat-person h2').getByText('Keluarga Bu Sari', { exact: true }).waitFor();
    await openDetails(page);
    await page.locator('.wa-customer-card h3').getByText('Keluarga Bu Sari', { exact: true }).waitFor();
    assert.equal(await page.locator('.wa-customer-phone').innerText(), '+6281234567890');
    await page.screenshot({ path: path.join(output, 'contact-with-label-dark.png') });
    await page.getByRole('button', { name: 'Tutup detail', exact: true }).click();
    if (await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).count()) {
      await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).click();
    }
    await page.locator('.wa-handoff').getByText('Ditangani oleh Anda', { exact: false }).waitFor();
    await page.getByLabel('Tulis pesan').fill('Draf terjaga saat pesan masuk');
    const composerStyle = await focusStyle(page, '#wa-message');
    assert.equal(composerStyle.shadow, 'none');
    results.push({ check: 'identity, copy number, neutral forms in both themes', focus, composerStyle, passed: true });

    const latencyMs = [], updateLatencyMs = [];
    for (let i = 0; i < 4; i++) {
      const text = `Pesan realtime QA ${Date.now()}-${i}`;
      const start = Date.now();
      const event = JSON.parse(await inject({ type: 'message', phone: '6281234567890', provider_id: `REALTIME-${Date.now()}-${i}`, direction: 'inbound', source: 'customer', body: text }));
      await page.locator('.wa-transcript').getByText(text, { exact: true }).waitFor({ timeout: 2500 });
      latencyMs.push(Date.now() - start);
      updateLatencyMs.push(Math.round(Date.now() - event.started_at));
      assert.equal(await page.getByLabel('Tulis pesan').inputValue(), 'Draf terjaga saat pesan masuk');
    }
    assert.ok(Math.max(...latencyMs) < 2500, `Realtime latency: ${latencyMs.join(', ')} ms`);
    results.push({ check: 'incoming messages pushed into open chat while preserving draft', latencyMs, updateLatencyMs, passed: true });

    const staffContext = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const staffPage = await staffContext.newPage();
    staffPage.on('pageerror', error => errors.push(error.message));
    await login(staffPage, 'staff@laundryaku.test');
    await staffPage.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
    await staffPage.locator('.wa-handoff').getByText('Ditangani Owner Laundryaku', { exact: false }).waitFor();
    await page.getByRole('button', { name: 'Kembalikan ke otomatis', exact: true }).click();
    await staffPage.getByRole('button', { name: 'Ambil alih chat', exact: true }).waitFor({ timeout: 2500 });
    await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).click();
    await openDetails(page);
    await page.getByRole('button', { name: 'Edit penanda', exact: true }).click();
    await page.locator('#wa-contact-label-input').fill('Penanda realtime QA');
    await page.getByRole('button', { name: 'Simpan penanda', exact: true }).click();
    await staffPage.locator('.wa-chat-person h2').getByText('Penanda realtime QA', { exact: true }).waitFor({ timeout: 2500 });
    await openDetails(page);
    await page.getByRole('button', { name: 'Edit penanda', exact: true }).click();
    await page.locator('#wa-contact-label-input').fill('Keluarga Bu Sari');
    await page.getByRole('button', { name: 'Simpan penanda', exact: true }).click();
    await page.locator('.wa-chat-person h2').getByText('Keluarga Bu Sari', { exact: true }).waitFor();
    await staffContext.close();
    results.push({ check: 'assignment and contact label sync between owner and staff', passed: true });

    let botFinished = false;
    const busyBot = fetch('http://127.0.0.1:8012/qa/slow-chatbot').then(response => {
      assert.ok(response.ok); botFinished = true;
    });
    const duringBot = `Pesan saat bot sibuk ${Date.now()}`;
    await inject({ type: 'message', phone: '6281234567890', provider_id: `BUSY-${Date.now()}`, direction: 'inbound', source: 'customer', body: duringBot });
    await page.locator('.wa-transcript').getByText(duringBot, { exact: true }).waitFor({ timeout: 2500 });
    assert.equal(botFinished, false, 'The panel receives messages while the chatbot worker is still processing');
    await busyBot;
    results.push({ check: 'slow chatbot worker does not hold up incoming messages in panel', passed: true });

    // When the stream is unavailable, fallback still updates without losing a draft.
    await page.route('http://127.0.0.1:3012/inbox/stream**', route => route.abort());
    await page.evaluate(() => window.Alpine.$data(document.querySelector('.wa')).connect());
    await page.getByText('Menyinkronkan pesan otomatis', { exact: true }).waitFor();
    const fallbackText = `Fallback QA ${Date.now()}`;
    await inject({ type: 'message', phone: '6281234567890', provider_id: `FALLBACK-${Date.now()}`, direction: 'inbound', source: 'customer', body: fallbackText });
    await page.locator('.wa-transcript').getByText(fallbackText, { exact: true }).waitFor({ timeout: 6000 });
    assert.equal(await page.getByLabel('Tulis pesan').inputValue(), 'Draf terjaga saat pesan masuk');
    await page.unroute('http://127.0.0.1:3012/inbox/stream**');
    await page.getByText('Pembaruan langsung aktif', { exact: true }).waitFor();
    results.push({ check: 'fallback and automatic reconnection preserve draft', passed: true });
    await page.getByLabel('Tulis pesan').fill('');
    await page.getByRole('button', { name: 'Kembalikan ke otomatis', exact: true }).click();
    await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).waitFor();
    assert.deepEqual(errors, []);
  } finally {
    await fs.writeFile(path.join(output, 'results.json'), JSON.stringify({ results, errors }, null, 2));
    await browser.close();
  }
  console.log(JSON.stringify({ results, errors }, null, 2));
}
run().catch(error => { console.error(error.stack); process.exitCode = 1; });
