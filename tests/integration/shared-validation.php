<?php
/**
 * Shared field limits/messages without changing any saved forms or entries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;
use LogicalForms\Fields\Field;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$checks = 0;
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$create = static function ( $type, $settings = [] ) {
	return Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => $settings,
	] );
};
$types = [ 'text', 'paragraph' ];
$vectors = [];

foreach ( $types as $type ) {
	$field = $create( $type, [
		'min_length' => '2',
		'max_length' => '4',
	] );
	$assert( $field instanceof Field, $type . ' accepts limits' );
	$cases = [
		[ '', '' ],
		[ 'a', 'logical_forms_min_length' ],
		[ 'ab', '' ],
		[ 'abcd', '' ],
		[ 'abcde', 'logical_forms_max_length' ],
		[ '😀é', '' ],
		[ '😀😀😀😀', '' ],
		[ '😀😀😀😀😀', 'logical_forms_max_length' ],
		[ "a\r\nb", '' ],
		[ ' <b>ab</b> ', '' ],
		[ '  ', '' ],
	];

	foreach ( $cases as $case ) {
		$raw = $case[0];
		$code = $case[1];
		$result = $field->process( $raw );
		$assert( '' === $code ? ! is_wp_error( $result ) : is_wp_error( $result ) && $code === $result->get_error_code(), $type . ' validates ' . wp_json_encode( $raw ) );
		$vectors[] = [ $field->get_validation_options(), $raw, $code ];
	}

	$required = $create( $type, [
		'required'         => true,
		'min_length'       => '2',
		'required_message' => 'Please complete this question.',
		'invalid_message'  => 'Please check the length.',
	] );
	$schema = $required->get_settings_fields();
	$assert( 'advanced' === $schema['min_length']['group'] && 'advanced' === $schema['max_length']['group'], 'Character limits belong to Advanced' );
	$assert( 'general' === $schema['required']['group'], 'Required stays in General' );
	ob_start();
	$required->render_builder_settings( new \LogicalForms\Admin\Dashboard\UI\Controls( [
		'prefix'   => LFORMS_SLUG,
		'instance' => 'validation-test',
	] ) );
	$settings_html = ob_get_clean();
	// Tooltips contain nested details; inspect the group DOM instead of its first closer.
	$previous_errors = libxml_use_internal_errors( true );
	$document = new DOMDocument();
	$document->loadHTML( $settings_html );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous_errors );
	$option_keys = [];
	$nodes = ( new DOMXPath( $document ) )->query( '//*[@data-setting-group="advanced"]//*[@data-setting-key]' );

	foreach ( $nodes as $node ) {
		$option_keys[] = $node->getAttribute( 'data-setting-key' );
	}

	$expected_limits = [ 'min_length', 'max_length' ];

	if ( 'text' === $type ) {
		array_unshift( $expected_limits, 'input_mask' );
	}

	$assert( array_slice( $option_keys, 0, count( $expected_limits ) ) === $expected_limits, 'Mask and character limits lead Advanced' );
	$missing = $required->process( '' );
	$short = $required->process( 'a' );
	$assert( 'logical_forms_required' === $missing->get_error_code() && 'Please complete this question.' === $missing->get_error_message(), 'Custom Required retains code' );
	$assert( 'logical_forms_min_length' === $short->get_error_code() && 'Please check the length.' === $short->get_error_message(), 'Custom invalid retains length code' );
	$assert( ! is_wp_error( $create( $type )->process( str_repeat( 'x', 5000 ) ) ), 'Blank bounds stay unlimited' );
}

$bad = [
	[ 'min_length' => '-1' ],
	[ 'max_length' => '1.5' ],
	[
		'min_length' => '4',
		'max_length' => '2',
	],
	[
		'max_length' => '2',
		'default'    => 'long',
	],
	[
		'min_length' => '4',
		'default'    => 'ab',
	],
];

foreach ( $bad as $settings ) {
	$assert( is_wp_error( $create( 'text', $settings ) ), 'Invalid limits/default rejected' );
}

$assert( ! is_wp_error( $create( 'text', [ 'max_length' => '0' ] )->process( '' ) ), 'Zero maximum accepts optional blank' );
$assert( is_wp_error( $create( 'text', [ 'max_length' => '0' ] )->process( 'a' ) ), 'Zero maximum rejects nonblank' );
$formatted = [ 'email', 'phone', 'url', 'number', 'date', 'time', 'hidden' ];

foreach ( $formatted as $type ) {
	$assert( ! isset( $create( $type )->get_settings_fields()['min_length'] ), $type . ' retains format-specific constraints' );
}

$name = $create( 'name', [ 'required_message' => 'Complete your name.' ] );
$inputs = $name->get_setting( 'inputs' );
$inputs[0]['required'] = true;
$name = $create( 'name', [
	'inputs'           => $inputs,
	'required_message' => 'Complete your name.',
] );
$missing = $name->process( [] );
$assert( 'Complete your name.' === $missing->get_error_message() && 'Complete your name.' === $missing->get_error_data()['inputs']['first']['message'], 'Compound required retains per-input messages/codes' );

$compound_parts = [
	'name'    => 'last',
	'address' => 'postal_code',
];
$at_limit       = str_repeat( '😀', 127 ) . str_repeat( "e\u{0301}", 64 );

foreach ( $compound_parts as $type => $part ) {
	$field   = $create( $type );
	$options = $field->get_validation_options();
	$result  = $field->process( [ $part => '  ' . $at_limit . '%20  ' ] );
	$assert( ! is_wp_error( $result ) && $at_limit === $result['value'][ $part ], $type . ' accepts 255 normalized code points including emoji and combining marks' );
	$error = $field->process( [ $part => $at_limit . 'é' ] );
	$assert( is_wp_error( $error ) && 'logical_forms_' . $type . '_length' === $error->get_error_code(), $type . ' rejects the 256th code point' );
	$assert( 255 === $options['input_max_length'] && $options['input_max_message'] === $error->get_error_data()['inputs'][ $part ]['message'], $type . ' shares its length limit and per-part message with JavaScript' );
	$html = $field->render( [ $part => $at_limit . 'é' ] );
	$assert( ! str_contains( $html, ' maxlength=' ) && str_contains( $html, $at_limit . 'é' ), $type . ' keeps native input and rejected redisplay free of truncation' );
}

$email = $create( 'email', [
	'confirmation'    => true,
	'invalid_message' => 'Check your address.',
] );
$assert( 'Check your address.' === $email->process( 'bad' )->get_error_message(), 'Email format uses custom invalid message' );
$assert( 'Check your address.' === $email->validate_confirmation( 'a@example.com', 'b@example.com' )->get_error_message(), 'Email comparison uses custom invalid message' );
$error = new WP_Error( 'logical_forms_field_interrupted', 'Operational failure' );
$assert( $email->validation_error( $error ) === $error, 'Operational failures are not relabeled as user input errors' );
$types = [ 'date', 'time', 'number', 'phone', 'url', 'select', 'checkboxes', 'consent' ];

foreach ( $types as $type ) {
	$field = $create( $type, [
		'required'         => true,
		'required_message' => 'A value is needed.',
		'invalid_message'  => 'Check this value.',
	] );
	$result = $field->process( $field->empty_value() );
	$assert( is_wp_error( $result ) && 'A value is needed.' === $result->get_error_message(), $type . ' shares Required message' );
}

$html = $create( 'text', [
	'max_length'      => '2',
	'invalid_message' => 'Check "value" & retry.',
] )->render( '😀😀😀' );
$assert( str_contains( $html, 'data-validation=""' ) && ! str_contains( $html, ' maxlength=' ), 'Public markup has a validation marker and no UTF-16 maxlength silently truncates Unicode values' );
$assert( str_contains( $html, '😀😀😀' ), 'Invalid candidates are not truncated in redisplay' );
file_put_contents( javascript_fixture_path( '.cache/shared-validation/vectors.json' ), wp_json_encode( $vectors ) );
echo $checks . " shared validation PHP checks passed.\n";
