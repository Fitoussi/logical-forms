/** Removal warnings precede draft mutation; saved data changes only on Save. */
const fs = require('node:fs'), path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '../..');
const fixture = JSON.parse(fs.readFileSync(path.join(root, '.cache/deletion-fixtures.json')));
const checks = [], errors = [], prompts = [], requests = [];
const assert = (value, label) => { if (!value) throw new Error(label); checks.push(label); };
const snapshot = () => JSON.parse(execFileSync('bash', ['tools/wp-local', '--skip-plugins', '--skip-themes', '--user=1', 'eval', 'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; putenv("LFORMS_ACTION_QA_SCOPE=field-deletion"); putenv("LFORMS_ACTION_QA_MODE=snapshot"); require WP_PLUGIN_DIR . "/logical-forms/tests/integration/action-fixtures.php";'], { cwd: root, encoding: 'utf8' }));
(async () => {
 const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME_EXECUTABLE });
 let failure;
 try {
  const context = await browser.newContext({ viewport: { width: 1450, height: 1050 }, ignoreHTTPSErrors: true });
  await context.addCookies(fixture.cookies);
  await context.addInitScript(() => {
   window.removalWarnings = [];
   const nativeConfirm = window.confirm;
   window.confirm = message => {
    const builder = document.querySelector('[data-drag-prototype]')?.logicalFormsBuilder;
    window.removalWarnings.push({ message, fields: Object.keys(builder?.getForm().definition.fields || {}) });
    return nativeConfirm.call(window, message);
   };
  });
  const page = await context.newPage(); let decisions = [];
  page.on('pageerror', e => { if (!e.message.includes('ViewTransition')) errors.push(e.message); });
  page.on('request', r => { if (r.url().includes('/logical-forms/v1/forms/')) requests.push({ method: r.method(), url: r.url(), body: r.postDataJSON() }); });
  page.on('dialog', async dialog => {
   prompts.push(dialog.message()); const value = decisions.shift();
   if (value === undefined) errors.push('Unexpected dialog: ' + dialog.message());
   if (value) await dialog.accept(); else await dialog.dismiss();
  });
  await page.goto(`http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${fixture.forms[0]}`, { waitUntil: 'networkidle' });
  await page.waitForFunction(() => document.querySelector('[data-drag-prototype]')?.dataset.dragMounted === 'true');
  const config = await page.locator('[data-drag-prototype]').evaluate(el => window.logicalFormsBuilderConfig[el.dataset.builderConfig]);
  const call = (method, ...args) => page.evaluate(async ({ method, args }) => document.querySelector('[data-drag-prototype]').logicalFormsBuilder[method](...args), { method, args });
  const idle = async () => { await call('whenIdle'); await page.waitForFunction(() => document.querySelector('[data-drag-prototype]').dataset.builderBusy === 'false'); };
  const current = () => call('getForm');
  const saved = () => page.evaluate(async config => (await fetch(config.endpoint, { headers: { 'X-WP-Nonce': config.nonce } })).json(), config);
  const remove = async (id, responses) => { decisions = [...responses]; await page.locator(`[data-drag-key="${id}"]`).hover(); await page.locator(`[data-drag-key="${id}"] [data-drag-remove]`).click(); await idle(); assert(decisions.length === 0, 'Delete consumed only its expected warning decisions'); };
  const save = async () => { await page.locator('[data-builder-save]').click(); await idle(); };
  await call('updateField', 2, { label: 'My unsaved email label' }); await idle();
  const original = await saved(), entriesBefore = snapshot();
  await remove(1, [false]);
  assert(prompts.at(-1)==='Delete this field? Its saved entry data will be permanently deleted when you save the form.', 'Only the data-loss warning appears on Delete');
  assert((await current()).definition.fields[1] && (await current()).definition.fields[2].settings.label === 'My unsaved email label', 'Cancel retains the field and unrelated existing draft edits');
  assert((await saved()).version === original.version && JSON.stringify(snapshot()) === JSON.stringify(entriesBefore), 'Cancel performs no form or entry writes');
  await remove(1, [false]);
  assert(!prompts.at(-1).includes('#') && !prompts.at(-1).includes('Affected entries'), 'Delete contains no field list, numeric ID or entry count');
  assert(Boolean((await current()).definition.fields[1]), 'Declining data cleanup still keeps the field');
  await remove(1, [true]);
  assert(!(await current()).definition.fields[1], 'The field leaves the draft only after its warning is accepted');
  assert((await page.evaluate(() => window.removalWarnings)).every(warning => warning.fields.includes('1')), 'Every native dialog runs while the requested field is still present');
  assert((await saved()).version === original.version && JSON.stringify(snapshot()) === JSON.stringify(entriesBefore), 'Approved draft removal still writes no stored field or value data');
  await call('updateField', 2, { label: 'Later email edit' }); await idle();
  const beforeSavePrompts = prompts.length;
  await save();
  assert(prompts.length === beforeSavePrompts, 'Saving later changes does not repeat already accepted deletion warnings');
  const committed = await saved();
  assert(committed.version === original.version + 1 && committed.definition.fields[2].settings.label === 'Later email edit', 'One save commits field removal and later independent edits together');
  assert(snapshot().every(entry => !Object.hasOwn(JSON.parse(entry.field_values), '1') && JSON.parse(entry.field_values)['2'] === 'qa@example.test'), 'Stored value cleanup happens on Save and retains the other values');
  assert(requests.filter(r => r.method === 'PUT').length === 1 && requests.find(r => r.method === 'PUT').body.confirm_delete_fields[0] === 1, 'The first save carries the earlier explicit field acknowledgement');
  assert(JSON.stringify(committed.definition.actions) === JSON.stringify(original.definition.actions), 'The same guarded save preserves every confirmation setting');
  // Undo the later edit, then the deletion: restored fields clear their approvals.
  await page.locator('[data-drag-undo]').click(); await idle();
  await page.locator('[data-drag-undo]').click(); await idle();
  assert(Boolean((await current()).definition.fields[1]), 'Undo restores the removed draft field without discarding earlier unrelated edits');
  await save();
  const emptyPrompts = prompts.length; await remove(1, [true]);
  assert(prompts.length === emptyPrompts+1, 'An empty saved field uses the same simple warning');
  const added = await call('addField', 'text'); await idle();
  const preflightCount = requests.filter(r => r.url.endsWith('/deletion-impact')).length;
  decisions=[true];
  const removedNew = await call('removeField', added); await idle();
  assert(removedNew && requests.filter(r => r.url.endsWith('/deletion-impact')).length === preflightCount, 'Removing an unsaved new field uses the same warning without an impact request');
  decisions = [false]; await page.locator('[data-drag-clear]').click(); await idle();
  assert(Boolean((await current()).definition.fields[2]), 'Canceling Clear keeps fields in the draft');
  decisions = [true]; await page.locator('[data-drag-clear]').click(); await idle();
  assert(Object.keys((await current()).definition.fields).length === 0, 'Clear warns before applying the empty draft');
  await page.locator('[data-drag-undo]').click(); await idle();
  assert(Boolean((await current()).definition.fields[2]), 'Undo after Clear restores the fields');
  const prior = prompts.length; decisions = [false];
  const canceledApi = await call('removeField', 2); await idle();
  assert(canceledApi === false && prompts.length === prior + 1 && (await current()).definition.fields[2], 'Facade removal is awaitable and restored fields need a new approval');
  await page.evaluate(()=>{window.vetoRemoval=document.querySelector('[data-drag-prototype]').logicalFormsBuilder.on('field.before_remove',()=>false);});
  decisions=[true];const vetoed=await call('removeField',2);await idle();
  assert(!vetoed&&(await current()).definition.fields[2],'A before-remove hook can veto an approved local deletion');
  await page.evaluate(()=>window.vetoRemoval());
  // A second editor changes the version; a stale Save retains the server field.
  const staleResult = await page.evaluate(async config => {
   const form = await (await fetch(config.endpoint, { headers: { 'X-WP-Nonce': config.nonce } })).json();
   return (await fetch(config.endpoint, { method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce }, body: JSON.stringify({ version: form.version, title: 'Deletion QA changed elsewhere' }) })).status;
  }, config);
  assert(staleResult === 200, 'Separate guarded editor change creates a real version conflict');
  const stalePromptCount = prompts.length;decisions=[true];
  await call('removeField',2);await idle();await save();
  assert(prompts.length===stalePromptCount+1&&await page.locator('[data-builder-notice]').isVisible()&&(await saved()).definition.fields[2],'A stale Save preserves server fields without repeating the local deletion warning');
  assert(errors.length === 0, 'No unexpected dialogs or page JavaScript errors occurred');
 } catch (error) { failure = error; }
 finally { fs.writeFileSync(path.join(root, 'artifacts/field-deletion/browser.json'), JSON.stringify({ passed: checks.length, checks, errors, failure: failure?.message || null }, null, 2)); await browser.close(); }
 if (failure) throw failure;
 console.log(JSON.stringify({ passed: checks.length }));
})().catch(error => { console.error(error.stack); process.exitCode = 1; });
