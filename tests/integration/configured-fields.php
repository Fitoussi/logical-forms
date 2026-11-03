<?php
/**
 * Configured-object identity, isolation, derived metadata and lifecycle acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Text;
use LogicalForms\Fields\Select;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Exercise ordinary subclass properties, declarations and a builder-only override.
 */
class LogicalFormsConfiguredQaField extends Text {

	/**
	 * Stable fixture identity.
	 *
	 * @var string
	 */
	protected string $type = 'configured_qa';

	/**
	 * Observe preparation without adding production instrumentation.
	 *
	 * @var int
	 */
	public static int $preparations = 0;

	/**
	 * Return the type title separately from the configured label.
	 *
	 * @return string Palette title.
	 */
	public function get_title(): string {
		return 'Configured QA';
	}

	/**
	 * Count candidate preparation, which must not repeat while using one object.
	 *
	 * @param array $settings Candidate settings.
	 *
	 * @return array Unchanged settings.
	 */
	public function normalize_settings( array $settings ): array {
		++self::$preparations;
		return $settings;
	}

	/**
	 * Demonstrate that builder rendering is owned by the same field class.
	 *
	 * @param mixed $value Display value.
	 * @param array $attributes Native attributes.
	 * @param array $context Rendering context.
	 *
	 * @return string Builder input markup.
	 */
	public function render_builder_input( $value, array $attributes, array $context = [] ): string {
		$attributes['data-configured-preview'] = 'true';
		return parent::render_input( $value, $attributes, $context );
	}
}

