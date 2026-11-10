/** Exercise protected CSV downloads using a disposable authenticated session. */
const fs = require('node:fs');
const path = require('node:path');
const puppeteer = require('puppeteer-core');
const fixture = JSON.parse(fs.readFileSync('.cache/entry-csv/fixture.json'));
const checks = [];
const origin = 'https://gmwdev.local';
const tools =
	origin + '/wp-admin/admin.php?page=logical-forms-tools&lforms_tab=export&lforms_subtab=entries';

/** Report observations without printing cookies, nonces or site settings. */
function check(valid, message) {
	if (!valid) throw new Error(message);
	checks.push(message);
	console.log('PASS: ' + message);
}

/** Submit the exact PHP-generated controls through the native download action. */
async function download(page) {
	return page.evaluate(async () => {
		const form = document.querySelector('#logical-forms-csv-options');
		const button = form.querySelector('[formmethod=post]');
		const response = await fetch(button.formAction, {
			method: 'POST',
			body: new FormData(form),
		});
		return {
			status: response.status,
			type: response.headers.get('content-type'),
			disposition: response.headers.get('content-disposition'),
			text: await response.text(),
		};
	});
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
		const faults = [];
		page.setDefaultTimeout(15000);
		page.on('pageerror', (error) => faults.push(error.message));
		await page.setViewport({ width: 1500, height: 1000 });
		await page.setCookie(...fixture.cookies);
		await page.goto(tools, { waitUntil: 'networkidle0' });
		check(
			await page.$('#logical-forms-export-form'),
			'Tools provides a native entry form selector',
		);
		check(
			(await page.$$('.logical-forms-settings-sidebar > a')).length === 3,
			'Forms, Entries and Site settings are available in the export sidebar',
		);
		await page.select('#logical-forms-export-form', String(fixture.form));
		await Promise.all([
			page.waitForNavigation({ waitUntil: 'networkidle0' }),
			page.click('#logical-forms-export-entries form button'),
		]);
		const columnCount = (await page.$$('input[name="columns[]"]')).length;
		check(
			columnCount > 30,
			'PHP renders metadata, compound components and field columns',
		);
		await Promise.all([
			page.waitForNavigation({ waitUntil: 'networkidle0' }),
			page.click('button[value=none]'),
		]);
		check(
			(await page.$$('input[name="columns[]"]:checked')).length === 0,
			'Deselect all remains empty after a native reload',
		);
		await Promise.all([
			page.waitForNavigation({ waitUntil: 'networkidle0' }),
			page.click('button[value=all]'),
		]);
		check(
			(await page.$$('input[name="columns[]"]:checked')).length === columnCount,
			'Select all selects each native column',
		);
		await page.evaluate(() => {
			for (const input of document.querySelectorAll(
				'input[name="columns[]"]',
			)) {
				input.checked = ['entry.id', 'field.1', 'field.21'].includes(
					input.value,
				);
			}
		});
		const csv = await download(page);
		check(
			csv.status === 200 &&
				csv.type.includes('text/csv') &&
				csv.disposition.includes('logical-forms-entries-'),
			'Authenticated native download returns CSV attachment headers',
		);
		check(
			csv.text.includes('000123') &&
				csv.text.includes('Row 3') &&
				csv.text.includes('Daniela') &&
				!csv.text.includes('<html'),
			'CSV retains plain text and multiline Repeater rows without HTML',
		);
		const forbidden = await page.evaluate(
			async () =>
				(
					await fetch('/wp-admin/admin-post.php', {
						method: 'POST',
						body: new URLSearchParams({
							action: 'lforms_tools',
							command: 'export_entries',
							nonce: 'invalid',
						}),
					})
				).status,
		);
		check(forbidden === 403, 'Invalid native action nonce is rejected');
		await page.goto(
			tools +
				'&form_id=' +
				fixture.bulk +
				'&search=value-20&field=1&compare=contains&view=inbox',
			{ waitUntil: 'networkidle0' },
		);
		check(
			(
				await page.$eval('#logical-forms-export-entries', (node) => node.textContent)
			).includes('6 matching entries'),
			'Tools count uses the same field search as Entries',
		);
		const filtered = await download(page);
		check(
			filtered.text.includes('value-20') &&
				!filtered.text.includes('value-199'),
			'CSV applies the selected search filters to all matching entries',
		);
		await page.goto(
			origin +
				'/wp-admin/admin.php?page=logical-forms-entries&form_id=' +
				fixture.bulk +
				'&search=value-20&field=1&compare=contains&view=inbox',
			{ waitUntil: 'networkidle0' },
		);
		const shortcut = await page.$$eval(
			'a',
			(links) =>
				links.find((link) => link.textContent.trim() === 'Export entries')
					?.href,
		);
		check(
			shortcut &&
				new URL(shortcut).searchParams.get('search') === 'value-20' &&
				new URL(shortcut).searchParams.get('form_id') === String(fixture.bulk),
			'Entries shortcut carries form, search and view filters into Tools',
		);
		await page.setJavaScriptEnabled(false);
		await page.goto(tools + '&form_id=' + fixture.form, {
			waitUntil: 'networkidle0',
		});
		await Promise.all([
			page.waitForNavigation({ waitUntil: 'networkidle0' }),
			page.click('button[value=none]'),
		]);
		check(
			(await page.$$('input[name="columns[]"]:checked')).length === 0,
			'No-JS column selection works through native GET controls',
		);
		await page.click('input[value="entry.id"]');
		await page.click('input[value="field.1"]');
		const directory = path.resolve('.cache/entry-csv/downloads');
		fs.mkdirSync(directory, { recursive: true });
		for (const file of fs.readdirSync(directory))
			fs.unlinkSync(path.join(directory, file));
		const client = await page.target().createCDPSession();
		await client.send('Browser.setDownloadBehavior', {
			behavior: 'allow',
			downloadPath: directory,
		});
		await page.click('#logical-forms-csv-options [formmethod=post]');
		let files = [];
		for (let attempt = 0; attempt < 100; attempt++) {
			files = fs.readdirSync(directory).filter((file) => file.endsWith('.csv'));
			if (files.length) break;
			await new Promise((resolve) => setTimeout(resolve, 100));
		}
		check(
			files.length === 1 &&
				fs
					.readFileSync(path.join(directory, files[0]), 'utf8')
					.includes('000123'),
			'No-JS Download CSV button produces a complete native browser download',
		);
		await page.setViewport({ width: 390, height: 844 });
		await page.reload({ waitUntil: 'networkidle0' });
		check(
			await page.evaluate(
				() => document.documentElement.scrollWidth <= window.innerWidth,
			),
			'Tools export fits a narrow mobile viewport',
		);
		await page.screenshot({
			path: '.cache/entry-csv/tools-mobile.png',
			fullPage: true,
		});
		await page.setViewport({ width: 1500, height: 1000 });
		await page.screenshot({
			path: '.cache/entry-csv/tools-desktop.png',
			fullPage: true,
		});
		await page.setJavaScriptEnabled(true);
		const jsonChecks = [];
		for (const command of ['export_forms', 'export_settings']) {
			const section = command.replace('export_', '');
			await page.goto(tools.replace('lforms_subtab=entries', 'lforms_subtab=' + section), { waitUntil: 'networkidle0' });
			jsonChecks.push(await page.evaluate(async (formId, command) => {
				const form = document.querySelector(
					'input[value="' + command + '"]',
				).form;
				const body = new FormData(form);
				if (command === 'export_forms') {
					body.delete('form_ids[]');
					body.append('form_ids[]', String(formId));
				}
				const response = await fetch(form.getAttribute('action'), {
					method: 'POST',
					body,
				});
				const bundle = await response.json();
				return response.ok && bundle.kind === command.replace('export_', '');
			}, fixture.form, command));
		}
		check(
			jsonChecks.every(Boolean),
			'Shared download transport preserves both configuration JSON downloads',
		);
		check(faults.length === 0, 'Tools has no browser JavaScript errors');
		const guest = await browser.createIncognitoBrowserContext();
		const guestPage = await guest.newPage();
		const guestResult = await guestPage.goto(
			origin +
				'/wp-admin/admin-post.php?action=lforms_tools&command=export_entries',
			{ waitUntil: 'networkidle0' },
		);
		check(
			!(guestResult.headers()['content-type'] || '').includes('text/csv'),
			'Unauthenticated requests never receive CSV data',
		);
		await guest.close();
		fs.writeFileSync(
			'.cache/entry-csv/browser-checks.json',
			JSON.stringify(checks, null, 2),
		);
	} finally {
		await browser.close();
	}
})().catch((error) => {
	console.error(error);
	process.exitCode = 1;
});
