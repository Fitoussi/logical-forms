<?php
/**
 * Real entry storage, concurrency boundaries and saved-field cleanup acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$fixture_hosts = [
	'gmwdev.local',
	'127.0.0.1',
	'localhost',
	'[::1]',
];

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), $fixture_hosts, true ) || ! current_user_can( 'manage_options' ) ) {
	WP_CLI::error( 'Run the Entries fixture as an administrator on a disposable local site.' );
}

if ( ! Loader::fields()->get( 'acme_reference' ) ) {
	WP_CLI::error( 'Activate the Logical Forms Reference test add-on before running the Entries fixture.' );
}

global $wpdb;
$checks       = [];
$forms        = [];
$user         = get_current_user_id();
$hooks        = [];
$filters      = [];
$assert       = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok           = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$error        = static fn( $result, $code ) => is_wp_error( $result ) && $code === $result->get_error_code();
$document     = [
	'fields' => [
		1 => [
			'type'     => 'text',
			'settings' => [
				'label'    => 'Name',
				'required' => true,
			],
		],
		2 => [
			'type'     => 'email',
			'settings' => [
				'label' => 'Email',
			],
		],
		3 => [
			'type' => 'paragraph',
		],
		4 => [
			'type' => 'acme_reference',
		],
	],
	'layout' => [
		'rows' => [
			[
				'id'     => 'r_entries',
				'fields' => [
					1,
					2,
					3,
					4,
				],
			],
		],
	],
];
$new_form     = static function ( $definition = null ) use ( &$forms, $document, $ok ) {
	$form    = $ok(
		API::create_form(
			[
				'title'      => 'LForms Entry QA ' . wp_generate_uuid4(),
				'definition' => $definition ?? $document,
			]
		)
	);
	$forms[] = $form['id'];
	return $form;
};
$count_rows   = static function ( $table, $form_id ) use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', $table, $form_id ) );
};
$filter       = static function ( $callback ) use ( &$filters ): void {
	$filters[] = $callback;
	add_filter( 'query', $callback );
};
$unfilter     = static function ( $callback ): void {
	remove_filter( 'query', $callback );
};
$before_forms = $wpdb->get_results( 'SELECT * FROM ' . Installer::table() . ' ORDER BY id', ARRAY_A );
$prior_errors = $wpdb->suppress_errors();

try {
	$assert( true === Installer::install() && Installer::VERSION === get_option( 'lforms_db_version' ), 'Installer verifies the current schema' );
	$assert( true === Installer::install(), 'Schema installation is idempotent' );

	foreach ( Installer::tables() as $table ) {
		$assert( 'InnoDB' === $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) ), 'Transactional engine: ' . $table );
	}

	$assert( ! in_array( 'field_snapshot', $wpdb->get_col( 'SHOW COLUMNS FROM ' . Installer::entries_table() ), true ), 'Entries contain no historical field snapshots' );
	$form         = $new_form();
	$id           = $form['id'];
	$created_hook = static function ( $entry ) use ( &$hooks, $wpdb ): void {
		$hooks[] = $entry['id'];
	};
	add_action( 'logical_forms_entry_created', $created_hook );
	$field_value  = [
		1 => 'Alex',
		2 => 'Alex@example.test',
		3 => "First line.\r\nSecond line.",
		4 => 'CASE-42',
	];
	$options = [
		'request_key' => 'entry-qa-1',
	];
	$entry   = $ok( API::create_entry( $id, $field_value, $form['version'], $options ) );
	$assert( 1 === $entry['version'] && 'accepted' === $entry['status'] && 'api' === $entry['origin'], 'Creation returns native record and independent entry version' );
	$assert( false === $entry['is_read'] && false === $entry['is_test'] && 0 === $entry['user_id'] && $user === $entry['created_by'], 'Creator and attributed submitter are separate native metadata' );
	$assert( sanitize_textarea_field( $field_value[3] ) === $entry['field_values'][3], 'Paragraph uses the existing provider and preserves line breaks' );
	$assert( ! isset( $entry['request_key_hash'], $entry['request_fingerprint'] ) && $entry == API::get_entry( $entry['id'] ), 'Reads preserve values and hide internal request hashes' );
	$assert( 4 === $count_rows( Installer::index_table(), $id ), 'Every supplied value receives its provider index values' );
	$assert( count( $hooks ) === 1 && $entry == API::create_entry( $id, $field_value, 1, $options ) && count( $hooks ) === 1, 'Identical keyed retries return the saved entry without hooks or duplicate rows' );
	$assert(
		$error(
			API::create_entry(
				$id,
				[
					1 => 'Other',
				],
				1,
				$options
			),
			'logical_forms_request_conflict'
		),
		'Reusing a request key with different data conflicts'
	);
	$assert(
		$error(
			API::create_entry(
				$id,
				[
					1  => 'Alex',
					99 => 'Unknown',
				],
				1
			),
			'logical_forms_entry_arguments'
		),
		'Unknown value IDs are rejected'
	);
	$assert(
		$error(
			API::create_entry(
				$id,
				[
					1 => [],
				],
				1
			),
			'logical_forms_entry_arguments'
		),
		'Arrays are rejected under the current string contract'
	);
	$assert(
		$error(
			API::create_entry(
				$id,
				[
					1 => null,
				],
				1
			),
			'logical_forms_entry_arguments'
		),
		'Null values are rejected rather than silently made empty'
	);
	$assert(
		$error(
			API::create_entry(
				$id,
				[
					1 => 'Alex',
				],
				1,
				[
					'is_test' => 1,
				]
			),
			'logical_forms_entry_arguments'
		),
		'Metadata requires native booleans'
	);
	$assert(
		$error(
			API::create_entry(
				$id,
				[
					1 => 'Alex',
				],
				1,
				[
					'request_key' => '',
				]
			),
			'logical_forms_entry_arguments'
		),
		'Explicit empty retry keys are rejected'
	);
	$assert( $error( API::create_entry( $id, [], 1 ), 'logical_forms_entry_validation' ), 'Omitted required fields still run required validation' );
	$bad = API::create_entry(
		$id,
		[
			1 => 'Alex',
			2 => 'bad-email',
			4 => 'BAD-42',
		],
		1
	);
	$assert( $error( $bad, 'logical_forms_entry_validation' ) && isset( $bad->get_error_data()['fields'][2], $bad->get_error_data()['fields'][4] ), 'Email and external Reference errors aggregate by numeric field ID' );
	$assert( 1 === $count_rows( Installer::entries_table(), $id ), 'Invalid creation leaves no entry or partial index' );
	$zero = $ok(
		API::create_entry(
			$id,
			[
				1 => '0',
				2 => '',
			],
			1
		)
	);
	$assert( '0' === $zero['field_values'][1] && '' === $zero['field_values'][2] && ! array_key_exists( 3, $zero['field_values'] ), 'Zero, explicit empty and omitted values remain distinct' );
	$test = $ok(
		API::create_entry(
			$id,
			[
				1 => 'Test',
			],
			1,
			[
				'is_test' => true,
				'user_id' => $user,
			]
		)
	);
	$assert( true === $test['is_test'] && $user === $test['user_id'], 'Explicit test state and authorized attribution are supported' );
	$assert(
		2 === $ok(
			API::query_entries(
				[
					'form_id' => $id,
				]
			)
		)['total'],
		'Default queries exclude test entries'
	);
	$query = static function ( $field, $value, $compare = '=', $extra = [] ) use ( $id ) {
		$query_values = [
			'form_id'     => $id,
			'field_query' => [
				'clauses' => [
					[
						'field'   => $field,
						'value'   => $value,
						'compare' => $compare,
					],
				],
			],
		];

		return API::query_entries(
			array_replace( $query_values, $extra )
		);
	};
	$assert( 1 === $ok( $query( 2, 'alex@example.test' ) )['total'], 'Default field matching is case insensitive' );
	$assert(
		0 === $ok(
			$query(
				2,
				'alex@example.test',
				'=',
				[
					'case_sensitive' => true,
				]
			)
		)['total'],
		'Strict matching respects case'
	);
	$assert(
		1 === $ok(
			$query(
				2,
				'Alex@example.test',
				'=',
				[
					'case_sensitive' => true,
				]
			)
		)['total'],
		'Strict exact matching verifies the complete saved value'
	);
	$assert( 1 === $ok( $query( 2, 'alex', 'starts_with' ) )['total'] && 1 === $ok( $query( 3, 'Second', 'contains' ) )['total'], 'Prefix and contains filters use generated values' );
	$assert( ! isset( $ok( $query( 1, 'Alex' ) )['items'][0]['field_values'] ), 'Summary queries omit value payloads' );
	$assert(
		isset(
			$ok(
				$query(
					1,
					'Alex',
					'=',
					[
						'include' => 'full',
					]
				)
			)['items'][0]['field_values']
		),
		'Full queries load payloads in the same page query'
	);
	$assert(
		$error(
			API::query_entries(
				[
					'field_query' => [
						'clauses' => [
							[
								'field' => 1,
								'value' => 'Alex',
							],
						],
					],
				]
			),
			'logical_forms_entry_arguments'
		),
		'Field filters require a form ID'
	);

	$bad_args_2 = [
		[
			'per_page' => 101,
		],
		[
			'order' => 'DROP',
		],
		[
			'orderby' => 'field_values',
		],
		[
			'created_after' => '2026-02-30 00:00:00',
		],
		[
			'raw_sql' => '1=1',
		],
	];

	foreach ( $bad_args_2 as $bad_args ) {
		$assert( $error( API::query_entries( $bad_args ), 'logical_forms_entry_arguments' ), 'Malformed query is rejected: ' . wp_json_encode( $bad_args ) );
	}

	$literal = $ok(
		API::create_entry(
			$id,
			[
				1 => 'A%_B\\C',
			],
			1
		)
	);
	$assert( 1 === $ok( $query( 1, '%_B\\', 'contains' ) )['total'], 'LIKE wildcards and backslashes are literal search input' );
	$long = str_repeat( 'x', 180 ) . 'é';
	$ok(
		API::create_entry(
			$id,
			[
				1 => $long,
			],
			1
		)
	);
	$assert(
		1 === $ok(
			$query(
				1,
				$long,
				'=',
				[
					'case_sensitive' => true,
				]
			)
		)['total'] && 0 === $ok(
			$query(
				1,
				str_repeat( 'x', 180 ) . 'z',
				'=',
				[
					'case_sensitive' => true,
				]
			)
		)['total'],
		'Index prefixes never replace complete-value equality'
	);
	$spaced = $ok(
		API::create_entry(
			$id,
			[
				1 => 'Café  ',
			],
			1
		)
	);
	$assert( 1 === $ok( $query( 1, 'cafe' ) )['total'], 'Default Unicode collation folds accents and trailing equality spaces' );
	$assert(
		0 === $ok(
			$query(
				1,
				'Café  ',
				'=',
				[
					'case_sensitive' => true,
				]
			)
		)['total'],
		'Strict equality distinguishes trailing query spaces'
	);
	$range = $ok(
		API::query_entries(
			[
				'form_id'        => $id,
				'created_after'  => '2000-01-01 00:00:00',
				'created_before' => '2100-01-01 00:00:00',
				'orderby'        => 'id',
				'order'          => 'ASC',
				'per_page'       => 1,
				'page'           => 2,
			]
		)
	);
	$assert( 1 === count( $range['items'] ) && 2 === $range['page'] && $range['total'] > 1, 'UTC bounds, deterministic sorting and pagination are supported' );

	$updated = $ok(
		API::update_entry(
			$entry['id'],
			[
				'is_read' => true,
			],
			1
		)
	);
	$assert( 2 === $updated['version'] && $updated['field_values'] === $entry['field_values'], 'Metadata updates advance entry version without changing values' );
	$assert(
		$updated === API::update_entry(
			$entry['id'],
			[
				'is_read' => true,
			],
			2
		),
		'Metadata no-ops preserve version and timestamps'
	);
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'is_read' => false,
				],
				1
			),
			'logical_forms_entry_conflict'
		),
		'Stale entry updates conflict'
	);
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						1 => 'Changed',
					],
				],
				2
			),
			'logical_forms_entry_arguments'
		),
		'An value patch requires an explicit current form version'
	);
	$trashed = $ok( API::trash_entry( $entry['id'], 2 ) );
	$assert( 'trash' === $trashed['status'] && $trashed['field_values'] === $entry['field_values'], 'Trash retains values and index rows' );
	$assert( 0 === $ok( $query( 2, 'alex@example.test' ) )['total'], 'Default queries exclude trash' );
	$assert(
		1 === $ok(
			$query(
				2,
				'alex@example.test',
				'=',
				[
					'status' => 'trash',
				]
			)
		)['total'],
		'Explicit trash queries can find retained data'
	);
	$assert( $trashed === API::create_entry( $id, $field_value, 1, $options ), 'A retry of a trashed entry does not create another entry' );
	$restored = $ok( API::restore_entry( $entry['id'], 'spam', 3 ) );
	$assert( 'spam' === $restored['status'] && 4 === $restored['version'], 'Restore accepts an explicit target classification' );
	$assert( $error( API::restore_entry( $entry['id'], 'accepted', 4 ), 'logical_forms_entry_arguments' ), 'Restore rejects a nontrashed entry' );
	$entry = $ok(
		API::update_entry(
			$entry['id'],
			[
				'status' => 'accepted',
			],
			4
		)
	);
	$assert( $error( API::delete_entry( $entry['id'], 4 ), 'logical_forms_entry_conflict' ), 'Permanent deletion checks the held entry version' );
	$assert( true === API::delete_entry( $literal['id'], $literal['version'] ) && $error( API::get_entry( $literal['id'] ), 'logical_forms_entry_not_found' ), 'Permanent deletion removes the entry' );
	$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', Installer::index_table(), $literal['id'] ) ), 'Permanent deletion removes every associated index row' );

	$renamed = $ok(
		API::update_field(
			$id,
			1,
			[
				'settings' => [
					'label' => 'Current name',
				],
			],
			1
		)
	)['form'];
	$assert( $entry['field_values'] === API::get_entry( $entry['id'] )['field_values'] && 1 === API::get_entry( $entry['id'] )['form_version'], 'Renaming a field preserves saved values and creation form version' );
	$assert(
		$error(
			API::create_entry(
				$id,
				[
					1 => 'New',
				],
				1
			),
			'logical_forms_form_conflict'
		),
		'New entry creation checks the current form version'
	);
	$confirm = API::delete_field( $id, 2, $renamed['version'] );
	$assert( $error( $confirm, 'logical_forms_field_deletion_confirmation' ) && 2 === $confirm->get_error_data()['affected_entries'], 'Saved-field deletion requests confirmation including explicitly empty values' );
	$assert( isset( API::get_form( $id )['definition']['fields'][2] ) && isset( API::get_entry( $entry['id'] )['field_values'][2] ), 'Unconfirmed deletion leaves form and entry values unchanged' );
	$assert(
		$error(
			API::delete_field(
				$id,
				2,
				$renamed['version'],
				[
					'confirm_delete_fields' => [
						1,
					],
				]
			),
			'logical_forms_field_deletion_confirmation'
		),
		'Confirmation must acknowledge the exact removed IDs'
	);
	$deleted      = $ok(
		API::delete_field(
			$id,
			2,
			$renamed['version'],
			[
				'confirm_delete_fields' => [
					2,
				],
			]
		)
	)['form'];
	$after_delete = $ok( API::get_entry( $entry['id'] ) );
	$assert( ! isset( $deleted['definition']['fields'][2], $after_delete['field_values'][2] ) && $after_delete['field_values'][1] === $entry['field_values'][1], 'Confirmed save removes only selected field values' );
	$assert( $after_delete['version'] === $entry['version'] + 1 && 0 === $ok( $query( 2, 'alex@example.test' ) )['total'], 'Field cleanup advances affected entry versions and removes searchable rows' );
	$replayed = $ok( API::create_entry( $id, $field_value, 1, $options ) );
	$assert( ! isset( $replayed['field_values'][2] ) && $replayed['id'] === $entry['id'], 'Retry after field deletion never resurrects erased values' );
	$assert(
		$error(
			API::delete_field(
				$id,
				3,
				$renamed['version'],
				[
					'confirm_delete_fields' => [
						3,
					],
				]
			),
			'logical_forms_conflict'
		),
		'A confirmed but stale form save cannot erase more data'
	);

	// Database failure injection targets fixture-owned writes only.
	$fail_index    = static fn( $sql ) => str_starts_with( $sql, 'INSERT INTO `' . Installer::index_table() . '`' ) ? 'INSERT INTO lforms_qa_missing_table VALUES (1)' : $sql;
	$filter( $fail_index );
	$before_count  = $count_rows( Installer::entries_table(), $id );
	$failed_create = API::create_entry(
		$id,
		[
			1 => 'Failure',
		],
		$deleted['version']
	);
	$unfilter( $fail_index );
	$assert( $error( $failed_create, 'logical_forms_entry_storage' ) && $before_count === $count_rows( Installer::entries_table(), $id ), 'Failed index insertion rolls back the entire entry creation' );
	$fail_cleanup  = static fn( $sql ) => str_starts_with( $sql, 'DELETE FROM `' . Installer::index_table() . '`' ) ? 'DELETE FROM lforms_qa_missing_table' : $sql;
	$filter( $fail_cleanup );
	$before_entry  = API::get_entry( $entry['id'] );
	$failed_delete = API::delete_field(
		$id,
		3,
		$deleted['version'],
		[
			'confirm_delete_fields' => [
				3,
			],
		]
	);
	$unfilter( $fail_cleanup );
	$assert( $error( $failed_delete, 'logical_forms_entry_storage' ) && $before_entry === API::get_entry( $entry['id'] ) && isset( API::get_form( $id )['definition']['fields'][3] ), 'Failed field cleanup rolls back entry changes and the form save' );
	$filter( $fail_cleanup );
	$failed_erase = API::delete_entry( $entry['id'], $before_entry['version'] );
	$unfilter( $fail_cleanup );
	$assert( $error( $failed_erase, 'logical_forms_entry_storage' ) && $before_entry === API::get_entry( $entry['id'] ), 'Failed permanent deletion retains the entry' );

	$wpdb->query( 'START TRANSACTION' );
	$wpdb->update(
		Installer::entries_table(),
		[
			'is_read' => 0,
		],
		[
			'id' => $entry['id'],
		]
	);
	$ambient = API::update_entry(
		$entry['id'],
		[
			'is_read' => true,
		],
		$before_entry['version']
	);
	$assert( $error( $ambient, 'logical_forms_entry_storage' ), 'Entry writers refuse to join an active caller transaction' );
	$wpdb->query( 'ROLLBACK' );
	$assert( $before_entry === API::get_entry( $entry['id'] ), 'Ambient transaction refusal does not commit caller changes' );

	$race                         = static function ( $sql ) use ( $wpdb, $id ) {
		if ( str_starts_with( $sql, 'START TRANSACTION' ) ) {
			remove_filter( 'query', $GLOBALS['lforms_entry_race'] );
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET version=version+1 WHERE id=%d', Installer::table(), $id ) );
		}

		return $sql;
	};
	$GLOBALS['lforms_entry_race'] = $race;
	$filter( $race );
	$race_result = API::create_entry(
		$id,
		[
			1 => 'Racing',
		],
		$deleted['version']
	);
	$unfilter( $race );
	$assert( $error( $race_result, 'logical_forms_form_conflict' ), 'A form changed after validation is rejected under the write lock' );
	unset( $GLOBALS['lforms_entry_race'] );

	$empty_form  = $new_form(
		[
			'fields' => [],
			'layout' => [
				'rows' => [],
			],
		]
	);
	$empty_entry = $ok( API::create_entry( $empty_form['id'], [], 1 ) );
	$assert( [] === $empty_entry['field_values'] && is_object( json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT field_values FROM %i WHERE id=%d', Installer::entries_table(), $empty_entry['id'] ) ) ) ), 'Empty field_values persist as a JSON object' );
	$ok(
		API::update_form(
			$empty_form['id'],
			[
				'status' => 'trash',
			],
			1
		)
	);
	$assert( $error( API::create_entry( $empty_form['id'], [], 2 ), 'logical_forms_form_unavailable' ), 'Trashed forms reject new entry creation' );

	// Multiple component rows and zero-descriptor values use the same storage lifecycle.
	$registry = new LogicalForms\Fields\Registry();
	$registry->register( new LogicalForms\Fields\Text() );
	$registry->register(
		new class() extends LogicalForms\Fields\Text {
			/**
			 * Declare a test-only projection provider.
			 *
			 * @return array Native declaration.
			 */
			public function definition(): array {
				$d         = parent::definition();
				$d['type'] = 'qa_components';
				return $d;
			}
			/**
			 * Produce multiple components or deliberately omit the index.
			 *
			 * @param mixed $value Canonical value.
			 * @param array $field Prepared configuration.
			 *
			 * @return array Test query descriptors.
			 */
			public function get_query_values( $value ) {
				return 'unindexed' === $value ? [] : [
					[
						'component' => 'part',
						'ordinal'   => 0,
						'kind'      => 'text',
						'value'     => $value,
					],
					[
						'component' => 'part',
						'ordinal'   => 1,
						'kind'      => 'text',
						'value'     => $value,
					],
				];
			}
		}
	);
	$processor       = $registry;
	$custom_forms    = new LogicalForms\Forms( new LogicalForms\Forms\Definition( $processor ), $processor, \LogicalForms\Actions\Registry::core() );
	$custom_entries  = new LogicalForms\Entries( $custom_forms, $processor );
	$custom_form     = $ok(
		$custom_forms->create(
			[
				'title'      => 'LForms Entry QA custom',
				'definition' => [
					'fields' => [
						1 => [
							'type' => 'qa_components',
						],
					],
					'layout' => [
						'rows' => [
							[
								'id'     => 'r_custom',
								'fields' => [
									1,
								],
							],
						],
					],
				],
			]
		)
	);
	$forms[]         = $custom_form['id'];
	$custom_entry    = $ok(
		$custom_entries->create(
			$custom_form['id'],
			[
				1 => 'part-value',
			],
			1
		)
	);
	$unindexed       = $ok(
		$custom_entries->create(
			$custom_form['id'],
			[
				1 => 'unindexed',
			],
			1
		)
	);
	$component_query = [
		'form_id'     => $custom_form['id'],
		'field_query' => [
			'relation' => 'OR',
			'clauses'  => [
				[
					'field'     => 1,
					'component' => 'part',
					'value'     => 'part-value',
				],
				[
					'field'     => 1,
					'component' => 'part',
					'ordinal'   => 1,
					'value'     => 'part-value',
				],
			],
		],
	];
	$assert( 1 === $ok( API::query_entries( $component_query ) )['total'], 'Multiple component/ordinal matches count the entry once' );
	$custom_deleted = API::delete_field( $custom_form['id'], 1, 1 );
	$assert( $error( $custom_deleted, 'logical_forms_field_deletion_confirmation' ) && 2 === $custom_deleted->get_error_data()['affected_entries'], 'Confirmation checks canonical values even when a provider emits no index rows' );
	$ok(
		API::delete_field(
			$custom_form['id'],
			1,
			1,
			[
				'confirm_delete_fields' => [
					1,
				],
			]
		)
	);
	$assert( [] === API::get_entry( $custom_entry['id'] )['field_values'] && [] === API::get_entry( $unindexed['id'] )['field_values'] && 0 === $count_rows( Installer::index_table(), $custom_form['id'] ), 'Cleanup removes all components and retains entry records that become empty' );

	$batch_form = $new_form(
		[
			'fields' => [
				1 => [
					'type' => 'text',
				],
			],
			'layout' => [
				'rows' => [
					[
						'id'     => 'r_batch',
						'fields' => [
							1,
						],
					],
				],
			],
		]
	);
	for ( $i = 0; $i < 103; $i++ ) {
		$ok(
			API::create_entry(
				$batch_form['id'],
				[
					1 => 'batch-' . $i,
				],
				1
			)
		);
	}
	$batch_confirmation = API::delete_field( $batch_form['id'], 1, 1 );
	$assert( 103 === $batch_confirmation->get_error_data()['affected_entries'], 'Affected-entry inspection crosses bounded read batches' );
	$ok(
		API::delete_field(
			$batch_form['id'],
			1,
			1,
			[
				'confirm_delete_fields' => [
					1,
				],
			]
		)
	);
	$assert( 103 === $count_rows( Installer::entries_table(), $batch_form['id'] ) && 0 === $count_rows( Installer::index_table(), $batch_form['id'] ), 'Saved-field cleanup processes all batches without deleting entry records' );

	wp_set_current_user( 0 );

	$results = [
		API::get_entry( $entry['id'] ),
		API::query_entries(),
		API::create_entry( $id, [], 1 ),
		API::update_entry( $entry['id'], [], 1 ),
		API::trash_entry( $entry['id'], 1 ),
		API::restore_entry( $entry['id'], 'accepted', 1 ),
		API::delete_entry( $entry['id'], 1 ),
	];

	foreach ( $results as $result ) {
		$assert( $error( $result, 'logical_forms_forbidden' ), 'Every entry API denies unauthorized callers' );
	}

	wp_set_current_user( $user );
	remove_action( 'logical_forms_entry_created', $created_hook );
	$assert( ! method_exists( API::class, 'submit_form' ), 'This milestone adds no public submission workflow facade' );
} finally {
	foreach ( $filters as $callback ) {
		remove_filter( 'query', $callback );
	}

	wp_set_current_user( $user );
	$wpdb->query( 'ROLLBACK' );

	foreach ( $forms as $owned_id ) {
		$wpdb->delete(
			Installer::index_table(),
			[
				'form_id' => $owned_id,
			]
		);
		$wpdb->delete(
			Installer::entries_table(),
			[
				'form_id' => $owned_id,
			]
		);
		$wpdb->delete(
			Installer::table(),
			[
				'id' => $owned_id,
			]
		);
	}

	$wpdb->suppress_errors( $prior_errors );
}
$assert( $before_forms === $wpdb->get_results( 'SELECT * FROM ' . Installer::table() . ' ORDER BY id', ARRAY_A ), 'All preexisting saved forms remain byte-for-byte unchanged' );
$directory = getenv( 'LFORMS_ENTRIES_RESULTS_DIR' ) ?: LFORMS_PATH . 'artifacts/entries';
wp_mkdir_p( $directory );
file_put_contents(
	$directory . '/integration.json',
	wp_json_encode(
		[
			'checks'        => $checks,
			'count'         => count( $checks ),
			'cleaned_forms' => $forms,
		],
		JSON_PRETTY_PRINT
	)
);
echo 'Entry integration: ' . count( $checks ) . " checks passed; fixtures removed.\n";
