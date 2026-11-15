<?php
/**
 * Exercise the public field-instance facade against real versioned form records.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Tests\SettingDeclarations;
use LogicalForms\Forms\Definition;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

global $wpdb;
$checks       = [];
$ids          = [];
$user         = get_current_user_id();
$assert       = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$failed       = static function ( $result, int $status ): bool {
	return is_wp_error( $result ) && $status === ( $result->get_error_data()['status'] ?? null );
};
$create       = static function () use ( &$ids ) {
	$form = API::create_form(
		[
			'title'      => 'LForms field-instance QA ' . wp_generate_uuid4(),
			'definition' => [
				'fields'   => [
					1 => [
						'type'     => 'email',
						'settings' => [
							'label'       => 'Contact email',
							'help'        => 'Kept help',
							'required'    => true,
							'placeholder' => 'contact@example.test',
						],
					],
					2 => [
						'type' => 'text',
					],
				],
				'layout'   => [
					'rows' => [
						[
							'id'     => 'r_email',
							'fields' => [
								1,
							],
						],
						[
							'id'     => 'r_text',
							'fields' => [
								2,
							],
						],
					],
				],
				'settings' => [
					'submit_label' => 'Send enquiry',
				],
			],
		]
	);

	if ( is_wp_error( $form ) ) {
		throw new RuntimeException( 'Fixture creation failed: ' . $form->get_error_message() );
	}

	$ids[] = $form['id'];
	return $form;
};
$filter       = null;
$write_filter = null;
$hook         = null;
$deny         = null;
$report       = [
	'failure' => null,
];

try {
	$form  = $create();
	$id    = $form['id'];
	$status = $form['status'];
	$other = $create();
	$assert( API::get_field( $id, 1 ) === $form['definition']['fields'][1], 'Getter returns the exact stored field configuration' );
	$copy                      = API::get_field( $id, 1 );
	$copy['settings']['label'] = 'Local copy';
	$assert( $form == API::get_form( $id ), 'Reading and changing a returned copy never writes or increments a version' );
	$assert( $failed( API::get_field( $id, 99999 ), 404 ), 'Unknown field returns not found' );
	$assert( $failed( API::get_field( $id, 'F_EMAIL' ), 400 ) && $failed( API::get_field( $id, ' f_email' ), 400 ), 'Invalid identities are rejected instead of renamed' );
	$assert( $failed( API::get_field( 0, 1 ), 404 ), 'Getter propagates missing form errors' );

	$added = API::add_field(
		$id,
		[
			'type' => 'email',
		],
		[],
		$form['version']
	);
	$assert( ! is_wp_error( $added ), 'Empty placement appends a bottom row' );
	$key           = $added['field_id'];
	$form          = $added['form'];
	$allowed_keys = [
		1,
		2,
	];

	$assert(
		\LogicalForms\Forms\FieldIds::valid( $key ) && ! in_array( $key, $allowed_keys, true ) && count( $form['definition']['fields'] ) === 3,
		'Add returns a new stable field key and complete saved form'
	);
	$assert(
		$form['definition']['layout']['rows'][2]['fields'] === [
			$key,
		] && 2 === $form['version'],
		'Add stores its layout and increments the held form version once'
	);
	$assert( false === API::get_field( $id, $key )['settings']['required'], 'New fields receive the normal provider defaults' );
	$assert( $failed( API::get_field( $other['id'], $key ), 404 ), 'A field identity from another form is not resolved globally' );
	$assert( $form['definition']['layout']['rows'][0]['id'] === 'r_email' && $form['definition']['layout']['rows'][1]['id'] === 'r_text', 'Adding retains existing row identities and order' );
	$assert( 'Send enquiry' === $form['definition']['settings']['submit_label'] && $status === $form['status'], 'Field mutations preserve form-level settings and metadata' );

	$before = API::add_field(
		$id,
		[
			'type'     => 'acme_reference',
			'settings' => [
				'prefix' => 'TICKET-',
			],
		],
		[
			'kind'   => 'row',
			'before' => 'r_email',
		],
		$form['version']
	);
	$assert(
		! is_wp_error( $before ) && $before['form']['definition']['layout']['rows'][0]['fields'] === [
			$before['field_id'],
		],
		'Explicit row/before inserts above the target row'
	);
	$form = $before['form'];
	$ref  = $before['field_id'];
	$assert( API::get_field( $id, $ref )['settings']['prefix'] === 'TICKET-', 'External provider settings use the same preparation pipeline' );
	$left = API::add_field(
		$id,
		[
			'type' => 'text',
		],
		[
			'kind'  => 'beside',
			'field' => 1,
			'side'  => 'left',
		],
		$form['version']
	);
	$assert(
		! is_wp_error( $left ) && $left['form']['definition']['layout']['rows'][1]['fields'] === [
			$left['field_id'],
			1,
		],
		'Beside/left inserts in the existing row'
	);
	$form  = $left['form'];
	$right = API::add_field(
		$id,
		[
			'type' => 'text',
		],
		[
			'kind'  => 'beside',
			'field' => 1,
			'side'  => 'right',
		],
		$form['version']
	);
	$assert(
		! is_wp_error( $right ) && $right['form']['definition']['layout']['rows'][1]['fields'] === [
			$left['field_id'],
			1,
			$right['field_id'],
		],
		'Beside/right inserts at the shared gap without replacing neighbors'
	);
	$form   = $right['form'];
	$fourth = API::add_field(
		$id,
		[
			'type' => 'text',
		],
		[
			'kind'  => 'beside',
			'field' => 1,
			'side'  => 'right',
		],
		$form['version']
	);
	$assert( ! is_wp_error( $fourth ) && count( $fourth['form']['definition']['layout']['rows'][1]['fields'] ) === 4, 'Explicit insertion supports four fields per row' );
	$form = $fourth['form'];
	$assert(
		$failed(
			API::add_field(
				$id,
				[
					'type' => 'text',
				],
				[
					'kind'  => 'beside',
					'field' => 1,
					'side'  => 'right',
				],
				$form['version']
			),
			400
		) && $form == API::get_form( $id ),
		'Fifth-field rejection retains the complete record without orphan definitions'
	);

	$placements = [
		[
			'kind' => 'row',
		],
		[
			'kind'   => 'row',
			'before' => 'absent',
		],
		[
			'kind'   => 'row',
			'before' => null,
			'extra'  => true,
		],
		[
			'kind'   => 'row',
			'before' => [],
		],
		[
			'kind'  => 'beside',
			'field' => 'missing',
			'side'  => 'right',
		],
		[
			'kind'  => 'beside',
			'field' => $key,
			'side'  => 'above',
		],
		[
			'kind'  => 'beside',
			'field' => $key,
			'side'  => 'right',
			'extra' => true,
		],
		[
			'kind' => 'unknown',
		],
		[
			'kind' => null,
		],
	];

	foreach ( $placements as $placement ) {
		$assert(
			$failed(
				API::add_field(
					$id,
					[
						'type' => 'text',
					],
					$placement,
					$form['version']
				),
				400
			) && $form == API::get_form( $id ),
			'Malformed or missing placement target never changes storage'
		);
	}

	$patched = API::update_field(
		$id,
		1,
		[
			'settings' => [
				'label'    => 'Reply email',
				'required' => false,
			],
		],
		$form['version']
	);
	$assert( ! is_wp_error( $patched ) && $patched['field_id'] === 1, 'Update returns the affected identity with the saved form' );
	$previous = $form;
	$form     = $patched['form'];
	$settings = $form['definition']['fields'][1]['settings'];
	$assert( $settings['label'] === 'Reply email' && false === $settings['required'] && 'Kept help' === $settings['help'] && 'contact@example.test' === $settings['placeholder'], 'Partial settings patches preserve unspecified options and native false' );
	$assert( $previous['definition']['layout'] === $form['definition']['layout'] && $previous['definition']['fields'][ $ref ] === $form['definition']['fields'][ $ref ], 'Update leaves layout and other field configurations unchanged' );
	$assert(
		API::update_field( $id, 1, [], $form['version'] )['form'] == $form && API::update_field(
			$id,
			1,
			[
				'settings' => [],
			],
			$form['version']
		)['form'] == $form,
		'No-op and empty settings patches retain the version and timestamps'
	);

	$changes_2 = [
		[
			'settings' => null,
		],
		[
			'settings' => 'text',
		],
		[
			'settings' => [
				'required' => '1',
			],
		],
		[
			'settings' => [
				'label' => [],
			],
		],
		[
			'settings' => [
				'unknown' => true,
			],
		],
		[
			'unknown' => true,
		],
		[
			'key' => 'replacement',
		],
		[
			'type' => 'missing_provider',
		],
		[
			'visible_when' => null,
		],
		[
			'visible_when' => [
				[
					'rule' => true,
				],
			],
		],
	];

	foreach ( $changes_2 as $changes ) {
		$assert( $failed( API::update_field( $id, 1, $changes, $form['version'] ), 400 ) && $form == API::get_form( $id ), 'Invalid field patches use shared validation and preserve the whole saved form' );
	}

	$invalid = API::update_field(
		$id,
		1,
		[
			'settings' => [
				'label' => str_repeat( 'x', 256 ),
			],
		],
		$form['version']
	);
	$assert( isset( $invalid->get_error_data()['fields'][1]['settings']['label'] ), 'Option errors retain field and setting identities' );
	$assert(
		$failed(
			API::add_field(
				$id,
				[
					'type' => 'missing_provider',
				],
				[],
				$form['version']
			),
			400
		) && $form == API::get_form( $id ),
		'Unavailable providers cannot create a stored instance'
	);
	$assert( $failed( API::update_field( $id, 99999, [], $form['version'] ), 404 ) && $failed( API::delete_field( $id, 99999, $form['version'] ), 404 ), 'Update and delete of missing instances return not found' );
	$assert( $failed( API::update_field( $id, 'F_EMAIL', [], $form['version'] ), 400 ) && $failed( API::delete_field( $id, ' f_email', $form['version'] ), 400 ), 'Mutations never sanitize another field identity into a match' );
	$stale = $form['version'] - 1;
	$assert(
		$failed(
			API::add_field(
				$id,
				[
					'type' => 'text',
				],
				[],
				$stale
			),
			409
		) && $failed(
			API::update_field(
				$id,
				1,
				[
					'settings' => [
						'label' => 'Stale',
					],
				],
				$stale
			),
			409
		) && $failed(
			API::delete_field(
				$id,
				1,
				$stale
			),
			409
		) && $form == API::get_form( $id ),
		'All field mutations reject stale form versions'
	);
	$assert( $failed( API::delete_field( $id, 99999, $stale ), 409 ), 'Held-version conflict is checked before editing a newer definition' );

	$deleted = API::delete_field( $id, $fourth['field_id'], $form['version'] );
	$assert( ! is_wp_error( $deleted ) && $deleted['field_id'] === $fourth['field_id'] && ! isset( $deleted['form']['definition']['fields'][ $fourth['field_id'] ] ), 'Delete removes the definition and returns its requested identity' );
	$form = $deleted['form'];
	$assert( 'r_email' === $form['definition']['layout']['rows'][1]['id'] && count( $form['definition']['layout']['rows'][1]['fields'] ) === 3, 'Delete from a shared row retains its identity and compacts field references' );
	$deleted = API::delete_field( $id, $ref, $form['version'] );
	$form    = $deleted['form'];
	$assert( 'r_email' === $form['definition']['layout']['rows'][0]['id'] && count( $form['definition']['layout']['rows'] ) === 3, 'Delete of the only row field removes that empty row and retains other rows' );

	$called = false;
	$hook   = static function ( $saved, $previous ) use ( &$called, $id ) {
		$called = $saved['id'] === $id && $saved['version'] === $previous['version'] + 1;
	};
	add_action( 'logical_forms_form_updated', $hook, 10, 2 );
	$patched = API::update_field(
		$id,
		1,
		[
			'settings' => [
				'label' => 'Hooked email',
			],
		],
		$form['version']
	);
	$form    = $patched['form'];
	remove_action( 'logical_forms_form_updated', $hook );
	$assert( $called, 'Field writes emit the existing form-updated hook after commit' );
	$filter = static function ( $candidate ) {
		$candidate['definition']['fields'][1]['settings']['label'] = 'Filtered email';
		return $candidate;
	};
	add_filter( 'logical_forms_form_before_save', $filter );
	$patched = API::update_field(
		$id,
		1,
		[
			'settings' => [
				'help' => 'Filtered help',
			],
		],
		$form['version']
	);
	remove_filter( 'logical_forms_form_before_save', $filter );
	$form = $patched['form'];
	$assert( 'Filtered email' === $form['definition']['fields'][1]['settings']['label'] && 'Filtered help' === $form['definition']['fields'][1]['settings']['help'], 'Existing pre-save filters apply and the mutation returns canonical saved values' );
	$filter = static function ( $candidate ) {
		$candidate['definition']['layout']['rows'][0]['fields'][] = 'missing';
		return $candidate;
	};
	add_filter( 'logical_forms_form_before_save', $filter );
	$invalid = API::delete_field( $id, $key, $form['version'] );
	remove_filter( 'logical_forms_form_before_save', $filter );
	$assert( $failed( $invalid, 400 ) && $form == API::get_form( $id ), 'Invalid filter output is revalidated before a field write' );

	// Simulate another editor committing between the helper's read and SQL write.
	$table        = Installer::table();
	$race_version = $form['version'];
	$filter       = static function ( $candidate, $previous ) use ( $id, $table, $race_version, $wpdb ) {
		if ( $previous['id'] === $id ) {
			$wpdb->update(
				$table,
				[
					'version' => $race_version + 1,
					'title'   => 'LForms field-instance QA concurrent winner',
				],
				[
					'id' => $id,
				]
			);
		}

		return $candidate;
	};
	add_filter( 'logical_forms_form_before_save', $filter, 10, 2 );
	$race = API::delete_field( $id, $key, $race_version );
	remove_filter( 'logical_forms_form_before_save', $filter );
	$winner = API::get_form( $id );
	$assert( $failed( $race, 409 ) && 'LForms field-instance QA concurrent winner' === $winner['title'] && $winner['definition'] === $form['definition'], 'The final conditional write rejects a race after the helper read and preserves the winner' );
	$form = $winner;

	// Force actual failed SQL only for this test record; no table/schema mutation.
	$write_filter    = static function ( $sql ) use ( $table, $id ) {
		return str_starts_with( $sql, "UPDATE `$table` SET title=" ) && str_contains( $sql, 'id=' . $id . ' AND version=' ) ? str_replace( 'SET title=', 'SET missing_test_column=', $sql ) : $sql;
	};
	$old_suppression = $wpdb->suppress_errors( true );
	add_filter( 'query', $write_filter );
	$failure = API::update_field(
		$id,
		1,
		[
			'settings' => [
				'label' => 'Failed write',
			],
		],
		$form['version']
	);
	remove_filter( 'query', $write_filter );
	$wpdb->suppress_errors( $old_suppression );
	$assert( $failed( $failure, 503 ) && $form == API::get_form( $id ), 'Failed SQL leaves the full definition, layout and edit version unchanged' );

	$missing                           = $form['definition'];
	$missing['fields'][ $key ]['type'] = 'missing_provider';
	$wpdb->update(
		$table,
		[
			'definition' => Definition::json( $missing ),
		],
		[
			'id' => $id,
		]
	);
	$assert( 'missing_provider' === API::get_field( $id, $key )['type'], 'Getter retains an unavailable provider configuration without invoking it' );
	$assert(
		$failed(
			API::update_field(
				$id,
				$key,
				[
					'settings' => [
						'label' => 'Absent',
					],
				],
				$form['version']
			),
			400
		),
		'An unavailable provider cannot silently accept settings changes'
	);
	$deleted = API::delete_field( $id, $key, $form['version'] );
	$assert( ! is_wp_error( $deleted ) && ! isset( $deleted['form']['definition']['fields'][ $key ] ), 'Explicit deletion can remove an unavailable provider instance' );
	$form                         = $deleted['form'];
	$missing                      = $form['definition'];
	$missing['fields'][2]['type'] = 'missing_provider';
	$wpdb->update(
		$table,
		[
			'definition' => Definition::json( $missing ),
		],
		[
			'id' => $id,
		]
	);
	$edited = API::update_field( $id, 1, [ 'settings' => [ 'label' => 'Edited with an inactive provider' ] ], $form['version'] );
	$assert(
		! is_wp_error( $edited ) && $missing['fields'][2] === $edited['form']['definition']['fields'][2] && 'Edited with an inactive provider' === $edited['form']['definition']['fields'][1]['settings']['label'],
		'Editing another field retains the complete unavailable configuration'
	);
	$assert(
		$failed( API::update_field( $id, 1, [ 'settings' => [ 'required' => 'wrong' ] ], $edited['form']['version'] ), 400 ) && $edited['form'] === API::get_form( $id ),
		'An unavailable field does not bypass validation of an edited field'
	);
	$layout = $edited['form']['definition']['layout'];
	$layout['rows'] = [
		[
			'id'     => 'r_combined',
			'fields' => [ 1, 2 ],
			'spans'  => [
				1 => 6,
				2 => 6,
			],
		],
	];

	$assert(
		$failed( API::update_form( $id, [ 'definition' => array_replace( $edited['form']['definition'], [ 'layout' => $layout ] ) ], $edited['form']['version'] ), 400 )
		&& $edited['form'] === API::get_form( $id ),
		'An unavailable full-width field cannot be shrunk into a shared row'
	);
	$form    = $edited['form'];
	$deleted = API::delete_field( $id, 1, $form['version'] );
	$assert( ! is_wp_error( $deleted ) && ! isset( $deleted['form']['definition']['fields'][1] ) && $missing['fields'][2] === $deleted['form']['definition']['fields'][2], 'Deleting another field retains the unavailable configuration' );
	$form = $deleted['form'];

	foreach ( array_keys( $form['definition']['fields'] ) as $field_key ) {
		$form = API::delete_field( $id, $field_key, $form['version'] )['form'];
	}

	$assert( [] === $form['definition']['fields'] && [] === $form['definition']['layout']['rows'] && 'Send enquiry' === $form['definition']['settings']['submit_label'], 'Deleting the last fields leaves a valid empty definition with form settings retained' );
	$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', $table, $id ) );
	$assert( is_object( json_decode( $raw )->fields ), 'The final empty field map retains JSON object semantics' );
	wp_set_current_user( 0 );
	$assert(
		$failed(
			API::add_field(
				$id,
				[
					'type' => 'text',
				],
				[],
				$form['version']
			),
			403
		) && $failed(
			API::update_field(
				$id,
				1,
				[],
				$form['version']
			),
			403
		) && $failed(
			API::delete_field(
				$id,
				1,
				$form['version']
			),
			403
		),
		'Field mutations still require form management capability'
	);
	$assert( $failed( API::get_field( $id, 1 ), 404 ), 'Anonymous PHP can check for a missing field' );
	wp_set_current_user( $user );
	$deny = static function ( $allcaps ) {
		$allcaps['manage_options'] = false;
		return $allcaps;
	};
	add_filter( 'user_has_cap', $deny );
	$assert( $failed( API::get_field( $id, 1 ), 404 ) && $failed( API::delete_field( $id, 1, $form['version'] ), 403 ), 'A logged-in nonmanager can read field configuration but cannot delete it' );
	remove_filter( 'user_has_cap', $deny );
	$assert( $other == API::get_form( $other['id'] ), 'Operations leave other saved forms intact' );
} catch ( Throwable $error ) {
	$report['failure'] = $error->getMessage();
	throw $error;
} finally {
	wp_set_current_user( $user );

	if ( $filter ) {
		remove_filter( 'logical_forms_form_before_save', $filter );
	}

	if ( $write_filter ) {
		remove_filter( 'query', $write_filter );
	}

	if ( $hook ) {
		remove_action( 'logical_forms_form_updated', $hook );
	}

	if ( $deny ) {
		remove_filter( 'user_has_cap', $deny );
	}

	foreach ( $ids as $owned_id ) {
		$wpdb->delete(
			Installer::table(),
			[
				'id' => $owned_id,
			],
			[
				'%d',
			]
		);
	}

	$report['passed']           = count( $checks );
	$report['checks']           = $checks;
	$report['fixture_ids']      = $ids;
	$report['fixtures_removed'] = true;

	foreach ( $ids as $owned_id ) {
		$report['fixtures_removed'] = $report['fixtures_removed'] && null === $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d', Installer::table(), $owned_id ) );
	}

	file_put_contents( LFORMS_PATH . 'artifacts/field-instances/integration.json', wp_json_encode( $report, JSON_PRETTY_PRINT ) );
}

WP_CLI::success( count( $checks ) . ' field-instance checks passed; test-owned forms removed.' );
