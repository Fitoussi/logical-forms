/** Verify real form presets, local preview, native saves and multi-form isolation. */
const fs = require('node:fs');
const puppeteer = require('puppeteer-core');
const fixture = JSON.parse(fs.readFileSync('.cache/appearance/fixture.json'));
const checks = [];

/** Record one observable acceptance check. */
function check(valid, message) {
	if (!valid) throw new Error(message);
	checks.push(message);
	console.log('PASS: ' + message);
}

(async () => {
	const browser = await puppeteer.launch({
		executablePath:
			'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: ['--ignore-certificate-errors'],
	});
	try {
		const page = await browser.newPage();
		page.setDefaultTimeout(15000);
		page.on('dialog', async (dialog) => {
			console.log('Test page dialog: ' + dialog.type());
			await dialog.accept();
		});
		const errors = [];
		page.on('pageerror', (error) => errors.push(error.message));
		await page.setViewport({ width: 1600, height: 1100 });
		await page.goto(fixture.url, { waitUntil: 'networkidle0' });
		const roots = await page.$$eval('form.logical-forms', (forms) =>
			forms.map((form) => {
				const input = form.querySelector('input[type=text]');
				const select = form.querySelector('.ts-control');
				const label = form.querySelector('.logical-forms-label');
				return {
					classes: form.className,
					font: getComputedStyle(input).fontSize,
					height: getComputedStyle(input).height,
					background: getComputedStyle(input).backgroundColor,
					weight: getComputedStyle(label).fontWeight,
					enhancedHeight:
						select && getComputedStyle(select).minHeight,
					radioWidth: getComputedStyle(
						form.querySelector('input[type=checkbox]')
					).width,
					buttonTransform: getComputedStyle(
						form.querySelector('[data-repeater-add]')
					).textTransform,
				};
			})
		);
		check(
			roots.length === 3,
			'Different forms and repeated embeds render together'
		);
		check(
			roots[0].font === '16px' &&
				roots[0].height === '40px' &&
				roots[0].weight === '500',
			'Clean has bounded typography and standard control sizing'
		);
		check(
			await page.$eval(
				'form.logical-forms',
				(form) =>
					getComputedStyle(form.querySelector('input[type=text]'))
						.borderRadius === '3px' &&
					getComputedStyle(form.querySelector('[data-repeater-rows]'))
						.borderRadius === '3px'
			),
			'Clean inputs and structural repeater frame share three-pixel corners'
		);
		check(
			roots[0].background !== roots[1].background &&
				roots[1].background === roots[2].background,
			'Soft differs from Clean and repeated forms agree'
		);
		check(
			roots[0].enhancedHeight === '40px' &&
				roots[0].radioWidth === '18px',
			'Enhanced selects share control sizing without enlarging checkboxes'
		);
		check(
			await page.$eval(
				'.ts-control > input',
				(input) =>
					getComputedStyle(input).borderTopWidth === '0px' &&
					getComputedStyle(input).minHeight === '0px'
			),
			'Enhanced select search input retains its borderless inner control'
		);
		check(
			roots[0].buttonTransform === 'none',
			'Repeater buttons resist theme uppercase styling'
		);
		check(
			await page.$eval('form.logical-forms', (form) => {
				const label = getComputedStyle(
					form.querySelector('.logical-forms-label')
				);
				const sub = getComputedStyle(
					form.querySelector('.logical-forms-name-input > label')
				);
				return (
					label.fontSize === '14px' &&
					label.marginBottom === '8px' &&
					sub.fontSize === '13px' &&
					sub.fontWeight === '400' &&
					sub.marginBottom === '8px'
				);
			}),
			'Primary and component labels use the revised sizes and eight-pixel spacing'
		);
		check(
			await page.$eval('form.logical-forms', (form) =>
				[
					'.logical-forms-name-input',
					'.logical-forms-address-input',
				].every((selector) => {
					const part = form.querySelector(selector);
					return (
						Math.abs(
							part.querySelector('input').getBoundingClientRect()
								.top -
								part
									.querySelector('label')
									.getBoundingClientRect().bottom -
								8
						) < 1
					);
				})
			),
			'Component label margins create eight pixels of actual visible space'
		);
		check(
			await page.$eval(
				'form.logical-forms',
				(form) =>
					getComputedStyle(
						form.querySelector('.logical-forms-address-inputs')
					).rowGap === '8px' &&
					getComputedStyle(
						form.querySelector('.logical-forms-name-inputs')
					).columnGap === '12px'
			),
			'Compound components use smaller internal gaps than parent fields'
		);
		check(
			await page.$$eval('form.logical-forms', (forms) =>
				forms.every((form) => {
					const color = getComputedStyle(
						form.querySelector('input[type=text]')
					).borderTopColor;
					return [
						'select:not(.ts-hidden-accessible)',
						'.ts-control',
						'[data-repeater-rows]',
						'.logical-forms-image-choice',
						'.logical-forms-image-choice input',
						'.logical-forms-checkbox-choice input',
						'.logical-forms-radio-choice input',
						'.logical-forms-upload-dropzone',
					].every(
						(selector) =>
							getComputedStyle(form.querySelector(selector))
								.borderTopColor === color
					);
				})
			),
			'Neutral input, select, group, image, upload and choice-control borders match in both presets'
		);
		check(
			await page.$eval('form.logical-forms', (form) => {
				const select = form.querySelector(
					'select:not([multiple]):not(.ts-hidden-accessible)'
				);
				return (
					getComputedStyle(select).height === '40px' &&
					getComputedStyle(
						form.querySelector('.logical-forms-fields')
					).rowGap === '36px'
				);
			}),
			'Native selects have explicit matching height and rows use the larger gap'
		);
		check(
			await page.$eval(
				'form.logical-forms',
				(form) =>
					Array.from(
						form.querySelectorAll(
							'.logical-forms-checkbox-choice,.logical-forms-radio-choice'
						)
					).every((label) => {
						const input = label
							.querySelector('input')
							.getBoundingClientRect();
						const text = label
							.querySelector('span')
							.getBoundingClientRect();
						return (
							Math.abs(
								(input.top +
									input.bottom -
									text.top -
									text.bottom) /
									2
							) < 1
						);
					}) &&
					getComputedStyle(
						form.querySelector(
							'.logical-forms-checkbox-choice input'
						)
					).borderRadius === '3px'
			),
			'Radio and checkbox labels center on their controls with compact checkbox corners'
		);
		check(
			await page.$eval('form.logical-forms', (form) => {
				const add = getComputedStyle(
					form.querySelector('[data-repeater-add]')
				);
				const submit = getComputedStyle(
					form.querySelector('.logical-forms-actions button')
				);
				return (
					add.backgroundColor === submit.backgroundColor &&
					add.color === submit.color &&
					add.padding === submit.padding &&
					submit.height === '36px' &&
					submit.fontSize === '13px'
				);
			}),
			'Repeater controls inherit the same button colors and padding as Submit'
		);
		check(
			await page.$$eval(
				'link[href*="frontend.min.css"]',
				(links) => links.length === 1
			),
			'Presets share one frontend stylesheet'
		);
		await page.focus(
			'.logical-forms-enhanced-select.multi .ts-control > input'
		);
		check(
			await page.$eval(
				'.logical-forms-enhanced-select.multi',
				(wrapper) => {
					const input = getComputedStyle(
						wrapper.querySelector('.ts-control > input')
					);
					const item = getComputedStyle(
						wrapper.querySelector('.item')
					);
					const remove = getComputedStyle(
						wrapper.querySelector('.remove')
					);
					return (
						input.outlineStyle === 'none' &&
						input.borderTopWidth === '0px' &&
						item.borderTopWidth === '0px' &&
						remove.borderLeftWidth === '0px' &&
						getComputedStyle(wrapper).outlineStyle !== 'none'
					);
				}
			),
			'Multi-select has one outer focus ring and borderless search, chips and remove dividers'
		);
		await page.$eval(
			'.logical-forms-enhanced-select.multi .ts-control > input',
			(input) => input.blur()
		);
		await page.focus('form.logical-forms input[type=range]');
		const sliderBefore = await page.$eval(
			'form.logical-forms input[type=range]',
			(input) => Number(input.value)
		);
		await page.keyboard.press('ArrowRight');
		check(
			await page.$eval(
				'form.logical-forms input[type=range]',
				(input, before) => Number(input.value) > before,
				sliderBefore
			),
			'The styled slider preserves native keyboard interaction'
		);
		await page.screenshot({ path: '.cache/appearance/frontend.png' });
		await page.setCookie(...fixture.cookies);
		const url =
			'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
			fixture.forms.clean.id +
			'&view=settings&section=appearance';
		await page.goto(url, { waitUntil: 'networkidle0' });
		await page.waitForSelector(
			'[data-appearance-preview][data-ready=true]'
		);
		check(
			await page.$eval('[data-appearance-preview]', (frame) => {
				const buttons = Array.from(
					frame.contentDocument.querySelectorAll(
						'[data-repeater-rows] [data-repeater-add],[data-repeater-rows] [data-repeater-remove]'
					)
				);
				return (
					getComputedStyle(frame).height === '800px' &&
					buttons.length === 2 &&
					buttons.every((button) => button.disabled && !button.hidden)
				);
			}),
			'Taller appearance preview includes visible read-only repeater buttons'
		);
		check(
			await page.$eval(
				'.logical-forms-general-sidebar [aria-current]',
				(x) => x.textContent === 'Appearance'
			),
			'Appearance is selected in shared settings navigation'
		);
		check(
			await page.$eval(
				'[data-appearance-key="font_size"]',
				(x) => x.type === 'number' && x.value === ''
			),
			'Optional numeric sizing controls use native number inputs'
		);
		let requests = 0;
		page.on('request', (request) => {
			if (request.url().includes('/logical-forms/v1/')) requests++;
		});

		/** Edit a native control using its ordinary local event. */
		async function set(key, value) {
			await page.$eval(
				'[data-appearance-key="' + key + '"]',
				(input, value) => {
					input.value = value;
					input.dispatchEvent(new Event('input', { bubbles: true }));
					input.dispatchEvent(new Event('change', { bubbles: true }));
				},
				value
			);
		}

		await set('preset', 'soft');
		await set('font_size', '18');
		await set('radius', '10');
		await set('row_gap', '12');
		await set('column_gap', '10');
		await set('accent', '#247454');
		await set('border', '#778899');
		check(
			await page.$eval('[data-appearance-preview]', (frame) => {
				const root = frame.contentDocument.querySelector(
					'[data-logical-form]'
				);
				return [
					'input[type=text]',
					'[data-repeater-rows]',
					'.logical-forms-image-choice',
					'.logical-forms-image-choice input',
					'.logical-forms-upload-dropzone',
				].every(
					(selector) =>
						frame.contentWindow.getComputedStyle(
							root.querySelector(selector)
						).borderTopColor === 'rgb(119, 136, 153)'
				);
			}),
			'Live Border color updates structural and control borders together'
		);
		await set('max_width', '600');
		await set('alignment', 'center');
		check(
			await page.$eval('[data-appearance-preview]', (frame) => {
				const root = frame.contentDocument.querySelector(
					'[data-logical-form]'
				);
				const style = frame.contentWindow.getComputedStyle(root);
				return (
					style.maxWidth === '600px' &&
					style.getPropertyValue('--logical-forms-margin-start') ===
						'auto' &&
					style.getPropertyValue('--logical-forms-margin-end') ===
						'auto'
				);
			}),
			'Form width and centered alignment preview independently of grid widths'
		);
		await set('max_width', '');
		await set('alignment', '');
		const preview = await page.$eval(
			'[data-appearance-preview]',
			(frame) => {
				const root = frame.contentDocument.querySelector(
					'[data-logical-form]'
				);
				const input = root.querySelector('input[type=text]');
				return {
					font: frame.contentWindow.getComputedStyle(input).fontSize,
					radius: frame.contentWindow.getComputedStyle(input)
						.borderRadius,
					gap: frame.contentWindow.getComputedStyle(
						root.querySelector('.logical-forms-fields')
					).rowGap,
					soft: root.classList.contains('logical-forms-theme-soft'),
				};
			}
		);
		check(
			preview.font === '18px' &&
				preview.radius === '10px' &&
				preview.gap === '12px' &&
				preview.soft,
			'Unsaved overrides and presets apply to the existing preview locally'
		);
		check(requests === 0, 'Style edits require no REST requests');
		check(
			await page.$eval(
				'[data-general-save-state]',
				(x) => x.dataset.state === 'dirty'
			),
			'Appearance participates in unsaved-change feedback'
		);
		await Promise.all([
			page.waitForNavigation({ waitUntil: 'networkidle0' }),
			page.click('.logical-forms-general-save'),
		]);
		check(
			await page.$eval(
				'[data-appearance-key="font_size"]',
				(x) => x.value === '18'
			),
			'Native explicit Save retains typed overrides'
		);
		await page.waitForSelector(
			'[data-appearance-preview][data-ready=true]'
		);
		await page.screenshot({ path: '.cache/appearance/settings.png' });
		await page.goto(fixture.url, { waitUntil: 'networkidle0' });
		const fontSizes = await page.$$eval('form.logical-forms', (xs) =>
			xs.map(
				(x) =>
					getComputedStyle(x.querySelector('input[type=text]'))
						.fontSize
			)
		);
		check(
			fontSizes.join(',') === '18px,16px,16px',
			'Late shortcode overrides remain isolated from other and repeated forms'
		);
		check(
			!(await page.$('form.logical-forms input[type=text][style]')),
			'Appearance adds no inline style attributes to native inputs'
		);
		await page.goto(url, { waitUntil: 'networkidle0' });
		await page.waitForSelector(
			'[data-appearance-preview][data-ready=true]'
		);
		await page.click('[data-appearance-reset]');
		check(
			await page.$eval(
				'[data-appearance-key="font_size"]',
				(x) => x.value === ''
			),
			'Reset clears overrides without changing the preset'
		);
		check(
			await page.$eval(
				'[data-appearance-preview]',
				(frame) =>
					frame.contentWindow.getComputedStyle(
						frame.contentDocument.querySelector(
							'[data-logical-form] input[type=text]'
						)
					).fontSize === '16px'
			),
			'Reset preview removes saved overrides and returns to preset sizing'
		);
		await page.setViewport({ width: 390, height: 844 });
		check(
			await page.evaluate(
				() => document.documentElement.scrollWidth <= innerWidth
			),
			'Appearance controls fit a narrow settings viewport'
		);
		await Promise.all([
			page.waitForNavigation({ waitUntil: 'networkidle0' }),
			page.click('.logical-forms-general-save'),
		]);
		const nojs = await browser.newPage();
		await nojs.setJavaScriptEnabled(false);
		await nojs.setCookie(...fixture.cookies);
		await nojs.goto(url, { waitUntil: 'networkidle0' });
		await nojs.type('[data-appearance-key="font_size"]', '15');
		await Promise.all([
			nojs.waitForNavigation({ waitUntil: 'networkidle0' }),
			nojs.click('.logical-forms-general-save'),
		]);
		check(
			await nojs.$eval(
				'[data-appearance-key="font_size"]',
				(x) => x.value === '15'
			),
			'Appearance settings save without JavaScript'
		);
		await nojs.goto(fixture.url, { waitUntil: 'networkidle0' });
		check(
			await nojs.$eval(
				'form.logical-forms input[type=text]',
				(x) => getComputedStyle(x).fontSize === '15px'
			),
			'Saved overrides also style no-JS public embeds'
		);
		await nojs.type(
			'form.logical-forms input[name="logical_forms[fields][1]"]',
			'Appearance no-JS submission'
		);
		await Promise.all([
			nojs.waitForNavigation({ waitUntil: 'networkidle0' }),
			nojs.click('form.logical-forms .logical-forms-actions button'),
		]);
		check(
			await nojs.$$eval(
				'form.logical-forms',
				(forms) => forms.length === 2
			),
			'No-JS submission succeeds and leaves the other embeds available'
		);
		const publicPage = await browser.newPage();
		publicPage.setDefaultTimeout(15000);
		await publicPage.goto(fixture.url, { waitUntil: 'networkidle0' });
		await publicPage.$eval(
			'form.logical-forms .logical-forms-actions button',
			(button) => button.click()
		);
		await publicPage.waitForSelector(
			'form.logical-forms .logical-forms-field-error'
		);
		check(
			await publicPage.$eval(
				'.logical-forms-field-error',
				(error) =>
					error.textContent.trim().length > 0 &&
					getComputedStyle(error).display !== 'none'
			),
			'Validation errors remain readable in the themed form'
		);
		await publicPage.type(
			'form.logical-forms input[name="logical_forms[fields][1]"]',
			'Appearance JS submission'
		);
		await publicPage.$eval(
			'form.logical-forms .logical-forms-actions button',
			(button) => button.click()
		);
		await publicPage.waitForFunction(
			() => document.querySelectorAll('form.logical-forms').length === 2
		);
		check(
			true,
			'JS submission succeeds and leaves the other embeds available'
		);
		await publicPage.close();
		check(
			errors.length === 0,
			'No uncaught browser errors in preset/editor flows'
		);
		await nojs.close();
		await page.close();
		fs.writeFileSync(
			'.cache/appearance/browser-checks.json',
			JSON.stringify(checks, null, 2)
		);
		console.log(checks.length + ' Appearance browser checks passed.');
	} finally {
		await browser.close();
	}
})().catch((error) => {
	console.error(error);
	process.exitCode = 1;
});
