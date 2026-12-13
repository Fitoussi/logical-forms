<?php
/**
 * Accepted-request actions that must consume credentials before task preparation.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Submissions\Secrets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep request-only work out of background workers and persisted payloads.
 */
abstract class RequestAction extends TaskAction {

	/**
	 * Explicit request-only execution policy.
	 *
	 * @var string
	 */
	protected string $execution = 'request';

	/**
	 * Check applicability without performing account or other external writes.
	 *
	 * @param array $context Verified submission context.
	 * @return bool Whether this request can execute the configured action.
	 */
	public function applies( array $context ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Extension contract.
		return true;
	}

	/**
	 * Validate request-specific mappings without side effects before acceptance.
	 *
	 * @param array $values Prepared ordinary answers.
	 * @param array $form Accepted configuration candidate.
	 * @param array $context Verified submission context.
	 * @return true|\WP_Error Validation outcome.
	 */
	abstract public function validate_request( array $values, array $form, array $context );

	/**
	 * Check credential requirements before accepting an entry, without consuming them.
	 *
	 * @param Secrets $secrets Validated request-only credentials.
	 * @param array   $values Prepared ordinary answers.
	 * @param array   $form Frozen private configuration.
	 * @param array   $context Verified browser context.
	 * @return true|\WP_Error Validation outcome.
	 */
	public function validate_secrets( Secrets $secrets, array $values, array $form, array $context ) {
		return true;
	}

	/**
	 * Perform one accepted request outside the entry transaction.
	 *
	 * @param Secrets $secrets Request-only credentials.
	 * @param array   $entry Newly accepted entry.
	 * @param array   $form Accepted private configuration.
	 * @param array   $context Verified submission context.
	 * @return int|\WP_Error Proven new account ID, zero for no new account, or failure. Only guest entries adopt this ID as owner; signed-in entries retain their creator.
	 */
	abstract public function submit( Secrets $secrets, array $entry, array $form, array $context );

	/**
	 * Reject any attempt to transport a request action through the worker queue.
	 *
	 * @param array $payload Ignored worker payload.
	 * @return \WP_Error Request-only boundary.
	 */
	final public function validate_payload( array $payload ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Task contract.
		return new \WP_Error( 'logical_forms_request_only', __( 'This action requires the original submission request.', 'logical-forms' ) );
	}

	/**
	 * Never execute a request action in a background worker or generic retry.
	 *
	 * @param array $payload Ignored payload.
	 * @param array $context Ignored worker context.
	 * @return array Safe failure.
	 */
	final public function execute( array $payload, array $context ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Task contract.
		return [ 'status' => 'failed' ];
	}
}
