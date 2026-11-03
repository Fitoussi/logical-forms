<?php
/**
 * Real value patch validation, index replacement and concurrency boundaries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$checks          = [];
$forms           = [];
$filters         = [];
$user            = get_current_user_id();
$prior_errors    = $wpdb->suppress_errors();
$events          = [];
$assert          = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok              = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$error           = static fn( $result, $code ) => is_wp_error( $result ) && $code === $result->get_error_code();
$indexes         = static function ( $id, $field = null ) use ( $wpdb ) {
	$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id=%d', Installer::index_table(), $id );

	if ( null !== $field ) {
		$sql .= $wpdb->prepare( ' AND field_id=%d', $field );
	}

	return $wpdb->get_results( $sql . ' ORDER BY field_id,component,ordinal', ARRAY_A );
};
$record          = static function ( $id ) use ( $wpdb ) {
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::entries_table(), $id ), ARRAY_A );
};
$filter          = static function ( $callback ) use ( &$filters ): void {
	$filters[] = $callback;
	add_filter( 'query', $callback );
};
$unchanged_forms = $wpdb->get_results( 'SELECT * FROM ' . Installer::table() . ' ORDER BY id', ARRAY_A );
$on_updated      = static function ( $saved, $previous ) use ( &$events, $wpdb ): void {
	$events[] = [
		'saved'             => $saved,
		'previous'          => $previous,
		'persisted_version' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM %i WHERE id=%d', Installer::entries_table(), $saved['id'] ) ),
	];
};
add_action( 'logical_forms_entry_updated', $on_updated, 10, 2 );
$document = [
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
				'id'     => 'r_answers',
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
try {
	$form             = $ok(
		API::create_form(
			[
				'title'      => 'LForms Answer QA ' . wp_generate_uuid4(),
				'definition' => $document,
			]
		)
	);
	$forms[]          = $form['id'];
	$original_field_values = [
		1 => 'Alex',
		2 => 'old@example.test',
		3 => "Original\nmessage",
		4 => 'CASE-1',
	];
	$entry            = $ok(
		API::create_entry(
			$form['id'],
			$original_field_values,
			1,
			[
				'request_key' => 'value-edit-original',
				'is_test'     => true,
				'user_id'     => $user,
			]
		)
	);
	$original         = $record( $entry['id'] );
	$original_index   = $indexes( $entry['id'] );
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						2 => 'new@example.test',
					],
				],
				1
			),
			'logical_forms_entry_arguments'
		),
		'Answer editing requires a held current form version'
	);
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [],
				],
				1,
				0
			),
			'logical_forms_entry_arguments'
		),
		'Even an empty value patch requires a positive form version'
	);
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'is_read' => true,
				],
				1,
				1
			),
			'logical_forms_entry_arguments'
		),
		'An unrelated form version is not silently ignored on metadata-only calls'
	);
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => null,
				],
				1,
				1
			),
			'logical_forms_entry_arguments'
		),
		'The value patch must be an array'
	);

	$bad_values = [
		null,
		false,
		5,
		[],
		new stdClass(),
		"\xFF",
	];

	foreach ( $bad_values as $bad_value ) {
		$assert(
			$error(
				API::update_entry(
					$entry['id'],
					[
						'field_values' => [
							1 => $bad_value,
						],
					],
					1,
					1
				),
				'logical_forms_entry_arguments'
			),
			'Answer patch rejects incompatible native/UTF-8 values: ' . get_debug_type( $bad_value )
		);
	}

	$bad_ids = [
		99,
		'01',
		'f_name',
		0,
	];

	foreach ( $bad_ids as $bad_id ) {
		$assert(
			$error(
				API::update_entry(
					$entry['id'],
					[
						'field_values' => [
							$bad_id => 'value',
						],
					],
					1,
					1
				),
				'logical_forms_entry_arguments'
			),
			'Answer patch rejects unknown/noncanonical field ID ' . $bad_id
		);
	}

	$bad = API::update_entry(
		$entry['id'],
		[
			'is_read'      => true,
			'field_values' => [
				1 => '',
				2 => 'bad-email',
				4 => 'BAD-1',
			],
		],
		1,
		1
	);
	$assert( $error( $bad, 'logical_forms_entry_validation' ) && count( $bad->get_error_data()['fields'] ) === 3, 'Required, Email and external Reference failures aggregate by field ID' );
	$assert( $original === $record( $entry['id'] ) && $original_index === $indexes( $entry['id'] ) && [] === $events, 'Invalid mixed metadata/answer patch writes nothing and fires no update hook' );

	$entry = $ok(
		API::update_entry(
			$entry['id'],
			[
				'is_read'      => true,
				'field_values' => [
					2 => '  new@example.test  ',
					3 => "Updated\r\nmessage",
				],
			],
			1,
			1
		)
	);
	$assert( 2 === $entry['version'] && true === $entry['is_read'] && 'new@example.test' === $entry['field_values'][2], 'Mixed metadata and normalized value updates share one entry version' );
	$assert( sanitize_textarea_field( "Updated\r\nmessage" ) === $entry['field_values'][3], 'Paragraph edits use the current provider normalization' );
	$assert( 'Alex' === $entry['field_values'][1] && 'CASE-1' === $entry['field_values'][4], 'Omitted fields remain exactly as saved' );
	$assert( $original_index[0] === $indexes( $entry['id'], 1 )[0] && $original_index[3] === $indexes( $entry['id'], 4 )[0], 'Untouched index rows retain their IDs and complete contents' );
	$after = $record( $entry['id'] );
    $keys = [
		'form_id',
		'form_version',
		'created_at',
		'created_by',
		'origin',
		'user_id',
		'is_test',
		'request_key_hash',
		'request_fingerprint',
	];

	foreach ( $keys as $key ) {
		$assert( $original[ $key ] === $after[ $key ], 'Answer edits preserve creation/request metadata: ' . $key );
	}

	$assert( count( $events ) === 1 && $events[0]['saved']['version'] === $events[0]['persisted_version'] && $events[0]['previous']['field_values'][2] === 'old@example.test', 'Updated hook sees persisted state and original values after commit' );
	$query = static function ( $value ) use ( $form, $entry, $ok ) {
		return $ok(
			API::query_entries(
				[
					'form_id'     => $form['id'],
					'is_test'     => true,
					'field_query' => [
						'clauses' => [
							[
								'field' => 2,
								'value' => $value,
							],
						],
					],
				]
			)
		)['total'];
	};
	$assert( 0 === $query( 'old@example.test' ) && 1 === $query( 'NEW@example.test' ), 'Search stops matching the old value and matches the newly indexed value' );
	$event_count = count( $events );
	$rows_before = $indexes( $entry['id'] );
	$noop        = $ok(
		API::update_entry(
			$entry['id'],
			[
				'field_values' => [
					2 => ' new@example.test ',
				],
			],
			2,
			1
		)
	);
	$assert( $entry === $noop && $rows_before === $indexes( $entry['id'] ) && count( $events ) === $event_count, 'Normalized value/index no-ops preserve row IDs, version, timestamp and hooks' );
	$assert(
		$entry === API::update_entry(
			$entry['id'],
			[
				'field_values' => [],
			],
			2,
			1
		),
		'Empty patches are version-checked no-ops'
	);
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						2 => 'stale@example.test',
					],
				],
				1,
				1
			),
			'logical_forms_entry_conflict'
		),
		'Stale entry versions are rejected'
	);
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						2 => 'stale@example.test',
					],
				],
				2,
				99
			),
			'logical_forms_form_conflict'
		),
		'Stale form versions are rejected independently'
	);
	$replay = $ok(
		API::create_entry(
			$form['id'],
			$original_field_values,
			1,
			[
				'request_key' => 'value-edit-original',
				'is_test'     => true,
				'user_id'     => $user,
			]
		)
	);
	$assert( $replay === $entry, 'Original create retries return current edited values without reverting them' );

	// The changed Reference rule applies only when that field is explicitly edited.
	$form = $ok(
		API::update_field(
			$form['id'],
			4,
			[
				'settings' => [
					'prefix' => 'NEW-',
				],
			],
			1
		)
	)['form'];
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						4 => 'CASE-2',
					],
				],
				2,
				$form['version']
			),
			'logical_forms_entry_validation'
		),
		'Answer edits validate against the latest field settings, not creation settings'
	);
	$entry = $ok(
		API::update_entry(
			$entry['id'],
			[
				'field_values' => [
					1 => 'Updated name',
				],
			],
			2,
			$form['version']
		)
	);
	$assert( 'CASE-1' === $entry['field_values'][4], 'Editing another field does not revalidate an untouched value under a changed rule' );
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						4 => 'CASE-1',
					],
				],
				$entry['version'],
				$form['version']
			),
			'logical_forms_entry_validation'
		),
		'An explicit same-value patch still validates current rules'
	);
	$entry = $ok(
		API::update_entry(
			$entry['id'],
			[
				'field_values' => [
					1 => '0',
					2 => '',
				],
			],
			$entry['version'],
			$form['version']
		)
	);
	$assert( '0' === $entry['field_values'][1] && '' === $entry['field_values'][2] && 1 === $query( '' ), 'Zero and explicitly cleared optional values remain present and queryable' );

	$omitted = $ok(
		API::create_entry(
			$form['id'],
			[
				1 => 'Omitted optional',
			],
			$form['version']
		)
	);
	$assert( ! array_key_exists( 3, $omitted['field_values'] ), 'Fixture begins with an absent optional value' );
	$omitted = $ok(
		API::update_entry(
			$omitted['id'],
			[
				'field_values' => [
					3 => '',
				],
			],
			$omitted['version'],
			$form['version']
		)
	);
	$assert( array_key_exists( 3, $omitted['field_values'] ) && '' === $omitted['field_values'][3] && 1 === count( $indexes( $omitted['id'], 3 ) ), 'Patching an absent field to empty creates an explicit empty value/index row' );
	$form  = $ok(
		API::add_field(
			$form['id'],
			[
				'type'     => 'text',
				'settings' => [
					'required' => true,
				],
			],
			[],
			$form['version']
		)
	)['form'];
	$entry = $ok(
		API::update_entry(
			$entry['id'],
			[
				'field_values' => [
					3 => 'Unrelated edit',
				],
			],
			$entry['version'],
			$form['version']
		)
	);
	$assert( ! array_key_exists( 5, $entry['field_values'] ), 'New required fields do not invalidate unrelated partial edits of older entries' );
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						5 => '',
					],
				],
				$entry['version'],
				$form['version']
			),
			'logical_forms_entry_validation'
		),
		'Explicit edits to a newly required field enforce the current requirement'
	);

	// Failure injection proves both the old value and old projections survive.
	$before_failed = $record( $entry['id'] );
	$before_index  = $indexes( $entry['id'] );
    $prefixes = [
		'DELETE FROM `' . Installer::index_table() . '`',
		'INSERT INTO `' . Installer::index_table() . '`',
		'UPDATE `' . Installer::entries_table() . '`',
	];

	foreach ( $prefixes as $prefix ) {
		$fail   = static fn( $sql ) => str_starts_with( $sql, $prefix ) ? 'UPDATE lforms_qa_missing_table SET id=1' : $sql;
		$filter( $fail );
		$result = API::update_entry(
			$entry['id'],
			[
				'is_read'      => false,
				'field_values' => [
					2 => 'rollback@example.test',
				],
			],
			$entry['version'],
			$form['version']
		);
		remove_filter( 'query', $fail );
		$assert( $error( $result, 'logical_forms_entry_storage' ) && $before_failed === $record( $entry['id'] ) && $before_index === $indexes( $entry['id'] ), 'Failed value/index write rolls back completely: ' . $prefix );
	}

	$event_count = count( $events );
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
			'field_values' => [
				2 => 'ambient@example.test',
			],
		],
		$entry['version'],
		$form['version']
	);
	$wpdb->query( 'ROLLBACK' );
	$assert( $error( $ambient, 'logical_forms_entry_storage' ) && $before_failed === $record( $entry['id'] ) && count( $events ) === $event_count, 'Answer edits refuse and do not commit an external transaction' );

	$race_kinds = [
		'entry',
		'form',
	];

	// Interleave real SQL mutations after validation and before row locking.
	foreach ( $race_kinds as $race_kind ) {
		$race = null;
		$race = static function ( $sql ) use ( &$race, $race_kind, $entry, $form, $wpdb ) {
			if ( 'START TRANSACTION' === $sql ) {
				remove_filter( 'query', $race );
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET version=version+1 WHERE id=%d', 'entry' === $race_kind ? Installer::entries_table() : Installer::table(), 'entry' === $race_kind ? $entry['id'] : $form['id'] ) );
			}

			return $sql;
		};
		$filter( $race );
		$result = API::update_entry(
			$entry['id'],
			[
				'field_values' => [
					2 => 'racing@example.test',
				],
			],
			$entry['version'],
			$form['version']
		);
		remove_filter( 'query', $race );
		$assert( $error( $result, 'entry' === $race_kind ? 'logical_forms_entry_conflict' : 'logical_forms_form_conflict' ) && $before_index === $indexes( $entry['id'] ), 'Commit rechecks the ' . $race_kind . ' version after current-field processing' );
		$entry = $ok( API::get_entry( $entry['id'] ) );
		$form  = $ok( API::get_form( $form['id'] ) );
	}

	$entry = $ok( API::trash_entry( $entry['id'], $entry['version'] ) );
	$entry = $ok(
		API::update_entry(
			$entry['id'],
			[
				'field_values' => [
					2 => 'trashed@example.test',
				],
			],
			$entry['version'],
			$form['version']
		)
	);
	$assert( 'trash' === $entry['status'] && 'trashed@example.test' === $entry['field_values'][2], 'Entry classification does not silently change when its values are edited' );
	$entry = $ok( API::restore_entry( $entry['id'], 'accepted', $entry['version'] ) );
	$form  = $ok(
		API::delete_field(
			$form['id'],
			2,
			$form['version'],
			[
				'confirm_delete_fields' => [
					2,
				],
			]
		)
	)['form'];
	$entry = $ok( API::get_entry( $entry['id'] ) );
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						2 => 'deleted@example.test',
					],
				],
				$entry['version'],
				$form['version']
			),
			'logical_forms_entry_arguments'
		) && [] === $indexes(
			$entry['id'],
			2
		),
		'Deleted fields cannot be recreated through value editing'
	);
	$form = $ok(
		API::update_form(
			$form['id'],
			[
				'status' => 'trash',
			],
			$form['version']
		)
	);
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						1 => 'No',
					],
				],
				$entry['version'],
				$form['version']
			),
			'logical_forms_form_unavailable'
		),
		'Answer editing requires an available current form definition'
	);
	$metadata = $ok(
		API::update_entry(
			$entry['id'],
			[
				'is_read' => false,
			],
			$entry['version']
		)
	);
	$assert( false === $metadata['is_read'], 'Three-argument metadata updates still work when the form is trashed' );

	// Complex projections remain provider-owned, including zero rows and order.
	$provider = new class() extends LogicalForms\Fields\Text {
		/**
		 * Select the test projection shape.
		 *
		 * @var string
		 */
		public static string $mode = 'pair';
		/**
		 * Change a projection without changing its canonical value.
		 *
		 * @var string
		 */
		public static string $suffix = '';
		/**
		 * Reverse descriptor order to exercise no-op comparison.
		 *
		 * @var bool
		 */
		public static bool $reverse = false;
		/**
		 * Declare this test-only field.
		 *
		 * @return array Native provider declaration.
		 */
		public function definition(): array {
			$d         = parent::definition();
			$d['type'] = 'qa_answer_projection';
			return $d;
		}
		/**
		 * Provide current component projections.
		 *
		 * @param mixed $value Canonical value.
		 * @param array $field Prepared configuration.
		 *
		 * @return array Validated descriptor candidates.
		 */
		public function get_query_values( $value ) {
			if ( 'none' === self::$mode ) {
				return [];
			}

			$rows = [
				[
					'component' => 'part',
					'ordinal'   => 0,
					'kind'      => 'text',
					'value'     => $value . self::$suffix,
				],
				[
					'component' => 'part',
					'ordinal'   => 1,
					'kind'      => 'text',
					'value'     => $value . self::$suffix,
				],
			];
			return self::$reverse ? array_reverse( $rows ) : $rows;
		}
	};
	$registry = new LogicalForms\Fields\Registry();
	$registry->register( new LogicalForms\Fields\Text() );
	$registry->register( $provider );
	$processor      = $registry;
	$custom_forms   = new LogicalForms\Forms( new LogicalForms\Forms\Definition( $processor ), $processor, \LogicalForms\Actions\Registry::core() );
	$custom_entries = new LogicalForms\Entries( $custom_forms, $processor );
	$custom_form    = $ok(
		$custom_forms->create(
			[
				'title'      => 'LForms Answer QA projection',
				'definition' => [
					'fields' => [
						1 => [
							'type' => 'text',
						],
						2 => [
							'type' => 'qa_answer_projection',
						],
					],
					'layout' => [
						'rows' => [
							[
								'id'     => 'r_projection',
								'fields' => [
									1,
									2,
								],
							],
						],
					],
				],
			]
		)
	);
	$forms[]        = $custom_form['id'];
	$custom         = $ok(
		$custom_entries->create(
			$custom_form['id'],
			[
				1 => 'Keep',
				2 => 'Original',
			],
			1
		)
	);
	$custom         = $ok(
		$custom_entries->update(
			$custom['id'],
			[
				'field_values' => [
					2 => 'Changed',
				],
			],
			1,
			1
		)
	);
	$assert( 2 === count( $indexes( $custom['id'], 2 ) ) && 'Changed' === $indexes( $custom['id'], 2 )[0]['value_text'], 'An edited field replaces every component/ordinal row' );
	$custom_rows       = $indexes( $custom['id'] );
	$provider::$reverse = true;
	$assert(
		$custom === $custom_entries->update(
			$custom['id'],
			[
				'field_values' => [
					2 => 'Changed',
				],
			],
			$custom['version'],
			1
		) && $custom_rows === $indexes( $custom['id'] ),
		'Provider descriptor ordering alone is a no-op'
	);
	$provider::$suffix = '-new-projection';
	$custom           = $ok(
		$custom_entries->update(
			$custom['id'],
			[
				'field_values' => [
					2 => 'Changed',
				],
			],
			$custom['version'],
			1
		)
	);
	$assert( 3 === $custom['version'] && 'Changed-new-projection' === $indexes( $custom['id'], 2 )[0]['value_text'], 'Explicit same-value editing refreshes changed current-provider projections' );
	$provider::$mode = 'none';
	$custom         = $ok(
		$custom_entries->update(
			$custom['id'],
			[
				'field_values' => [
					2 => 'No index',
				],
			],
			$custom['version'],
			1
		)
	);
	$assert( 'No index' === $custom['field_values'][2] && [] === $indexes( $custom['id'], 2 ), 'A zero-descriptor patch removes all old index rows while keeping its value' );
	$provider::$mode   = 'pair';
	$provider::$suffix = '';
	$custom           = $ok(
		$custom_entries->update(
			$custom['id'],
			[
				'field_values' => [
					2 => 'Restored projection',
				],
			],
			$custom['version'],
			1
		)
	);
	$assert( 2 === count( $indexes( $custom['id'], 2 ) ), 'A later provider projection can add rows to a previously unindexed value' );
	$minimal_registry = new LogicalForms\Fields\Registry();
	$minimal_registry->register( new LogicalForms\Fields\Text() );
	$minimal_processor = $minimal_registry;
	$minimal_forms     = new LogicalForms\Forms( new LogicalForms\Forms\Definition( $minimal_processor ), $minimal_processor, \LogicalForms\Actions\Registry::core() );
	$minimal_entries   = new LogicalForms\Entries( $minimal_forms, $minimal_processor );
	$kept_rows         = $indexes( $custom['id'], 2 );
	$custom            = $ok(
		$minimal_entries->update(
			$custom['id'],
			[
				'field_values' => [
					1 => 'Changed ordinary',
				],
			],
			$custom['version'],
			1
		)
	);
	$assert( $kept_rows === $indexes( $custom['id'], 2 ), 'Untouched missing-provider values/indexes do not block editing another field' );
	$assert(
		$error(
			$minimal_entries->update(
				$custom['id'],
				[
					'field_values' => [
						2 => 'Blocked',
					],
				],
				$custom['version'],
				1
			),
			'logical_forms_entry_validation'
		),
		'Editing a missing-provider field fails safely without replacing its data'
	);

	// Whole-entry limits apply after merging, not only to the individual patch.
	$limit_form  = $ok(
		API::create_form(
			[
				'title'      => 'LForms Answer QA limits',
				'definition' => [
					'fields' => [
						1 => [
							'type' => 'text',
						],
						2 => [
							'type' => 'text',
						],
					],
					'layout' => [
						'rows' => [
							[
								'id'     => 'r_limit',
								'fields' => [
									1,
									2,
								],
							],
						],
					],
				],
			]
		)
	);
	$forms[]     = $limit_form['id'];
	$limit_entry = $ok(
		API::create_entry(
			$limit_form['id'],
			[
				1 => str_repeat( 'a', 600000 ),
			],
			1
		)
	);
	$assert(
		$error(
			API::update_entry(
				$limit_entry['id'],
				[
					'field_values' => [
						2 => str_repeat( 'b', 600000 ),
					],
				],
				1,
				1
			),
			'logical_forms_entry_arguments'
		) && $limit_entry == API::get_entry( $limit_entry['id'] ),
		'A small-enough patch cannot exceed the total saved JSON limit after merging'
	);
	$provider::$suffix = str_repeat( 'x', 1100000 );
	$assert(
		$error(
			$custom_entries->update(
				$custom['id'],
				[
					'field_values' => [
						2 => 'Oversize projection',
					],
				],
				$custom['version'],
				1
			),
			'logical_forms_entry_arguments'
		) && $kept_rows === $indexes(
			$custom['id'],
			2
		),
		'Oversized provider projections fail before replacing saved index rows'
	);

	$event_count = count( $events );
	wp_set_current_user( 0 );
	$assert(
		$error(
			API::update_entry(
				$entry['id'],
				[
					'field_values' => [
						1 => 'Denied',
					],
				],
				$metadata['version'],
				$form['version']
			),
			'logical_forms_forbidden'
		),
		'Answer editing checks management capability independently of input'
	);
	wp_set_current_user( $user );
	$assert( count( $events ) === $event_count, 'Rejected unauthorized edits fire no lifecycle hook' );
	$assert( ! method_exists( API::class, 'submit_form' ), 'Answer editing adds no visitor submission facade' );
} finally {
	wp_set_current_user( $user );
	remove_action( 'logical_forms_entry_updated', $on_updated, 10 );

	foreach ( $filters as $callback ) {
		remove_filter( 'query', $callback );
	}

	$wpdb->query( 'ROLLBACK' );

	foreach ( $forms as $id ) {
		$wpdb->delete(
			Installer::index_table(),
			[
				'form_id' => $id,
			]
		);
		$wpdb->delete(
			Installer::entries_table(),
			[
				'form_id' => $id,
			]
		);
		$wpdb->delete(
			Installer::table(),
			[
				'id' => $id,
			]
		);
	}

	$wpdb->suppress_errors( $prior_errors );
}
$assert( $unchanged_forms === $wpdb->get_results( 'SELECT * FROM ' . Installer::table() . ' ORDER BY id', ARRAY_A ), 'All preexisting forms remain unchanged by the value-editing suite' );
wp_mkdir_p( LFORMS_PATH . 'artifacts/entry-answers' );
file_put_contents(
	LFORMS_PATH . 'artifacts/entry-answers/integration.json',
	wp_json_encode(
		[
			'checks'        => $checks,
			'count'         => count( $checks ),
			'cleaned_forms' => $forms,
		],
		JSON_PRETTY_PRINT
	)
);
echo 'Entry value integration: ' . count( $checks ) . " checks passed; fixtures removed.\n";
