/**
 * Tools presentation and native transfer acceptance with disposable forms only.
 * Capture hashes before editing with LFORMS_TOOLS_LAYOUT=capture; never persist keys.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const crypto = require( 'node:crypto' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const ledger = path.join( root, '.cache/entries-admin-fixtures.json' );
const fixture = JSON.parse( fs.readFileSync( ledger ) );
const directory = path.join( root, '.cache/tools-layout' );
const base = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-tools';
const routes = {
	import: base,
	forms: base + '&lforms_tab=export&lforms_subtab=forms',
	entries: base + '&lforms_tab=export&lforms_subtab=entries&form_id=' + fixture.forms[ 0 ],
	settings: base + '&lforms_tab=export&lforms_subtab=settings',
};
const checks = [];

/** Record outcomes without exposing settings, nonces or session values. */
function check( condition, label ) {
	assert.ok( condition, label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

/** Hash native form semantics separately from presentation wrappers. */
async function contract( page ) {
	const forms = await page.$$eval( '.logical-forms-transfer form', ( nodes ) => nodes.map( ( form ) => ( {
		action: form.action, method: form.method, encoding: form.enctype, id: form.id,
		controls: Array.from( form.elements ).filter( ( node ) => [ 'INPUT', 'SELECT', 'TEXTAREA', 'BUTTON' ].includes( node.tagName ) ).map( ( node ) => ( {
			tag: node.tagName, name: node.name, id: node.id, type: node.type,
			value: node.name === 'nonce' || node.name === '_wp_http_referer' ? '' : node.value,
			checked: node.checked, required: node.required, multiple: node.multiple,
			accept: node.accept, formAction: node.getAttribute( 'formaction' ), formMethod: node.getAttribute( 'formmethod' ),
			options: node.options ? Array.from( node.options, ( option ) => [ option.value, option.text, option.selected ] ) : undefined,
		} ) ),
	} ) ) );
	return crypto.createHash( 'sha256' ).update( JSON.stringify( forms ) ).digest( 'hex' );
}

/** Fetch the existing protected download, never logging its body. */
async function download( page, command, formId ) {
	return page.evaluate( async ( { command, formId } ) => {
		const form = document.querySelector( 'input[name=command][value="' + command + '"]' ).form;
		const button = form.querySelector( '[formmethod=post]' );
		const body = new FormData( form );
		if ( formId ) {
			body.delete( 'form_ids[]' );
			body.append( 'form_ids[]', String( formId ) );
		}
		// The native hidden input named action shadows form.action on transfer forms.
		const response = await fetch( button ? button.formAction : form.getAttribute( 'action' ), { method: 'POST', body } );
		return { status: response.status, type: response.headers.get( 'content-type' ), disposition: response.headers.get( 'content-disposition' ), text: await response.text() };
	}, { command, formId } );
}

( async () => {
	fs.mkdirSync( directory, { recursive: true } );
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true, pipe: true, args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const errors = [];
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	try {
		if ( process.env.LFORMS_TOOLS_LAYOUT === 'capture' ) {
			const hashes = {};
			for ( const [ name, url ] of Object.entries( routes ) ) {
				await page.goto( url, { waitUntil: 'networkidle0' } );
				hashes[ name ] = await contract( page );
			}
			fs.writeFileSync( path.join( directory, 'contract-before.json' ), JSON.stringify( hashes ) );
			console.log( 'Captured four native form contract hashes without settings values.' );
			return;
		}
		const baseline = path.join( directory, 'contract-before.json' );
		const hashes = fs.existsSync( baseline ) ? JSON.parse( fs.readFileSync( baseline ) ) : null;
		for ( const [ name, url ] of Object.entries( routes ) ) {
			await page.setViewport( { width: 1800, height: 1050 } );
			await page.goto( url, { waitUntil: 'networkidle0' } );
			if ( hashes ) {
				check( await contract( page ) === hashes[ name ], name + ': native form/control contract matches pre-edit hash' );
			}
			check( await page.$$eval( '.logical-forms-transfer .logical-forms-plugin-section', ( sections ) => sections.length > 0 && sections.every( ( section ) => section.querySelector( 'h3' ).id === section.getAttribute( 'aria-labelledby' ) ) ), name + ': section headings are associated' );
			check( await page.evaluate( () => ! document.querySelector( 'form form' ) ), name + ': native forms remain separate' );
			for ( const width of [ 1800, 1200, 1024, 1000, 768, 390 ] ) {
				await page.setViewport( { width, height: 1050 } );
				check( await page.$$eval( '.logical-forms-transfer .logical-forms-plugin-section', ( sections ) => sections.every( ( section ) => {
					const column = section.querySelector( ':scope > div' ).getBoundingClientRect();
					return column.width <= 640 && Array.from( section.querySelectorAll( 'button[type=submit]:not(.button-link)' ) ).every( ( node ) => Math.abs( node.getBoundingClientRect().left - column.left ) < 1 );
				} ) ), name + ': capped columns and actions align at ' + width + 'px' );
				check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), name + ': no overflow at ' + width + 'px' );
				if ( width === 1800 || width === 390 ) {
					await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
					await page.screenshot( { path: path.join( directory, name + '-' + width + '.png' ), fullPage: true } );
				}
			}
		}
		for ( const js of [ true, false ] ) {
			await page.setJavaScriptEnabled( js );
			await page.goto( base + '&lforms_tab=export&lforms_subtab=entries', { waitUntil: 'networkidle0' } );
			await page.select( '#logical-forms-export-form', String( fixture.forms[ 0 ] ) );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '#logical-forms-export-entries form button' ) ] );
			check( new URL( page.url() ).searchParams.get( 'form_id' ) === String( fixture.forms[ 0 ] ) && await page.$( '#logical-forms-csv-options' ), 'JS=' + js + ': native form chooser opens CSV controls' );
			await page.goto( routes.forms, { waitUntil: 'networkidle0' } );
			const exported = await download( page, 'export_forms', fixture.forms[ 0 ] );
			const bundle = JSON.parse( exported.text );
			check( exported.status === 200 && exported.type.includes( 'application/json' ) && exported.disposition.includes( 'logical-forms-forms-' ) && bundle.forms.length === 1, 'JS=' + js + ': protected form JSON download works' );
			const file = path.join( directory, 'qa-form.json' );
			fs.writeFileSync( file, exported.text );
			await page.goto( routes.import, { waitUntil: 'networkidle0' } );
			await ( await page.$( '[name=configuration]' ) ).uploadFile( file );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-transfer button[type=submit]' ) ] );
			check( await page.$( '[name=payload]' ) && await page.$( '[name="form_indexes[]"]:checked' ) && await page.$( 'input[value=import_forms]' ), 'JS=' + js + ': native upload displays form review' );
			check( await page.$eval( '.logical-forms-plugin-section', ( section ) => section.querySelector( 'h3' ).textContent === 'Forms' && section.querySelectorAll( '.logical-forms-transfer-item' ).length === 1 ), 'JS=' + js + ': review retains selectable form card in aligned section' );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-transfer button[type=submit]' ) ] );
			const created = await page.$$eval( '.notice-success a', ( links ) => links.filter( ( link ) => link.textContent === 'Build' ).map( ( link ) => Number( new URL( link.href ).searchParams.get( 'form_id' ) ) ) );
			fixture.forms.push( ...created );
			fs.writeFileSync( ledger, JSON.stringify( fixture ) );
			check( created.length === 1, 'JS=' + js + ': final native import creates one tracked QA copy' );
			await page.goto( routes.entries, { waitUntil: 'networkidle0' } );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[value=none]' ) ] );
			check( ( await page.$$( '[name="columns[]"]:checked' ) ).length === 0, 'JS=' + js + ': native Deselect all reload retains empty columns' );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[value=all]' ) ] );
			check( ( await page.$$( '[name="columns[]"]:checked' ) ).length === ( await page.$$( '[name="columns[]"]' ) ).length, 'JS=' + js + ': native Select all reload selects every column' );
			await page.type( '#logical-forms-csv-search', 'Ada' );
			await page.select( '#logical-forms-csv-field', '1' );
			await page.select( '#logical-forms-csv-compare', '=' );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '#logical-forms-csv-options .logical-forms-save button' ) ] );
			check( await page.$eval( '#logical-forms-export-entries', ( node ) => node.textContent.includes( '1 matching entry' ) ) && await page.$eval( '#logical-forms-csv-search', ( node ) => node.value === 'Ada' ), 'JS=' + js + ': native filter reload retains search and matching count' );
			const csv = await download( page, 'export_entries' );
			check( csv.status === 200 && csv.type.includes( 'text/csv' ) && csv.disposition.includes( 'logical-forms-entries-' ) && csv.text.includes( 'Ada' ) && ! csv.text.includes( 'Grace' ) && ! csv.text.includes( '<html' ), 'JS=' + js + ': protected CSV download respects the filters' );
		}
		check( errors.length === 0, 'No uncaught Tools JavaScript errors' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ), fullPage: true } );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) {
		throw failure;
	}
} )().catch( ( error ) => { console.error( error.message ); process.exitCode = 1; } );
