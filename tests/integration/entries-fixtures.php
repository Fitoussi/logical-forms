<?php
/**
 * Disposable fixtures and independent-process entry writers for local acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path   = LFORMS_PATH . '.cache/entries-fixtures.json';
$mode   = getenv( 'LFORMS_QA_MODE' );
$unwrap = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Clean up existing test-owned entry fixtures before creating more.' );
	}

	$fixture = [
		'forms'   => [],
		'entries' => [],
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );

	$purposes = [
		'browser',
		'concurrent',
		'race',
		'control',
	];

	foreach ( $purposes as $purpose ) {
		$form                         = $unwrap(
			API::create_form(
				[
					'title'      => 'LForms Entry QA ' . $purpose . ' ' . wp_generate_uuid4(),
					'definition' => [
						'fields' => [
							1 => [
								'type' => 'text',
							],
							2 => [
								'type' => 'email',
							],
							3 => [
								'type' => 'paragraph',
							],
						],
						'layout' => [
							'rows' => [
								[
									'id'     => 'r_one',
									'fields' => [
										1,
										2,
									],
								],
								[
									'id'     => 'r_two',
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
		$fixture['forms'][ $purpose ] = $form['id'];
		file_put_contents( $path, wp_json_encode( $fixture ) );

		if ( 'concurrent' !== $purpose ) {
			$field_values_2 = [
				[
					1 => 'Alice',
					2 => 'alice@example.test',
					3 => 'Hello',
				],
				[
					1 => 'Bob',
					2 => '',
					3 => 'World',
				],
				[
					1 => 'No email',
				],
			];

			foreach ( $field_values_2 as $field_values ) {
				$entry                            = $unwrap( API::create_entry( $form['id'], $field_values, 1 ) );
				$fixture['entries'][ $purpose ][] = $entry;
			}
		}

		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	echo "Entry acceptance fixtures created.\n";
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
global $wpdb;

if ( 'inspect' === $mode ) {
	$output = [
		'forms'   => [],
		'entries' => [],
		'index'   => [],
	];

	foreach ( $fixture['forms'] as $purpose => $id ) {
		$output['forms'][ $purpose ]   = $unwrap( API::get_form( $id ) );
		$output['entries'][ $purpose ] = $unwrap(
			API::query_entries(
				[
					'form_id' => $id,
					'status'  => 'all',
					'include' => 'full',
					'orderby' => 'id',
					'order'   => 'ASC',
				]
			)
		)['items'];
		$output['index'][ $purpose ]   = $wpdb->get_results( $wpdb->prepare( 'SELECT entry_id,field_id,component,ordinal,value_text FROM %i WHERE form_id=%d ORDER BY id', Installer::index_table(), $id ), ARRAY_A );
	}

	echo wp_json_encode( $output );
	return;
}

if ( 'worker' === $mode ) {
	$index    = (int) getenv( 'LFORMS_QA_WORKER' );
	$conflict = '1' === getenv( 'LFORMS_QA_CONFLICT' );
	$result   = API::create_entry(
		$fixture['forms']['concurrent'],
		[
			1 => $conflict ? 'Writer ' . $index : 'Shared value',
		],
		1,
		[
			'request_key' => $conflict ? 'concurrent-conflict' : 'concurrent-identical',
		]
	);
	echo wp_json_encode(
		is_wp_error( $result ) ? [
			'error' => $result->get_error_code(),
		] : [
			'id' => $result['id'],
		]
	);
	return;
}

if ( 'race_cleanup' === $mode ) {
	$callback = static function ( $sql ) use ( $fixture ): string {
		if ( str_starts_with( $sql, 'SELECT * FROM `' . Installer::entries_table() . '` WHERE form_id=' . $fixture['forms']['race'] ) ) {
			file_put_contents( LFORMS_PATH . '.cache/entries-race-ready', 'locked' );
			usleep( 2000000 );
		}

		return $sql;
	};
	add_filter( 'query', $callback );
	$result = API::delete_field(
		$fixture['forms']['race'],
		2,
		1,
		[
			'confirm_delete_fields' => [
				2,
			],
		]
	);
	remove_filter( 'query', $callback );
	echo wp_json_encode(
		is_wp_error( $result ) ? [
			'error' => $result->get_error_code(),
		] : [
			'saved' => true,
		]
	);
	return;
}

if ( 'race_create' === $mode ) {
	$result = API::create_entry(
		$fixture['forms']['race'],
		[
			1 => 'Late',
			2 => 'late@example.test',
		],
		1
	);
	echo wp_json_encode(
		is_wp_error( $result ) ? [
			'error' => $result->get_error_code(),
		] : [
			'id' => $result['id'],
		]
	);
	return;
}

if ( 'cleanup' === $mode ) {
	foreach ( $fixture['forms'] as $id ) {
		$title = $wpdb->get_var( $wpdb->prepare( 'SELECT title FROM %i WHERE id=%d', Installer::table(), $id ) );

		if ( ! str_starts_with( (string) $title, 'LForms Entry QA ' ) ) {
			throw new RuntimeException( 'Refusing to delete a nonfixture form.' );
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

	if ( file_exists( LFORMS_PATH . '.cache/entries-race-ready' ) ) {
		unlink( LFORMS_PATH . '.cache/entries-race-ready' );
	}

	echo "Entry acceptance fixtures removed.\n";
}
