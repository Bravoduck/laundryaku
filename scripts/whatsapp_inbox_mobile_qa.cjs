// Isolated mobile UI QA: SQLite and mock gateway only, no customer messages.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { spawn } = require('node:child_process');
const base = process.env.QA_URL || 'http://127.0.0.1:8011';
const output = path.resolve(process.env.QA_OUTPUT || path.join(__dirname, '../docs/verification/whatsapp-mobile-20261007'));

function injectMessage(body) {
  const root = path.resolve(__dirname, '..');
  return new Promise((resolve, reject) => {
    const child = spawn('php', [path.join(__dirname, 'whatsapp_inbox_qa_event.php')], {
      cwd: path.join(root, 'backend-laravel'), windowsHide: true,
      env: { ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_URL: '',
        DB_DATABASE: process.env.QA_DATABASE || path.join(root, '.codex-backups/whatsapp-inbox-20261007/qa-redesign.sqlite'), CACHE_STORE: 'array',
        LAUNDRYAKU_WHATSAPP_OUTBOUND_URL: 'http://127.0.0.1:3012/send-message', LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN: 'inbox-qa',
        LAUNDRYAKU_WHATSAPP_INBOX_ENABLED: 'true' },
    });
    let response = '';
    child.stdout.on('data', value => response += value);
    child.stderr.on('data', value => response += value);
    child.on('error', reject);
    child.on('close', code => code === 0 ? resolve(JSON.parse(response)) : reject(new Error(response)));
    child.stdin.end(JSON.stringify({ type: 'message', phone: '6281234567890', provider_id: `MOBILE-${Date.now()}`,
      direction: 'inbound', source: 'customer', body }));
  });
}

