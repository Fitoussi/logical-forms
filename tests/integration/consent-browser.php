<?php
/**
 * Disposable Consent browser fixtures and exact cleanup ledger.
 *
 * @package LogicalForms\Tests
 */
use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/consent/';
wp_mkdir_p( $directory );
$path = $directory . 'browser.json';
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};

if ( 'cleanup' === getenv( 'LF_CONSENT_MODE' ) ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	global $wpdb;
	$owned = array_column( $fixture['forms'], 'form' );
	$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_lforms_receipt_' ) . '%', $wpdb->esc_like( '_transient_lforms_page_errors_' ) . '%' ) );

	foreach ( $names as $name ) {
		$key = substr( $name, strlen( '_transient_' ) );
		$feedback = get_transient( $key );

		if ( is_array( $feedback ) && in_array( $feedback['form_id'] ?? null, $owned, true ) ) {
			delete_transient( $key );
		}
	}

	foreach ( $fixture['forms'] as $item ) {
		foreach ( array_reverse( Installer::tables() ) as $table ) {
			$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $item['form'] ] );
		}

		wp_delete_post( $item['post'], true );
	}

	WP_Session_Tokens::get_instance( 1 )->destroy( $fixture['token'] );
	unlink( $path );
	echo "Consent fixtures and exact test session removed.\n";
	return;
}

if ( 'check' === getenv( 'LF_CONSENT_MODE' ) ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	$checks = [];

	foreach ( $fixture['forms'] as $mode => $item ) {
		$entries = $ok( API::query_entries( [
			'form_id' => $item['form'],
			'include' => 'full'
		] ) );

		if ( 2 !== $entries['total'] ) {
			throw new RuntimeException( 'Expected JS and no-JS entries for ' . $mode );
		}

		foreach ( $entries['items'] as $entry ) {
			$v = $entry['field_values'];

			if ( true !== $v[1]['accepted'] || false !== $v[2]['accepted'] || true !== $v[3]['rows'][0]['fields'][4]['accepted'] ) {
				throw new RuntimeException( 'Browser snapshots differ from checked/unchecked state.' );
			}

			if ( ! str_contains( $v[1]['description'], '<strong>privacy</strong>' ) || 'I accept the policy' !== $v[1]['checkbox_label'] ) {
				throw new RuntimeException( 'Missing browser wording.' );
			}

			$checks[] = $mode . ' ' . $v[5] . ': standalone, optional and repeated Consent saved';
		}
	}

	file_put_contents( $directory . 'browser-storage.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
	echo count( $checks ) . " browser entry checks passed.\n";
	return;
}

if ( file_exists( $path ) ) {
	throw new RuntimeException( 'Fixture already exists.' );
}

$fixture = [ 'forms' => [] ];
$fixture['token'] = WP_Session_Tokens::get_instance( 1 )->create( time() + 3600 );
$fixture['cookies'] = [
	[
		'name'   => LOGGED_IN_COOKIE,
		'value'  => wp_generate_auth_cookie( 1, time() + 3600, 'logged_in', $fixture['token'] ),
		'url'    => home_url(),
		'secure' => true
	],
	[
		'name'   => SECURE_AUTH_COOKIE,
		'value'  => wp_generate_auth_cookie( 1, time() + 3600, 'secure_auth', $fixture['token'] ),
		'url'    => home_url(),
		'secure' => true
	],
];
file_put_contents( $path, wp_json_encode( $fixture ) );

$modes = [
	'ajax',
	'reload',
];
$types = [
	'consent',
	'consent',
	'repeater',
	'consent',
	'text',
	'page_break',
];

foreach ( $modes as $mode ) {
	$form = $ok( API::create_form( [ 'title' => 'Consent browser QA ' . $mode ] ) );
	$fixture['forms'][ $mode ] = [
		'form' => $form['id'],
		'post' => 0
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );

	foreach ( $types as $type ) {
		$placement = 'page_break' === $type ? [
			'kind'   => 'row',
			'before' => $form['definition']['layout']['rows'][4]['id']
		] : [];
		$r = $ok( API::add_field( $form['id'], [ 'type' => $type ], $placement, $form['version'] ) );
		$form = $r['form'];
	}

	$r = $ok( API::move_field( $form['id'], 4, [
		'kind'   => 'row',
		'before' => null,
		'group'  => 3
	], $form['version'] ) );
	$form = $r['form'];
	$d = $form['definition'];
	$d['settings']['submission_method'] = $mode;
	$d['settings']['honeypot'] = false;
	$d['fields'][1]['settings']['label'] = 'Privacy agreement';
	$d['fields'][1]['settings']['agreement'] = 'I accept the policy';
	$d['fields'][1]['settings']['help'] = '<p>Original <strong>privacy</strong> agreement.</p><ul><li>Term one</li></ul>';
	$d['fields'][2]['settings']['required'] = false;
	$d['fields'][5]['settings']['required'] = true;

	foreach ( $d['actions']['items'] as &$action ) {
		if ( 'notifications' === $action['area'] ) {
			$action['enabled'] = false;
		}
	}

	unset( $action );
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $d ], $form['version'] ) );
	$post = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Consent browser QA ' . $mode,
		'post_content' => '[logical_forms id="' . $form['id'] . '"]'
	], true ) );
	$fixture['forms'][ $mode ]['post'] = $post;
	$fixture['forms'][ $mode ]['url'] = get_permalink( $post );
	file_put_contents( $path, wp_json_encode( $fixture ) );
}

echo "Two disposable Consent browser forms prepared.\n";
