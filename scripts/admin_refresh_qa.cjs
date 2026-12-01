/* Verify real Livewire polling, SPA cleanup, and offline behavior on isolated QA data. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

async function run() {
  const base = process.env.QA_URL || 'http://127.0.0.1:8010';
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [];
  const errors = [];
  try {
    const context = await browser.newContext({ viewport: { width: 1440, height: 980 } });
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    page.on('pageerror', error => errors.push(error.message));
    await page.clock.install();
    await page.goto(`${base}/admin/login`);
    await page.getByLabel('Alamat email').fill(process.env.QA_EMAIL || 'admin@laundryaku.test');
    await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/admin`);
    const payloads = [];
    page.on('request', request => {
      if (request.url().includes('/livewire/update') && request.method() === 'POST') {
        payloads.push(...request.postDataJSON().components.map(component => JSON.parse(component.snapshot).memo.name));
      }
    });
    for (const [route, heading, interval, component] of [
      ['/admin/orders', 'Data Order Laundry', 30, 'app.filament.resources.order-resource.pages.list-orders'],
      ['/admin/machines', 'Daftar Mesin Laundry', 30, 'app.filament.resources.machine-resource.pages.list-machines'],
      ['/admin/knowledge-bases', 'Knowledge Base Chatbot', 30, 'app.filament.widgets.chatbot-readiness-widget'],
      ['/admin/outlet-settings', 'Pengaturan Outlet', 60, 'app.filament.resources.outlet-setting-resource.pages.list-outlet-settings'],
    ]) {
      await page.evaluate(url => Livewire.navigate(url), `${base}${route}`);
      await page.waitForURL(`${base}${route}`);
      await page.getByRole('heading', { name: heading, exact: true }).waitFor();
      const directives = await page.locator('[wire\\:id]').evaluateAll(elements => elements.flatMap(root => [...root.querySelectorAll('*'), root]).flatMap(el => [...el.attributes].map(attr => attr.name).filter(name => name.startsWith('wire:poll.'))));
      assert.ok(directives.includes(`wire:poll.${interval}s.visible`));
      payloads.length = 0;
      const responseReady = page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST');
      await page.clock.fastForward((interval + 1) * 1000);
      const response = await responseReady;
      assert.equal(response.status(), 200);
      await response.finished();
      assert.ok(payloads.includes(component), `Expected refresh component on ${route}`);
      assert.ok(payloads.every(name => name === component), `Old SPA page timers must stop: ${payloads}`);
      assert.equal(page.url(), `${base}${route}`);
      results.push({ route, interval_seconds: interval, components: [...new Set(payloads)], full_reload: false, old_page_pollers: false, passed: true });
      console.log(JSON.stringify(results.at(-1)));
    }
    // Use the browser's actual offline event; ticking must not issue requests.
    await page.evaluate(() => window.dispatchEvent(new Event('offline')));
    payloads.length = 0;
    await page.clock.fastForward(61000);
    assert.deepEqual(payloads, []);
    await page.evaluate(() => window.dispatchEvent(new Event('online')));
    const resumed = page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST');
    await page.clock.fastForward(61000);
    assert.equal((await resumed).status(), 200);
    results.push({ check: 'Polling pauses offline and resumes online', passed: true });
    assert.deepEqual(errors, []);
    await fs.writeFile(path.resolve(__dirname, '../docs/verification/ux-performance-20261007/refresh.json'), JSON.stringify({ checks: results.length, results, errors }, null, 2));
    console.log(JSON.stringify({ checks: results.length, results, errors }));
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error.stack); process.exitCode = 1; });
