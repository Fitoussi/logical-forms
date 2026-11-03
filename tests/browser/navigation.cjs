/** Exercise three navigation modes, final validation and native fallback. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/navigation/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];
const stamp = Date.now();
fs.writeFileSync(
	directory + 'upload.png',
	Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aD6sAAAAASUVORK5CYII=',
		'base64'
	)
);
fs.writeFileSync( directory + 'run.json', JSON.stringify( { stamp } ) );

/** Record acceptance without logging visitor credentials or submitted bodies. */
function check( value, label ) {
	assert.ok( value, label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath:
			'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const faults = [];
	try {
		for ( const [ method, javascript ] of [
			[ 'ajax', true ],
			[ 'reload', true ],
			[ 'reload', false ],
			[ 'ajax', false ],
			[ 'js', true ],
			[ 'js', false ],
		] ) {
			const page = await browser.newPage();
			page.on( 'pageerror', ( error ) => faults.push( error.message ) );
			await page.setJavaScriptEnabled( javascript );
			let requests = 0;
			page.on( 'request', ( request ) => {
				if ( request.url().includes( '/submissions' ) ) requests++;
			} );
			const label = method + ( javascript ? ' JS' : ' no-JS' );
			await page.goto( fixture.urls[ method ], {
				waitUntil: 'networkidle0',
			} );
			const current = () =>
				page.$eval( 'form.logical-forms', ( form ) =>
					Number(
						form.querySelector( '[name="logical_forms[page]"]' )
							.value
					)
				);
			const set = async ( name, value ) =>
				page.evaluate(
					( name, value ) => {
						const form =
							document.querySelector( 'form.logical-forms' );
						const control = Array.from( form.elements ).find(
							( item ) => item.name === name
						);
						control.value = value;
						control.dispatchEvent(
							new Event( 'input', { bubbles: true } )
						);
						control.dispatchEvent(
							new Event( 'change', { bubbles: true } )
						);
					},
					name,
					value
				);
			const click = async ( intent ) => {
				const selector =
					intent === 'submit'
						? '.logical-forms-actions:not([hidden]) button[value="submit"]'
						: 'section:not([hidden]) button[value="' +
						  intent +
						  '"]';
				if (
					javascript &&
					( method === 'ajax' ||
						( method === 'js' && intent !== 'submit' ) )
				) {
					await page.click( selector );
					await page.waitForFunction(
						() =>
							! document
								.querySelector( 'form.logical-forms' )
								?.hasAttribute( 'aria-busy' )
					);
				} else {
					await Promise.all( [
						page.waitForNavigation( { waitUntil: 'networkidle0' } ),
						page.click( selector ),
					] );
				}
			};
			check(
				( await current() ) === 1,
				label + ': starts on first page'
			);
			if ( javascript ) {
				await page.click( 'section:not([hidden]) [data-page-next]' );
				check(
					( await current() ) === 1 && requests === 0,
					label + ': local required validation prevents transport'
				);
			} else {
				await click( 'next' );
				check(
					( await current() ) === 1 &&
						( await page.$( '.logical-forms-errors' ) ),
					label + ': PHP required error stays on current page'
				);
			}
			await set( 'logical_forms[fields][1]', label + '-' + stamp );
			if ( javascript )
				await page.evaluate( () => {
					window.kept = document.querySelector(
						'[name="logical_forms[fields][1]"]'
					);
				} );
			await click( 'next' );
			check(
				( await current() ) === 2,
				label +
					': Next checks only current page; future required fields remain quiet'
			);
			if ( method === 'ajax' && javascript )
				check(
					await page.evaluate(
						() =>
							window.kept ===
							document.querySelector(
								'[name="logical_forms[fields][1]"]'
							)
					),
					label + ': AJAX retains mounted controls'
				);
			await set( 'logical_forms[fields][2]', 'blocked@example.com' );
			await set(
				'logical_forms[confirmations][2]',
				'blocked@example.com'
			);
			await set( 'logical_forms[fields][3]', '2026-11-01' );
			const fileInput = await page.$( '[data-upload-input]' );
			await fileInput.uploadFile(
				process.cwd() + '/' + directory + 'upload.png'
			);
			if ( javascript )
				await page.waitForSelector(
					'[name="logical_forms[uploads][4][]"]'
				);
			await click( 'next' );
			if ( method === 'js' && javascript ) {
				check(
					( await current() ) === 3 &&
						requests === 0 &&
						( await page.evaluate(
							() =>
								window.kept ===
								document.querySelector(
									'[name="logical_forms[fields][1]"]'
								)
						) ),
					label +
						': local Next retains controls and makes no page-validation request'
				);
				await click( 'previous' );
			} else
				check(
					( await current() ) === 2 &&
						(
							await page.$eval(
								'[data-submission-feedback]',
								( node ) => node.textContent
							)
						 ).includes( 'PHP page rejection' ),
					label + ': PHP-only validation blocks Next'
				);
			check(
				!! ( await page.$( '[name="logical_forms[uploads][4][]"]' ) ),
				label + ': uploaded file remains available through navigation'
			);
			await set( 'logical_forms[fields][2]', 'qa@example.com' );
			await set( 'logical_forms[confirmations][2]', 'qa@example.com' );
			await set(
				'logical_forms[fields][5]',
				'<p>Retained <strong>rich text</strong></p>'
			);
			if ( javascript )
				await page.evaluate( () => {
					const textarea = document.querySelector(
						'[name="logical_forms[fields][5]"]'
					);
					window.tinymce
						?.get( textarea.id )
						?.setContent(
							'<p>Retained <strong>rich text</strong></p>'
						);
				} );
			await click( 'next' );
			check(
				( await current() ) === 3,
				label + ': corrected page advances'
			);
			await set( 'logical_forms[fields][6]', 'cross' );
			await click( 'submit' );
			check(
				( await current() ) === 2 &&
					( await page.$$eval(
						'[data-error-page]',
						( items ) => items.length
					) ) === 2,
				label +
					': final validation groups two pages and opens earliest error'
			);
			for ( const target of [ '6', '2' ] ) {
				if ( javascript )
					await page.click( '[data-error-field="' + target + '"]' );
				else
					await Promise.all( [
						page.waitForNavigation( { waitUntil: 'networkidle0' } ),
						page.click( '[data-error-field="' + target + '"]' ),
					] );
				check(
					( await current() ) === ( target === '6' ? 3 : 2 ),
					label + ': error target opens its page without validation'
				);
			}
			await click( 'next' );
			if ( ( await current() ) !== 3 )
				console.log(
					await page.$eval( 'form.logical-forms', ( form ) => ( {
						text: form.innerText,
						invalid: Array.from( form.elements )
							.filter( ( input ) => input.validationMessage )
							.map( ( input ) => [
								input.name,
								input.validationMessage,
							] ),
					} ) )
				);
			check(
				( await current() ) === 3 &&
					(
						await page.$eval(
							'[data-submission-feedback]',
							( node ) => node.textContent
						)
					 ).includes( 'Review text on Finish' ),
				label +
					': correcting current page preserves outstanding errors elsewhere'
			);
			await set( 'logical_forms[fields][6]', '' );
			if ( method === 'ajax' && javascript ) {
				await page.click(
					'section:not([hidden]) [data-page-previous]'
				);
			} else await click( 'previous' );
			check(
				( await current() ) === 2,
				label + ': Previous does not validate an empty required answer'
			);
			check(
				( await page.$eval(
					'[name="logical_forms[fields][2]"]',
					( input ) => input.value
				) ) === 'qa@example.com',
				label + ': values retained through Previous'
			);
			await click( 'next' );
			await set( 'logical_forms[fields][6]', 'Finished' );
			if ( method === 'ajax' && javascript ) {
				await page.evaluate( () => {
					window.retryBody = new FormData(
						document.querySelector( 'form.logical-forms' )
					);
					window.retryBody.set( 'logical_forms[intent]', 'submit' );
				} );
				await page.click(
					'section:not([hidden]) button[value="submit"]'
				);
				await page.waitForSelector( '.logical-forms-confirmation' );
				const retry = await page.evaluate( async () => {
					const url =
						window.logicalFormsSubmission.url +
						window.retryBody.get( 'logical_forms[form_id]' ) +
						'/submissions';
					const same = await fetch( url, {
						method: 'POST',
						body: window.retryBody,
					} );
					const accepted = ( await same.json() ).accepted;
					window.retryBody.set(
						'logical_forms[fields][1]',
						'conflicting-data'
					);
					const different = await fetch( url, {
						method: 'POST',
						body: window.retryBody,
					} );
					return { accepted, conflict: different.status };
				} );
				check(
					retry.accepted && retry.conflict === 409,
					'Final retries are idempotent and changed-data attempts conflict'
				);
			} else {
				await click( 'submit' );
			}
			check(
				!! ( await page.$( '.logical-forms-confirmation' ) ),
				label + ': final acceptance confirms after all-page validation'
			);
			if ( method === 'js' && javascript ) {
				check(
					requests === 0,
					label +
						': final submission uses native POST rather than REST'
				);
				await page.goto( fixture.urls.js, {
					waitUntil: 'networkidle0',
				} );
				await set( 'logical_forms[fields][1]', label + '-' + stamp );
				await click( 'next' );
				check(
					( await current() ) === 2,
					label + ': No duplicates is deferred during local Next'
				);
				await set( 'logical_forms[fields][2]', 'qa@example.com' );
				await set(
					'logical_forms[confirmations][2]',
					'qa@example.com'
				);
				await set( 'logical_forms[fields][3]', '2026-11-01' );
				await click( 'next' );
				await set( 'logical_forms[fields][6]', 'Finished' );
				await click( 'submit' );
				check(
					( await current() ) === 1 &&
						!! ( await page.$( '[data-error-field="1"]' ) ),
					label +
						': final PHP uniqueness rejects duplicate and opens its page'
				);
			}
			await page.close();
		}

		const page = await browser.newPage();
		await page.goto( fixture.repeat_url, { waitUntil: 'networkidle0' } );
		await page.evaluate( async () => {
			const forms = document.querySelectorAll( 'form.logical-forms' );
			forms[ 1 ].querySelector(
				'[name="logical_forms[fields][1]"]'
			).value = 'repeated-test';
			await forms[ 1 ].logicalFormsPages.next();
		} );
		check(
			( await page.$$eval( '[name="logical_forms[page]"]', ( inputs ) =>
				inputs.map( ( input ) => input.value ).join()
			) ) === '1,2',
			'Repeated form instances navigate independently'
		);
		const denied = await page.evaluate( async () => {
			const form = document.querySelector( 'form.logical-forms' );
			const body = new FormData( form );
			body.set( 'logical_forms[token]', 'invalid' );
			const response = await fetch(
				window.logicalFormsSubmission.url +
					form.dataset.logicalForm +
					'/submissions',
				{ method: 'POST', body }
			);
			return response.status;
		} );
		check(
			denied === 403,
			'REST rejects invalid signed browser credentials'
		);
		check( faults.length === 0, 'No browser runtime exceptions' );
		await page.screenshot( {
			path: directory + 'repeated.png',
			fullPage: true,
		} );
		fs.writeFileSync(
			directory + 'browser-results.json',
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exit( 1 );
} );
