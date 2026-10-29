const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');

const root = path.resolve(__dirname, '../..');
const output = path.join(root, 'artifacts/settings-demo');
const base = 'http://gmwdev.local/wp-admin/admin.php';
const checks = [];
const errors = [];
const assert = (condition, label) => {
	if (!condition) throw new Error(label);
	checks.push(label);
};
const url = (page, tab, child) => {
	const result = new URL(base);
	result.searchParams.set('page', page === 'overview' ? 'logical-forms' : 'logical-forms-' + page);
	if (tab) result.searchParams.set('lforms_tab', tab);
	if (child) result.searchParams.set('lforms_subtab', child);
	return result.href;
};

(async () => {
	const browser = await chromium.launch({
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	});
	let failure = null;
	try {
		const context = await browser.newContext({ignoreHTTPSErrors:true, viewport:{width:1440,height:1100}});
		const session = JSON.parse(fs.readFileSync(path.join(root, '.cache/browser-session.json'), 'utf8'));
		await context.addCookies(session.cookies);
		const page = await context.newPage();
		const watch = target => target.on('pageerror', error => errors.push({message:error.message, stack:error.stack}));
		watch(page);
		const go = async destination => {
			const response = await page.goto(destination, {waitUntil:'networkidle'});
			await page.locator('[data-settings-owner="lforms-main"][data-settings-prefix]').waitFor();
			return response;
		};
		const save = async target => {
			await Promise.all([
				target.waitForNavigation({waitUntil:'networkidle'}),
				target.getByRole('button', {name:'Save demo values', exact:true}).click(),
			]);
		};
		const rootLocator = () => page.locator('[data-settings-owner="lforms-main"][data-settings-prefix]');
		const values = async target => Object.fromEntries(await target.locator('form[data-settings-form]').evaluate(form => Array.from(new FormData(form).entries())));

		await go(url('overview'));
		assert(await rootLocator().locator('form[data-settings-form]').count() === 0, 'Overview has no automatic save form');
		assert(await rootLocator().getByText('Oddly Logical', {exact:true}).count() === 1, 'Shared maker signature is rendered once');
		await go(url('settings'));
		await page.waitForFunction(() => document.querySelector('[data-settings-owner="lforms-main"][data-settings-prefix]').dataset.settingsMounted === 'true');
		assert(!(await page.locator('[data-settings-dirty]').isVisible()), 'Fresh form starts clean');
		const boxes = await page.locator('.lforms-settings-grid > .lforms-panel').evaluateAll(items => items.map(item => {const r=item.getBoundingClientRect();return {y:r.y,height:r.height};}));
		assert(boxes.length === 2 && boxes[0].y === boxes[1].y && boxes[0].height === boxes[1].height, 'Desktop panels stretch to equal height in one row');
		await page.getByLabel('Name', {exact:true}).fill('Review workspace Ω');
		await page.getByLabel('Contact email', {exact:true}).fill('review@example.test');
		await page.getByLabel('Website', {exact:true}).fill('https://example.test/demo');
		await page.getByLabel('Priority', {exact:true}).selectOption('priority');
		await page.getByLabel('Enable this example preference', {exact:true}).check();
		assert(await page.locator('[data-settings-dirty]').isVisible(), 'Editing shows the unsaved indicator');
		await save(page);
		assert(await page.locator('.lforms-notice--success').isVisible() && await page.getByLabel('Name',{exact:true}).inputValue() === 'Review workspace Ω', 'Saved text and Unicode return through a success redirect');
		await page.getByLabel('Enable this example preference', {exact:true}).uncheck();
		await save(page);
		assert(!(await page.getByLabel('Enable this example preference',{exact:true}).isChecked()), 'Unchecked checkbox fallback persists false');

		const second = await context.newPage();
		watch(second);
		await second.goto(url('settings'), {waitUntil:'networkidle'});
		const oldVersion = await second.locator('[name="lforms_main_version"]').inputValue();
		await page.getByLabel('Name',{exact:true}).fill('Review workspace updated');
		await save(page);
		await second.getByLabel('Name',{exact:true}).fill('Stale form must not overwrite');
		await save(second);
		assert((await second.locator('.lforms-notice--error').innerText()).includes('changed in another session'), 'Older open form is rejected');
		assert(await second.locator('[name="lforms_main_version"]').inputValue() === oldVersion, 'Conflict retains the originally submitted version');
		assert(await second.getByLabel('Name',{exact:true}).inputValue() === 'Stale form must not overwrite', 'Conflict redisplays submitted values');
		await second.close();
		await go(url('settings'));
		assert(await page.getByLabel('Name',{exact:true}).inputValue() === 'Review workspace updated', 'Conflict preserved the newer saved value');

		await page.getByLabel('Contact email',{exact:true}).fill('invalid-address');
		await page.locator('form[data-settings-form]').evaluate(form => { form.noValidate = true; });
		await save(page);
		assert(await page.getByLabel('Contact email',{exact:true}).inputValue() === 'invalid-address' && await page.locator('#lforms-main-contact_email-error').isVisible(), 'Server validation retains invalid input with associated field feedback');
		assert(await page.getByLabel('Contact email',{exact:true}).getAttribute('aria-invalid') === 'true', 'Validation exposes aria-invalid');
		await page.screenshot({path:path.join(output,'validation-desktop.png'),fullPage:true});
		await go(url('settings'));
		assert(await page.getByLabel('Contact email',{exact:true}).inputValue() === 'review@example.test', 'Failed validation preserved saved email');

		const good = await values(page);
		const badNonce = {...good, lforms_main_nonce:'invalid'};
		const badResponse = await context.request.post(page.url(), {form:badNonce});
		assert((await badResponse.text()).includes('settings session expired'), 'HTTP save rejects an invalid nonce');
		const malformed = {...good};
		delete malformed['settings[name]'];
		malformed['settings[name][forged]'] = 'bad';
		const malformedResponse = await context.request.post(page.url(), {form:malformed});
		const malformedHtml = await malformedResponse.text();
		assert(malformedHtml.includes('Please check the highlighted demo fields') && !malformedHtml.includes('Array to string conversion'), 'Malformed nested HTTP field receives safe validation feedback');
		const forbidden = await go(url('settings','unknown'));
		assert(forbidden.status() === 404 && await rootLocator().locator('form[data-settings-form]').count() === 0, 'Unknown tab returns 404 without a settings form');

		await go(url('settings','emails'));
		assert(await page.locator('.lforms-tabs--children a[aria-current="page"]').innerText() === 'Sender', 'Parent Emails tab selects Sender by default');
		assert(await rootLocator().locator('form').count() === 2 && await page.locator('form[data-settings-form] [name="lforms_demo_preview"]').count() === 0, 'Preview form is outside the automatic settings form');
		const senderName = await page.getByLabel('Sender name',{exact:true}).inputValue() === 'Review demo sender' ? 'Review demo sender updated' : 'Review demo sender';
		await page.getByLabel('Sender name',{exact:true}).fill(senderName);
		await page.getByLabel('Sender email',{exact:true}).fill('sender@example.test');
		assert(await page.getByRole('button',{name:'Run preview action'}).isDisabled(), 'Dirty sender values disable the separate preview action');
		await save(page);
		assert(!(await page.getByRole('button',{name:'Run preview action'}).isDisabled()), 'Saved sender enables its separate action');
		await Promise.all([
			page.waitForNavigation({waitUntil:'networkidle'}),
			page.getByRole('button',{name:'Run preview action'}).click(),
		]);
		assert((await page.locator('.lforms-notice').last().innerText()).includes('Preview action completed'), 'Separate preview command completes without saving the settings form');
		assert(await page.getByLabel('Sender name',{exact:true}).inputValue() === senderName, 'Independent preview preserves saved sender values');

		await go(url('settings','emails','notifications'));
		await page.getByLabel('Enable this demo notification value',{exact:true}).check();
		await page.getByLabel('Subject',{exact:true}).fill('Example review notification');
		await page.getByLabel('Message',{exact:true}).fill('Example review message.\nA second line.');
		await save(page);
		assert(await page.getByLabel('Message',{exact:true}).inputValue() === 'Example review message.\nA second line.', 'Textarea lines persist on the nested notification tab');

		await go(url('settings','controls'));
		await page.locator('.lforms-select').waitFor();
		assert(await page.getByLabel('Password display example',{exact:true}).inputValue() === '', 'Password example is blank before editing');
		assert(await page.getByLabel('Read-only example',{exact:true}).getAttribute('readonly') !== null && await page.getByLabel('Disabled example',{exact:true}).isDisabled(), 'Native readonly and disabled states are preserved');
		const search = page.locator('.lforms-select .ts-control input');
		// Establish selections through the UI so reruns can reuse saved demo values.
		const removals = page.locator('.lforms-select .ts-control button.remove');
		while (await removals.count()) await removals.first().click();
		for (const label of ['Design', 'Support']) {
			await search.fill(label);
			await page.locator('.lforms-select .ts-dropdown .option').getByText(label,{exact:true}).click();
		}
		await search.fill('Research');
		await page.locator('.lforms-select .ts-dropdown .option').getByText('Research',{exact:true}).click();
		assert(await page.locator('[name="settings[categories][]"]').evaluate(select => Array.from(select.selectedOptions).some(option => option.value === 'research')), 'Searchable select updates its native selected values');
		await page.getByRole('button',{name:'Remove Design',exact:true}).click();
		assert(!(await page.locator('[name="settings[categories][]"]').evaluate(select => Array.from(select.selectedOptions).some(option => option.value === 'design'))), 'Accessible remove button updates native multi-value state');
		await page.getByLabel('Example amount',{exact:true}).fill('12.25');
		await page.getByLabel('Example date',{exact:true}).fill('2026-11-01');
		await page.getByLabel('Notes',{exact:true}).fill('Saved notes.\nSecond line.');
		await page.getByLabel('Password display example',{exact:true}).fill('Never-store-this-test-value');
		await save(page);
		assert(await page.getByLabel('Example amount',{exact:true}).inputValue() === '12.25' && await page.getByLabel('Example date',{exact:true}).inputValue() === '2026-11-01', 'Number and date demo values persist');
		assert(await page.getByLabel('Password display example',{exact:true}).inputValue() === '' && !(await page.content()).includes('Never-store-this-test-value'), 'Password display value is not retained or echoed');
		assert(await page.locator('[name="settings[categories][]"]').evaluate(select => Array.from(select.selectedOptions).map(option=>option.value).sort().join(',')) === 'research,support', 'Native multiple selections persist through saving');
		await page.screenshot({path:path.join(output,'controls-desktop.png'),fullPage:true});

		await go(url('isolation'));
		await page.locator('.alpha-select').waitFor();
		await page.locator('.beta-select').waitFor();
		const alpha = page.locator('[data-settings-owner="alpha-demo"][data-settings-prefix]');
		const beta = page.locator('[data-settings-owner="beta-demo"][data-settings-prefix]');
		assert(await page.locator('[data-settings-prefix][data-settings-mounted="true"]').count() === 3, 'Three ownership roots initialize once without cross-binding');
		const ids = await rootLocator().locator('[id]').evaluateAll(elements => elements.map(element=>element.id));
		assert(new Set(ids).size === ids.length, 'Nested instances have unique IDs');
		await alpha.getByLabel('Example email',{exact:true}).fill('changed@example.test');
		assert(await alpha.locator('[data-settings-dirty]').isVisible() && !(await beta.locator('[data-settings-dirty]').isVisible()), 'Alpha dirty state leaves Beta clean');
		assert(await beta.getByLabel('Example email',{exact:true}).inputValue() === 'b@example.test', 'Alpha input does not change Beta');
		const betaBorder = await beta.getByLabel('Example email',{exact:true}).evaluate(input=>getComputedStyle(input).borderTopColor);
		await alpha.evaluate(element=>element.style.setProperty('--alpha-admin-input-border','#123456'));
		assert(await alpha.getByLabel('Example email',{exact:true}).evaluate(input=>getComputedStyle(input).borderTopColor) === 'rgb(18, 52, 86)' && await beta.getByLabel('Example email',{exact:true}).evaluate(input=>getComputedStyle(input).borderTopColor) === betaBorder, 'Theme variables and selectors stay inside the configured prefix');
		await alpha.getByRole('button',{name:'Reset this panel'}).click();
		await page.waitForTimeout(100);
		assert(!(await alpha.locator('[data-settings-dirty]').isVisible()) && !(await beta.locator('[data-settings-dirty]').isVisible()), 'Reset restores only the owned panel');
		await page.screenshot({path:path.join(output,'isolation-desktop.png'),fullPage:true});

		await go(url('settings'));
		await page.setViewportSize({width:390,height:844});
		const mobile = await page.locator('.lforms-settings-grid > .lforms-panel').evaluateAll(elements=>elements.map(element=>{const r=element.getBoundingClientRect();return {x:r.x,y:r.y,right:r.right};}));
		assert(mobile[1].y > mobile[0].y && Math.abs(mobile[0].x-mobile[1].x) < 1, 'Mobile panels stack in document order');
		assert(await rootLocator().evaluate(element=>element.scrollWidth <= element.clientWidth+1), 'Settings UI has no horizontal overflow at 390px');
		await page.screenshot({path:path.join(output,'general-mobile.png'),fullPage:true});

		const noJs = await browser.newContext({ignoreHTTPSErrors:true,javaScriptEnabled:false,viewport:{width:1280,height:1000}});
		await noJs.addCookies(session.cookies);
		const native = await noJs.newPage();
		await native.goto(url('settings','controls'), {waitUntil:'networkidle'});
		assert(await native.locator('.lforms-select').count() === 0 && await native.locator('[name="settings[categories][]"]').isVisible(), 'No-JavaScript view retains its native multiselect');
		await native.getByLabel('Notes',{exact:true}).fill('No JavaScript save.\nNative controls work.');
		await Promise.all([
			native.waitForNavigation({waitUntil:'networkidle'}),
			native.getByRole('button',{name:'Save demo values',exact:true}).click(),
		]);
		assert(await native.locator('.lforms-notice--success').isVisible() && await native.getByLabel('Notes',{exact:true}).inputValue() === 'No JavaScript save.\nNative controls work.', 'Native POST and saving work with JavaScript disabled');
		await noJs.close();

		const ownErrors = errors.filter(error=>error.stack?.includes('/logical-forms/build/js/settings.min.js'));
		assert(ownErrors.length === 0, 'No Settings module JavaScript errors across tested pages');
	} catch (error) {
		failure = error.message;
		process.exitCode = 1;
	} finally {
		fs.writeFileSync(path.join(output,'browser.json'),JSON.stringify({passed:checks.length,checks,failure,pageErrors:errors},null,2)+'\n');
		console.log(JSON.stringify({passed:checks.length,failure,pageErrors:errors.map(error=>error.message)},null,2));
		await browser.close();
	}
})();
