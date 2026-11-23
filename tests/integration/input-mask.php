<?php
/**
 * Verify mask grammar, Field lifecycle, PHP settings and browser parity vectors.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;
use LogicalForms\Fields\Field;
use LogicalForms\Fields\Text;
use LogicalForms\Fields\Support\InputMask;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$checks = 0;
$vectors = [];
$assert = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$create = static function ( array $settings ) {
	return Loader::fields()->create( 1, [
		'type'     => 'text',
		'settings' => $settings,
	] );
};
$cases = [
	'999-99-9999'  => [
		[ '', true ],
		[ '001-02-0003', true ],
		[ '001020003', false ],
		[ '001-02-000', false ],
		[ '001-02-00034', false ],
		[ '00a-02-0003', false ],
		[ '００１-02-0003', false ],
	],
	'99999[-9999]' => [
		[ '', true ],
		[ '01234', true ],
		[ '01234-5678', true ],
		[ '01234-56', false ],
		[ '01234-', false ],
		[ '012345678', false ],
	],
	'aa-****'      => [
		[ 'AB-0012', true ],
		[ 'aB-Xy09', true ],
		[ 'éB-0012', false ],
		[ 'AB-ab_1', false ],
	],
	'\\9\\a\\*-99' => [
		[ '9a*-01', true ],
		[ '9A*-01', false ],
	],
	'😀/99'         => [
		[ '😀/01', true ],
		[ '😀/1', false ],
	],
	'99\\[a\\]'    => [
		[ '01[A]', true ],
		[ '01[A', false ],
	],
];

foreach ( $cases as $pattern => $values ) {
	$field = $create( [ 'input_mask' => $pattern ] );
	$assert( $field instanceof Field, 'Accept mask ' . $pattern );

	foreach ( $values as $case ) {
		$result = $field->process( $case[0] );
		$assert( $case[1] === ! is_wp_error( $result ), 'Validate ' . $pattern . ' ' . $case[0] );
		$vectors[] = [ $field->get_validation_options(), $case[0], $case[1] ];

		if ( ! is_wp_error( $result ) ) {
			$assert( $case[0] === $result['value'] && $case[0] === $result['query_values'][0]['value'], 'Keep formatted text and text index' );
		}
	}
}

$invalid_patterns = [ 'XYZ', '[99]', '99[9', '99[]', '99[9]9', '99[9][9]', '99[[9]]', '99]', '99\\' ];

foreach ( $invalid_patterns as $pattern ) {
	$result = $create( [ 'input_mask' => $pattern ] );
	$assert( is_wp_error( $result ) && isset( $result->get_error_data()['fields']['input_mask'] ), 'Reject malformed mask ' . $pattern );
}

$field = $create( [
	'input_mask'       => '99-99',
	'required'         => true,
	'required_message' => 'Required custom',
	'invalid_message'  => 'Format custom',
] );
$assert( 'Required custom' === $field->process( '' )->get_error_message(), 'Required independent from mask' );
$invalid = $field->process( '1' );
$assert( 'logical_forms_input_mask' === $invalid->get_error_code() && 'Format custom' === $invalid->get_error_message(), 'Custom invalid message retains mask error code' );
$field = $create( [
	'input_mask' => '99-99',
	'max_length' => '4',
] );
$assert( '01-02' === $field->process( '01-02' )['value'], 'Mask supersedes retained character limits' );
$assert( ! is_wp_error( $create( [
	'input_mask' => '99-99',
	'min_length' => '8',
	'max_length' => '4'
] ) ), 'Dormant contradictory limits do not prevent masked settings Save' );
$unmasked = $create( [ 'max_length' => '4' ] );
$assert( 'logical_forms_max_length' === $unmasked->process( '01-02' )->get_error_code(), 'Removing the mask restores character checks' );
$invalid = $create( [
	'input_mask' => '99-99',
	'default'    => '0102',
] );
$assert( is_wp_error( $invalid ) && isset( $invalid->get_error_data()['fields']['default'] ), 'Reject nonformatted default at Save' );
$field = $create( [
	'input_mask'  => '99-99',
	'default'     => '01-02',
	'placeholder' => 'Your code',
] );
$markup = $field->render( '', [ 'surface' => 'frontend' ] );
$assert( str_contains( $markup, 'data-input-mask=' ) && str_contains( $markup, 'Format: 00-00' ), 'Render vendor data and accessible format' );
$assert( str_contains( $markup, 'placeholder="Your code"' ) && str_contains( $markup, 'inputmode="numeric"' ), 'Retain placeholder and request numeric keyboard' );
$assert( str_contains( $markup, '-mask-format' ) && ! str_contains( $markup, 'style=' ), 'Format has an association without inline styling' );
ob_start();
$field->render_builder_settings( new LogicalForms\Admin\Dashboard\UI\Controls( [
	'prefix'   => LFORMS_SLUG,
	'instance' => 'mask-test',
] ) );
$settings_html = ob_get_clean();
$assert( str_contains( $settings_html, 'data-mask-preset' ) && str_contains( $settings_html, '999-99-9999' ), 'PHP owns presets including SSN' );
preg_match( '/data-setting-group="advanced"[^>]*>(.*)/s', $settings_html, $advanced );
preg_match_all( '/data-setting-key="([^"]+)"/', $advanced[1], $keys );
$expected_order = [ 'input_mask', 'min_length', 'max_length' ];
$assert( $expected_order === array_slice( $keys[1], 0, 3 ), 'Mask precedes limits in Advanced' );
$assert( 2 === substr_count( $settings_html, 'data-mask-limits hidden' ), 'PHP hides dormant character controls' );
$assert( ! is_wp_error( $create( [] )->process( 'Ordinary text' ) ), 'Unmasked Text behavior unchanged' );
$other_types = [ 'paragraph', 'email', 'phone', 'url', 'number', 'date', 'time', 'hidden' ];

foreach ( $other_types as $type ) {
	$provider = Loader::fields()->get( $type );
	$assert( ! isset( $provider->get_settings_fields()['input_mask'] ), $type . ' does not inherit masks' );
}

// The ordinary provider override is enough for an extension opting in explicitly.
$extension = new class() extends Text {
	protected string $type = 'masked_extension';
	protected function supports_input_mask(): bool {
		return true;
	}
};
$assert( isset( $extension->get_settings_fields()['input_mask'] ), 'Text extension can opt in' );
$preset_filter = static function ( $presets ) {
	$presets['unit'] = [
		'label'   => 'Unit code',
		'pattern' => 'aa-99',
	];
	return $presets;
};
add_filter( 'logical_forms_input_masks', $preset_filter );
$assert( isset( InputMask::presets( $field )['unit'] ), 'Preset filter supplies extension patterns' );
remove_filter( 'logical_forms_input_masks', $preset_filter );
file_put_contents( javascript_fixture_path( '.cache/input-mask/vectors.json' ), wp_json_encode( $vectors ) );
file_put_contents( javascript_fixture_path( '.cache/input-mask/settings.html' ), $settings_html );
$html = '<form class="logical-forms" data-logical-form="1" data-processing-label="Sending" novalidate>';
$validation = [
	'defaults' => \LogicalForms\Fields\Field::validation_defaults(),
	'forms'    => [ 1 => [] ],
];
$browser_fields = [
	1 => [
		'label'           => 'SSN code',
		'input_mask'      => '999-99-9999',
		'max_length'      => '4',
		'required'        => true,
		'invalid_message' => 'Check the mask.',
	],
	2 => [
		'label'      => 'ZIP code',
		'input_mask' => '99999[-9999]',
	],
	3 => [
		'label'      => 'Product code',
		'input_mask' => 'aa-9999',
	],
];

foreach ( $browser_fields as $id => $settings ) {
	$browser_field = Loader::fields()->create( $id, [
		'type'     => 'text',
		'settings' => $settings,
	] );
	$html .= $browser_field->render( '', [ 'surface' => 'frontend' ] );
	$validation['forms'][1][ $id ] = $browser_field->get_validation_options();
}

$html .= '<button type="submit">Submit</button><button type="reset">Reset</button></form>';
file_put_contents( javascript_fixture_path( '.cache/input-mask/frontend.html' ), $html );
file_put_contents( javascript_fixture_path( '.cache/input-mask/validation.json' ), wp_json_encode( $validation ) );
echo $checks . " PHP mask checks passed.\n";
