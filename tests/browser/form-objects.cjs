/** Predictable saved identities and actual native submission from repeated forms. */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '../..');
const fixture = JSON.parse(fs.readFileSync(path.join(root, '.cache/choices/fixtures.json')));
const out = path.join(root, 'artifacts/form-object');
const checks = [], assert = (valid, label) => { if (!valid) throw Error(label); checks.push(label); console.log('PASS ' + label); };
(async () => {
 const browser = await chromium.launch({headless:true, executablePath:process.env.CHROME_EXECUTABLE});
 let failure;
 try {
  const context = await browser.newContext({ignoreHTTPSErrors:true, javaScriptEnabled:false});
  const page = await context.newPage();
  await page.goto(fixture.public_url, {waitUntil:'networkidle'});
  const forms = page.locator('form.logical-forms');
  assert(await forms.count() === 3, 'Two copies of one saved form and a different form all render');
  assert(JSON.stringify(await forms.evaluateAll(nodes => nodes.map(n => n.id))) === JSON.stringify([fixture.form_id, fixture.form_id, fixture.second_form_id].map(id => 'logical-forms-form-' + id)), 'Root identities use saved form IDs, without counters or placement keys');
  assert(await forms.evaluateAll(nodes => nodes.every(n => [...n.querySelectorAll('label[for]')].every(label => [...n.querySelectorAll('[id]')].some(input => input.id === label.htmlFor)))), 'Every label has its predictable matching control inside its own form');
  assert(await forms.nth(0).locator('input[name="logical_forms[fields][3]"]').getAttribute('id') === `logical-forms-${fixture.form_id}-3`, 'Field identity is saved form ID plus field ID');
  assert(await forms.nth(2).locator('input[name="logical_forms[fields][3]"]').getAttribute('id') === `logical-forms-${fixture.second_form_id}-3`, 'Different forms with the same field IDs have distinct DOM identities');
  const attempts = await forms.locator('input[name="logical_forms[attempt]"]').evaluateAll(nodes => nodes.map(n => n.value));
  assert(attempts.length === 3 && new Set(attempts).size === 3, 'Initial embeds retain independent signed submission attempts');
  await forms.nth(0).locator('input[name="logical_forms[fields][3]"]').fill('Unsubmitted first copy');
  await forms.nth(1).locator('input[name="logical_forms[fields][3]"]').fill('Submitted repeated copy');
  await forms.nth(2).locator('input[name="logical_forms[fields][3]"]').fill('Unsubmitted different form');
  const request = page.waitForRequest(req => req.method() === 'POST');
  await Promise.all([page.waitForNavigation({waitUntil:'networkidle'}), forms.nth(1).locator('button[type="submit"]').click()]);
  const body = new URLSearchParams((await request).postData());
  assert(JSON.stringify(body.getAll('logical_forms[fields][3]')) === JSON.stringify(['Submitted repeated copy']), 'Native browser submits only the clicked repeated form controls');
  assert(body.get('logical_forms[form_id]') === String(fixture.form_id) && body.get('logical_forms[attempt]') === attempts[1], 'Submitted identity and signed attempt belong to the clicked copy');
  assert(await page.locator('.logical-forms-confirmation').count() === 2, 'Existing same-form feedback behavior is retained, with no isolation claim');
  const other = page.locator(`form[data-logical-form="${fixture.second_form_id}"]`);
  await other.locator('input[name="logical_forms[fields][3]"]').fill('Submitted different form');
  await Promise.all([page.waitForNavigation({waitUntil:'networkidle'}), other.locator('button[type="submit"]').click()]);
  assert(await page.locator('.logical-forms-confirmation').count() === 1, 'Different form submits independently through the native no-JavaScript flow');
  await page.goto(fixture.public_url, {waitUntil:'networkidle'});
  assert(await page.locator('form.logical-forms').count() === 3, 'A fresh page still renders every embed after submission');
  await context.close();
 } catch(error) { failure = error; console.error(error.stack); }
 finally { fs.writeFileSync(path.join(out,'browser.json'), JSON.stringify({passed:checks.length,checks,failure:failure?.message||null},null,2)); await browser.close(); }
 if (failure) process.exitCode = 1;
})();
