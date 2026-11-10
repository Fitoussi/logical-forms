/** Native General Settings honeypot edits and repeated-form submissions. */
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '../..');
const out = path.join(root, 'artifacts/rendering-cleanup');
const fixture = JSON.parse(fs.readFileSync(path.join(root, '.cache/choices/fixtures.json')));
const checks = [];
const assert = (valid, label) => {
 if (!valid) throw Error(label);
 checks.push(label);
 console.log('PASS ' + label);
};
(async () => {
 const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME_EXECUTABLE });
 let failure;
 try {
  const admin = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1440, height: 1100 } });
  await admin.addCookies(fixture.cookies);
  const page = await admin.newPage();
  await page.goto(`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${fixture.form_id}&view=settings`, { waitUntil: 'networkidle' });
  const checkbox = page.getByRole('checkbox', { name: 'Enable honeypot protection', exact: true });
  assert(await checkbox.isChecked(), 'General Settings shows the enabled native honeypot control');
  assert(await page.getByRole('heading', { name: 'Spam protection', exact: true }).count() === 1, 'Spam protection uses the existing settings section layout');
  await checkbox.uncheck();
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.getByRole('button', { name: 'Save changes', exact: true }).click()]);
  assert(!(await checkbox.isChecked()), 'Unchecked honeypot persists through the native settings form');
  await page.reload({ waitUntil: 'networkidle' });
  assert(!(await checkbox.isChecked()), 'Disabled state survives a fresh settings load');
  const visitor = await browser.newContext({ ignoreHTTPSErrors: true, javaScriptEnabled: false });
  const frontend = await visitor.newPage();
  await frontend.goto(fixture.public_url, { waitUntil: 'networkidle' });
  const forms = frontend.locator('form.logical-forms');
  assert(await forms.count() === 2 && await forms.locator('input[name="logical_forms[website]"]').count() === 0, 'Both repeated forms omit the disabled honeypot');
  await forms.nth(1).locator('select[name="logical_forms[fields][1]"]').selectOption('design');
  await forms.nth(1).locator('input[name="logical_forms[fields][3]"]').fill('Honeypot no-JS QA');
  await Promise.all([frontend.waitForNavigation({ waitUntil: 'networkidle' }), forms.nth(1).getByRole('button', { name: 'Submit', exact: true }).click()]);
  assert(await frontend.locator('.logical-forms-confirmation').count() > 0, 'The clicked repeated form submits natively with honeypot disabled');
  await checkbox.check();
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.getByRole('button', { name: 'Save changes', exact: true }).click()]);
  assert(await checkbox.isChecked(), 'Native settings save re-enables honeypot');
  await page.screenshot({ path: path.join(out, 'general-settings.png'), fullPage: true });
  await frontend.goto(fixture.public_url, { waitUntil: 'networkidle' });
  assert(await frontend.locator('form.logical-forms input[name="logical_forms[website]"]').count() === 2, 'Re-enabled honeypot returns to both public forms');
  const publicForm = frontend.locator('form.logical-forms').first();
  await publicForm.locator('select[name="logical_forms[fields][1]"]').selectOption('design');
  await publicForm.locator('input[name="logical_forms[fields][3]"]').fill('Enabled honeypot no-JS QA');
  await Promise.all([frontend.waitForNavigation({ waitUntil: 'networkidle' }), publicForm.getByRole('button', { name: 'Submit', exact: true }).click()]);
  assert(await frontend.locator('.logical-forms-confirmation').count() > 0, 'Enabled empty honeypot preserves native no-JavaScript submissions');
  assert(await page.locator('.logical-forms-general').count() === 1, 'Deferred admin registration retains the settings page');
  await visitor.close();
  await admin.close();
 } catch (error) {
  failure = error;
  console.error(error.stack);
 } finally {
  fs.writeFileSync(path.join(out, 'browser.json'), JSON.stringify({ passed: checks.length, checks, failure: failure?.message || null }, null, 2));
  await browser.close();
 }
 if (failure) process.exitCode = 1;
})();
