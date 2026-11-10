/** Verify Consent's native/JS flows and PHP-rendered editor on disposable forms. */
const fs = require('node:fs');
const puppeteer = require('puppeteer-core');
const fixture = JSON.parse(fs.readFileSync('.cache/consent/browser.json'));
const checks = [];

/** Record an observable browser assertion. */
function check(valid, message) {
	if (!valid) throw new Error(message);
	checks.push(message);
}

(async () => {
	const browser = await puppeteer.launch({
		executablePath:
			'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: ['--ignore-certificate-errors'],
	});
	try {
		const forms = process.env.LF_CONSENT_EDITOR_ONLY ? {} : fixture.forms;
		for (const [mode, form] of Object.entries(forms)) {
			for (const js of [true, false]) {
				const page = await browser.newPage();
				const errors = [];
				page.on('pageerror', (error) => errors.push(error.message));
				await page.setJavaScriptEnabled(js);
				await page.setViewport({ width: 1150, height: 1000 });
				await page.goto(form.url, { waitUntil: 'networkidle0' });
				const prefix = mode + (js ? ' JS' : ' no-JS');
				const root = 'form.logical-forms';
				const main = root + ' input[name="logical_forms[fields][1]"]';
				const repeated =
					root + ' input[name="logical_forms[fields][3][1][4]"]';
				const next =
					root +
					' [data-logical-page]:not([hidden]) [data-page-next]:not([hidden])';
				const previous =
					root +
					' [data-logical-page]:not([hidden]) [data-page-previous]:not([hidden])';
				const note = root + ' input[name="logical_forms[fields][5]"]';
				check(
					await page.$eval(
						main,
						(x) =>
							!x.checked &&
							x.required &&
							!!x.getAttribute('aria-describedby')
					),
					prefix +
						': unchecked checkbox has required and description associations'
				);
				check(
					await page.$eval(
						'[data-field-id="1"] .logical-forms-consent-description',
						(x) =>
							!!x.querySelector('strong') &&
							getComputedStyle(x).borderTopWidth === '1px'
					),
					prefix +
						': formatted description has its own bordered block'
				);

				// Bypass only native browser validation in no-JS mode to exercise PHP.
				if (!js) {
					await page.$eval(root, (x) => (x.noValidate = true));
					await Promise.all([
						page.waitForNavigation({ waitUntil: 'networkidle0' }),
						page.click(next),
					]);
					check(
						!!(await page.$('.logical-forms-field-error')),
						prefix + ': PHP rejects missing Consent before Next'
					);
				} else {
					await page.click(next);
					check(
						await page.$eval(
							main,
							(x) => x.getClientRects().length > 0 && !x.checked
						),
						prefix + ': required Consent blocks navigation'
					);
				}
				await page.click(main);
				await page.click(repeated);

				/** Follow the existing transport and wait for the target page control. */
				async function turn(selector, target) {
					if (!js || mode === 'reload') {
						await Promise.all([
							page.waitForNavigation({
								waitUntil: 'networkidle0',
							}),
							page.click(selector),
						]);
					} else {
						await page.click(selector);
					}
					await page.waitForFunction(
						(selector) =>
							!!document.querySelector(selector)?.getClientRects()
								.length,
						{},
						target
					);
				}

				await turn(next, note);
				await turn(previous, main);
				check(
					(await page.$eval(main, (x) => x.checked)) &&
						(await page.$eval(repeated, (x) => x.checked)),
					prefix +
						': Previous retains standalone and repeating acceptance'
				);
				await turn(next, note);
				await page.type(note, prefix);
				const submit = root + ' button[value="submit"]';
				if (!js || mode === 'reload') {
					await Promise.all([
						page.waitForNavigation({ waitUntil: 'networkidle0' }),
						page.click(submit),
					]);
				} else {
					await page.click(submit);
				}
				await page.waitForFunction(
					() => !document.querySelector('form.logical-forms')
				);
				check(
					(await page.content()).includes('Thank you'),
					prefix + ': successful final confirmation'
				);
				check(!errors.length, prefix + ': no uncaught browser errors');
				await page.close();
			}
		}

		const page = await browser.newPage();
		await page.setViewport({ width: 1450, height: 1000 });
		await page.setCookie(...fixture.cookies);
		await page.goto(
			'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
				fixture.forms.ajax.form,
			{ waitUntil: 'networkidle0' }
		);
		await page.click('[data-drag-key="1"] .logical-forms-drag-field-preview');
		await page.waitForSelector(
			'[data-builder-options] textarea[data-builder-editor]'
		);
		check(
			await page.$$eval(
				'[data-builder-options] .wp-editor-wrap',
				(xs) =>
					xs.length === 1 && !xs[0].querySelector('.wp-editor-wrap')
			),
			'Builder: one Visual/Code editor, without nested editor wrappers'
		);
		check(
			await page.$eval(
				'[data-drag-key="1"] [data-consent-description]',
				(x) => !!x.querySelector('strong')
			),
			'Builder: agreement details remain in the PHP preview'
		);
		const requests = [];
		page.on('request', (request) => {
			if (request.url().includes('/logical-forms/v1/'))
				requests.push(request.url());
		});
		await page.$eval(
			'[data-builder-options] [data-setting-key="agreement"]',
			(input) => {
				input.value = 'Updated checkbox wording';
				input.dispatchEvent(new Event('input', { bubbles: true }));
			}
		);
		await page.waitForFunction(
			() =>
				document
					.querySelector(
						'[data-drag-key="1"] [data-consent-agreement]'
					)
					?.textContent.trim() === 'Updated checkbox wording'
		);
		const editorId = await page.$eval(
			'[data-builder-options] textarea[data-builder-editor]',
			(input) => input.id
		);
		await page.waitForFunction(
			(id) => window.tinymce?.get(id)?.initialized,
			{},
			editorId
		);
		await page.evaluate((id) => {
			const editor = window.tinymce.get(id);
			editor.setContent('<p>Updated <strong>visual</strong> details</p>');
			editor.fire('change');
		}, editorId);
		await page.waitForFunction(
			() =>
				document.querySelector(
					'[data-drag-key="1"] [data-consent-description] strong'
				)?.textContent === 'visual'
		);
		check(true, 'Builder: checkbox text and Visual content update locally');
		await page.click('[data-builder-options] .switch-html');
		await page.$eval(
			'[data-builder-options] textarea[data-builder-editor]',
			(input) => {
				input.value =
					'<p>Updated <em>code</em> details</p><script>bad()</script>';
				input.dispatchEvent(new Event('input', { bubbles: true }));
			}
		);
		await page.waitForFunction(
			() =>
				document.querySelector(
					'[data-drag-key="1"] [data-consent-description] em'
				)?.textContent === 'code'
		);
		check(
			!(await page.$(
				'[data-drag-key="1"] [data-consent-description] script'
			)),
			'Builder: Code preview removes executable markup'
		);
		check(
			requests.length === 0,
			'Builder: editing wording and description sends no REST requests'
		);
		const response = page.waitForResponse(
			(r) =>
				r.request().method() === 'PUT' &&
				r.url().includes('/logical-forms/v1/')
		);
		await page.click('[data-builder-save]');
		check(
			(await response).ok(),
			'Builder: explicit Save succeeds with Code content'
		);
		await page.reload({ waitUntil: 'networkidle0' });
		await page.click('[data-drag-key="1"] .logical-forms-drag-field-preview');
		await page.waitForSelector(
			'[data-builder-options] textarea[data-builder-editor]'
		);
		check(
			await page.$eval(
				'[data-drag-key="1"] [data-consent-description]',
				(x) => !!x.querySelector('em') && !x.querySelector('script')
			),
			'Builder: sanitized formatted description survives Save and reload'
		);
		await page.screenshot({
			path: '.cache/consent/builder.png',
			fullPage: true,
		});
		await page.close();
		fs.writeFileSync(
			'.cache/consent/' +
				(process.env.LF_CONSENT_EDITOR_ONLY
					? 'editor-checks'
					: 'browser-checks') +
				'.json',
			JSON.stringify(checks, null, 2)
		);
		console.log(checks.length + ' Consent browser checks passed.');
	} finally {
		await browser.close();
	}
})().catch((error) => {
	console.error(error);
	process.exitCode = 1;
});
