/**
 * Update Address's fixed rows from local settings and its PHP country catalog.
 *
 * Existing part nodes retain provider attributes. Newly enabled parts start with
 * a native scaffold; the builder makes every resulting control inert afterward.
 *
 * @param {HTMLElement} group Cached Address input group.
 * @param {HTMLElement} preview Owning preview with its existing ID.
 * @param {Object} settings Current draft settings.
 * @param {Object} baseline Settings used to produce the cached PHP markup.
 * @return {void}
 */
export function updateAddressPreview( group, preview, settings, baseline ) {
	const $ = window.jQuery;
	const $group = $( group );
	const countries = JSON.parse( group.dataset.addressCountries );
	const originals = new Map();
	const previous = new Map( ( baseline.inputs || [] ).map( ( input ) => [ input.key, input ] ) );
	const inputs = new Map( settings.inputs.map( ( input ) => [ input.key, input ] ) );
	const rows = [ [ 'line1' ], [ 'line2' ], [ 'city', 'state' ], [ 'postal_code', 'country' ] ];
	const autocomplete = {
		line1: 'address-line1',
		line2: 'address-line2',
		city: 'address-level2',
		state: 'address-level1',
		postal_code: 'postal-code',
		country: 'country',
	};

	for ( const part of $group.find( '[data-address-part]' ) ) {
		originals.set( part.dataset.addressPart, part );
	}

	$group.empty();

	for ( const keys of rows ) {
		const $row = $( '<div>' ).addClass( 'logical-forms-address-row' );

		for ( const key of keys ) {
			const input = inputs.get( key );

			if ( ! input?.enabled ) {
				continue;
			}

			const original = originals.get( key );
			const $part = $( original?.cloneNode( true ) || document.createElement( 'div' ) );
			const $label = $( $part.find( 'label' )[ 0 ] || document.createElement( 'label' ) );
			const country = key === 'country';
			const $control = $(
				$part.find( '[data-address-input]' )[ 0 ] || document.createElement( country ? 'select' : 'input' )
			);
			const id = preview.id + '-' + key;

			$part.addClass( 'logical-forms-address-input' ).attr( 'data-address-part', key );
			$label.attr( 'for', id ).text( input.label );

			if ( input.required ) {
				$label.append( $( '<span>' ).addClass( 'logical-forms-required' ).text( ' *' ) );
			}

			$control.attr( { id, 'data-address-input': key, autocomplete: autocomplete[ key ] } );
			$control.prop( 'required', input.required === true );

			if ( country ) {
				$control.empty().append( $( '<option>' ).val( '' ).text( input.placeholder ) );

				for ( const [ code, label ] of Object.entries( countries ) ) {
					if ( ! settings.allowed_countries.length || settings.allowed_countries.includes( code ) ) {
						$control.append( $( '<option>' ).val( code ).text( label ) );
					}
				}

				$control.val( input.default );
				$control.attr( 'data-choice-enhanced', settings.enhanced_country ? 'true' : null );
			} else {
				$control.attr( { type: 'text', maxlength: 255 } );

				if ( ! original || input.placeholder !== previous.get( key )?.placeholder ) {
					$control.prop( 'placeholder', input.placeholder );
				}

				if ( ! original || input.default !== previous.get( key )?.default ) {
					$control.val( input.default );
				}
			}

			$part.empty().append( $label, $control );

			if ( input.description ) {
				$part.append(
					$( '<div>' )
						.addClass( 'logical-forms-input-description' )
						.attr( 'id', id + '-description' )
						.text( input.description )
				);
			}

			$row.append( $part );
		}

		$group.append( $row );
	}
}
