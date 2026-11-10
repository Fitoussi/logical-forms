<?php
/**
 * Submit component acceptance and disposable browser fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Forms\Grid;
use LogicalForms\Forms\Definition;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$ledger   = LFORMS_PATH . '.cache/grid-fixture.json';
$output   = LFORMS_PATH . 'artifacts/grid/';
$tables   = [
	Installer::table(),
	Installer::entries_table(),
	Installer::index_table(),
];
$snapshot = static function () use ( $wpdb, $tables ) {
	$rows = [];

	foreach ( $tables as $table ) {
		$rows[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
	}

	return $rows;
};

if ( 'cleanup' === getenv( 'LFORMS_GRID_QA_MODE' ) ) {
	$fixture = json_decode( file_get_contents( $ledger ), true );
	copy( $output . 'site-before.json', $output . 'site-before-' . $fixture['id'] . '.json' );
	$form = API::get_form( $fixture['id'] );

	if ( is_wp_error( $form ) || ! str_starts_with( $form['title'], 'Grid QA' ) ) {
		throw new RuntimeException( 'Fixture ownership check failed.' );
	}

	$wpdb->delete( \LogicalForms\Actions\RunStorage::table(), [ 'form_id' => $fixture['id'] ] );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id=%d', Installer::index_table(), $fixture['id'] ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id=%d', Installer::entries_table(), $fixture['id'] ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id=%d', Installer::table(), $fixture['id'] ) );
	WP_Session_Tokens::get_instance( $fixture['user'] )->destroy( $fixture['token'] );
	$before    = json_decode( file_get_contents( $output . 'site-before.json' ), true );
	$after     = $snapshot();
	$preserved = $before === $after;
	file_put_contents( $output . 'site-after-' . $fixture['id'] . '.json', wp_json_encode( $after ) );
	file_put_contents(
		$output . 'site-preservation.json',
		wp_json_encode(
			[
				'preexisting_rows_unchanged' => $preserved,
				'fixture_removed'            => $fixture['id'],
			],
			JSON_PRETTY_PRINT
		)
	);
	unlink( $ledger );

	if ( ! $preserved ) {
		throw new RuntimeException( 'Preexisting rows changed; inspect without restoring other work.' );
	}

	echo "Fixture/session removed; preexisting rows unchanged.\n";
	return;
}

if ( file_exists( $ledger ) ) {
	throw new RuntimeException( 'Clean the existing grid ledger before rerunning.' );
}

file_put_contents( $output . 'site-before.json', wp_json_encode( $snapshot() ) );
$checks     = [];
$assert     = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok         = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$definition = [
	'fields' => [
		1 => [
			'type'     => 'text',
			'settings' => [
				'label' => 'First',
			],
		],
		2 => [
			'type'     => 'text',
			'settings' => [
				'label' => 'Second',
			],
		],
		3 => [
			'type'     => 'text',
			'settings' => [
				'label' => 'Third',
			],
		],
		4 => [
			'type'     => 'email',
			'settings' => [
				'label' => 'Email',
			],
		],
	],
	'layout' => [
		'rows' => [
			[
				'id'     => 'three_fields',
				'fields' => [
					1,
					2,
					3,
				],
			],
			[
				'id'     => 'single_field',
				'fields' => [
					4,
				],
			],
		],
	],
];
$form       = $ok(
	API::create_form(
		[
			'title'      => 'Grid QA',
			'status'     => 'active',
			'definition' => $definition,
		]
	)
);
$expiry     = time() + HOUR_IN_SECONDS;
$token      = WP_Session_Tokens::get_instance( get_current_user_id() )->create( $expiry );
$fixture    = [
	'id'      => $form['id'],
	'user'    => get_current_user_id(),
	'token'   => $token,
	'cookies' => [],
];
$schemes = [
	AUTH_COOKIE        => 'auth',
	SECURE_AUTH_COOKIE => 'secure_auth',
	LOGGED_IN_COOKIE   => 'logged_in',
];

foreach ( $schemes as $name => $scheme ) {
	$fixture['cookies'][] = [
		'name'     => $name,
		'value'    => wp_generate_auth_cookie( get_current_user_id(), $expiry, $scheme, $token ),
		'domain'   => 'gmwdev.local',
		'path'     => '/',
		'expires'  => $expiry,
		'httpOnly' => true,
		'secure'   => false,
		'sameSite' => 'Lax',
	];
}

umask( 0077 );
file_put_contents( $ledger, wp_json_encode( $fixture ) );

$original = $form['definition'];
$raw      = $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', Installer::table(), $form['id'] ) );
$read     = $ok( API::get_form( $form['id'] ) );
$assert(
	Grid::spans( $read['definition']['layout']['rows'][0] ) === [
		1 => 4,
		2 => 4,
		3 => 4,
	],
	'New row shorthand saves explicit equal 12-column widths'
);
$assert( $raw === $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', Installer::table(), $form['id'] ) ), 'Reading canonical widths does not write storage' );
$document                               = $form['definition'];
$document['layout']['rows'][0]['spans'] = [
	1 => 3,
	2 => 4,
	3 => 3,
];
$document['layout']['rows'][1]['spans'] = [
	4 => 5,
];
$form                                   = $ok(
	API::update_form(
		$form['id'],
		[
			'definition' => $document,
		],
		$form['version']
	)
);
$assert( $form['definition']['layout'] === $document['layout'], '3+4+3 and a single five-column field persist without stretching' );
$html = $ok( Loader::renderer()->preview( $form['id'] ) );
$assert( substr_count( $html, 'data-field-id=' ) === 4 && ! str_contains( $html, 'logical-forms-cell' ) && str_contains( $html, 'logical-forms-span-5' ), 'Saved Preview uses direct explicit-width fields' );

$spans_2 = [
	[
		1 => 2,
		2 => 4,
		3 => 4,
	],
	[
		1 => 6,
		2 => 4,
		3 => 3,
	],
	[
		1 => '3',
		2 => 4,
		3 => 3,
	],
	[
		1 => 3.5,
		2 => 4,
		3 => 3,
	],
	[
		1 => 3,
		2 => 4,
	],
	[
		1  => 3,
		2  => 4,
		99 => 3,
	],
];

foreach ( $spans_2 as $spans ) {
	$bad                               = $document;
	$bad['layout']['rows'][0]['spans'] = $spans;
	$result                            = API::update_form(
		$form['id'],
		[
			'definition' => $bad,
		],
		$form['version']
	);
	$assert( is_wp_error( $result ) && API::get_form( $form['id'] )['version'] === $form['version'], 'Invalid explicit map rejected atomically: ' . wp_json_encode( $spans ) );
	$assert( ! Definition::readable( $bad ), 'Corrupt widths are rejected by provider-free reads' );
}

$held = $form['version'];
$form = $ok(
	API::update_form_settings(
		$form['id'],
		[
			'settings' => [
				'button_span' => 12,
			],
		],
		$held
	)
);
$assert(
	'logical_forms_conflict' === API::update_form(
		$form['id'],
		[
			'definition' => $document,
		],
		$held
	)->get_error_code(),
	'Grid saves retain held-version conflict checks'
);
$assert( str_contains( $ok( Loader::renderer()->preview( $form['id'] ) ), 'logical-forms-button-span-12' ), 'Full-width Submit uses its form-owned setting' );

$spans_3 = [
	2,
	3,
	6,
	11,
	13,
	'12',
	6.5,
];

foreach ( $spans_3 as $span ) {
	$assert(
		is_wp_error(
			API::update_form_settings(
				$form['id'],
				[
					'settings' => [
						'button_span' => $span,
					],
				],
				$form['version']
			)
		),
		'Invalid button span rejected: ' . wp_json_encode( $span )
	);
}

$additional_values = [
	'description',
	'show_title',
	'show_description',
	'honeypot',
	'require_login',
	'login_message',
	'submission_method',
	'description_position',
	'validation_position',
	'sub_label_position',
	'form_class',
];
$input = [
	'form_id'  => (string) $form['id'],
	'version'  => (string) $form['version'],
	'nonce'    => wp_create_nonce( 'lforms_general:' . $form['id'] ),
	'complete' => '1',
	'title'    => $form['title'],
	'status'   => $form['status'],
	'settings' => array_map(
		static function ( $value ) {
			return is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		},
		array_intersect_key( $form['definition']['settings'], array_flip( $additional_values ) )
	),
];
$form  = $ok( ( new FormSettings() )->process( $input, $form['id'] ) );
$assert( 12 === $form['definition']['settings']['button_span'], 'General Settings preserves Full width by leaving builder settings out of its patch' );
$added = $ok(
	API::add_field(
		$form['id'],
		[
			'type' => 'text',
		],
		[
			'kind'  => 'beside',
			'field' => 1,
			'side'  => 'right',
		],
		$form['version']
	)
);
$form  = $added['form'];
$assert( array_sum( $form['definition']['layout']['rows'][0]['spans'] ) === 12 && count( $form['definition']['layout']['rows'][0]['fields'] ) === 4, 'PHP field insertion respects spare space and bounded neighboring widths' );
$before_remove = $form['definition']['layout']['rows'][0]['spans'];
$deleted       = $ok( API::delete_field( $form['id'], $added['field_id'], $form['version'] ) );
$form          = $deleted['form'];
unset( $before_remove[ $added['field_id'] ] );
$assert( $before_remove === $form['definition']['layout']['rows'][0]['spans'], 'PHP field deletion removes its span while preserving remaining widths' );
$form = $ok(
	API::update_form(
		$form['id'],
		[
			'definition' => $original,
		],
		$form['version']
	)
);
$assert( $form['definition']['fields'] === $original['fields'], 'Browser fixture resets only its own layout and retains original value fields' );
file_put_contents( $output . 'integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo wp_json_encode(
	[
		'passed'     => count( $checks ),
		'fixture_id' => $form['id'],
	]
);
