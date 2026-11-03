<?php
/**
 * Disposable uniqueness acceptance fixtures for API, browser and concurrent writes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path = LFORMS_PATH . '.cache/no-duplicates/fixture.json';
$mode = getenv( 'LFORMS_UNIQUE_QA_MODE' );
$checks = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$assert = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Uniqueness fixture already exists.' );
	}

	$form = $ok( API::create_form( [
		'title'  => 'No duplicates QA 2026-10-31',
		'status' => 'active'
	] ) );
	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	file_put_contents( $path, wp_json_encode( [ 'form_id' => $form['id'] ] ) );
	$types = [ 'text', 'paragraph', 'email', 'phone', 'url', 'number', 'date', 'time', 'hidden', 'select', 'radio', 'text' ];
	$ids = [];

	foreach ( $types as $index => $type ) {
		$settings = [ 'unique' => 11 !== $index ];

		if ( 'phone' === $type ) {
			$settings['format'] = 'us';
		}

		if ( 'select' === $type || 'radio' === $type ) {
			$settings['choices'] = [
				[
					'label' => 'Upper',
					'value' => 'A'
				],
				[
					'label' => 'Lower',
					'value' => 'a'
				],
			];
		}

		$result = $ok( API::add_field( $form['id'], [
			'type'     => $type,
			'settings' => $settings
		], [], $form['version'] ) );
		$form = $result['form'];
		$ids[ 11 === $index ? 'legacy' : $type ] = max( array_keys( $form['definition']['fields'] ) );
	}

	$page = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'No duplicates QA',
		'post_name'    => 'lforms-unique-qa-' . wp_generate_password( 8, false, false ),
		'post_content' => '[logical_forms id="' . $form['id'] . '"]',
	], true ) );
	file_put_contents( $path, wp_json_encode( [
		'form_id' => $form['id'],
		'ids'     => $ids,
		'page'    => $page,
		'url'     => get_permalink( $page )
	] ) );
	echo 'Disposable form and page ready.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$ids = $fixture['ids'];

if ( 'No duplicates QA 2026-10-31' !== $form['title'] || ! empty( $fixture['cleaned'] ) ) {
	throw new RuntimeException( 'Fixture ownership check failed.' );
}

if ( 'worker' === $mode ) {
	// Hold the first writer's form lock briefly so another process must wait.
	add_filter( 'logical_forms_field_is_duplicate', static function ( $duplicate ) {
		usleep( 200000 );
		return $duplicate;
	} );
	$value = 'concurrent-' . getenv( 'LFORMS_UNIQUE_QA_TOKEN' );
	$result = API::create_entry( $form['id'], [ $ids['text'] => $value ], $form['version'] );
	echo wp_json_encode( is_wp_error( $result ) ? [ 'error' => $result->get_error_code() ] : [ 'id' => $result['id'] ] );
	return;
}

if ( 'check' === $mode ) {
	// Rerun only against this owned fixture; never touch another form's entries.
	global $wpdb;
	$entry_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );

	foreach ( $entry_ids as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( (int) $id, $entry['version'] ) );
	}

	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$changed = $ok( API::update_field( $form['id'], $ids['legacy'], [ 'settings' => [ 'unique' => false ] ], $form['version'] ) );
	$form = $changed['form'];
	$create = static function ( string $type, string $value, array $options = [] ) use ( &$form, $ids ) {
		return API::create_entry( $form['id'], [ $ids[ $type ] => $value ], $form['version'], $options );
	};
	$duplicate = static function ( $result, string $type, string $label ) use ( $assert, $ids ) {
		$assert( is_wp_error( $result ) && 'logical_forms_duplicate_value' === $result->get_error_code() && isset( $result->get_error_data()['fields'][ $ids[ $type ] ] ), $label );
	};
	$pairs = [
		[ 'text', 'Café', 'CAFE', 'Text folds case and accents' ],
		[ 'paragraph', 'Long prose', 'long prose', 'Paragraph text equality' ],
		[ 'email', 'Somebody@example.org', 'somebody@example.org', 'Email case equality' ],
		[ 'number', '01.00', '1', 'Decimal canonical equality' ],
		[ 'number', '0', '0.0', 'Numeric zero reserves a value' ],
		[ 'date', '2026-10-31', '2026-10-31', 'Date canonical equality' ],
		[ 'time', '13:30', '13:30', 'Time canonical equality' ],
		[ 'hidden', 'Hidden key', 'hidden key', 'Hidden text equality' ],
		[ 'select', 'A', 'A', 'Dropdown saved value equality' ],
		[ 'radio', 'A', 'A', 'Radio saved value equality' ],
		[ 'url', 'https://example.org/Path?q=A#one', 'https://example.org/Path?q=A#one', 'URL exact equality' ],
		[ 'phone', '(212) 555-1234 ext 07', '+1 212-555-1234 x07', 'US punctuation prefix and extension equality' ],
	];

	foreach ( $pairs as $pair ) {
		$ok( $create( $pair[0], $pair[1] ) );
		$duplicate( $create( $pair[0], $pair[2] ), $pair[0], $pair[3] );
	}

	$distinct = [
		[ 'paragraph', 'A B' ],
		[ 'paragraph', 'A  B' ],
		[ 'select', 'a' ],
		[ 'radio', 'a' ],
		[ 'url', 'https://example.org/path?q=A#one' ],
		[ 'url', 'https://example.org/Path?q=a#one' ],
		[ 'url', 'https://example.org/Path?q=A#two' ],
		[ 'phone', '212-555-1234 ext 08' ],
		[ 'phone', '212-555-1234' ],
		[ 'text', '' ],
		[ 'text', '' ],
		[ 'text', '0' ],
	];

	foreach ( $distinct as $pair ) {
		$ok( $create( $pair[0], $pair[1] ) );
		$assert( true, 'Distinct or blank: ' . $pair[0] . ' ' . $pair[1] );
	}

	$duplicate( $create( 'text', '0' ), 'text', 'Text zero reserves a value' );
	$live = $ok( $create( 'text', 'partition' ) );
	$ok( $create( 'text', 'partition', [ 'is_test' => true ] ) );
	$duplicate( $create( 'text', 'partition', [ 'is_test' => true ] ), 'text', 'Test/live partitions are separate and enforced' );
	$entry = $ok( $create( 'text', 'edit-original', [ 'request_key' => 'unique-idempotency-qa' ] ) );
	$replay = $ok( $create( 'text', 'edit-original', [ 'request_key' => 'unique-idempotency-qa' ] ) );
	$assert( $entry['id'] === $replay['id'], 'Keyed retry replays before duplicate checks' );
	$conflict = $create( 'text', 'edit-changed', [ 'request_key' => 'unique-idempotency-qa' ] );
	$assert( is_wp_error( $conflict ) && 'logical_forms_request_conflict' === $conflict->get_error_code(), 'Changed retry retains fingerprint conflict' );
	$duplicate( API::update_entry( $entry['id'], [ 'field_values' => [ $ids['text'] => 'CAFE' ] ], $entry['version'], $form['version'] ), 'text', 'Value edit checks other entries' );
	$ok( API::update_entry( $entry['id'], [ 'field_values' => [ $ids['text'] => 'edit-original' ] ], $entry['version'], $form['version'] ) );
	$assert( true, 'Unchanged value excludes itself' );
	$stale = API::update_entry( $entry['id'], [ 'field_values' => [ $ids['text'] => 'new' ] ], $entry['version'] + 10, $form['version'] );
	$assert( is_wp_error( $stale ) && 'logical_forms_entry_conflict' === $stale->get_error_code(), 'Entry version remains enforced' );
	$stale = API::update_entry( $entry['id'], [ 'field_values' => [ $ids['text'] => 'new' ] ], $entry['version'], $form['version'] - 1 );
	$assert( is_wp_error( $stale ) && 'logical_forms_form_conflict' === $stale->get_error_code(), 'Form version remains enforced' );
	$trashed = $ok( API::trash_entry( $live['id'], $live['version'] ) );
	$replacement = $ok( $create( 'text', 'partition' ) );
	$duplicate( API::restore_entry( $trashed['id'], 'accepted', $trashed['version'] ), 'text', 'Conflicting restore rejected' );
	$assert( 'trash' === $ok( API::get_entry( $live['id'] ) )['status'], 'Failed restore keeps original status' );
	$ok( API::delete_entry( $replacement['id'], $replacement['version'] ) );
	$restored = $ok( API::restore_entry( $trashed['id'], 'accepted', $trashed['version'] ) );
	$assert( 'accepted' === $restored['status'], 'Permanent deletion releases value' );
	$spam = $ok( API::update_entry( $restored['id'], [ 'status' => 'spam' ], $restored['version'] ) );
	$ok( $create( 'text', 'partition' ) );
	$duplicate( API::update_entry( $spam['id'], [ 'status' => 'accepted' ], $spam['version'] ), 'text', 'Spam promotion rechecks uniqueness' );
	$old1 = $ok( $create( 'legacy', 'old duplicate' ) );
	$old2 = $ok( $create( 'legacy', 'old duplicate' ) );
	$changed = $ok( API::update_field( $form['id'], $ids['legacy'], [
		'settings' => [
			'unique'            => true,
			'duplicate_message' => 'Pick another code.'
		],
	], $form['version'] ) );
	$form = $changed['form'];
	$duplicate( $create( 'legacy', 'old duplicate' ), 'legacy', 'Enabling uniqueness respects historic data' );
	$message = $create( 'legacy', 'old duplicate' );
	$assert( 'Pick another code.' === $message->get_error_data()['fields'][ $ids['legacy'] ]['message'], 'Custom duplicate message' );
	$ok( API::update_entry( $old1['id'], [ 'is_read' => true ], $old1['version'] ) );
	$ok( API::update_entry( $old2['id'], [ 'field_values' => [ $ids['legacy'] => 'old duplicate' ] ], $old2['version'], $form['version'] ) );
	$assert( true, 'Historic duplicates permit metadata and unchanged-value edits' );
	$unsupported = [ 'name', 'address', 'checkboxes', 'multiselect', 'content', 'section', 'consent', 'slider', 'rating' ];

	foreach ( $unsupported as $type ) {
		$field = $ok( Loader::fields()->create( 1, [
			'type'     => $type,
			'settings' => []
		] ) );
		$assert( ! $field->supports_unique_values() && ! isset( $field->get_settings_fields()['unique'] ), $type . ' does not inherit uniqueness' );
	}

	$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$ok( Loader::submissions()->submit( $request, [ $ids['text'] => 'browser-retry' ] ) );
	$ok( Loader::submissions()->submit( $request, [ $ids['text'] => 'browser-retry' ] ) );
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$duplicate( Loader::submissions()->submit( $request, [ $ids['text'] => 'browser-retry' ] ), 'text', 'Fresh browser attempt conflicts while identical retry succeeds' );
	file_put_contents( LFORMS_PATH . '.cache/no-duplicates/api-result.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
	echo count( $checks ) . ' uniqueness checks passed.';
	return;
}

if ( 'cleanup' === $mode ) {
	global $wpdb;

	foreach ( $fixture['extra_forms'] ?? [] as $extra_id ) {
		$extra = $ok( API::get_form( $extra_id ) );

		if ( 'No duplicates edge QA' !== $extra['title'] ) {
			throw new RuntimeException( 'Extra fixture ownership check failed.' );
		}

		$extra_entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $extra_id ) );

		foreach ( $extra_entries as $extra_entry_id ) {
			$extra_entry = $ok( API::get_entry( (int) $extra_entry_id ) );
			$ok( API::delete_entry( (int) $extra_entry_id, $extra_entry['version'] ) );
		}

		$wpdb->delete( Installer::table(), [ 'id' => $extra_id ] );
	}

	$entry_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );

	foreach ( $entry_ids as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( (int) $id, $entry['version'] ) );
	}

	wp_delete_post( $fixture['page'], true );
	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );
	$fixture['cleaned'] = true;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Owned uniqueness fixtures removed.';
}