$configured_checks = [];
$configured_assert = static function ( $condition, $label ) use ( &$configured_checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$configured_checks[] = $label;
};
$configured_ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$configured_registry = new Registry();
$configured_ok( $configured_registry->register( new Text() ) );
$configured_ok( $configured_registry->register( new Select() ) );
$configured_ok( $configured_registry->register( new LogicalFormsConfiguredQaField() ) );
$configured_catalog = $configured_registry->definitions();
$configured_assert( 'configured_qa' === $configured_catalog['configured_qa']['type'] && 'Configured QA' === $configured_catalog['configured_qa']['label'], 'The inherited definition derives identity and title from subclass properties/methods' );
$configured_assert( isset( $configured_catalog['configured_qa']['settings']['placeholder'] ), 'Inherited settings declarations remain available without overriding definition' );
$configured_first = $configured_ok( $configured_registry->create( 5, [
	'type'     => 'text',
	'settings' => [
		'label'       => 'First name',
		'placeholder' => 'Ada'
	]
] ) );
$configured_second = $configured_ok( $configured_registry->create( 6, [
	'type'     => 'text',
	'settings' => [
		'label'       => 'Last name',
		'placeholder' => 'Lovelace'
	]
] ) );
$configured_assert( $configured_first !== $configured_second && $configured_first !== $configured_registry->get( 'text' ), 'Each actual field is a fresh configured object independent of the catalog object' );
$configured_assert( 5 === $configured_first->get_id() && 6 === $configured_second->get_id(), 'Objects retain their own numeric form-local IDs' );
$configured_assert( 'First name' === $configured_first->get_setting( 'label' ) && 'Text' === $configured_first->get_title(), 'Configured label and type title are distinct' );
$configured_assert( 'First name' === $configured_first->get_settings()['label'] && 'First name' === $configured_first->to_array()['settings']['label'], 'Settings and export derive the label from its authoritative property' );
$configured_copy = $configured_first->get_settings();
$configured_copy['label'] = 'Changed copy';
$configured_copy['placeholder'] = 'Changed copy';
$configured_assert( 'First name' === $configured_first->get_setting( 'label' ) && 'Ada' === $configured_first->get_setting( 'placeholder' ) && 'Lovelace' === $configured_second->get_setting( 'placeholder' ), 'Returned settings cannot mutate this object or a sibling field' );
$configured_assert( $configured_catalog === $configured_registry->definitions(), 'Configured instances leave the registered type catalog unchanged' );
$configured_same_id = $configured_ok( $configured_registry->create( 5, [
	'type'     => 'text',
	'settings' => [ 'label' => 'Another form' ]
] ) );
$configured_assert( 'First name' === $configured_first->get_setting( 'label' ) && 'Another form' === $configured_same_id->get_setting( 'label' ), 'The same field ID in separate forms does not share state' );
$configured_export = $configured_first->to_array();
$configured_assert( [ 'type', 'settings', 'conditional_logic' ] === array_keys( $configured_export ) && \LogicalForms\Conditions::defaults() === $configured_export['conditional_logic'] && ! isset( $configured_export['id'] ), 'Exports retain the configured field document and outer ID convention' );
$configured_roundtrip = $configured_ok( $configured_registry->create( 5, $configured_export ) );
$configured_assert( $configured_export === $configured_roundtrip->to_array(), 'Existing native field arrays round-trip without schema conversion' );
$configured_before = LogicalFormsConfiguredQaField::$preparations;
$configured_trace = $configured_ok( $configured_registry->create( 9, [ 'type' => 'configured_qa' ] ) );
$configured_assert( $configured_before + 1 === LogicalFormsConfiguredQaField::$preparations, 'Factory creation prepares a candidate once' );
$configured_before = LogicalFormsConfiguredQaField::$preparations;
$configured_ok( $configured_trace->process( ' Zero ' ) );
$configured_public = $configured_ok( $configured_trace->render( '0', [ 'id_prefix' => 'configured-a' ] ) );
$configured_preview = $configured_ok( $configured_trace->render( '0', [
	'surface'   => 'builder_preview',
	'id_prefix' => 'configured-b'
] ) );
$configured_assert( $configured_before === LogicalFormsConfiguredQaField::$preparations, 'Processing and repeated rendering reuse the prepared configuration' );
$configured_assert( ! str_contains( $configured_public, 'data-configured-preview' ) && str_contains( $configured_preview, 'data-configured-preview="true"' ), 'Builder-only input overrides do not change frontend output' );
$configured_assert( str_contains( $configured_public, 'id="configured-a-9"' ) && str_contains( $configured_preview, 'id="configured-b-9"' ), 'Rendering contexts keep repeated form DOM identities independent' );
$configured_assert( str_contains( $configured_public, 'name="logical_forms[fields][9]"' ) && str_contains( $configured_preview, ' disabled' ), 'Namespaced transport and inert builder controls remain unchanged' );
$configured_seen = [];
$configured_filter = static function ( $result, $value, $field, $form, $context ) use ( &$configured_seen ) {
	$configured_seen[] = [ $value, $field, $form, $context ];
	return $result;
};
add_filter( 'logical_forms_field_validation', $configured_filter, 10, 5 );
try {
	$configured_form = [ 'id' => 123 ];
	$configured_context = [
		'field_id'  => 5,
		'operation' => 'entry_create'
	];
	$configured_processed = $configured_ok( $configured_first->process( ' Ada ', $configured_form, $configured_context ) );
	$configured_assert( [ [ 'Ada', $configured_export, $configured_form, $configured_context ] ] === $configured_seen, 'Validation hooks retain native array arguments, canonical values and the original caller context' );
	$configured_assert( 'Ada' === $configured_processed['value'] && $configured_export === $configured_processed['field'], 'Value processing retains its existing result and query projection contract' );
} finally {
	remove_filter( 'logical_forms_field_validation', $configured_filter, 10 );
}
$configured_choices = [
	[
		'label' => 'Current label',
		'value' => 'saved',
	],
	[
		'label' => 'Zero',
		'value' => '0',
	],
];
$configured_select = $configured_ok( $configured_registry->create( 10, [
	'type'     => 'select',
	'settings' => [
		'choices'  => $configured_choices,
		'defaults' => [ '0' ]
	]
] ) );
$configured_assert( '0' === $configured_select->default_value() && '' === $configured_select->empty_value(), 'Dropdown configured defaults remain separate from absent submitted values' );
$configured_assert( 'Current label' === $configured_select->format_value( 'saved' ) && 'old (unavailable choice)' === $configured_select->format_value( 'old' ), 'Formatting keeps current labels and retained unknown saved values' );
$configured_old = $configured_select->to_array();
$configured_old['settings']['required'] = true;
$configured_old['settings']['defaults'] = [ 'deleted-option' ];
$configured_assert( 'old (unavailable choice)' === $configured_registry->format( 'old', $configured_old ), 'Reading old values does not revalidate them as new submissions' );
$configured_assert( 'old, &lt;unsafe&gt;' === $configured_registry->format( [ 'old', '<unsafe>' ], [ 'type' => 'missing_provider' ], 'html' ), 'Unavailable providers preserve the escaped raw-value fallback' );
$configured_error = $configured_registry->create( 11, [
	'type'     => 'text',
	'settings' => [ 'unknown' => 'value' ]
] );
$configured_assert( is_wp_error( $configured_error ) && 'logical_forms_option_invalid' === $configured_error->get_error_code(), 'Unknown setting keys retain the same validation error' );
$configured_error = $configured_registry->create( 11, [
	'type'     => 'text',
	'settings' => [ 'label' => '' ]
] );
$configured_assert( ! is_wp_error( $configured_error ) && '' === $configured_error->get_setting( 'label' ) && 'Text #11' === $configured_error->get_admin_label(), 'Empty labels remain empty with an administrative type and ID fallback' );
$configured_ref_a = $configured_ok( Loader::fields()->create( 12, [
	'type'     => 'acme_reference',
	'settings' => [ 'prefix' => 'A-' ]
] ) );
$configured_ref_b = $configured_ok( Loader::fields()->create( 13, [
	'type'     => 'acme_reference',
	'settings' => [ 'prefix' => 'B-' ]
] ) );
$configured_assert( ! is_wp_error( $configured_ref_a->process( 'A-1' ) ) && is_wp_error( $configured_ref_b->process( 'A-1' ) ) && ! is_wp_error( $configured_ref_b->process( 'B-1' ) ), 'External subclasses validate against their own configured settings' );
$configured_dir = LFORMS_PATH . 'artifacts/field-refactor';
wp_mkdir_p( $configured_dir );
file_put_contents( $configured_dir . '/configured-fields.json', wp_json_encode( [ 'checks' => $configured_checks ], JSON_PRETTY_PRINT ) );
echo count( $configured_checks ) . " configured-object checks passed.\n";
