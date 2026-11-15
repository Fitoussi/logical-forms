<?php
/**
 * Saved field metadata used to validate edits while its provider is inactive.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep layout and condition dependencies visible to form definition validation.
 */
final class Unavailable extends Field {

	/**
	 * Whether the saved layout gives this field child rows.
	 *
	 * @var bool
	 */
	private bool $container;

	/**
	 * Withhold provider-specific condition operands.
	 *
	 * @var bool
	 */
	protected bool $display_only = true;

	/**
	 * Use saved metadata only.
	 *
	 * @param int   $id Field identity.
	 * @param array $field Saved field configuration.
	 * @param bool  $container Whether the saved field owns child rows.
	 */
	public function __construct( int $id, array $field, bool $container ) {
		parent::__construct( $id, $field );
		$this->container = $container;
	}

	/**
	 * Keep the saved container type in layout validation.
	 *
	 * @return bool Whether the saved field owns child rows.
	 */
	public function supports_children(): bool {
		return $this->container;
	}

	/**
	 * Allow previously validated Repeater membership.
	 *
	 * @return bool Membership is checked against the saved layout.
	 */
	public function supports_repeater(): bool {
		return true;
	}

	/**
	 * Refuse value processing without a provider.
	 *
	 * @param mixed $raw Submitted value.
	 *
	 * @return WP_Error Unavailable provider error.
	 */
	public function normalize_value( $raw ) {
		return new WP_Error( 'logical_forms_missing_provider', __( 'The required field provider is unavailable.', 'logical-forms' ) );
	}

	/**
	 * Report that this instance holds metadata only.
	 *
	 * @param mixed $value Unused value.
	 *
	 * @return bool Always empty.
	 */
	public function is_empty( $value ): bool {
		return true;
	}

	/**
	 * Provide no input markup for this validation-only instance.
	 *
	 * @param mixed $value Unused value.
	 * @param array $attributes Unused input attributes.
	 * @param array $context Unused render context.
	 *
	 * @return string Empty markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		return '';
	}
}
