<?php
/**
 * Self-contained Forms list, bulk lifecycle and preservation acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\Forms\ListTable;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Fingerprint product data without copying private content into reports.
 *
 * @return array Table and option fingerprints.
 */
function lforms_list_snapshot(): array {
	global $wpdb;
	$tables = Installer::tables();
	$profiles = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'lprofiles_' ) . '%' ) );
	$snapshot = [];

	foreach ( array_merge( $tables, $profiles ) as $table ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table ), ARRAY_A );
		$fingerprints = [];

		foreach ( $rows as $row ) {
			$fingerprints[ (string) ( $row['id'] ?? hash( 'sha256', wp_json_encode( $row ) ) ) ] = hash( 'sha256', wp_json_encode( $row ) );
		}

		ksort( $fingerprints );
		$snapshot[ $table ] = $fingerprints;
	}

	$prefixes = [
		'lforms_',
		'logical_forms_',
		'logical_profiles_',
		'lprofiles_',
	];
	$options = [];

	foreach ( $prefixes as $prefix ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ), ARRAY_A );

		foreach ( $rows as $row ) {
			$options[ $row['option_name'] ] = hash( 'sha256', $row['option_value'] );
		}
	}

	ksort( $options );
	$snapshot['options'] = $options;
	return $snapshot;
}

$directory = LFORMS_PATH . '.cache/forms-list/';
$path = $directory . 'fixture.json';
$mode = getenv( 'LF_FORMS_QA' ) ?: 'setup';
$checks = [];
$assert = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};

