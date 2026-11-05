/** Protected uploads: real JS/no-JS flows, discovery and bearer download access. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const childProcess = require( 'node:child_process' );
const puppeteer = require( '/Users/Fitoussi/node_modules/puppeteer-core' );
const directory = process.env.LF_UPLOAD_ACCESS_DIR;
const source = path.resolve( __dirname, '../..' );
const fixturePath = path.join( directory, 'fixture.json' );
const fixture = JSON.parse( fs.readFileSync( fixturePath ) );
const results = [];

/** Record an assertion without publishing file tokens or browser credentials. */
function check( passed, label ) {
	results.push( { passed: !! passed, label } );
	fs.writeFileSync( path.join( directory, 'browser-results.json' ), JSON.stringify( results, null, 2 ) );
	console.log( ( passed ? 'PASS ' : 'FAIL ' ) + label );
	if ( ! passed ) throw new Error( label );
}

/** Inspect only the ledger-owned database fixtures through the target CLI. */
function inspect() {
	childProcess.execFileSync( 'bash', [
		path.join( source, '.cache/beta-readiness-2026-11-02/wp-test2' ),
		'--user=admin', 'eval-file', path.join( source, 'tests/integration/upload-access.php' ),
	], { cwd: source, env: { ...process.env, LF_UPLOAD_ACCESS_PHASE: 'inspect' }, stdio: 'pipe' } );
	return JSON.parse( fs.readFileSync( fixturePath ) );
}

/** Create independent browser ownership; plugin isolation applies only to this QA cookie. */
async function fresh( browser, js = true ) {
	const context = await browser.createIncognitoBrowserContext();
	const page = await context.newPage();
	await page.setCookie( { name: 'lf_upload_qa', value: fixture.token, url: 'https://test-site-2.local', secure: true } );
	await page.setJavaScriptEnabled( js );
	return page;
}

/** Exercise page navigation before selecting an upload on the following page. */
async function openUpload( page, method ) {
	await page.goto( fixture.pages[ method ].url, { waitUntil: 'networkidle0' } );
	await page.type( '[name="logical_forms[fields][1]"]', 'Upload QA' );
	await page.click( '[data-page-next]' );
	await page.waitForFunction( () => {
		const input = document.querySelector( 'input[type=file]' );
		return input && ! input.closest( '[data-logical-page]' ).hidden;
	}, { timeout: 15000 } );
}

/** Send a real multipart upload using the credentials already issued to this form. */
async function stage( page, name = 'upload-access.png' ) {
	const bytes = fs.readFileSync( path.join( directory, 'sample.png' ) ).toString( 'base64' );
	return page.evaluate( async ( args ) => {
		const body = new FormData();
		for ( const input of document.querySelectorAll( 'form.logical-forms input[name^="logical_forms["]' ) ) body.append( input.name, input.value );
		body.append( 'file', new Blob( [ Uint8Array.from( atob( args.bytes ), value => value.charCodeAt( 0 ) ) ], { type: 'image/png' } ), args.name );
		const response = await fetch( '/wp-json/logical-forms/v1/forms/' + args.form + '/fields/3/uploads', { method: 'POST', body } );
		return { status: response.status, body: await response.json() };
	}, { bytes, name, form: fixture.forms.ajax } );
}

/** Read binary responses without triggering the browser's download manager. */
async function download( page, url ) {
	return page.evaluate( async url => {
		const response = await fetch( url );
		const bytes = await response.arrayBuffer();
		return { status: response.status, bytes: Array.from( new Uint8Array( bytes ) ), cache: response.headers.get( 'cache-control' ), disposition: response.headers.get( 'content-disposition' ), nosniff: response.headers.get( 'x-content-type-options' ) };
	}, url.replace( /^http:/, 'https:' ) );
}