async function geometry(page) {
  return page.evaluate(() => {
    const box = selector => document.querySelector(selector)?.getBoundingClientRect().toJSON();
    return { width: innerWidth, height: innerHeight, visualHeight: visualViewport.height,
      scrollWidth: document.documentElement.scrollWidth, scrollHeight: document.documentElement.scrollHeight,
      workspace: box('.wa-workspace'), transcript: box('.wa-transcript'), composer: box('.wa-composer'),
      list: box('.wa-list'), back: box('.wa-back-button'), send: box('.wa-send-button') };
  });
}

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [], errors = [];
  try {
    const authContext = await browser.newContext();
    const authPage = await authContext.newPage();
    await authPage.goto(`${base}/admin/login`);
    await authPage.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await authPage.getByLabel('Kata sandi', { exact: false }).fill('password');
    await authPage.getByRole('button', { name: 'Masuk', exact: true }).click();
    await authPage.waitForURL(`${base}/admin`);
    const storageState = await authContext.storageState();
    for (const scenario of [
      { width: 320, height: 640, dark: false },
      { width: 360, height: 700, dark: false },
      { width: 390, height: 700, dark: true },
      { width: 430, height: 860, dark: false },
      { width: 844, height: 390, dark: true },
    ]) {
      const context = await browser.newContext({ storageState, viewport: scenario, hasTouch: true, isMobile: true, deviceScaleFactor: 1 });
      const page = await context.newPage();
      page.setDefaultTimeout(15000);
      page.on('pageerror', error => errors.push(error.message));
      await page.addInitScript(dark => localStorage.setItem('theme', dark ? 'dark' : 'light'), scenario.dark);
      await page.goto(`${base}/admin/whatsapp`);
      await page.getByRole('heading', { name: 'WhatsApp', exact: true }).waitFor();
      await page.getByText('Pembaruan langsung aktif', { exact: true }).waitFor();
      await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - visualViewport.height) <= 1);
      const list = await geometry(page);
      assert.ok(list.scrollWidth <= scenario.width + 1, 'No horizontal page scrolling');
      assert.ok(list.scrollHeight <= scenario.height + 1, 'No vertical page scrolling');
      assert.ok(Math.abs(list.workspace.bottom - scenario.height) <= 1, 'List uses all available height');
      const filters = await page.locator('.wa-filter').evaluateAll(elements => elements.map(el => el.getBoundingClientRect().height));
      assert.ok(filters.every(height => height >= 44), 'Filter touch targets are at least 44 px high');
      await page.screenshot({ path: path.join(output, `list-${scenario.width}-${scenario.dark ? 'dark' : 'light'}.png`) });

      await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
      await page.locator('.wa-chat-person h2').getByText('Keluarga Bu Sari', { exact: true }).waitFor();
      // Restore the unclaimed QA state if another verification run left it claimed.
      if (await page.getByRole('button', { name: 'Kembalikan ke otomatis', exact: true }).count()) {
        await page.getByRole('button', { name: 'Kembalikan ke otomatis', exact: true }).click();
      }
      await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).waitFor();
      await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - visualViewport.height) <= 1);
      const automatic = await geometry(page);
      assert.equal(await page.locator('.wa-list').isVisible(), false);
      assert.equal(await page.getByLabel('Tulis pesan').isVisible(), false, 'No inactive input taking up mobile message space');
      assert.ok(automatic.transcript.height >= Math.min(150, scenario.height - 264), 'Useful message area in automatic mode');
      assert.ok(automatic.composer.height <= 65, 'Compact composer hint in automatic mode');
      await page.screenshot({ path: path.join(output, `chat-automatic-${scenario.width}-${scenario.dark ? 'dark' : 'light'}.png`) });

      await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).click();
      await page.getByLabel('Tulis pesan').waitFor({ state: 'visible' });
      await page.waitForFunction(() => document.querySelector('.wa-composer')?.offsetHeight > 70);
      await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - visualViewport.height) <= 1);
      const manual = await geometry(page);
      assert.ok(manual.back.width >= 44 && manual.back.height >= 44, 'Back button is easy to tap');
      assert.ok(manual.send.width >= 44 && manual.send.height >= 44, 'Send button is easy to tap');
      assert.ok(manual.composer.bottom <= scenario.height + 1, 'Composer fits in viewport');
      assert.ok(manual.transcript.height >= 140, 'Useful message space while replying, including landscape');
      await page.getByLabel('Tulis pesan').fill('Draf mobile yang belum dikirim');
      await page.locator('.wa-compose-hint').getByText('30/4.000', { exact: true }).waitFor();
      await page.getByLabel('Tulis pesan').press('Enter');
      assert.equal(await page.getByLabel('Tulis pesan').inputValue(), 'Draf mobile yang belum dikirim\n', 'Enter on touch devices inserts a new line');
      await page.getByLabel('Tulis pesan').fill('Baris pertama\nBaris kedua\nBaris ketiga\nBaris keempat');
      const grown = await page.getByLabel('Tulis pesan').boundingBox();
      assert.ok(grown.height > 50 && grown.height <= 120, 'Input grows to show a multiline draft');
      await page.getByLabel('Tulis pesan').fill('Draf mobile yang belum dikirim');
      await page.screenshot({ path: path.join(output, `chat-manual-${scenario.width}-${scenario.dark ? 'dark' : 'light'}.png`) });

      await page.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
      await page.locator('.wa-details').waitFor({ state: 'visible' });
      const details = await page.locator('.wa-details').boundingBox();
      assert.ok(Math.abs(details.width - scenario.width) <= 1, 'Contact details use the full phone width');
      await page.getByRole('button', { name: 'Edit penanda', exact: true }).click();
      await page.locator('#wa-contact-label-input').waitFor({ state: 'visible' });
      assert.equal(await page.locator('.wa-details').isVisible(), true, 'Contact panel stays open behind edit modal');
      await page.locator('#wa-contact-label-input').press('Escape');
      await page.locator('#wa-contact-label-input').waitFor({ state: 'hidden' });
      assert.equal(await page.locator('.wa-details').isVisible(), true);
      await page.screenshot({ path: path.join(output, `details-${scenario.width}-${scenario.dark ? 'dark' : 'light'}.png`) });
      await page.getByRole('button', { name: 'Tutup detail', exact: true }).click();
      await page.getByRole('button', { name: 'Kembali ke daftar percakapan', exact: true }).click();
      await page.locator('.wa-list').waitFor({ state: 'visible' });
      await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
      await page.getByLabel('Tulis pesan').waitFor({ state: 'visible' });
      assert.equal(await page.getByLabel('Tulis pesan').inputValue(), 'Draf mobile yang belum dikirim', 'Back navigation preserves the draft');
      await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - visualViewport.height) <= 1);

      // Chromium does not show an OS keyboard in headless mode; simulate VisualViewport shrink and pan.
      let keyboard = null;
      let realtime = null;
      if (scenario.width === 390) {
        const draft = 'Baris pertama\nBaris kedua\nBaris ketiga\nBaris keempat';
        await page.getByLabel('Tulis pesan').fill(draft);
        const incoming = `Pesan mobile QA ${Date.now()}`;
        const started = Date.now();
        await injectMessage(incoming);
        await page.locator('.wa-transcript').getByText(incoming, { exact: true }).waitFor({ timeout: 2500 });
        assert.equal(await page.getByLabel('Tulis pesan').inputValue(), draft, 'Realtime preserves a multiline mobile draft');
        assert.ok((await page.getByLabel('Tulis pesan').boundingBox()).height > 50, 'Input remains expanded after a realtime update');
        await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - visualViewport.height) <= 1);
        realtime = { latencyMs: Date.now() - started, draftPreserved: true, fullHeightPreserved: true };
        await page.locator('.wa-transcript').evaluate(element => { element.scrollTop = 0; });
        await page.waitForFunction(() => !window.Alpine.$data(document.querySelector('.wa')).atBottom);
        const second = `Pesan mobile saat membaca ${Date.now()}`;
        await injectMessage(second);
        await page.getByRole('button', { name: 'Pesan terbaru', exact: true }).waitFor();
        assert.equal(await page.locator('.wa-transcript').evaluate(element => element.scrollTop), 0, 'Incoming message preserves reading position');
        await page.getByRole('button', { name: 'Pesan terbaru', exact: true }).click();
        await page.waitForFunction(() => {
          const element = document.querySelector('.wa-transcript');
          return element.scrollHeight - element.scrollTop - element.clientHeight < 5;
        });
        await page.getByLabel('Tulis pesan').fill('Draf mobile yang belum dikirim');
        await page.setViewportSize({ width: 844, height: 390 });
        await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - visualViewport.height) <= 1);
        assert.ok((await geometry(page)).transcript.height >= 140, 'Rotation keeps a usable message area');
        assert.equal(await page.getByLabel('Tulis pesan').inputValue(), 'Draf mobile yang belum dikirim', 'Rotation preserves the draft');
        await page.setViewportSize({ width: scenario.width, height: scenario.height });
        await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - visualViewport.height) <= 1);
        await page.getByLabel('Tulis pesan').focus();
        await page.evaluate(() => {
          Object.defineProperty(visualViewport, 'height', { configurable: true, value: 380 });
          Object.defineProperty(visualViewport, 'offsetTop', { configurable: true, value: 45 });
          visualViewport.dispatchEvent(new Event('resize'));
        });
        await page.waitForFunction(() => document.querySelector('.wa').classList.contains('wa-keyboard-open'));
        await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - 425) <= 1);
        keyboard = await geometry(page);
        assert.ok(keyboard.workspace.top >= 45, 'Chat header stays inside the panned visible viewport');
        assert.ok(keyboard.composer.bottom <= 425, 'Input stays above the simulated keyboard');
        assert.ok(keyboard.transcript.height >= 140, 'Keyboard leaves usable message space');
        assert.equal(await page.getByLabel('Tulis pesan').inputValue(), 'Draf mobile yang belum dikirim');
        await page.screenshot({ path: path.join(output, 'chat-keyboard-390-dark.png') });
        await page.evaluate(() => {
          delete visualViewport.height; delete visualViewport.offsetTop;
          visualViewport.dispatchEvent(new Event('resize'));
        });
        await page.waitForFunction(() => !document.querySelector('.wa').classList.contains('wa-keyboard-open'));
        await page.waitForFunction(() => Math.abs(document.querySelector('.wa-workspace').getBoundingClientRect().bottom - visualViewport.height) <= 1);
      }
      await page.getByLabel('Tulis pesan').fill('');
      await page.getByRole('button', { name: 'Kembalikan ke otomatis', exact: true }).click();
      await page.getByRole('button', { name: 'Ambil alih chat', exact: true }).waitFor();
      results.push({ scenario, list, automatic, manual, keyboard, realtime, passed: true });
      console.log(`Mobile UI verified: ${scenario.width}x${scenario.height}, ${scenario.dark ? 'dark' : 'light'}`);
      await context.close();
    }
    assert.deepEqual(errors, []);
  } finally {
    await fs.writeFile(path.join(output, 'results.json'), JSON.stringify({ results, errors }, null, 2));
    await browser.close();
  }
}
run().catch(error => { console.error(error.stack); process.exitCode = 1; });
