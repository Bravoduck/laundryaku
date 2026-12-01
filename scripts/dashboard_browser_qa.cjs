/* Local browser checks. No WhatsApp connection, customer messages, or database writes. */
const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const fs = require('node:fs/promises');
const path = require('node:path');

async function run() {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const page = await browser.newPage({ viewport: { width: 1440, height: 980 } });
  const errors = [];
  page.on('pageerror', (error) => errors.push(error.message));
  const requests = [];
  const htmlTimings = [];
  page.on('requestfinished', (request) => {
    if (request.url().startsWith('http://127.0.0.1:8000/admin') && ['document', 'fetch'].includes(request.resourceType())) {
      const timing = request.timing();
      htmlTimings.push({ path: new URL(request.url()).pathname, server_response_ms: Math.round(timing.responseStart - timing.requestStart), request_total_ms: Math.round(timing.responseEnd) });
    }
  });
  page.on('request', (request) => { if (request.isNavigationRequest() && request.frame() === page.mainFrame()) requests.push(request.url()); });
  try {
    await page.goto('http://127.0.0.1:8000/admin/login');
    await page.getByLabel('Alamat email').fill(process.env.QA_EMAIL || 'admin@laundryaku.test');
    await page.getByLabel('Kata sandi', { exact: false }).fill(process.env.QA_PASSWORD || 'password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL('**/admin', { timeout: 15000 });
    await page.getByText('Ringkasan Hari Ini', { exact: true }).waitFor();
    const navigation = [];
    for (const [label, target, heading] of [
      ['Knowledge Base', '**/admin/knowledge-bases', 'Knowledge Base Chatbot'],
      ['Uji Chatbot', '**/admin/chatbot-lab', 'Simulasi jawaban pelanggan'],
    ]) {
      const link = page.locator('aside').getByRole('link', { name: label, exact: true });
      if (await link.count() !== 1) throw new Error(`Navigation link is not unique: ${label}`);
      const navigationRequestsBefore = requests.length;
      const started = performance.now();
      await link.click();
      await page.waitForURL(target);
      const title = page.getByRole('heading', { name: heading, exact: true });
      if (await title.count() !== 1) throw new Error(`Page heading is not unique: ${heading}`);
      await title.waitFor();
      navigation.push({ page: label, duration_ms: Math.round(performance.now() - started), full_document_navigation: requests.length !== navigationRequestsBefore });
    }
    await page.getByLabel('Pertanyaan', { exact: true }).fill('harga setrika saja');
    await page.getByRole('button', { name: 'Uji jawaban', exact: true }).click();
    await page.getByText('Jawaban chatbot', { exact: true }).waitFor({ timeout: 30000 });
    await page.getByText('Analisis cosine similarity', { exact: true }).waitFor();
    const answer = await page.locator('div[style="white-space: pre-wrap"]').innerText();
    if (!answer.includes('Setrika') || !answer.includes('Rp')) throw new Error('Lab did not return a live price');
    if (errors.length) throw new Error(`Browser errors: ${errors.join('; ')}`);
    const output = path.resolve(__dirname, '../docs/verification');
    await fs.mkdir(output, { recursive: true });
    await page.screenshot({ path: path.join(output, 'chatbot-lab.png'), fullPage: true });
    await fs.writeFile(path.join(output, 'dashboard-browser.json'), JSON.stringify({ browser: 'Chrome local', viewport: '1440x980', navigation, htmlTimings, price_lab_passed: true, browser_errors: errors }, null, 2));
    console.log(JSON.stringify({ navigation, htmlTimings, price_lab_passed: true, browser_errors: errors }));
  } finally {
    await browser.close();
  }
}

run().catch((error) => { console.error(error.message); process.exitCode = 1; });
