<?php
/**
 * Submit component acceptance and disposable browser fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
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
$ledger   = LFORMS_PATH . '.cache/submit-button-fixture.json';
$output   = LFORMS_PATH . 'artifacts/submit-button/';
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

if ( 'cleanup' === getenv( 'LFORMS_BUTTON_QA_MODE' ) ) {
	$fixture = json_decode( file_get_contents( $ledger ), true );
	$form    = API::get_form( $fixture['id'] );

	if ( is_wp_error( $form ) || ! str_starts_with( $form['title'], 'Submit button QA' ) ) {
		throw new RuntimeException( 'Fixture ownership check failed.' );
	}

	if ( ! empty( $fixture['post'] ) ) {
		$post = get_post( $fixture['post'] );

		if ( ! $post || '[logical_forms id="' . $fixture['id'] . '"]' !== $post->post_content ) {
			throw new RuntimeException( 'Submit button page ownership check failed.' );
		}

		wp_delete_post( $post->ID, true );
	}

	$wpdb->delete( \LogicalForms\Actions\RunStorage::table(), [ 'form_id' => $fixture['id'] ] );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id=%d', Installer::index_table(), $fixture['id'] ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id=%d', Installer::entries_table(), $fixture['id'] ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id=%d', Installer::table(), $fixture['id'] ) );
	WP_Session_Tokens::get_instance( $fixture['user'] )->destroy( $fixture['token'] );
	$before    = json_decode( file_get_contents( $output . 'site-before.json' ), true );
	$preserved = $before === $snapshot();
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
	throw new RuntimeException( 'Clean the existing submit-button ledger before rerunning.' );
}

file_put_contents( $output . 'site-before.json', wp_json_encode( $snapshot() ) );
$checks  = [];
$assert  = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok      = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$form    = $ok(
	API::create_form(
		[
			'title'  => 'Submit button QA',
			'status' => 'active',
		]
	)
);
$expiry  = time() + HOUR_IN_SECONDS;
$token   = WP_Session_Tokens::get_instance( get_current_user_id() )->create( $expiry );
$fixture = [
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
$assert( 'left' === $form['definition']['settings']['button_alignment'] && ! isset( $form['definition']['settings']['button_width'] ), 'Additive layout defaults preserve existing button appearance' );
$definition = $form['definition'];
$alignments = [
	'left',
	'center',
	'right',
];

foreach ( $alignments as $alignment ) {
	$form = $ok(
		API::update_form_settings(
			$form['id'],
			[
				'settings' => [
					'button_alignment' => $alignment,
				],
			],
			$form['version']
		)
	);
	$html = $ok( Loader::renderer()->preview( $form['id'] ) );
	$assert( str_contains( $html, 'logical-forms-button-' . $alignment ) && str_contains( $html, 'type="submit"' ), 'Active saved Preview uses the submit alignment ' . $alignment );
}

$invalids = [
	[
		'button_alignment' => 'sideways',
	],
	[
		'button_width' => '100%',
	],
	[
		'button_alignment' => [],
	],
];

foreach ( $invalids as $invalid ) {
	$result = API::update_form_settings(
		$form['id'],
		[
			'settings' => $invalid,
		],
		$form['version']
	);
	$assert( is_wp_error( $result ) && API::get_form( $form['id'] )['version'] === $form['version'], 'Invalid layout fails atomically: ' . array_key_first( $invalid ) );
}

$held = $form['version'];
$form = $ok(
	API::update_form_settings(
		$form['id'],
		[
			'settings' => [
				'submit_label'     => 'Send & message',
				'processing_label' => 'Sending QA…',
				'button_class'     => 'qa-button',
			],
		],
		$held
	)
);
$assert(
	'logical_forms_conflict' === API::update_form_settings(
		$form['id'],
		[
			'settings' => [
				'submit_label' => 'Stale button',
			],
		],
		$held
	)->get_error_code(),
	'Button edits retain held-version conflict checks'
);
$html = $ok( API::render_form( $form['id'] ) );
$assert( str_contains( $html, 'data-processing-label="Sending QA…"' ) && str_contains( $html, 'class="qa-button"' ) && str_contains( $html, '>Send &amp; message</button>' ), 'Public rendering applies escaped text, processing label and CSS classes' );
$assert( $definition['fields'] === $form['definition']['fields'] && $definition['layout'] === $form['definition']['layout'] && 1 === $form['next_field_id'], 'Button configuration creates no value field, layout row or numeric allocation' );
$form = $ok(
	API::update_form_settings(
		$form['id'],
		[
			'settings' => [
				'submit_label'     => 'Submit',
				'processing_label' => 'Sending…',
				'button_class'     => '',
				'button_alignment' => 'left',
			],
		],
		$form['version']
	)
);

$fixture['post'] = $ok(
	wp_insert_post(
		[
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Submit button QA ' . $form['id'],
			'post_content' => '[logical_forms id="' . $form['id'] . '"]',
		],
		true
	)
);
$fixture['url']  = get_permalink( $fixture['post'] );
file_put_contents( $ledger, wp_json_encode( $fixture ) );
file_put_contents( $output . 'integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo wp_json_encode(
	[
		'passed'     => count( $checks ),
		'fixture_id' => $form['id'],
	]
);
