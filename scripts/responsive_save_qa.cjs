/* UI regression audit against an isolated SQLite QA server. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = process.env.QA_URL || 'http://127.0.0.1:18128';
const output = path.resolve(process.env.QA_OUTPUT || path.join(__dirname, '../docs/verification/responsive-save-20261008'));
const checks = [];
const issues = [];
const runId = Date.now();
let currentPage;
const searchDebug = [];

async function check(name, action) {
  if (process.env.QA_CHECK_FILTER && !new RegExp(process.env.QA_CHECK_FILTER).test(name)) return;
  try { const result = await action(); checks.push({ name, passed: true, result }); console.log(`PASS ${name}`); }
  catch (error) {
    issues.push({ name, error: error.message }); console.log(`FAIL ${name}: ${error.message}`);
    if (currentPage) {
      if (await currentPage.getByPlaceholder('Cari', { exact: true }).count() === 1) searchDebug.push({ failed: name, state: await currentPage.getByPlaceholder('Cari', { exact: true }).evaluate(el => ({ value: el.value, model: !!el._x_model, modelValue: el._x_model?.get(), rootId: el.closest('[wire\\:id]').getAttribute('wire:id'), key: el.getAttribute('wire:key'), tableSearch: el.closest('[wire\\:id]').__livewire?.$wire.tableSearch })) });
      await fs.writeFile(path.join(output, 'search-debug.json'), JSON.stringify(searchDebug, null, 2));
      await currentPage.screenshot({ path: path.join(output, `failure-${name.replace(/[^a-z0-9]+/gi, '-')}.png`), fullPage: true });
      await fs.writeFile(path.join(output, `failure-${name.replace(/[^a-z0-9]+/gi, '-')}.html`), await currentPage.content());
    }
  }
}

async function layout(page) {
  return page.evaluate(() => {
    const visible = el => el.getBoundingClientRect().width > 0 && el.getBoundingClientRect().height > 0 && getComputedStyle(el).visibility !== 'hidden';
    const overlaps = [];
    for (const grid of document.querySelectorAll('.fi-fo-component-ctn, .fi-grid')) {
      const children = [...grid.children].filter(visible);
      for (let i = 0; i < children.length; i++) for (let j = i + 1; j < children.length; j++) {
        const a = children[i].getBoundingClientRect(), b = children[j].getBoundingClientRect();
        if (Math.min(a.right, b.right) - Math.max(a.left, b.left) > 2 && Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 2) {
          overlaps.push([children[i].innerText.slice(0, 100), children[j].innerText.slice(0, 100)]);
        }
      }
    }
    const overflow = [...document.querySelectorAll('.fi-fo-field-wrp label, .fi-fo-field-wrp input, .fi-fo-field-wrp textarea')]
      .filter(visible).filter(el => { const r = el.getBoundingClientRect(); return r.right > innerWidth + 1 || r.left < -1; })
      .map(el => el.id || el.innerText.slice(0, 80));
    return { width: innerWidth, documentWidth: document.documentElement.scrollWidth, overlaps, overflow };
  });
}

async function ready(page) {
  await page.waitForFunction(() => Boolean(window.Livewire && window.Alpine));
  await page.locator('h1').waitFor({ state: 'attached' });
  await page.waitForFunction(() => {
    const root = document.querySelector('.fi-page');
    if (!root) return false;
    const wire = Livewire.find(root.getAttribute('wire:id'));
    return wire?.$el === root && wire.__instance.snapshot.memo.path === location.pathname.replace(/^\//, '');
  });
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  const overlay = page.locator('.fi-sidebar-close-overlay');
  if (await overlay.isVisible()) await overlay.click({ position: { x: page.viewportSize().width - 8, y: 200 } });
}

async function prepareOutletScreenshot(page) {
  const inputs = page.getByLabel('Jam Buka', { exact: false });
  assert.equal(await inputs.count(), 7);
  for (let index = 0; index < 7; index++) {
    const input = inputs.nth(index);
    await input.scrollIntoViewIfNeeded();
    await page.waitForFunction(id => document.getElementById(id)?.value.length > 0, await input.getAttribute('id'));
  }
  await page.getByLabel('Nama Bank').scrollIntoViewIfNeeded();
  await page.locator('.choices__list--multiple .choices__item[data-value="Cash"]').waitFor();
  await page.getByRole('heading', { name: 'Pengaturan Outlet', exact: true }).scrollIntoViewIfNeeded();
}

async function login(browser, role, scenario, auth) {
  const context = await browser.newContext({ viewport: { width: scenario.width, height: scenario.height }, colorScheme: scenario.theme, storageState: auth });
  context.setDefaultTimeout(15000);
  await context.addInitScript(theme => localStorage.setItem('theme', theme), scenario.theme);
  const page = await context.newPage();
  currentPage = page;
  page.on('request', request => {
    if (!request.url().endsWith('/livewire/update')) return;
    for (const component of request.postDataJSON().components) {
      const memo = JSON.parse(component.snapshot).memo;
      if (!memo.name.endsWith('.list-services')) continue;
      searchDebug.push({ request: { time: Date.now(), id: memo.id, search: component.updates.tableSearch, calls: component.calls.map(call => call.method) } });
    }
  });
  page.on('pageerror', error => issues.push({ name: `${scenario.name}: JavaScript`, error: error.message, stack: error.stack, url: page.url() }));
  page.on('dialog', dialog => dialog.accept());
  await page.goto(`${base}/admin`);
  if (!auth) {
    await page.getByLabel('Alamat email').fill(`${role}@laundryaku.test`);
    await page.getByLabel('Kata sandi', { exact: false }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/admin`);
  }
  await ready(page);
  return { context, page };
}

async function outletFlow(page, scenario) {
  await page.goto(`${base}/admin/outlet-settings`);
  await ready(page);
  const bar = page.locator('.outlet-save-bar');
  const tagline = page.getByLabel('Slogan / Tagline');
  const original = await tagline.inputValue();
  await check(`${scenario.name}: pristine form hides save panel`, async () => {
    await bar.waitFor({ state: 'hidden' });
    assert.equal(await page.getByText('Pengaturan outlet tersimpan', { exact: true }).count(), 0);
  });
  await check(`${scenario.name}: change and revert toggle panel`, async () => {
    await tagline.fill('Perubahan sementara QA');
    await bar.waitFor({ state: 'visible' });
    assert.equal(await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).isEnabled(), true);
    await tagline.fill(original);
    await bar.waitFor({ state: 'hidden' });
    const radius = page.getByLabel('Radius Jemput Antar (Km)');
    const originalRadius = await radius.inputValue();
    await radius.fill('99');
    await bar.waitFor({ state: 'visible' });
    await radius.fill(originalRadius);
    await bar.waitFor({ state: 'hidden' });
  });
  await check(`${scenario.name}: discard confirmation, resume, restore`, async () => {
    await tagline.fill('Perubahan untuk dibatalkan QA');
    await page.getByRole('button', { name: 'Batalkan perubahan', exact: true }).click();
    await page.getByRole('heading', { name: 'Batalkan perubahan?', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Lanjutkan mengedit', exact: true }).click();
    assert.equal(await tagline.inputValue(), 'Perubahan untuk dibatalkan QA');
    await page.getByRole('button', { name: 'Batalkan perubahan', exact: true }).click();
    await page.getByRole('button', { name: 'Ya, batalkan perubahan', exact: true }).click();
    await page.waitForFunction(value => document.querySelector('input[id="data.tagline"]').value === value, original);
    await bar.waitFor({ state: 'hidden' });
  });
  await check(`${scenario.name}: saved change persists and panel closes`, async () => {
    const value = `Tersimpan QA ${scenario.name} ${runId}`;
    await tagline.fill(value);
    await bar.waitFor({ state: 'visible' });
    await page.waitForFunction(() => getComputedStyle(document.querySelector('.outlet-save-bar')).opacity === '1');
    await page.screenshot({ path: path.join(output, `outlet-${scenario.name}-dirty.png`) });
    await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
    await page.getByText('Pengaturan outlet tersimpan', { exact: true }).waitFor();
    await bar.waitFor({ state: 'hidden' });
    assert.equal(page.url(), `${base}/admin/outlet-settings`);
    await page.reload();
    await ready(page);
    assert.equal(await tagline.inputValue(), value);
    await bar.waitFor({ state: 'hidden' });
  });
  await check(`${scenario.name}: invalid form retains unsaved data`, async () => {
    const name = page.getByLabel('Nama Laundry / Usaha');
    const originalName = await name.inputValue();
    await name.fill('');
    await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).click();
    assert.equal(await bar.isVisible(), true);
    assert.equal(await name.inputValue(), '');
    await name.fill(originalName);
    await bar.waitFor({ state: 'hidden' });
  });
}

async function sidebarLink(page, label) {
  const toggle = page.locator('.fi-topbar-open-sidebar-btn');
  if (await toggle.isVisible()) await toggle.click();
  return page.locator('aside').getByRole('link', { name: label, exact: true });
}

async function interactions(page, scenario) {
  await check(`${scenario.name}: time picker changes and equivalent time reverts`, async () => {
    await page.goto(`${base}/admin/outlet-settings`);
    await ready(page);
    const opening = page.locator('[id="data.weekly_hours.monday.opens_at"]');
    await opening.scrollIntoViewIfNeeded();
    await page.waitForFunction(() => !!document.getElementById('data.weekly_hours.monday.opens_at').value);
    const original = await opening.inputValue();
    await opening.click();
    const panel = page.locator('.fi-fo-date-time-picker-panel:visible');
    const spins = panel.getByRole('spinbutton');
    assert.equal(await spins.count(), 2);
    const originalHour = await spins.nth(0).inputValue();
    await spins.nth(0).fill(String((Number(originalHour) + 1) % 24));
    await page.locator('.outlet-save-bar').waitFor({ state: 'visible' });
    const bounds = await panel.boundingBox();
    assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= scenario.width + 1);
    await spins.nth(0).fill(originalHour);
    await page.locator('.outlet-save-bar').waitFor({ state: 'hidden' });
    assert.equal(await opening.inputValue(), original);
    await page.getByRole('heading', { name: 'Jam Operasional', exact: true }).click();
  });
  await check(`${scenario.name}: holiday toggle disables and restores time fields`, async () => {
    const toggle = page.locator('[id="data.weekly_hours.monday.is_closed"]');
    const opening = page.locator('[id="data.weekly_hours.monday.opens_at"]');
    await toggle.click();
    await page.waitForFunction(() => document.getElementById('data.weekly_hours.monday.opens_at').disabled);
    await toggle.click();
    await page.waitForFunction(() => !document.getElementById('data.weekly_hours.monday.opens_at').disabled);
    await page.waitForFunction(() => document.getElementById('data.weekly_hours.monday.opens_at').value === '08:00');
    assert.equal(await opening.inputValue(), '08:00');
    await page.locator('.outlet-save-bar').waitFor({ state: 'hidden' });
  });
  await check(`${scenario.name}: special date repeater and discard modal`, async () => {
    await page.getByRole('button', { name: 'Tambah tanggal khusus', exact: true }).click();
    const section = page.locator('section.fi-section').filter({ has: page.getByRole('heading', { name: 'Jadwal Khusus & Hari Libur', exact: true }) });
    await section.getByLabel('Tanggal', { exact: false }).waitFor();
    assert.equal(await section.getByLabel('Tanggal', { exact: false }).count(), 1);
    const result = await layout(page);
    assert.deepEqual(result.overlaps, []);
    assert.ok(result.documentWidth <= scenario.width + 1);
    await page.getByRole('button', { name: 'Batalkan perubahan', exact: true }).click();
    await page.getByRole('button', { name: 'Ya, batalkan perubahan', exact: true }).click();
    await page.locator('.outlet-save-bar').waitFor({ state: 'hidden' });
  });
  await check(`${scenario.name}: SPA warns once for unsaved changes and cleans up listeners`, async () => {
    await page.goto(`${base}/admin/outlet-settings`);
    await ready(page);
    const tagline = page.getByLabel('Slogan / Tagline');
    const original = await tagline.inputValue();
    await tagline.fill('QA navigasi belum tersimpan');
    page.removeAllListeners('dialog');
    let dialogs = 0;
    const dismiss = async dialog => { dialogs++; await dialog.dismiss(); };
    page.on('dialog', dismiss);
    const link = await sidebarLink(page, 'Layanan & Harga');
    await Promise.all([page.waitForEvent('dialog'), link.click()]);
    assert.equal(page.url(), `${base}/admin/outlet-settings`);
    assert.equal(await tagline.inputValue(), 'QA navigasi belum tersimpan');
    assert.equal(dialogs, 1);
    await tagline.fill(original);
    for (let round = 0; round < 3; round++) {
      await (await sidebarLink(page, 'Layanan & Harga')).click();
      await page.waitForURL(`${base}/admin/services`);
      await (await sidebarLink(page, 'Pengaturan Outlet')).click();
      await page.waitForURL(`${base}/admin/outlet-settings`);
      await page.locator('.outlet-save-bar').waitFor({ state: 'hidden' });
    }
    assert.equal(dialogs, 1);
    page.off('dialog', dismiss);
    page.on('dialog', dialog => dialog.accept());
  });
  await check(`${scenario.name}: create, edit, reload and search service`, async () => {
    await page.goto(`${base}/admin/services/create`);
    await ready(page);
    const name = `QA layanan ${scenario.name} ${runId}`;
    await page.getByLabel('Nama Layanan').fill(name);
    await page.getByLabel('Category').selectOption('Cuci Kering');
    await page.getByLabel('Harga per Kg').fill('8000');
    await page.getByRole('button', { name: 'Buat', exact: true }).click();
    await page.waitForURL(url => !url.pathname.endsWith('/create'));
    await ready(page);
    await page.getByRole('link', { name: 'Kembali ke daftar', exact: true }).click();
    await page.waitForURL(`${base}/admin/services`);
    await page.getByRole('heading', { name: 'Layanan Laundry', exact: true }).waitFor();
    await ready(page);
    await page.getByPlaceholder('Cari', { exact: true }).fill(name);
    searchDebug.push({ first: name, state: await page.getByPlaceholder('Cari', { exact: true }).evaluate(el => ({ value: el.value, model: !!el._x_model, modelValue: el._x_model?.get(), rootId: el.closest('[wire\\:id]').getAttribute('wire:id'), key: el.getAttribute('wire:key') })) });
    await page.getByText(name, { exact: true }).waitFor();
    await page.getByText(name, { exact: true }).click();
    await page.waitForURL(/\/services\/\d+\/edit$/);
    await page.getByLabel('Harga per Kg').fill('9000');
    await page.getByRole('button', { name: 'Simpan', exact: true }).click();
    await page.waitForURL(`${base}/admin/services`);
    await page.getByRole('heading', { name: 'Layanan Laundry', exact: true }).waitFor();
    await ready(page);
    await page.getByPlaceholder('Cari', { exact: true }).fill(name);
    searchDebug.push({ second: name, state: await page.getByPlaceholder('Cari', { exact: true }).evaluate(el => ({ value: el.value, model: !!el._x_model, modelValue: el._x_model?.get(), rootId: el.closest('[wire\\:id]').getAttribute('wire:id'), key: el.getAttribute('wire:key') })) });
    await page.getByText(name, { exact: true }).waitFor();
    await page.getByText(name, { exact: true }).click();
    await page.waitForURL(/\/services\/\d+\/edit$/);
    await page.reload();
    assert.equal(await page.getByLabel('Nama Layanan').inputValue(), name);
    assert.equal(await page.getByLabel('Harga per Kg').inputValue(), '9000');
  });
  await check(`${scenario.name}: combined fee fields react and save`, async () => {
    await page.goto(`${base}/admin/additional-fees/create`);
    const name = `QA biaya ${scenario.name} ${runId}`;
    await page.getByLabel('Nama Biaya').fill(name);
    await page.getByLabel('Jenis Biaya').selectOption('per_kg_and_item');
    await page.getByLabel('Nominal per Kg').fill('1000');
    await page.getByLabel('Nominal per Item').fill('2000');
    assert.equal(await page.getByLabel('Nominal', { exact: false }).count(), 2);
    await page.getByRole('button', { name: 'Buat', exact: true }).click();
    await page.waitForURL(url => !url.pathname.endsWith('/create'));
    await page.reload();
    assert.equal(await page.getByLabel('Nama Biaya').inputValue(), name);
    assert.equal(await page.getByLabel('Nominal per Kg').inputValue(), '1000');
  });
  await check(`${scenario.name}: searchable service and extra fee recalculate order`, async () => {
    await page.goto(`${base}/admin/orders/create`);
    await ready(page);
    const serviceField = page.locator('.fi-fo-field-wrp').filter({ has: page.locator('label[for="data.service_id"]') });
    const service = serviceField.getByRole('combobox');
    await serviceField.scrollIntoViewIfNeeded();
    await serviceField.locator('[role="option"]').filter({ hasText: `QA layanan ${scenario.name} ${runId}` }).waitFor({ state: 'attached' });
    assert.equal(await service.count(), 1);
    await service.click();
    await page.getByRole('option', { name: `QA layanan ${scenario.name} ${runId}`, exact: true }).click();
    await page.getByLabel('Berat Cucian (Kg)').fill('2');
    await page.waitForFunction(() => document.getElementById('data.subtotal').value === '18000');
    await page.getByRole('button', { name: 'Tambah biaya tambahan', exact: true }).click();
    const feeItem = page.locator('.fi-fo-repeater-item');
    await feeItem.waitFor();
    await feeItem.scrollIntoViewIfNeeded();
    const fee = feeItem.getByRole('combobox');
    await fee.waitFor();
    const result = await layout(page);
    assert.deepEqual(result.overlaps, []);
    assert.ok(result.documentWidth <= scenario.width + 1);
    assert.equal(await fee.count(), 1);
    await fee.scrollIntoViewIfNeeded();
    await page.locator('.fi-fo-repeater-item [role="option"]').filter({ hasText: 'Biaya Jemput' }).waitFor({ state: 'attached' });
    await fee.click();
    await page.getByRole('option', { name: 'Biaya Jemput', exact: true }).click();
    await page.waitForFunction(() => document.getElementById('data.total_amount').value === '23000');
    await page.screenshot({ path: path.join(output, `order-fees-${scenario.name}.png`) });
  });
  await check(`${scenario.name}: FAQ source preview and tag input`, async () => {
    await page.goto(`${base}/admin/knowledge-bases/create`);
    await page.getByLabel('Pertanyaan Contoh').fill('Berapa harga laundry?');
    await page.getByLabel('Kategori').selectOption('harga');
    await page.getByLabel('Sumber jawaban').selectOption('prices');
    await page.getByRole('link', { name: 'Kelola Layanan & Harga', exact: true }).waitFor();
    assert.equal(await page.getByLabel('Teks jawaban FAQ').count(), 0);
    const tags = page.getByRole('combobox', { name: 'Keywords', exact: true });
    await tags.fill('laundry');
    await tags.press('Enter');
    await page.locator('.fi-fo-tags-input-tags-ctn').getByText('laundry', { exact: true }).waitFor();
    await page.getByLabel('Sumber jawaban').selectOption('');
    await page.getByLabel('Teks jawaban FAQ').waitFor();
  });
  await check(`${scenario.name}: chatbot simulation responds`, async () => {
    await page.goto(`${base}/admin/chatbot-lab`);
    await page.getByLabel('Pertanyaan', { exact: true }).fill('halo');
    await page.getByRole('button', { name: 'Uji jawaban', exact: true }).click();
    await page.getByRole('heading', { name: 'Jawaban chatbot', exact: true }).waitFor();
    assert.ok((await page.locator('section.fi-section').filter({ has: page.getByRole('heading', { name: 'Jawaban chatbot', exact: true }) }).innerText()).length > 30);
  });
  await check(`${scenario.name}: reduced motion and save panel fit viewport`, async () => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(`${base}/admin/outlet-settings`);
    await ready(page);
    const tagline = page.getByLabel('Slogan / Tagline');
    const original = await tagline.inputValue();
    await tagline.fill('QA preferensi animasi');
    const bar = page.locator('.outlet-save-bar');
    await bar.waitFor({ state: 'visible' });
    const bounds = await bar.boundingBox();
    assert.ok(bounds.width <= scenario.width && bounds.height < scenario.height / 2);
    assert.equal(await bar.evaluate(el => getComputedStyle(el).transitionDuration), '0s');
    await tagline.fill(original);
    await bar.waitFor({ state: 'hidden' });
    await page.emulateMedia({ reducedMotion: 'no-preference' });
  });
}

async function staffChecks(browser) {
  for (const width of [390, 1440]) {
    const scenario = { name: `staff-${width}`, width, height: 900, theme: 'dark' };
    const { context, page } = await login(browser, 'staff', scenario);
    await check(`${scenario.name}: outlet is read only without save panel`, async () => {
      await page.goto(`${base}/admin/outlet-settings`);
      await ready(page);
      assert.equal(await page.getByLabel('Nama Laundry / Usaha').isDisabled(), true);
      assert.equal(await page.locator('.outlet-save-bar').count(), 0);
    });
    for (const resource of ['services', 'additional-fees', 'promos']) {
      await check(`${scenario.name}: ${resource} list, detail and protected routes`, async () => {
        await page.goto(`${base}/admin/${resource}`);
        await ready(page);
        const result = await layout(page);
        assert.ok(result.documentWidth <= width + 1);
        const hrefs = await page.locator('.fi-ta-row a').evaluateAll(els => els.map(el => el.href));
        assert.ok(hrefs.length > 0);
        const href = hrefs[0];
        assert.ok(!href.endsWith('/edit'));
        await page.goto(href);
        await ready(page);
        await page.getByRole('link', { name: 'Kembali ke daftar', exact: true }).waitFor();
        assert.equal(await page.getByRole('button', { name: 'Simpan perubahan', exact: true }).count(), 0);
        const create = await page.goto(`${base}/admin/${resource}/create`);
        assert.equal(create.status(), 403);
        const edit = await page.goto(`${href}/edit`);
        assert.equal(edit.status(), 403);
      });
    }
    await context.close();
  }
}

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    let auth;
    let links;
    const onlyInteractions = process.argv.includes('--interactions');
    const scenarios = onlyInteractions
      ? [{ name: 'mobile-small-dark', width: 320, height: 740, theme: 'dark' }, { name: 'desktop-dark', width: 1440, height: 900, theme: 'dark' }]
      : process.argv.includes('--quick')
      ? [{ name: 'mobile-dark', width: 320, height: 740, theme: 'dark' }]
      : [
        { name: 'mobile-small-light', width: 320, height: 740, theme: 'light' },
        { name: 'mobile-dark', width: 390, height: 844, theme: 'dark' },
        { name: 'mobile-landscape', width: 844, height: 390, theme: 'dark' },
        { name: 'tablet-small-light', width: 640, height: 960, theme: 'light' },
        { name: 'tablet-dark', width: 768, height: 1024, theme: 'dark' },
        { name: 'tablet-large-light', width: 1024, height: 768, theme: 'light' },
        { name: 'desktop-dark', width: 1440, height: 900, theme: 'dark' },
        { name: 'desktop-large-light', width: 1920, height: 1080, theme: 'light' },
      ];
    for (const scenario of scenarios) {
      const { context, page } = await login(browser, 'admin', scenario, auth);
      auth ??= { cookies: (await context.storageState()).cookies, origins: [] };
      if (onlyInteractions) {
        await outletFlow(page, scenario);
        await interactions(page, scenario);
        await context.close();
        continue;
      }
      links ??= await page.locator('aside a').evaluateAll(els => els.map(el => ({ label: el.textContent.trim(), href: el.href })));
      const destinations = [...links, ...['services', 'additional-fees', 'promos', 'machines', 'orders', 'knowledge-bases'].map(resource => ({ label: `${resource} create`, href: `${base}/admin/${resource}/create` }))];
      for (const destination of destinations) {
        await check(`${scenario.name}: ${destination.label} layout`, async () => {
          const response = await page.goto(destination.href);
          assert.equal(response.status(), 200);
          await ready(page);
          const result = await layout(page);
          assert.ok(result.documentWidth <= result.width + 1, JSON.stringify(result));
          assert.deepEqual(result.overlaps, [], JSON.stringify(result));
          assert.deepEqual(result.overflow, [], JSON.stringify(result));
          if (['Pengaturan Outlet', 'Dasbor', 'orders create', 'WhatsApp Inbox'].includes(destination.label)) {
            if (destination.label === 'Pengaturan Outlet') await prepareOutletScreenshot(page);
            await page.screenshot({ path: path.join(output, `${scenario.name}-${destination.label.replaceAll(' ', '-')}.png`), fullPage: destination.label === 'Pengaturan Outlet' });
          }
          return result;
        });
      }
      if (!process.argv.includes('--layout-only') && (scenario.name === 'mobile-dark' || scenario.name === 'desktop-dark')) await outletFlow(page, scenario);
      await context.close();
    }
    if (onlyInteractions) await staffChecks(browser);
    await fs.writeFile(path.join(output, onlyInteractions ? 'interactions-results.json' : 'browser-results.json'), JSON.stringify({ checks, issues }, null, 2));
    await fs.writeFile(path.join(output, 'search-debug.json'), JSON.stringify(searchDebug, null, 2));
    console.log(JSON.stringify({ passed: checks.length, failed: issues.length, issues }, null, 2));
    if (issues.length) process.exitCode = 1;
  } finally { await browser.close(); }
}
run().catch(error => { console.error(error.stack); process.exitCode = 1; });
