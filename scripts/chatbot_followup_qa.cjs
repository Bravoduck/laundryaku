/* Local browser verification of FAQ explanations and address paraphrases. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const fs = require('node:fs/promises');
const path = require('node:path');

async function run() {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const output = path.resolve(__dirname, '../docs/verification');
  await fs.mkdir(output, { recursive: true });
  const results = [];
  try {
    for (const mobile of [false, true]) {
      const context = await browser.newContext({ viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 980 } });
      const page = await context.newPage();
      const errors = [];
      const closeDrawer = async () => {
        const backdrop = page.locator('.fi-sidebar-close-overlay');
        if (mobile && await backdrop.isVisible()) {
          await backdrop.click({ position: { x: 370, y: 100 } });
          await backdrop.waitFor({ state: 'hidden' });
        }
      };
      page.on('pageerror', error => errors.push(error.message));
      await page.goto('http://127.0.0.1:8000/admin/login');
      await page.getByLabel('Alamat email').fill(process.env.QA_EMAIL || 'admin@laundryaku.test');
      await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
      await page.getByRole('button', { name: 'Masuk', exact: true }).click();
      await page.waitForURL('**/admin');
      // Use the dashboard's actual destinations; avoid assumptions about route slugs.
      const kbUrl = await page.locator('aside').getByRole('link', { name: 'Knowledge Base', exact: true }).getAttribute('href');
      const labUrl = await page.locator('aside').getByRole('link', { name: 'Uji Chatbot', exact: true }).getAttribute('href');
      await page.goto(kbUrl, { waitUntil: 'networkidle' });
      await closeDrawer();
      await page.getByText('Hanya FAQ berstatus Aktif yang digunakan chatbot.', { exact: false }).waitFor();
      await page.getByRole('columnheader', { name: mobile ? 'FAQ dan sumber jawaban' : 'Sumber jawaban', exact: false }).waitFor();
      await page.getByText('Teks FAQ', { exact: false }).count().then(count => {
        if (!count) throw new Error('Missing plain-text source label');
      });
      await page.getByPlaceholder('Cari', { exact: true }).fill('Di mana alamat LaundryAku?');
      await page.getByLabel('Status FAQ', { exact: true }).selectOption('published');
      await page.locator('table').getByText(mobile ? 'Alamat outlet · Aktif' : 'Alamat outlet', { exact: true }).waitFor();
      await page.screenshot({ path: path.join(output, `knowledge-followup-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });
      await page.goto(labUrl, { waitUntil: 'networkidle' });
      // Filament persists the drawer state across full-page navigation on phones.
      // Close the visible backdrop before interacting with the simulation form.
      await closeDrawer();
      await page.getByLabel('Pertanyaan', { exact: true }).waitFor();
      let addressAnswer;
      const messages = [];
      for (const message of ['Alamat', 'alamatnya di mana?', 'halo alamatnya di mana?']) {
        await page.getByLabel('Pertanyaan', { exact: true }).fill(message);
        await Promise.all([
          page.waitForResponse(response => response.url().includes('/livewire/update') && response.request().method() === 'POST'),
          page.getByRole('button', { name: 'Uji jawaban', exact: true }).click(),
        ]).catch(async error => {
          await page.screenshot({ path: path.join(output, 'chatbot-followup-failure.png'), fullPage: true });
          console.error(await page.locator('main').ariaSnapshot());
          console.error('Browser errors:', errors);
          throw error;
        });
        await page.getByText('Jenis respons: matched', { exact: false }).waitFor();
        const answer = await page.locator('div[style="white-space: pre-wrap"]').innerText();
        if (!answer.startsWith('Alamat ')) throw new Error('Missing outlet address');
        if (addressAnswer && answer !== addressAnswer) throw new Error('Address paraphrase changed the answer');
        addressAnswer = answer;
        messages.push({ message, matched: true, same_database_address: true });
      }
      await page.screenshot({ path: path.join(output, `chatbot-followup-${mobile ? 'mobile' : 'desktop'}.png`), fullPage: true });
      if (errors.length) throw new Error(JSON.stringify(errors));
      results.push({ viewport: mobile ? '390x844' : '1440x980', knowledge_explanation_visible: true, messages, browser_errors: errors });
      await context.close();
    }
    await fs.writeFile(path.join(output, 'chatbot-followup-browser-20261003.json'), JSON.stringify({ kind: 'local_read_only_browser_no_whatsapp', results }, null, 2));
    console.log('Knowledge Base and address paraphrases passed on desktop and mobile.');
  } finally {
    await browser.close();
  }
}

run().catch(error => { console.error(error.stack); process.exitCode = 1; });
