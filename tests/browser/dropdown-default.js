/** Run native dropdown lifecycle checks on PHP-generated markup in a real browser. */
( async () => {
	const fixtures = JSON.parse( document.querySelector( '#fixtures' ).textContent );
	const output = document.querySelector( '#results' );
	const checks = [];

	/** Record an observable browser result and stop on a regression. */
	function check( actual, expected, message ) {
		if ( actual !== expected ) {
			throw new Error( message + ': expected ' + JSON.stringify( expected ) + ', received ' + JSON.stringify( actual ) );
		}

		checks.push( message );
	}

	/** Wait for the existing deferred reset synchronization. */
	function settle() {
		return new Promise( ( resolve ) => setTimeout( resolve, 30 ) );
	}

	try {
		for ( const form of document.querySelectorAll( 'form[data-fixture]' ) ) {
			const key = form.dataset.fixture;
			const fixture = fixtures[ key ];
			const select = form.querySelector( 'select' );
			check( select.value, fixture.expected, key + ': native initial value' );
			check( new FormData( form ).get( select.name ), fixture.expected, key + ': real choice submitted without JavaScript enhancement' );
		}

		// Load exactly the production entry points, after checking their native fallback.
		for ( const name of [ 'frontend', 'choice-select' ] ) {
			await new Promise( ( resolve, reject ) => {
				const script = document.createElement( 'script' );
				script.src = './' + name + '.min.js';
				script.onload = resolve;
				script.onerror = reject;
				document.body.append( script );
			} );
		}

		for ( const form of document.querySelectorAll( 'form[data-fixture]' ) ) {
			const key = form.dataset.fixture;
			const fixture = fixtures[ key ];
			const select = form.querySelector( 'select' );
			check( select.value, fixture.expected, key + ': progressive initial value' );

			if ( select.tomselect ) {
				check( select.tomselect.getValue(), fixture.expected, key + ': enhanced initial value' );
				select.tomselect.setValue( 'second' );
			} else {
				select.value = 'second';
				select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}

			form.reset();
			await settle();
			check( select.value, fixture.expected, key + ': native reset' );

			if ( select.tomselect ) {
				check( select.tomselect.getValue(), fixture.expected, key + ': enhanced reset' );
			}

			form.querySelector( '[data-clear-choice]' ).click();
			check( select.value, '', key + ': optional clear selection' );
			check( form.querySelector( '[data-clear-choice]' ).hidden, true, key + ': clear control hides after clearing' );
			form.reset();
			await settle();
			check( select.value, fixture.expected, key + ': reset after clearing' );
		}

		window.logicalFormsConditions = { dropdown: { fields: fixtures.conditions, order: [ 1, 2, 3 ] } };
		await new Promise( ( resolve, reject ) => {
			const script = document.createElement( 'script' );
			script.src = './conditional-logic.min.js';
			script.onload = resolve;
			script.onerror = reject;
			document.body.append( script );
		} );
		const conditionalForm = document.querySelector( '#conditional-form' );
		const source = conditionalForm.querySelector( '[data-field-id="1"] select' );
		const dependent = conditionalForm.querySelector( '[data-field-id="3"]' );
		const dependentSelect = dependent.querySelector( 'select' );
		check( dependent.classList.contains( 'logical-forms-condition-hidden' ), false, 'Initial conditional visibility agrees with PHP first choice' );
		source.value = 'second';
		source.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		check( dependent.classList.contains( 'logical-forms-condition-hidden' ), true, 'Changing the source hides its dependent dropdown' );
		check( dependentSelect.value, '', 'Hiding clears a dropdown with no placeholder' );
		check( dependentSelect.tomselect.getValue(), '', 'Enhanced hidden dropdown agrees with its cleared native value' );
		source.value = '0';
		source.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		check( dependent.classList.contains( 'logical-forms-condition-hidden' ), false, 'Returning to first choice reveals its dependent dropdown' );
		check( dependentSelect.value, '', 'Revealing does not silently restore a cleared choice' );
		conditionalForm.reset();
		await settle();
		check( dependentSelect.value, '0', 'Explicit form reset restores the dependent dropdown initial choice' );
		check( dependentSelect.tomselect.getValue(), '0', 'Enhanced reset restores the same dependent choice' );

		output.textContent = JSON.stringify( { passed: true, count: checks.length, checks }, null, 2 );
	} catch ( error ) {
		output.textContent = JSON.stringify( { passed: false, count: checks.length, error: error.message, checks }, null, 2 );
	}
} )();
