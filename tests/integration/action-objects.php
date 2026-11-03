<?php
/**
 * Configured Action isolation, settings boundaries and frozen task contracts.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Actions\Registry;
use LogicalForms\Actions\TaskAction;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Actions\Providers\Email;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Exercise instance state without database writes or external execution.
 */
final class LogicalFormsActionObjectsTask extends TaskAction {

	/**
	 * Registered type identity.
	 *
	 * @var string
	 */
	protected string $type = 'qa_action_object';

	/**
	 * Type title independent of configured names.
	 *
	 * @var string
	 */
	protected string $title = 'Object test';

	/**
	 * Dedicated settings area.
	 *
	 * @var string
	 */
	protected string $area = 'integrations';

	/**
	 * Per-object normalization count used by the test.
	 *
	 * @var int
	 */
	public int $normalized = 0;

	/**
	 * Declare a native setting with extensible presentation metadata.
	 *
	 * @param array $form Current form context.
	 *
	 * @return array Settings declarations.
	 */
	public function settings_fields( array $form ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared provider contract.
		return [
			'message' => [
				'type'       => 'text',
				'value_type' => 'string',
				'label'      => 'Message',
				'attributes' => [ 'maxlength' => 40 ],
				'extension'  => [ 'nested' => [ 'supported' => true ] ],
			],
		];
	}

	/**
	 * Supply initial type settings.
	 *
	 * @return array Defaults.
	 */
	public function defaults(): array {
		return [ 'message' => 'Default' ];
	}

	/**
	 * Canonicalize only on an explicit settings-save operation.
	 *
	 * @param array $settings Candidate native settings.
	 * @param array $form Current form context.
	 *
	 * @return array Canonical settings.
	 */
	public function normalize_settings( array $settings, array $form ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared provider contract.
		++$this->normalized;

		if ( is_string( $settings['message'] ?? null ) ) {
			$settings['message'] = trim( $settings['message'] );
		}

		return $settings;
	}

	/**
	 * Reject a semantic error after the common settings checks.
	 *
	 * @param array $settings Native settings.
	 * @param array $form Current form context.
	 *
	 * @return true|WP_Error Validation outcome.
	 */
	public function validate_settings( array $settings, array $form ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared provider contract.
		return 'reject' === ( $settings['message'] ?? null ) ? new WP_Error( 'qa_rejected', 'Rejected by provider.' ) : true;
	}

	/**
	 * Prepare only configured data.
	 *
	 * @param array $entry Accepted entry.
	 * @param array $form Current form context.
	 *
	 * @return array Frozen payload.
	 */
	public function prepare( array $entry, array $form ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- No I/O in this fixture.
		return [ 'message' => $this->get_setting( 'message' ) ];
	}

	/**
	 * Validate a frozen payload independently of configured settings.
	 *
	 * @param array $payload Frozen payload.
	 *
	 * @return bool Validation outcome.
	 */
	public function validate_payload( array $payload ) {
		return is_string( $payload['message'] ?? null );
	}

	/**
	 * Demonstrate execution without configuration access or external effects.
	 *
	 * @param array $payload Frozen payload.
	 * @param array $context Trusted run context.
	 *
	 * @return array Safe test outcome.
	 */
	public function execute( array $payload, array $context ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- No transport in this fixture.
		return [
			'status' => 'sent',
			'code'   => $payload['message'],
		];
	}

}

