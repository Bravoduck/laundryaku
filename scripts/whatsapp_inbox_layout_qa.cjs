// Additional viewport and device-dialog checks on the isolated QA app only.
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = process.env.QA_URL || 'http://127.0.0.1:8011';
const output = path.resolve(process.env.QA_OUTPUT || path.join(__dirname, '../docs/verification/whatsapp-inbox-redesign-20261007'));

async function run() {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const results = [];
  const errors = [];
  try {
    const context = await browser.newContext();
    const page = await context.newPage();
    await page.goto(`${base}/admin/login`);
    await page.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await page.getByLabel('Kata sandi', { exact: false }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(`${base}/admin`);
    const auth = { cookies: (await context.storageState()).cookies, origins: [] };
    for (const viewport of [{ width: 1366, height: 768 }, { width: 1024, height: 768 }, { width: 320, height: 640 }]) {
      const ctx = await browser.newContext({ storageState: auth, viewport });
      const tab = await ctx.newPage();
      tab.on('pageerror', error => errors.push(error.message));
      await tab.goto(`${base}/admin/whatsapp`);
      await tab.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
      await tab.locator('.wa-chat-person h2').getByText('Keluarga Bu Sari', { exact: true }).waitFor();
      const geometry = await tab.evaluate(() => ({ width: innerWidth, height: innerHeight,
        scrollWidth: document.documentElement.scrollWidth, scrollHeight: document.documentElement.scrollHeight,
        composer: document.querySelector('.wa-composer').getBoundingClientRect().toJSON(),
        transcript: document.querySelector('.wa-transcript').getBoundingClientRect().toJSON() }));
      assert.ok(geometry.scrollWidth <= viewport.width + 1, 'No horizontal page overflow');
      assert.ok(geometry.scrollHeight <= viewport.height + 1, 'No vertical page overflow');
      assert.ok(geometry.composer.bottom <= viewport.height, 'Composer remains in viewport');
      assert.ok(geometry.transcript.height >= 150, 'Usable message area');
      await tab.screenshot({ path: path.join(output, `compact-chat-${viewport.width}-light.png`) });
      await tab.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
      await tab.getByRole('heading', { name: 'Kontak & order', exact: true }).waitFor();
      await tab.screenshot({ path: path.join(output, `compact-details-${viewport.width}-light.png`) });
      await tab.getByRole('button', { name: 'Tutup detail', exact: true }).click();
      await tab.getByRole('button', { name: 'Perangkat', exact: true }).click();
      await tab.locator('.wa-device-summary').getByText('Terhubung', { exact: true }).waitFor();
      assert.equal(await tab.locator('[data-fi-modal-id="wa-connection"]').getByRole('button', { name: 'Tutup', exact: true }).and(tab.locator('button.fi-btn')).isEnabled(), true);
      await tab.screenshot({ path: path.join(output, `device-${viewport.width}-light.png`), animations: 'disabled' });
      await tab.locator('[data-fi-modal-id="wa-connection"]').getByRole('button', { name: 'Tutup', exact: true }).and(tab.locator('button.fi-btn')).click();
      results.push({ viewport, geometry, passed: true });
      console.log(`Compact viewport and device dialog verified: ${viewport.width}x${viewport.height}`);
      await ctx.close();
    }
    assert.deepEqual(errors, []);
  } finally {
    await fs.writeFile(path.join(output, 'compact-results.json'), JSON.stringify({ results, errors }, null, 2));
    await browser.close();
  }
}
run().catch(error => { console.error(error.stack); process.exitCode = 1; });
