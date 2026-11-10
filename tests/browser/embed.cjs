/** Verify native WordPress page handoffs with disposable local records. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( '.cache/entries-admin-fixtures.json' ) );
const base = 'https://gmwdev.local/wp-admin/';
const formId = fixture.forms[ 0 ];
const builder = base + 'admin.php?page=logical-forms-forms&form_id=' + formId;
const pageId = fixture.embed.page;
const shortcode = '[logical_forms id="' + formId + '"]';
const dialog = 'dialog[data-embed-dialog]';
const checks = [];

/** Record a checked behavior without including request proofs or session data. */
function check( condition, label ) {
	assert.ok( condition, label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

/** Open the shared chooser and wait for the mounted native dialog. */
async function openEmbed( page ) {
	await page.click( '[data-embed-open]' );
	await page.waitForSelector( dialog + '[open]' );
}

/** Wait for the native page editor and its saved identity. */
async function waitForBlockEditor( page, id ) {
	await page.waitForFunction( ( expected ) => {
		const editor = window.wp?.data?.select( 'core/editor' );
		const current = Number( editor?.getCurrentPostId() );
		return current > 0 && ( ! expected || current === expected ) && typeof editor.getCurrentPostAttribute( 'content' ) === 'string';
	}, {}, id );
}

( async () => {
	fs.mkdirSync( '.cache/embed', { recursive: true } );
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		pipe: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const errors = [];
	page.on( 'pageerror', ( error ) => {
		// A payment plugin on this development site loads Stripe on editor pages.
		if ( ! error.message.includes( 'Stripe.js requires that your page has a <body> element' ) || ! error.message.includes( 'https://js.stripe.com/' ) ) {
			errors.push( error.message );
		}
	} );
	await page.setCookie( ...fixture.cookies.administrator );
	await page.setViewport( { width: 1400, height: 950 } );

	try {
		const workspaces = [
			builder,
			builder + '&view=settings',
			builder + '&view=settings&section=appearance',
			builder + '&view=settings&section=confirmations',
			builder + '&view=settings&section=notifications',
			base + 'admin.php?page=logical-forms-entries&form_id=' + formId,
		];

		for ( const url of workspaces ) {
			await page.goto( url, { waitUntil: 'networkidle0' } );
			check( await page.$( '[data-form-header] .logical-forms-form-header-preview + [data-embed-open]' ), 'Embed next to Preview on ' + ( new URL( url ).searchParams.get( 'section' ) || new URL( url ).searchParams.get( 'view' ) || new URL( url ).searchParams.get( 'page' ) ) );
			await openEmbed( page );
			check( await page.$eval( '#logical-forms-embed-shortcode', ( input ) => input.value ) === shortcode, 'Chooser targets the selected saved form' );
			check( await page.$eval( dialog, ( node ) => ! node.parentElement.closest( 'form' ) && node.querySelectorAll( 'form[data-embed-action]' ).length === 2 ), 'Page forms are separate from workspace save forms' );
			await page.keyboard.press( 'Escape' );
			await page.waitForSelector( dialog + '[open]', { hidden: true } );
		}

		await page.goto( builder, { waitUntil: 'networkidle0' } );
		await page.setViewport( { width: 390, height: 844 } );
		await openEmbed( page );
		check( await page.$eval( dialog, ( node ) => node.getBoundingClientRect().right <= innerWidth && node.scrollWidth <= node.clientWidth ), 'Embed fits a narrow viewport' );
		await page.keyboard.press( 'Escape' );
		await page.setViewport( { width: 1400, height: 950 } );
		await openEmbed( page );
		await page.click( '[data-embed-copy]' );
		await page.waitForFunction( () => document.querySelector( '[data-embed-copy-status]' ).textContent.trim() );
		check( await page.$eval( '[data-embed-copy-status]', ( node ) => node.textContent.includes( 'copied' ) || node.textContent.includes( 'selected' ) ), 'Copy provides clipboard or manual selection feedback' );
		await page.click( '[data-embed-existing] summary' );
		await page.type( '#logical-forms-embed-search', fixture.embed.marker );
		await page.click( '[data-embed-search-form] button' );
		await page.waitForSelector( '#logical-forms-embed-page option[value="' + pageId + '"]' );
		await page.select( '#logical-forms-embed-page', String( pageId ) );
		await page.screenshot( { path: '.cache/embed/chooser.png' } );
		const redirects = [];
		page.on( 'response', ( response ) => {
			if ( response.url() === base + 'admin-post.php' && response.status() === 303 ) {
				redirects.push( response.headers().location );
			}
		} );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
			page.click( '[data-embed-existing] [data-embed-action] button' ),
		] );
		await waitForBlockEditor( page, pageId );
		await page.waitForFunction( ( text ) => window.wp.data.select( 'core/editor' ).getEditorBlocks().some( ( block ) => block.name === 'core/shortcode' && block.attributes.text === text ), {}, shortcode );
		const existing = await page.evaluate( () => {
			const editor = window.wp.data.select( 'core/editor' );
			return { saved: editor.getCurrentPostAttribute( 'content' ), edited: editor.getEditedPostContent(), dirty: editor.isEditedPostDirty() };
		} );
		check( existing.saved === fixture.embed.content && existing.edited.includes( '<p>Existing page content.</p>' ) && existing.edited.includes( shortcode ) && existing.dirty, 'Existing page keeps its saved content while the editor contains the appended block' );
		check( ! new URL( page.url() ).searchParams.has( 'lforms_embed_nonce' ), 'Block editor consumes the handoff URL' );
		const handoff = redirects[ 0 ];
		assert.ok( handoff );
		const stored = await page.evaluate( async ( id ) => {
			const post = await window.wp.apiFetch( { path: '/wp/v2/pages/' + id + '?context=edit&_fields=content' } );
			return post.content.raw;
		}, pageId );
		check( stored === fixture.embed.content, 'The WordPress REST API still returns unchanged saved content before Update' );
		await page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).savePost() );
		check( await page.evaluate( ( text ) => window.wp.data.select( 'core/editor' ).getCurrentPostAttribute( 'content' ).includes( text ), shortcode ), 'Native Update saves the inserted shortcode' );
		const publicUrl = await page.evaluate( () => window.wp.data.select( 'core/editor' ).getCurrentPostAttribute( 'link' ) );
		const publicPage = await browser.newPage();
		await publicPage.goto( publicUrl.replace( /^http:/, 'https:' ), { waitUntil: 'domcontentloaded' } );
		check( await publicPage.$( '.logical-forms-form-' + formId ), 'The saved shortcode renders the form on the published fixture page' );
		await publicPage.close();
		await page.goto( handoff, { waitUntil: 'domcontentloaded' } );
		await waitForBlockEditor( page, pageId );
		await page.waitForFunction( () => ! new URL( location.href ).searchParams.has( 'lforms_embed_nonce' ) );
		check( await page.evaluate( () => window.wp.data.select( 'core/editor' ).getEditorBlocks().filter( ( block ) => block.name === 'core/shortcode' ).length ) === 1, 'Reopening the embed handoff does not duplicate the same form' );

		await page.goto( builder + '&view=settings', { waitUntil: 'networkidle0' } );
		await openEmbed( page );
		await page.click( 'details:has(#logical-forms-embed-title-input) summary' );
		await page.type( '#logical-forms-embed-title-input', fixture.embed.marker + ' draft' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
			page.click( 'details:has(#logical-forms-embed-title-input) [data-embed-action] button' ),
		] );
		await waitForBlockEditor( page );
		const draft = await page.evaluate( () => {
			const editor = window.wp.data.select( 'core/editor' );
			return { id: editor.getCurrentPostId(), status: editor.getCurrentPostAttribute( 'status' ), content: editor.getCurrentPostAttribute( 'content' ) };
		} );
		check( draft.status === 'draft' && draft.content.includes( '<!-- wp:shortcode -->' ) && draft.content.includes( shortcode ), 'Create opens an unpublished page draft with a saved Shortcode block' );
		const forged = new URL( handoff );
		forged.searchParams.set( 'post', String( draft.id ) );
		forged.searchParams.set( 'lforms_embed', String( fixture.forms[ 1 ] ) );
		await page.goto( forged.href, { waitUntil: 'networkidle0' } );
		check( ! await page.evaluate( () => Boolean( window.logicalFormsEmbed ) ), 'A nonce for another form or page cannot initialize insertion' );

		await page.goto( builder, { waitUntil: 'networkidle0' } );
		await openEmbed( page );
		const rejected = await page.$eval( '[data-embed-existing] [data-embed-action]', async ( form ) => {
			const data = new FormData( form );
			data.set( 'lforms_embed_nonce', 'invalid' );
			const result = await fetch( form.getAttribute( 'action' ), { method: 'POST', body: data } );
			return result.status;
		} );
		check( rejected === 403, 'An invalid Embed POST nonce is rejected' );
		await page.click( '[data-embed-existing] summary' );
		await page.type( '#logical-forms-embed-search', fixture.embed.marker );
		await page.click( '[data-embed-search-form] button' );
		await page.waitForSelector( '#logical-forms-embed-page option[value="' + fixture.embed.classicPage + '"]' );
		await page.select( '#logical-forms-embed-page', String( fixture.embed.classicPage ) );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
			page.click( '[data-embed-existing] [data-embed-action] button' ),
		] );
		await page.waitForSelector( 'textarea#content' );
		check( await page.$eval( 'textarea#content', ( input, original, text ) => input.value.includes( original ) && input.value.includes( text ) && ! input.value.includes( '<!-- wp:shortcode -->' ), fixture.embed.classicContent, shortcode ), 'Classic Editor receives the existing content and a plain shortcode' );
		await page.goto( base + 'post.php?post=' + fixture.embed.classicPage + '&action=edit', { waitUntil: 'domcontentloaded' } );
		check( await page.$eval( 'textarea#content', ( input, text ) => ! input.value.includes( text ), shortcode ), 'Reopening Classic Editor without the handoff sees unchanged saved content' );
		check( errors.length === 0, 'No uncaught JavaScript errors in the embed flow' );
		console.log( checks.length + ' Embed browser checks passed.' );
	} catch ( error ) {
		console.error( await page.evaluate( () => {
			const editor = window.wp?.data?.select( 'core/editor' );
			const post = editor?.getCurrentPost();
			return {
				handoff: new URL( location.href ).searchParams.has( 'lforms_embed_nonce' ),
				config: Boolean( window.logicalFormsEmbed ),
				contentType: typeof post?.content,
				rawType: typeof post?.content?.raw,
				blocks: editor?.getEditorBlocks()?.map( ( block ) => block.name ),
				notices: window.wp?.data?.select( 'core/notices' )?.getNotices()?.map( ( notice ) => notice.content ),
			};
		} ).catch( () => null ), errors );
		await page.screenshot( { path: '.cache/embed/failure.png' } ).catch( () => {} );
		throw error;
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error.message );
	process.exitCode = 1;
} );
