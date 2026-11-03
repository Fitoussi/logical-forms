<?php
/**
 * Direct field grid, public CSS hooks and namespaced transport acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Tests\FieldOperations;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

$markup_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$markup_fixture = json_decode( file_get_contents( $markup_path ), true );
$markup_checks = [];
$markup_ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$markup_assert = static function ( $valid, $label ) use ( &$markup_checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$markup_checks[] = $label;
};
$markup_form = $markup_ok( API::get_form( $markup_fixture['form_id'] ) );

if ( ! isset( $markup_fixture['markup_checkbox_id'], $markup_fixture['markup_paragraph_id'] ) ) {
$markup_added = $markup_ok( API::add_field( $markup_form['id'], [
	'type'     => 'checkboxes',
	'settings' => [
		'label'    => 'Topics',
		'defaults' => [ 'first', 'third' ],
	],
], [], $markup_form['version'] ) );
$markup_checkbox = $markup_added['field_id'];
$markup_form = $markup_added['form'];
$markup_added = $markup_ok( API::add_field( $markup_form['id'], [
	'type'     => 'paragraph',
	'settings' => [
		'label'    => 'Message',
		'help'     => 'Tell us more.',
		'required' => true,
	],
], [], $markup_form['version'] ) );
$markup_paragraph = $markup_added['field_id'];
$markup_form = $markup_added['form'];
$markup_fixture['markup_checkbox_id'] = $markup_checkbox;
$markup_fixture['markup_paragraph_id'] = $markup_paragraph;
file_put_contents( $markup_path, wp_json_encode( $markup_fixture ) );
}

$markup_checkbox = $markup_fixture['markup_checkbox_id'];
$markup_paragraph = $markup_fixture['markup_paragraph_id'];
$markup_multi = $markup_fixture['multiselect_id'];
$markup_native = $markup_fixture['native_multiselect_id'];
$markup_single = $markup_fixture['enhanced_dropdown_id'];
$markup_definition = $markup_form['definition'];
$markup_definition['layout']['rows'] = [
	[
		'id'     => 'markup_identity',
		'fields' => [ 1, 2, 3 ],
		'spans'  => [
			1 => 3,
			2 => 4,
			3 => 3
		]
	],
	[
		'id'     => 'markup_partial',
		'fields' => [ $markup_paragraph ],
		'spans'  => [ $markup_paragraph => 5 ]
	],
	[
		'id'     => 'markup_groups',
		'fields' => [ $markup_checkbox, $markup_multi ],
		'spans'  => [
			$markup_checkbox => 6,
			$markup_multi    => 6
		]
	],
	[
		'id'     => 'markup_selects',
		'fields' => [ $markup_native, $markup_single ],
		'spans'  => [
			$markup_native => 3,
			$markup_single => 4
		]
	],
];
$markup_form = $markup_ok( API::update_form( $markup_form['id'], [ 'definition' => $markup_definition ], $markup_form['version'] ) );
$markup_fixture['markup_checkbox_id'] = $markup_checkbox;
$markup_fixture['markup_paragraph_id'] = $markup_paragraph;
file_put_contents( $markup_path, wp_json_encode( $markup_fixture ) );
$markup_html = $markup_ok( API::render_form( $markup_form['id'] ) );
$markup_doc = new DOMDocument();
$markup_previous = libxml_use_internal_errors( true );
$markup_doc->loadHTML( '<?xml encoding="UTF-8">' . $markup_html );
libxml_clear_errors();
libxml_use_internal_errors( $markup_previous );
$markup_xpath = new DOMXPath( $markup_doc );
$markup_fields = $markup_xpath->query( '//*[@class="logical-forms-fields"]/*' );
$markup_assert( 8 === $markup_fields->length, 'One grid contains eight direct field items' );
$markup_assert( ! str_contains( $markup_html, 'class="logical-forms-cell' ) && ! str_contains( $markup_html, 'class="logical-forms-row' ), 'No frontend row or cell wrappers remain' );
$markup_assert( ! str_contains( $markup_html, 'data-preview-' ), 'Frontend and saved Preview do not expose builder binding hooks' );
$markup_order = [ 1, 2, 3, $markup_paragraph, $markup_checkbox, $markup_multi, $markup_native, $markup_single ];

foreach ( $markup_fields as $markup_index => $markup_node ) {
	$markup_id = $markup_order[ $markup_index ];
	$markup_assert( (string) $markup_id === $markup_node->getAttribute( 'data-field-id' ) && str_contains( $markup_node->getAttribute( 'class' ), 'logical-forms-field-' . $markup_form['definition']['fields'][ $markup_id ]['type'] ), 'Field identity/type follows saved layout order: ' . $markup_id );
}

$markup_assert( 'fieldset' === $markup_fields[1]->tagName && 'fieldset' === $markup_fields[4]->tagName, 'Radio and Checkboxes remain semantic fieldsets' );
$markup_assert( 2 === $markup_xpath->query( '//fieldset/legend[@class="logical-forms-label"]' )->length, 'Each group retains its direct legend' );
$markup_assert( str_contains( $markup_fields[0]->getAttribute( 'class' ), 'logical-forms-span-3' ) && str_contains( $markup_fields[1]->getAttribute( 'class' ), 'logical-forms-span-4' ) && str_contains( $markup_fields[2]->getAttribute( 'class' ), 'logical-forms-span-3' ), 'Unequal field widths are declared through stylesheet classes' );
$markup_assert( str_contains( $markup_fields[3]->getAttribute( 'class' ), 'logical-forms-row-start' ) && str_contains( $markup_fields[4]->getAttribute( 'class' ), 'logical-forms-row-start' ) && ! str_contains( $markup_fields[1]->getAttribute( 'class' ), 'logical-forms-row-start' ), 'Only the first field in each saved row receives the row-start class' );
$markup_assert( 0 === $markup_xpath->query( '//*[@class="logical-forms-fields"]//*[@style]' )->length, 'Field grid output has no inline style attributes' );
$markup_assert( 8 === $markup_fields->length && 4 === substr_count( $markup_html, 'logical-forms-row-start' ), 'Row boundaries need no spacer or row elements' );
$markup_assert( 1 === $markup_xpath->query( '//textarea[@name="logical_forms[fields][' . $markup_paragraph . ']"]' )->length && 1 === $markup_xpath->query( '//select[@name="logical_forms[fields][' . $markup_multi . '][]"]' )->length, 'Scalar and multiple controls use the namespaced transport' );
$markup_assert( ! str_contains( $markup_html, 'name="values[' ) && str_contains( $markup_html, 'name="logical_forms[complete]"' ), 'Old field transport is removed while signed submission controls remain unchanged' );
$markup_processor = new FieldOperations( Loader::fields() );
$markup_field = $markup_form['definition']['fields'][ $markup_paragraph ];
$markup_invalid = [
	'bad',
	false,
	3,
];

foreach ( $markup_invalid as $markup_attributes ) {
	$markup_assert( is_wp_error( $markup_processor->render( $markup_paragraph, $markup_field, '', [ 'wrapper_attributes' => $markup_attributes ] ) ), 'Malformed wrapper-attribute containers are rejected' );
}

$markup_builder = $markup_ok( $markup_processor->render( $markup_paragraph, $markup_field, '', [ 'surface' => 'builder_preview' ] ) );
$markup_assert( str_contains( $markup_builder, 'data-preview-label' ) && str_contains( $markup_builder, 'disabled="disabled"' ), 'Builder keeps its existing disabled preview bindings' );
$markup_preview = $markup_ok( Loader::renderer()->preview( $markup_form['id'] ) );
$markup_assert( str_contains( $markup_preview, 'logical-forms-fields' ) && ! str_contains( $markup_preview, '<form ' ) && ! str_contains( $markup_preview, 'data-preview-' ), 'Private saved Preview shares the flat frontend layout without submission' );
$markup_assert( $markup_form === API::get_form( $markup_form['id'] ), 'Rendering does not change stored definitions or versions' );
file_put_contents( LFORMS_PATH . 'artifacts/frontend-markup/integration.json', wp_json_encode( [
	'passed' => count( $markup_checks ),
	'checks' => $markup_checks
], JSON_PRETTY_PRINT ) );
echo 'Frontend markup: ' . count( $markup_checks ) . " checks passed.\n";
