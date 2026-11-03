<?php
/**
 * Owned navigation fixtures, PHP acceptance and original-data fingerprints.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/navigation/';
$mode = getenv( 'LFORMS_NAV_QA' );

if ( 'baseline' === $mode ) {
	global $wpdb;
	$tables = [ Installer::table(), Installer::entries_table(), Installer::index_table(), $wpdb->prefix . 'logical_forms_action_runs' ];
	$baseline = [];

	foreach ( $tables as $table ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );

		if ( $wpdb->last_error ) {
			throw new RuntimeException( $wpdb->last_error );
		}

		foreach ( $rows as $row ) {
			$baseline[ $table ][ $row['id'] ] = hash( 'sha256', wp_json_encode( $row ) );
		}
	}

	file_put_contents( $directory . 'database-before.json', wp_json_encode( $baseline ) );
	echo "Original row fingerprints recorded.\n";
	return;
}

$path = $directory . 'fixture.json';
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() . ' ' . wp_json_encode( $result->get_error_data() ) );
	}

	return $result;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) && empty( json_decode( file_get_contents( $path ), true )['cleaned'] ) ) {
		throw new RuntimeException( 'Owned fixture already exists.' );
	}

	$fixture = [
		'forms' => [],
		'posts' => []
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );

	$methods = [ 'ajax', 'reload', 'js' ];
	$types = [ 'text', 'email', 'date', 'file_upload', 'rich_text', 'text' ];
	$boundaries = [ 1, 6 ];

	foreach ( $methods as $method ) {
		$form = $ok( API::create_form( [ 'title' => 'Navigation QA ' . $method ] ) );
		$fixture['forms'][ $method ] = $form['id'];
		file_put_contents( $path, wp_json_encode( $fixture ) );

		foreach ( $types as $type ) {
			$added = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) );
			$form = $added['form'];
		}

		foreach ( $boundaries as $row ) {
			$added = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], [
				'kind'   => 'row',
				'before' => $form['definition']['layout']['rows'][ $row ]['id']
			], $form['version'] ) );
			$form = $added['form'];
		}

		$definition = $form['definition'];
		$definition['settings']['submission_method'] = $method;
		$definition['settings']['pagination']['first_page_title'] = 'Start';
		$definition['fields'][1]['settings']['required'] = true;
		$definition['fields'][1]['settings']['unique'] = true;
		$definition['fields'][7]['settings']['label'] = 'Details';
		$definition['fields'][2]['settings']['required'] = true;
		$definition['fields'][2]['settings']['confirmation'] = true;
		$definition['fields'][3]['settings']['required'] = true;
		$definition['fields'][8]['settings']['label'] = 'Finish';
		$definition['fields'][6]['settings']['required'] = true;

		foreach ( $definition['actions']['items'] as &$action ) {
			if ( 'notifications' === $action['area'] ) {
				$action['enabled'] = false;
			}
		}

		unset( $action );
		$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
		$post = $ok( wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Navigation QA ' . $method,
			'post_name'    => 'lforms-navigation-qa-' . $form['id'],
			'post_content' => '[logical_forms id="' . $form['id'] . '"]',
		], true ) );
		$fixture['posts'][] = $post;
		$fixture['urls'][ $method ] = get_permalink( $post );
		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	$fixture['repeat'] = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Navigation QA repeated',
		'post_content' => '[logical_forms id="' . $fixture['forms']['ajax'] . '"][logical_forms id="' . $fixture['forms']['ajax'] . '"]',
	], true ) );
	$fixture['repeat_url'] = get_permalink( $fixture['repeat'] );
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo "Navigation fixtures ready.\n";
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );

if ( 'silence' === $mode ) {
	foreach ( $fixture['forms'] as $id ) {
		$form = $ok( API::get_form( $id ) );
		$definition = $form['definition'];

		foreach ( $definition['actions']['items'] as &$action ) {
			if ( 'notifications' === $action['area'] ) {
				$action['enabled'] = false;
			}
		}

		unset( $action );
		$ok( API::update_form( $id, [ 'definition' => $definition ], $form['version'] ) );
	}

	echo "Owned notification actions disabled.\n";
	return;
}

if ( 'auth' === $mode ) {
	if ( isset( $fixture['session'] ) ) {
		WP_Session_Tokens::get_instance( 1 )->destroy( $fixture['session'] );
	}

	$expiration = time() + HOUR_IN_SECONDS;
	$fixture['session'] = WP_Session_Tokens::get_instance( 1 )->create( $expiration );
	$fixture['cookies'] = [];
	$schemes = [
		LOGGED_IN_COOKIE   => 'logged_in',
		AUTH_COOKIE        => 'auth',
		SECURE_AUTH_COOKIE => 'secure_auth',
	];

	foreach ( $schemes as $name => $scheme ) {
		$fixture['cookies'][] = [
			'name'     => $name,
			'value'    => wp_generate_auth_cookie( 1, $expiration, $scheme, $fixture['session'] ),
			'domain'   => 'gmwdev.local',
			'path'     => '/',
			'httpOnly' => true,
		];
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo "Owned browser session ready.\n";
	return;
}

if ( 'single' === $mode ) {
	$form = $ok( API::create_form( [ 'title' => 'Navigation QA single' ] ) );
	$fixture['forms']['single'] = $form['id'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$added = $ok( API::add_field( $form['id'], [
		'type'     => 'text',
		'settings' => [ 'required' => true ]
	], [], $form['version'] ) );
	$form = $added['form'];
	$definition = $form['definition'];

	foreach ( $definition['actions']['items'] as &$action ) {
		if ( 'notifications' === $action['area'] ) {
			$action['enabled'] = false;
		}
	}

	unset( $action );
	$ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$post = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Navigation QA single',
		'post_content' => '[logical_forms id="' . $form['id'] . '"]',
	], true ) );
	$fixture['posts'][] = $post;
	$fixture['urls']['single'] = get_permalink( $post );
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo "Single-page fixture ready.\n";
	return;
}

if ( 'checks' === $mode ) {
	global $wpdb;
	$checks = [];
	$assert = static function ( $valid, $label ) use ( &$checks ): void {
		if ( ! $valid ) {
			throw new RuntimeException( $label );
		}

		$checks[] = $label;
	};
	$run = json_decode( file_get_contents( $directory . 'run.json' ), true );
	$created = [];

	foreach ( $fixture['forms'] as $id ) {
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) ) as $entry_id ) {
			$entry = $ok( API::get_entry( (int) $entry_id ) );

			if ( str_ends_with( $entry['field_values'][1], (string) $run['stamp'] ) ) {
				$created[] = $entry;
				$assert( 'qa@example.com' === $entry['field_values'][2] && '2026-11-01' === $entry['field_values'][3] && str_contains( $entry['field_values'][5], '<strong>rich text</strong>' ), 'Canonical email, Date and Rich Text survive navigation: ' . $entry_id );
				$assert( 1 === count( $entry['field_values'][4] ) && get_post( (int) $entry['field_values'][4][0] ) instanceof WP_Post, 'Exactly one retained upload is claimed: ' . $entry_id );
				$assert( ! isset( $entry['field_values'][7], $entry['field_values'][8] ) && ! isset( $entry['field_values']['confirmations'] ), 'Page Breaks and repeated email are not stored: ' . $entry_id );
			}
		}
	}

	$assert( 6 === count( $created ), 'Six complete browser flows create exactly six entries; retries and rejected duplicates create none' );
	$form = $ok( API::get_form( $fixture['forms']['ajax'] ) );
	$original = $form['definition'];
	$defaulted = $original;
	unset( $defaulted['settings']['submission_method'] );
	$assert( \LogicalForms\Forms\Definition::readable( $defaulted ) && 'ajax' === \LogicalForms\Forms\Settings::prepare( $defaulted['settings'] )['submission_method'], 'Adding an optional submission setting does not invalidate saved definitions' );
	$assert( 'ajax' === \LogicalForms\Forms\Settings::defaults()['submission_method'] && 3 === count( \LogicalForms\Forms\Settings::choices( 'submission_method' ) ), 'AJAX remains default with exactly three navigation modes' );
	$local = $ok( API::get_form( $fixture['forms']['js'] ) );
	$assert( 'js' === $local['definition']['settings']['submission_method'], 'JS navigation persists through the same form settings contract' );
	$seed = null;

	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) ) as $entry_id ) {
		$candidate = $ok( API::get_entry( (int) $entry_id ) );

		if ( 'used-value' === $candidate['field_values'][1] ) {
			$seed = $candidate;
		}
	}

	$seed = $seed ?? $ok( API::create_entry( $form['id'], [
		1 => 'used-value',
		2 => 'seed@example.com',
		3 => '2026-11-01',
		6 => 'Seed'
	], $form['version'] ) );
	$model = $ok( API::get_form_object( $form['id'] ) );
	$count = static function () use ( $wpdb, $form ) {
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );
	};
	$before = $count();
	$run_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', \LogicalForms\Actions\RunStorage::table(), $form['id'] ) );
	wp_set_current_user( 0 );
	$_COOKIE[ \LogicalForms\Submissions\Browser::COOKIE ] = str_repeat( 'c', 64 );
	$workflow = \LogicalForms\Loader::submissions();
	$issue = static function ( $form, $values, $page = '1', $intent = 'next' ) use ( $ok ) {
		$controls = $ok( \LogicalForms\Submissions\Browser::issue( $form ) );
		$input = [
			'complete'      => $controls['token'],
			'website'       => '',
			'fields'        => $values,
			'confirmations' => [ 2 => 'qa@example.com' ],
			'page'          => $page,
			'intent'        => $intent,
		];
		return array_replace( $controls, $input );
	};
	$request = $issue( $form, [] );
	$result = $workflow->request( $request );
	$assert( [1] === array_keys( $result['error']->get_error_data()['fields'] ), 'PHP Next validates current-page required only' );
	$result = $workflow->request( $issue( $form, [ 1 => 'used-value' ] ) );
	$assert( isset( $result['error']->get_error_data()['fields'][1] ), 'PHP No duplicates runs before Next without reserving a value' );
	$result = $workflow->request( $issue( $form, [ 1 => 'unused-value' ] ) );
	$assert( 2 === $result['page'] && ! isset( $result['error'] ), 'PHP Next advances without validating future required values' );
	$result = $workflow->request( $issue( $form, [], '2', 'previous' ) );
	$assert( 1 === $result['page'] && ! isset( $result['error'] ), 'PHP Previous bypasses ordinary validation' );
	$backward = $issue( $form, [], '3', 'previous' );
	$backward['target_page'] = '1';
	$result = $workflow->request( $backward );
	$assert( 1 === $result['page'] && ! isset( $result['error'] ), 'Backward page API requests can return directly to an earlier eligible page' );
	$result = $workflow->request( $issue( $form, [], '3', 'submit' ) );
	$assert( 1 === $result['page'] && 3 === count( array_unique( array_map( static function ( $id ) use ( $model ) { return $model->get_field_page( $id ); }, array_keys( $result['error']->get_error_data()['fields'] ) ) ) ), 'Forged direct final Submit validates every page and opens first error' );

	$mutations = [
		[ 'page', '999' ],
		[ 'intent', 'unknown' ],
		[ 'complete', 'invalid' ],
	];

	foreach ( $mutations as $mutation ) {
		$bad = $request;
		$bad[ $mutation[0] ] = $mutation[1];
		$result = $workflow->request( $bad );
		$assert( is_wp_error( $result['error'] ), 'Invalid browser operation rejected: ' . $mutation[0] );
	}

	$assert( $before === $count(), 'Page checks and invalid final submissions create no entries' );
	$assert( $run_count === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', \LogicalForms\Actions\RunStorage::table(), $form['id'] ) ), 'Page validation and invalid final submissions create no action runs' );
	wp_set_current_user( 1 );
	$definition = $original;
	$logic = [
		'enabled'  => true,
		'action'   => 'hide',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => 1,
				'input'    => '',
				'operator' => 'is',
				'value'    => 'gate'
			],
		],
	];
	$definition['fields'][7]['settings']['next_button_logic'] = $logic;
	$page_logic = $logic;
	$page_logic['rules'][0]['value'] = 'skip';
	$definition['fields'][8]['conditional_logic'] = $page_logic;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	wp_set_current_user( 0 );
	$result = $workflow->request( $issue( $form, [ 1 => 'gate' ] ) );
	$assert( 'logical_forms_next_unavailable' === $result['error']->get_error_code(), 'PHP enforces Next-button logic even when browser hiding is bypassed' );
	$result = $workflow->request( $issue( $form, [ 1 => 'skip' ] ) );
	$assert( [1,2] === $result['eligible_pages'], 'Server eligibility skips conditionally excluded following pages' );
	$conditional_request = $issue( $form, [
		1 => 'ordinary',
		2 => 'qa@example.com',
		3 => '2026-11-01',
		6 => 'cross'
	], '3', 'submit' );
	$workflow->request( $conditional_request );
	$conditional_request['fields'][1] = 'skip';
	$conditional_request['intent'] = 'next';
	$conditional_request['page'] = '1';
	$result = $workflow->request( $conditional_request );
	$assert( ! isset( $result['error']->get_error_data()['fields'][6] ) && isset( $result['error']->get_error_data()['fields'][2] ), 'Conditionally excluded fields lose cached errors while other errors remain' );
	$old_request = $issue( $form, [ 1 => 'stale' ] );
	$accepted_request = $issue( $form, [
		1 => 'retry-after-edit-' . bin2hex( random_bytes( 4 ) ),
		2 => 'qa@example.com',
		3 => '2026-11-01',
		6 => 'Finished'
	], '3', 'submit' );
	$accepted = $workflow->request( $accepted_request );
	$assert( ! empty( $accepted['accepted'] ) && ! isset( $accepted['values'], $accepted['request'], $accepted['confirmations'] ), 'Accepted browser outcome retains only safe confirmation, never values or credentials' );
	wp_set_current_user( 1 );
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $original ], $form['version'] ) );
	wp_set_current_user( 0 );
	$result = $workflow->request( $old_request );
	$assert( 409 === $result['error']->get_error_data()['status'], 'Stale Next requests fail the existing form version check' );
	$replay = $workflow->request( $accepted_request );
	$assert( ! empty( $replay['accepted'] ) && $count() === $before + 1, 'Accepted retry still succeeds after a form edit without another entry' );
	wp_set_current_user( 1 );
	$ok( API::delete_entry( $seed['id'], $seed['version'] ) );
	file_put_contents( $directory . 'php-results.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
	echo count( $checks ) . " navigation PHP checks passed.\n";
	return;
}

if ( 'cleanup' === $mode ) {
	global $wpdb;

	foreach ( $fixture['forms'] as $id ) {
		$form = $ok( API::get_form( $id ) );

		if ( ! str_starts_with( $form['title'], 'Navigation QA ' ) ) {
			throw new RuntimeException( 'Fixture ownership changed.' );
		}

		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) ) as $entry_id ) {
			$entry = $ok( API::get_entry( (int) $entry_id ) );
			$ok( API::delete_entry( (int) $entry_id, $entry['version'] ) );
		}

		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key=%s AND meta_value=%s', $wpdb->postmeta, '_logical_forms_upload_form', (string) $id ) ) as $attachment_id ) {
			$ok( \LogicalForms\Uploads::remove( (int) $attachment_id ) );
		}

		$wpdb->delete( Installer::table(), [ 'id' => $id ] );
	}

	$cache_prefixes = [ 'lforms_page_errors_', 'lforms_receipt_' ];

	foreach ( $cache_prefixes as $prefix ) {
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT option_name,option_value FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_' . $prefix ) . '%' ), ARRAY_A ) as $option ) {
			$errors = maybe_unserialize( $option['option_value'] );

			if ( in_array( $errors['form_id'] ?? 0, $fixture['forms'], true ) ) {
				delete_transient( substr( $option['option_name'], strlen( '_transient_' ) ) );
			}
		}
	}

	if ( isset( $fixture['session'] ) ) {
		WP_Session_Tokens::get_instance( 1 )->destroy( $fixture['session'] );
		unset( $fixture['session'], $fixture['cookies'] );
	}

	foreach ( array_merge( $fixture['posts'], [ $fixture['repeat'] ] ) as $post ) {
		wp_delete_post( $post, true );
	}

	$fixture['cleaned'] = true;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo "Owned navigation fixtures removed.\n";
	return;
}

if ( 'preserve' === $mode ) {
	global $wpdb;
	$before = json_decode( file_get_contents( $directory . 'database-before.json' ), true );
	$changes = [];

	foreach ( $before as $table => $rows ) {
		foreach ( $rows as $id => $hash ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $table, $id ), ARRAY_A );

			if ( ! $row || hash( 'sha256', wp_json_encode( $row ) ) !== $hash ) {
				$changes[] = $table . ':' . $id;
			}
		}
	}

	$result = [
		'original_counts'       => array_map( 'count', $before ),
		'changed_original_rows' => $changes
	];
	file_put_contents( $directory . 'preservation.json', wp_json_encode( $result, JSON_PRETTY_PRINT ) );
	echo wp_json_encode( $result ) . "\n";
}
