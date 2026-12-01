// Regression QA: isolated SQLite and mock gateway, never the operational database.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const { spawn } = require('node:child_process');
const root = path.resolve(__dirname, '..');
const base = process.env.QA_URL || 'http://127.0.0.1:18138';
const output = path.join(root, 'docs/verification/whatsapp-responsive-20261008');
const checks = [], errors = [];
async function press(locator, touch) { if (touch) await locator.tap(); else await locator.click(); }
const env = { ...process.env, APP_ENV: 'testing', DB_CONNECTION: 'sqlite', DB_URL: '',
  DB_DATABASE: path.join(root, '.codex-backups/whatsapp-responsive-20261008/whatsapp-inbox-20261007.sqlite'),
  CACHE_STORE: 'array', LAUNDRYAKU_WHATSAPP_OUTBOUND_URL: 'http://127.0.0.1:3012/send-message',
  LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN: 'inbox-qa', LAUNDRYAKU_WHATSAPP_INBOX_ENABLED: 'true' };

async function check(name, action) {
  try { const result = await action(); checks.push({ name, passed: true, result }); console.log(`PASS ${name}`); }
  catch (error) { checks.push({ name, passed: false, error: error.message }); console.log(`FAIL ${name}: ${error.message}`); }
}
function inject(body) {
  return new Promise((resolve, reject) => {
    const child = spawn('php', [path.join(__dirname, 'whatsapp_inbox_qa_event.php')], { cwd: path.join(root, 'backend-laravel'), env, windowsHide: true });
    let output = '';
    child.stdout.on('data', data => output += data); child.stderr.on('data', data => output += data);
    child.on('error', reject); child.on('close', code => code ? reject(new Error(output)) : resolve(output));
    child.stdin.end(JSON.stringify({ type: 'message', phone: '6281234567890', provider_id: `STABILITY-${Date.now()}`,
      direction: 'inbound', source: 'customer', body }));
  });
}
async function ui(page) {
  return page.evaluate(() => {
    const box = selector => document.querySelector(selector)?.getBoundingClientRect().toJSON();
    const wa = document.querySelector('.wa');
    const color = el => { const s = getComputedStyle(el); return { color: s.color, background: s.backgroundColor, border: s.borderColor }; };
    return { theme: document.documentElement.classList.contains('dark'), width: innerWidth, height: innerHeight,
      scrollWidth: document.documentElement.scrollWidth, scrollHeight: document.documentElement.scrollHeight,
      detailsOpen: wa && window.Alpine.$data(wa).detailsOpen,
      workspace: box('.wa-workspace'), chat: box('.wa-chat'), list: box('.wa-list'), details: box('.wa-details'),
      rootColor: wa && color(wa), transcriptColor: document.querySelector('.wa-transcript') && color(document.querySelector('.wa-transcript')),
      cssCount: [...document.querySelectorAll('style')].filter(s => s.textContent.includes('--wa-bg')).length };
  });
}
async function navigate(page, label) {
  const opener = page.locator('.fi-topbar-open-sidebar-btn');
  if (!(await opener.isVisible()) && page.viewportSize().width < 1024 && await page.locator('.wa-back-button').isVisible()) {
    await page.locator('.wa-back-button').click();
    await opener.waitFor({ state: 'visible' });
  }
  if (await opener.isVisible()) await opener.click();
  const link = page.locator('.fi-sidebar').getByRole('link', { name: label, exact: true });
  assert.equal(await link.count(), 1);
  await link.click();
  await page.waitForURL(label === 'WhatsApp' ? `${base}/admin/whatsapp` : `${base}/admin`);
  await page.getByRole('heading', { name: label, exact: true }).waitFor({ state: 'attached' });
}
async function delayedNavigation(page) {
  const opener = page.locator('.fi-topbar-open-sidebar-btn');
  if (!(await opener.isVisible()) && page.viewportSize().width < 1024 && await page.locator('.wa-back-button').isVisible()) {
    await page.locator('.wa-back-button').click();
    await opener.waitFor({ state: 'visible' });
  }
  let release;
  let fetched;
  let fulfilled;
  const gate = new Promise(resolve => release = resolve);
  const ready = new Promise(resolve => fetched = resolve);
  const delivered = new Promise(resolve => fulfilled = resolve);
  let held = false;
  await page.route('**/livewire/update', async route => {
    const request = route.request().postDataJSON();
    const sync = request.components.some(component => component.calls.some(call => call.method === 'syncInbox'));
    if (held || !sync) { await route.continue(); return; }
    held = true;
    const response = await route.fetch();
    fetched();
    await gate;
    await route.fulfill({ response });
    fulfilled();
  });
  try {
    await page.evaluate(() => { Alpine.$data(document.querySelector('.wa')).sync(); });
    await ready;
    await navigate(page, 'Dasbor');
    release();
    await delivered;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.equal(await page.locator('.wa').count(), 0);
  } finally { release(); await page.unroute('**/livewire/update'); }
  await navigate(page, 'WhatsApp');
  await page.getByText('Pembaruan langsung aktif', { exact: true }).waitFor();
}
async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const authContext = await browser.newContext();
    const authPage = await authContext.newPage();
    await authPage.goto(`${base}/admin/login`);
    await authPage.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await authPage.getByLabel('Kata sandi', { exact: false }).fill('password');
    await authPage.getByRole('button', { name: 'Masuk', exact: true }).click();
    await authPage.waitForURL(`${base}/admin`);
    const storageState = { cookies: (await authContext.storageState()).cookies, origins: [] };
    const scenarios = process.argv.includes('--repro') || process.argv.includes('--focused')
      ? [{ width: 390, height: 844, touch: true, theme: 'dark' }]
      : [
        { width: 320, height: 740, touch: true, theme: 'light' },
        { width: 390, height: 844, touch: true, theme: 'dark' },
        { width: 390, height: 844, touch: false, theme: 'dark' },
        { width: 430, height: 932, touch: true, theme: 'light' },
        { width: 844, height: 390, touch: true, theme: 'dark' },
        { width: 768, height: 1024, touch: true, theme: 'light' },
        { width: 1024, height: 768, touch: true, theme: 'dark' },
        { width: 1280, height: 800, touch: false, theme: 'light' },
        { width: 1440, height: 900, touch: false, theme: 'dark' },
        { width: 1920, height: 1080, touch: false, theme: 'light' },
      ];
    for (const scenario of scenarios) {
      const name = `${scenario.width}-${scenario.theme}-${scenario.touch ? 'touch' : 'mouse'}`;
      const context = await browser.newContext({ storageState, viewport: scenario, hasTouch: scenario.touch,
        isMobile: scenario.touch, deviceScaleFactor: 1, colorScheme: scenario.theme });
      await context.addInitScript(theme => localStorage.setItem('theme', theme), scenario.theme);
      const page = await context.newPage(); page.setDefaultTimeout(10000);
      page.on('pageerror', error => errors.push({ scenario: name, message: error.message, stack: error.stack }));
      await page.goto(`${base}/admin/whatsapp`);
      await page.getByText('Pembaruan langsung aktif', { exact: true }).waitFor();
      await press(page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }), scenario.touch);
      await page.locator('.wa-chat-person h2').getByText('Keluarga Bu Sari', { exact: true }).waitFor();
      await press(page.getByRole('button', { name: 'Detail kontak dan order', exact: true }), scenario.touch);
      await page.locator('.wa-details').waitFor({ state: 'visible' });
      const initial = await ui(page);
      if (scenario.width === 390) {
        await check(`${name}: open contact panel follows overlay breakpoint and focus after resize`, async () => {
          await page.setViewportSize({ width: 1600, height: 900 });
          await page.waitForFunction(() => document.querySelector('.wa-details')?.getAttribute('role') === 'complementary');
          assert.equal(await page.locator('.wa-details').getAttribute('role'), 'complementary');
          assert.equal(await page.locator('.wa-details').getAttribute('aria-modal'), 'false');
          await page.locator('.wa-details-button').focus();
          assert.equal(await page.locator('.wa-details-button').evaluate(el => document.activeElement === el), true, 'Desktop contact panel must release the focus trap');
          await page.setViewportSize({ width: scenario.width, height: scenario.height });
          await page.waitForFunction(() => document.querySelector('.wa-details')?.getAttribute('role') === 'dialog');
          assert.equal(await page.locator('.wa-details').getAttribute('role'), 'dialog');
          assert.equal(await page.locator('.wa-details').getAttribute('aria-modal'), 'true');
        });
        await page.setViewportSize({ width: scenario.width, height: scenario.height });
      }
      await check(`${name}: contact panel survives realtime render`, async () => {
        const text = `Stability realtime ${Date.now()}`;
        await inject(text);
        await page.locator('.wa-transcript').getByText(text, { exact: true }).waitFor({ state: 'attached' });
        const after = await ui(page);
        assert.equal(after.detailsOpen, true, JSON.stringify(after));
        assert.equal(await page.locator('.wa-details').isVisible(), true);
        assert.deepEqual(after.rootColor, initial.rootColor);
        assert.deepEqual(after.transcriptColor, initial.transcriptColor);
        return { initial, after };
      });
      await check(`${name}: contact panel survives status refresh`, async () => {
        await page.evaluate(async () => { await Livewire.find(document.querySelector('.fi-page').getAttribute('wire:id')).refreshInbox(true); });
        const after = await ui(page);
        assert.equal(after.detailsOpen, true, JSON.stringify(after));
        assert.equal(await page.locator('.wa-details').isVisible(), true);
        assert.deepEqual(after.rootColor, initial.rootColor);
        return after;
      });
      await check(`${name}: repeated conversation selection preserves open details`, async () => {
        await page.evaluate(async () => { const wire = Alpine.$data(document.querySelector('.wa')).$wire; await wire.selectConversation(wire.selectedId); });
        assert.equal(await page.locator('.wa-details').isVisible(), true, 'Repeated or delayed selection of the same contact must preserve the panel');
      });
      await check(`${name}: stale events from another page do not close the contact panel`, async () => {
        await page.evaluate(() => window.dispatchEvent(new CustomEvent('wa-conversation-opened', { detail: { inboxId: 'departed-page' } })));
        assert.equal(await page.locator('.wa-details').isVisible(), true);
      });
      await check(`${name}: theme remains consistent across refresh and panel actions`, async () => {
        const other = scenario.theme === 'dark' ? 'light' : 'dark';
        await page.evaluate(theme => window.dispatchEvent(new CustomEvent('theme-changed', { detail: theme })), other);
        await page.waitForFunction(dark => document.documentElement.classList.contains('dark') === dark, other === 'dark');
        await page.evaluate(async () => { await Alpine.$data(document.querySelector('.wa')).$wire.syncInbox(); });
        assert.equal(await page.locator('.wa-details').isVisible(), true);
        assert.equal(await page.locator('.wa').evaluate(el => getComputedStyle(el).colorScheme), other);
        await page.evaluate(theme => window.dispatchEvent(new CustomEvent('theme-changed', { detail: theme })), scenario.theme);
        await page.waitForFunction(dark => document.documentElement.classList.contains('dark') === dark, scenario.theme === 'dark');
        assert.deepEqual((await ui(page)).rootColor, initial.rootColor);
      });
      if (!(await page.locator('.wa-details').isVisible())) await page.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
      await check(`${name}: label modal stays open during sync and returns to details`, async () => {
        await press(page.getByRole('button', { name: 'Edit penanda', exact: true }), scenario.touch);
        const input = page.locator('#wa-contact-label-input');
        await input.waitFor({ state: 'visible' });
        await input.fill('Draf penanda QA');
        const text = `Modal realtime ${Date.now()}`;
        await inject(text);
        await page.locator('.wa-transcript').getByText(text, { exact: true }).waitFor({ state: 'attached' });
        assert.equal(await input.isVisible(), true);
        assert.equal(await input.inputValue(), 'Draf penanda QA');
        await input.press('Escape');
        await input.waitFor({ state: 'hidden' });
        assert.equal(await page.locator('.wa-details').isVisible(), true);
      });
      if (await page.locator('.wa-details').isVisible()) await page.getByRole('button', { name: 'Tutup detail', exact: true }).click();
      await page.screenshot({ path: path.join(output, `chat-${name}.png`) });
      await check(`${name}: delayed chat response after SPA navigation causes no errors`, async () => {
        const before = errors.length;
        await delayedNavigation(page);
        assert.equal(errors.length, before, JSON.stringify(errors.slice(before)));
      });
      await check(`${name}: SPA return restores theme, styles and working contact panel`, async () => {
        for (let cycle = 0; cycle < 2; cycle++) {
          await navigate(page, 'Dasbor');
          assert.equal(await page.locator('.wa').count(), 0);
          await navigate(page, 'WhatsApp');
          await page.getByText('Pembaruan langsung aktif', { exact: true }).waitFor();
          await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
          await page.locator('.wa-chat-person h2').getByText('Keluarga Bu Sari', { exact: true }).waitFor();
          await page.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
          await page.locator('.wa-details').waitFor({ state: 'visible' });
          const after = await ui(page);
          assert.equal(after.theme, scenario.theme === 'dark');
          assert.deepEqual(after.rootColor, initial.rootColor);
          assert.equal(after.cssCount, 1);
          const text = `SPA realtime ${Date.now()}`;
          await inject(text);
          await page.locator('.wa-transcript').getByText(text, { exact: true }).waitFor({ state: 'attached' });
          assert.equal(await page.locator('.wa-details').isVisible(), true, JSON.stringify(await ui(page)));
          await page.getByRole('button', { name: 'Tutup detail', exact: true }).click();
        }
        return await ui(page);
      });
      await context.close();
    }
    assert.deepEqual(errors, []);
  } finally {
    await fs.writeFile(path.join(output, process.argv.includes('--repro') ? 'before-results.json' : process.argv.includes('--focused') ? 'focused-results.json' : 'stability-results.json'), JSON.stringify({ checks, errors }, null, 2));
    await browser.close();
  }
  if (checks.some(check => !check.passed)) process.exitCode = 1;
}
run().catch(error => { console.error(error.stack); process.exitCode = 1; });
