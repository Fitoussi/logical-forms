/** Read-only checks for the Tools panel and registered Export child navigation. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( '.cache/entry-csv/fixture.json' ) );
const root = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-tools';
const checks = [];

/** Record assertions without exposing private settings or session tokens. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS: ' + message );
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
		await page.setCookie( ...fixture.cookies );
		for ( const width of [ 1920, 390 ] ) {
			await page.setViewport( { width, height: 1000 } );
			let panelStart;
			for ( const section of [ 'forms', 'entries', 'settings', 'import' ] ) {
				const query = section === 'import' ? '' : '&lforms_tab=export&lforms_subtab=' + section;
				await page.goto( root + query, { waitUntil: 'networkidle0' } );
				const state = await page.evaluate( () => {
					const panel = document.querySelector( '.logical-forms-settings-content' );
					const sidebar = document.querySelector( '.logical-forms-settings-sidebar' );
					const style = getComputedStyle( panel );
					return {
						bodyClass: document.body.classList.contains( 'logical-forms-tools-screen' ),
						canvas: getComputedStyle( document.querySelector( '.logical-forms-app' ) ).backgroundColor,
						panel: style.backgroundColor,
						border: style.borderTopWidth,
						radius: style.borderRadius,
						shadow: style.boxShadow,
						left: panel.getBoundingClientRect().left,
						sidebarLeft: sidebar?.getBoundingClientRect().left,
						labels: sidebar ? Array.from( sidebar.children, ( link ) => link.textContent.trim() ) : [],
						current: sidebar?.querySelector( '[aria-current]' )?.textContent.trim(),
						inlineNav: !!document.querySelector( '.logical-forms-transfer nav' ),
						overflow: document.documentElement.scrollWidth > window.innerWidth,
						forms: !!document.querySelector( 'input[value=export_forms]' ),
						entries: !!document.querySelector( '#logical-forms-export-form' ),
						settings: !!document.querySelector( 'input[value=export_settings]' ),
						import: !!document.querySelector( 'input[type=file][name=configuration]' ),
					};
				} );
				check( state.bodyClass && state.canvas === 'rgb(247, 247, 244)' && state.panel === 'rgb(255, 255, 255)' && state.border === '1px' && state.radius === '5px' && state.shadow === 'none', width + 'px ' + section + ': pale canvas and one white bordered panel' );
				check( !state.overflow && !state.inlineNav && state[section], width + 'px ' + section + ': correct controls, no old inline links or horizontal overflow' );
				if ( section !== 'import' ) {
					const label = section === 'settings' ? 'Site settings' : section[0].toUpperCase() + section.slice(1);
					check( state.labels.join('|') === 'Forms|Entries|Site settings' && state.current === label && [state.forms, state.entries, state.settings].filter(Boolean).length === 1, width + 'px ' + section + ': only selected exporter renders and sidebar identifies it' );
					panelStart = state.left;
					if ( width === 1920 ) check( state.sidebarLeft < state.left, 'Desktop ' + section + ': Export navigation sits left of the panel' );
				} else {
					check( state.labels.length === 0 && state.left === panelStart, width + 'px Import: no empty submenu and panel alignment matches Export' );
				}
				await page.screenshot( { path: '.cache/entry-csv/tools-' + section + '-' + width + '.png', fullPage: true } );
			}
		}
		await page.goto( root + '&lforms_tab=export', { waitUntil: 'networkidle0' } );
		check( await page.$( 'input[value=export_forms]' ), 'Export defaults to Forms through registered navigation' );
		await page.setJavaScriptEnabled( false );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-settings-sidebar a:nth-child(2)' ) ] );
		check( await page.$( '#logical-forms-export-form' ), 'Export sidebar works without JavaScript' );
		await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings&lforms_tab=email', { waitUntil: 'networkidle0' } );
		check( await page.evaluate( () => !document.body.classList.contains( 'logical-forms-tools-screen' ) && getComputedStyle( document.querySelector( '.logical-forms-app' ) ).backgroundColor === 'rgb(247, 247, 244)' ), 'Plugin Settings shares the approved pale working surface without adopting Tools routes' );
		check( errors.length === 0, 'Tools navigation has no JavaScript errors' );
		fs.writeFileSync( '.cache/entry-csv/tools-checks.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
