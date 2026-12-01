// All browser writes target generated fixtures in the dedicated QA SQLite app.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

const base = 'http://127.0.0.1:8024';
const output = path.resolve(__dirname, '../docs/verification/order-role-access-20261009');

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [];
  const errors = [];
  let page;
  try {
    for (const role of ['staff', 'owner']) {
      for (const theme of ['dark', 'light']) {
        for (const width of [1440, 390]) {
          const context = await browser.newContext({ viewport: { width, height: width === 390 ? 844 : 1000 }, colorScheme: theme });
          await context.addInitScript(theme => localStorage.setItem('theme', theme), theme);
          page = await context.newPage();
          page.on('pageerror', error => errors.push(error.message));
          page.on('response', response => {
            if (response.status() >= 500) errors.push(`HTTP ${response.status()} ${new URL(response.url()).pathname}`);
          });
          await page.goto(`${base}/admin/login`);
          await page.getByLabel('Alamat email').fill(`${role}@order-access.test`);
          await page.getByLabel('Kata sandi', { exact: false }).fill('qa-password');
          await page.getByRole('button', { name: 'Masuk', exact: true }).click();
          await page.waitForURL(`${base}/admin`);
          await page.goto(`${base}/admin/orders`);
          await page.getByRole('heading', { name: 'Data Order Laundry', exact: true }).waitFor();
          const closeSidebar = async () => {
            const overlay = page.locator('.fi-sidebar-close-overlay');
            if (width === 390 && await overlay.isVisible()) {
              await overlay.click({ position: { x: 370, y: 120 } });
              await overlay.waitFor({ state: 'hidden' });
            }
          };
          const checkWidth = async () => {
            const size = await page.evaluate(() => ({ width: document.documentElement.clientWidth, content: document.documentElement.scrollWidth }));
            assert.ok(size.content <= size.width + 1, `Page overflow at ${width}px: ${JSON.stringify(size)}`);
          };
          await closeSidebar();
          const row = page.getByRole('row').filter({ hasText: 'ORD-QA0001' });
          assert.equal(await row.count(), 1);
          if (role === 'staff') {
            await page.getByRole('link', { name: 'Tambah Order Laundry', exact: true }).waitFor();
            assert.equal(await row.getByRole('button', { name: 'Aksi order', exact: true }).count(), 0);
            assert.equal(await page.getByRole('button', { name: 'Hapus', exact: true }).count(), 0);
            await page.getByText('Anda dapat menambah order dan melihat detail. Perubahan dan penghapusan order dikelola oleh owner.', { exact: true }).waitFor();
          } else {
            await page.getByRole('link', { name: 'Tambah Order Laundry', exact: true }).waitFor();
            await row.getByRole('button', { name: 'Aksi order', exact: true }).waitFor();
          }
          await checkWidth();
          await page.screenshot({ path: path.join(output, `${role}-${theme}-${width}-list.png`), fullPage: true });

          // Open the read-only detail page through the row's visible Detail link.
          await row.getByRole('link', { name: 'Detail', exact: true }).click();
          await page.waitForURL(`${base}/admin/orders/ORD-QA0001`);
          await page.getByRole('heading', { name: 'Detail Order Laundry', exact: true }).waitFor();
          await closeSidebar();
          const content = page.locator('main');
          assert.equal(await content.locator('input:not([type="hidden"]), textarea, select').count(), 0);
          await content.getByText('Pisahkan pakaian putih. Data khusus pengujian.', { exact: true }).waitFor();
          if (role === 'staff') {
            assert.equal(await content.getByRole('link', { name: 'Ubah', exact: true }).count(), 0);
            assert.equal(await content.getByRole('button', { name: 'Hapus', exact: true }).count(), 0);
            assert.equal((await context.request.get(`${base}/admin/orders/create`)).status(), 200);
            assert.equal((await context.request.get(`${base}/admin/orders/ORD-QA0001/edit`)).status(), 403);
          }
          await checkWidth();
          await page.screenshot({ path: path.join(output, `${role}-${theme}-${width}-detail.png`), fullPage: true });
          if (role === 'owner') {
            await content.getByRole('button', { name: 'Hapus', exact: true }).click();
            const modal = page.getByRole('dialog').filter({ has: page.getByRole('heading', { name: 'Hapus order laundry?', exact: true }) });
            await modal.getByRole('heading', { name: 'Hapus order laundry?', exact: true }).waitFor();
            await modal.getByText(/Order ORD-QA0001 atas nama Benny/).waitFor();
            await checkWidth();
            await page.screenshot({ path: path.join(output, `owner-${theme}-${width}-confirm.png`), fullPage: false });
            await modal.getByRole('button', { name: 'Batal', exact: true }).click();
            await modal.getByRole('heading', { name: 'Hapus order laundry?', exact: true }).waitFor({ state: 'hidden' });
            assert.equal((await context.request.get(`${base}/admin/orders/ORD-QA0001`)).status(), 200);
          }
          results.push({ role, theme, width, read_details: true, permissions: true, no_page_overflow: true, confirmation_cancel: role === 'owner' });
          console.log(`PASS ${role} ${theme} ${width}px`);
          await context.close();
        }
      }
    }

    // Use the list action to exercise a complete deletion of a generated QA fixture.
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, colorScheme: 'dark' });
    page = await context.newPage();
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(`${base}/admin/login`);
    await page.getByLabel('Alamat email').fill('owner@order-access.test');
    await page.getByLabel('Kata sandi', { exact: false }).fill('qa-password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/admin`);
    await page.goto(`${base}/admin/orders`);
    const row = page.getByRole('row').filter({ hasText: 'ORD-QA0001' });
    await row.getByRole('button', { name: 'Aksi order', exact: true }).click();
    await page.getByRole('button', { name: 'Hapus', exact: true }).click();
    const modal = page.getByRole('dialog').filter({ has: page.getByRole('heading', { name: 'Hapus order laundry?', exact: true }) });
    await modal.getByRole('heading', { name: 'Hapus order laundry?', exact: true }).waitFor();
    await modal.getByText(/Order ORD-QA0001 atas nama Benny/).waitFor();
    assert.equal(new URL(page.url()).port, '8024');
    await modal.getByRole('button', { name: 'Hapus order', exact: true }).click();
    await page.getByText('Order berhasil dihapus', { exact: true }).waitFor();
    await row.waitFor({ state: 'hidden' });
    assert.equal((await context.request.get(`${base}/admin/orders/ORD-QA0001`)).status(), 404);
    assert.equal((await context.request.get(`${base}/admin/orders/ORD-QA0002`)).status(), 200);
    await page.screenshot({ path: path.join(output, 'owner-after-delete.png'), fullPage: true });
    await page.reload();
    assert.equal(await row.count(), 0);
    results.push({ check: 'owner list deletion, success notification, exact order removed, other order retained, reload', passed: true });
    await context.close();
    assert.deepEqual(errors, []);
    await fs.writeFile(path.join(output, 'results.json'), JSON.stringify({ results, javascript_errors: errors }, null, 2));
    console.log(JSON.stringify({ scenarios: results.length, javascript_errors: errors }, null, 2));
  } catch (error) {
    if (page && !page.isClosed()) {
      console.error('Diagnostic URL:', page.url());
      console.error(await page.locator('main').ariaSnapshot().catch(() => 'No main content'));
      await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }).catch(() => {});
    }
    throw error;
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error); process.exitCode = 1; });
