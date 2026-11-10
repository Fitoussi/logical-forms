<?php
/**
 * Opt-in external response provider example; core does not load this file.
 *
 * @package Acme\Forms
 */

namespace Acme\Forms;

use LogicalForms\Actions\ResponseAction;
use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Demonstrate the supported provider contract without email or network work.
 */
final class ExampleResponse extends ResponseAction {

	/**
	 * Registered type identity.
	 *
	 * @var string
	 */
	protected string $type = 'acme_receipt';

	/**
	 * Type title independent of configured names.
	 *
	 * @var string
	 */
	protected string $title = 'Acme receipt';

	/**
	 * Dedicated settings area.
	 *
	 * @var string
	 */
	protected string $area = 'confirmations';

	/**
	 * Keep custom settings beside behavior.
	 *
	 * @param array $form Accepted/candidate form.
	 *
	 * @return array Native declaration.
	 */
	public function settings_fields( array $form ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared extension context.
		return [
			'message' => [
				'label'      => 'Receipt text',
				'type'       => 'textarea',
				'value_type' => 'string',
			],
		];
	}

	/**
	 * Supply complete native defaults.
	 *
	 * @return array Initial settings.
	 */
	public function defaults(): array {
		return [
			'message' => 'Your request was received.',
		];
	}

	/**
	 * Apply provider rules in addition to shared schema validation.
	 *
	 * @param array $settings Native configuration.
	 * @param array $form Form context.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public function validate_settings( array $settings, array $form ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared extension context.
		return count( $settings ) === 1 && is_string( $settings['message'] ?? null ) && '' !== trim( $settings['message'] ) ? true : Storage::error( 'acme_receipt_settings', 'Enter receipt text.', 400 );
	}

	/**
	 * Prepare data without writes, output or external calls.
	 *
	 * @param array $entry Newly accepted entry.
	 * @param array $form Accepted form.
	 *
	 * @return array Response payload.
	 */
	public function prepare( array $entry, array $form ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Entry/form context available to extensions.
		return [
			'type'    => 'message',
			'format'  => 'text',
			'message' => $this->get_setting( 'message' ),
		];
	}
}
