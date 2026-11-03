/** Verify the builder's two independent deletion acknowledgements. */
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '../..');
const fixture = JSON.parse(fs.readFileSync(path.join(root, '.cache/action-fixtures.json')));
const checks = [];
const assert = (v, text) => { if (!v) throw new Error(text); checks.push(text); };
(async () => {
 const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME_EXECUTABLE });
 let failure;
 try {
  const context = await browser.newContext({ ignoreHTTPSErrors: true });
  await context.addCookies(fixture.cookies);
  const page = await context.newPage();
  await page.goto(`http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${fixture.forms[0]}`, { waitUntil: 'networkidle' });
  await page.waitForFunction(() => document.querySelector('[data-drag-prototype]')?.dataset.dragMounted === 'true');
  const initial = await page.locator('[data-drag-prototype]').evaluate(el => window.logicalFormsBuilderConfig[el.dataset.builderConfig]);
  const version = initial.form.version;
  await page.locator('[data-drag-key="1"]').hover();
  const denied = page.waitForEvent('dialog');
  await page.locator('[data-drag-key="1"] [data-drag-remove]').click();
  const dialog = await denied;
  assert(dialog.message().includes('Delete this field?') && !dialog.message().includes('confirmation'), 'Builder warns about data only before removing the field');
  await dialog.dismiss();
  await page.waitForFunction(() => document.querySelector('[data-drag-prototype]').dataset.builderBusy === 'false');
  const nonce = initial.nonce;
  const record = async () => page.evaluate(async ({ id, nonce }) => (await fetch(`/wp-json/logical-forms/v1/forms/${id}`, { headers: { 'X-WP-Nonce': nonce } })).json(), { id: fixture.forms[0], nonce });
  const unchanged = await record();
  assert(unchanged.version === version && unchanged.definition.fields[1] && unchanged.definition.actions.items[1].settings.message.includes('{field:1}'), 'Canceling the reset preserves saved fields, message and held version');
  const prompts = [];
  page.on('dialog', async prompt => { prompts.push(prompt.message()); await prompt.accept(); });
  await page.locator('[data-drag-key="1"] [data-drag-remove]').click();
  await page.waitForFunction(() => document.querySelector('[data-drag-prototype]').dataset.builderBusy === 'false');
  assert(prompts.length === 1 && prompts[0].includes('Delete this field?'), 'One data warning occurs before draft removal');
  const response = page.waitForResponse(r => r.request().method() === 'PUT' && r.url().includes('/logical-forms/v1/forms/') && r.ok());
  await page.locator('[data-builder-save]').click();
  const saved = await (await response).json();
  await page.waitForFunction(() => document.querySelector('[data-builder-save]').disabled);
  assert(prompts.length === 1 && prompts[0].includes('Delete this field?'), 'Save repeats no warning after explicit data approval');
  assert(!saved.definition.fields[1] && saved.definition.actions.items[1].settings.message === unchanged.definition.actions.items[1].settings.message, 'Successful guarded save removes the field while preserving the confirmation');
  assert(saved.version === version + 1, 'The acknowledged operation commits as one form version change');
 } catch (error) { failure = error; }
 finally { fs.writeFileSync(path.join(root, 'artifacts/actions/cleanup-browser.json'), JSON.stringify({ passed: checks.length, checks, failure: failure?.message || null }, null, 2)); await browser.close(); }
 if (failure) throw failure;
 console.log(JSON.stringify({ passed: checks.length }));
})().catch(error => { console.error(error.message); process.exitCode = 1; });
