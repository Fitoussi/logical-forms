<?php
/**
 * Large streams, date boundaries and protected export failure checks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Tools;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/entry-csv/fixture.json' ), true );
$checks = [];
$assert = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$large = static function () {
	return str_repeat( 'CSV bulk content ', 1600 );
};
$stream = fopen( 'php://temp/maxmemory:2097152', 'w+b' );
add_filter( 'logical_forms_entry_export_value', $large );

try {
	$result = $ok( API::export_entries( $fixture['bulk'], [ 'columns' => [ 'field.1' ] ], $stream ) );
	$assert( 205 === $result['rows'] && fstat( $stream )['size'] > 2097152, 'CSV exceeds two MiB through a spilling stream without the JSON size limit' );
	rewind( $stream );
	fgetcsv( $stream, null, ',', '"', '' );
	$count = 0;
	$intact = true;

	while ( false !== ( $row = fgetcsv( $stream, null, ',', '"', '' ) ) ) {
		$intact = $intact && $large() === $row[0];
		++$count;
	}

	$assert( $intact && 205 === $count, 'All 205 large records parse back without truncation' );
} finally {
	remove_filter( 'logical_forms_entry_export_value', $large );
	fclose( $stream );
}

$timezone = static function () {
	return 'America/New_York';
};
add_filter( 'pre_option_timezone_string', $timezone );

try {
	$request = $ok( Tools::entry_request( [
		'form_id' => (string) $fixture['form'],
		'after'   => '2026-11-01',
		'before'  => '2026-11-01',
	] ) );
	$assert( '2026-11-01 04:00:00' === $request['query']['created_after'] && '2026-11-02 05:00:00' === $request['query']['created_before'], 'Inclusive local dates honor the 25-hour DST end day' );
	$entry = $ok( API::get_entry( $fixture['entry'] ) );
	$local_day = get_date_from_gmt( $entry['created_at'], 'Y-m-d' );
	$request = $ok( Tools::entry_request( [
		'form_id' => (string) $fixture['form'],
		'after'   => $local_day,
		'before'  => $local_day,
	] ) );
	$stream = fopen( 'php://temp', 'w+b' );
	$result = $ok( API::export_entries( $fixture['form'], [
		'columns' => [ 'entry.created_at' ],
		'query'   => $request['query'],
	], $stream ) );
	rewind( $stream );
	$bytes = stream_get_contents( $stream );
	fclose( $stream );
	$assert( 1 === $result['rows'] && str_contains( $bytes, 'America/New_York' ) && str_contains( $bytes, get_date_from_gmt( $entry['created_at'], 'Y-m-d H:i:s' ) ), 'Date filters and timezone-qualified Submitted cells agree' );
} finally {
	remove_filter( 'pre_option_timezone_string', $timezone );
}

$assert( is_wp_error( Tools::entry_request( [
	'form_id' => (string) $fixture['form'],
	'after'   => '2026-02-30',
] ) ), 'Impossible native dates are rejected' );
$assert( is_wp_error( Tools::entry_request( [
	'form_id' => (string) $fixture['form'],
	'field'   => '999999',
] ) ), 'Foreign search identities are rejected' );
$entry = $ok( API::get_entry( $fixture['entry'] ) );
$entry = $ok( API::update_entry( $entry['id'], [
	'is_read' => true,
	'status'  => 'spam',
], $entry['version'] ) );

try {
	$request = $ok( Tools::entry_request( [
		'form_id' => (string) $fixture['form'],
		'view'    => 'spam',
	] ) );
	$stream = fopen( 'php://temp', 'w+b' );
	$result = $ok( API::export_entries( $fixture['form'], [
		'columns' => [ 'entry.status', 'entry.is_read' ],
		'query'   => $request['query'],
	], $stream ) );
	rewind( $stream );
	$bytes = stream_get_contents( $stream );
	fclose( $stream );
	$assert( 1 === $result['rows'] && str_contains( $bytes, 'spam,1' ), 'Explicit Spam export retains read state and classification' );
	$stream = fopen( 'php://temp', 'w+b' );
	$assert( is_wp_error( API::export_entries( $fixture['form'], [], $stream ) ), 'Default Inbox excludes spam' );
	fclose( $stream );
} finally {
	$ok( API::update_entry( $entry['id'], [
		'is_read' => false,
		'status'  => 'accepted',
	], $entry['version'] ) );
}

$stream = fopen( 'php://temp', 'r' );
$assert( is_wp_error( API::export_entries( $fixture['form'], [], $stream ) ), 'Read-only caller streams fail before writing' );
fclose( $stream );
$stream = fopen( 'php://temp', 'w+b' );
wp_set_current_user( 0 );

try {
	$assert( is_wp_error( API::export_entries( $fixture['form'], [], $stream ) ) && 0 === ftell( $stream ), 'Unauthorized generation writes no CSV bytes' );
} finally {
	wp_set_current_user( 1 );
	fclose( $stream );
}

$wrong_row = static function () {
	return [ 'unexpected' => 'value' ];
};
add_filter( 'logical_forms_entry_export_row', $wrong_row );
$stream = fopen( 'php://temp', 'w+b' );

try {
	$assert( is_wp_error( API::export_entries( $fixture['form'], [], $stream ) ), 'Incorrect extension row shapes fail with a controlled result' );
} finally {
	remove_filter( 'logical_forms_entry_export_row', $wrong_row );
	fclose( $stream );
}

$exporter = new LogicalForms\Export\Entries( LogicalForms\Loader::forms(), LogicalForms\Loader::entries(), new LogicalForms\Fields\Registry() );
$unavailable = $exporter->columns( $fixture['form'] );
$assert( is_wp_error( $unavailable ) && str_contains( $unavailable->get_error_message(), '#1' ), 'Unavailable providers stop preparation with the affected field identity' );

file_put_contents( LFORMS_PATH . '.cache/entry-csv/edge-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " CSV edge checks passed.\n";
