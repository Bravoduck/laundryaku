// Browser checks against the isolated QA database; no operational records are saved.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = process.env.QA_URL || 'http://127.0.0.1:18148';
const output = path.resolve(process.env.QA_OUTPUT || 'docs/verification/admin-theme-ui-20261008');
const checks = [], errors = [];

function assertSurfaceTheme(background, theme) {
  const channels = (background.match(/[\d.]+/g) || []).map(Number);
  assert.ok(channels.length >= 3 && (channels[3] ?? 1) === 1, `Expected opaque surface: ${background}`);
  const brightness = channels.slice(0, 3).reduce((sum, channel) => sum + channel, 0) / 3;
  assert.ok(theme === 'dark' ? brightness < 80 : brightness > 235, `Surface does not match ${theme}: ${background}`);
}
const pages = [
  '/admin', '/admin/whatsapp', '/admin/knowledge-bases', '/admin/chatbot-lab',
  '/admin/machines', '/admin/orders', '/admin/services', '/admin/additional-fees',
  '/admin/promos', '/admin/outlet-settings',
  '/admin/knowledge-bases/create', '/admin/knowledge-bases/5/edit',
  '/admin/machines/create', '/admin/machines/1/edit',
  '/admin/orders/create', '/admin/orders/ORD-QA1000/edit',
  '/admin/services/create', '/admin/services/1', '/admin/services/1/edit',
  '/admin/additional-fees/create', '/admin/additional-fees/1', '/admin/additional-fees/1/edit',
  '/admin/promos/create', '/admin/promos/1', '/admin/promos/1/edit', '/admin/outlet-settings/1/edit',
];

async function check(name, action, page) {
  try { const result = await action(); checks.push({ name, passed: true, result }); console.log(`PASS ${name}`); }
  catch (error) {
    checks.push({ name, passed: false, error: error.message, stack: error.stack }); console.log(`FAIL ${name}: ${error.message}\n${error.stack}`);
    if (page) await page.screenshot({ path: path.join(output, `failure-${name.replace(/[^a-z0-9]+/gi, '-')}.png`), fullPage: true });
  }
}

async function ready(page) {
  await page.locator('h1').waitFor({ state: 'attached' });
  await page.waitForFunction(() => Boolean(window.Alpine));
  await page.evaluate(() => document.fonts.ready);
  const overlay = page.locator('.fi-sidebar-close-overlay');
  if (await overlay.isVisible()) await overlay.click({ position: { x: page.viewportSize().width - 8, y: 200 } });
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
}

async function inspect(page) {
  return page.evaluate(() => {
    const visible = el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && getComputedStyle(el).visibility !== 'hidden'; };
    const rgb = color => (color.match(/[\d.]+/g) || []).map(Number);
    const composite = (a, b) => { const alpha = a[3] ?? 1; return a.slice(0, 3).map((v, i) => v * alpha + b[i] * (1 - alpha)); };
    const background = el => !el ? [255, 255, 255] : composite(rgb(getComputedStyle(el).backgroundColor), background(el.parentElement));
    const luminance = color => color.slice(0, 3).map(v => { v /= 255; return v <= .04045 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; }).reduce((n, v, i) => n + v * [.2126, .7152, .0722][i], 0);
    const contrast = el => { const bg = background(el), fg = composite(rgb(getComputedStyle(el).color), bg); const a = luminance(fg), b = luminance(bg); return (Math.max(a, b) + .05) / (Math.min(a, b) + .05); };
    const muted = [...document.querySelectorAll('.fi-header-subheading, .fi-section-header-description, .fi-fo-field-wrp-helper-text, .outlet-summary-label, .outlet-save-hint, .chatbot-sync-message, .fi-badge, a.text-primary-600')].filter(visible).filter(el => el.textContent.trim());
    const description = document.querySelector('.fi-header-subheading');
    const styles = el => el && ({ color: getComputedStyle(el).color, background: getComputedStyle(el).backgroundColor, border: getComputedStyle(el).borderColor });
    return {
      dark: document.documentElement.classList.contains('dark'), scheme: getComputedStyle(document.documentElement).colorScheme,
      theme: localStorage.getItem('theme'), width: innerWidth, scrollWidth: document.documentElement.scrollWidth,
      styleCount: document.querySelectorAll('#laundry-admin-ui-styles').length,
      body: styles(document.body), section: styles(document.querySelector('.fi-section:not(.fi-aside), .fi-ta-ctn, .fi-simple-main')),
      description: description && { ...styles(description), size: getComputedStyle(description).fontSize, lineHeight: getComputedStyle(description).lineHeight },
      summary: styles(document.querySelector('.outlet-summary')), badge: styles(document.querySelector('.outlet-summary .fi-badge')),
      whatsapp: styles(document.querySelector('.wa-workspace')), chatbot: styles(document.querySelector('.chatbot-question')),
      minContrast: muted.length ? Math.min(...muted.map(contrast)) : null,
      lowContrast: muted.filter(el => contrast(el) < 4.5).map(el => ({ text: el.textContent.trim().slice(0, 100), contrast: contrast(el) })),
      overflow: [...document.querySelectorAll('.fi-fo-field-wrp input, .fi-fo-field-wrp textarea, .chatbot-question')].filter(visible).filter(el => { const r = el.getBoundingClientRect(); return r.left < -1 || r.right > innerWidth + 1; }).map(el => el.id),
    };
  });
}

