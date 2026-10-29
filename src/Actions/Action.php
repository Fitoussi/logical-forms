<?php
/**
 * Configurable behavior shared by registered form action types.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep provider settings and behavior independent of storage and page routing.
 */
abstract class Action {

	/**
	 * Declare type, label, area, supported events and execution policy.
	 *
	 * @return array Native metadata without executable client configuration.
	 */
	abstract public function definition(): array;

	/**
	 * Declare settings and controls together, using native scalar value types.
	 *
	 * @param array $form Current form context.
	 *
	 * @return array Named control/schema declarations.
	 */
	abstract public function settings_fields( array $form ): array;

	/**
	 * Supply the initial complete settings for this type.
	 *
	 * @return array Native settings.
	 */
	abstract public function defaults(): array;

	/**
	 * Normalize provider-owned content before final schema and behavior validation.
	 *
	 * @param array $settings Candidate settings.
	 * @param array $form Current form context.
	 *
	 * @return array Native canonical settings.
	 */
	public function normalize_settings( array $settings, array $form ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared provider context.
		return $settings;
	}

	/**
	 * Validate settings after shared native schema checks.
	 *
	 * @param array $settings Native settings.
	 * @param array $form Current form context.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	abstract public function validate_settings( array $settings, array $form );

	/**
	 * Prepare a bounded payload without writes, external I/O or output.
	 *
	 * @param array $settings Saved settings.
	 * @param array $entry Newly accepted entry.
	 * @param array $form Accepted form context.
	 *
	 * @return array|\WP_Error Prepared payload.
	 */
	abstract public function prepare( array $settings, array $entry, array $form );

	/**
	 * Identify numeric field references used by these settings.
	 *
	 * @param array $settings Saved settings.
	 *
	 * @return array Referenced field IDs, without executing the action.
	 */
	public function references( array $settings ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Public extension contract.
		return [];
	}
}
