<?php
/**
 * Task provider contract for prepared, versioned action payloads.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Execute external effects only after the runner records execution beginning.
 */
abstract class TaskAction extends Action {

	/**
	 * Task policy, independent of Email's dispatch preference.
	 *
	 * @var string
	 */
	protected string $execution = 'background';

	/**
	 * Frozen payload format understood by this task handler.
	 *
	 * @var int
	 */
	protected int $payload_version = 1;

	/**
	 * Allow an administrator to retry an uncertain outcome after acknowledgement.
	 *
	 * @var bool
	 */
	protected bool $retry_uncertain = false;

	/**
	 * Add payload version to the derived task declaration.
	 *
	 * @return array Native task metadata.
	 */
	public function definition(): array {
		$definition                    = parent::definition();
		$definition['payload_version'] = $this->payload_version;
		return $definition;
	}

	/**
	 * Check whether the provider can retry a retained run.
	 *
	 * @param array $run Public run metadata.
	 *
	 * @return bool Whether the run is retryable.
	 */
	final public function can_retry( array $run ): bool {
		$status = $run['status'];

		return $this->type === $run['type']
			&& $this->payload_version === $run['payload_version']
			&& $run['payload_available']
			&& ! $run['cancel_requested']
			&& ( 'failed' === $status || 'blocked' === $status || ( $this->retry_uncertain && 'unknown' === $status ) );
	}

	/**
	 * Check whether retrying a known failure requires acknowledgement.
	 *
	 * @param array $run Public run metadata.
	 *
	 * @return bool Whether the earlier attempt may have taken effect.
	 */
	public function retry_requires_acknowledgement( array $run ): bool {
		return ! empty( $run['execution_started_at'] );
	}

	/**
	 * Validate configuration for the task planner's form projection.
	 *
	 * @param array $form Accepted form projection.
	 *
	 * @return true|\WP_Error Whether this task can be prepared.
	 */
	public function validate_task( array $form ) {
		return $this->validate( $form );
	}

	/**
	 * Prepare a task with the verified trigger and planner context.
	 *
	 * @param array $entry Accepted entry.
	 * @param array $form Saved configuration.
	 * @param array $trigger Internal trigger identity and reason.
	 * @param array $context Verified action context.
	 *
	 * @return array|\WP_Error Prepared task data or failure.
	 */
	public function prepare_task( array $entry, array $form, array $trigger, array $context ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Existing providers only need the entry and form.
		return $this->prepare( $entry, $form );
	}

	/**
	 * Validate a filtered payload against the task being planned.
	 *
	 * @param array $payload Filtered payload.
	 * @param array $entry Accepted entry.
	 * @param array $form Accepted form projection.
	 *
	 * @return true|\WP_Error Payload result.
	 */
	public function validate_prepared_payload( array $payload, array $entry, array $form ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Standalone validation is sufficient for existing task types.
		return $this->validate_payload( $payload );
	}

	/**
	 * Validate frozen data independently of current form settings before execution.
	 *
	 * @param array $payload Frozen prepared data.
	 *
	 * @return true|\WP_Error Payload result.
	 */
	abstract public function validate_payload( array $payload );

	/**
	 * Execute one claimed attempt, without holding database locks.
	 *
	 * @param array $payload Validated frozen data.
	 * @param array $context Trusted run and attempt identities.
	 *
	 * @return array|\WP_Error Outcome with status sent/failed and a safe code.
	 */
	abstract public function execute( array $payload, array $context );
}
