<?php
/**
 * Isolated helper behavior with a recording Forms boundary, without a database.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI || defined( 'WPINC' ) ) {
	exit;
}

require dirname( __DIR__ ) . '/bootstrap.php';
require dirname( __DIR__, 5 ) . '/wp-includes/class-wp-error.php';

/**
 * Keep this standalone test's messages unchanged.
 *
 * @param string $text   Message.
 * @param string $domain Translation domain.
 *
 * @return string Message.
 */
function __( string $text, string $domain ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Minimal standalone translation boundary.
	return $text;
}

/**
 * Recognize real WordPress error objects without loading its runtime.
 *
 * @param mixed $value Candidate result.
 *
 * @return bool Whether it is an error.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * WordPress error notifications have no listeners in this isolated process.
 *
 * @param mixed ...$args Ignored notification arguments.
 *
 * @return void
 */
function do_action( ...$args ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- No runtime is loaded.
}

/**
 * Supply deterministic unique identities to the real helper.
 *
 * @return string UUID-shaped identity.
 */
function wp_generate_uuid4(): string {
	static $sequence = 0;
	return '00000000-0000-4000-8000-' . str_pad( dechex( ++$sequence ), 12, '0', STR_PAD_LEFT );
}

/**
 * Record the existing service boundary, deliberately without reimplementing validation.
 */
final class LogicalFormsInstanceBoundary {

	/**
	 * In-memory input/output record for the isolated helper test.
	 *
	 * @var array
	 */
	public array $record;

	/**
	 * Calls crossing the actual Forms::update boundary.
	 *
	 * @var array
	 */
	public array $writes = [];

	/**
	 * Optional controlled shared-service failure.
	 *
	 * @var WP_Error|null
	 */
	public ?WP_Error $failure = null;

	/**
	 * Read the isolated record through the editable Forms boundary.
	 *
	 * @param int $id Requested form identity.
	 *
	 * @return array|WP_Error Record or not found.
	 */
	public function get( int $id ) {
		return $this->get_configuration( $id );
	}

	/**
	 * Read the isolated record through the server-side configuration boundary.
	 *
	 * @param int $id Requested form identity.
	 *
	 * @return array|WP_Error Record or not found.
	 */
	public function get_configuration( int $id ) {
		return $id === $this->record['id'] ? $this->record : new WP_Error(
			'absent',
			'Missing form.',
			[
				'status' => 404,
			]
		);
	}

	/**
	 * Supply the validator boundary without duplicating provider logic.
	 *
	 * @param array $field Candidate instance.
	 *
	 * @return array Unmodified candidate for helper-only tests.
	 */
	public function prepare_field( array $field ): array {
		return $field;
	}

	/**
	 * Supply deterministic numeric reservations in this isolated fixture.
	 *
	 * @param int $id Form identity.
	 * @param int $version Held version.
	 *
	 * @return array Isolated reservation.
	 */
	public function allocate_field_id( int $id, int $version ): array {
		static $next = 2;
		$this->record['next_field_id'] = $next + 1;
		return [
			'field_id' => $next++,
			'token'    => 'test-only',
		];
	}

	/**
	 * Record exactly what the helper delegates, without validating it here.
	 *
	 * @param int   $id      Form identity.
	 * @param array $changes Complete changes passed to the shared service.
	 * @param int   $version Held version supplied by the caller.
	 *
	 * @return array|WP_Error Fixture record or controlled failure.
	 */
	public function update( int $id, array $changes, int $version ) {
		$this->writes[] = [
			'id'      => $id,
			'changes' => $changes,
			'version' => $version,
		];

		if ( $this->failure ) {
			return $this->failure;
		}

		$this->record = array_replace(
			$this->record,
			$changes,
			[ 'version' => $version + 1 ]
		);
		return $this->record;
	}
}

