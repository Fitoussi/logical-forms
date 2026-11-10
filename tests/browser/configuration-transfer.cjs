/** Exercise native Tools transfers and imported forms in an isolated browser. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const path = '.cache/transfer/fixture.json';
const fixture = JSON.parse( fs.readFileSync( path ) );
const checks = [];
const tools =
	'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-tools';

/** Record observable outcomes without exposing credentials or configuration. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS: ' + message );
}

/** Retain ownership of each UI-created form so cleanup never touches other data. */
async function rememberCopies( page ) {
	const ids = await page.$$eval( '.notice-success a', ( links ) =>
		links
			.filter( ( link ) => link.textContent === 'Build' )
			.map( ( link ) =>
				Number( new URL( link.href ).searchParams.get( 'form_id' ) )
			)
	);
	fixture.forms.push( ...ids );
	fs.writeFileSync( path, JSON.stringify( fixture ) );
	return ids;
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath:
			'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	try {
		const page = await browser.newPage();
		page.setDefaultTimeout( 15000 );
		const faults = [];
		page.on( 'pageerror', ( error ) => faults.push( error.message ) );
		await page.setViewport( { width: 1500, height: 1000 } );
		await page.setCookie( ...fixture.cookies );
		await page.goto( tools + '&lforms_tab=export', {
			waitUntil: 'networkidle0',
		} );
		check(
			await page.$( 'input[name="form_ids[]"]' ),
			'Tools Export lists saved forms'
		);
		const download = await page.evaluate( async ( id ) => {
			const form = document.querySelector(
				'input[value="export_forms"]'
			).form;
			const body = new FormData( form );
			body.append( 'form_ids[]', String( id ) );
			const response = await fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				body,
			} );
			const bundle = await response.json();
			return {
				status: response.status,
				type: response.headers.get( 'content-type' ),
				disposition: response.headers.get( 'content-disposition' ),
				kind: bundle.kind,
				count: bundle.forms.length,
			};
		}, fixture.source );
		check(
			download.status === 200 &&
				download.kind === 'forms' &&
				download.count === 1 &&
				download.type.includes( 'application/json' ) &&
				download.disposition.includes( 'logical-forms-forms-' ),
			'Protected native download has JSON bytes, filename and headers'
		);
		const forbidden = await page.evaluate( async () => {
			const response = await fetch( '/wp-admin/admin-post.php', {
				method: 'POST',
				body: new URLSearchParams( {
					action: 'lforms_tools',
					command: 'export_settings',
					nonce: 'invalid',
				} ),
			} );
			return response.status;
		} );
		check( forbidden === 403, 'Invalid native action nonce is rejected' );
		await page.setJavaScriptEnabled( false );
		await page.goto( tools, { waitUntil: 'networkidle0' } );
		await (
			await page.$( 'input[type=file]' )
		).uploadFile( process.cwd() + '/.cache/transfer/forms.json' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'button[type=submit]' ),
		] );
		check(
			( await page.$$( '.logical-forms-transfer-item' ) ).length === 2,
			'Without JavaScript, upload renders a PHP form review'
		);
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'button[type=submit]' ),
		] );
		const imported = await rememberCopies( page );
		check(
			imported.length === 2 && page.url().includes( 'transfer_receipt=' ),
			'Native no-JS import redirects to results with links to new copies'
		);
		await page.reload( { waitUntil: 'networkidle0' } );
		check(
			( await page.$$( '.notice-success' ) ).length === 2,
			'Refreshing results displays the receipt without resubmitting forms'
		);
		await page.goto( tools, { waitUntil: 'networkidle0' } );
		await (
			await page.$( 'input[type=file]' )
		).uploadFile( process.cwd() + '/.cache/transfer/settings.json' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'button[type=submit]' ),
		] );
		check(
			(
				await page.$eval(
					'.notice-success',
					( node ) => node.textContent
				)
			).includes( 'Settings imported.' ) &&
				! ( await page.$( '.logical-forms-transfer-item' ) ),
			'Complete settings import applies directly without a review step or JavaScript'
		);
		await page.setJavaScriptEnabled( true );
		await page.goto( tools + '&lforms_tab=export', {
			waitUntil: 'networkidle0',
		} );
		await page.setViewport( { width: 390, height: 844 } );
		check(
			await page.evaluate(
				() => document.documentElement.scrollWidth <= window.innerWidth
			),
			'Tools remains within the mobile viewport'
		);
		await page.screenshot( {
			path: '.cache/transfer/tools-mobile.png',
			fullPage: true,
		} );
		await page.setViewport( { width: 1500, height: 1000 } );
		await page.screenshot( {
			path: '.cache/transfer/tools-desktop.png',
			fullPage: true,
		} );
		await page.close();
		for ( const method of [ 'ajax', 'reload', 'js' ] ) {
			for ( const javascript of [ true, false ] ) {
				const flow = await browser.newPage();
				flow.setDefaultTimeout( 15000 );
				flow.on( 'pageerror', ( error ) =>
					faults.push( error.message )
				);
				await flow.setJavaScriptEnabled( javascript );
				await flow.goto( fixture.flows[ method ].url, {
					waitUntil: 'networkidle0',
				} );
				const current = () =>
					flow.$eval( '[name="logical_forms[page]"]', ( input ) =>
						Number( input.value )
					);
				const click = async ( intent, next ) => {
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
						await flow.click( selector );
						if ( intent === 'submit' )
							await flow.waitForFunction( () =>
								document.body.textContent.includes(
									'Transfer QA accepted'
								)
							);
						else
							await flow.waitForFunction(
								( expected ) =>
									Number(
										document.querySelector(
											'[name="logical_forms[page]"]'
										)?.value
									) === expected,
								{},
								next
							);
					} else
						await Promise.all( [
							flow.waitForNavigation( {
								waitUntil: 'networkidle0',
							} ),
							flow.click( selector ),
						] );
				};
				check(
					( await current() ) === 1,
					method +
						'/' +
						javascript +
						': imported form begins on page one'
				);
				await flow.type( '[name="logical_forms[fields][1]"]', 'show' );
				await click( 'next', 2 );
				check(
					( await current() ) === 2 &&
						( await flow.$eval(
							'[name="logical_forms[fields][1]"]',
							( input ) => input.value
						) ) === 'show',
					method + '/' + javascript + ': Next retains earlier values'
				);
				await click( 'previous', 1 );
				check(
					( await current() ) === 1,
					method +
						'/' +
						javascript +
						': Previous works on the imported copy'
				);
				await click( 'next', 2 );
				await click( 'submit' );
				check(
					(
						await flow.$eval( 'body', ( body ) => body.textContent )
					).includes( 'Transfer QA accepted show' ),
					method +
						'/' +
						javascript +
						': submission runs the imported confirmation'
				);
				await flow.close();
			}
		}
		check(
			faults.length === 0,
			'No JavaScript page errors during Tools or imported form flows'
		);
		fs.writeFileSync(
			'.cache/transfer/browser-checks.json',
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
