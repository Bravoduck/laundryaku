// Keep unsent searches intact when an earlier refresh response arrives.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = process.env.QA_URL || 'http://127.0.0.1:18138';
const output = path.join(__dirname, '../docs/verification/whatsapp-responsive-20261008');
(async () => {
 const browser = await chromium.launch({ channel: 'chrome', headless: true });
 const checks = [], errors = [];
 try {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await context.addInitScript(() => localStorage.setItem('theme', 'dark'));
  const page = await context.newPage(); page.setDefaultTimeout(8000);
  page.on('pageerror', e => errors.push(e.message));
  await page.goto(`${base}/admin/login`);
  await page.getByLabel('Alamat email').fill('admin@laundryaku.test');
  await page.getByLabel('Kata sandi', { exact: false }).fill('password');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL(`${base}/admin`);
  for (const test of [
   { route: 'services', input: 'Cari', query: 'Cuci Kering', property: 'tableSearch', method: '$refresh' },
   { route: 'whatsapp', input: 'Cari percakapan', query: 'Keluarga', property: 'search', method: 'refreshInbox' },
  ]) {
   await page.goto(`${base}/admin/${test.route}`);
   if (test.route === 'whatsapp') await page.getByText('Pembaruan langsung aktif', { exact: true }).waitFor();
   const input = test.route === 'services' ? page.getByPlaceholder(test.input, { exact: true }) : page.getByLabel(test.input, { exact: true });
   await input.waitFor({ state: 'visible' });
   let ready, release, finish;
   const fetched = new Promise(resolve => ready = resolve), gate = new Promise(resolve => release = resolve), delivered = new Promise(resolve => finish = resolve);
   let held = false;
   await page.route('**/livewire/update', async route => {
    if (held || !route.request().postDataJSON().components.some(c => test.route === 'services' ? c.calls.length === 0 && JSON.parse(c.snapshot).memo.name.endsWith('.list-services') : c.calls.some(call => call.method === test.method))) { await route.continue(); return; }
    held = true;
    const response = await route.fetch(); ready(); await gate; await route.fulfill({ response }); finish();
   });
   try {
    await page.evaluate(method => { Livewire.find(document.querySelector('.fi-page').getAttribute('wire:id'))[method](); }, test.method);
    await fetched;
    await input.fill(test.query);
    release(); await delivered;
    await page.waitForFunction(({ property, query }) => Livewire.find(document.querySelector('.fi-page').getAttribute('wire:id'))[property] === query, test);
    assert.equal(await input.inputValue(), test.query);
    checks.push({ route: test.route, passed: true });
   } catch (error) { checks.push({ route: test.route, passed: false, error: error.message }); }
   finally { release(); await delivered; await page.unroute('**/livewire/update'); }
  }
 } finally {
  await fs.writeFile(path.join(output, process.argv.includes('--before') ? 'search-before-results.json' : 'search-regression-results.json'), JSON.stringify({ checks, errors }, null, 2));
  console.log(JSON.stringify({ checks, errors })); await browser.close();
 }
 if (checks.some(c => !c.passed) || errors.length) process.exitCode = 1;
})().catch(error => { console.error(error.message); process.exitCode = 1; });
