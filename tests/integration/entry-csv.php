<?php
/**
 * CSV export acceptance using tracked disposable forms and entries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Tools;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$path = LFORMS_PATH . '.cache/entry-csv/fixture.json';
$checks = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() . ' ' . wp_json_encode( $result->get_error_data() ) );
	}

	return $result;
};
$assert = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};

if ( 'cleanup' === getenv( 'LF_CSV_QA' ) ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	global $wpdb;

	foreach ( $fixture['forms'] as $form_id ) {
		$form = $ok( API::get_form( $form_id ) );
		$assert( str_starts_with( $form['title'], 'CSV QA ' ), 'Disposable form ownership verified' );

		foreach ( array_reverse( Installer::tables() ) as $table ) {
			$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $form_id ] );
		}
	}

	if ( isset( $fixture['token'] ) ) {
		WP_Session_Tokens::get_instance( 1 )->destroy( $fixture['token'] );
	}

	unlink( $path );
	echo "Only tracked CSV forms, entries, indexes and session removed.\n";
	return;
}

if ( file_exists( $path ) ) {
	throw new RuntimeException( 'Clean the existing CSV fixture before setup.' );
}

$fixture = [ 'forms' => [] ];
$save = static function () use ( &$fixture, $path ) {
	file_put_contents( $path, wp_json_encode( $fixture ) );
};
$form = $ok( API::create_form( [ 'title' => 'CSV QA café 日本語' ] ) );
$fixture['forms'][] = $form['id'];
$fixture['form'] = $form['id'];
$save();
$types = [ 'text', 'paragraph', 'email', 'phone', 'url', 'number', 'date', 'time', 'select', 'radio', 'checkboxes', 'multiselect', 'image_choices', 'name', 'address', 'rich_text', 'hidden', 'consent', 'section', 'text', 'repeater', 'text', 'number', 'file_upload', 'content', 'rating', 'slider' ];

foreach ( $types as $type ) {
	$form = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) )['form'];
}

$groups = [
	20 => 19,
	22 => 21,
	23 => 21
];

foreach ( $groups as $child => $group ) {
	$form = $ok( API::move_field( $form['id'], $child, [
		'kind'   => 'row',
		'before' => null,
		'group'  => $group
	], $form['version'] ) )['form'];
}

$definition = $form['definition'];
$definition['fields'][7]['settings']['format'] = 'd/m/Y';
$definition['fields'][8]['settings']['format'] = 'g:i A';
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$values = [
	1  => '000123',
	2  => "café, 日本語 😀\nSecond \"line\"",
	3  => 'person@example.com',
	4  => '+1 (201) 555-0123 ext 9',
	5  => 'https://example.com/path?a=1&b=2',
	6  => '-2.5',
	7  => '2026-11-02',
	8  => '14:30',
	9  => 'second',
	10 => 'third',
	11 => [ 'first', 'third' ],
	12 => [ 'second', 'third' ],
	14 => [
		'first' => 'Daniela',
		'last'  => 'Fitoussi'
	],
	15 => [
		'line1'   => '123 Main',
		'city'    => 'Honolulu',
		'country' => 'US'
	],
	16 => '<p>Hello <strong>world</strong>.</p><p>Next paragraph.</p>',
	17 => '00009',
	18 => '1',
	20 => 'Section child',
	21 => [
		'rows' => [
			[
				'id'     => '8',
				'fields' => [
					22 => 'Daniela',
					23 => '22'
				]
			],
			[
				'id'     => '3',
				'fields' => [
					22 => 'Koko',
					23 => '33'
				]
			],
			[
				'id'     => '11',
				'fields' => [
					22 => '',
					23 => ''
				]
			],
		],
	],
	26 => '4',
	27 => '20',
];
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
$fixture['entry'] = $entry['id'];
$save();
$read = static function ( array $args = [] ) use ( $form, $ok ) {
	$stream = fopen( 'php://temp', 'w+b' );

	try {
		$result = $ok( API::export_entries( $form['id'], $args, $stream ) );
		rewind( $stream );
		$bytes = stream_get_contents( $stream );
		rewind( $stream );
		$rows = [];

		while ( false !== ( $row = fgetcsv( $stream, null, ',', '"', '' ) ) ) {
			$rows[] = $row;
		}

		return [ $result, $rows, $bytes ];
	} finally {
		fclose( $stream );
	}
};
$columns = $ok( API::get_entry_export_columns( $form['id'] ) );
$assert( isset( $columns['field.14.first'], $columns['field.14.middle'], $columns['field.14.last'] ), 'Compound columns retain disabled input identities' );
$assert( isset( $columns['field.20'] ) && ! isset( $columns['field.19'], $columns['field.22'], $columns['field.25'] ), 'Section expands independently; Repeater children and display-only fields add no duplicate columns' );
$selected = [ 'entry.id', 'field.1', 'field.2', 'field.6', 'field.7', 'field.8', 'field.9', 'field.11', 'field.14.first', 'field.16', 'field.18.accepted', 'field.21' ];
$export = $read( [ 'columns' => $selected ] );
$result = $export[0];
$rows = $export[1];
$bytes = $export[2];
$assert( 1 === $result['rows'] && 12 === $result['columns'] && 2 === count( $rows ), 'CSV parses to exactly one row per entry and selected column order' );
$assert( str_starts_with( $bytes, "\xEF\xBB\xBF" ) && str_ends_with( $bytes, "\r\n" ), 'UTF-8 BOM and CRLF records are emitted' );
$assert( '000123' === $rows[1][1] && $values[2] === $rows[1][2], 'Leading zeros, Unicode, commas, quotes and embedded newlines round-trip' );
$assert( '-2.5' === $rows[1][3], 'Provider-owned canonical negative numbers stay numeric' );
$assert( '2026-11-02' === $rows[1][4] && '14:30' === $rows[1][5], 'Date and Time export canonical values independently of display format' );
$assert( 'second' === $rows[1][6] && "first\nthird" === $rows[1][7], 'Choice exports use stored values with multiline multiple selections' );
$assert( 'Daniela' === $rows[1][8] && ! str_contains( $rows[1][9], '<' ) && str_contains( $rows[1][9], 'Next paragraph.' ), 'Name components and plain Rich Text are readable' );
$assert( '1' === $rows[1][10] && str_contains( $rows[1][11], "Row 1\nText: Daniela\nNumber: 22" ) && str_contains( $rows[1][11], "Row 3\nText: \nNumber: " ), 'Consent acceptance and ordered Repeater rows including empty children are retained' );
$all = $read();
$assert( $all[0]['columns'] > 20, 'Every native value-bearing field exports with the default selection' );
$instance = $ok( LogicalForms\Loader::fields()->create( 24, $form['definition']['fields'][24] ) );
$assert( str_contains( $instance->get_export_value( [ '999999999' ] ), '#999999999' ), 'Missing upload identities are reported without filesystem paths' );

// Change only this disposable form after recording historical values.
$definition = $form['definition'];
$definition['fields'][14]['settings']['inputs'][0]['enabled'] = false;
$definition['fields'][18]['settings']['agreement'] = 'New agreement today';
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$old = $read( [ 'columns' => [ 'field.14.first', 'field.18.checkbox_label' ] ] );
$assert( 'Daniela' === $old[1][1][0] && ! str_contains( $old[1][1][1], 'New agreement' ), 'Disabled components and historical Consent wording remain exportable after settings edits' );

$extension = static function ( $columns ) {
	$columns['custom'] = [
		'label'   => '=CUSTOM',
		'default' => true
	];
	return $columns;
};
$cell = static function ( $value, $column ) { return '=CUSTOM' === $column['label'] ? ' @SUM(1,2)' : $value; };
add_filter( 'logical_forms_entry_export_columns', $extension );
add_filter( 'logical_forms_entry_export_value', $cell, 10, 2 );
$custom = $read( [ 'columns' => [ 'custom' ] ] );
remove_filter( 'logical_forms_entry_export_columns', $extension );
remove_filter( 'logical_forms_entry_export_value', $cell );
$assert( str_contains( $custom[1][0][0], "'=CUSTOM" ) && "' @SUM(1,2)" === $custom[1][1][0], 'Custom columns and values receive final formula neutralization' );
$attack_values = [ '=1+1', '+SUM(1)', '-SUM(1)', '@SUM(1)', "\t=1", "\r=1", ' &#61;1+1', '-3.5' ];

foreach ( $attack_values as $attack ) {
	$filter = static function () use ( $attack ) { return $attack; };
	add_filter( 'logical_forms_entry_export_value', $filter );
	$csv = $read( [ 'columns' => [ 'field.1' ] ] );
	remove_filter( 'logical_forms_entry_export_value', $filter );
	$assert( str_starts_with( $csv[1][1][0], "'" ), 'Text formula prefix is neutralized: ' . bin2hex( $attack ) );
}

$stream = fopen( 'php://temp', 'w+b' );
$assert( is_wp_error( API::export_entries( $form['id'], [ 'columns' => [] ], $stream ) ), 'Empty column selections fail visibly' );
$assert( is_wp_error( API::export_entries( $form['id'], [ 'columns' => [ 'missing' ] ], $stream ) ), 'Unknown columns fail before output' );
$assert( is_wp_error( API::export_entries( $form['id'], [ 'query' => [ 'unknown' => true ] ], $stream ) ), 'Unknown query controls are rejected' );
$assert( is_wp_error( API::export_entries( $form['id'], [ 'query' => [ 'status' => 'spam' ] ], $stream ) ), 'Empty results return a normal error instead of a misleading file' );
fclose( $stream );
$assert( is_wp_error( API::export_entries( $form['id'], [], $stream ) ), 'Closed streams fail without a PHP exception' );
$bad_hook = static function () { throw new RuntimeException( 'Private extension detail' ); };
add_filter( 'logical_forms_entry_export_row', $bad_hook );
$stream = fopen( 'php://temp', 'w+b' );
$assert( is_wp_error( API::export_entries( $form['id'], [], $stream ) ), 'Throwing row extensions return a safe failure' );
remove_filter( 'logical_forms_entry_export_row', $bad_hook );
fclose( $stream );
wp_set_current_user( 0 );
$assert( is_wp_error( API::get_entry_export_columns( $form['id'] ) ), 'Column discovery checks management permission' );
wp_set_current_user( 1 );

$bulk = $ok( API::create_form( [ 'title' => 'CSV QA batches' ] ) );
$fixture['forms'][] = $bulk['id'];
$save();
$bulk = $ok( API::add_field( $bulk['id'], [ 'type' => 'text' ], [], $bulk['version'] ) )['form'];
$bulk_ids = [];

for ( $index = 0; $index < 205; ++$index ) {
	$item = $ok( API::create_entry( $bulk['id'], [ 1 => 'value-' . $index ], $bulk['version'] ) );
	$bulk_ids[] = $item['id'];
}

$calls = 0;
$late = 0;
$concurrent = static function ( $args ) use ( &$calls, &$late, $bulk, $bulk_ids, $ok ) {
	if ( $bulk['id'] === ( $args['form_id'] ?? null ) && ++$calls === 3 ) {
		$late = $ok( API::create_entry( $bulk['id'], [ 1 => 'late' ], $bulk['version'] ) )['id'];
		$old = $ok( API::get_entry( $bulk_ids[0] ) );
		$old = $ok( API::trash_entry( $old['id'], $old['version'] ) );
		$ok( API::delete_entry( $old['id'], $old['version'] ) );
	}

	return $args;
};
add_filter( 'logical_forms_entry_query_args', $concurrent );
$stream = fopen( 'php://temp', 'w+b' );
$result = $ok( API::export_entries( $bulk['id'], [ 'columns' => [ 'entry.id' ] ], $stream ) );
remove_filter( 'logical_forms_entry_query_args', $concurrent );
rewind( $stream );
fgetcsv( $stream, null, ',', '"', '' );
$exported = [];

while ( false !== ( $row = fgetcsv( $stream, null, ',', '"', '' ) ) ) {
	$exported[] = (int) $row[0];
}

fclose( $stream );
$assert( 205 === $result['rows'] && $bulk_ids === $exported && ! in_array( $late, $exported, true ), 'Three batches retain exact IDs despite a deleted earlier row and a new later submission' );
$assert( is_wp_error( API::query_entries( [ 'id_after' => -1 ] ) ) && is_wp_error( API::query_entries( [ 'id_through' => '1' ] ) ), 'Cursor bounds reject negative and non-integer input' );
$request = $ok( Tools::entry_request( [
	'form_id' => (string) $bulk['id'],
	'search'  => 'value-20',
	'field'   => '1'
] ) );
$assert( 6 === $ok( API::query_entries( $request['query'] ) )['total'], 'Tools field searches match the Entries query semantics' );
$test = $ok( API::create_entry( $bulk['id'], [ 1 => 'test-only' ], $bulk['version'], [ 'is_test' => true ] ) );
$assert( 1 === $ok( API::query_entries( [
	'form_id' => $bulk['id'],
	'is_test' => true
] ) )['total'], 'Test entries remain separate from live exports' );
$trashed = $ok( API::trash_entry( $test['id'], $test['version'] ) );
$assert( 1 === $ok( API::query_entries( [
	'form_id' => $bulk['id'],
	'is_test' => true,
	'status'  => 'trash'
] ) )['total'], 'Explicit Trash exports use the same protected status query' );
$fixture['token'] = WP_Session_Tokens::get_instance( 1 )->create( time() + 7200 );
$fixture['cookies'] = [];
$schemes = [
	'logged_in'   => LOGGED_IN_COOKIE,
	'secure_auth' => SECURE_AUTH_COOKIE
];

foreach ( $schemes as $scheme => $name ) {
	$fixture['cookies'][] = [
		'name'   => $name,
		'value'  => wp_generate_auth_cookie( 1, time() + 7200, $scheme, $fixture['token'] ),
		'url'    => home_url(),
		'secure' => true
	];
}

$fixture['bulk'] = $bulk['id'];
$save();
file_put_contents( LFORMS_PATH . '.cache/entry-csv/php-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " CSV PHP checks passed.\n";
