/** Test a custom settings control through the real builder and Email editor. */
const fs = require('node:fs'), path = require('node:path');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '../..'), out = path.join(root, 'artifacts/settings-extension');
const fixture = JSON.parse(fs.readFileSync(path.join(root, '.cache/choices/fixtures.json'))), checks = [], errors = [];
const assert = (ok, label) => { if (!ok) throw Error(label); checks.push(label); console.log('PASS ' + label); };
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.CHROME_EXECUTABLE});
 let page, failure;
 try {
  const context = await browser.newContext({ignoreHTTPSErrors:true, viewport:{width:1440,height:1000}});
  await context.addCookies(fixture.cookies);
  page = await context.newPage(); page.setDefaultTimeout(15000);
  page.on('pageerror', error => { if (!error.message.includes('ViewTransition')) errors.push(error.message); });
  const url = 'http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.form_id;
  const ready = async () => {
   await page.waitForFunction(() => document.querySelector('[data-drag-prototype]')?.logicalFormsBuilder && window.logicalFormsSettingControls);
   await page.locator('[data-drag-prototype]').evaluate((el, id) => el.logicalFormsBuilder.selectField(id), fixture.extension_field_id);
  };
  await page.goto(url, {waitUntil:'networkidle'}); await ready();
  const control = page.locator('[data-builder-options-panel] [data-setting-key=location]');
  assert(await control.getAttribute('data-qa-mounted') === 'true', 'Custom JS control mounts after server-rendered builder options are inserted');
  assert(await control.getAttribute('data-qa-provider') === 'qa extension', 'Renderer receives nested extension metadata');
  assert(JSON.parse(await control.inputValue()).country === 'US', 'Native structured settings project back into the custom editor');
  await control.fill('{"country":" us ","limit":6}');
  assert(await page.locator('[data-drag-prototype]').evaluate((el, id) => el.logicalFormsBuilder.getForm().definition.fields[id].settings.location.limit, String(fixture.extension_field_id)) === 6, 'Custom browser read adapter returns a native object to builder state');
  await page.locator('[data-builder-save]').click();
  await page.waitForFunction(() => document.querySelector('[data-builder-save]')?.disabled);
  await page.reload({waitUntil:'networkidle'}); await ready();
  assert(JSON.parse(await control.inputValue()).country === 'US' && JSON.parse(await control.inputValue()).limit === 6, 'REST builder saves and reloads provider-normalized custom settings');
  await control.fill('{"country":"US","limit":9}');
  await page.locator('[data-builder-save]').click();
  await page.getByText('Choose a limit from 1 to 8.', {exact:true}).first().waitFor();
  assert(JSON.parse(await control.inputValue()).limit === 9, 'Provider validation rejects invalid input while retaining the editable draft');
  page.once('dialog', dialog => dialog.accept());
  await page.reload({waitUntil:'networkidle'}); await ready();
  assert(JSON.parse(await control.inputValue()).limit === 6, 'Invalid REST save leaves the prior database value intact');
  await control.fill('{malformed');
  await page.locator('[data-builder-save]').click();
  await page.waitForTimeout(500);
  assert(errors.length === 0, 'A custom read-parser exception does not break the builder');
  page.once('dialog', dialog => dialog.accept());
  await page.goto(url + '&view=settings&section=notifications&notification=2', {waitUntil:'networkidle'});
  const subject = page.locator('[name="settings[subject]"]');
  assert(await subject.getAttribute('data-setting-control') === 'qa_settings' && await subject.getAttribute('data-qa-mounted') === 'true', 'Notifications uses the same registered PHP and browser control');
  assert(!await page.locator('[name=enabled]').isChecked(), 'Fixture notification remains disabled');
  await subject.fill('Custom adapter notification subject');
  await page.getByRole('button', {name:'Save changes',exact:true}).click(); await page.waitForLoadState('networkidle');
  assert(await page.locator('[name="settings[subject]"]').inputValue() === 'Custom adapter notification subject', 'Native action POST converts a custom control and saves through provider validation');
  await page.screenshot({path:path.join(out,'custom-action-control.png'),fullPage:true});
  await page.goto(url + '&view=settings&section=confirmations', {waitUntil:'networkidle'});
  await page.locator('[name="settings[mode]"]').selectOption('page');
  await page.locator('[name="settings[page_id]"]').selectOption(String(fixture.page_id));
  await page.locator('[name="settings[query_parameters]"]').fill('source=settings&entry={entry_id}');
  await page.getByRole('button', {name:'Save changes',exact:true}).click(); await page.waitForLoadState('networkidle');
  assert(await page.locator('[name="settings[page_id]"]').inputValue() === String(fixture.page_id), 'Page confirmation retains integer conversion through the shared HTTP adapter');
  assert(await page.locator('[name="settings[query_parameters]"]').inputValue() === 'source=settings&entry={entry_id}', 'Confirmation query parameters and merge tags survive native saves');
  await page.locator('[name="settings[mode]"]').selectOption('redirect');
  await page.locator('[name="settings[url]"]').fill('https://example.test/thank-you/');
  await page.getByRole('button', {name:'Save changes',exact:true}).click(); await page.waitForLoadState('networkidle');
  assert(await page.locator('[name="settings[url]"]').inputValue() === 'https://example.test/thank-you/', 'Redirect confirmation preserves provider URL validation and persistence');
  assert(errors.length === 0, 'Builder and action pages finish without JavaScript errors');
  await context.close();
 } catch (error) {
  failure = error; console.error(error.stack);
  if (page && !page.isClosed()) await page.screenshot({path:path.join(out,'failure.png'),fullPage:true}).catch(() => {});
 } finally {
  fs.writeFileSync(path.join(out,'browser.json'), JSON.stringify({passed:checks.length,checks,errors,failure:failure?.message || null},null,2));
  await browser.close();
 }
 if (failure) process.exitCode = 1;
})();
