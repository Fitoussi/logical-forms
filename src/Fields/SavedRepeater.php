<?php
/**
 * Read saved Repeater rows independently of the Pro field provider.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply formatting for saved rows when the provider is unavailable.
 */
final class SavedRepeater extends RepeaterField {

	/**
	 * Reject submitted values through this historical reader.
	 *
	 * @param mixed $raw Unused candidate value.
	 *
	 * @return \WP_Error Unavailable provider error.
	 */
	public function normalize_value( $raw ) {
		return new \WP_Error( 'logical_forms_missing_provider', __( 'The required field provider is unavailable.', 'logical-forms' ) );
	}

	/**
	 * Supply no form controls for the historical reader.
	 *
	 * @param mixed $value Unused value.
	 * @param array $attributes Unused input attributes.
	 * @param array $context Unused rendering context.
	 *
	 * @return string Empty markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		return '';
	}
}
