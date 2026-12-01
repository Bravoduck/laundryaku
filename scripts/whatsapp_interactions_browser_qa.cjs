const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = 'http://127.0.0.1:8016';
const gateway = 'http://127.0.0.1:3016';
const output = path.resolve(__dirname, '../docs/verification/whatsapp-interactions-20261009');
const fixtures = path.resolve(__dirname, '../.codex-backups/whatsapp-interactions-20261009/fixtures');

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const errors = []; const results = [];
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage(); page.setDefaultTimeout(25000);
  page.on('pageerror', e => errors.push(e.message));
  const passed = check => { results.push({ check, passed: true }); console.log('PASS: ' + check); };
  const openChat = async (tab) => {
    await tab.goto(base + '/admin/whatsapp');
    await tab.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
    await tab.locator('.wa-chat-person h2').waitFor();
  };
  const runId = Date.now().toString().slice(-6);
  const replyTitle = 'Jam operasional QA ' + runId;
  const shortcut = 'jam_qa_' + runId;
  const menu = page.getByRole('menu', { name: 'Tindakan pesan' });
  const incoming = page.locator('.wa-message-row:not(.is-outbound)').filter({ hasText: 'Halo, apakah cucian saya sudah siap diambil sore ini?' });
  const openMenu = async row => {
    await row.locator('.wa-bubble').click({ button: 'right' });
    await menu.waitFor({ state: 'visible' });
  };
  try {
    await fetch(gateway + '/qa/presence?state=online');
    await page.goto(base + '/admin/login');
    await page.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await page.getByLabel('Kata sandi', { exact: false }).fill('password');
    await page.getByRole('button', { name: 'Masuk', exact: true }).click();
    await page.waitForURL(base + '/admin');
    await openChat(page);
    await page.waitForFunction(() => Alpine.$data(document.querySelector('.wa')).presenceState === 'online');
    await fetch(gateway + '/qa/presence?state=typing');
    await page.locator('.wa-contact-presence').filter({ hasText: 'sedang mengetik' }).waitFor();
    await page.screenshot({ animations: 'disabled', path: path.join(output, 'desktop-typing.png') });
    await fetch(gateway + '/qa/presence?state=unknown');
    await page.waitForFunction(() => !Alpine.$data(document.querySelector('.wa')).presenceLabel());
    passed('Actual online/typing updates and privacy-safe unknown state');

    await page.waitForFunction(() => document.querySelector('.wa-chat-header .wa-avatar img').naturalWidth === 800);
    await page.locator('.wa-chat-header .wa-avatar').click();
    await page.getByRole('heading', { name: 'Foto profil', exact: true }).waitFor();
    await page.screenshot({ animations: 'disabled', path: path.join(output, 'profile-photo-full.png') });
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Detail kontak dan order', exact: true }).click();
    await page.locator('.wa-customer-card .wa-avatar').click();
    await page.getByRole('heading', { name: 'Foto profil', exact: true }).waitFor();
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Edit penanda', exact: true }).click();
    await page.locator('#wa-contact-label-input').fill('Pelanggan Sari');
    await page.getByRole('button', { name: 'Simpan penanda', exact: true }).click();
    await page.locator('.wa-chat-person h2').filter({ hasText: 'Pelanggan Sari' }).waitFor();
    assert.equal(await page.locator('.wa-chat-header .wa-avatar img').evaluate(e => e.naturalWidth), 800);
    assert.equal(await page.locator('.wa-customer-card .wa-avatar img').evaluate(e => e.naturalWidth), 800);
    await page.getByRole('button', { name: 'Edit penanda', exact: true }).click();
    await page.locator('#wa-contact-label-input').fill('Keluarga Bu Sari');
    await page.getByRole('button', { name: 'Simpan penanda', exact: true }).click();
    await page.locator('.wa-chat-person h2').filter({ hasText: 'Keluarga Bu Sari' }).waitFor();
    await page.getByRole('button', { name: 'Tutup detail', exact: true }).click();
    passed('Full profile photo from header/details survives label edits');

    await openMenu(incoming);
    await page.screenshot({ animations: 'disabled', path: path.join(output, 'message-context-menu.png') });
    assert.equal(await menu.getByRole('menuitem', { name: 'Unduh lampiran', exact: true }).isVisible(), false);
    await menu.getByRole('button', { name: 'Reaksi 👍', exact: true }).click();
    await incoming.locator('.wa-message-reactions').getByRole('button').filter({ hasText: '👍' }).waitFor();
    await incoming.locator('.wa-message-reactions').getByRole('button').filter({ hasText: '👍' }).click();
    await incoming.locator('.wa-message-reactions').waitFor({ state: 'hidden' });
    await openMenu(incoming);
    await menu.getByRole('button', { name: 'Emoji lainnya', exact: true }).click();
    await menu.getByRole('button', { name: 'Reaksi ✅', exact: true }).click();
    await incoming.locator('.wa-message-reactions').getByRole('button').filter({ hasText: '✅' }).waitFor();
    passed('Context menu, emoji picker, reaction add/remove');

    await openMenu(incoming);
    await menu.getByRole('menuitem', { name: 'Balas', exact: true }).click();
    await page.locator('.wa-reply-preview').waitFor();
    const replyText = 'Baik, Kak. Kami bantu periksa cucian Anda. ' + runId;
    await page.getByLabel('Tulis pesan', { exact: true }).fill(replyText);
    await page.getByLabel('Tulis pesan', { exact: true }).press('Enter');
    const replyRow = page.locator('.wa-message-row.is-outbound').filter({ has: page.locator('p').filter({ hasText: replyText }) });
    await replyRow.waitFor();
    assert.ok((await replyRow.locator('.wa-quoted-message').innerText()).includes('Halo, apakah cucian'));
    let sends = await (await fetch(gateway + '/qa/sends')).json();
    assert.equal(sends.at(-1).quoted.provider_id, 'QA-LATEST');
    passed('Native text reply with quoted message and automatic takeover');

    const photoRow = page.locator('.wa-message-row:not(.is-outbound)').filter({ has: page.locator('.wa-photo-button') });
    await openMenu(photoRow);
    assert.equal(await menu.getByRole('menuitem', { name: 'Unduh lampiran', exact: true }).isVisible(), true);
    await menu.getByRole('menuitem', { name: 'Balas', exact: true }).click();
    await page.locator('.wa-reply-preview').waitFor();
    await page.locator('[x-ref="documentInput"]').setInputFiles(path.join(fixtures, 'nota.pdf'));
    await page.waitForFunction(() => Alpine.$data(document.querySelector('.wa')).attachmentReady);
    await page.getByRole('button', { name: 'Kirim pesan', exact: true }).click();
    await page.locator('.wa-attachment-preview').waitFor({ state: 'hidden' });
    sends = await (await fetch(gateway + '/qa/sends')).json();
    assert.equal(sends.at(-1).quoted.provider_id, 'MEDIA-QA-0');
    assert.equal(sends.at(-1).media.kind, 'document');
    passed('Reply to photo with an original document attachment');

    await openMenu(incoming);
    await menu.getByRole('menuitem', { name: 'Sematkan pesan', exact: true }).click();
    await page.locator('.wa-pinned-strip').waitFor();
    await page.screenshot({ animations: 'disabled', path: path.join(output, 'reply-reaction-pin.png') });
    await openMenu(incoming);
    await menu.getByRole('menuitem', { name: 'Lepas sematan', exact: true }).click();
    await page.locator('.wa-pinned-strip').waitFor({ state: 'hidden' });
    passed('Native pin and unpin with conversation summary');

    await openMenu(photoRow);
    await menu.getByRole('menuitem', { name: 'Teruskan', exact: true }).click();
    await page.getByRole('heading', { name: 'Teruskan pesan', exact: true }).waitFor();
    await page.locator('.wa-forward-contact').filter({ hasText: '+6281234567891' }).locator('input').check();
    await page.getByRole('button', { name: 'Teruskan', exact: true }).click();
    await page.getByRole('heading', { name: 'Teruskan pesan', exact: true }).waitFor({ state: 'hidden' });
    sends = await (await fetch(gateway + '/qa/sends')).json();
    assert.equal(sends.at(-1).number, '6281234567891'); assert.equal(sends.at(-1).is_forwarded, true);
    assert.equal(sends.at(-1).media.kind, 'image');
    passed('Forward original attachment to chosen contact');

    await page.getByRole('button', { name: 'Balasan cepat', exact: true }).click();
    await page.getByRole('button', { name: 'Edit balasan cepat', exact: true }).click();
    await page.getByLabel('Nama balasan', { exact: true }).fill(replyTitle);
    await page.getByLabel('Pintasan', { exact: true }).fill(shortcut);
    await page.getByLabel('Isi pesan', { exact: true }).fill('Kami buka setiap hari pukul 08.00–20.00.');
    await page.getByRole('button', { name: 'Simpan balasan', exact: true }).click();
    await page.getByRole('button', { name: 'Edit ' + replyTitle, exact: true }).waitFor();
    await page.getByRole('button', { name: 'Edit ' + replyTitle, exact: true }).click();
    await page.waitForFunction(title => document.querySelector('#wa-reply-title').value === title, replyTitle);
    await page.getByLabel('Isi pesan', { exact: true }).fill('Kami buka setiap hari pukul 08.00–21.00.');
    await page.getByRole('button', { name: 'Simpan balasan', exact: true }).click();
    await page.waitForFunction(() => document.querySelector('#wa-reply-title').value === '');
    await page.getByRole('button', { name: 'Edit ' + replyTitle, exact: true }).click();
    await page.waitForFunction(title => document.querySelector('#wa-reply-title').value === title, replyTitle);
    await page.screenshot({ animations: 'disabled', path: path.join(output, 'quick-replies-editor.png') });
    await page.locator('.wa-reply-editor').getByRole('button', { name: 'Tutup', exact: true }).click();
    await page.getByLabel('Tulis pesan', { exact: true }).fill('/' + shortcut);
    await page.getByRole('button', { name: replyTitle, exact: true }).click();
    await page.waitForFunction(() => document.querySelector('#wa-message').value === 'Kami buka setiap hari pukul 08.00–21.00.');
    await page.getByLabel('Tulis pesan', { exact: true }).fill('');
    passed('Create/edit custom quick replies and use slash shortcuts as drafts');

    await page.getByRole('button', { name: 'Cari dalam percakapan', exact: true }).click();
    await page.getByLabel('Kata pencarian pesan', { exact: true }).fill('referensi-arsip-unik');
    await page.locator('.wa-search-results button').filter({ hasText: 'referensi-arsip-unik' }).waitFor();
    await page.screenshot({ animations: 'disabled', path: path.join(output, 'search-old-history.png') });
    await page.locator('.wa-search-results button').filter({ hasText: 'referensi-arsip-unik' }).click();
    await page.locator('.wa-message-highlight').filter({ hasText: 'referensi-arsip-unik' }).waitFor();
    await page.getByRole('button', { name: 'Kembali ke pesan terbaru', exact: true }).click();
    await incoming.waitFor();
    passed('Search and navigate to a message older than 1,000 records');

    const replyId = await replyRow.getAttribute('data-message-id');
    await openMenu(replyRow);
    await menu.getByRole('menuitem', { name: 'Hapus pesan', exact: true }).click();
    await page.getByRole('heading', { name: 'Hapus pesan?', exact: true }).waitFor();
    await page.getByRole('button', { name: 'Hapus pesan', exact: true }).click();
    await page.locator('[data-message-id="' + replyId + '"] .wa-deleted-message').waitFor();
    assert.equal(await page.getByText(replyText, { exact: true }).count(), 0);
    passed('Owner deletion is confirmed and renders a tombstone');

    const state = await context.storageState();
    for (const screen of [{ width: 1366, height: 768 }, { width: 768, height: 1024 }, { width: 390, height: 844 }, { width: 320, height: 640 }]) {
      const ctx = await browser.newContext({ storageState: state, viewport: screen });
      const tab = await ctx.newPage(); tab.on('pageerror', e => errors.push(e.message));
      await openChat(tab);
      await tab.waitForFunction(() => document.querySelector('.wa-workspace').style.getPropertyValue('--wa-height'));
      await tab.screenshot({ animations: 'disabled', path: path.join(output, `chat-${screen.width}-light.png`) });
      const geometry = await tab.evaluate(() => ({ width: document.documentElement.scrollWidth, height: document.documentElement.scrollHeight,
        composerBottom: document.querySelector('.wa-composer').getBoundingClientRect().bottom }));
      assert.ok(geometry.width <= screen.width + 1, 'Horizontal overflow ' + JSON.stringify(geometry));
      assert.ok(geometry.height <= screen.height + 1, 'Vertical overflow ' + JSON.stringify(geometry));
      assert.ok(geometry.composerBottom <= screen.height + 1);
      const bubble = tab.locator('.wa-message-row:not(.is-outbound)').filter({ hasText: 'Halo, apakah cucian saya sudah siap diambil sore ini?' });
      await bubble.locator('.wa-message-menu-button').click();
      await tab.getByRole('menu', { name: 'Tindakan pesan' }).waitFor();
      const box = await tab.getByRole('menu', { name: 'Tindakan pesan' }).boundingBox();
      assert.ok(box.x >= 0 && box.y >= 0 && box.x + box.width <= screen.width + 1 && box.y + box.height <= screen.height + 1);
      await tab.screenshot({ animations: 'disabled', path: path.join(output, `menu-${screen.width}-light.png`) });
      await tab.keyboard.press('Escape');
      await tab.getByRole('button', { name: 'Cari dalam percakapan', exact: true }).click();
      await tab.getByLabel('Kata pencarian pesan', { exact: true }).fill('nota.pdf');
      await tab.waitForFunction(() => document.querySelectorAll('.wa-search-results button').length > 0);
      await tab.screenshot({ animations: 'disabled', path: path.join(output, `search-${screen.width}-light.png`) });
      await tab.getByRole('button', { name: 'Tutup pencarian pesan', exact: true }).click();
      await tab.evaluate(() => localStorage.setItem('theme', 'dark'));
      await tab.reload(); await tab.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
      await tab.locator('.wa-chat-person h2').waitFor();
      await tab.screenshot({ animations: 'disabled', path: path.join(output, `chat-${screen.width}-dark.png`) });
      await ctx.close();
      passed('Responsive light/dark, search and bounded context menu: ' + screen.width);
    }

    const staffContext = await browser.newContext({ viewport: { width: 1366, height: 768 } });
    const staffPage = await staffContext.newPage(); staffPage.on('pageerror', e => errors.push(e.message));
    await staffPage.goto(base + '/admin/login');
    await staffPage.getByLabel('Alamat email').fill('staff@laundryaku.test');
    await staffPage.getByLabel('Kata sandi', { exact: false }).fill('password');
    await staffPage.getByRole('button', { name: 'Masuk', exact: true }).click();
    await staffPage.waitForURL(base + '/admin'); await openChat(staffPage);
    const staffBubble = staffPage.locator('.wa-message-row:not(.is-outbound)').filter({ hasText: 'Halo, apakah cucian saya sudah siap diambil sore ini?' });
    await staffBubble.locator('.wa-bubble').click({ button: 'right' });
    await staffPage.getByRole('menu', { name: 'Tindakan pesan' }).waitFor();
    assert.equal(await staffPage.getByRole('menuitem', { name: 'Hapus pesan', exact: true }).count(), 0);
    await staffPage.screenshot({ animations: 'disabled', path: path.join(output, 'staff-menu-without-delete.png') });
    await staffContext.close(); passed('Staff menu omits deletion');
    assert.deepEqual(errors, []);
  } finally {
    await page.screenshot({ animations: 'disabled', path: path.join(output, 'last-state.png') }).catch(() => {});
    await fs.writeFile(path.join(output, 'results.json'), JSON.stringify({ results, errors }, null, 2));
    await browser.close();
  }
}
run().catch(error => { console.error(error.stack); process.exitCode = 1; });
