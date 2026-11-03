/**
 * Verify localized configuration and independent state across multiple form roots.
 */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/conditions-localized/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];

/**
 * Record one observable acceptance result or fail with its purpose.
 *
 * @param {boolean} valid Whether the behavior passed.
 * @param {string} label Acceptance description.
 * @return {void}
 */
function check( valid, label ) {
	if ( ! valid ) throw new Error( label );
	checks.push( label );
	console.log( 'PASS ' + label );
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
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		const ids = fixture.forms.map( ( form ) => form.id );
		const initial = await page.evaluate( ( ids ) => {
			const forms = Array.from( document.querySelectorAll( 'form.logical-forms' ) );
			const config = window.logicalFormsConditions;
			return {
				count: forms.length,
				keys: Object.keys( config ).map( Number ),
				ready: forms.map( ( form ) => !! form.logicalFormsConditions ),
				assignments: Array.from( document.scripts ).filter(
					( script ) => script.textContent.includes( 'var logicalFormsConditions =' )
				).length,
				bundles: Array.from( document.scripts ).filter(
					( script ) => script.src.includes( '/conditional-logic.min.js' )
				).length,
				markers: forms.slice( 0, 3 ).every(
					( form ) => form.getAttribute( 'data-conditions' ) === ''
				),
				noNextAttribute: ! document.querySelector( '[data-page-next-logic]' ),
				private: ! JSON.stringify( config ).includes( 'private-' ),
				safe: ! window.unexpectedConditionScript,
				different: config[ ids[0] ].fields[2].logic.rules[0].value === 'yes' &&
					config[ ids[1] ].fields[2].logic.rules[0].value === 'go',
			};
		}, ids );
		check( initial.count === 4, 'Three distinct forms and a repeated copy all render' );
		check( initial.keys.length === 2 && ! initial.keys.includes( ids[2] ), 'Only the two conditional form configurations are exported' );
		check( initial.assignments === 1 && initial.bundles === 1, 'One localized map and one evaluator bundle serve every form' );
		check( initial.markers && initial.noNextAttribute, 'DOM attributes contain markers rather than conditional JSON' );
		check( initial.different, 'Later forms do not overwrite earlier forms with matching field IDs' );
		check( initial.ready.join() === 'true,true,true,false', 'Both copies initialize independently; the plain form remains ordinary' );
		check( initial.private && initial.safe, 'Internal data stays private and rule text cannot execute a script' );
		let requests = 0;
		page.on( 'request', () => requests++ );

		/**
		 * Type locally in one actual form and return independent target visibility.
		 *
		 * @param {number} index Form root in page order.
		 * @param {string} value Source text.
		 * @return {Promise<Array<boolean>>} Visibility of each root's second field.
		 */
		async function type( index, value ) {
			return page.evaluate( ( index, value ) => {
				const forms = Array.from( document.querySelectorAll( 'form.logical-forms' ) );
				const input = forms[ index ].querySelector( '[name="logical_forms[fields][1]"]' );
				input.value = value;
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				return forms.map( ( form ) => {
					const field = form.querySelector( '[data-field-id="2"]' );
					return getComputedStyle( field ).display !== 'none';
				} );
			}, index, value );
		}

		check( ( await type( 0, 'yes' ) ).join() === 'true,false,false,true', 'Changing first form reveals only its own target' );
		check( ( await type( 1, 'go' ) ).join() === 'true,true,false,true', 'Second form reads its own rules and values' );
		check( ( await type( 2, 'yes' ) ).join() === 'true,true,true,true', 'Repeated form copy keeps an independent live source' );
		await page.evaluate( () => {
			const input = document.querySelector( 'form.logical-forms [name="logical_forms[fields][2]"]' );
			input.value = 'Clear only this target';
		} );
		check( ( await type( 0, 'no' ) ).join() === 'false,true,true,true', 'Hiding one copy does not hide either other form' );
		check( await page.$eval( 'form.logical-forms [name="logical_forms[fields][2]"]',
			( input ) => input.disabled && input.value === '' ), 'Conditional exclusion still clears and disables its target' );
		check( await page.evaluate( ( id ) => {
			const forms = document.querySelectorAll( 'form.logical-forms' );
			const first = forms[0].logicalFormsConditions;
			const other = forms[2].logicalFormsConditions;
			const unsubscribe = first.addFilter( 'field_visibility', ( visible, field, context ) => {
				field.label = 'instance-owned metadata';
				return context.fieldId === 2 ? false : visible;
			} );
			first.refresh();
			const unchanged = other.getVisibility()[2] &&
				window.logicalFormsConditions[id].fields[1].label !== 'instance-owned metadata';
			unsubscribe();
			return unchanged;
		}, ids[0] ), 'Extension hooks receive detached per-instance metadata' );
		check( await page.evaluate( () => {
			const form = document.querySelector( 'form.logical-forms' );
			const radio = form.querySelector( '[name="logical_forms[fields][5][]"][value="0"]' );
			radio.checked = true;
			radio.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			return form.logicalFormsConditions.matches( {
				enabled: true,
				action: 'show',
				relation: 'all',
				rules: [ { field: 5, input: '', operator: 'is', value: '0' } ],
			} );
		} ), 'Compact Image Choices metadata still matches the zero-valued choice' );
		check( requests === 0, 'Local rule evaluation sends no network requests' );
		check( errors.length === 0, 'Multiple forms initialize without browser errors' );
		fs.writeFileSync( directory + 'browser.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
