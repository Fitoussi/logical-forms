<?php
/**
 * Appearance settings and disposable frontend/browser fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Forms\Appearance;
use LogicalForms\Forms\Settings;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/appearance/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LF_APPEARANCE_QA' );
$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};

if ( 'cleanup' === $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	global $wpdb;

	foreach ( $fixture['forms'] as $item ) {
		foreach ( array_reverse( Installer::tables() ) as $table ) {
			$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $item['id'] ] );
		}
	}

	wp_delete_post( $fixture['post'], true );
	WP_Session_Tokens::get_instance( 1 )->destroy( $fixture['token'] );
	unlink( $path );
	echo "Only Appearance fixtures and their test session removed.\n";
	return;
}

if ( file_exists( $path ) ) {
	throw new RuntimeException( 'An Appearance fixture ledger already exists; clean it before another setup.' );
}

$defaults = Appearance::defaults();
$assert( 'clean' === $ok( Settings::prepare( [] ) )['appearance']['preset'], 'Saved forms without appearance resolve Clean without a migration' );
$assert( $defaults === $ok( Appearance::prepare( [] ) ), 'Empty overrides resolve complete native defaults' );
$invalid = [
	[ 'preset' => 'unknown' ],
	[ 'font_size' => '16' ],
	[ 'font_size' => 25 ],
	[ 'font_size' => 15.5 ],
	[ 'row_gap' => -1 ],
	[ 'column_gap' => 65 ],
	[ 'radius' => 25 ],
	[ 'accent' => 'red' ],
	[ 'accent' => '#fff;}</style><script>bad()</script>' ],
	[ 'input_background' => [] ],
	[ 'alignment' => 'float' ],
	[ 'custom_css' => 'body{}' ],
];

foreach ( $invalid as $value ) {
	$assert( is_wp_error( Appearance::prepare( $value ) ), 'Reject invalid typed or executable style input ' . wp_json_encode( array_keys( $value ) ) );
}

$zero = $ok( Appearance::prepare( [
	'row_gap' => 0,
	'radius'  => 0,
	'accent'  => '#AABBCC'
] ) );
$vars = Appearance::variables( $zero );
$assert( '0px' === $vars['--logical-forms-row-gap'] && '#aabbcc' === $vars['--logical-forms-accent'], 'Zero values and canonical hex colors survive validation' );
$assert( [] === Appearance::variables( $defaults ), 'A preset alone needs no generated form overrides' );
$sizes = [
	'compact'     => '36px',
	'standard'    => '40px',
	'comfortable' => '46px'
];

foreach ( $sizes as $size => $height ) {
	$assert( $height === Appearance::variables( $ok( Appearance::prepare( [ 'control_size' => $size ] ) ) )['--logical-forms-input-height'], $size . ': control size maps to the shared sizing variables' );
}

$center = Appearance::variables( $ok( Appearance::prepare( [ 'alignment' => 'center' ] ) ) );
$assert( 'auto' === $center['--logical-forms-margin-start'] && 'auto' === $center['--logical-forms-margin-end'], 'Centered form alignment uses logical margins' );
$fixture = [
	'forms' => [],
	'post'  => 0
];
$fixture['token'] = WP_Session_Tokens::get_instance( 1 )->create( time() + 7200 );
$fixture['cookies'] = [
	[
		'name'   => LOGGED_IN_COOKIE,
		'value'  => wp_generate_auth_cookie( 1, time() + 7200, 'logged_in', $fixture['token'] ),
		'url'    => home_url(),
		'secure' => true,
	],
	[
		'name'   => SECURE_AUTH_COOKIE,
		'value'  => wp_generate_auth_cookie( 1, time() + 7200, 'secure_auth', $fixture['token'] ),
		'url'    => home_url(),
		'secure' => true,
	],
];
file_put_contents( $path, wp_json_encode( $fixture ) );
$presets = [ 'clean', 'soft' ];
$types = [ 'text', 'name', 'address', 'select', 'checkboxes', 'consent', 'repeater', 'text', 'file_upload', 'email', 'date', 'time', 'radio', 'image_choices', 'multiselect', 'slider' ];

foreach ( $presets as $preset ) {
	$form = $ok( API::create_form( [ 'title' => 'Appearance QA ' . $preset ] ) );
	$fixture['forms'][ $preset ] = [ 'id' => $form['id'] ];
	file_put_contents( $path, wp_json_encode( $fixture ) );

	foreach ( $types as $type ) {
		$result = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) );
		$form = $result['form'];
	}

	$result = $ok( API::move_field( $form['id'], 8, [
		'kind'   => 'row',
		'before' => null,
		'group'  => 7
	], $form['version'] ) );
	$form = $result['form'];
	$definition = $form['definition'];
	$definition['fields'][1]['settings']['label'] = 'Your topic';
	$definition['fields'][1]['settings']['help'] = 'A short description';
	$definition['fields'][1]['settings']['required'] = true;
	$definition['fields'][4]['settings']['enhanced'] = true;
	$definition['fields'][6]['settings']['required'] = false;
	$definition['fields'][6]['settings']['help'] = '<p>Optional <strong>agreement</strong> details.</p>';
	$definition['fields'][10]['settings']['confirmation'] = true;
	$definition['fields'][11]['settings']['input_style'] = 'dropdowns';
	$definition['fields'][15]['settings']['defaults'] = [ 'first', 'third' ];
	$definition['settings']['appearance'] = [ 'preset' => $preset ];
	$definition['settings']['honeypot'] = false;

	foreach ( $definition['actions']['items'] as &$action ) {
		if ( 'notifications' === $action['area'] ) {
			$action['enabled'] = false;
		}
	}

	unset( $action );
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$fields_before = $form['definition']['fields'];
	$controller = new FormSettings( 'appearance' );
	$overrides = [
		'preset'    => $preset,
		'font_size' => '17',
		'accent'    => '#247454',
	];
	$values = array_replace( $defaults, $overrides );
	$input = [
		'form_id'  => (string) $form['id'],
		'version'  => (string) $form['version'],
		'complete' => '1',
		'nonce'    => wp_create_nonce( 'lforms_appearance:' . $form['id'] ),
		'settings' => $values,
	];
	$saved = $ok( $controller->process( $input, $form['id'] ) );
	$assert( 17 === $saved['definition']['settings']['appearance']['font_size'], $preset . ': native numeric strings become typed settings' );
	$assert( $fields_before === $saved['definition']['fields'], $preset . ': changing appearance preserves field settings' );
	$assert( is_wp_error( $controller->process( $input, $form['id'] ) ), $preset . ': stale held version fails' );
	$input['version'] = (string) $saved['version'];
	$input['nonce'] = 'invalid';
	$assert( is_wp_error( $controller->process( $input, $form['id'] ) ), $preset . ': native nonce failure is rejected' );
	$general = $ok( API::update_form_settings( $form['id'], [ 'settings' => [ 'description' => 'Appearance preservation check' ] ], $saved['version'] ) );
	$assert( $saved['definition']['settings']['appearance'] === $general['definition']['settings']['appearance'], $preset . ': General settings patches retain all appearance overrides' );
	$saved = $general;
	$form = $ok( API::update_form_settings( $form['id'], [ 'settings' => [ 'appearance' => [ 'preset' => $preset ] ] ], $saved['version'] ) );
	$fixture['forms'][ $preset ]['version'] = $form['version'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
}

$content = '';

foreach ( $fixture['forms'] as $item ) {
	$content .= '[logical_forms id="' . $item['id'] . '"]';
}

$content .= '[logical_forms id="' . $fixture['forms']['soft']['id'] . '"]';
$fixture['post'] = $ok( wp_insert_post( [
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => 'Appearance QA comparison',
	'post_content' => $content
], true ) );
$fixture['url'] = get_permalink( $fixture['post'] );
file_put_contents( $path, wp_json_encode( $fixture ) );
file_put_contents( $directory . 'php-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Appearance PHP checks passed; disposable browser fixtures prepared.\n";