$object_checks = [];
$object_assert = static function ( $condition, string $label ) use ( &$object_checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$object_checks[] = $label;
};
$object_ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$object_registry = Registry::core();
$object_ok( $object_registry->register( new LogicalFormsActionObjectsTask() ) );
$object_form = [
	'id'         => 31,
	'definition' => [
		'fields' => [
			6 => [
				'type'     => 'email',
				'settings' => [ 'label' => 'Recipient A' ]
			],
		],
	],
];
$object_item = [
	'id'       => 3,
	'type'     => 'qa_action_object',
	'area'     => 'integrations',
	'name'     => 'First configured action',
	'enabled'  => false,
	'event'    => 'submission.accepted',
	'settings' => [ 'message' => ' First ' ],
];
$object_first = $object_ok( $object_registry->create( $object_item ) );
$object_second_changes = [
	'id'       => 4,
	'name'     => 'Second action',
	'settings' => [ 'message' => 'Second' ]
];
$object_second_item = array_replace( $object_item, $object_second_changes );
$object_second = $object_ok( $object_registry->create( $object_second_item ) );
$object_assert( $object_first !== $object_second && $object_first->to_array() === $object_item && $object_second->to_array() === $object_second_item, 'Factory creates independent configured objects with exact native round trips' );
$object_assert( 3 === $object_first->get_id() && 'First configured action' === $object_first->get_name() && 'Object test' === $object_first->get_title() && 'qa_action_object' === $object_first->get_type(), 'Configured identity and name stay separate from type metadata' );
$object_assert( 0 === $object_first->normalized && [] === $object_registry->get( 'qa_action_object' )->get_settings(), 'Binding and catalog access perform no normalization or shared-state mutation' );
$object_schema = $object_ok( $object_first->get_settings_fields( $object_form ) );
$object_assert( true === $object_schema['message']['extension']['nested']['supported'] && 40 === $object_schema['message']['attributes']['maxlength'], 'Derived action controls retain custom metadata and attributes' );
$object_assert( [ 'message' => 'First' ] === $object_ok( $object_first->prepare_settings( $object_form ) ) && 1 === $object_first->normalized, 'Explicit preparation normalizes and publishes canonical instance settings' );
$object_assert( 'Second' === $object_second->get_setting( 'message' ) && [] === $object_registry->get( 'qa_action_object' )->get_settings(), 'Preparing one instance leaves its sibling and registered handler untouched' );
$object_assert( true === $object_first->validate( $object_form ) && 1 === $object_first->normalized, 'Saved-task validation does not repeat normalization' );
$object_assert( true === $object_second->validate( $object_form ) && 0 === $object_second->normalized, 'Validating a bound saved action does not normalize it implicitly' );
$object_frozen = $object_first->prepare( [], $object_form );
$object_assert( true === $object_registry->get( 'qa_action_object' )->validate_payload( $object_frozen ) && 'First' === $object_registry->get( 'qa_action_object' )->execute( $object_frozen, [] )['code'], 'Unconfigured worker handler validates and executes the frozen payload independently' );
$object_rejected = $object_ok( $object_registry->create( array_replace( $object_item, [ 'settings' => [ 'message' => ' reject ' ] ] ) ) );
$object_error = $object_rejected->prepare_settings( $object_form );
$object_assert( is_wp_error( $object_error ) && 'qa_rejected' === $object_error->get_error_code() && ' reject ' === $object_rejected->get_setting( 'message' ), 'Provider errors retain their code and do not publish partially normalized settings' );
$object_missing = $object_registry->create( [ 'type' => 'not_registered' ] );
$object_assert( is_wp_error( $object_missing ) && 'logical_forms_action_missing' === $object_missing->get_error_code(), 'Unavailable types return the existing retained-data error' );
$object_assert( is_wp_error( $object_registry->create( array_replace( $object_item, [ 'area' => 'notifications' ] ) ) ) && is_wp_error( $object_registry->create( [
	'type'     => 'email',
	'settings' => 'bad'
] ) ), 'Factory rejects mismatched identity and malformed native settings' );
$object_assert( [] === $object_registry->get( 'qa_action_object' )->references() && ! method_exists( Confirmation::class, 'respond' ), 'Action references are instance-owned and response preparation has one stage' );
$object_metadata = $object_registry->all();
$object_assert( $object_first->definition() === $object_metadata['qa_action_object'] && 1 === $object_metadata['email']['payload_version'] && 'background' === $object_metadata['email']['execution'] && 'response' === $object_metadata['confirmation']['execution'], 'Derived metadata remains independent of configured state and preserves execution policies' );
$object_email_a = $object_ok( $object_registry->get( 'email' )->get_settings_fields( $object_form ) );
$object_form_b = $object_form;
$object_form_b['id'] = 32;
$object_form_b['definition']['fields'] = [
	9 => [
		'type'     => 'email',
		'settings' => [ 'label' => 'Recipient B' ]
	],
];
$object_email_b = $object_ok( $object_registry->get( 'email' )->get_settings_fields( $object_form_b ) );
$object_assert( isset( $object_email_a['to_field_id']['options'][6] ) && ! isset( $object_email_a['to_field_id']['options'][9] ) && isset( $object_email_b['to_field_id']['options'][9] ) && ! isset( $object_email_b['to_field_id']['options'][6] ), 'Form-dependent recipient declarations never leak between forms' );
$object_trace = [];
$object_filter = static function ( $fields, $type, $form, $context ) use ( &$object_trace ) {
	$object_trace[] = [ $type, $form['id'], $context ];
	return $fields;
};
add_filter( 'logical_forms_action_settings_fields', $object_filter, 10, 4 );
try {
	$object_third = $object_ok( $object_registry->create( $object_item ) );
	$object_assert( [] === $object_trace, 'Configured construction introduces no settings hook invocation' );
	$object_ok( $object_third->prepare_settings( $object_form ) );
	$object_ok( $object_third->validate( $object_form_b ) );
	$object_assert( [ [ 'qa_action_object', 31, [ 'area' => 'integrations' ] ], [ 'qa_action_object', 32, [ 'area' => 'integrations' ] ] ] === $object_trace, 'Settings operations retain one filter call each with the exact four arguments and current form context' );
} finally {
	remove_filter( 'logical_forms_action_settings_fields', $object_filter, 10 );
}

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local acceptance artifact without personal data.
file_put_contents( LFORMS_PATH . 'artifacts/action-refactor/objects.json', wp_json_encode( [ 'checks' => $object_checks ], JSON_PRETTY_PRINT ) );
echo count( $object_checks ) . " configured Action checks passed.\n";
