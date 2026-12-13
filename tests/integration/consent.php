<?php
/**
 * Consent presentation, server-owned history and existing field workflows.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Loader;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$host = wp_parse_url( home_url(), PHP_URL_HOST );

if ( '127.0.0.1' !== $host || ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) || ! current_user_can( 'manage_options' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() . ' ' . wp_json_encode( $value->get_error_data() ) );
	}

	return $value;
};
$registry = Loader::fields();
$settings = [
	'label'     => 'Original title',
	'agreement' => 'Accept <a href="https://example.com/privacy">original policy</a>',
	'help'      => '<p>Original <strong>agreement</strong>.</p><ul><li>First term</li></ul>',
];
$field = $ok( $registry->create( 1, [
	'type'     => 'consent',
	'settings' => $settings
] ) );
$assert( [] === $registry->errors(), 'Every field registers without errors' );
$assert( '' === $field->default_value() && $field->get_setting( 'required' ), 'Consent is required and unchecked by default' );
$schema = $field->get_settings_fields();
$assert( 'Checkbox label' === $schema['agreement']['label'] && 'editor' === $schema['help']['type'], 'Settings distinguish the checkbox label and Visual/Code description' );
$assert( array_slice( array_keys( $schema ), 0, 4 ) === [ 'label', 'agreement', 'help', 'required' ], 'Related General controls follow the expected order' );
$assert( is_wp_error( $field->process( '' ) ), 'PHP rejects unchecked required Consent' );
$saved = $ok( $field->process( '1', [], [ 'submission' => true ] ) )['value'];
$assert( true === $saved['accepted'] && 'Original title' === $saved['label'] && $settings['agreement'] === $saved['checkbox_label'], 'PHP captures acceptance and the server-owned heading and checkbox wording' );
$assert( str_contains( $saved['description'], '<strong>agreement</strong>' ), 'Saved description retains permitted formatting' );
$assert( '1' === $field->get_query_values( $saved )[0]['value'] && '1' === $field->get_condition_value( $saved ), 'Indexing and conditions still compare the stable acceptance token' );
$assert( is_wp_error( $field->process( $saved, [], [ 'submission' => true ] ) ), 'Visitors cannot submit their own wording snapshot' );
$assert( $saved === $ok( $field->process( $saved ) )['value'], 'Protected API round trips a canonical snapshot without regenerating wording' );
$invalid = [ 'yes', 'on', '0', 1, true, [], [ 'accepted' => true ], [ '1' ] ];

foreach ( $invalid as $raw ) {
	$assert( is_wp_error( $field->process( $raw ) ), 'Reject invalid acceptance ' . wp_json_encode( $raw ) );
}

$optional = $ok( $registry->create( 1, [
	'type'     => 'consent',
	'settings' => [ 'required' => false ]
] ) );
$unchecked = $ok( $optional->process( '', [], [ 'submission' => true ] ) )['value'];
$assert( false === $unchecked['accepted'] && $optional->is_empty( $unchecked ), 'Optional unchecked agreement records nonacceptance' );
$assert( '' === $optional->get_condition_value( $unchecked ), 'Unchecked snapshots remain empty to conditions' );
$unknown = [
	'accepted'       => true,
	'label'          => null,
	'checkbox_label' => null,
	'description'    => null,
];
$unavailable = 'Historical agreement wording is unavailable.';
$invalid_snapshots = [
	'all-null wording'     => $unknown,
	'partly null wording'  => array_replace( $saved, [ 'label' => null ] ),
	'non-string wording'   => array_replace( $saved, [ 'description' => [] ] ),
	'missing description'  => array_diff_key( $saved, [ 'description' => true ] ),
	'non-boolean accepted' => array_replace( $saved, [ 'accepted' => '1' ] ),
	'unexpected member'    => $saved + [ 'extra' => '' ],
];

foreach ( $invalid_snapshots as $name => $snapshot ) {
	$assert( ! $field->accepts_input( $snapshot ) && ! $field->accepts_value( $snapshot ) && is_wp_error( $field->process( $snapshot ) ), 'Protected writes reject ' . $name );
}

$empty_description = array_replace( $saved, [ 'description' => '' ] );
$assert( $empty_description === $ok( $field->process( $empty_description ) )['value'], 'An empty optional description round trips unchanged' );
$assert( str_contains( $field->format_entry_value( $unknown ), $unavailable ) && $unavailable === $field->get_export_value( $unknown, 'checkbox_label' ), 'Detail and export report missing wording without supplying current text' );
$damaged = array_replace( $unknown, [ 'description' => [] ] );
$assert( $unavailable === $field->get_export_value( $damaged, 'description' ) && '' === $field->format_input_value( $damaged, 'description' ), 'Unreadable description is safe to export and format' );
$html = $ok( $field->render( '', [
	'id_prefix' => 'logical-forms-consent-test',
	'initial'   => true
] ) );
$assert( ! str_contains( $html, 'checked=' ) && str_contains( $html, 'aria-describedby="logical-forms-consent-test-1-description"' ), 'Native checkbox is unchecked and associated with its agreement description' );
$assert( strpos( $html, 'logical-forms-consent-choice' ) < strpos( $html, 'logical-forms-consent-description' ), 'Agreement block follows the checkbox by default' );
$assert( str_contains( $html, '<li>First term</li>' ) && ! str_contains( $html, '&lt;p&gt;' ), 'Agreement description renders supported HTML' );
$unsafe = $ok( $registry->create( 1, [
	'type'     => 'consent',
	'settings' => [ 'help' => '<script>bad()</script><form><input name="evil"></form><p onclick="bad()">Safe [consent_test_shortcode]</p>' ]
] ) );
$unsafe_html = $ok( $unsafe->render( '', [ 'id_prefix' => 'logical-forms-consent-test' ] ) );
$assert( ! str_contains( $unsafe_html, '<script' ) && ! str_contains( $unsafe_html, 'name="evil"' ) && ! str_contains( $unsafe_html, 'onclick' ), 'Description removes executable and nested-form markup' );
$assert( str_contains( $unsafe_html, '[consent_test_shortcode]' ), 'Agreement shortcodes remain literal' );
$form = $ok( API::create_form( [
	'title'  => 'Consent history QA',
	'status' => 'active'
] ) );

try {
	$ids = [];
	$types = [ 'consent', 'text', 'repeater', 'consent' ];

	foreach ( $types as $index => $type ) {
		$result = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) );
		$form = $result['form'];
		$ids[ $index ] = $result['field_id'];
	}

	$result = $ok( API::update_field( $form['id'], $ids[0], [ 'settings' => $settings ], $form['version'] ) );
	$form = $result['form'];
	$result = $ok( API::move_field( $form['id'], $ids[3], [
		'kind'   => 'row',
		'before' => null,
		'group'  => $ids[2]
	], $form['version'] ) );
	$form = $result['form'];
	$values = [
		$ids[0] => '1',
		$ids[1] => 'Original answer',
		$ids[2] => [
			1 => [
				'_row'  => '1',
				$ids[3] => '1'
			],
		],
	];
	$prepared = $ok( FieldValues::prepare( $registry, $values, $form, false, true ) );
	$forged = $values;
	$forged[ $ids[0] ] = $saved;
	$assert( is_wp_error( FieldValues::prepare( $registry, $forged, $form, false, true ) ), 'Full browser preparation rejects client-authored Consent snapshots' );
	$forged = $values;
	$forged[ $ids[2] ][1][ $ids[3] ] = $saved;
	$assert( is_wp_error( FieldValues::prepare( $registry, $forged, $form, false, true ) ), 'Browser preparation rejects client-authored wording inside a repeater' );
	$assert( true === $prepared['field_values'][ $ids[2] ]['rows'][0]['fields'][ $ids[3] ]['accepted'], 'Repeated Consent captures a snapshot in its own row' );
	$assert( $ids[2] . '/1' === $prepared['values'][ $ids[3] ][0]['row_path'] && '1' === $prepared['values'][ $ids[3] ][0]['value'], 'Repeated acceptance retains its row-aware search projection' );
	$api_values = [
		$ids[0] => '1',
		$ids[1] => 'Original answer',
		$ids[2] => $prepared['field_values'][ $ids[2] ]
	];
	$entry = $ok( API::create_entry( $form['id'], $api_values, $form['version'] ) );
	$entry = $ok( API::get_entry( $entry['id'] ) );
	$original = $entry['field_values'];
	$invalid_row = $api_values[ $ids[2] ];
	$invalid_row['rows'][0]['fields'][ $ids[3] ] = $unknown;
	$invalid_changes = [
		'standalone' => [ $ids[0] => $unknown ],
		'repeated'   => [ $ids[2] => $invalid_row ],
	];

	foreach ( $invalid_changes as $location => $changes ) {
		$assert( is_wp_error( API::create_entry( $form['id'], array_replace( $api_values, $changes ), $form['version'] ) ), 'Entry creation rejects missing ' . $location . ' wording' );
		$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => $changes ], $entry['version'], $form['version'] ) ), 'Entry update rejects missing ' . $location . ' wording' );
		$assert( $entry === $ok( API::get_entry( $entry['id'] ) ), 'Rejected ' . $location . ' edit leaves the existing entry unchanged' );
	}

	$display  = new LogicalForms\Admin\Entries\Display( $registry );
	$context  = [
		'surface'  => 'detail',
		'field_id' => $ids[0],
	];
	$detail   = $display->value( $original[ $ids[0] ], $form['definition']['fields'][ $ids[0] ], $entry, $form, $context );
	$assert( ! str_contains( $detail, 'logical-forms-entry-consent-label' ), 'A recorded title identical to the displayed heading is shown only once' );
	$assert( str_starts_with( $detail, 'Accepted — Accept original policy' ) && str_contains( $detail, $original[ $ids[0] ]['description'] ), 'The acceptance and exact captured description remain visible after removing the duplicate heading' );

	$result = $ok( API::update_field( $form['id'], $ids[0], [
		'settings' => [
			'label'     => 'New title',
			'agreement' => 'New policy',
			'help'      => '<p>New agreement</p>'
		],
	], $form['version'] ) );
	$form = $result['form'];
	$entry = $ok( API::get_entry( $entry['id'] ) );
	$assert( $original === $entry['field_values'], 'Changing field wording does not modify stored entry values' );
	$entry = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $ids[1] => 'Changed answer' ] ], $entry['version'], $form['version'] ) );
	$assert( $original[ $ids[0] ] === $entry['field_values'][ $ids[0] ] && $original[ $ids[2] ] === $entry['field_values'][ $ids[2] ], 'Unrelated entry edits preserve standalone and repeated agreement history' );
	$model = $ok( API::get_form_object( $form['id'] ) );
	$instance = $model->get_field( $ids[0] );
	$assert( 'Accept original policy' === $instance->get_export_value( $entry['field_values'][ $ids[0] ], 'checkbox_label' ), 'Export uses captured wording after the form changes' );
	$repeater_instance = $model->get_field( $ids[2] );
	$assert( str_contains( $repeater_instance->get_export_value( $invalid_row ), $unavailable ), 'Repeater export handles missing historical wording safely' );
	$assert( ! $display->is_empty( $unchecked, $form['definition']['fields'][ $ids[0] ], $form, $ids[0] ), 'Entry details retain an explicit optional nonacceptance record' );
	$detail = $display->value( $entry['field_values'][ $ids[0] ], $form['definition']['fields'][ $ids[0] ], $entry, $form, $context );
	$assert( str_contains( $detail, 'Original title' ) && str_contains( $detail, 'Original <strong>agreement</strong>' ) && ! str_contains( $detail, 'New agreement' ), 'Entry details use the saved title and formatted description' );
	$print_context = array_replace( $context, [ 'surface' => 'print' ] );
	$assert( $detail === $display->value( $entry['field_values'][ $ids[0] ], $form['definition']['fields'][ $ids[0] ], $entry, $form, $print_context ), 'Print retains the same captured Consent wording as entry details' );
	$repeated = $display->value( $entry['field_values'][ $ids[2] ], $form['definition']['fields'][ $ids[2] ], $entry, $form, [
		'surface'  => 'detail',
		'field_id' => $ids[2]
	] );
	$assert( str_contains( $repeated, 'Accepted' ) && str_contains( $repeated, 'logical-forms-entry-repeater' ), 'Repeater entry mini cards format Consent through the normal detail dispatcher' );
	$repeater_field = $form['definition']['fields'][ $ids[2] ];
	$repeater_value = $entry['field_values'][ $ids[2] ];
	$repeater_value['rows'][0]['fields'][ $ids[3] ] = $unchecked;
	$print_context['field_id'] = $ids[2];
	$printed = $display->value( $repeater_value, $repeater_field, $entry, $form, $print_context );
	$assert( ! $display->is_empty( $repeater_value, $repeater_field, $form, $ids[2], true ) && str_contains( $printed, 'Row 1' ) && str_contains( $printed, 'Not accepted' ), 'Print keeps a numbered Repeater row containing only explicit nonacceptance' );
	$assert( str_contains( LogicalForms\MergeTags\Resolver::value( 'field:' . $ids[0], $entry, $form ), 'original policy' ), 'Ordinary merge tags use the saved checkbox wording' );
	$assert( ! str_contains( LogicalForms\MergeTags\Resolver::value( 'field:' . $ids[0], $entry, $form ), 'First term' ), 'Ordinary merge tags omit long agreement details' );
	$assert( str_contains( LogicalForms\MergeTags\Resolver::value( 'field:' . $ids[0] . '.description', $entry, $form ), 'First term' ), 'Explicit description tags resolve saved agreement details' );
	$assert( true === $instance->get_inputs()['description']['enabled'], 'Description is available to the merge-tag picker' );
	$email = new LogicalForms\Actions\Providers\Email();
	$email = new LogicalForms\Actions\Providers\Email( [ 'settings' => $email->defaults() ] );
	$mail = $ok( $email->prepare( $entry, $form ) );
	$assert( str_contains( $mail['message'], 'original policy' ) && ! str_contains( $mail['message'], 'First term' ), 'Email all-fields preparation stays compact and uses saved checkbox wording without sending mail' );
	$query = $ok( API::query_entries( [
		'form_id'     => $form['id'],
		'field_query' => [
			'clauses' => [
				[
					'field'   => $ids[0],
					'compare' => '=',
					'value'   => '1'
				],
			],
		],
	] ) );
	$assert( 1 === $query['total'], 'Existing field queries find accepted Consent' );
	$rules = [
		'enabled'  => true,
		'action'   => 'show',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => $ids[0],
				'input'    => '',
				'operator' => 'is',
				'value'    => '1'
			],
		],
	];
	$assert( LogicalForms\Conditions::matches( $rules, $entry['field_values'], [ $ids[0] => $instance ] ), 'Saved structured Consent remains usable by action conditions' );
} finally {
	global $wpdb;

	foreach ( array_reverse( LogicalForms\Database\Installer::tables() ) as $table ) {
		$wpdb->delete( $table, [ LogicalForms\Database\Installer::table() === $table ? 'id' : 'form_id' => $form['id'] ] );
	}
}

file_put_contents( javascript_fixture_path( '.cache/consent/php-checks.json' ), wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Consent checks passed.\n";
