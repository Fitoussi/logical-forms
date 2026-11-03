<?php
/**
 * Global Messages acceptance with tracked local fixtures and exact restoration.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Messages;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/global-messages/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LF_MESSAGES_QA' );
$checks = [];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( $value, $message ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$snapshot = static function () {
	global $wpdb;
	$tables = Installer::tables();
	$profile_tables = $wpdb->get_col( "SHOW TABLES LIKE '%lprofiles%'" );
	$result = [];

	foreach ( array_merge( $tables, $profile_tables ) as $table ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY 1', $table ), ARRAY_A );
		$result[ $table ] = hash( 'sha256', wp_json_encode( $rows ) );
	}

	$options = $wpdb->get_results( $wpdb->prepare( "SELECT option_name,option_value FROM %i WHERE (option_name LIKE 'lforms%%' OR option_name LIKE 'logical_forms%%' OR option_name LIKE 'lprofiles%%' OR option_name LIKE 'logical_profiles%%') AND option_name<>%s ORDER BY option_name", $wpdb->options, Messages::OPTION ), ARRAY_A );
	$result['options'] = hash( 'sha256', wp_json_encode( $options ) );
	return $result;
};

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$fixture = json_decode( file_get_contents( $path ), true );
	$assert( $fixture['test_values'] === get_option( Messages::OPTION ), 'Only the exact recorded test message option may be restored' );

	foreach ( $fixture['forms'] as $id ) {
		$form = $ok( API::get_form( $id ) );
		$assert( str_starts_with( $form['title'], 'Global Messages QA' ), 'Fixture ownership verified' );

		foreach ( array_reverse( Installer::tables() ) as $table ) {
			$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $id ] );
		}
	}

	wp_delete_post( $fixture['page'], true );
	WP_Session_Tokens::get_instance( 1 )->destroy( $fixture['token'] );

	if ( null === $fixture['original'] ) {
		delete_option( Messages::OPTION );
	} else {
		update_option( Messages::OPTION, $fixture['original'], false );
	}

	$assert( $fixture['original'] === get_option( Messages::OPTION, null ), 'The original message option is restored exactly' );

	$assert( $fixture['baseline'] === $snapshot(), 'All existing plugin and Profiles tables/options match the baseline' );
	file_put_contents( $directory . 'preservation.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
	unlink( $path );
	echo count( $checks ) . " cleanup/preservation checks passed.\n";
	return;
}

if ( file_exists( $path ) && 'resume' !== $mode ) {
	throw new RuntimeException( 'Clean the previous Messages fixture first.' );
}

$fixture = 'resume' === $mode ? json_decode( file_get_contents( $path ), true ) : [
	'original' => get_option( Messages::OPTION, null ),
	'baseline' => $snapshot(),
	'forms'    => [],
];
$save_fixture = static function () use ( &$fixture, $path ) {
	file_put_contents( $path, wp_json_encode( $fixture ) );
};
$save_fixture();
$defaults = $ok( Messages::prepare( [] ) );
$assert( 28 === count( $defaults ), '28 explicit message controls have blank defaults' );
$assert( is_wp_error( Messages::prepare( [ 'required' => null ] ) ), 'Nonstring templates are rejected' );
$assert( is_wp_error( Messages::prepare( [ 'required' => '<b>Required</b>' ] ) ), 'HTML is rejected rather than executed' );
$assert( is_wp_error( Messages::prepare( [ 'required' => str_repeat( 'x', 1001 ) ] ) ), 'Message size is bounded' );
$assert( is_wp_error( Messages::prepare( [ 'unknown' => 'x' ] ) ), 'Unknown settings fail before writes' );
$current = $ok( Messages::settings() );
$assert( is_wp_error( Messages::save( [], $current['version'] ) ), 'Incomplete edits cannot erase other preferences' );
wp_set_current_user( 0 );
$assert( is_wp_error( Messages::save( $defaults, $current['version'] ) ), 'Public callers cannot write Messages' );
wp_set_current_user( 1 );
$overrides = $defaults;

foreach ( $defaults as $key => $unused ) {
	$overrides[ $key ] = 'Global ' . $key . ' {min}/{max}/{step}/{base}/{format}/{types}/{size}';
}

$overrides['required'] = 'Global required.';
$overrides['email_invalid'] = 'Global email.';
$overrides['email_confirmation'] = 'Global email mismatch.';
$overrides['min_length'] = 'At least {min} characters, please.';
$overrides['max_length'] = 'At most {max} characters, please.';
$overrides['number_min'] = 'Minimum is {min}.';
$overrides['number_max'] = 'Maximum is {max}.';
$overrides['number_step'] = 'Step {step} from {base}.';
$overrides['date_invalid'] = 'Global date.';
$overrides['date_min'] = 'Date starts {min}.';
$overrides['time_invalid'] = 'Global time.';
$overrides['time_interval'] = 'Every {step} minutes from {base}.';
$overrides['input_mask'] = 'Format {format}.';
$overrides['min_selections'] = 'Choose at least {min}.';
$overrides['upload_limits'] = 'Allowed {types}, up to {size}.';
$overrides['upload_count'] = 'At most {max} files.';

if ( 'resume' === $mode ) {
	$assert( [] === $fixture['forms'] && $overrides === get_option( Messages::OPTION ), 'Interrupted fixture still owns the exact test option and has no forms' );
	$fixture['baseline'] = $snapshot();
	$save_fixture();
	$ok( Messages::save( $defaults, $current['version'] ) );
	$current = $ok( Messages::settings() );
}

$fixture['test_values'] = $overrides;
$save_fixture();
$ok( Messages::save( $overrides, $current['version'] ) );
$assert( is_wp_error( Messages::save( $defaults, $current['version'] ) ), 'A stale Settings tab cannot overwrite a newer edit' );
$assert( 'Fallback' === Messages::get( 'extension_message', 'Fallback' ), 'Unknown provider messages retain their fallback' );
$assert( '100% literal {unknown}' === Messages::get( 'extension_message', '100% literal {unknown}' ), 'Provider fallback stays untouched' );
$create = static function ( $type, $settings = [] ) use ( $ok ) {
	return $ok( Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => $settings,
	] ) );
};
$cases = [
	[ 'text', [ 'required' => true ], '', 'Global required.', 'logical_forms_required' ],
	[ 'text', [ 'min_length' => '3' ], 'ab', 'At least 3 characters, please.', 'logical_forms_min_length' ],
	[ 'paragraph', [ 'max_length' => '3' ], 'abcd', 'At most 3 characters, please.', 'logical_forms_max_length' ],
	[ 'rich_text', [ 'min_length' => '3' ], '<p>a</p>', 'At least 3 characters, please.', 'logical_forms_min_length' ],
	[ 'email', [], 'bad', 'Global email.', 'logical_forms_email_invalid' ],
	[ 'number', [ 'min' => '2' ], '1', 'Minimum is 2.', 'logical_forms_number_min' ],
	[ 'number', [ 'max' => '4' ], '5', 'Maximum is 4.', 'logical_forms_number_max' ],
	[
		'number',
		[
			'step' => '2',
			'min'  => '0'
		],
		'3',
		'Step 2 from 0.',
		'logical_forms_number_step',
	],
	[ 'date', [], 'bad', 'Global date.', 'logical_forms_date_invalid' ],
	[ 'date', [ 'min' => '2026-01-01' ], '2025-12-31', 'Date starts 2026-01-01.', 'logical_forms_date_limits' ],
	[ 'time', [], 'bad', 'Global time.', 'logical_forms_time_invalid' ],
	[ 'time', [ 'interval' => '15' ], '12:07', 'Every 15 minutes from 00:00.', 'logical_forms_time_limits' ],
	[ 'text', [ 'input_mask' => '999-99-9999' ], '123', 'Format 000-00-0000.', 'logical_forms_input_mask' ],
	[ 'checkboxes', [ 'min_selections' => '2' ], [ 'first' ], 'Choose at least 2.', 'logical_forms_min_selections' ],
];

foreach ( $cases as $case ) {
	$type = $case[0];
	$settings = $case[1];
	$value = $case[2];
	$message = $case[3];
	$code = $case[4];
	$field = $create( $type, $settings );
	$error = $field->process( $value );
	$assert( is_wp_error( $error ) && $code === $error->get_error_code() && $message === $error->get_error_message(), $type . ': contextual PHP message and error code ' . $code );
	$settings['invalid_message'] = 'Field wins.';
	$settings['required_message'] = 'Field wins.';
	$error = $create( $type, $settings )->process( $value );
	$assert( 'Field wins.' === $error->get_error_message(), $type . ': field override wins over site defaults' );
}

$email = $create( 'email', [ 'confirmation' => true ] );
$assert( 'Global email mismatch.' === $email->validate_confirmation( 'person@example.com', 'other@example.com' )->get_error_message(), 'Email confirmation uses its distinct global message' );
$name_settings = $create( 'name' )->get_settings();
$name_settings['inputs'][0]['required'] = true;
$name = $create( 'name', $name_settings )->process( [] );
$assert( 'Global required.' === $name->get_error_message() && 'Global required.' === $name->get_error_data()['inputs']['first']['message'], 'Compound Required preserves part keys and resolves part feedback' );
$upload = $create( 'file_upload' );
$assert( str_contains( $upload->get_validation_options()['upload_limits_message'], 'Allowed jpg' ), 'Upload JS receives effective types and size' );
$assert( 'At most 1 files.' === $upload->get_validation_options()['upload_count_message'], 'Upload count is formatted for the actual field' );
$assert( 'Minimum is 2.' === $create( 'number', [ 'min' => '2' ] )->get_validation_options()['number_min_message'], 'Browser numeric minimum matches PHP' );
$assert( 'At least 3 characters, please.' === $create( 'text', [ 'min_length' => '3' ] )->get_validation_options()['min_message'], 'Browser character minimum matches PHP' );
$bundle = $ok( API::export_settings() );
$assert( $bundle['settings']['messages'] === $overrides, 'Site settings export contains the complete message map' );
$assert( ! is_wp_error( LogicalForms\Import\Settings::prepare( $bundle['settings'] ) ), 'Complete settings export is valid import input' );
$bundle['settings']['messages']['required'] = '<script>bad</script>';
$assert( is_wp_error( LogicalForms\Import\Settings::prepare( $bundle['settings'] ) ), 'Invalid imported messages fail before any category writes' );

$settings_by_type = [
	[ 'text', [ 'required' => true ] ],
	[ 'text', [ 'min_length' => '3' ] ],
	[ 'email', [] ],
	[
		'number',
		[
			'min'  => '2',
			'max'  => '10',
			'step' => '2'
		],
	],
	[ 'date', [ 'input_style' => 'dropdowns' ] ],
	[
		'time',
		[
			'input_style' => 'separate',
			'interval'    => '15'
		],
	],
	[ 'text', [ 'input_mask' => '999-99-9999' ] ],
	[ 'checkboxes', [ 'min_selections' => '2' ] ],
	[ 'file_upload', [] ],
	[ 'email', [ 'confirmation' => true ] ],
];
$form = $ok( API::create_form( [ 'title' => 'Global Messages QA' ] ) );
$fixture['forms'][] = $form['id'];
$save_fixture();

foreach ( $settings_by_type as $configuration ) {
	$type = $configuration[0];
	$settings = $configuration[1];
	$form = $ok( API::add_field( $form['id'], [
		'type'     => $type,
		'settings' => $settings,
	], [], $form['version'] ) )['form'];
}

$definition = $form['definition'];

foreach ( $definition['actions']['items'] as &$action ) {
	if ( 'email' === $action['type'] ) {
		$action['enabled'] = false;
	}
}

unset( $action );
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$fixture['form'] = $form['id'];
$fixture['page'] = wp_insert_post( [
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => 'Global Messages QA',
	'post_content' => '[logical_forms id="' . $form['id'] . '"]',
] );
$fixture['url'] = get_permalink( $fixture['page'] );
$fixture['token'] = WP_Session_Tokens::get_instance( 1 )->create( time() + 3600 );
$fixture['cookies'] = [];

$cookie_names = [
	'logged_in'   => LOGGED_IN_COOKIE,
	'secure_auth' => SECURE_AUTH_COOKIE
];

foreach ( $cookie_names as $scheme => $cookie ) {
	$fixture['cookies'][] = [
		'name'   => $cookie,
		'value'  => wp_generate_auth_cookie( 1, time() + 3600, $scheme, $fixture['token'] ),
		'url'    => home_url(),
		'secure' => true,
	];
}

$fixture['overrides'] = $overrides;
$save_fixture();
file_put_contents( $directory . 'php-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " global Messages PHP checks passed; isolated browser fixture ready.\n";
