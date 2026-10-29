<?php
/**
 * Opt-in extension example: a prepared scalar task with no external request.
 *
 * @package Acme\LogicalForms
 */

namespace Acme\LogicalForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Demonstrate registration without editing core or using private worker claims.
 */
final class AuditTask extends \LogicalForms\Actions\TaskAction {

	/**
	 * Describe the extension task.
	 *
	 * @return array Declaration.
	 */
	public function definition(): array {
		return [
			'type'            => 'acme_audit',
			'label'           => __( 'Example audit', 'logical-forms' ),
			'area'            => 'integrations',
			'events'          => [
				'submission.accepted',
			],
			'execution'       => 'background',
			'payload_version' => 1,
		];
	}

	/**
	 * Supply no settings for this minimal example.
	 *
	 * @return array Empty defaults.
	 */
	public function defaults(): array {
		return [];
	}

	/**
	 * Declare no editor controls.
	 *
	 * @param array $form Current form.
	 *
	 * @return array Empty schema.
	 */
	public function settings_fields( array $form ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Provider interface.
		return [];
	}

	/**
	 * Reject undeclared settings.
	 *
	 * @param array $settings Candidate settings.
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Result.
	 */
	public function validate_settings( array $settings, array $form ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Provider interface.
		return [] === $settings ? true : new \WP_Error( 'acme_settings', __( 'No settings are supported.', 'logical-forms' ) );
	}

	/**
	 * Prepare an identity without storing answers or doing external work.
	 *
	 * @param array $settings Settings.
	 * @param array $entry Accepted entry.
	 * @param array $form Form context.
	 *
	 * @return array Payload.
	 */
	public function prepare( array $settings, array $entry, array $form ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Provider interface.
		return [
			'entry_id' => $entry['id'],
		];
	}

	/**
	 * Validate frozen data before execution.
	 *
	 * @param array $payload Prepared data.
	 *
	 * @return true|\WP_Error Result.
	 */
	public function validate_payload( array $payload ) {
		return count( $payload ) === 1 && is_int( $payload['entry_id'] ?? null ) && $payload['entry_id'] > 0 ? true : new \WP_Error( 'acme_payload', __( 'Invalid example payload.', 'logical-forms' ) );
	}

	/**
	 * Demonstrate a provider outcome without an actual external service.
	 *
	 * @param array $payload Frozen data.
	 * @param array $context Run identity.
	 *
	 * @return array Success outcome.
	 */
	public function execute( array $payload, array $context ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Intentionally no external effects in the example.
		return [
			'status' => 'sent',
			'code'   => '',
		];
	}
}
