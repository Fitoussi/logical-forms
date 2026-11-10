/** Verify Messages sidebar navigation, native category saves and control alignment. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( '.cache/global-messages/fixture.json' ) );
const base = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings&lforms_tab=messages';
const checks = [];

/** Record an observable result without logging settings or session credentials. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	try {
		const page = await browser.newPage();
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.setCookie( ...fixture.cookies.map( ( cookie ) => ( {
			...cookie,
			url: cookie.url.replace( 'http:', 'https:' ),
		} ) ) );
		for ( const width of [ 1920, 390 ] ) {
			await page.setViewport( { width, height: 1000 } );
			for ( const [ section, count ] of Object.entries( {
				general: 10, limits: 7, 'date-time': 7, 'file-upload': 4,
			} ) ) {
				await page.goto( base + '&lforms_subtab=' + section, { waitUntil: 'networkidle0' } );
				const state = await page.evaluate( () => {
					const sidebar = document.querySelector( '.logical-forms-settings-sidebar' );
					const panel = document.querySelector( '.logical-forms-settings-content' );
					const control = panel.querySelector( 'input[name^="settings["]' );
					return {
						tabs: Array.from( sidebar.querySelectorAll( 'a' ) ).map( ( node ) => node.textContent.trim() ),
						current: sidebar.querySelector( '[aria-current]' )?.textContent.trim(),
						count: panel.querySelectorAll( 'input[name^="settings["]' ).length,
						panel: getComputedStyle( panel ).backgroundColor,
						fieldWidth: control.getBoundingClientRect().width,
						wrapperWidth: control.parentElement.getBoundingClientRect().width,
						fieldLeft: control.getBoundingClientRect().left,
						saveLeft: panel.querySelector( '.logical-forms-save button' ).getBoundingClientRect().left,
						headingVisible: ! panel.querySelector( 'h2' ).classList.contains( 'screen-reader-text' ),
						overflow: document.documentElement.scrollWidth > innerWidth,
						headings: Array.from( panel.querySelectorAll( 'h2' ) ).map( ( node ) => node.textContent ),
					};
				} );
				const title = { general: 'General', limits: 'Limits', 'date-time': 'Date and Time', 'file-upload': 'File Upload' }[ section ];
				check( state.tabs.join( '|' ) === 'General|Limits|Date and Time|File Upload' && state.current === title, width + 'px ' + section + ': all four tabs and active item' );
				check( state.count === count && state.headings.length === 1 && state.headings[ 0 ] === title, width + 'px ' + section + ': only its controls and one main heading' );
				check( ! state.overflow && Math.abs( state.fieldWidth - state.wrapperWidth ) < 2 && state.panel === 'rgb(255, 255, 255)', width + 'px ' + section + ': fluid controls and matching panel' );
				check( state.headingVisible && Math.abs( state.fieldLeft - state.saveLeft ) < 2, width + 'px ' + section + ': visible heading and control-aligned Save' );
				if ( width === 1920 ) check( Math.abs( state.fieldWidth - 640 ) < 2, section + ': controls retain the 640px cap' );
				if ( section === 'general' ) await page.screenshot( { path: '.cache/global-messages/groups-' + width + '.png', fullPage: true } );
			}
		}

		await page.setJavaScriptEnabled( false );
		await page.goto( base, { waitUntil: 'networkidle0' } );
		check( await page.$eval( '.logical-forms-settings-sidebar [aria-current]', ( node ) => node.textContent.trim() === 'General' ), 'Parent Messages URL opens General without JS' );

		for ( const [ section, key ] of Object.entries( {
			general: 'required', limits: 'min_length', 'date-time': 'date_invalid', 'file-upload': 'upload_failed',
		} ) ) {
			await page.goto( base + '&lforms_subtab=' + section, { waitUntil: 'networkidle0' } );
			await page.$eval( '[name="settings[' + key + ']"]', ( node ) => { node.value = 'Native category save.'; } );
			await Promise.all( [
				page.waitForNavigation( { waitUntil: 'networkidle0' } ),
				page.click( '[data-settings-form] button[type=submit]' ),
			] );
			check( await page.$eval( '[name="settings[' + key + ']"]', ( node ) => node.value === 'Native category save.' ), section + ': native Save remains in its category and persists' );
			await page.$eval( '[name="settings[' + key + ']"]', ( node, value ) => { node.value = value; }, fixture.overrides[ key ] );
			await Promise.all( [
				page.waitForNavigation( { waitUntil: 'networkidle0' } ),
				page.click( '[data-settings-form] button[type=submit]' ),
			] );
		}

		await page.goto( base, { waitUntil: 'networkidle0' } );
		check( await page.$eval( '[name="settings[email_invalid]"]', ( node ) => node.value === 'Global email.' ), 'Native category saves preserve untouched messages' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( '.logical-forms-settings-sidebar a:nth-child(2)' ),
		] );
		check( page.url().includes( 'lforms_subtab=limits' ) && await page.$( '[name="settings[min_length]"]' ), 'Sidebar links navigate without JavaScript' );
		await page.goto( base + '&lforms_subtab=unknown', { waitUntil: 'networkidle0' } );
		check( !( await page.$( '[data-settings-form]' ) ), 'Unknown subtabs cannot render an editable fallback' );
		check( ! errors.length, 'No page JavaScript errors' );
		fs.writeFileSync( '.cache/global-messages/group-browser-checks.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
