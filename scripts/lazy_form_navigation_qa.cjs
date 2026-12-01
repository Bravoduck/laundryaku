// Exercise a pending form asset during a refresh and subsequent SPA navigation.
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
  const page = await context.newPage(); page.setDefaultTimeout(8000);
  page.on('pageerror', e => errors.push({ message: e.message, stack: e.stack, url: page.url() }));
  await page.goto(`${base}/admin/login`);
  await page.getByLabel('Alamat email').fill('admin@laundryaku.test');
  await page.getByLabel('Kata sandi', { exact: false }).fill('password');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL(`${base}/admin`);
  let release, finish, markFetched;
  const gate = new Promise(resolve => release = resolve), fetched = new Promise(resolve => markFetched = resolve), delivered = new Promise(resolve => finish = resolve);
  await page.route('**/js/filament/forms/components/textarea.js*', async route => {
   const response = await route.fetch(); markFetched(); await gate; await route.fulfill({ response }); finish();
  });
  try {
   await page.goto(`${base}/admin/services/create`);
   await fetched;
   await page.evaluate(async () => { await Livewire.find(document.querySelector('.fi-page').getAttribute('wire:id')).$refresh(); });
   await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
   checks.push({ check: 'Pending textarea asset survives a form refresh', passed: errors.length === 0 });
   await page.locator('.fi-sidebar').getByRole('link', { name: 'Layanan & Harga', exact: true }).click();
   await page.waitForURL(`${base}/admin/services`);
   release(); await delivered;
   await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
   checks.push({ check: 'Late textarea asset does not initialize a departed form', passed: errors.length === 0 });
  } finally { release(); await delivered; await page.unroute('**/js/filament/forms/components/textarea.js*'); }
  await page.goto(`${base}/admin/services/create`);
  const description = page.getByLabel('Deskripsi', { exact: true });
  await description.fill('Draf formulir setelah aset selesai dimuat');
  assert.equal(await description.inputValue(), 'Draf formulir setelah aset selesai dimuat');
  checks.push({ check: 'Textarea remains usable when returning to the form', passed: true });

  let releaseAttached, finishAttached, markAttachedFetched;
  const attachedGate = new Promise(resolve => releaseAttached = resolve), attachedFetched = new Promise(resolve => markAttachedFetched = resolve), attachedDelivered = new Promise(resolve => finishAttached = resolve);
  await page.route('**/js/filament/forms/components/textarea.js*', async route => {
   const response = await route.fetch(); markAttachedFetched(); await attachedGate; await route.fulfill({ response }); finishAttached();
  });
  try {
   await page.goto(`${base}/admin/services/create`);
   await attachedFetched;
   await page.evaluate(async () => { await Livewire.find(document.querySelector('.fi-page').getAttribute('wire:id')).$refresh(); });
   releaseAttached(); await attachedDelivered;
   await page.waitForFunction(() => typeof Alpine.$data(document.querySelector('textarea')).state !== 'undefined');
   await page.getByLabel('Deskripsi', { exact: true }).fill('Aset tertunda tetap mengikat draf');
   await page.waitForFunction(() => Livewire.find(document.querySelector('.fi-page').getAttribute('wire:id')).data.description === 'Aset tertunda tetap mengikat draf');
   checks.push({ check: 'Pending field initializes and binds its draft after the asset arrives', passed: errors.length === 0 });
  } finally { releaseAttached(); await attachedDelivered; await page.unroute('**/js/filament/forms/components/textarea.js*'); }
 } finally {
  await fs.writeFile(path.join(output, process.argv.includes('--before') ? 'lazy-form-before-results.json' : 'lazy-form-results.json'), JSON.stringify({ checks, errors }, null, 2));
  console.log(JSON.stringify({ checks, errors: errors.map(e => e.message) })); await browser.close();
 }
 if (errors.length || checks.some(c => !c.passed)) process.exitCode = 1;
})().catch(error => { console.error(error.message); process.exitCode = 1; });
