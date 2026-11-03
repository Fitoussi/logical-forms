/** Nested Name editing, stable expanded panels and immediate local previews. */
const fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'artifacts/name-field');
const fixture=JSON.parse(fs.readFileSync(path.join(root,'.cache/choices/fixtures.json')));
const checks=[],failures=[],requests=[],responses=[];
const assert=(value,label)=>{(value?checks:failures).push(label);console.log((value?'PASS ':'FAIL ')+label);};
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_EXECUTABLE});let failure;
 try{
  const context=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:1100}});await context.addCookies(fixture.cookies);
  const page=await context.newPage();
  page.on('request',request=>{if(request.url().includes('/logical-forms/v1/forms/')&&['POST','PUT'].includes(request.method()))requests.push({url:request.url(),method:request.method(),field:request.postDataJSON()?.field_id});});
  page.on('response',response=>{if(response.url().includes('/builder/render'))responses.push(response.status());});
  await page.goto(`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${fixture.form_id}`,{waitUntil:'networkidle'});
  await page.waitForFunction(()=>document.querySelector('[data-drag-prototype]')?.logicalFormsBuilder);
  const command=(name,...args)=>page.locator('[data-drag-prototype]').evaluate(async(el,{name,args})=>{const result=await el.logicalFormsBuilder[name](...args);await el.logicalFormsBuilder.whenIdle();return result;},{name,args});
  await command('selectField',fixture.name_id);
  const row=()=>page.locator('[data-name-input-row=first]');
  const previewInput=()=>page.locator(`[data-drag-key="${fixture.name_id}"] [data-name-input=first]`);
  const open=async()=>{if(!(await row().evaluate(el=>el.open)))await row().locator(':scope > summary').click();};
  await open();
  const version=(await command('getForm')).version;
  const required=()=>row().getByRole('checkbox',{name:'first Required',exact:true});
  await required().uncheck();
  await page.evaluate(()=>document.activeElement?.blur());
  await command('whenIdle');
  assert(await row().evaluate(el=>el.open),'Unchecking Required keeps the input settings expanded after focus leaves');
  assert(await row().getByRole('textbox',{name:'first Default value',exact:true}).isVisible(),'Default value remains visible without a second disclosure');
  assert(!(await previewInput().evaluate(el=>el.required)),'Unchecking Required updates the preview immediately');
  await open();await required().check();await page.evaluate(()=>document.activeElement?.blur());await command('whenIdle');
  assert(await row().evaluate(el=>el.open),'Checking Required also preserves the expanded input panel');
  await open();
  await row().getByRole('textbox',{name:'first Placeholder',exact:true}).fill(' Enter your name ');await command('whenIdle');
  const notice=page.locator('[data-builder-notice]');
  assert(await previewInput().getAttribute('placeholder')===' Enter your name '&&responses.length===0,'A placeholder updates locally while preserving the unsaved text');
  assert(await notice.isHidden(),'Editing a placeholder does not show the generic Name settings warning');
  const label=row().getByRole('textbox',{name:'first Label',exact:true});
  await label.fill('First name ');await command('whenIdle');
  assert(responses.length===0&&await notice.isHidden(),'Pausing after a trailing space does not send a preview request');
  await row().getByRole('textbox',{name:'first Default value',exact:true}).fill(' Ada ');
  await row().getByRole('textbox',{name:'first Description',exact:true}).fill(' Description\nwith a second line. ');await command('whenIdle');
  assert(await previewInput().inputValue()===' Ada '&&responses.length===0&&await notice.isHidden(),'Default and multiline Description update locally without a warning');
  await label.fill('');
  const nameBefore=requests.length;
  await label.pressSequentially('Given name',{delay:20});await page.waitForTimeout(400);await command('whenIdle');
  assert(requests.slice(nameBefore).filter(r=>r.url.includes('/builder/render')).length===0,'Name typing sends no REST preview requests even after a pause');
  await command('selectField',3);
  const placeholder=page.locator('[data-setting-key=placeholder]');await placeholder.fill('');
  const plainBefore=requests.length;
  await placeholder.pressSequentially('Ordinary text',{delay:20});await page.waitForTimeout(400);await command('whenIdle');
  assert(requests.slice(plainBefore).filter(r=>r.url.includes('/builder/render')).length===0,'Ordinary field typing also sends no REST preview requests');
  assert(requests.filter(r=>r.method==='PUT').length===0&&(await command('getForm')).version===version,'Editing and rendering previews do not save the form');
  await command('selectField',fixture.name_id);await open();
  await page.screenshot({path:path.join(out,'editor-settings.png'),fullPage:true});
  if(failures.length===0){
   const saved=page.waitForResponse(response=>response.request().method()==='PUT'&&response.url().includes('/logical-forms/v1/forms/'));
   await page.locator('[data-builder-save]').click();assert((await saved).status()===200,'Save persists the normalized Name settings');
   await page.reload({waitUntil:'networkidle'});await command('selectField',fixture.name_id);
   const first=(await command('getField',fixture.name_id)).settings.inputs.find(input=>input.key==='first');
   assert(first.placeholder==='Enter your name'&&first.default==='Ada'&&first.description==='Description\nwith a second line.','Reload shows canonical saved text, preserving description line breaks');
  }
  await context.close();
 }catch(error){failure=error;console.error(error.stack)}finally{
  fs.writeFileSync(path.join(out,process.env.LF_NAME_EDITOR_BEFORE?'editor-before.json':'editor-browser.json'),JSON.stringify({passed:checks.length,checks,failures,requests,responses,failure:failure?.message||null},null,2));await browser.close();
 }
 if(failure||failures.length)process.exitCode=1;
})();