async function selectTheme(page, theme, touch) {
  await page.locator('.fi-user-menu > .fi-dropdown-trigger').click();
  const label = { light: 'Mode Terang', dark: 'Mode Gelap', system: 'Sesuai tema perangkat' }[theme];
  const button = page.getByRole('button', { name: label, exact: true });
  if (touch) await button.tap(); else await button.click();
  await page.waitForFunction(value => localStorage.getItem('theme') === value, theme);
  if (theme !== 'system') await page.waitForFunction(value => document.documentElement.classList.contains('dark') === (value === 'dark'), theme);
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
}

async function navigate(page, label, route) {
  const opener = page.locator('.fi-topbar-open-sidebar-btn');
  if (await opener.isVisible()) await opener.click();
  await page.locator('.fi-sidebar').getByRole('link', { name: label, exact: true }).click();
  await page.waitForURL(base + route);
  await ready(page);
}

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const auth = await browser.newContext();
    const login = await auth.newPage();
    await login.goto(base + '/admin/login');
    await login.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await login.getByLabel('Kata sandi', { exact: false }).fill('password');
    await login.getByRole('button', { name: 'Masuk', exact: true }).click();
    await login.waitForURL(base + '/admin');
    const storageState = { cookies: (await auth.storageState()).cookies, origins: [] };
    await auth.close();

    for (const [width, height] of [[320, 740], [390, 844], [430, 932], [768, 1024], [844, 390], [1024, 768], [1440, 900], [1920, 1080]]) {
      for (const theme of ['light', 'dark']) {
        const context = await browser.newContext({ viewport: { width, height }, colorScheme: theme, hasTouch: width < 1024, storageState });
        await context.addInitScript(value => {
          if (localStorage.getItem('theme') === null) localStorage.setItem('theme', value);
          if (localStorage.getItem('isOpen') === null) localStorage.setItem('isOpen', 'false');
        }, theme);
        const page = await context.newPage();
        page.setDefaultTimeout(12000);
        page.on('pageerror', error => errors.push({ width, theme, url: page.url(), error: error.message }));
        const routes = [390, 768, 1440].includes(width) ? pages : ['/admin', '/admin/whatsapp', '/admin/outlet-settings'];
        for (const route of routes) {
          await check(`${width} ${theme} ${route}`, async () => {
            const response = await page.goto(base + route);
            assert.equal(response.status(), 200);
            await ready(page);
            const state = await inspect(page);
            assert.equal(state.dark, theme === 'dark');
            assert.equal(state.scheme, theme);
            assert.equal(state.styleCount, 1);
            assertSurfaceTheme(state.body.background, theme);
            assert.ok(state.scrollWidth <= width + 1, JSON.stringify(state));
            assert.deepEqual(state.overflow, []);
            assert.deepEqual(state.lowContrast, []);
            if (state.description) assert.equal(state.description.size, '14px');
            if (state.section) assertSurfaceTheme(state.section.background, theme);
            if (route === '/admin/outlet-settings' || (['/admin', '/admin/whatsapp', '/admin/chatbot-lab', '/admin/services'].includes(route) && [390, 768, 1440].includes(width))) {
              await page.screenshot({ path: path.join(output, `${route.replace(/\//g, '-').replace(/^-/, '')}-${width}-${theme}.png`) });
            }
            return state;
          }, page);
        }

        await page.goto(base + '/admin/outlet-settings');
        await ready(page);
        await check(`${width} ${theme}: live theme switch, reload, SPA, system preference`, async () => {
          const opposite = theme === 'dark' ? 'light' : 'dark';
          await selectTheme(page, opposite, width < 1024);
          const switched = await inspect(page);
          assert.equal(switched.dark, opposite === 'dark');
          assert.equal(switched.scheme, opposite);
          assert.equal(switched.description.size, '14px');
          assert.deepEqual(switched.lowContrast, []);
          await page.reload(); await ready(page);
          assert.equal((await inspect(page)).dark, opposite === 'dark');
          await navigate(page, 'Layanan & Harga', '/admin/services');
          assert.equal((await inspect(page)).dark, opposite === 'dark');
          await navigate(page, 'Pengaturan Outlet', '/admin/outlet-settings');
          assert.equal((await inspect(page)).dark, opposite === 'dark');
          await selectTheme(page, 'system', width < 1024);
          await page.emulateMedia({ colorScheme: 'dark' });
          await page.waitForFunction(() => document.documentElement.classList.contains('dark'));
          await page.emulateMedia({ colorScheme: 'light' });
          await page.waitForFunction(() => !document.documentElement.classList.contains('dark'));
          await selectTheme(page, theme, width < 1024);
          return switched;
        }, page);

        await check(`${width} ${theme}: unsaved panel and discard modal`, async () => {
          const tagline = page.getByLabel('Slogan / Tagline');
          const original = await tagline.inputValue();
          await tagline.fill('Pemeriksaan UI sementara');
          await page.locator('.outlet-save-bar').waitFor({ state: 'visible' });
          await page.locator('.outlet-save-bar').scrollIntoViewIfNeeded();
          const state = await inspect(page);
          assert.deepEqual(state.lowContrast, []);
          await page.getByRole('button', { name: 'Batalkan perubahan', exact: true }).click();
          await page.getByRole('heading', { name: 'Batalkan perubahan?', exact: true }).waitFor();
          const background = await page.locator('.fi-modal-window').filter({ visible: true }).evaluate(el => getComputedStyle(el).backgroundColor);
          assertSurfaceTheme(background, theme);
          await page.getByRole('button', { name: 'Lanjutkan mengedit', exact: true }).click();
          await tagline.fill(original);
          await page.locator('.outlet-save-bar').waitFor({ state: 'hidden' });
          return state;
        }, page);
        await context.close();

        const publicContext = await browser.newContext({ viewport: { width, height }, colorScheme: theme });
        await publicContext.addInitScript(value => localStorage.setItem('theme', value), theme);
        const publicPage = await publicContext.newPage();
        await check(`${width} ${theme}: login`, async () => {
          await publicPage.goto(base + '/admin/login');
          await ready(publicPage);
          const state = await inspect(publicPage);
          assert.equal(state.dark, theme === 'dark');
          assert.ok(state.scrollWidth <= width + 1);
          assert.deepEqual(state.overflow, []);
          assertSurfaceTheme(state.section.background, theme);
          return state;
        }, publicPage);
        await check(`${width} ${theme}: public page, explicit choice overrides device theme`, async () => {
          await publicPage.goto(base + '/');
          await publicPage.locator('h1').waitFor();
          await publicPage.evaluate(() => document.fonts.ready);
          const state = await inspect(publicPage);
          assert.equal(state.dark, theme === 'dark');
          assert.equal(state.scheme, theme);
          assertSurfaceTheme(state.body.background, theme);
          assert.ok(state.scrollWidth <= width + 1);
          await publicPage.emulateMedia({ colorScheme: theme === 'dark' ? 'light' : 'dark' });
          assert.equal((await inspect(publicPage)).dark, theme === 'dark');
          await publicPage.evaluate(() => localStorage.setItem('theme', 'system'));
          await publicPage.reload();
          await publicPage.waitForFunction(value => document.documentElement.classList.contains('dark') === (value === 'light'), theme);
          await publicPage.emulateMedia({ colorScheme: theme });
          await publicPage.waitForFunction(value => document.documentElement.classList.contains('dark') === (value === 'dark'), theme);
          return state;
        }, publicPage);
        await publicContext.close();
      }
    }
  } finally {
    await browser.close();
    const failed = checks.filter(check => !check.passed);
    await fs.writeFile(path.join(output, 'results.json'), JSON.stringify({ checks, errors, passed: checks.length - failed.length, failed: failed.length }, null, 2));
    console.log(JSON.stringify({ passed: checks.length - failed.length, failed, errors }));
    if (failed.length || errors.length) process.exitCode = 1;
  }
}
module.exports = { inspect, ready, selectTheme };
if (require.main === module) run().catch(error => { console.error(error); process.exitCode = 1; });
