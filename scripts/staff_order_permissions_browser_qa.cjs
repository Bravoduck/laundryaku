const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

const base = 'http://127.0.0.1:8025';
const output = path.resolve(__dirname, '../docs/verification/staff-order-permissions-20261009');
const errors = [];
const results = [];
let page;

async function login(browser, role, width = 1440, theme = 'dark') {
  const context = await browser.newContext({ viewport: { width, height: width === 390 ? 844 : 1000 }, colorScheme: theme });
  await context.addInitScript(theme => localStorage.setItem('theme', theme), theme);
  page = await context.newPage();
  page.on('pageerror', error => errors.push(error.message));
  page.on('response', response => { if (response.status() >= 500) errors.push(`HTTP ${response.status()} ${response.url()}`); });
  await page.goto(`${base}/admin/login`);
  await page.getByLabel('Alamat email').fill(`${role}@staff-permissions.test`);
  await page.getByLabel('Kata sandi', { exact: false }).fill('qa-password');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL(`${base}/admin`);
  return context;
}

async function widthCheck() {
  const size = await page.evaluate(() => ({ width: document.documentElement.clientWidth, content: document.documentElement.scrollWidth }));
  assert.ok(size.content <= size.width + 1, `Page overflow: ${JSON.stringify(size)}`);
}

async function details(id = 'ORD-SP0001') {
  await page.goto(`${base}/admin/orders/${id}`);
  await page.getByRole('heading', { name: 'Detail Order Laundry', exact: true }).waitFor();
  const overlay = page.locator('.fi-sidebar-close-overlay');
  if (await overlay.isVisible()) await overlay.click({ position: { x: 370, y: 120 } });
}

