<?php
/**
 * Exercise Entries links and CSV queries on a disposable WordPress database.
 *
 * Run with wp eval-file as an administrator on an isolated lf_filter_ database.
 * Discard the database after the test.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Entries\Screen;
use LogicalForms\Admin\Tools;
use LogicalForms\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 0 !== strpos( DB_NAME, 'lf_filter_' ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	throw new RuntimeException( 'Use a disposable loopback filter fixture.' );
}

$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$parse = static function ( string $url ): array {
	$query = wp_parse_url( wp_specialchars_decode( esc_url( $url ), ENT_QUOTES ), PHP_URL_QUERY );
	wp_parse_str( $query, $args );

	return $args;
};
$form = $ok( API::create_form( [ 'title' => 'Entries URL round trip' ] ) );
$types = [ 'text', 'email', 'select' ];

foreach ( $types as $type ) {
	$form = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) )['form'];
}

$values = [
	1 => 'Café + 東京 & code=42 #1',
	2 => 'zoe+remote@example.test',
	3 => 'third',
];
$other = [
	1 => 'Café   東京 & code=42 #1',
	2 => 'guest@example.test',
	3 => 'first',
];
$target = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
$second = $ok( API::create_entry( $form['id'], $other, $form['version'] ) );
$sorts = [
	'asc'  => [ $target['id'], $second['id'] ],
	'desc' => [ $second['id'], $target['id'] ],
];

foreach ( $sorts as $direction => $expected ) {
	$sort = [
		'form_id' => $form['id'],
		'orderby' => 'id',
		'order'   => $direction,
	];
	$sorted = $ok( Screen::state( $sort ) );
	$list_args = $parse( Screen::url( $sorted ) );
	$rows = $ok( API::query_entries( $ok( Screen::query_args( $sorted, $form ) ) ) );

	if ( $direction !== $list_args['order'] || strtoupper( $direction ) !== $sorted['order'] || $expected !== array_column( $rows['items'], 'id' ) ) {
		throw new RuntimeException( 'Entries did not follow the table sort direction.' );
	}
}

if ( ! is_wp_error( Screen::state( [ 'order' => 'invalid' ] ) ) ) {
	throw new RuntimeException( 'Unexpected sort direction accepted.' );
}

WP_CLI::log( 'Passed ascending, descending and invalid sort checks' );
$cases = [
	[ 2, '=', $values[2] ],
	[ 2, 'contains', 'zoe+remote' ],
	[ 3, '=', 'third' ],
	[ 1, '=', $values[1] ],
	[ 1, 'starts_with', 'Café + 東京' ],
	[ 0, 'contains', '+ 東京 & code=' ],
];

foreach ( $cases as [ $field, $compare, $search ] ) {
	$input = [
		'form_id' => $form['id'],
		'context' => 'form',
		'field'   => $field,
		'compare' => $compare,
		'search'  => $search,
	];

	if ( 3 === $field ) {
		$input['search_choice'] = 'value:third';
		$input['choice_field'] = '3';
		$input['search'] = 'stale';
	}

	$state = $ok( Screen::state( $input ) );
	$list = Screen::url( $state );
	$sort_link = add_query_arg( 'order', 'asc', remove_query_arg( 'paged', $list ) );
	$sorted = $state;
	$sorted['order'] = 'ASC';

	if ( $sorted !== $ok( Screen::state( $parse( $sort_link ) ) ) ) {
		throw new RuntimeException( 'Sorting changed the filter.' );
	}

	$links = [
		$list,
		Screen::url( $state, $target['id'] ),
		add_query_arg( 'receipt', 'saved', $list ),
	];

	foreach ( $links as $url ) {
		$decoded = $ok( Screen::state( $parse( $url ) ) );

		if ( $state !== $decoded ) {
			throw new RuntimeException( 'List filter changed during navigation.' );
		}
	}

	$unread = $state;
	$unread['view'] = 'unread';

	if ( $unread !== $ok( Screen::state( $parse( Screen::url( $unread ) ) ) ) ) {
		throw new RuntimeException( 'Unread link changed the filter.' );
	}

	$result = $ok( API::query_entries( $ok( Screen::query_args( $decoded, $form ) ) ) );
	$request = $ok( Tools::entry_request( $parse( Tools::entry_url( $state, $form ) ) ) );

	if ( $request['state']['search'] !== $search || $request['state']['compare'] !== $compare || Screen::columns( $form ) !== $request['search_fields'] ) {
		throw new RuntimeException( 'The export link changed the filter or summary fields.' );
	}

	$args = [
		'columns' => [ 'entry.id' ],
		'query'   => $request['query'],
	];
	$stream = fopen( 'php://temp', 'w+b' );

	try {
		$ok( API::export_entries( $form['id'], $args, $stream ) );
		rewind( $stream );
		fgetcsv( $stream, 0, ',', '"', '' );
		$ids = [];

		while ( false !== ( $row = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
			$ids[] = (int) $row[0];
		}
	} finally {
		fclose( $stream );
	}

	if ( [ $target['id'] ] !== $ids || $ids !== array_column( $result['items'], 'id' ) ) {
		throw new RuntimeException( 'List or CSV selected the wrong entries.' );
	}

	WP_CLI::log( "Passed field $field $compare $search" );
}
