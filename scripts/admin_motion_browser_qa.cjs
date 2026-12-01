// Read-only browser QA against the isolated media app.
const {chromium}=require('../.codex-backups/local-qa/node_modules/playwright');
const fs=require('node:fs/promises');
const path=require('node:path');
const assert=require('node:assert/strict');
const base='http://127.0.0.1:8015';
const output=path.resolve(__dirname,'../docs/verification/whatsapp-media-20261009');
(async()=>{
  const b=await chromium.launch({channel:'chrome',headless:true}); const checks=[]; const errors=[];
  try {
    const ctx=await b.newContext(); const p=await ctx.newPage();p.on('pageerror',e=>errors.push(e.message));
    await p.goto(base+'/admin/login');await p.getByLabel('Alamat email').fill('admin@laundryaku.test');
    await p.getByLabel('Kata sandi',{exact:false}).fill('password');await p.getByRole('button',{name:'Masuk',exact:true}).click();await p.waitForURL(base+'/admin');
    const routes=await p.locator('.fi-sidebar a.fi-sidebar-item-button').evaluateAll(links=>links.map(a=>({name:a.textContent.trim(),url:a.href})));
    for(const width of [390,768,1440]){
      await p.setViewportSize({width,height:900});
      for(const route of routes){
        const r=await p.goto(route.url);assert.equal(r.status(),200,route.name);await p.locator('.fi-page').waitFor();
        const state=await p.evaluate(()=>({width:innerWidth,sw:document.documentElement.scrollWidth,animation:getComputedStyle(document.querySelector('.fi-page')).animationName,
          sidebar:getComputedStyle(document.querySelector('.fi-sidebar')).transitionDuration,styleCount:document.querySelectorAll('#laundry-admin-ui-styles').length}));
        assert.ok(state.sw<=width+1,route.name+' width '+width);assert.equal(state.animation,'laundry-page-arrive');assert.equal(state.styleCount,1);
        checks.push({name:route.name,width,state,passed:true});
      }
      console.log('Admin pages motion and layout verified: '+width);
    }
    assert.deepEqual(errors,[]);
  }finally{await fs.writeFile(path.join(output,'admin-motion-results.json'),JSON.stringify({checks,errors},null,2));await b.close();}
})().catch(e=>{console.error(e.stack);process.exitCode=1});
