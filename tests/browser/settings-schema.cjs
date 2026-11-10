/** Real builder and action setting declarations, safe attributes and editors. */
const fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'artifacts/settings-schema');
const fixture=JSON.parse(fs.readFileSync(path.join(root,'.cache/choices/fixtures.json'))),checks=[],errors=[];
const assert=(ok,label)=>{if(!ok)throw Error(label);checks.push(label);console.log('PASS '+label)};
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_EXECUTABLE});let page,failure;
 try{
  const context=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:1100}});await context.addCookies(fixture.cookies);
  page=await context.newPage();page.setDefaultTimeout(15000);page.on('dialog',dialog=>dialog.accept());page.on('pageerror',e=>{if(!e.message.includes('ViewTransition'))errors.push(e.message)});
  const base='http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id='+fixture.form_id;
  await page.goto(base,{waitUntil:'networkidle'});await page.waitForFunction(()=>document.querySelector('[data-form-builder]')?.logicalFormsBuilder);
  const select=()=>page.locator('[data-form-builder]').evaluate((el,id)=>el.logicalFormsBuilder.selectField(id),fixture.schema_field_id);await select();
  const label=page.locator('[data-builder-options-panel] [data-setting-key=label]');
  assert(await label.getAttribute('placeholder')==='QA label placeholder'&&await label.getAttribute('maxlength')==='80'&&await label.evaluate(el=>el.classList.contains('qa-setting-label')),'Field setting attributes reach the real native builder widget');
  assert(await label.getAttribute('data-schema-qa')==='field "quoted"'&&await label.getAttribute('aria-description')==='QA description','Custom data and ARIA values survive escaped attribute transport');
  assert((await label.getAttribute('name')).includes('settings[')&&await label.getAttribute('id')!=='forged-id'&&!await label.getAttribute('onclick')&&!await label.getAttribute('style'),'Identity, event and inline-style overrides do not reach the setting widget');
  assert(await page.getByText('Setting explanation <literal>',{exact:true}).isVisible(),'Setting descriptions render as readable escaped text');
  const choices=page.locator('[data-choices-editor]');assert(await choices.evaluate(el=>el.classList.contains('qa-choices-mount'))&&await choices.getAttribute('data-schema-choices')==='mount'&&await choices.getAttribute('data-choice-field')===String(fixture.schema_field_id),'Compound choices editor receives mount attributes while retaining its field binding');
  assert(await choices.locator('[data-choice-default]').evaluateAll(nodes=>nodes.length===3&&nodes.every(n=>n.type==='radio'&&n.title==='QA default'&&n.dataset.schemaDefault==='selector'&&n.name.startsWith('lforms-choice-default-'))),'Virtual defaults attributes reach their real selectors without changing type or name');
  const savedLabel='Schema browser saved '+Date.now();await label.fill(savedLabel);await choices.locator('[data-choice-default]').nth(1).check();
  const saved=page.waitForResponse(r=>r.request().method()==='PUT'&&r.url().includes('/logical-forms/v1/forms/'));await page.locator('[data-builder-save]').click();assert((await saved).status()===200,'Renamed metadata and attributes preserve builder settings Save');
  await page.reload({waitUntil:'networkidle'});await select();assert(await label.inputValue()===savedLabel&&await choices.locator('[data-choice-default]').nth(1).isChecked(),'Settings values and defaults survive reload under the new declaration names');
  await page.goto(base+'&view=settings&section=confirmations',{waitUntil:'networkidle'});
  const editorId='logical-forms-confirmation-message';await page.waitForFunction(id=>window.tinymce?.get(id)?.initialized,editorId);
  const editor=page.locator('#'+editorId),url=page.locator('[name="settings[url]"]');
  assert(await url.getAttribute('placeholder')==='QA action placeholder'&&await url.getAttribute('data-schema-qa')==='confirmation'&&await url.getAttribute('id')==='logical-forms-confirmation-url','Confirmation setting attributes flow through the shared action registry');
  assert(await page.locator('#'+editorId+'-description').textContent()==='Editor explanation <literal>'&&await editor.getAttribute('aria-describedby')===editorId+'-description','Visual/Code editor has an escaped declaration description and native association');
  assert(await editor.getAttribute('rows')==='7'&&await editor.getAttribute('data-schema-editor')==='confirmation'&&await editor.evaluate(el=>el.classList.contains('wp-editor-area')&&el.classList.contains('qa-action-editor')),'Editor attributes preserve the native WordPress class and apply rows/custom metadata');
  assert(await editor.getAttribute('name')==='settings[message]'&&await editor.getAttribute('id')===editorId&&!(await editor.getAttribute('style')||'').includes('display:none'),'Editor identity and generated editor presentation remain owned by WordPress');
  await page.locator('#'+editorId+'-html').click();await editor.fill('<p>Schema confirmation Ω</p>');
  await page.getByRole('button',{name:'Save changes',exact:true}).click();await page.waitForLoadState('networkidle');
  assert((await page.locator('#'+editorId).inputValue()).includes('Schema confirmation Ω')&&await page.locator('[data-general-save-state]').textContent()==='All changes saved','Code editor saves message content through the unchanged versioned Actions API');
  await page.goto(base+'&view=settings&section=notifications&notification=2',{waitUntil:'networkidle'});await page.waitForFunction(()=>window.tinymce?.get('logical-forms-notification-message')?.initialized);
  const subject=page.locator('[name="settings[subject]"]');assert(await subject.getAttribute('data-schema-qa')==='email'&&await subject.getAttribute('placeholder')==='QA action placeholder','Existing Notifications editor now consumes the filtered shared declarations');
  assert(await page.locator('#logical-forms-notification-message').getAttribute('data-schema-editor')==='email'&&await page.getByText('Action explanation <literal>',{exact:true}).isVisible(),'Notification text and editor settings both receive descriptions and attributes');
  assert(!await page.locator('[name=enabled]').isChecked(),'Test notification remains disabled; no real mail is enabled');
  await subject.fill('Schema notification subject');await page.getByRole('button',{name:'Save changes',exact:true}).click();await page.waitForLoadState('networkidle');assert(await page.locator('[name="settings[subject]"]').inputValue()==='Schema notification subject','Notification values save normally with attribute metadata');
  await page.goto(base+'&view=settings&section=notifications&notification=new',{waitUntil:'networkidle'});assert(await page.locator('[name="settings[subject]"]').getAttribute('data-schema-qa')==='email','Unsaved Add notification editor uses the same composed provider catalog');
  await page.goto(fixture.public_url,{waitUntil:'networkidle'});const form=page.locator('form.logical-forms').first();
  assert(await form.locator('.logical-forms-fields > .logical-forms-field > .logical-forms-control').count()===9&&await form.locator('.logical-forms-control .logical-forms-control').count()===0,'All providers share exactly one frontend control container');
  assert(await form.locator(`.logical-forms-field[data-field-id="${fixture.schema_field_id}"] > .logical-forms-field-description`).textContent()==='Saved visitor help','Declaration description rename preserves the actual saved visitor help');
  assert(await form.locator(`.logical-forms-field[data-field-id="${fixture.schema_field_id}"] > .logical-forms-control > input`).getAttribute('data-schema-qa')===null,'Admin setting attributes do not leak onto visitor inputs');
  await page.screenshot({path:path.join(out,'frontend-controls.png'),fullPage:true});assert(errors.length===0,'No JavaScript errors in builder, actions or enhanced visitor controls');
  await context.close();
 }catch(error){failure=error;console.error(error.stack);if(page&&!page.isClosed())await page.screenshot({path:path.join(out,'failure.png'),fullPage:true}).catch(()=>{});}
 finally{fs.writeFileSync(path.join(out,'browser.json'),JSON.stringify({passed:checks.length,checks,errors,failure:failure?.message||null},null,2));await browser.close();}
 if(failure)process.exitCode=1;
})();