// Load the real helper against the recording boundary in this process only.
class_alias( LogicalFormsInstanceBoundary::class, LogicalForms\Forms::class );
$boundary         = new LogicalFormsInstanceBoundary();
$boundary->record = [
	'id'            => 5,
	'version'       => 1,
	'next_field_id' => 2,
	'title'         => 'Unchanged',
	'definition'    => [
		'fields'   => [
			1 => [
				'type'     => 'email',
				'settings' => [
					'label'    => 'Email',
					'required' => true,
					'help'     => 'Keep',
				],
			],
		],
		'layout'   => [
			'rows' => [
				[
					'id'     => 'r_a',
					'fields' => [
						1,
					],
				],
			],
		],
		'settings' => [
			'submit_label' => 'Send',
		],
	],
];
// The recording boundary bypasses registration; only capability reads are needed.
$registry = new LogicalForms\Fields\Registry();
$types_property = new ReflectionProperty( $registry, 'types' );

if ( PHP_VERSION_ID < 80100 ) {
	$types_property->setAccessible( true );
}

$types_property->setValue( $registry, [
	'text'  => new LogicalForms\Fields\Text(),
	'email' => new LogicalForms\Fields\Email()
] );
$helper = new LogicalForms\Forms\FieldInstances( $boundary, $registry );
$checks           = [];
$assert           = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$failed           = static function ( $result, int $status ): bool {
	return is_wp_error( $result ) && $status === $result->get_error_data()['status'];
};
$get_version      = static function () use ( $boundary ): int {
	return $boundary->record['version'];
};

$assert( 'Email' === $helper->get( 5, 1 )['settings']['label'] && [] === $boundary->writes, 'Read returns stored configuration without a write' );
$assert( $failed( $helper->get( 6, 1 ), 404 ), 'Read propagates shared form lookup failure' );
$assert( $failed( $helper->get( 5, 'F_A' ), 400 ) && $failed( $helper->get( 5, 99999 ), 404 ), 'Exact field lookup rejects invalid and missing keys' );
$appended = $helper->add(
	5,
	[
		'type'     => 'text',
		'settings' => [
			'label' => 'Text',
		],
	],
	[],
	$get_version()
);
$key      = $appended['field_id'];
$assert(
	$appended['form']['definition']['layout']['rows'][1]['fields'] === [
		$key,
	],
	'Default append creates a new bottom row'
);
$assert(
	1 === $boundary->writes[0]['version'] && [
		'definition',
		'field_tokens',
	] === array_keys( $boundary->writes[0]['changes'] ),
	'Writes delegate the held version and whole definition to Forms::update'
);
$before = $helper->add(
	5,
	[
		'type' => 'text',
	],
	[
		'kind'   => 'row',
		'before' => 'r_a',
	],
	$get_version()
);
$assert(
	$before['form']['definition']['layout']['rows'][0]['fields'] === [
		$before['field_id'],
	],
	'Row insertion respects the before target'
);
$left  = $helper->add(
	5,
	[
		'type' => 'text',
	],
	[
		'kind'  => 'beside',
		'field' => 1,
		'side'  => 'left',
	],
	$get_version()
);
$right = $helper->add(
	5,
	[
		'type' => 'text',
	],
	[
		'kind'  => 'beside',
		'field' => 1,
		'side'  => 'right',
	],
	$get_version()
);
$assert(
	$right['form']['definition']['layout']['rows'][1]['fields'] === [
		$left['field_id'],
		1,
		$right['field_id'],
	],
	'Left and right insertions preserve neighboring order and row identity'
);
$helper->add(
	5,
	[
		'type' => 'text',
	],
	[
		'kind'  => 'beside',
		'field' => 1,
		'side'  => 'right',
	],
	$get_version()
);
$held   = $boundary->record;
$writes = count( $boundary->writes );
$assert(
	$failed(
		$helper->add(
			5,
			[
				'type' => 'text',
			],
			[
				'kind'  => 'beside',
				'field' => 1,
				'side'  => 'right',
			],
			$get_version()
		),
		400
	) && $held === $boundary->record && $writes === count( $boundary->writes ),
	'A fifth side insertion is rejected before crossing the write boundary'
);

