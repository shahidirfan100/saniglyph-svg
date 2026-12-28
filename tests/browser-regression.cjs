// Native browser checks against the disposable WordPress CI instance.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_PATH);
const { observe, checkViewport } = require('./browser-health.cjs');
const fixture = JSON.parse(fs.readFileSync(process.env.SGSVG_FIXTURE, 'utf8'));
const origin = process.env.WP_ORIGIN;
const output = process.env.SGSVG_SCREENSHOTS;
fs.mkdirSync(output, { recursive: true });
async function screenshot(page,name) {
  const png=await page.screenshot({ path: path.join(output, name + '.png'), fullPage: name === '03-settings-mobile' });
  if (['01-settings-desktop','03-settings-mobile','06-inline-artwork','07-gutenberg-editor'].includes(name)) {
    const encoded=png.toString('base64');
    for(let i=0;i<encoded.length;i+=8000) console.log('SGSVG_SCREENSHOT '+name+' '+String(i/8000)+' '+encoded.slice(i,i+8000));
  }
}

async function run() {
  const browser = await chromium.launch({ headless: true });
  let observer, failed = true;
  try {
    const context = await browser.newContext({ viewport: { width: 1440, height: 960 }, permissions: ['clipboard-read', 'clipboard-write'] });
    const page = await context.newPage();
    observer = await observe(page, output, {
      'save-denied': { url: origin + '/wp-admin/admin-ajax.php', method: 'POST', status: 403, count: 1 },
      // The core HTML uploader returns a 500 wp_die response for a rejected file.
      'unsupported-upload': {url:origin+'/wp-admin/media-new.php',method:'POST',status:500,count:1}
    });
    await page.goto(origin + '/wp-login.php');
    await page.locator('#user_login').fill('ci-admin');
    await page.locator('#user_pass').fill('ci-only-local-password');
    await Promise.all([page.waitForURL('**/wp-admin/**'), page.locator('#wp-submit').click()]);
    const settingsUrl = origin + '/wp-admin/options-general.php?page=saniglyph-svg';
    await page.goto(settingsUrl);
    const wrap = page.locator('.sgsvg-wrap');
    await wrap.waitFor({ state: 'visible' });
    const optimization = page.locator('#sgsvg_enable_optimization');
    const editor = page.locator('#sgsvg_role_editor');
    const button = page.locator('#sgsvg-save');
    const notice = page.locator('#sgsvg-status');
    assert.equal(await optimization.isChecked(), false);
    assert.equal(await editor.isChecked(), true);
    assert.equal(await page.locator('#sgsvg_enable_inline_rendering').isChecked(), true);
    await screenshot(page, '01-settings-desktop');

    // Check real computed text contrast, not a mock style sheet.
    const contrast = await page.evaluate(() => {
      const rgb = value => value.match(/[\d.]+/g).slice(0,3).map(Number).map(c => { const v=c/255;return v<=.04045 ? v/12.92 : ((v+.055)/1.055)**2.4; });
      const lum = c => .2126*c[0]+.7152*c[1]+.0722*c[2];
      const bg = node => { while (node) { const v=getComputedStyle(node).backgroundColor; if(v !== 'rgba(0, 0, 0, 0)' && v !== 'transparent') return v; node=node.parentElement; } return 'rgb(255,255,255)'; };
      return ['.sgsvg-wrap h1','.sgsvg-intro','label[for="sgsvg_enable_optimization"]','.sgsvg-role-list label','#sgsvg-save'].map(sel => {
        const node=document.querySelector(sel), a=lum(rgb(getComputedStyle(node).color)), b=lum(rgb(bg(node)));
        return {selector:sel,ratio:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
      });
    });
    for (const sample of contrast) assert.ok(sample.ratio >= (sample.selector.endsWith(' h1') ? 3 : 4.5), JSON.stringify(sample));
    console.log('Computed contrast:',JSON.stringify(contrast));
    await optimization.focus();
    await page.keyboard.press('Tab');
    assert.ok(await page.locator('#sgsvg_enable_inline_rendering').evaluate(el => document.activeElement === el), 'Keyboard reaches inline rendering control');
    await optimization.check();
    await editor.uncheck();
    await button.click();
    await notice.getByText('Settings saved.', { exact: true }).waitFor();
    await page.reload();
    assert.equal(await optimization.isChecked(), true, 'Optimization persisted');
    assert.equal(await editor.isChecked(), false, 'Role persisted');
    await optimization.uncheck();
    await editor.check();
    await button.click();
    await notice.getByText('Settings saved.', { exact: true }).waitFor();

    await page.route('**/wp-admin/admin-ajax.php', async route => {
      if ((route.request().postData() || '').includes('sgsvg_save_settings')) {
        await route.fulfill({ status: 403, headers: { 'x-ci-expected-error': 'save-denied' }, contentType: 'application/json', body: JSON.stringify({success:false,data:{message:'Synthetic save failure'}}) });
      } else await route.continue();
    });
    await button.click();
    await notice.getByText('Synthetic save failure', { exact: true }).waitFor();
    await page.waitForTimeout(4800);
    assert.equal(await notice.isVisible(), true, 'Save error persists');
    assert.equal(await button.isEnabled(), true, 'Retry is available');
    await screenshot(page, '02-settings-error');
    await page.unroute('**/wp-admin/admin-ajax.php');
    await page.reload();
    await page.getByRole('button', { name: 'Copy shortcode' }).click();
    await notice.getByText('Shortcode copied.', { exact: true }).waitFor();
    assert.equal(await page.evaluate(() => navigator.clipboard.readText()), '[saniglyph_svg id="123"]');

    for (const [width,height] of [[1440,960],[1024,768],[768,1024],[390,844],[320,640]]) {
      await page.setViewportSize({width,height});
      await page.goto(settingsUrl);
      await checkViewport(page,'.sgsvg-wrap',output,'settings-'+width);
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload();
    const bounds = await wrap.boundingBox();
    assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= 391, 'Settings content fits mobile width');
    const overflow = await wrap.evaluate(el => el.scrollWidth - el.clientWidth);
    assert.ok(overflow <= 2, 'No horizontal overflow in plugin settings');
    await screenshot(page, '03-settings-mobile');
    await page.setViewportSize({ width: 1440, height: 960 });

    // Real browser upload through WordPress's signed form uploader.
    await page.goto(origin + '/wp-admin/media-new.php?browser-uploader=1');
    await page.locator('#async-upload').setInputFiles({
      name:'sgsvg-browser-art.svg', mimeType:'image/svg+xml',
      buffer:Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 32"><title>Browser artwork</title><rect width="64" height="32" fill="#1976d2"/></svg>')
    });
    await Promise.all([page.waitForURL('**/wp-admin/upload.php**'),page.locator('input[name="html-upload"]').click()]);
    await page.goto(origin + '/wp-admin/upload.php?mode=list');
    await page.getByText('sgsvg-browser-art', {exact:false}).first().waitFor();
    await screenshot(page, '04-media-library');
    await page.goto(origin + '/wp-admin/media-new.php?browser-uploader=1');
    await page.locator('#async-upload').setInputFiles({
      name:'sgsvg-unsupported-art.svg', mimeType:'image/svg+xml',
      buffer:Buffer.from('<svg xmlns="http://www.w3.org/2000/svg"><unsupported/></svg>')
    });
    observer.expectNextRequest('unsupported-upload', req=>req.isNavigationRequest() && req.method()==='POST' && req.url()===origin+'/wp-admin/media-new.php');
    await page.locator('input[name="html-upload"]').click();
    await page.getByText('SVG rejected.', {exact:false}).waitFor();
    await screenshot(page, '05-rejected-upload');

    await page.goto(fixture.permalink);
    const wrapper = page.locator('.wp-block-saniglyph-svg-inline-svg');
    const svg = wrapper.locator('svg[aria-labelledby="label"]');
    await svg.waitFor({state:'visible'});
    assert.equal(await svg.locator('linearGradient stop').count(), 2, 'Both gradient stops survived inline rendering');
    assert.equal(await svg.locator('rect').getAttribute('fill'), 'url(#gradient)');
    const rect = await svg.boundingBox();
    assert.ok(rect && Math.abs(rect.width-240)<=2 && rect.height>0,'Inline artwork uses configured width');
    const wrapperBounds=await wrapper.boundingBox();
    const titleBounds=await page.getByRole('heading',{name:'SaniGlyph artwork preview',exact:true}).boundingBox();
    assert.ok(wrapperBounds && titleBounds && Math.abs(wrapperBounds.x-titleBounds.x)<=2,'Block stays in the theme content column');
    await screenshot(page, '06-inline-artwork');
    for (const [width,height] of [[1024,768],[768,1024],[390,844],[320,640]]) {
      await page.setViewportSize({width,height});
      await page.goto(fixture.permalink);
      await svg.waitFor({state:'visible'});
      await checkViewport(page,'.wp-block-saniglyph-svg-inline-svg',output,'artwork-'+width);
    }
    await page.setViewportSize({width:1440,height:960});

    await page.goto(origin + '/wp-admin/post.php?post=' + fixture.post + '&action=edit');
    const welcome=page.getByRole('dialog').filter({hasText:'Welcome to the editor'});
    const deadline=Date.now()+30000;
    let preview;
    while(Date.now()<deadline){
      for(const frame of page.frames()){
        const image=frame.locator('.sgsvg-inline-svg-editor img');
        if(await image.count() && await image.isVisible()){preview=image;break;}
      }
      if(preview)break;
      await page.waitForTimeout(400);
    }
    assert.ok(preview,'Gutenberg block displays its SVG preview');
    if(await welcome.isVisible()) { await welcome.getByRole('button',{name:/close/i}).click(); await welcome.waitFor({state:'hidden'}); }
    await preview.evaluate(img => img.decode());
    assert.ok(await preview.evaluate(img => img.naturalWidth>0 && img.naturalHeight>0),'Preview image decoded');
    const previewBounds=await preview.boundingBox();
    assert.ok(previewBounds && Math.abs(previewBounds.width-240)<=2,'Editor preview matches configured width');
    await preview.click();
    const widthInput=page.getByRole('textbox',{name:'Width',exact:true});
    await widthInput.waitFor({state:'visible'});
    await widthInput.fill('180');
    await page.waitForFunction(() => {
      const iframe=document.querySelector('iframe[name="editor-canvas"]');
      const doc=iframe?.contentDocument || document;
      const img=doc.querySelector('.sgsvg-inline-svg-editor img');
      return img && Math.abs(img.getBoundingClientRect().width-180)<=2;
    });
    await widthInput.fill('240');
    await page.waitForFunction(() => {
      const iframe=document.querySelector('iframe[name="editor-canvas"]');
      const doc=iframe?.contentDocument || document;
      const img=doc.querySelector('.sgsvg-inline-svg-editor img');
      return img && Math.abs(img.getBoundingClientRect().width-240)<=2;
    });
    await screenshot(page, '07-gutenberg-editor');
    failed = false;
    console.log('PASS: native admin login, settings and role persistence, keyboard, contrast, error state, clipboard, mobile fit, browser upload/rejection, inline gradient, Gutenberg preview.');
  } finally { try { if(observer) await observer.finish(failed); } finally { await browser.close(); } }
}
run().catch(error => { console.error(error); process.exitCode=1; });
