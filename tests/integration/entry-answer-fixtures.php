<?php
/**
 * Independent-process value-editing fixtures; local disposable records only.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path    = LFORMS_PATH . '.cache/entry-answer-fixtures.json';
$mode    = getenv( 'LFORMS_ANSWER_QA_MODE' );
$purpose = getenv( 'LFORMS_ANSWER_QA_PURPOSE' );
$ok      = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$output  = static function ( $result ): void {
	echo wp_json_encode(
		is_wp_error( $result ) ? [
			'error' => $result->get_error_code(),
		] : [
			'result' => $result,
		]
	);
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Clean up existing value fixtures before setup.' );
	}

	$fixtures = [];
	file_put_contents( $path, wp_json_encode( $fixtures ) );

	$names = [
		'contended',
		'form_race',
		'deletion_race',
		'erasure_race',
		'edit_first',
	];

	foreach ( $names as $name ) {
		$form              = $ok(
			API::create_form(
				[
					'title'      => 'LForms Answer Concurrent QA ' . $name . ' ' . wp_generate_uuid4(),
					'definition' => [
						'fields' => [
							1 => [
								'type' => 'text',
							],
							2 => [
								'type' => 'email',
							],
						],
						'layout' => [
							'rows' => [
								[
									'id'     => 'r_concurrent',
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
		$fixtures[ $name ] = [
			'form' => $form,
		];
		file_put_contents( $path, wp_json_encode( $fixtures ) );
		$entry                      = $ok(
			API::create_entry(
				$form['id'],
				[
					1 => 'Original',
					2 => 'original@example.test',
				],
				1
			)
		);
		$fixtures[ $name ]['entry'] = $entry;
		file_put_contents( $path, wp_json_encode( $fixtures ) );
	}

	echo "Answer concurrency fixtures created.\n";
	return;
}

$fixtures = json_decode( file_get_contents( $path ), true );
global $wpdb;

if ( 'cleanup' === $mode ) {
	foreach ( $fixtures as $fixture ) {
		$id    = $fixture['form']['id'];
		$title = $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM %i WHERE id=%d', Installer::table(), $id ) );

		if ( ! str_starts_with( (string) $title, 'LForms Answer Concurrent QA ' ) ) {
			throw new RuntimeException( 'Refusing to clean up an unknown form.' );
		}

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

	unlink( $path );

	foreach ( array_keys( $fixtures ) as $name ) {
		$signals = [
			'ready',
			'release',
		];

		foreach ( $signals as $signal ) {
			$file = LFORMS_PATH . '.cache/answer-' . $signal . '-' . $name;

			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
	}

	echo "Answer concurrency fixtures removed.\n";
	return;
}

if ( ! isset( $fixtures[ $purpose ] ) ) {
	throw new RuntimeException( 'Unknown value fixture purpose.' );
}

$form  = $fixtures[ $purpose ]['form'];
$entry = $fixtures[ $purpose ]['entry'];

if ( 'inspect' === $mode ) {
	$result = API::get_entry( $entry['id'] );
	echo wp_json_encode(
		[
			'entry' => is_wp_error( $result ) ? null : $result,
			'form'  => $ok( API::get_form( $form['id'] ) ),
			'index' => $wpdb->get_results( $wpdb->prepare( 'SELECT field_id,value_text FROM %i WHERE entry_id=%d ORDER BY field_id', Installer::index_table(), $entry['id'] ), ARRAY_A ),
		]
	);
	return;
}

if ( 'edit' === $mode ) {
	$worker  = (int) getenv( 'LFORMS_ANSWER_QA_WORKER' );
	$field_values = 0 === $worker ? [
		1 => 'Editor zero',
	] : [
		2 => 'editor-one@example.test',
	];
	$output(
		API::update_entry(
			$entry['id'],
			[
				'field_values' => $field_values,
			],
			1,
			1
		)
	);
	return;
}

if ( 'paused_edit' === $mode || 'locked_edit' === $mode ) {
	$target   = 'paused_edit' === $mode ? 'START TRANSACTION' : $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', Installer::entries_table(), $entry['id'] );
	$callback = null;
	$callback = static function ( $sql ) use ( &$callback, $target, $purpose ): string {
		if ( $target === $sql ) {
			remove_filter( 'query', $callback );
			file_put_contents( LFORMS_PATH . '.cache/answer-ready-' . $purpose, 'ready' );
			$release  = LFORMS_PATH . '.cache/answer-release-' . $purpose;
			$deadline = microtime( true ) + 15;
			while ( ! file_exists( $release ) ) {
				if ( microtime( true ) > $deadline ) {
					throw new RuntimeException( 'Answer concurrency gate timed out.' );
				}

				usleep( 20000 );
			}
		}

		return $sql;
	};
	add_filter( 'query', $callback );
	$output(
		API::update_entry(
			$entry['id'],
			[
				'field_values' => [
					2 => 'racing-edit@example.test',
				],
			],
			1,
			1
		)
	);
	remove_filter( 'query', $callback );
	return;
}

if ( 'change_form' === $mode ) {
	$output(
		API::update_field(
			$form['id'],
			2,
			[
				'settings' => [
					'required' => true,
				],
			],
			1
		)
	);
	return;
}

if ( 'delete_field' === $mode ) {
	$output(
		API::delete_field(
			$form['id'],
			2,
			1,
			[
				'confirm_delete_fields' => [
					2,
				],
			]
		)
	);
	return;
}

if ( 'erase_entry' === $mode ) {
	$output( API::delete_entry( $entry['id'], 1 ) );
}
