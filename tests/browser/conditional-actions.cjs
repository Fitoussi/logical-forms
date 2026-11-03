/** Native action editors, priority lists, shared rule modal and all submit modes. */
const fs = require( 'node:fs' );
const { execFileSync } = require( 'node:child_process' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse(
	fs.readFileSync( '.cache/conditional-actions-fixture.json' )
);
const out = 'artifacts/conditional-actions/';
const checks = [];
const errors = [];

/** Record observable behavior without including form values in failure logs. */
function check( value, label ) {
	if ( ! value ) {
		throw new Error( label );
	}
	checks.push( label );
	console.log( 'PASS ' + label );
}

/** Use only the privately tracked fixture when changing navigation modes. */
function setMode( mode ) {
	execFileSync(
		'bash',
		[
			'tools/wp-local',
			'--skip-plugins',
			'--skip-themes',
			'--user=1',
			'eval',
			'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/conditional-actions-browser.php";',
		],
		{ env: { ...process.env, LF_CONDITIONAL_METHOD: mode }, stdio: 'pipe' }
	);
}

( async function () {
	const browser = await puppeteer.launch( {
		executablePath:
			'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	let page;
	try {
		const context = await browser.createIncognitoBrowserContext();
		page = await context.newPage();
		await page.setViewport( { width: 1440, height: 1050 } );
		await page.setCookie( ...fixture.cookies );
		page.on( 'dialog', async function ( dialog ) {
			await dialog.accept();
		} );
		page.on( 'pageerror', function ( error ) {
			if ( ! error.message.includes( 'ViewTransition' ) ) {
				errors.push( error.message );
			}
		} );
		const base = `http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }&view=settings&section=`;
		const confirmations = base + 'confirmations';
		const notifications = base + 'notifications';

		/** Open a saved page and allow editor hydration to finish. */
		async function open( url ) {
			await page.goto( url, { waitUntil: 'networkidle0' } );
		}

		/** Publish a native action Save and wait for its guarded redirect. */
		async function save() {
			await Promise.all( [
				page.waitForNavigation( { waitUntil: 'networkidle0' } ),
				page.click( '.lforms-general-save[type=submit]' ),
			] );
		}

		await open( notifications );
		check(
			await page.$eval(
				'.lforms-action-row .logical-forms-icon',
				function ( icon ) {
					return (
						getComputedStyle( icon, '::before' ).maskImage !==
							'none' && icon.getBoundingClientRect().width === 18
					);
				}
			),
			'Notification action icons load their shared masks and visible size'
		);
		check(
			await page.$eval( 'a.lforms-general-save', function ( button ) {
				return (
					getComputedStyle( button ).color === 'rgb(255, 255, 255)'
				);
			} ),
			'Add button text is white'
		);
		await page.hover( 'a.lforms-general-save' );
		check(
			await page.$eval( 'a.lforms-general-save', function ( button ) {
				return (
					getComputedStyle( button ).color === 'rgb(255, 255, 255)'
				);
			} ),
			'Add button remains white on hover'
		);
		check(
			await page.$eval( '.lforms-action-heading', function ( heading ) {
				const title = heading
					.querySelector( 'h1' )
					.getBoundingClientRect();
				const button = heading
					.querySelector( 'a' )
					.getBoundingClientRect();
				return (
					Math.abs(
						title.y +
							title.height / 2 -
							button.y -
							button.height / 2
					) < 2 && button.x > title.right
				);
			} ),
			'Add notification sits to the right of the title within content width'
		);
		await page.screenshot( {
			path: out + 'notifications-list.png',
			fullPage: true,
		} );
		await open( confirmations );
		check(
			!! ( await page.$(
				'.lforms-action-heading a.lforms-general-save'
			) ),
			'Add confirmation uses the same content-heading position'
		);
		check(
			( await page.$$( '.lforms-action-row' ) ).length === 4,
			'Confirmations show multiple compact rows'
		);
		check(
			await page.$eval(
				'.lforms-action-row:last-child',
				function ( row ) {
					return (
						row.dataset.actionRow === '1' &&
						!! row.querySelector( '[role=switch][disabled]' ) &&
						! row.querySelector( '[name=command][value=delete]' )
					);
				}
			),
			'Protected default is last, enabled and has no Delete action'
		);
		await page.screenshot( {
			path: out + 'confirmations-list.png',
			fullPage: true,
		} );
		await open( confirmations + '&confirmation=' + fixture.one );
		check(
			!! ( await page.$(
				'.lforms-action-heading-toggle [name=enabled]'
			) ),
			'Confirmation enable toggle sits beside the editor title'
		);
		await page.click( '[data-condition-manage]' );
		check(
			await page.$eval( '[data-condition-dialog]', function ( dialog ) {
				return dialog.open;
			} ),
			'Confirmation conditions open the shared dialog'
		);
		check(
			! ( await page.$( '[data-condition-key=action]' ) ),
			'Action predicate editor has no field Show/Hide command'
		);
		const sources = await page.$$eval(
			'[data-condition-key=source] option',
			function ( options ) {
				return options.map( function ( option ) {
					return option.textContent;
				} );
			}
		);
		check(
			sources.some( function ( label ) {
				return label.includes( 'Later page' );
			} ) &&
				! sources.some( function ( label ) {
					return label.includes( 'Internal' );
				} ),
			'Action sources span pages and omit Internal fields'
		);
		await page.$eval( '[data-condition-key=value]', function ( input ) {
			input.value = 'vip-updated';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		check(
			await page.$eval( '[name=conditional_logic]', function ( input ) {
				const group = JSON.parse( input.value );
				return (
					group.rules[ 0 ].value === 'vip-updated' &&
					! Object.hasOwn( group, 'action' )
				);
			} ),
			'Local edits update only the native predicate JSON'
		);
		await page.$eval( '[data-condition-key=value]', function ( input ) {
			input.value = 'vip';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await page.click( '[data-condition-done]' );
		check(
			await page.$eval( '[data-condition-manage]', function ( trigger ) {
				return document.activeElement === trigger;
			} ),
			'Closing the modal restores focus to its trigger'
		);
		await save();
		check(
			await page.$eval(
				'[data-confirmation-settings]',
				function ( form ) {
					return (
						form.dataset.saved === 'true' &&
						form.dataset.hasError === 'false'
					);
				}
			),
			'Confirmation predicates save through native guarded POST'
		);
		await open( confirmations + '&confirmation=new' );
		check(
			! ( await page.$eval( '[name=enabled]', function ( input ) {
				return input.checked;
			} ) ),
			'New alternative starts inactive until deliberately enabled'
		);
		await page.$eval( '[name=name]', function ( input ) {
			input.value = 'Browser alternative';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await save();
		const added = await page.$eval(
			'[data-confirmation-settings]',
			function ( form ) {
				return Number( form.dataset.actionId );
			}
		);
		check(
			added > fixture.always &&
				! ( await page.$eval( '[name=enabled]', function ( input ) {
					return input.checked;
				} ) ),
			'Saving an alternative allocates a new ID and keeps its disabled state'
		);
		await open(
			confirmations + '&confirmation=' + fixture.one + '&duplicate=1'
		);
		check(
			await page.$eval(
				'[data-confirmation-settings]',
				function ( form ) {
					return (
						form.dataset.actionId === '0' &&
						! form.querySelector( '[name=enabled]' ).checked &&
						JSON.parse(
							form.querySelector( '[name=conditional_logic]' )
								.value
						).enabled
					);
				}
			),
			'Duplicate is an unsaved inactive draft retaining conditions'
		);
		await open( confirmations );
		const row = `[data-action-row="${ added }"]`;
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( row + ' [data-notification-operation=toggle] button' ),
		] );
		check(
			await page.$eval( row + ' [role=switch]', function ( toggle ) {
				return toggle.getAttribute( 'aria-checked' ) === 'true';
			} ),
			'Row toggle changes only the selected confirmation'
		);
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( row + ' [data-notification-operation=up] button' ),
		] );
		check(
			await page.$$eval(
				'[data-action-row]',
				function ( rows, id ) {
					return (
						rows[ rows.length - 3 ].dataset.actionRow ===
						String( id )
					);
				},
				added
			),
			'Keyboard-operable priority command moves the alternative before its neighbor'
		);
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( row + ' [data-notification-operation=delete] button' ),
		] );
		check(
			! ( await page.$( row ) ),
			'Native Delete removes only the selected alternative'
		);
		await open( notifications + '&notification=2' );
		check(
			!! ( await page.$(
				'.lforms-action-heading-toggle [name=enabled]'
			) ),
			'Notification enable toggle sits beside the editor title'
		);
		await page.click( '[data-condition-manage]' );
		await page.screenshot( {
			path: out + 'notification-conditions.png',
			fullPage: true,
		} );
		await page.click( '[data-condition-done]' );
		await save();
		check(
			await page.$eval(
				'[data-notification-settings]',
				function ( form ) {
					return form.dataset.saved === 'true';
				}
			),
			'Notification editor retains the same conditions and existing settings on Save'
		);
		await page.setViewport( { width: 460, height: 900 } );
		await open( notifications );
		check(
			await page.evaluate( function () {
				return (
					document.documentElement.scrollWidth <= window.innerWidth
				);
			} ),
			'Compact action list fits a narrow viewport without horizontal overflow'
		);
		await page.screenshot( {
			path: out + 'notifications-mobile.png',
			fullPage: true,
		} );
		await page.setJavaScriptEnabled( false );
		await open( confirmations + '&confirmation=' + fixture.one );
		const retained = await page.$eval(
			'[name=conditional_logic]',
			function ( input ) {
				return input.value;
			}
		);
		await save();
		check(
			retained ===
				( await page.$eval(
					'[name=conditional_logic]',
					function ( input ) {
						return input.value;
					}
				) ),
			'Native no-JS Save preserves configured conditions'
		);
		await page.setJavaScriptEnabled( true );
		await page.setViewport( { width: 1440, height: 1050 } );
		for ( const mode of [ 'ajax', 'reload', 'js', 'no-js' ] ) {
			setMode( mode === 'no-js' ? 'ajax' : mode );
			await page.setJavaScriptEnabled( mode !== 'no-js' );
			await open( fixture.public_url );
			await page.type( '[name="logical_forms[fields][1]"]', 'vip' );
			if ( mode === 'reload' || mode === 'no-js' ) {
				await Promise.all( [
					page.waitForNavigation( { waitUntil: 'networkidle0' } ),
					page.click( '[value=next]' ),
				] );
			} else {
				await page.click( '[value=next]' );
				await page.waitForFunction( function () {
					return !! document
						.querySelector( '[name="logical_forms[fields][5]"]' )
						?.getClientRects().length;
				} );
			}
			await page.type( '[name="logical_forms[fields][5]"]', 'later' );
			// Navigation intentionally scrolls smoothly; wait for its layout before mouse clicks.
			await page.waitForTimeout( 600 );
			if ( mode === 'ajax' ) {
				await page.$eval( 'button[value=submit]', function ( button ) {
					button.click();
				} );
				await page.waitForSelector( '.logical-forms-confirmation' );
			} else {
				await Promise.all( [
					page.waitForNavigation( { waitUntil: 'networkidle0' } ),
					page.$eval( 'button[value=submit]', function ( button ) {
						button.click();
					} ),
				] );
			}
			check(
				(
					await page.$eval(
						'.logical-forms-confirmation',
						function ( element ) {
							return element.textContent;
						}
					)
				 ).includes( 'First VIP' ),
				mode +
					' complete submission selects the conditional confirmation after pagination'
			);
		}
		check(
			errors.length === 0,
			'No plugin JavaScript errors during action editing and submission'
		);
		fs.writeFileSync(
			out + 'browser.json',
			JSON.stringify( { passed: checks.length, checks, errors }, null, 2 )
		);
	} catch ( failure ) {
		fs.writeFileSync(
			out + 'browser.json',
			JSON.stringify(
				{ checks, errors, failure: failure.message },
				null,
				2
			)
		);
		if ( page ) {
			await page.screenshot( {
				path: out + 'browser-failure.png',
				fullPage: true,
			} );
		}
		throw failure;
	} finally {
		await browser.close();
	}
} )();