if ( 'cleanup' === $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	global $wpdb;

	foreach ( $fixture['forms'] as $id ) {
		$form = API::get_form( $id );

		if ( in_array( $id, $fixture['deleted'] ?? [], true ) ) {
			$assert( is_wp_error( $form ) && 'logical_forms_not_found' === $form->get_error_code(), 'Permanently deleted fixture is absent #' . $id );
			continue;
		}

		if ( in_array( $id, $fixture['deletion_attempts'] ?? [], true ) && is_wp_error( $form ) && 'logical_forms_not_found' === $form->get_error_code() ) {
			continue;
		}

		$form = $ok( $form );
		$assert( str_starts_with( $form['title'], $fixture['prefix'] ), 'Cleanup owns form #' . $id );
		$wpdb->delete( Installer::index_table(), [ 'form_id' => $id ] );
		$wpdb->delete( Installer::entries_table(), [ 'form_id' => $id ] );
		$wpdb->delete( Installer::table(), [ 'id' => $id ] );
	}

	if ( isset( $fixture['session'] ) ) {
		WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	}

	$before = json_decode( file_get_contents( $directory . 'before.json' ), true );
	$after = lforms_list_snapshot();
	file_put_contents( $directory . 'after.json', wp_json_encode( $after ) );
	$assert( $before === $after, 'Original forms, entries, indexes, action runs, settings and Profiles data match exactly' );
	unlink( $path );
	file_put_contents( $directory . 'preservation.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
	WP_CLI::success( count( $checks ) . ' cleanup/preservation checks passed.' );
	return;
}

if ( file_exists( $path ) ) {
	throw new RuntimeException( 'Clean up the existing Forms fixture first.' );
}

wp_mkdir_p( $directory );
file_put_contents( $directory . 'before.json', wp_json_encode( lforms_list_snapshot() ) );
$fixture = [
	'prefix' => 'Forms list QA ' . wp_generate_uuid4(),
	'forms'  => [],
];
file_put_contents( $path, wp_json_encode( $fixture ) );

for ( $index = 0; $index < 28; ++$index ) {
	$form = $ok( API::create_form(
		[
			'title'  => $fixture['prefix'] . ' ' . sprintf( '%02d', $index ),
			'status' => $index > 25 ? 'trash' : ( $index > 23 ? 'inactive' : 'active' ),
		]
	) );
	$fixture['forms'][] = $form['id'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
}

$screen = new FormsScreen( LogicalForms\Loader::forms() );
$state = [
	'lf_view'   => 'all',
	'lf_search' => $fixture['prefix'],
	'lf_page'   => 1,
];
$bulk = static function ( $command, $forms, $position = 'top' ) use ( $state ) {
	$input = $state + [
		'action'        => 'lforms_bulk_forms',
		'command'       => 'top' === $position ? $command : '-1',
		'command2'      => 'bottom' === $position ? $command : '-1',
		'bulk_position' => $position,
		'_wpnonce'      => wp_create_nonce( 'lforms_forms_bulk' ),
		'selected'      => [],
		'proof'         => [],
	];

	if ( 'restore' === $command ) {
		$input['lf_view'] = 'trash';
	}

	foreach ( $forms as $form ) {
		$input['selected'][] = $form['id'] . ':' . $form['version'];
		$input['proof'][ $form['id'] ][ $command ] = wp_create_nonce( 'lforms_form_' . $command . '_' . $form['id'] . '_' . $form['version'] );
	}

	return $input;
};
$first = $ok( API::get_form( $fixture['forms'][0] ) );
$added = $ok( API::add_field( $first['id'], [ 'type' => 'text' ], [], $first['version'] ) );
$first = $added['form'];
$entry = $ok( API::create_entry( $first['id'], [ 1 => 'Retained bulk test entry' ], $first['version'] ) );
$fixture['entry_id'] = $entry['id'];
$entry_before = $ok( API::get_entry( $entry['id'] ) );
file_put_contents( $path, wp_json_encode( $fixture ) );
$second = $ok( API::get_form( $fixture['forms'][1] ) );
$result = $ok( $screen->process_bulk( $bulk( 'trash', [ $first, $second ] ) ) );
$assert( 2 === count( $result['succeeded'] ) && ! $result['failures'], 'Top bulk action moves two selected forms to trash' );
$assert( API::get_entry( $entry['id'] ) === $entry_before, 'Bulk trash retains entry content and version' );
$trashed = [ $ok( API::get_form( $first['id'] ) ), $ok( API::get_form( $second['id'] ) ) ];
$result = $ok( $screen->process_bulk( $bulk( 'restore', $trashed, 'bottom' ) ) );
$assert( 2 === count( $result['succeeded'] ), 'Bottom Apply uses the bottom selector' );
$first = $ok( API::get_form( $first['id'] ) );
$second = $ok( API::get_form( $second['id'] ) );
$assert( 'inactive' === $first['status'] && 'inactive' === $second['status'], 'Bulk restore returns forms as inactive' );
$row = $state + [
	'command'  => 'activate',
	'form_id'  => $first['id'],
	'version'  => $first['version'],
	'_wpnonce' => wp_create_nonce( 'lforms_form_activate_' . $first['id'] . '_' . $first['version'] ),
];
$ok( $screen->process( $row ) );
$first = $ok( API::get_form( $first['id'] ) );
$assert( 'active' === $first['status'], 'Row status command activates its form' );
$assert( 'logical_forms_conflict' === $screen->process( $row )->get_error_code(), 'Replayed row command fails the version check' );
$result = $ok( $screen->process_bulk( $bulk( 'activate', [ $first, $second ] ) ) );
$assert( [ $second['id'] ] === $result['succeeded'] && [ $first['id'] ] === $result['skipped'], 'Bulk Activate applies only to inactive selections' );
$assert( $first === API::get_form( $first['id'] ), 'Already-active form keeps its version' );
$second = $ok( API::get_form( $second['id'] ) );
$result = $ok( $screen->process_bulk( $bulk( 'deactivate', [ $first, $second ], 'bottom' ) ) );
$assert( [ $first['id'], $second['id'] ] === $result['succeeded'], 'Bottom bulk Deactivate changes both active forms' );
$first = $ok( API::get_form( $first['id'] ) );
$second = $ok( API::get_form( $second['id'] ) );
$assert( 'inactive' === $first['status'] && 'inactive' === $second['status'], 'Both forms are inactive after bulk Deactivate' );
$assert( API::get_entry( $entry['id'] ) === $entry_before, 'Status commands preserve saved entries' );
$stale = $first;
$first = $ok( API::update_form( $first['id'], [ 'status' => 'active' ], $first['version'] ) );
$result = $ok( $screen->process_bulk( $bulk( 'trash', [ $stale, $second ] ) ) );
$assert( [ $second['id'] ] === $result['succeeded'] && $first['id'] === $result['failures'][0]['id'], 'Mixed stale/fresh selection reports individual outcomes' );
$assert( API::get_form( $first['id'] ) === $first, 'Stale bulk target is not overwritten or retried' );
$second = $ok( API::get_form( $second['id'] ) );
$ok( $screen->process_bulk( $bulk( 'restore', [ $second ] ) ) );
$post = $bulk( 'trash', [ $first ] );
$invalid = [
	array_replace( $post, [ '_wpnonce' => 'bad' ] ),
	array_replace( $post, [ 'proof' => [ $first['id'] => 'bad' ] ] ),
	array_replace( $post, [ 'command' => 'delete' ] ),
	array_replace( $post, [ 'selected' => [ 'invalid' ] ] ),
	array_replace( $post, [ 'selected' => [ $post['selected'][0], $post['selected'][0] ] ] ),
	array_replace( $post, [ 'selected' => array_fill( 0, 21, $post['selected'][0] ) ] ),
	array_replace( $post, [ 'selected' => 'all' ] ),
	array_replace( $post, [ 'lf_view' => 'trash' ] ),
	array_replace( $post, [ 'bulk_position' => [] ] ),
	$post + [ 'definition' => [] ],
];

foreach ( $invalid as $index => $bad ) {
	$assert( is_wp_error( $screen->process_bulk( $bad ) ), 'Reject malformed/unauthorized bulk request ' . $index );
	$assert( API::get_form( $first['id'] ) === $first, 'Rejected bulk request preserves its target ' . $index );
}

$assert( 'logical_forms_forms_selection' === $screen->process_bulk( $bulk( 'trash', [] ) )->get_error_code(), 'Empty selection returns an actionable message' );
$user = get_current_user_id();
wp_set_current_user( 0 );
$assert( is_wp_error( $screen->process_bulk( $post ) ), 'Logged-out users cannot run bulk actions' );
wp_set_current_user( $user );
$_GET = $state;
$data = $ok( $screen->load() )['data'];
$assert( 20 === count( $data['items'] ) && 26 === $data['total'], 'Query is bounded to twenty rows and excludes trash' );
$_GET['lf_page'] = '999';
$last = $ok( $screen->load() )['data'];
$assert( 2 === $last['page'] && 2 === $last['state']['lf_page'] && 6 === count( $last['items'] ), 'Out-of-range and newly empty pages clamp to the last available page' );
require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
	$_SERVER['HTTP_HOST'] = wp_parse_url( home_url(), PHP_URL_HOST );
	$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=logical-forms-forms';
set_current_screen( 'logical-forms-forms' );
$table = new ListTable( $data );
$table->prepare_items();
$assert( $table instanceof WP_List_Table, 'Forms directly extends the native WP_List_Table' );
ob_start();
$table->display();
$html = ob_get_clean();
$assert( 20 === substr_count( $html, 'name="selected[]"' ), 'Only the current page has selectable form rows' );
$assert( 2 === substr_count( $html, 'name="bulk_position"' ), 'Bulk controls render above and below the list' );
$assert( 2 === substr_count( $html, 'class="tablenav-pages"' ), 'Pagination repeats at both table positions' );
$filter = static function ( $actions ) {
	unset( $actions['trash'] );
	$actions['example'] = [
		'label' => '<Extension>',
		'url'   => 'javascript:bad()',
	];
	return $actions;
};
add_filter( 'logical_forms_form_row_actions', $filter );
ob_start();
$table->display();
$filtered_html = ob_get_clean();
remove_filter( 'logical_forms_form_row_actions', $filter );
$assert( str_contains( $filtered_html, '&lt;Extension&gt;' ) && ! str_contains( $filtered_html, 'javascript:' ), 'Existing extension hook escapes passive labels and URLs' );
$assert( ! str_contains( $filtered_html, '-trash"' ), 'Row-action hook can remove a core control' );
$expiration = time() + HOUR_IN_SECONDS;
$fixture['url'] = home_url();
$fixture['user_id'] = $user;
$fixture['session'] = WP_Session_Tokens::get_instance( $user )->create( $expiration );
$fixture['cookies'] = [];
$schemes = [
	'logged_in'   => LOGGED_IN_COOKIE,
	'secure_auth' => SECURE_AUTH_COOKIE,
];

foreach ( $schemes as $scheme => $name ) {
	$fixture['cookies'][] = [
		'name'   => $name,
		'value'  => wp_generate_auth_cookie( $user, $expiration, $scheme, $fixture['session'] ),
		'url'    => home_url(),
		'secure' => true,
	];
}

file_put_contents( $path, wp_json_encode( $fixture ) );
chmod( $path, 0600 );
file_put_contents( $directory . 'integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
WP_CLI::success( count( $checks ) . ' Forms list integration checks passed.' );
