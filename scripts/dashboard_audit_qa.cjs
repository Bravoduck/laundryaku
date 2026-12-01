/* Browser audit: read-only dashboard navigation and lab requests. No order writes or WhatsApp messages. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const fs = require('node:fs/promises');
const path = require('node:path');

async function run() {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [];
  const ownerLinks = ['Mesin Laundry', 'Data Order Laundry', 'Layanan & Harga', 'Biaya Tambahan', 'Promo', 'Pengaturan Outlet', 'Knowledge Base', 'Uji Chatbot'];
  const staffLinks = ['Mesin Laundry', 'Data Order Laundry'];
  try {
    for (const role of ['owner', 'staff']) {
      for (const mobile of [false, true]) {
        const context = await browser.newContext({ viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 980 } });
        const page = await context.newPage();
        const errors = [], failures = [], navigations = [];
        let phase = 'login';
        page.on('pageerror', error => errors.push({ message: error.message, stack: error.stack, phase }));
        page.on('response', response => { if (response.status() >= 500) failures.push({ path: new URL(response.url()).pathname, status: response.status() }); });
        page.on('requestfailed', request => { if (request.failure()?.errorText !== 'net::ERR_ABORTED') failures.push({ path: new URL(request.url()).pathname, error: request.failure()?.errorText }); });
        page.on('request', request => { if (request.isNavigationRequest() && request.frame() === page.mainFrame()) navigations.push(request.url()); });
        await page.goto('http://127.0.0.1:8000/admin/login');
        await page.getByLabel('Alamat email').fill(role === 'owner' ? (process.env.QA_EMAIL || 'admin@laundryaku.test') : (process.env.QA_STAFF_EMAIL || 'staff@laundryaku.test'));
        await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
        await page.getByRole('button', { name: 'Masuk', exact: true }).click();
        await page.waitForURL('**/admin');
        await page.getByRole('heading', { name: 'Dasbor', exact: true }).waitFor();
        const links = role === 'owner' ? ownerLinks : staffLinks;
        if (role === 'staff') {
          for (const label of ownerLinks.filter(label => !staffLinks.includes(label))) {
            if (await page.locator('aside').getByRole('link', { name: label, exact: true }).count()) throw new Error(`Staff sees owner menu: ${label}`);
          }
        }
        const navigation = [];
        for (const label of [...links, 'Dasbor']) {
          phase = `navigate ${label}`;
          if (mobile) {
            const toggle = page.locator('.fi-topbar-open-sidebar-btn');
            if (!(await page.locator('aside').evaluate(element => element.classList.contains('fi-sidebar-open')))) await toggle.click();
          }
          const link = page.locator('aside').getByRole('link', { name: label, exact: true });
          if (await link.count() !== 1) throw new Error(`Menu not unique: ${label}`);
          const destination = await link.getAttribute('href');
          const count = navigations.length;
          const started = performance.now();
          await link.click();
          await page.waitForURL(destination);
          await page.locator('main h1').waitFor();
          navigation.push({ page: label, path: new URL(destination).pathname, duration_ms: Math.round(performance.now() - started), full_document_navigation: navigations.length !== count });
        }
        // Browser history exercises Livewire cleanup and reinitialization.
        phase = 'browser history';
        await page.goBack();
        await page.locator('main h1').waitFor();
        await page.goForward();
        await page.getByRole('heading', { name: 'Dasbor', exact: true }).waitFor();
        const shortcut = page.getByRole('link', { name: 'Tambah order laundry', exact: false });
        phase = 'quick action';
        if (await shortcut.count() !== 1) throw new Error('Quick action missing or duplicated');
        const shortcutHref = await shortcut.getAttribute('href');
        const shortcutRequests = navigations.length;
        await shortcut.click();
        await page.waitForURL(shortcutHref);
        await page.getByRole('heading', { name: 'Tambah Order Laundry', exact: true }).waitFor();
        const shortcutSpa = shortcutRequests === navigations.length;
        if (!shortcutSpa) throw new Error('Quick action reloads the document');
        await page.goBack();
        await page.getByRole('heading', { name: 'Dasbor', exact: true }).waitFor();
        const details = [];
        if (role === 'owner' && !mobile) {
          for (const label of ownerLinks.filter(label => label !== 'Uji Chatbot')) {
            phase = `edit form ${label}`;
            const resourceLink = page.locator('aside').getByRole('link', { name: label, exact: true });
            const resourceHref = await resourceLink.getAttribute('href');
            await resourceLink.click();
            await page.waitForURL(resourceHref);
            await page.locator('main h1').waitFor();
            const cellLinks = page.locator('main .fi-ta-row a[href*="/edit"]');
            if (await cellLinks.count()) {
              const href = await cellLinks.first().getAttribute('href');
              await cellLinks.first().click();
              await page.waitForURL(href);
              await page.getByRole('button', { name: 'Simpan', exact: true }).waitFor();
              details.push({ page: label, edit_form_loaded: true });
            } else if (label === 'Pengaturan Outlet') {
              const edit = page.getByRole('link', { name: 'Ubah profil outlet', exact: true });
              const href = await edit.getAttribute('href');
              await edit.click();
              await page.waitForURL(href);
              await page.getByLabel('Nama Laundry / Usaha', { exact: false }).waitFor();
              details.push({ page: label, edit_form_loaded: true, visible_old_edit_label: await page.getByText('Ubah Profil Toko', { exact: true }).count() !== 0 });
            }
          }
          await page.locator('aside').getByRole('link', { name: 'Uji Chatbot', exact: true }).click();
          await page.getByLabel('Pertanyaan', { exact: true }).waitFor();
          for (const [message, expected] of [['harga setrika saja', 'Rp'], ['nomor admin', 'dihubungi'], ['halo tutup jam berapa?', 'Jam operasional'], ['selimut bau, dasar anjing', 'bahasa yang sopan']]) {
            await page.getByLabel('Pertanyaan', { exact: true }).fill(message);
            const responseWait = page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST');
            await page.getByRole('button', { name: 'Uji jawaban', exact: true }).click();
            await responseWait;
            await page.locator('div[style="white-space: pre-wrap"]').filter({ hasText: expected }).waitFor();
          }
        }
        phase = 'final screenshot';
        const output = path.resolve(__dirname, '../docs/verification');
        await fs.mkdir(output, { recursive: true });
        await page.screenshot({ path: path.join(output, `audit-${role}-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });
        if (errors.length || failures.length) throw new Error(JSON.stringify({ role, mobile, errors, failures }));
        results.push({ role, viewport: mobile ? '390x844' : '1440x980', navigation, details, quick_action_spa: shortcutSpa, history_passed: true, browser_errors: errors, failed_requests: failures });
        await context.close();
      }
    }
    await fs.writeFile(path.resolve(__dirname, '../docs/verification/dashboard-audit-20261003.json'), JSON.stringify({ kind: 'read_only_local_browser_audit', results }, null, 2));
    console.log(JSON.stringify(results));
  } finally { await browser.close(); }
}

run().catch(error => { console.error(error.stack); process.exitCode = 1; });