$placements = [
	[
		'kind' => 'row',
	],
	[
		'kind'   => 'row',
		'before' => 'missing',
	],
	[
		'kind'   => 'row',
		'before' => null,
		'extra'  => 1,
	],
	[
		'kind'   => 'row',
		'before' => [],
	],
	[
		'kind'  => 'beside',
		'field' => $key,
		'side'  => 'above',
	],
	[
		'kind'  => 'beside',
		'field' => 'missing',
		'side'  => 'left',
	],
	[
		'kind' => [],
	],
];

foreach ( $placements as $placement ) {
	$assert(
		$failed(
			$helper->add(
				5,
				[
					'type' => 'text',
				],
				$placement,
				$get_version()
			),
			400
		) && $writes === count( $boundary->writes ),
		'Invalid placement cannot reach persistence'
	);
}

$patched = $helper->update(
	5,
	1,
	[
		'settings' => [
			'required' => false,
			'label'    => 'Reply',
		],
	],
	$get_version()
);
$assert(
	[
		'label'    => 'Reply',
		'required' => false,
		'help'     => 'Keep',
	] === $patched['form']['definition']['fields'][1]['settings'],
	'Settings patches preserve unspecified values and native false'
);
$assert( $held['definition']['layout'] === $patched['form']['definition']['layout'] && 'Unchanged' === $patched['form']['title'] && 'Send' === $patched['form']['definition']['settings']['submit_label'], 'Field patches preserve layout and form metadata/settings' );
$writes = count( $boundary->writes );
$assert(
	$failed(
		$helper->update(
			5,
			1,
			[
				'settings' => null,
			],
			$get_version()
		),
		400
	) && count( $boundary->writes ) === $writes,
	'Malformed settings never reach the write boundary'
);
$assert(
	$failed(
		$helper->add(
			5,
			[
				'type' => 'text',
			],
			[],
			1
		),
		409
	) && $failed(
		$helper->update(
			5,
			1,
			[],
			1
		),
		409
	) && $failed(
		$helper->delete(
			5,
			1,
			1
		),
		409
	) && count( $boundary->writes ) === $writes,
	'Every mutation rejects a stale version before a write'
);
$boundary->failure = new WP_Error(
	'storage',
	'Shared failure.',
	[
		'status' => 503,
	]
);
$held              = $boundary->record;
$assert( $helper->delete( 5, $key, $get_version() ) === $boundary->failure && $held === $boundary->record, 'A shared-service failure is returned intact without a second write path' );
$boundary->failure = null;
$deleted           = $helper->delete( 5, $key, $get_version() );
$assert( ! isset( $deleted['form']['definition']['fields'][ $key ] ) && count( $deleted['form']['definition']['layout']['rows'] ) === 2, 'Delete removes the instance and its empty row' );
$deleted = $helper->delete( 5, 1, $get_version() );
$assert( 'r_a' === $deleted['form']['definition']['layout']['rows'][1]['id'] && 3 === count( $deleted['form']['definition']['layout']['rows'][1]['fields'] ), 'Delete in a shared row retains that row and compacts its references' );

foreach ( array_keys( $boundary->record['definition']['fields'] ) as $field_key ) {
	$helper->delete( 5, $field_key, $get_version() );
}

$assert( [] === $boundary->record['definition']['fields'] && [] === $boundary->record['definition']['layout']['rows'] && 'Send' === $boundary->record['definition']['settings']['submit_label'], 'Removing all instances produces an empty form with its settings retained' );
$report = [
	'passed'   => count( $checks ),
	'checks'   => $checks,
	'boundary' => 'Recording Forms substitute; no database, capability, provider-validation or SQL claims.',
];
$artifact_directory = dirname( __DIR__, 2 ) . '/artifacts/field-instances';

if ( ! is_dir( $artifact_directory ) ) {
	mkdir( $artifact_directory, 0700, true );
}

file_put_contents( $artifact_directory . '/unit.json', json_encode( $report, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " isolated field-instance checks passed.\n";
