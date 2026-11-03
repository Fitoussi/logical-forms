/** Verify that hydration and local edits retain PHP-filtered settings markup. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const output = path.resolve( __dirname, '../../artifacts/compound-settings' );
const checks = [];
const errors = [];

/** Record an acceptance check or stop on its first failure. */
function assert( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

( async () => {
	const browser = await chromium.launch( {
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	} );
	let failure;

	try {
		const page = await browser.newPage( { ignoreHTTPSErrors: true } );
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );

		for ( const [ type, count ] of [
			[ 'name', 3 ],
			[ 'address', 6 ],
		] ) {
			await page.setContent(
				fs.readFileSync( path.join( output, type + '-settings.html' ), 'utf8' )
			);
			await page.addStyleTag( {
				url: 'https://gmwdev.local/wp-content/plugins/logical-forms/build/css/form-builder.min.css',
			} );
			const host = page.locator( `[data-${ type }-inputs-editor]` );
			const binding = host.locator( `[data-${ type }-inputs]` );
			assert(
				( await host.locator( `[data-${ type }-input-setting]` ).count() ) === count * 5,
				type + ' settings exist before any scripts load'
			);
			await binding.evaluate( ( control, kind ) => {
				const inputs = JSON.parse( control.value );
				inputs[ 0 ].label = 'Unsaved input label';
				inputs[ 0 ].placeholder = 'Unsaved placeholder';
				if ( kind === 'name' ) inputs.reverse();
				control.value = JSON.stringify( inputs );
			}, type );
			await page.addScriptTag( {
				url: 'https://gmwdev.local/wp-includes/js/jquery/jquery.min.js',
			} );
			await page.addScriptTag( {
				url: 'https://gmwdev.local/wp-content/plugins/logical-forms/build/js/setting-controls.min.js',
			} );
			const key = type === 'name' ? 'first' : 'line1';
			const row = host.locator( `[data-${ type }-input-row="${ key }"]` );
			assert(
				( await row.locator( 'details' ).count() ) === 0 &&
					( await row
						.locator( `[data-${ type }-input-setting]` )
						.evaluateAll(
							( controls, kind ) =>
								controls
									.map( ( control ) =>
										control.getAttribute( `data-${ kind }-input-setting` )
									)
									.join( ',' ),
							type
						) ) === 'label,placeholder,description,default,required',
				type + ' shows all settings in the requested order without nested Advanced'
			);
			assert(
				( await host
					.locator( `[data-${ type }-input-rows]` )
					.evaluate( ( rows ) => getComputedStyle( rows ).marginTop ) ) === '8px',
				type + ' uses the revised heading-to-list spacing'
			);
			assert(
				( await row
					.locator( ':scope > summary' )
					.evaluate( ( header ) => header.getBoundingClientRect().height ) ) === 28 &&
					( await row
						.locator( ':scope > div' )
						.evaluate( ( content ) => getComputedStyle( content ).paddingTop ) ) ===
						'12px',
				type + ' shares a medium row-header height and space above the first option'
			);
			const placeholder = row.locator( `[data-${ type }-input-setting=placeholder]` );
			assert(
				( await placeholder.inputValue() ) === 'Unsaved placeholder',
				type + ' hydrates the current unsaved configuration'
			);
			assert(
				( await row.locator( `[data-${ type }-input-title]` ).textContent() ) ===
					'Unsaved input label',
				type + ' updates the existing summary title'
			);
			assert(
				await placeholder.evaluate(
					( control ) => !! document.querySelector( `label[for="${ control.id }"]` )
				),
				type + ' uses the shared explicit label association'
			);
			await row.locator( ':scope > summary' ).click();
			await placeholder.evaluate( ( control ) => {
				control.preservationMarker = true;
			} );
			await placeholder.fill( 'Locally edited' );
			const required = row.locator( `[data-${ type }-input-setting=required]` );
			await required.check();
			assert(
				( await row.evaluate( ( element ) => element.open ) ) &&
					( await row.locator( `[data-${ type }-input-setting=default]` ).isVisible() ),
				type + ' edits preserve the open input and directly visible settings'
			);
			const values = JSON.parse( await binding.inputValue() );
			assert(
				values.find( ( input ) => input.key === key ).placeholder === 'Locally edited' &&
					values.find( ( input ) => input.key === key ).required,
				type + ' updates the unchanged native JSON contract'
			);
			assert(
				await placeholder.evaluate( ( control ) => control.preservationMarker === true ),
				type + ' editing retains the original PHP control node'
			);

			if ( type === 'name' ) {
				assert(
					( await host
						.locator( '[data-name-input-row]' )
						.evaluateAll( ( rows ) =>
							rows.map( ( row ) => row.dataset.nameInputRow ).join( ',' )
						) ) === 'last,middle,first',
					'Hydration restores unsaved Name order by moving server rows'
				);
				await row.locator( '[data-name-input-handle]' ).press( 'Alt+ArrowUp' );
				assert(
					( await placeholder.getAttribute( 'data-extension-probe' ) ) === 'retained' &&
						( await host.locator( '[data-extension-output]' ).count() ) === 1,
					'Keyboard reordering retains PHP-filtered attributes and output'
				);
				assert(
					( await row.evaluate( ( element ) => element.open ) ) &&
						( await host.locator( '[data-name-input-feedback]' ).count() ) === 0,
					'Keyboard reordering retains expansion without reorder feedback'
				);
				assert(
					( await host
						.getByText( 'Added by a PHP extension.', { exact: true } )
						.count() ) === 1,
					'The filtered PHP description survives hydration and edits'
				);
			} else {
				assert(
					( await host.locator( '[data-address-input-handle]' ).count() ) === 0,
					'Address retains fixed-order settings'
				);
				const country = host.locator( '[data-address-input-row=country]' );
				await country.locator( ':scope > summary' ).click();
				const select = country.locator( '[data-address-input-setting=default]' );
				assert(
					( await select.locator( 'option' ).count() ) === 3,
					'The effective country catalog comes from PHP'
				);
				await select.selectOption( 'ca' );
				assert(
					JSON.parse( await binding.inputValue() ).find(
						( input ) => input.key === 'country'
					).default === 'ca',
					'Country selection updates locally by stable code'
				);
			}
		}

		assert( errors.length === 0, 'No JavaScript errors during native settings binding' );
	} catch ( error ) {
		failure = error.message;
		console.error( error.stack );
	} finally {
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify( { checks, errors, failure }, null, 2 )
		);
		await browser.close();
	}

	if ( failure ) process.exitCode = 1;
} )();
