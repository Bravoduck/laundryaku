const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = 'http://127.0.0.1:8020';
const gateway = 'http://127.0.0.1:3020';
const output = path.resolve(__dirname, '../docs/verification/whatsapp-staff-20261010');
const results = [], errors = [];
const passed = check => { results.push({ check, passed: true }); console.log('PASS '+check); };
async function login(page, email) {
  await page.goto(base+'/admin/login');
  await page.getByLabel('Alamat email').fill(email);
  await page.getByLabel('Kata sandi', { exact: false }).fill('password');
  await page.getByRole('button', { name: 'Masuk', exact: true }).click();
  await page.waitForURL(base+'/admin');
}
async function openChat(page) {
  await page.goto(base+'/admin/whatsapp');
  await page.getByRole('button', { name: 'Buka percakapan Keluarga Bu Sari', exact: true }).click();
  await page.locator('.wa-chat-person h2').waitFor();
}
async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const owner = await browser.newContext({ viewport: { width: 1440, height: 960 } });
  const page = await owner.newPage(); page.setDefaultTimeout(20000);
  page.on('pageerror', error => errors.push(error.message));
  try {
    await login(page, 'admin@laundryaku.test');
    await openChat(page);
    await page.locator('[data-handoff-deadline]').waitFor();
    const initial = await page.locator('.wa-countdown>span').first().textContent();
    for (let index=0; index<3; index++) {
      await page.evaluate(async () => { await Alpine.$data(document.querySelector('.wa')).$wire.syncInbox(); });
    }
    await page.waitForFunction(value => document.querySelector('.wa-countdown>span').textContent !== value, initial);
    const after = await page.locator('.wa-countdown>span').first().textContent();
    console.log('Timer', initial, '→', after);
    passed('Timer keeps ticking through repeated Livewire updates');
    await page.locator('.wa-message-row').filter({ hasText:'Pesan audit staff yang masih dapat diperiksa owner.' }).waitFor();
    assert.ok(await page.locator('.wa-message-author').filter({ hasText:'Owner' }).count());
    assert.ok(await page.locator('.wa-message-author').filter({ hasText:'Staff' }).count());
    await page.screenshot({ path:path.join(output,'owner-chat-desktop-light.png') });
    passed('Owner can inspect original staff-deleted content and sender attribution');

    const voice = page.locator('.wa-audio');
    await voice.getByRole('button', { name:'Putar pesan suara', exact:true }).click();
    await page.waitForFunction(() => document.querySelector('.wa-audio audio').currentTime > 0.1);
    const position = await voice.locator('audio').evaluate(audio => audio.currentTime);
    await page.evaluate(async () => { await Alpine.$data(document.querySelector('.wa')).$wire.syncInbox(); });
    const retained = await voice.locator('audio').evaluate(audio => audio.currentTime);
    assert.ok(retained >= position, 'Playback position must survive message sync');
    passed('Voice note playback and progress survive chat updates');
    await page.getByRole('button', { name:'Kirim ulang', exact:true }).click();
    await page.getByRole('button', { name:'Kirim ulang', exact:true }).waitFor({ state:'hidden' });
    const sent = await (await fetch(gateway+'/qa/sends')).json(); assert.equal(sent.length,1);
    passed('Retry sends the failed message once');

    await page.locator('#wa-message').fill('Draf yang tetap tersimpan');
    await page.keyboard.press('Escape');
    await page.locator('.wa-welcome').waitFor();
    await page.getByRole('button', { name:'Buka percakapan Keluarga Bu Sari', exact:true }).click();
    await page.waitForFunction(() => document.querySelector('#wa-message')?.value === 'Draf yang tetap tersimpan');
    passed('Escape closes chat and preserves draft');
    await page.getByRole('button', { name:'Detail kontak dan order', exact:true }).click();
    await page.locator('#wa-customer-details').waitFor({state:'visible'});
    await page.keyboard.press('Escape');
    await page.locator('#wa-customer-details').waitFor({state:'hidden'});
    assert.ok(await page.locator('.wa-chat-person h2').isVisible());
    passed('Escape closes an open panel before closing the conversation');

    await page.goto(base+'/admin/staff-access');
    await page.getByRole('heading', {name:'Manajemen Staff',exact:true}).waitFor();
    await page.screenshot({ path:path.join(output,'staff-management-desktop.png') });
    await page.getByRole('button',{name:'Atur akses',exact:true}).click();
    await page.getByText('Akses Staff Laundryaku',{exact:true}).waitFor();
    await page.screenshot({path:path.join(output,'staff-permissions-desktop.png')});
    assert.ok(await page.getByText('Kelola perangkat WhatsApp',{exact:true}).isVisible());
    assert.ok(await page.getByText('Koreksi penerimaan',{exact:true}).isVisible());
    passed('Owner management shows profile CRUD and granular permission groups');
    await page.keyboard.press('Escape');

    await fetch(gateway+'/qa/state?state=logged_out');
    await page.goto(base+'/admin/whatsapp');
    await page.getByRole('button',{name:'Hubungkan',exact:true}).click();
    await page.getByRole('button',{name:'Tautkan dengan nomor telepon',exact:true}).click();
    await page.getByLabel('Nomor WhatsApp',{exact:true}).filter({visible:true}).fill('081234567890');
    await page.screenshot({path:path.join(output,'phone-login-number.png')});
    await page.getByRole('button',{name:'Dapatkan kode',exact:true}).click();
    await page.getByRole('heading',{name:'Masukkan kode di ponsel',exact:true}).waitFor();
    assert.equal(await page.locator('.wa-phone-code kbd').allTextContents().then(values=>values.join('')), 'AB12CD34');
    await page.screenshot({path:path.join(output,'phone-login-code.png')});
    await page.getByRole('button',{name:'Gunakan nomor lain',exact:true}).click();
    await page.getByRole('heading',{name:'Masukkan nomor telepon',exact:true}).waitFor();
    await page.getByRole('button',{name:'Tautkan dengan kode QR',exact:true}).click();
    await page.locator('.wa-qr').waitFor();
    passed('Phone login number, code, edit-number, and QR navigation work');
    await page.keyboard.press('Escape');
    await fetch(gateway+'/qa/state?state=connected');

    for (const width of [390,768,1440]) {
      await page.setViewportSize({width,height:900});
      await openChat(page);
      for (const dark of [false,true]) {
        await page.evaluate(dark => document.documentElement.classList.toggle('dark',dark),dark);
        await page.screenshot({path:path.join(output,`chat-${width}-${dark?'dark':'light'}.png`)});
        const overflow=await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+1); assert.equal(overflow,false,`No horizontal overflow at ${width}`);
      }
    }
    passed('Chat layout fits desktop, tablet, and mobile in light/dark themes');
    const staffContext = await browser.newContext({viewport:{width:390,height:844}});
    const staff=await staffContext.newPage(); staff.on('pageerror',error=>errors.push(error.message));
    await login(staff,'staff@laundryaku.test');
    await openChat(staff);
    assert.equal(await staff.getByText('Pesan audit staff yang masih dapat diperiksa owner.',{exact:true}).count(),0);
    assert.equal(await staff.getByRole('button',{name:'Perangkat',exact:true}).count(),0);
    const incoming=staff.locator('.wa-message-row').filter({hasText:'Nomor order saya ORD-QA1000.'});
    const incomingId=await incoming.getAttribute('data-message-id');
    await incoming.locator('.wa-bubble').click({button:'right'});
    await staff.getByRole('menuitem',{name:'Hapus pesan',exact:true}).click();
    await staff.getByRole('heading',{name:'Hapus pesan?',exact:true}).waitFor();
    await staff.getByRole('button',{name:'Hapus pesan',exact:true}).click();
    await staff.locator(`[data-message-id="${incomingId}"]`).getByText('Pesan dihapus oleh staff',{exact:true}).waitFor();
    await staff.screenshot({path:path.join(output,'staff-deleted-message-mobile.png')});
    passed('Staff deletion creates a tombstone while owner audit content stays private');
    await staff.goto(base+'/admin/staff-access');
    assert.equal((await staff.locator('body').textContent()).includes('403'),true);
    passed('Staff cannot access owner staff management');
    assert.deepEqual(errors,[]);
    passed('No browser JavaScript errors');
  } finally {
    await fs.writeFile(path.join(output,'results.json'),JSON.stringify({results,errors},null,2));
    await browser.close();
  }
}
run().catch(error=>{console.error(error); process.exitCode=1;});
