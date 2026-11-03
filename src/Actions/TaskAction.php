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
