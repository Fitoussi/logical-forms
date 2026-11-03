<?php
/**
 * Configured Form snapshots, lazy providers and protected/public boundaries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Form;
use LogicalForms\Loader;
use LogicalForms\Actions\Registry as ActionRegistry;
use LogicalForms\Fields\Registry as FieldRegistry;
use LogicalForms\Fields\Text;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$form_qa_fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form_qa_checks = [];
$form_qa_assert = static function ( $valid, string $label ) use ( &$form_qa_checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$form_qa_checks[] = $label;
};
$form_qa_ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$form_qa_raw = $form_qa_ok( API::get_form( $form_qa_fixture['form_id'] ) );
$form_qa_object = $form_qa_ok( API::get_form_object( $form_qa_raw['id'] ) );
$form_qa_assert( $form_qa_object instanceof Form, 'Protected API returns a configured Form' );
$form_qa_assert( $form_qa_object->to_array() === $form_qa_raw, 'Object export exactly preserves every loaded column and native definition' );
$form_qa_assert( $form_qa_raw['id'] === $form_qa_object->get_id() && $form_qa_raw['title'] === $form_qa_object->get_title() && $form_qa_raw['version'] === $form_qa_object->get_version() && 'active' === $form_qa_object->get_status(), 'Identity title status and edit version come from the saved snapshot' );
$form_qa_assert( $form_qa_raw['definition']['settings'] === $form_qa_object->get_settings() && $form_qa_raw['definition']['layout'] === $form_qa_object->get_layout(), 'Settings and explicit rows remain native arrays' );
$form_qa_assert( 'Submit' === $form_qa_object->get_setting( 'submit_label' ) && 'fallback' === $form_qa_object->get_setting( 'absent', 'fallback' ), 'Single-setting lookup supports an absent-key fallback' );
$form_qa_copy = $form_qa_object->to_array();
$form_qa_copy['title'] = 'Changed returned copy';
$form_qa_copy['definition']['fields'][3]['settings']['label'] = 'Changed label';
$form_qa_assert( $form_qa_object->to_array() === $form_qa_raw, 'Editing an exported array cannot change the Form snapshot' );
$form_qa_field = $form_qa_ok( $form_qa_object->get_field( 3 ) );
$form_qa_assert( $form_qa_field instanceof Text && 3 === $form_qa_field->get_id() && 'Name' === $form_qa_field->get_setting( 'label' ), 'Form resolves an actual configured field through the existing registry' );
$form_qa_assert( $form_qa_field === $form_qa_object->get_field( 3 ), 'Repeated lookup reuses the local configured field' );
$form_qa_other = $form_qa_ok( API::get_form_object( $form_qa_raw['id'] ) );
$form_qa_assert( $form_qa_field !== $form_qa_other->get_field( 3 ), 'Separate Form objects do not share configured field instances' );
$form_qa_fields = $form_qa_ok( $form_qa_object->get_fields() );
$form_qa_assert( array_keys( $form_qa_fields ) === array_keys( $form_qa_raw['definition']['fields'] ) && $form_qa_fields[3] === $form_qa_field, 'All-field access retains map identity and uses the same local objects' );
$form_qa_actions = $form_qa_ok( $form_qa_object->get_actions() );
$form_qa_assert( [ 1, 2 ] === array_keys( $form_qa_actions ) && $form_qa_actions[1] === $form_qa_object->get_action( 1 ), 'Actions resolve in area order and reuse local instances' );
$form_qa_assert( [ 2 ] === array_keys( $form_qa_object->get_actions( 'notifications' ) ) && [] === $form_qa_object->get_actions( 'integrations' ) && [] === $form_qa_object->get_actions( 'unknown' ), 'Area lookup includes disabled notifications without running them' );
$form_qa_assert( $form_qa_actions[2] !== $form_qa_other->get_action( 2 ), 'Configured actions remain isolated between Form snapshots' );
$form_qa_assert( is_wp_error( $form_qa_object->get_field( 999999 ) ) && is_wp_error( $form_qa_object->get_action( 999999 ) ), 'Missing field and action IDs return controlled errors' );
$form_qa_public = $form_qa_ok( Loader::forms()->get_public_object( $form_qa_raw['id'] ) );
$form_qa_assert( $form_qa_public->to_array() === $form_qa_object->to_public_array(), 'Public loader returns exactly the existing public projection' );
$form_qa_assert( null === $form_qa_public->get_status() && [] === $form_qa_public->get_actions() && is_wp_error( $form_qa_public->get_action( 2 ) ), 'Public objects neither retain nor implicitly load private action settings or metadata' );
$form_qa_assert( ! isset( $form_qa_public->to_array()['created_by'], $form_qa_public->to_array()['definition']['actions'] ), 'Public projection omits creator and notification configuration' );
$form_qa_unknown = $form_qa_raw;
$form_qa_unknown['custom_loaded_column'] = 'Retain this';
$form_qa_unknown['definition']['fields'][3]['type'] = 'unavailable_provider';
$form_qa_unknown['definition']['actions']['items'][2]['type'] = 'unavailable_action';
$form_qa_queries = $GLOBALS['wpdb']->num_queries;
$form_qa_missing = new Form( $form_qa_unknown, new FieldRegistry(), ActionRegistry::core() );
$form_qa_assert( $GLOBALS['wpdb']->num_queries === $form_qa_queries && $form_qa_missing->to_array() === $form_qa_unknown, 'Binding a snapshot performs no database queries and preserves unknown provider data and metadata' );
$form_qa_assert( is_wp_error( $form_qa_missing->get_field( 3 ) ) && is_wp_error( $form_qa_missing->get_fields() ) && is_wp_error( $form_qa_missing->get_action( 2 ) ) && is_wp_error( $form_qa_missing->get_actions() ), 'Unavailable providers are reported rather than silently dropped' );
$form_qa_assert( $form_qa_missing->to_array() === $form_qa_unknown, 'Failed resolution does not rewrite the underlying document' );
$form_qa_expected = 'logical-forms-' . $form_qa_raw['id'] . '-3';
$form_qa_assert( 'logical-forms-form-' . $form_qa_raw['id'] === $form_qa_object->get_html_id() && $form_qa_expected === $form_qa_object->get_field_html_id( 3 ), 'HTML helpers derive identity solely from saved form and field IDs' );
$form_qa_html = $form_qa_ok( API::render_form( $form_qa_raw['id'] ) );
$form_qa_repeat = $form_qa_ok( API::render_form( $form_qa_raw['id'] ) );
$form_qa_assert( str_contains( $form_qa_html, 'id="' . $form_qa_expected . '"' ) && str_contains( $form_qa_html, 'for="' . $form_qa_expected . '"' ) && str_contains( $form_qa_repeat, 'id="' . $form_qa_expected . '"' ), 'Repeated rendering stays allowed with predictable field and label attributes' );
$form_qa_preview = $form_qa_ok( Loader::renderer()->preview( $form_qa_raw['id'] ) );
$form_qa_assert( str_contains( $form_qa_preview, 'id="' . $form_qa_expected . '"' ) && ! str_contains( $form_qa_preview, 'name="logical_forms[attempt]"' ) && ! str_contains( $form_qa_preview, '<form ' ), 'Saved Preview uses the same IDs without submission credentials' );
$form_qa_user = get_current_user_id();
wp_set_current_user( 0 );

try {
	$form_qa_denied = API::get_form_object( $form_qa_raw['id'] );
	$form_qa_assert( is_wp_error( $form_qa_denied ) && 403 === $form_qa_denied->get_error_data()['status'], 'Object API retains the administrative read capability' );
	$form_qa_assert( ! is_wp_error( Loader::forms()->get_public_object( $form_qa_raw['id'] ) ), 'Anonymous active-only rendering remains available' );
} finally {
	wp_set_current_user( $form_qa_user );
}

$form_qa_assert( $form_qa_raw === API::get_form( $form_qa_raw['id'] ), 'Object access and rendering leave the saved form and version unchanged' );
file_put_contents( LFORMS_PATH . 'artifacts/form-object/integration.json', wp_json_encode( $form_qa_checks, JSON_PRETTY_PRINT ) );
echo 'Form objects: ' . count( $form_qa_checks ) . " checks passed.\n";
