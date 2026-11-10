/** Read-only structured entry detail and saved Preview acceptance. */
const fs=require('node:fs'),path=require('node:path');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright');
const root=path.resolve(__dirname,'../..'),out=path.join(root,'artifacts/name-field');
const fixture=JSON.parse(fs.readFileSync(path.join(root,'.cache/choices/fixtures.json')));
const checks=[],assert=(value,label)=>{if(!value)throw Error(label);checks.push(label);console.log('PASS '+label);};
(async()=>{
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_EXECUTABLE});let failure;
 try{
  const context=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:1440,height:1000}});await context.addCookies(fixture.cookies);
  const page=await context.newPage();
  await page.goto(`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-entries&form_id=${fixture.form_id}`,{waitUntil:'networkidle'});
  const link=page.locator('a[href*="entry_id="]').first();
  assert(await link.count()===1,'The Name fixture has a native entry list link');
  await link.click();await page.waitForLoadState('networkidle');
  const parts=page.locator('.logical-forms-entry-input-values');
  assert((await parts.textContent()).includes('Given name: Ada')&&(await parts.textContent()).includes('Last name: Lovelace'),'Entry detail displays current input labels with saved parts');
  assert(await page.locator('.logical-forms-entry-values input:not([type=checkbox]),.logical-forms-entry-values textarea').count()===0,'Structured entry detail remains read-only');
  await page.screenshot({path:path.join(out,'entry-detail.png'),fullPage:true});
  await page.goto(`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${fixture.form_id}`,{waitUntil:'networkidle'});
  const href=await page.getByRole('link',{name:'Preview saved form',exact:true}).getAttribute('href');
  await page.goto(href,{waitUntil:'networkidle'});
  assert(await page.locator(`.logical-forms-field-name input`).count()===3&&await page.locator('form.logical-forms').count()===0,'Protected saved Preview renders Name without submission controls');
  await page.screenshot({path:path.join(out,'preview.png'),fullPage:true});
  await context.close();
 }catch(error){failure=error;console.error(error.stack)}finally{
  fs.writeFileSync(path.join(out,'display-browser.json'),JSON.stringify({passed:checks.length,checks,failure:failure?.message||null},null,2));await browser.close();
 }
 if(failure)process.exitCode=1;
})();