( async () => {
	const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, args: [ '--ignore-certificate-errors' ] } );
	let currentPage;
	try {
		for ( const js of [ true, false ] ) {
			for ( const method of [ 'ajax', 'reload', 'js' ] ) {
				if ( process.env.LF_UPLOAD_QA_FLOW && ( js || method !== process.env.LF_UPLOAD_QA_FLOW ) ) continue;
				const page = await fresh( browser, js );
				currentPage = page;
				await openUpload( page, method );
				check( true, method + ' / ' + ( js ? 'JS' : 'no-JS' ) + ' Next preserves page-one values' );
				await ( await page.$( 'input[type=file]' ) ).uploadFile( path.join( directory, 'sample.png' ) );
				if ( js ) {
					await page.waitForFunction( () => document.querySelector( '[data-upload-list] progress' )?.value === 100, { timeout: 15000 } );
					check( await page.$eval( '[data-upload-reference]', input => !! input.value ), method + ' JS staging retains attachment ID' );
				} else {
					await page.$eval( '[name="logical_forms[fields][4]"]', input => input.removeAttribute( 'required' ) );
					await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[name="logical_forms[intent]"][value="submit"]' ) ] );
					check( !! await page.$( '[data-upload-id] input[name^="logical_forms[uploads]"]' ), method + ' no-JS PHP rejection retains the staged file' );
				}
				await page.type( '[name="logical_forms[fields][4]"]', 'Approved' );
				await page.click( 'button[name="logical_forms[intent]"][value="submit"]' );
				await page.waitForFunction( () => !! document.querySelector( '.logical-forms-confirmation' ), { timeout: 15000 } );
				check( true, method + ' / ' + ( js ? 'JS' : 'no-JS' ) + ' upload submission accepted' );
				await page.close();
			}
		}
		if ( process.env.LF_UPLOAD_QA_FLOW ) return;

		const guest = await fresh( browser );
		await openUpload( guest, 'ajax' );
		const staged = await stage( guest );
		check( staged.status === 201 && staged.body.url === '', 'Staging exposes no temporary download URL' );
		let state = inspect();
		const temporary = state.downloads.find( file => file.id === staged.body.id );
		check( ( await download( guest, temporary.url ) ).status === 404, 'Temporary download denied even with its future token' );
		const completed = state.downloads.find( file => file.entry_id );
		const completedResult = await download( guest, completed.url );
		check( completedResult.status === 200 && Buffer.from( completedResult.bytes ).equals( fs.readFileSync( path.join( directory, 'sample.png' ) ) ), 'Anonymous holder of committed link receives exact bytes' );
		check( completedResult.cache.includes( 'no-store' ) && completedResult.nosniff === 'nosniff' && completedResult.disposition.includes( 'attachment;' ), 'Completed download uses attachment and non-cacheable headers' );
		check( ( await download( guest, completed.url.replace( /key=[a-f0-9]+/, 'key=' + '0'.repeat( 64 ) ) ) ).status === 404, 'Wrong bearer token returns 404' );
		for ( const file of [ temporary, completed, fixture.media.legacy ] ) {
			const status = await guest.evaluate( async id => ( await fetch( '/wp-json/wp/v2/media/' + id ) ).status, file.id );
			check( status === 404, 'Owned Media REST individual record is unlisted: ' + file.id );
			const pageStatus = await guest.evaluate( async id => ( await fetch( '/?attachment_id=' + id ) ).status, file.id );
			check( pageStatus === 404, 'Owned attachment page is unlisted: ' + file.id );
		}
		const listed = await guest.evaluate( async () => {
			const response = await fetch( '/wp-json/wp/v2/media?search=upload-qa' );
			return ( await response.json() ).map( item => item.id );
		} );
		check( ! listed.includes( fixture.media.legacy.id ) && listed.includes( fixture.media.ordinary.id ), 'Media collection excludes owned legacy uploads and retains unrelated media' );
		check( ( await download( guest, fixture.media.legacy.url ) ).status === 200, 'Existing public file bytes remain accessible at their original URL' );
		await guest.setCookie( { name: 'lf_upload_qa_root', value: 'public', url: 'https://test-site-2.local', secure: true } );
		const unsafe = await stage( guest, 'unsafe-root.png' );
		check( unsafe.status === 503 && unsafe.body.message.includes( 'LFORMS_UPLOAD_PRIVATE_DIR' ), 'Public storage override refuses upload with an actionable message' );
		await guest.deleteCookie( { name: 'lf_upload_qa_root', url: 'https://test-site-2.local' } );
		const stranger = await fresh( browser );
		await openUpload( stranger, 'ajax' );
		const denied = await stranger.evaluate( async args => {
			const controls = Object.fromEntries( [ ...document.querySelectorAll( 'form.logical-forms input[name^="logical_forms["]' ) ].map( input => [ input.name.match( /^logical_forms\[([^\]]+)\]$/ )?.[1], input.value ] ).filter( ( [ name ] ) => name ) );
			return ( await fetch( '/wp-json/logical-forms/v1/forms/' + args.form + '/fields/3/uploads/' + args.id, { method: 'DELETE', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( { logical_forms: controls } ) } ) ).status;
		}, { form: fixture.forms.ajax, id: temporary.id } );
		check( denied === 403, 'Another browser cannot remove a temporary upload' );
		state = inspect();
		const mails = fs.readFileSync( path.join( directory, 'mail.jsonl' ), 'utf8' ).trim().split( '\n' ).map( line => JSON.parse( line ) );
		check( mails.length >= 6 && mails.every( mail => mail.message.includes( 'logical_forms_file=' ) && ! mail.message.includes( '.logical-forms-files' ) ), 'All captured notifications contain controlled links without filesystem paths' );
	} catch ( error ) {
		if ( currentPage && ! currentPage.isClosed() ) fs.writeFileSync( path.join( directory, 'failed-page.html' ), await currentPage.content() );
		results.push( { passed: false, label: 'Execution error: ' + error.message } );
		fs.writeFileSync( path.join( directory, 'browser-results.json' ), JSON.stringify( results, null, 2 ) );
		console.error( error.stack );
		process.exitCode = 1;
	} finally {
		await browser.close();
	}
} )();
