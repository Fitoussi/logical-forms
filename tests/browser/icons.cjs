/** Shared icons in the real builder and an isolated library gallery. */
const fs = require('node:fs'), path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '../..');
const fixture = JSON.parse(fs.readFileSync(path.join(root, '.cache/choices/fixtures.json')));
const out = path.join(root, 'artifacts/icons');
fs.mkdirSync(out, { recursive: true });
const checks = [], errors = [];
const assert = (value, label) => { if (!value) throw new Error(label); checks.push(label); console.log('PASS ' + label); };
(async () => {
 const browser = await chromium.launch({ headless: true, executablePath: process.env.CHROME_EXECUTABLE });
 try {
  const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width: 1440, height: 1000 } });
  await context.addCookies(fixture.cookies);
  const page = await context.newPage();
  page.on('pageerror', error => { if (!error.message.includes('ViewTransition')) errors.push(error.message); });
  page.on('response', response => { if (response.url().includes('/build/icons/') && response.status() !== 200) errors.push(response.url()); });
  await page.goto('http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.form_id, { waitUntil: 'networkidle' });
  await page.screenshot({ path: path.join(out, 'loading.png') });
  fs.writeFileSync(path.join(out, 'loading.html'), await page.content());
  await page.waitForFunction(() => document.querySelector('[data-form-builder]')?.logicalFormsBuilder);
  assert(await page.locator('#logical-forms-icons-css').count() === 1, 'Builder loads one shared stylesheet');
  assert(await page.locator('[data-drag-type=email] .logical-forms-icon-mail').count() === 1, 'Palette uses declared mail class');
  assert(await page.locator('[data-drag-type=select] .logical-forms-icon-select').count() === 1, 'Dropdown retains its artwork');
  assert(await page.locator('[data-drag-duplicate] .logical-forms-icon-duplicate').count() > 0, 'Dynamic duplicate buttons use shared classes');
  assert(await page.locator('[data-drag-remove] .logical-forms-icon-trash').count() > 0, 'Dynamic delete buttons use shared classes');
  const actionSize = await page.locator('[data-drag-remove] .logical-forms-icon').first().evaluate(el => el.getBoundingClientRect().width);
  assert(actionSize === 16, 'Dynamic action icons retain 16px sizing');
  assert(await page.locator('.logical-forms-builder-actions .logical-forms-icon-preview').count() > 0, 'Preview uses shared artwork');
  const names = [...fs.readFileSync(path.join(root, 'assets/icons.svg'), 'utf8').matchAll(/<symbol id="([^"]+)"/g)].map(match => match[1]);
  await page.evaluate(names => {
   const gallery = document.createElement('section'); gallery.id = 'icon-qa';
   gallery.style.cssText = 'position:fixed;inset:100px 20px 20px;background:white;z-index:999999;padding:25px;display:flex;flex-wrap:wrap;align-content:start;gap:15px';
   for (const name of names) {
    const item = document.createElement('div'); item.style.cssText = 'width:95px;text-align:center;color:#c94827';
    const icon = document.createElement('span'); icon.className = 'logical-forms-icon logical-forms-icon-' + name;
    icon.style.cssText = 'width:24px;height:24px'; icon.setAttribute('aria-hidden', 'true');
    item.append(icon, document.createElement('br'), name); gallery.append(item);
   }
   const custom = document.createElement('span'); custom.className = 'logical-forms-icon custom-qa';
   const dash = document.createElement('span'); dash.className = 'logical-forms-icon dashicons dashicons-email';
   gallery.append(custom, dash);
   const style = document.createElement('style'); style.textContent = '.custom-qa::before{content:"X";color:blue}';
   document.head.append(style); document.body.append(gallery);
  }, names);
  await page.waitForTimeout(500);
  for (const name of names) {
   const result = await page.locator('#icon-qa .logical-forms-icon-' + name).evaluate(el => {
    const css = getComputedStyle(el, '::before');
    return css.maskImage.includes('data:image/svg+xml') && css.backgroundColor === 'rgb(201, 72, 39)' && css.width === '24px' && css.content === '""';
   });
   assert(result, name + ' uses a colored SVG mask at requested size');
  }
  assert(await page.locator('.custom-qa').evaluate(el => getComputedStyle(el, '::before').content === '"X"' && getComputedStyle(el, '::before').maskImage === 'none'), 'Custom classes retain their own artwork');
  assert(await page.locator('#icon-qa .dashicons').evaluate(el => getComputedStyle(el, '::before').fontFamily.includes('dashicons') && getComputedStyle(el, '::before').maskImage === 'none'), 'Dashicons artwork is not masked');
  assert(await page.locator('#icon-qa [aria-hidden=true]').count() === names.length, 'Library markup remains decorative');
  await page.screenshot({ path: path.join(out, 'gallery.png') });
  await page.locator('#icon-qa').evaluate(el => el.remove());
  await page.screenshot({ path: path.join(out, 'builder.png') });
  assert(errors.length === 0, 'No browser errors or missing icon assets');
  fs.writeFileSync(path.join(out, 'browser.json'), JSON.stringify({ checks, errors }, null, 2));
 } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
