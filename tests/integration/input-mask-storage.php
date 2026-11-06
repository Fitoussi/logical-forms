<?php
/**
 * Disposable input-mask API/HTTP fixtures with ownership checks and cleanup.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path = LFORMS_PATH . '.cache/input-mask/fixture.json';
$mode = getenv( 'LFORMS_MASK_QA_MODE' );
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'A mask fixture already exists.' );
	}

	$form = $ok( API::create_form( [
		'title'  => 'Input mask QA 2026-10-31',
		'status' => 'active',
	] ) );
	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	file_put_contents( $path, wp_json_encode( [ 'form_id' => $form['id'] ] ) );
	$fields = [
		[
			'type'     => 'text',
			'settings' => [
				'label'           => 'SSN code',
				'input_mask'      => '999-99-9999',
				'required'        => true,
				'invalid_message' => 'Check the mask.',
			],
		],
		[
			'type'     => 'text',
			'settings' => [
				'label'      => 'ZIP code',
				'input_mask' => '99999[-9999]',
			],
		],
		[
			'type'     => 'text',
			'settings' => [
				'label'      => 'Product code',
				'input_mask' => 'aa-9999',
			],
		],
		[
			'type'              => 'text',
			'settings'          => [
				'label'      => 'Conditional code',
				'input_mask' => '99-99',
				'required'   => true,
			],
			'conditional_logic' => [
				'enabled'  => true,
				'action'   => 'show',
				'relation' => 'all',
				'rules'    => [
					[
						'field'    => 2,
						'input'    => '',
						'operator' => 'is',
						'value'    => '01234',
					],
				],
			],
		],
		[
			'type'     => 'text',
			'settings' => [
				'label'      => 'Internal code',
				'visibility' => 'internal',
				'input_mask' => '99-99',
				'default'    => '07-08',
			],
		],
	];

	foreach ( $fields as $field ) {
		$result = $ok( API::add_field( $form['id'], $field, [], $form['version'] ) );
		$form   = $result['form'];
	}

	$page = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Input mask QA 2026-10-31',
		'post_name'    => 'lforms-mask-qa-' . wp_generate_password( 8, false, false ),
		'post_content' => '[logical_forms id="' . $form['id'] . '"]',
	], true ) );
	file_put_contents( $path, wp_json_encode( [
		'form_id' => $form['id'],
		'page'    => $page,
		'url'     => get_permalink( $page ),
	] ) );
	ob_start();
	( new LogicalForms\Admin\Forms\Builder\FormBuilder( Loader::fields(), Loader::forms() ) )->render( [ 'data' => [ 'form' => $form ] ] );
	file_put_contents( LFORMS_PATH . '.cache/input-mask/builder.html', ob_get_clean() );
	echo file_get_contents( $path );
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( 'Input mask QA 2026-10-31' !== $form['title'] ) {
	throw new RuntimeException( 'Unexpected mask fixture owner.' );
}

if ( 'api' === $mode ) {
	$checks = 0;
	$assert = static function ( $condition, $message ) use ( &$checks ) {
		if ( ! $condition ) {
			throw new RuntimeException( $message );
		}

		++$checks;
	};
	$values = [
		1 => '001-02-0003',
		2 => '01234-5678',
		3 => 'AB-0012',
		4 => '01-02',
		5 => '07-08',
	];
	$entry = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
	$assert( $entry['field_values'] === $values, 'API preserves formatted strings' );
	$bad = API::update_entry( $entry['id'], [ 'field_values' => [ 1 => '001020003' ] ], $entry['version'], $form['version'] );
	$assert( is_wp_error( $bad ), 'API rejects an unformatted candidate' );
	$current = $ok( API::get_entry( $entry['id'] ) );
	$assert( $current['version'] === $entry['version'] && $current['field_values'] === $values, 'Rejected edit preserves version/values' );
	$changed = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 1 => '001-02-0004' ] ], $entry['version'], $form['version'] ) );
	$assert( '001-02-0004' === $changed['field_values'][1], 'API accepts a formatted edit' );
	$stale = API::update_entry( $entry['id'], [ 'field_values' => [ 1 => '001-02-0005' ] ], $entry['version'], $form['version'] );
	$assert( is_wp_error( $stale ), 'API keeps entry version checks' );
	$bad = API::update_field( $form['id'], 1, [ 'settings' => [ 'input_mask' => '99[9' ] ], $form['version'] );
	$assert( is_wp_error( $bad ) && API::get_form( $form['id'] )['version'] === $form['version'], 'Invalid pattern does not save' );
	$changed_form = $ok( API::update_field( $form['id'], 1, [ 'settings' => [ 'input_mask' => '999/99/9999' ] ], $form['version'] ) );
	$assert( '001-02-0004' === API::get_entry( $entry['id'] )['field_values'][1], 'Changing a mask does not rewrite an old entry' );
	$form = $ok( API::get_form( $form['id'] ) );
	$ok( API::update_field( $form['id'], 1, [ 'settings' => [ 'input_mask' => '999-99-9999' ] ], $form['version'] ) );
	file_put_contents( LFORMS_PATH . '.cache/input-mask/api-result.json', wp_json_encode( [ 'checks' => $checks ] ) );
	echo $checks . " storage/API checks passed.\n";
	return;
}

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id = %d', Installer::entries_table(), $form['id'] ) );

	foreach ( $ids as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( (int) $id, $entry['version'] ) );
	}

	if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', LogicalForms\Actions\RunStorage::table(), $form['id'] ) ) ) {
		throw new RuntimeException( 'Unexpected fixture action runs.' );
	}

	wp_delete_post( $fixture['page'], true );
	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ], [ '%d' ] );
	$after = [];

	foreach ( Installer::tables() as $table ) {
		$after[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
	}

	$before = json_decode( file_get_contents( LFORMS_PATH . '.cache/input-mask/data-before.json' ), true );
	$summary = [];

	foreach ( $before as $table => $rows ) {
		$summary[ $table ] = [
			'before'    => count( $rows ),
			'after'     => count( $after[ $table ] ),
			'identical' => $rows === $after[ $table ],
		];
	}

	file_put_contents( LFORMS_PATH . '.cache/input-mask/preservation.json', wp_json_encode( $summary, JSON_PRETTY_PRINT ) );
	$fixture['cleaned'] = true;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo wp_json_encode( $summary, JSON_PRETTY_PRINT );
}
