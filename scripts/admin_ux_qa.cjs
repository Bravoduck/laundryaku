/* Local UI/performance audit. Run against the isolated QA server, never live data. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

const base = process.env.QA_URL || 'http://127.0.0.1:8010';
const stage = process.argv.includes('--baseline') ? 'before' : 'after';
const output = path.resolve(__dirname, '../docs/verification/ux-performance-20261007');
const pages = [
  ['Knowledge Base', 'Knowledge Base Chatbot'],
  ['Uji Chatbot', 'Uji Chatbot'],
  ['Mesin Laundry', 'Daftar Mesin Laundry'],
  ['Data Order Laundry', 'Data Order Laundry'],
  ['Layanan & Harga', 'Layanan Laundry'],
  ['Biaya Tambahan', 'Biaya Tambahan'],
  ['Promo', 'Promo Laundry'],
  ['Pengaturan Outlet', 'Pengaturan Outlet'],
  ['Dasbor', 'Dasbor'],
];

async function openSidebar(page) {
  const toggle = page.locator('.fi-topbar-open-sidebar-btn');
  if (await toggle.isVisible()) await toggle.click();
}

async function closeSidebar(page, width) {
  const overlay = page.locator('.fi-sidebar-close-overlay');
  if (await overlay.isVisible()) {
    await overlay.click({ position: { x: width - 20, y: 100 } });
    await overlay.waitFor({ state: 'hidden' });
  }
}

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const errors = [];
  const navigation = [];
  const checks = [];
  let auth;
  try {
    for (const scenario of [
      { name: 'desktop-dark', width: 1440, height: 980, theme: 'dark' },
      { name: 'desktop-light', width: 1440, height: 980, theme: 'light' },
      { name: 'mobile-dark', width: 390, height: 844, theme: 'dark' },
    ]) {
      const context = await browser.newContext({ storageState: auth, viewport: scenario, colorScheme: scenario.theme });
      context.setDefaultTimeout(10000);
      await context.addInitScript(theme => localStorage.setItem('theme', theme), scenario.theme);
      const page = await context.newPage();
      const prefetchResponses = new Map();
      const consumedPrefetches = new Set();
      page.on('pageerror', error => errors.push(error.message));
      page.on('response', response => {
        if (response.url().startsWith(base) && response.status() >= 400) errors.push(`HTTP ${response.status()} ${response.url()}`);
        if (response.request().resourceType() === 'fetch' && response.request().method() === 'GET') prefetchResponses.set(response.url(), response);
      });
      let documents = 0;
      const externalAssets = [];
      page.on('request', request => {
        if (request.isNavigationRequest() && request.frame() === page.mainFrame()) documents++;
        if (['stylesheet', 'font', 'script'].includes(request.resourceType()) && !request.url().startsWith(base)) externalAssets.push(request.url());
      });
      await page.goto(`${base}/admin`);
      if (!auth) {
        await page.getByLabel('Alamat email').fill(process.env.QA_EMAIL || 'admin@laundryaku.test');
        await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
        await page.getByRole('button', { name: 'Masuk', exact: true }).click();
        await page.waitForURL(`${base}/admin`);
        auth = { cookies: (await context.storageState()).cookies, origins: [] };
      }
      await page.getByText('Ringkasan Hari Ini', { exact: true }).waitFor();
      const links = await page.locator('aside a').evaluateAll(elements => elements.map(el => ({ label: el.textContent.trim(), href: el.href })));

      for (let round = 0; round < 2; round++) {
        for (const [label, heading] of pages) {
          await page.mouse.move(scenario.width - 5, 5);
          await openSidebar(page);
          const target = links.filter(link => link.label === label);
          assert.equal(target.length, 1, `Unique sidebar destination: ${label}`);
          const link = page.locator('aside').getByRole('link', { name: label, exact: true });
          const prefetched = scenario.width >= 1024 && await link.getAttribute('wire:navigate.hover') !== null;
          let serverMs = null;
          const requestStarted = performance.now();
          if (prefetched) {
            let response = prefetchResponses.get(target[0].href);
            if (response && !consumedPrefetches.has(response)) {
              await link.hover();
            } else {
              [response] = await Promise.all([
                page.waitForResponse(response => response.url() === target[0].href && response.request().resourceType() === 'fetch'),
                link.hover(),
              ]);
            }
            assert.equal(response.status(), 200);
            await response.finished();
            const timing = response.request().timing();
            serverMs = Math.round(timing.responseStart - timing.requestStart);
          }
          const previousDocuments = documents;
          const started = performance.now();
          await link.click();
          await page.waitForURL(target[0].href);
          await page.getByRole('heading', { name: heading, exact: true }).waitFor();
          await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
          consumedPrefetches.add(prefetchResponses.get(target[0].href));
          const durationMs = Math.round(performance.now() - started);
          assert.equal(documents, previousDocuments, `SPA navigation: ${label}`);
          const result = { scenario: scenario.name, round, page: label, click_to_render_ms: durationMs, hover_to_render_ms: Math.round(performance.now() - requestStarted), server_ms: serverMs, hover_prefetch: prefetched, full_reload: false };
          navigation.push(result);
          await closeSidebar(page, scenario.width);
          assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1), false, `No page overflow: ${label}`);
          checks.push({ scenario: scenario.name, check: `${label}: SPA, heading, responsive layout`, passed: true });
          console.log(JSON.stringify(result));
        }
      }

      if (stage === 'after') {
        assert.deepEqual(externalAssets, [], 'Panel assets must load locally');
        checks.push({ scenario: scenario.name, check: 'All font, CSS, and JS assets load locally', passed: true });
        await page.screenshot({ path: path.join(output, `dashboard-${scenario.name}.png`), fullPage: false });
        // History must restore widgets and working Livewire interactions.
        await page.goBack();
        await page.getByRole('heading', { name: 'Pengaturan Outlet', exact: true }).waitFor();
        await page.goForward();
        await page.getByText('Ringkasan Hari Ini', { exact: true }).waitFor();
        assert.equal(await page.locator('.fi-wi-stats-overview-stat').count(), 9);
        checks.push({ scenario: scenario.name, check: 'Back/forward restores dashboard widgets', passed: true });

        // Delay one real navigation response so the actual progress indicator can be inspected.
        const loadingUrl = `${base}/admin/services?ux_loading=1`;
        await page.route(loadingUrl, async route => {
          await new Promise(resolve => setTimeout(resolve, 650));
          await route.continue();
        });
        await page.evaluate(url => Livewire.navigate(url), loadingUrl);
        const bar = page.locator('#nprogress .bar');
        await bar.waitFor({ state: 'visible' });
        const colors = await bar.evaluate(el => ({ bar: getComputedStyle(el).backgroundColor, theme: getComputedStyle(document.documentElement).getPropertyValue('--primary-500').trim(), peg: getComputedStyle(document.querySelector('#nprogress .peg')).boxShadow }));
        assert.equal(colors.bar, `rgb(${colors.theme.match(/\d+/g).join(', ')})`);
        assert.match(colors.peg, /rgb\(245, 158, 11\)/);
        await page.screenshot({ path: path.join(output, `loading-${scenario.name}.png`), fullPage: false });
        await page.waitForURL(loadingUrl);
        await page.getByRole('heading', { name: 'Layanan Laundry', exact: true }).waitFor();
        await page.locator('#nprogress').waitFor({ state: 'detached' });
        await page.unroute(loadingUrl);
        checks.push({ scenario: scenario.name, check: 'Orange loading bar/glow and completion', colors, passed: true });

        // Searching must remain responsive after repeated SPA/history navigation.
        const search = page.getByPlaceholder('Cari', { exact: true });
        await Promise.all([page.waitForResponse(r => r.url().includes('/livewire/update') && r.request().method() === 'POST'), search.fill('QA-UX-NO-MATCH')]);
        await page.getByRole('heading', { name: 'Tidak ada data yang ditemukan', exact: true }).waitFor();
        await Promise.all([page.waitForResponse(r => r.url().includes('/livewire/update') && r.request().method() === 'POST'), search.fill('')]);
        checks.push({ scenario: scenario.name, check: 'Livewire search after navigation', passed: true });

        // A clock advances browser timers only; no records are changed or submitted.
        await page.clock.install();
        await page.goto(`${base}/admin`);
        await page.getByText('Ringkasan Hari Ini', { exact: true }).waitFor();
        await closeSidebar(page, scenario.width);
        const pollPayloads = [];
        const collectPoll = request => {
          if (request.url().includes('/livewire/update') && request.method() === 'POST') {
            pollPayloads.push(...request.postDataJSON().components.map(component => JSON.parse(component.snapshot).memo.name));
          }
        };
        page.on('request', collectPoll);
        const polled = page.waitForResponse(r => r.url().includes('/livewire/update') && r.request().method() === 'POST');
        await page.clock.fastForward(31000);
        await polled;
        assert.ok(pollPayloads.includes('app.filament.widgets.business-snapshot-widget'));
        if (scenario.width >= 1024) assert.ok(pollPayloads.includes('app.filament.widgets.queue-overview-widget'));
        checks.push({ scenario: scenario.name, check: 'Visible dashboard data polls at 30 seconds', components: [...new Set(pollPayloads)], passed: true });

        await page.goto(`${base}/admin/orders/create`);
        const customer = page.getByLabel('Nama Pelanggan', { exact: false });
        await customer.fill('QA UX belum disimpan');
        const originalUrl = page.url();
        const startPolls = pollPayloads.length;
        await page.clock.fastForward(65000);
        assert.equal(await customer.inputValue(), 'QA UX belum disimpan');
        assert.equal(page.url(), originalUrl);
        assert.equal(pollPayloads.length, startPolls, 'Create form must never auto-refresh');
        checks.push({ scenario: scenario.name, check: 'Unsaved form survives 65 seconds without polling/reload', passed: true });
        page.off('request', collectPoll);
      }
      await context.close();
    }
    assert.deepEqual(errors, [], 'No JavaScript or HTTP errors');
    const times = navigation.map(result => result.click_to_render_ms).sort((a, b) => a - b);
    const summary = { checks: checks.length, navigations: navigation.length, median_ms: times[Math.floor(times.length / 2)], p95_ms: times[Math.ceil(times.length * .95) - 1], max_ms: times.at(-1), errors };
    await fs.writeFile(path.join(output, `${stage}.json`), JSON.stringify({ environment: 'Isolated SQLite QA, Chrome, local PHP with OPcache, port 8010', summary, navigation, checks }, null, 2));
    console.log(JSON.stringify(summary));
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error.stack); process.exitCode = 1; });
