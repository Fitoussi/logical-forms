<?php
/**
 * Disposable HTTP/concurrent submission fixtures with an explicit cleanup ledger.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$path = LFORMS_PATH . '.cache/submission-fixtures.json';
$mode = getenv( 'LFORMS_SUBMISSION_QA_MODE' );
$ok   = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() );
	}

	return $result;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'A submission fixture ledger already exists.' );
	}

	$fixture = [
		'forms'  => [],
		'page'   => 0,
		'cookie' => bin2hex( random_bytes( 32 ) ),
	];
	umask( 0077 );

	$titles = [
		'Browser',
		'Concurrent',
	];

	foreach ( $titles as $title ) {
		$form               = $ok(
			API::create_form(
				[
					'title'      => 'Submission QA ' . $title . ' ' . wp_generate_uuid4(),
					'status'     => 'active',
					'definition' => [
						'fields' => [
							1 => [
								'type'     => 'text',
								'settings' => [
									'label'    => 'Your name',
									'required' => true,
								],
							],
							2 => [
								'type'     => 'email',
								'settings' => [
									'label'    => 'Email',
									'required' => true,
								],
							],
							3 => [
								'type'     => 'paragraph',
								'settings' => [
									'label' => 'Message',
								],
							],
						],
						'layout' => [
							'rows' => [
								[
									'id'     => 'r_identity',
									'fields' => [
										1,
										2,
									],
								],
								[
									'id'     => 'r_message',
									'fields' => [
										3,
									],
								],
							],
						],
					],
				]
			)
		);
		$fixture['forms'][] = $form['id'];
		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	$page               = wp_insert_post(
		[
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Logical Forms submission QA',
			'post_name'    => 'lforms-submission-qa-' . bin2hex( random_bytes( 4 ) ),
			'post_content' => '[logical_forms id="' . $fixture['forms'][0] . '"]',
		],
		true
	);
	$fixture['page']    = $ok( $page );
	$fixture['url']     = get_permalink( $page );
	$fixture['preview'] = \LogicalForms\Frontend\Controller::preview_url( $fixture['forms'][0] );
	wp_set_current_user( 0 );
	$_COOKIE[ Browser::COOKIE ] = $fixture['cookie'];
	$form                       = $ok( Loader::forms()->get_public( $fixture['forms'][1] ) );
	$request                    = $ok( Browser::issue( $form ) );
	$request['complete']        = $request['token'];
	$request['website']         = '';
	$fixture['request']         = $request;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo "Submission fixtures ready.\n";
	return;
}

if ( ! file_exists( $path ) ) {
	throw new RuntimeException( 'No submission fixture ledger exists.' );
}

$fixture = json_decode( file_get_contents( $path ), true );

if ( 'worker' === $mode ) {
	wp_set_current_user( 0 );
	$_COOKIE[ Browser::COOKIE ] = $fixture['cookie'];
	$field_value                     = getenv( 'LFORMS_QA_ANSWER' ) ?: 'Concurrent';
	$events                     = [];
	add_action(
		'logical_forms_entry_created',
		static function () use ( &$events ) {
			$events[] = 'created';
		}
	);
	add_action(
		'logical_forms_submission_accepted',
		static function () use ( &$events ) {
			$events[] = 'accepted';
		}
	);
	$result = Loader::submissions()->submit(
		$fixture['request'],
		[
			1 => $field_value,
			2 => 'worker@example.test',
			3 => 'Concurrent message',
		]
	);
	echo wp_json_encode(
		is_wp_error( $result ) ? [
			'error' => $result->get_error_code(),
		] : array_merge(
			$result,
			[ 'events' => $events ]
		)
	) . "\n";
	return;
}

if ( 'snapshot' === $mode ) {
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,field_values,version,origin FROM %i WHERE form_id=%d ORDER BY id', Installer::entries_table(), $fixture['forms'][0] ), ARRAY_A );
	echo wp_json_encode( $rows ) . "\n";
	return;
}

if ( 'cleanup' === $mode ) {
	// Delete only receipts whose stored target is one of these fixture forms.
	$options = $wpdb->get_results( "SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name LIKE '_transient_lforms_receipt_%'", ARRAY_A );

	foreach ( $options as $option ) {
		$value = maybe_unserialize( $option['option_value'] );

		if ( is_array( $value ) && in_array( $value['form_id'] ?? null, $fixture['forms'], true ) ) {
			delete_transient( substr( $option['option_name'], strlen( '_transient_' ) ) );
		}
	}

	foreach ( $fixture['forms'] as $id ) {
		$wpdb->delete( \LogicalForms\Actions\RunStorage::table(), [ 'form_id' => $id ] );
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

	if ( $fixture['page'] ) {
		wp_delete_post( $fixture['page'], true );
	}

	unlink( $path );
	echo "Submission fixtures and their receipts removed.\n";
}
