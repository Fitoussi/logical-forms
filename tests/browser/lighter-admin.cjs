/** Scoped management styling, native filters, responsive tables and unchanged editors. */
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '../..');
const fixture = JSON.parse(fs.readFileSync(path.join(root, '.cache/entries-admin-fixtures.json')));
const output = path.join(root, 'artifacts/lighter-admin');
const checks = [], errors = [];
const assert = (value, label) => { if (!value) throw new Error(label); checks.push(label); };
(async () => {
 const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME_EXECUTABLE });
 let failure;
 try {
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1440, height: 1000 } });
  await context.addCookies(fixture.cookies.administrator);
  const page = await context.newPage();
  page.on('pageerror', error => { if (!error.message.includes('ViewTransition')) errors.push(error.message); });
  const admin = 'http://gmwdev.local/wp-admin/admin.php';
  const forms = admin + '?page=logical-forms-forms&lf_search=Entries%20QA';
  const entries = admin + '?page=logical-forms-entries&form_id=' + fixture.forms[0] + '&context=form';
  const go = async url => {
   await page.goto(url, { waitUntil: 'networkidle' });
   const dismiss = page.getByText('Dismiss', { exact: true });
   if (await dismiss.count()) await dismiss.first().click().catch(() => {});
  };
  const style = (selector, property) => page.locator(selector).first().evaluate((node, property) => getComputedStyle(node)[property], property);
  const fits = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);
  await go(forms);
  assert(await page.locator('body').evaluate(node => node.classList.contains('logical-forms-management-screen')), 'Forms opts into the management palette');
  assert(await style('.logical-forms-app', 'backgroundColor') === 'rgb(247, 247, 244)', 'Forms uses the approved pale canvas');
  assert(await style('#wpcontent', 'backgroundColor') === 'rgb(247, 247, 244)', 'The surrounding WordPress content canvas matches');
  assert(await style('.logical-forms-header', 'backgroundColor') === 'rgb(255, 253, 250)', 'The warm product header is retained');
  assert(await style('.logical-forms-form-title', 'color') === 'rgb(48, 55, 61)', 'Routine form links use charcoal');
  assert(Number(await style('.logical-forms-form-title', 'fontWeight')) >= 600, 'Actual form-title weight is retained');
  assert(await style('.logical-forms-forms-views [aria-current]', 'color') !== await style('.logical-forms-form-title', 'color'), 'Selected navigation retains its accent');
  assert(await style('.logical-forms-forms-table td', 'backgroundColor') === 'rgb(255, 255, 255)', 'Table rows use white surfaces');
  assert(await style('.logical-forms-forms-table td', 'textAlign') === 'start' || await style('.logical-forms-forms-table td', 'textAlign') === 'left', 'Form labels remain aligned to their headings');
  assert(await style('.logical-forms-forms-table .column-id', 'textAlign') === 'right', 'Numeric IDs and counts are end aligned');
  await page.mouse.move(0, 0);
  assert(await style('.logical-forms-forms-table .row-actions', 'position') === 'relative', 'Desktop row actions are quiet at rest');
  await page.locator('.logical-forms-form-title').first().focus();
  assert(await style('.logical-forms-forms-table .row-actions', 'position') === 'static', 'Keyboard focus exposes row actions');
  assert(await style('.logical-forms-form-title', 'outlineStyle') !== 'none', 'Keyboard link focus remains visible');
  await page.mouse.move(0, 0);await page.locator('.logical-forms-forms-search input[type=search]').focus();
  await page.screenshot({ path: path.join(output, 'forms-desktop.png'), fullPage: true });
  await go(entries);
  assert(await page.locator('.logical-forms-entry-filter-more').getAttribute('open') === null, 'Secondary filters start collapsed when unused');
  await page.locator('.logical-forms-entry-filter-more > summary').click();
  assert(await page.locator('#entry-after').isVisible(), 'Native disclosure reveals date and page-size controls');
  await page.locator('#entry-after').fill('2020-01-01');
  await page.locator('#entry-before').fill('2020-01-01');
  await page.getByRole('button', { name: 'Apply filters', exact: true }).click();await page.waitForLoadState('networkidle');
  assert(await page.locator('.logical-forms-entry-filter-count').innerText() === '2' && await page.locator('#entry-after').inputValue() === '2020-01-01', 'Closed filters show an active count and retain native values');
  assert(await page.locator('tr[data-entry-id]').count() === 0, 'Date filtering still queries the protected API');
  await page.locator('.logical-forms-entry-filter-more > summary').click();
  await page.getByRole('link', { name: 'Reset', exact: true }).click();await page.waitForLoadState('networkidle');
  assert(new URL(page.url()).searchParams.get('context') === 'form', 'Reset retains form workspace context');
  assert(await style('.wp-list-table', 'borderTopWidth') === '1px', 'Native list table gets a restrained outer boundary');
  assert(await style('.row-title', 'color') === 'rgb(48, 55, 61)', 'Entry links use the same charcoal role');
  assert(await style('.logical-forms-form-header-tabs [aria-current]', 'color') !== await style('.row-title', 'color'), 'Shared Entries header keeps its active accent');
  assert(await page.locator('.logical-forms-entry-list-panel').evaluate(node => getComputedStyle(node).borderTopWidth === '0px'), 'The table has no surrounding extra card');
  assert(await page.locator('.tablenav.bottom select').isVisible(), 'Bottom bulk controls survive the table restyling');
  await page.screenshot({ path: path.join(output, 'entries-desktop.png'), fullPage: true });
  await page.locator('.row-title').first().click();await page.waitForLoadState('networkidle');
  const detail = page.url();
  assert(await style('.postbox', 'backgroundColor') === 'rgb(255, 255, 255)' && await style('.postbox', 'boxShadow') === 'none', 'Detail panels use white surfaces without shadows');
  assert(await page.locator('.logical-forms-entry-values input,.logical-forms-entry-values textarea').count() === 0, 'Entry values remain read-only');
  assert(await page.locator('.logical-forms-entry-information').isVisible() && await page.locator('[data-entry-command]').isVisible(), 'Information and guarded management remain present');
  await page.screenshot({ path: path.join(output, 'detail-desktop.png'), fullPage: true });
  for (const width of [1024, 768, 390, 320]) {
   await page.setViewportSize({ width, height: 950 });
   for (const [name, url] of [['forms', forms], ['entries', entries], ['detail', detail], ['global-entries', admin + '?page=logical-forms-entries']]) {
    await go(url);assert(await fits(), name + ' fits ' + width + 'px');
    if (width === 390) await page.screenshot({ path: path.join(output, name + '-mobile.png'), fullPage: true });
   }
  }
  await page.setViewportSize({ width: 1440, height: 1000 });
  for (const [name, url] of [['builder', admin + '?page=logical-forms-forms&form_id=' + fixture.forms[0]], ['settings', admin + '?page=logical-forms-forms&form_id=' + fixture.forms[0] + '&view=settings'], ['confirmations', admin + '?page=logical-forms-forms&form_id=' + fixture.forms[0] + '&view=confirmations']]) {
   await go(url);
   assert(!await page.locator('body').evaluate(node => node.classList.contains('logical-forms-management-screen')), name + ' does not opt into the palette');
   assert(await page.locator('link[href*="/forms.min.css"],link[href*="/entries.min.css"]').count() === 0, name + ' loads no management stylesheet');
  }
  const native = await browser.newContext({ ignoreHTTPSErrors: true, javaScriptEnabled: false, viewport: { width: 390, height: 950 } });
  await native.addCookies(fixture.cookies.administrator);const nojs = await native.newPage();await nojs.goto(entries, { waitUntil: 'networkidle' });
  await nojs.locator('.logical-forms-entry-filter-more > summary').click();await nojs.locator('#entry-size').fill('1');
  await nojs.getByRole('button', { name: 'Apply filters', exact: true }).click();await nojs.waitForLoadState('networkidle');
  assert(await nojs.locator('tr[data-entry-id]').count() === 1 && await nojs.locator('#entry-size').inputValue() === '1', 'No-JavaScript disclosure and page-size filtering work');
  await native.close();assert(errors.length === 0, 'No product JavaScript errors');
 } catch (error) { failure = error; }
 finally { fs.writeFileSync(path.join(output, 'browser.json'), JSON.stringify({ passed: checks.length, checks, errors, failure: failure?.message || null }, null, 2));await browser.close(); }
 if (failure) throw failure;console.log(JSON.stringify({ passed: checks.length }));
})().catch(error => { console.error(error.stack);process.exitCode = 1; });