async function action(name, heading) {
  const dismiss = page.locator('.fi-no-notification-close-btn');
  for (const button of await dismiss.all()) {
    if (await button.isVisible()) await button.click();
  }
  await page.getByRole('button', { name: 'Kelola Order', exact: true }).click();
  await page.getByRole('button', { name, exact: true }).click();
  const modal = page.getByRole('dialog').filter({ has: page.getByRole('heading', { name: heading, exact: true }) });
  await modal.getByRole('heading', { name: heading, exact: true }).waitFor();
  await page.waitForFunction(() => [...document.querySelectorAll('.fi-modal-window')]
    .filter(element => element.getBoundingClientRect().height > 0).every(element => getComputedStyle(element).opacity === '1'));
  return modal;
}

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    for (const role of process.argv.includes('--writes-only') ? [] : ['staff', 'cashier', 'owner']) {
      for (const theme of ['dark', 'light']) {
        for (const width of [1440, 390]) {
          const context = await login(browser, role, width, theme);
          await details();
          await page.getByText('Pisahkan pakaian putih. Periksa noda pada kerah.', { exact: true }).waitFor();
          await page.getByRole('button', { name: 'Kelola Order', exact: true }).click();
          await page.getByRole('button', { name: 'Koreksi Data Penerimaan', exact: true }).waitFor();
          await page.getByRole('button', { name: 'Mulai Cuci', exact: true }).waitFor();
          assert.equal(await page.getByRole('button', { name: 'Catat Pembayaran', exact: true }).count(), role === 'staff' ? 0 : 1);
          assert.equal(await page.locator('main').getByRole('button', { name: 'Hapus', exact: true }).count(), role === 'owner' ? 1 : 0);
          assert.equal((await context.request.get(`${base}/admin/orders/ORD-SP0001/edit`)).status(), role === 'owner' ? 200 : 403);
          assert.equal((await context.request.get(`${base}/admin/staff-access`)).status(), role === 'owner' ? 200 : 403);
          await page.getByRole('button', { name: 'Kelola Order', exact: true }).click();
          await widthCheck();
          await page.screenshot({ path: path.join(output, `${role}-${theme}-${width}-detail.png`), fullPage: true });
          const modal = await action('Koreksi Data Penerimaan', 'Koreksi data penerimaan');
          assert.equal(await modal.getByLabel('Status Order', { exact: true }).count(), 0);
          assert.equal(await modal.getByLabel('Prioritas Antrean', { exact: true }).count(), 0);
          await widthCheck();
          await page.screenshot({ path: path.join(output, `${role}-${theme}-${width}-correction.png`), fullPage: false });
          await modal.getByRole('button', { name: 'Batal', exact: true }).click();
          await modal.getByRole('heading', { name: 'Koreksi data penerimaan', exact: true }).waitFor({ state: 'hidden' });
          await details('ORD-SP0003');
          if (role !== 'owner') {
            assert.equal(await page.getByRole('button', { name: 'Kelola Order', exact: true }).count(), 0);
            await page.getByText('Data penerimaan terkunci.', { exact: false }).waitFor();
          }
          await widthCheck();
          results.push({ role, theme, width, scoped_modal: true, permissions: true, final_locked: true, no_overflow: true });
          console.log(`PASS ${role} ${theme} ${width}`);
          await context.close();
        }
      }
    }

    let context = await login(browser, 'staff');
    await details();
    let modal = await action('Koreksi Data Penerimaan', 'Koreksi data penerimaan');
    await modal.getByLabel('Berat Cucian (Kg)', { exact: false }).fill('3');
    await modal.getByLabel('Alasan Koreksi', { exact: false }).fill('Hasil penimbangan ulang bersama pelanggan');
    await modal.getByRole('button', { name: 'Simpan koreksi', exact: true }).click();
    await page.getByText('Data penerimaan berhasil dikoreksi', { exact: true }).waitFor();
    await page.getByText('Hasil penimbangan ulang bersama pelanggan', { exact: true }).waitFor();
    await page.reload();
    await page.locator('main').getByText('24.000', { exact: false }).first().waitFor();
    modal = await action('Tambah Catatan', 'Tambah Catatan');
    await modal.getByLabel('Catatan Cucian', { exact: false }).fill('Gunakan pewangi lembut. Catatan staff baru.');
    await modal.getByRole('button', { name: 'Tambah catatan', exact: true }).click();
    await page.getByText('Gunakan pewangi lembut. Catatan staff baru.', { exact: true }).waitFor();
    await page.getByText('Pisahkan pakaian putih. Periksa noda pada kerah.', { exact: true }).waitFor();
    await page.screenshot({ path: path.join(output, 'staff-corrected-history.png'), fullPage: true });
    results.push({ scenario: 'staff corrects weight, server recalculates, receipt revision persists, append-only notes', passed: true });
    await context.close();

    context = await login(browser, 'owner');
    await page.goto(`${base}/admin/staff-access`);
    await page.getByRole('heading', { name: 'Akses Staff', exact: true }).waitFor();
    const staffRow = page.getByRole('row').filter({ hasText: 'staff@staff-permissions.test' });
    await staffRow.getByRole('button', { name: 'Atur Akses', exact: true }).click();
    modal = page.getByRole('dialog').filter({ has: page.getByRole('heading', { name: 'Atur akses kasir', exact: true }) });
    await modal.getByRole('switch').click();
    await modal.getByLabel('Alasan Perubahan Akses', { exact: false }).fill('Staff bertugas pada kasir shift pagi');
    await modal.getByRole('button', { name: 'Simpan akses', exact: true }).click();
    await page.getByText('Akses staff diperbarui', { exact: true }).waitFor();
    await staffRow.getByText('Aktif', { exact: true }).waitFor();
    await page.screenshot({ path: path.join(output, 'owner-staff-access.png'), fullPage: true });
    results.push({ scenario: 'owner enables cashier permission', passed: true });
    await context.close();

    context = await login(browser, 'staff', 390, 'light');
    await details('ORD-SP0004');
    modal = await action('Masuk Setrika', 'Masuk Setrika');
    await modal.getByRole('button', { name: 'Konfirmasi', exact: true }).click();
    await page.getByText('Order masuk tahap setrika.', { exact: true }).waitFor();
    modal = await action('Siap Diambil', 'Siap Diambil');
    await modal.getByRole('button', { name: 'Konfirmasi', exact: true }).click();
    await page.getByText('Order ditandai siap diambil.', { exact: false }).waitFor();
    await page.getByRole('button', { name: 'Kelola Order', exact: true }).click();
    assert.equal(await page.getByRole('button', { name: 'Serahkan & Selesaikan Order', exact: true }).count(), 0);
    await page.getByRole('button', { name: 'Kelola Order', exact: true }).click();
    modal = await action('Catat Pembayaran', 'Catat pembayaran');
    await modal.getByLabel('Metode Pembayaran', { exact: false }).selectOption('Cash');
    await modal.getByRole('checkbox', { name: 'Dana pembayaran sudah diterima atau diverifikasi', exact: false }).check();
    await widthCheck();
    await page.screenshot({ path: path.join(output, 'staff-light-mobile-payment.png'), fullPage: false });
    await modal.getByRole('button', { name: 'Catat lunas', exact: true }).click();
    await page.getByText('Pembayaran ditandai lunas.', { exact: true }).waitFor();
    modal = await action('Serahkan & Selesaikan Order', 'Serahkan dan selesaikan order');
    await modal.getByRole('checkbox', { name: 'Cucian sudah diserahkan kepada pelanggan', exact: false }).check();
    await modal.getByRole('button', { name: 'Konfirmasi', exact: true }).click();
    await page.getByText('Order selesai.', { exact: true }).waitFor();
    await page.reload();
    assert.equal(await page.getByRole('button', { name: 'Kelola Order', exact: true }).count(), 0);
    await widthCheck();
    await page.screenshot({ path: path.join(output, 'staff-light-mobile-completed.png'), fullPage: true });
    results.push({ scenario: 'staff operates ironing-only order, unpaid handover hidden, payment granted, physical handover confirmed, final locked', passed: true });
    await context.close();
    assert.deepEqual(errors, []);
    await fs.writeFile(path.join(output, 'results.json'), JSON.stringify({ results, javascript_errors: errors }, null, 2));
    console.log(JSON.stringify({ scenarios: results.length, javascript_errors: errors }));
  } catch (error) {
    if (page && !page.isClosed()) {
      console.error('Diagnostic URL:', page.url());
      console.error(await page.locator('main').ariaSnapshot().catch(() => 'No main'));
      await page.screenshot({ path: path.join(output, 'failure.png'), fullPage: true }).catch(() => {});
    }
    throw error;
  } finally { await browser.close(); }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
