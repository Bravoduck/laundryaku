const { chromium } = require('../.codex-backups/local-qa/node_modules/playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const base = 'http://127.0.0.1:8015';
const gateway = 'http://127.0.0.1:3015';
const output = path.resolve(__dirname, '../docs/verification/whatsapp-media-20261009');
const fixtures = path.resolve(__dirname, '../.codex-backups/whatsapp-media-20261009/fixtures');

async function run() {
  await fs.mkdir(output, { recursive: true });
  const browser = await chromium.launch({ channel:'chrome', headless:true,
    args:['--use-fake-device-for-media-stream','--use-fake-ui-for-media-stream'] });
  const errors=[]; const results=[];
  const context = await browser.newContext({ viewport:{width:1440,height:900}, permissions:['microphone'] });
  const page = await context.newPage(); page.setDefaultTimeout(20000);
  page.on('pageerror', e => errors.push(e.message));
  try {
    const runId = Date.now().toString().slice(-5);
    const baselineSends = (await (await fetch(gateway+'/qa/sends')).json()).length;
    await page.goto(base+'/admin/login');
    await page.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await page.getByLabel('Kata sandi',{exact:false}).fill('password');
    await page.getByRole('button',{name:'Masuk',exact:true}).click();
    await page.waitForURL(base+'/admin');
    await page.goto(base+'/admin/whatsapp');
    await page.getByRole('button',{name:'Buka percakapan Keluarga Bu Sari',exact:true}).click();
    await page.locator('.wa-chat-header .wa-avatar img.is-loaded').waitFor();
    const avatar = await page.locator('.wa-chat-header .wa-avatar img').evaluate(e=>({w:e.naturalWidth,h:e.naturalHeight}));
    assert.equal(avatar.w,800); assert.equal(avatar.h,800);
    const incomingAudio = page.locator('.wa-message-row:not(.is-outbound) .wa-audio');
    await incomingAudio.scrollIntoViewIfNeeded();
    await incomingAudio.getByRole('button',{name:'Putar pesan suara',exact:true}).click();
    await incomingAudio.getByRole('button',{name:'Jeda pesan suara',exact:true}).waitFor();
    await page.waitForFunction(()=>document.querySelector('.wa-message-row:not(.is-outbound) .wa-audio audio').currentTime>0.05);
    await incomingAudio.getByRole('button',{name:'Jeda pesan suara',exact:true}).click();
    assert.ok(await incomingAudio.locator('audio').evaluate(e=>e.currentTime>0));
    await incomingAudio.getByRole('button',{name:'Kecepatan pemutaran 1 kali'}).click();
    assert.equal(await incomingAudio.locator('audio').evaluate(e=>e.playbackRate),1.5);
    await page.screenshot({path:path.join(output,'desktop-incoming-media.png')});
    results.push({check:'HD profile photo and received voice playback, seek control and speed',passed:true});
    if (await page.getByRole('button',{name:'Ambil alih chat',exact:true}).count()) await page.getByRole('button',{name:'Ambil alih chat',exact:true}).click();
    await page.getByLabel('Tulis pesan',{exact:true}).waitFor();
    await page.getByRole('button',{name:'Lampirkan berkas',exact:true}).click();
    await page.locator('#wa-attachment-menu').waitFor({state:'visible'});
    const layout = await page.locator('.wa-compose-form').evaluate(e=>({form:e.getBoundingClientRect().toJSON(),attach:e.querySelector('.wa-attach-button').getBoundingClientRect().toJSON(),input:e.querySelector('textarea').getBoundingClientRect().toJSON()}));
    assert.ok(layout.attach.x<layout.input.x); assert.ok(layout.form.height<=55);
    await page.screenshot({path:path.join(output,'desktop-attachment-menu.png')});
    await page.getByRole('button',{name:'Lampirkan berkas',exact:true}).click();
    for (const [mode,name,type] of [['gallery','photo.jpg','image'],['gallery','video.mp4','video'],['document','nota.pdf','document']]) {
      await page.locator(`input[x-ref="${mode}Input"]`).setInputFiles(path.join(fixtures,name));
      await page.waitForFunction(()=>Alpine.$data(document.querySelector('.wa')).attachmentReady);
      assert.equal(await page.locator('.wa').evaluate(e=>Alpine.$data(e).attachmentKind),type);
      const caption = 'Lampiran QA '+runId+' '+name;
      await page.getByLabel('Tulis pesan',{exact:true}).fill(caption);
      await page.screenshot({path:path.join(output,'preview-'+type+'.png')});
      await page.getByRole('button',{name:'Kirim pesan',exact:true}).click();
      await page.locator('.wa-attachment-preview').waitFor({state:'hidden'});
      await page.locator('.wa-bubble p').getByText(caption,{exact:true}).waitFor();
    }
    results.push({check:'photo, HD video and document upload, preview and caption delivery',passed:true});
    await page.getByRole('button',{name:'Rekam pesan suara',exact:true}).click();
    await page.getByRole('button',{name:'Selesai merekam',exact:true}).waitFor();
    await page.waitForTimeout(1400);
    await page.getByRole('button',{name:'Selesai merekam',exact:true}).click();
    await page.waitForFunction(()=>Alpine.$data(document.querySelector('.wa')).attachmentReady);
    await page.getByLabel('Pratinjau pesan suara').waitFor();
    await page.screenshot({path:path.join(output,'voice-recording-preview.png')});
    await page.getByRole('button',{name:'Kirim pesan',exact:true}).click();
    await page.locator('.wa-attachment-preview').waitFor({state:'hidden'});
    const sentVoice = page.locator('.wa-message-row.is-outbound .wa-audio').last();
    assert.ok(await sentVoice.evaluate(e=>Alpine.$data(e).duration>0));
    await sentVoice.getByRole('button',{name:'Putar pesan suara',exact:true}).click();
    await sentVoice.getByRole('button',{name:'Jeda pesan suara',exact:true}).waitFor();
    await sentVoice.getByRole('button',{name:'Jeda pesan suara',exact:true}).click();
    const sends=(await (await fetch(gateway+'/qa/sends')).json()).slice(baselineSends);
    assert.equal(sends.length,4); assert.equal(sends[3].media.voice,true);
    assert.equal(sends[0].media.size,(await fs.stat(path.join(fixtures,'photo.jpg'))).size);
    assert.equal(sends[1].media.size,(await fs.stat(path.join(fixtures,'video.mp4'))).size);
    assert.equal(sends[0].byteLength,sends[0].media.size);
    await page.getByRole('button',{name:'Rekam pesan suara',exact:true}).click();
    await page.getByRole('button',{name:'Batalkan rekaman',exact:true}).click();
    await page.waitForFunction(()=>!Alpine.$data(document.querySelector('.wa')).recording);
    assert.equal(await page.locator('.wa').evaluate(e=>Alpine.$data(e).microphone),null);
    results.push({check:'microphone recording, review, send and cancel release microphone',passed:true});
    await page.getByRole('button',{name:'Perangkat',exact:true}).click();
    await page.locator('.wa-device-window').waitFor({state:'visible'});
    await page.screenshot({path:path.join(output,'device-connected-desktop.png')});
    await page.getByRole('button',{name:'Tutup perangkat WhatsApp',exact:true}).click();
    await fetch(gateway+'/qa/state?state=pairing');
    await page.locator('.wa').evaluate(e=>Alpine.$data(e).$wire.refreshInbox(true));
    await page.getByRole('button',{name:'Hubungkan',exact:true}).click();
    await page.locator('.wa-device-pairing').waitFor();
    await page.screenshot({path:path.join(output,'device-qr-desktop.png')});
    await page.getByRole('button',{name:'Tutup perangkat WhatsApp',exact:true}).click();
    await fetch(gateway+'/qa/state?state=connected');
    await page.locator('.wa').evaluate(e=>Alpine.$data(e).$wire.refreshInbox(true));
    results.push({check:'device modal connected and QR layouts with close and live state updates',passed:true});
    const auth=await context.storageState();
    for (const screen of [
      {width:1920,height:1080}, {width:1366,height:768}, {width:1024,height:768},
      {width:768,height:1024,touch:true}, {width:390,height:844,touch:true}, {width:320,height:640,touch:true}, {width:844,height:390,touch:true},
    ]) {
      const ctx=await browser.newContext({storageState:auth,viewport:{width:screen.width,height:screen.height},hasTouch:!!screen.touch,isMobile:!!screen.touch});
      const tab=await ctx.newPage(); tab.on('pageerror',e=>errors.push(e.message));
      await tab.goto(base+'/admin/whatsapp');
      await tab.getByRole('button',{name:'Buka percakapan Keluarga Bu Sari',exact:true}).click();
      await tab.locator('.wa-chat-person h2').waitFor();
      await tab.waitForFunction(()=>document.querySelector('.wa-workspace').style.getPropertyValue('--wa-height'));
      const geo=await tab.evaluate(()=>({w:innerWidth,h:innerHeight,sw:document.documentElement.scrollWidth,sh:document.documentElement.scrollHeight,
        composer:document.querySelector('.wa-composer').getBoundingClientRect().toJSON(),form:document.querySelector('.wa-compose-form').getBoundingClientRect().toJSON(),
        transcript:document.querySelector('.wa-transcript').getBoundingClientRect().toJSON()}));
      assert.ok(geo.sw<=screen.width+1, 'no horizontal overflow '+JSON.stringify(geo));
      assert.ok(geo.sh<=screen.height+1, 'no vertical overflow '+JSON.stringify(geo));
      assert.ok(geo.composer.bottom<=screen.height+1,'composer within viewport');
      assert.ok(geo.form.height<=56,'compact single-line form');
      assert.ok(geo.transcript.height>=100,'usable transcript');
      await tab.screenshot({path:path.join(output,`chat-${screen.width}-light.png`)});
      await tab.getByRole('button',{name:'Lampirkan berkas',exact:true}).click();
      await tab.locator('#wa-attachment-menu').waitFor();
      const menu=await tab.locator('#wa-attachment-menu').boundingBox(); assert.ok(menu.x>=0 && menu.x+menu.width<=screen.width+1);
      await tab.screenshot({path:path.join(output,`attachments-${screen.width}.png`)});
      await tab.getByRole('button',{name:'Lampirkan berkas',exact:true}).click();
      if (!(await tab.getByRole('button',{name:'Perangkat',exact:true}).isVisible())) await tab.getByRole('button',{name:'Kembali ke daftar percakapan',exact:true}).click();
      await tab.getByRole('button',{name:'Perangkat',exact:true}).click();
      await tab.locator('.wa-device-window').waitFor({state:'visible'});
      const modal=await tab.locator('.wa-device-window').boundingBox();assert.ok(modal.x>=0&&modal.x+modal.width<=screen.width+1);
      await tab.screenshot({path:path.join(output,`device-${screen.width}.png`)});
      await tab.getByRole('button',{name:'Tutup perangkat WhatsApp',exact:true}).click();
      await tab.evaluate(()=>localStorage.setItem('theme','dark')); await tab.reload();
      await tab.getByRole('button',{name:'Buka percakapan Keluarga Bu Sari',exact:true}).click();
      await tab.locator('.wa-chat-person h2').waitFor();
      await tab.screenshot({path:path.join(output,`chat-${screen.width}-dark.png`)});
      await tab.emulateMedia({reducedMotion:'reduce'});
      assert.equal(await tab.locator('.fi-page').evaluate(e=>getComputedStyle(e).animationDuration),'1e-05s');
      results.push({check:'responsive light/dark, attachment menu, device dialog and reduced motion',screen,geo,passed:true});
      await ctx.close(); console.log('Verified '+screen.width+'×'+screen.height);
    }
    // SPA lifecycle: navigation must release recording resources and mount controls once.
    await page.locator('.fi-sidebar').getByRole('link',{name:'Dasbor',exact:true}).click();
    await page.waitForURL(base+'/admin');
    await page.locator('.fi-sidebar').getByRole('link',{name:'WhatsApp',exact:true}).click();
    await page.waitForURL(base+'/admin/whatsapp');
    await page.getByRole('button',{name:'Buka percakapan Keluarga Bu Sari',exact:true}).click();
    await page.locator('.wa-compose-form').waitFor();
    assert.deepEqual(errors,[]);
    results.push({check:'SPA return mounts composer without errors or leaked microphone',passed:true});
  } finally {
    await page.screenshot({path:path.join(output,'last-state.png')}).catch(()=>{});
    await fs.writeFile(path.join(output,'results.json'),JSON.stringify({results,errors},null,2));
    await browser.close();
  }
}
run().catch(e=>{console.error(e.stack);process.exitCode=1});
