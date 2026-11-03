<?php
/**
 * Configuration transfer acceptance with tracked, disposable local records.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Notifications\Delivery;
use LogicalForms\Captcha\Settings as CaptchaSettings;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/transfer/';
$path = $directory . 'fixture.json';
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
global $wpdb;

if ( 'cleanup' === getenv( 'LF_TRANSFER_QA' ) ) {
	$fixture = json_decode( file_get_contents( $path ), true );

	foreach ( $fixture['forms'] as $id ) {
		$form = API::get_form( $id );

		if ( ! is_wp_error( $form ) && ! str_starts_with( $form['title'], 'Transfer QA ' ) ) {
			throw new RuntimeException( 'Fixture ownership mismatch' );
		}

		foreach ( array_reverse( Installer::tables() ) as $table ) {
			$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $id ] );
		}
	}

	foreach ( $fixture['posts'] as $id ) {
		wp_delete_post( $id, true );
	}

	WP_Session_Tokens::get_instance( 1 )->destroy( $fixture['token'] );
	unlink( $directory . 'settings.json' );
	unlink( $path );
	echo "Only tracked transfer forms, entries, pages and session removed.\n";
	return;
}

if ( file_exists( $path ) ) {
	throw new RuntimeException( 'Clean the existing transfer ledger before setup.' );
}

$fixture = [
	'forms' => [],
	'posts' => []
];
$save = static function () use ( &$fixture, $path ) {
	file_put_contents( $path, wp_json_encode( $fixture ) );
};
$remember = static function ( $form ) use ( &$fixture, $save, $ok ) {
	$form = $ok( $form );
	$fixture['forms'][] = $form['id'];
	$save();
	return $form;
};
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

$save();
$page = $ok( wp_insert_post( [
	'post_type'   => 'page',
	'post_status' => 'publish',
	'post_title'  => 'Transfer QA destination'
], true ) );
$fixture['posts'][] = $page;
$fixture['destination'] = $page;
$save();
$form = $remember( API::create_form( [ 'title' => 'Transfer QA café 日本語' ] ) );
$types = [ 'text', 'section', 'name', 'repeater', 'text', 'number', 'page_break', 'image_choices', 'date', 'time', 'checkboxes' ];

foreach ( $types as $type ) {
	$form = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' === $type ? 'text' : $type ], [], $form['version'] ) )['form'];
}

$groups = [
	3 => 2,
	5 => 4,
	6 => 4
];

foreach ( $groups as $child => $group ) {
	$form = $ok( API::move_field( $form['id'], $child, [
		'kind'   => 'row',
		'before' => null,
		'group'  => $group
	], $form['version'] ) )['form'];
}

$definition = $form['definition'];
$definition['fields'][7] = $ok( LogicalForms\Loader::fields()->create( 7, [ 'type' => 'page_break' ] ) )->to_array();
$definition['settings']['honeypot'] = false;
$definition['settings']['appearance'] = [
	'preset' => 'soft',
	'accent' => '#247454'
];
$definition['fields'][1]['settings']['required'] = true;
$definition['fields'][1]['settings']['prefill_source'] = 'parameter';
$definition['fields'][1]['settings']['prefill_parameter'] = 'topic';
$definition['fields'][11]['settings']['defaults'] = [ 'first', 'third' ];
$definition['fields'][8]['conditional_logic'] = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 1,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'show'
		],
	],
];
$confirmation = 0;

foreach ( $definition['actions']['items'] as $id => &$action ) {
	if ( 'notifications' === $action['area'] ) {
		$action['enabled'] = false;
	} else {
		$confirmation = $id;
		$action['settings']['format'] = 'html';
		$action['settings']['message'] = '<p>Transfer QA accepted {field:1}</p>';
	}
}

unset( $action );
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$fixture['source'] = $form['id'];
$fixture['confirmation'] = $confirmation;
$save();
$empty = $remember( API::create_form( [ 'title' => 'Transfer QA empty' ] ) );
$counts = [];

foreach ( array_slice( Installer::tables(), 1 ) as $table ) {
	$counts[ $table ] = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
}

$bundle = $ok( API::export_forms( [ $form['id'], $empty['id'] ] ) );
$exporter = new LogicalForms\Export\Forms( LogicalForms\Loader::forms() );
$json = $ok( $exporter->encode( $bundle ) );
$assert( str_contains( $json, 'café 日本語' ), 'Unicode remains readable in the JSON download' );
$assert( str_contains( $json, '"fields": {}' ), 'Empty field maps retain object encoding' );
$decoded = json_decode( $json, true );
$review = $ok( API::inspect_form_import( $decoded ) );
$assert( [] === $review['forms'][0]['errors'], 'Representative multi-page/group/compound definition passes review' );
$result = $ok( API::import_forms( $decoded ) );

foreach ( $result['created'] as $copy ) {
	$remember( $copy );
}

$copy = $result['created'][0];
$fixture['copy'] = $copy['id'];
$save();
$assert( 2 === count( $result['created'] ) && [] === $result['failed'], 'Selected forms create independent records' );
$assert( $form['id'] !== $copy['id'] && 1 === $copy['version'], 'Import allocates a new form identity and edit version' );
$assert( $form['definition'] === $copy['definition'], 'Field/action IDs, layout/order/defaults, conditions and appearance round trip exactly' );
$assert( $copy['next_field_id'] === $form['next_field_id'], 'Next field identity is derived from retained field IDs' );
$assert( ! isset( $bundle['forms'][0]['version'], $bundle['forms'][0]['created_at'], $bundle['settings'] ), 'Form exports exclude DB/edit metadata and global settings' );
$again = $ok( API::import_forms( $decoded, [ 'forms' => [ 0 ] ] ) );
$remember( $again['created'][0] );
$assert( $again['created'][0]['id'] !== $copy['id'], 'Repeat imports and duplicate titles remain separate creations' );
$bad = $decoded;
$bad['forms'][0]['definition']['fields'][1]['type'] = 'missing_extension';
$bad['forms'][1]['definition']['actions']['items'][1]['type'] = 'missing_action';
$review = $ok( API::inspect_form_import( $bad ) );
$assert( str_contains( implode( ' ', $review['forms'][0]['errors'] ), 'missing_extension' ), 'Missing field provider is identified without dropping it' );
$assert( str_contains( implode( ' ', $review['forms'][1]['errors'] ), 'missing_action' ), 'Missing action provider is identified' );
$assert( [] === $ok( API::import_forms( $bad ) )['created'], 'Unavailable providers do not produce partial forms' );
$bad = $decoded;
$bad['forms'][0]['definition']['fields'][8]['settings']['choices'][0]['image_id'] = [];
$assert( ! empty( $ok( API::inspect_form_import( $bad ) )['forms'][0]['errors'] ), 'Malformed image references fail without a PHP offset error' );
$bad = $decoded;
$bad['forms'][0]['definition']['fields'][8]['settings']['choices'][0]['image_id'] = $page;
$bad['forms'][0]['resources']['images'][ $page ] = [ 'url' => 'https://source.invalid/unavailable.jpg' ];
$review = $ok( API::inspect_form_import( $bad ) );
$assert( 0 === $review['forms'][0]['candidate']['definition']['fields'][8]['settings']['choices'][0]['image_id'] && $review['forms'][0]['warnings'], 'Foreign attachment IDs cannot adopt unrelated local records; labels/values survive' );
$bad = $decoded;
$settings = &$bad['forms'][0]['definition']['actions']['items'][ $confirmation ]['settings'];
$settings = [
	'mode'    => 'page',
	'page_id' => $page
];
unset( $settings );
$bad['forms'][0]['resources']['pages'][ $page ] = [ 'url' => 'https://source.invalid/thanks/' ];
$assert( ! empty( $ok( API::inspect_form_import( $bad ) )['forms'][0]['pages'] ), 'Foreign Page ID collision requires an explicit destination' );
$mapping = [ 0 => [ 'pages' => [ $page => $page ] ] ];
$review = $ok( API::inspect_form_import( $bad, $mapping ) );
$assert( [] === $review['forms'][0]['errors'], 'An explicit published destination Page resolves the review' );
$bad['forms'][0]['resources']['pages'][ $page ]['url'] = get_permalink( $page );
$assert( [] === $ok( API::inspect_form_import( $bad ) )['forms'][0]['errors'], 'Same-site Page URL resolves without a mapping' );
$invalids = [ [], array_replace( $decoded, [ 'format_version' => 99 ] ), array_replace( $decoded, [ 'forms' => [] ] ), array_replace( $decoded, [ 'schema_version' => 99 ] ) ];

foreach ( $invalids as $invalid ) {
	$assert( is_wp_error( API::import_forms( $invalid ) ), 'Unsupported or empty envelopes fail before writes' );
}

$assert( is_wp_error( API::import_forms( $decoded, [ 'forms' => [ 0, 1000 ] ] ) ), 'All selected positions validate before creating the first form' );
$assert( is_wp_error( LogicalForms\Admin\Tools::document( [ 'payload' => '{bad' ], [] ) ), 'Malformed JSON is rejected' );
$assert( is_wp_error( LogicalForms\Admin\Tools::document( [ 'payload' => str_repeat( ' ', LogicalForms\Export::MAX_BYTES + 1 ) ], [] ) ), 'Oversized JSON is rejected before decoding' );
$assert( is_wp_error( $exporter->encode( [
	'forms'   => [],
	'padding' => str_repeat( 'x', LogicalForms\Export::MAX_BYTES )
] ) ), 'Oversized downloads fail before headers' );
$stream = fopen( 'php://temp', 'w+' );
$assert( $exporter->write( $stream, $json ), 'Shared exporter writes the complete stream' );
rewind( $stream );
$assert( $json === stream_get_contents( $stream ), 'Shared stream has exact JSON bytes' );
fclose( $stream );
$originals = [
	Delivery::OPTION        => get_option( Delivery::OPTION, null ),
	'logical_forms_captcha' => get_option( 'logical_forms_captcha', null )
];
$expected = $originals;

try {
	$settings_bundle = $ok( API::export_settings() );
	$modes = [ 'background', 'synchronous' ];
	$themes = [ 'auto', 'light', 'dark' ];

	foreach ( $modes as $mode ) {
		foreach ( $themes as $theme ) {
			$settings_bundle['settings'] = [
				'email'    => [ 'mode' => $mode ],
				'captcha'  => [
					'provider'   => 'turnstile',
					'site_key'   => 'TransferQaSite',
					'secret_key' => 'TransferQaSecret',
					'theme'      => $theme
				],
				'messages' => \LogicalForms\Messages::settings()['values'],
			];
			$ok( API::import_settings( $settings_bundle ) );
			$expected = [
				Delivery::OPTION        => get_option( Delivery::OPTION ),
				'logical_forms_captcha' => get_option( 'logical_forms_captcha' )
			];
			$assert( $settings_bundle['settings'] === $ok( API::export_settings() )['settings'], $mode . '/' . $theme . ': complete settings and actual keys round trip' );
		}
	}

	$settings_bundle['settings']['captcha']['site_key'] = '';
	$settings_bundle['settings']['captcha']['secret_key'] = '';
	$ok( API::import_settings( $settings_bundle ) );
	$expected = [
		Delivery::OPTION        => get_option( Delivery::OPTION ),
		'logical_forms_captcha' => get_option( 'logical_forms_captcha' )
	];
	$assert( '' === CaptchaSettings::get()['secret_key'] && '' === CaptchaSettings::get()['site_key'], 'Blank source keys clear existing destination keys' );
	$before = $expected;
	$settings_bundle['settings']['captcha']['theme'] = 'unsupported';
	$assert( is_wp_error( API::import_settings( $settings_bundle ) ) && $before === [
		Delivery::OPTION        => get_option( Delivery::OPTION ),
		'logical_forms_captcha' => get_option( 'logical_forms_captcha' )
	], 'Entire settings snapshot validates before either writer runs' );
} finally {
	foreach ( $originals as $option => $original ) {
		if ( get_option( $option, null ) !== $expected[ $option ] ) {
			throw new RuntimeException( 'Concurrent settings edit preserved; fixture restore stopped.' );
		}

		if ( null === $original ) {
			delete_option( $option );
		} else {
			update_option( $option, $original, false );
		}
	}
}

foreach ( $counts as $table => $count ) {
	$assert( $count === $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ), 'Transfer creates no entries, field indexes or action runs: ' . $table );
}

wp_set_current_user( 0 );
$assert( is_wp_error( API::export_forms( [ $form['id'] ] ) ) && is_wp_error( API::import_forms( $decoded ) ), 'Anonymous users cannot read or import form configuration' );
$assert( is_wp_error( API::export_settings() ) && is_wp_error( API::import_settings( [] ) ), 'Anonymous users cannot read keys or import settings' );
wp_set_current_user( 1 );
file_put_contents( $directory . 'forms.json', $json );
file_put_contents( $directory . 'settings.json', $ok( ( new LogicalForms\Export\Settings() )->encode( $ok( API::export_settings() ) ) ) );
$post = $ok( wp_insert_post( [
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => 'Transfer QA imported embed',
	'post_content' => '[logical_forms id="' . $copy['id'] . '"]'
], true ) );
$fixture['posts'][] = $post;
$fixture['url'] = get_permalink( $post );
$save();
file_put_contents( $directory . 'php-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " configuration-transfer PHP checks passed; isolated browser fixture retained.\n";
