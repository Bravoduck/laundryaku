const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

const base = 'http://127.0.0.1:8014';
const output = path.resolve(__dirname, '../docs/verification/order-identity-20261008');

async function login(page, role) {
  await page.goto(`${base}/admin/login`);
  await page.getByLabel('Alamat email').fill(`${role}@order-identity.test`);
  await page.getByLabel('Kata sandi', { exact: false }).fill('password');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL(`${base}/admin`);
}

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const errors = [];
  const results = [];
  try {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    const page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await login(page, 'owner');
    await page.getByRole('link', { name: 'Data Order Laundry', exact: true }).click();
    await page.waitForURL(`${base}/admin/orders`);
    const wantedLinks = page.locator('a[href$="/admin/orders/ORD-QA0123/edit"]');
    assert.ok(await wantedLinks.count() > 0, 'The order table must generate Order ID URLs');
    // Every matched link is a cell of this same order and points to the same exact URL.
    await wantedLinks.first().click();
    await page.waitForURL(`${base}/admin/orders/ORD-QA0123/edit`);
    assert.equal(await page.getByLabel('Order ID', { exact: true }).inputValue(), 'ORD-QA0123');
    await page.screenshot({ path: path.join(output, 'desktop-order-id.png'), fullPage: true });
    results.push({ check: 'owner table link opens exact order', url: page.url(), passed: true });

    await page.getByRole('link', { name: 'WhatsApp', exact: true }).click();
    await page.waitForURL(`${base}/admin/whatsapp`);
    await page.getByRole('button', { name: 'Buka percakapan Kontak QA Order ID', exact: true }).click();
    if (!(await page.locator('.wa-details').isVisible())) {
      await page.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
    }
    const cards = page.locator('.wa-order-list');
    await cards.getByText('ORD-QA0123', { exact: true }).waitFor();
    await cards.getByText('ORD-QA0456', { exact: true }).waitFor();
    const cardLinks = await cards.locator('a').evaluateAll(links => links.map(link => link.getAttribute('href')));
    assert.ok(cardLinks.every(url => /\/orders\/ORD-QA0(?:123|456)\/edit$/.test(url)));
    const claim = page.getByRole('button', { name: 'Ambil alih chat', exact: true });
    if (await claim.count() === 1) await claim.click();
    const reply = page.getByRole('button', { name: 'Siapkan balasan status ORD-QA0456', exact: true });
    await reply.waitFor();
    await reply.click();
    const composer = page.getByRole('textbox', { name: 'Tulis pesan', exact: true });
    await composer.waitFor();
    await page.waitForFunction(() => document.querySelector('#wa-message')?.value.includes('ORD-QA0456'));
    const draft = await composer.inputValue();
    assert.ok(draft.includes('ORD-QA0456'));
    assert.ok(!draft.includes('ORD-QA0123'));
    results.push({ check: 'WhatsApp links and selected-order reply use Order ID', links: cardLinks, draft, passed: true });
    if (!(await page.locator('.wa-details').isVisible())) {
      await page.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
    }
    await page.screenshot({ path: path.join(output, 'whatsapp-order-id.png'), fullPage: true });
    const secondCard = cards.locator('.wa-order-card').filter({ hasText: 'ORD-QA0456' });
    await secondCard.getByRole('link', { name: 'Buka detail', exact: true }).click();
    await page.waitForURL(`${base}/admin/orders/ORD-QA0456/edit`);
    assert.equal(await page.getByLabel('Order ID', { exact: true }).inputValue(), 'ORD-QA0456');
    results.push({ check: 'WhatsApp detail opens selected order', url: page.url(), passed: true });

    const staffContext = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const staffPage = await staffContext.newPage();
    staffPage.on('pageerror', error => errors.push(error.message));
    await login(staffPage, 'staff');
    await staffPage.goto(`${base}/admin/orders/ORD-QA0123/edit`);
    assert.equal(await staffPage.getByLabel('Order ID', { exact: true }).inputValue(), 'ORD-QA0123');
    const sidebarOverlay = staffPage.locator('.fi-sidebar-close-overlay');
    if (await sidebarOverlay.isVisible()) {
      await sidebarOverlay.click({ position: { x: 370, y: 100 } });
      await sidebarOverlay.waitFor({ state: 'hidden' });
    }
    assert.ok(await staffPage.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
    await staffPage.screenshot({ path: path.join(output, 'mobile-order-id.png'), fullPage: true });
    results.push({ check: 'staff can open Order ID on mobile', url: staffPage.url(), passed: true });
    for (const suffix of ['1', 'ORD-ABSENT']) {
      const response = await staffPage.goto(`${base}/admin/orders/${suffix}/edit`);
      assert.equal(response.status(), 404);
    }
    results.push({ check: 'numeric and unknown order URLs return 404', passed: true });
    assert.deepEqual(errors, []);
    await fs.writeFile(path.join(output, 'browser-results.json'), JSON.stringify({ results, javascript_errors: errors }, null, 2));
    console.log(JSON.stringify({ results, javascript_errors: errors }, null, 2));
  } catch (error) {
    console.error(error);
    for (const context of browser.contexts()) {
      for (const page of context.pages()) {
        console.error('Diagnostic URL:', page.url());
        console.error(await page.locator('main').ariaSnapshot().catch(() => 'No main element'));
        await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }).catch(() => {});
      }
    }
    throw error;
  } finally {
    await browser.close();
  }
}

run().catch(() => { process.exitCode = 1; });
