<?php
/**
 * Native choice configuration, value validation, APIs, projections and hooks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Fields\Choices;
use LogicalForms\Admin\Forms\Builder\ChoicePresets;
use LogicalForms\Tests\FieldOperations;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Actions\Providers\Email;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

$qa_fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$qa_id = $qa_fixture['form_id'];
$qa_checks = [];
$qa_assert = static function ( $condition, $label ) use ( &$qa_checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$qa_checks[] = $label;
};
$qa_ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$qa_original = $qa_ok( API::get_form( $qa_id ) );
$qa_processor = new FieldOperations( Loader::fields() );
$qa_select = $qa_original['definition']['fields'][1];
$qa_radio = $qa_original['definition']['fields'][2];
$qa_failure = null;
try {
	$qa_assert( null !== Loader::fields()->get( 'select' ) && null !== Loader::fields()->get( 'radio' ) && null !== Loader::fields()->get( 'checkboxes' ), 'The approved choice providers are registered' );
	$qa_assert( is_array( $qa_select['settings']['choices'] ) && [ 'support' ] === $qa_select['settings']['defaults'], 'Nested choices/defaults persist as native settings' );
	$qa_bad_choices = [
		[],
		[
			[
				'label' => 'No value',
				'value' => '',
			],
		],
		[
			[
				'label' => '',
				'value' => 'x',
			],
		],
		[
			[
				'label' => 'One',
				'value' => 'x'
			],
			[
				'label' => 'Two',
				'value' => 'x',
			],
		],
		[
			[
				'label' => 'HTML <b>label</b>',
				'value' => 'x',
			],
		],
		[
			[
				'label' => 'Whitespace',
				'value' => ' x ',
			],
		],
		[
			[
				'label' => 'Control',
				'value' => "x\ny",
			],
		],
		[
			[
				'label' => 'Extra',
				'value' => 'x',
				'key'   => 'unused',
			],
		],
	];

	foreach ( $qa_bad_choices as $qa_choices ) {
		$qa_before = API::get_form( $qa_id );
		$qa_result = API::update_field( $qa_id, 1, [ 'settings' => [ 'choices' => $qa_choices ] ], $qa_before['version'] );
		$qa_assert( is_wp_error( $qa_result ) && API::get_form( $qa_id ) === $qa_before, 'Malformed/duplicate/empty choice rows fail without a partial form write' );
	}

	$qa_defaults = [ [ 'unknown' ], [ 'support', 'design' ], [ 0 ], [ 'support', 'support' ], 'support' ];

	foreach ( $qa_defaults as $qa_default ) {
		$qa_bad = $qa_select;
		$qa_bad['settings']['defaults'] = $qa_default;
		$qa_assert( is_wp_error( $qa_processor->prepare( $qa_bad ) ), 'Single-selection defaults reject invalid shape, multiplicity and unavailable values' );
	}

	$qa_valid = [ 'support', 'design', '0', 'Été & +#?=%' ];

	foreach ( $qa_valid as $qa_value ) {
		$qa_result = $qa_ok( $qa_processor->process( $qa_select, $qa_value, $qa_original ) );
		$qa_assert( $qa_value === $qa_result['value'] && $qa_value === $qa_result['query_values'][0]['value'], 'Values including zero and Unicode remain exact in values and search descriptors' );
	}

	$qa_invalid = [ 'unknown', ' support', 'Support', 0, false, null, [ 'support' ] ];

	foreach ( $qa_invalid as $qa_value ) {
		$qa_assert( is_wp_error( $qa_processor->process( $qa_select, $qa_value, $qa_original ) ), 'Forged, case-changed, coerced and nested values fail field validation' );
	}

	$qa_assert( is_wp_error( $qa_processor->process( $qa_select, '', $qa_original ) ), 'A configured default does not satisfy a missing required value' );
	$qa_assert( '' === $qa_ok( $qa_processor->process( $qa_radio, '', $qa_original ) )['value'], 'Optional radio values remain empty rather than receiving their default' );
	$qa_initial = $qa_ok( $qa_processor->render( 1, $qa_select, '', [ 'initial' => true ] ) );
	$qa_empty = $qa_ok( $qa_processor->render( 1, $qa_select, '', [ 'initial' => false ] ) );
	$qa_assert( str_contains( $qa_initial, 'value="support" selected="selected"' ) && ! str_contains( $qa_empty, 'value="support" selected="selected"' ), 'Initial dropdown defaults are separate from empty error redisplay' );
	$qa_group = $qa_ok( $qa_processor->render( 2, $qa_radio, '', [
		'initial'   => true,
		'id_prefix' => 'qa-radio'
	] ) );
	$qa_assert( str_contains( $qa_group, '<fieldset' ) && str_contains( $qa_group, '<legend' ) && 1 === preg_match( '/value="0"[^>]*checked="checked"/', $qa_group ), 'Radio uses a fieldset/legend and preserves a zero default' );
	$qa_catalog = ChoicePresets::catalog();
	$qa_assert( count( $qa_catalog['countries']['choices'] ) > 200 && count( $qa_catalog['languages']['choices'] ) > 150 && 7 === count( $qa_catalog['days']['choices'] ) && 12 === count( $qa_catalog['months']['choices'] ), 'The complete Profiles-derived catalogs are available with stable values' );

	foreach ( $qa_catalog as $qa_preset ) {
		$qa_candidate = $qa_select;
		$qa_candidate['settings']['choices'] = $qa_preset['choices'];
		$qa_candidate['settings']['defaults'] = [];
		$qa_assert( ! is_wp_error( $qa_processor->prepare( $qa_candidate ) ), 'Every full preset passes the same field-settings validation' );
	}

	$qa_assert( Choices::valid( [
		[
			'label' => 'Same',
			'value' => '0'
		],
		[
			'label' => 'Same',
			'value' => '00',
		],
	] ), 'Duplicate labels are allowed while distinct numeric-string values remain distinct' );
	$qa_entry = $qa_ok( API::create_entry( $qa_id, [
		1 => 'support',
		2 => '0',
		3 => 'API QA'
	], $qa_original['version'] ) );
	$qa_assert( 'support' === API::get_entry( $qa_entry['id'] )['field_values'][1], 'The entry API stores the raw value, not its current label' );
	$qa_query = $qa_ok( API::query_entries( [
		'form_id'        => $qa_id,
		'case_sensitive' => true,
		'field_query'    => [
			'clauses' => [
				[
					'field'   => 1,
					'compare' => '=',
					'value'   => 'support',
				],
			],
		],
	] ) );
	$qa_assert( $qa_query['total'] >= 1, 'Exact entry searches use saved choice values' );
	$qa_empty_entry = $qa_ok( API::create_entry( $qa_id, [
		1 => 'design',
		3 => 'No preference'
	], $qa_original['version'] ) );
	$qa_assert( ! array_key_exists( 2, $qa_empty_entry['field_values'] ), 'An omitted optional value never receives its display default' );
	$qa_assert( is_wp_error( API::create_entry( $qa_id, [ 3 => 'Missing service' ], $qa_original['version'] ) ), 'Required entry API values cannot fall back to configured defaults' );
	$qa_assert( is_wp_error( API::update_entry( $qa_entry['id'], [ 'field_values' => [ 1 => 'forged' ] ], $qa_entry['version'], $qa_original['version'] ) ), 'Answer editing enforces the same current choice validation' );
	$qa_message = [
		'mode'    => 'message',
		'format'  => 'html',
		'message' => '<p>{field:1} / {field:2}</p>'
	];
	$qa_response = $qa_ok( ( new Confirmation( [ 'settings' => $qa_message ] ) )->prepare( $qa_entry, $qa_original ) );
	$qa_assert( '<p>Customer support / Zero</p>' === $qa_response['message'], 'Confirmation tags display current choice labels' );
	$qa_redirect_settings = [
		'mode'             => 'redirect',
		'url'              => home_url( '/' ),
		'query_parameters' => 'service={field:1}&preference={field:2}',
	];
	$qa_redirect = $qa_ok( ( new Confirmation( [ 'settings' => $qa_redirect_settings ] ) )->prepare( $qa_entry, $qa_original ) );
	parse_str( wp_parse_url( $qa_redirect['url'], PHP_URL_QUERY ), $qa_query_values );
	$qa_assert( 'Customer support' === $qa_query_values['service'] && 'Zero' === $qa_query_values['preference'], 'Confirmation query parameters use formatted choice labels with one encoding layer' );
	$qa_email = new Email();
	$qa_email_settings = $qa_email->defaults();
	$qa_email_settings['message'] = '<p>{field:1}</p>{all_fields}';
	$qa_payload = $qa_ok( ( new Email( [ 'settings' => $qa_email_settings ] ) )->prepare( $qa_entry, $qa_original ) );
	$qa_assert( str_contains( $qa_payload['message'], '<p>Customer support</p>' ) && str_contains( $qa_payload['message'], '>Zero<' ), 'Prepared email individual and all-fields output use provider labels without sending mail' );
	$qa_new_choices = $qa_select['settings']['choices'];
	$qa_new_choices[1]['label'] = 'Renamed support';
	$qa_updated = $qa_ok( API::update_field( $qa_id, 1, [ 'settings' => [ 'choices' => $qa_new_choices ] ], $qa_original['version'] ) )['form'];
	$qa_assert( 'support' === API::get_entry( $qa_entry['id'] )['field_values'][1] && 'Renamed support' === \LogicalForms\Loader::fields()->format( 'support', $qa_updated['definition']['fields'][1] ), 'Label changes preserve old raw values and use the current label on output' );
	$qa_assert( is_wp_error( API::update_field( $qa_id, 1, [ 'settings' => [ 'defaults' => [] ] ], $qa_original['version'] ) ), 'Field choice edits retain held-version conflict protection' );
	array_splice( $qa_new_choices, 1, 1 );
	$qa_removed = $qa_ok( API::update_field( $qa_id, 1, [
		'settings' => [
			'choices'  => $qa_new_choices,
			'defaults' => [],
		],
	], $qa_updated['version'] ) )['form'];
	$qa_assert( 'support' === API::get_entry( $qa_entry['id'] )['field_values'][1] && str_contains( \LogicalForms\Loader::fields()->format( 'support', $qa_removed['definition']['fields'][1] ), 'support (unavailable choice)' ), 'Removing an option retains and visibly formats historical raw values' );
	$qa_assert( is_wp_error( API::create_entry( $qa_id, [
		1 => 'support',
		3 => 'Removed choice'
	], $qa_removed['version'] ) ), 'Removed options cannot be selected in new entries' );
	$qa_patched = $qa_ok( API::update_entry( $qa_entry['id'], [ 'field_values' => [ 3 => 'Changed name' ] ], $qa_entry['version'], $qa_removed['version'] ) );
	$qa_assert( 'support' === $qa_patched['field_values'][1], 'Partial value updates preserve untouched unavailable values' );
	$qa_user = get_current_user_id();
	wp_set_current_user( 0 );
	$qa_assert( is_wp_error( API::get_field( $qa_id, 1 ) ) && is_wp_error( API::create_entry( $qa_id, [], $qa_removed['version'] ) ), 'Choice support does not weaken protected field or entry API permissions' );
	wp_set_current_user( $qa_user );
	$qa_validator = static function ( $result, $value, $field, $form, $context ) use ( $qa_id ) {
		return $qa_id === ( $form['id'] ?? 0 ) && 1 === ( $context['field_id'] ?? 0 ) ? new WP_Error( 'qa_business_rule', 'Choice rejected by extension' ) : $result;
	};
	add_filter( 'logical_forms_field_validation', $qa_validator, 10, 5 );
	$qa_guarded = API::create_entry( $qa_id, [
		1 => 'design',
		3 => 'Business rule'
	], $qa_removed['version'] );
	remove_filter( 'logical_forms_field_validation', $qa_validator, 10 );
	$qa_assert( is_wp_error( $qa_guarded ), 'The shared validation hook participates in protected API value writes' );
	$qa_attributes = static function ( $attributes ) {
		$qa_replacements = [
			'value'    => 'forged',
			'name'     => 'forged',
			'selected' => true,
			'class'    => 'qa-option',
		];
		return array_replace( $attributes, $qa_replacements );
	};
	add_filter( 'logical_forms_choice_attributes', $qa_attributes );
	$qa_html = $qa_ok( $qa_processor->render( 1, $qa_select, '0' ) );
	remove_filter( 'logical_forms_choice_attributes', $qa_attributes );
	$qa_assert( str_contains( $qa_html, 'class="qa-option"' ) && ! str_contains( $qa_html, 'forged' ) && 1 === substr_count( $qa_html, 'selected="selected"' ), 'Choice attributes permit styling while preserving native identity and selection' );
	$qa_hook_calls = 0;
	$qa_scoped_hook = 'logical_forms_field_validation_' . $qa_id . '_1';
	$qa_spy = static function ( $result ) use ( &$qa_hook_calls ) {
		++$qa_hook_calls;
		return $result;
	};
	add_filter( $qa_scoped_hook, $qa_spy );
	$qa_processor->process( $qa_select, 'support', $qa_original, [ 'field_id' => 1 ] );
	$qa_processor->process( $qa_select, 'forged', $qa_original, [ 'field_id' => 1 ] );
	remove_filter( $qa_scoped_hook, $qa_spy );
	$qa_assert( 1 === $qa_hook_calls, 'Scoped field business hooks run after valid core checks and cannot approve a forged value' );
	$qa_preset_filter = static function ( $presets ) {
		$presets['qa_custom'] = [
			'label'   => 'Custom',
			'choices' => [ 'custom' => 'Custom label' ]
		];
		$presets['qa_invalid'] = [
			'label'   => 'Invalid',
			'choices' => [ 'bad' => '<script>bad</script>' ]
		];
		return $presets;
	};
	add_filter( 'logical_forms_choice_presets', $qa_preset_filter );
	$qa_filtered_catalog = ChoicePresets::catalog();
	remove_filter( 'logical_forms_choice_presets', $qa_preset_filter );
	$qa_assert( isset( $qa_filtered_catalog['qa_custom'] ) && ! isset( $qa_filtered_catalog['qa_invalid'] ), 'Preset extensions add safe catalogs without projecting malformed rows' );
	$qa_current = $qa_ok( API::get_form( $qa_id ) );
	$qa_large_settings = [
		'choices'  => $qa_catalog['countries']['choices'],
		'defaults' => [ 'ca' ],
	];
	$qa_large_changes = [ 'settings' => $qa_large_settings ];
	$qa_ok( API::update_field( $qa_id, 2, $qa_large_changes, $qa_current['version'] ) );
	$qa_large_field = $qa_ok( API::get_field( $qa_id, 2 ) );
	$qa_assert( count( $qa_large_field['settings']['choices'] ) === count( $qa_catalog['countries']['choices'] ) && [ 'ca' ] === $qa_large_field['settings']['defaults'], 'A full countries preset and its default persist without truncation through the versioned API' );
} catch ( Throwable $qa_error ) {
	$qa_failure = $qa_error;
} finally {
	wp_set_current_user( $qa_fixture['user'] );
	$qa_current = $qa_ok( API::get_form( $qa_id ) );
	$qa_ok( API::update_field( $qa_id, 1, [ 'settings' => $qa_select['settings'] ], $qa_current['version'] ) );
	$qa_current = $qa_ok( API::get_form( $qa_id ) );
	$qa_ok( API::update_field( $qa_id, 2, [ 'settings' => $qa_radio['settings'] ], $qa_current['version'] ) );
	file_put_contents( LFORMS_PATH . 'artifacts/choices/integration.json', wp_json_encode( [
		'checks'  => $qa_checks,
		'failure' => $qa_failure ? $qa_failure->getMessage() : null
	], JSON_PRETTY_PRINT ) );
}

if ( $qa_failure ) {
	throw $qa_failure;
}

echo count( $qa_checks ) . " choice integration checks passed.\n";
