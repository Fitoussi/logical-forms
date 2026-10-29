<?php
/**
 * External-style field using only the public field extension contract.
 *
 * @package Acme\Reference
 */

namespace Acme\Reference;

use LogicalForms\Fields\FieldOptions;
use LogicalForms\Fields\TextField;
use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Accept case-sensitive references with an instance-specific prefix.
 */
class ReferenceField extends TextField {

	/**
	 * Register this bundled provider through a named WordPress action callback.
	 *
	 * @param Registry $registry Public field provider registry.
	 *
	 * @return void
	 */
	public static function register( Registry $registry ): void {
		$registry->register( new self() );
	}

	/**
	 * Add a standard text option beside its value behavior.
	 *
	 * @return array Field declaration.
	 */
	public function definition(): array {
		$definition                       = parent::definition();
		$definition['type']               = 'acme_reference';
		$definition['label']              = __( 'Reference', 'logical-forms' );
		$definition['settings']['label']  = FieldOptions::label( __( 'Reference', 'logical-forms' ) );
		$definition['settings']['prefix'] = FieldOptions::text(
			[
				'label'   => __( 'Prefix', 'logical-forms' ),
				'help'    => __( 'References must begin with this text. Save options before testing a value.', 'logical-forms' ),
				'default' => 'CASE-',
				'rules'   => [
					'required'   => true,
					'max_length' => 32,
				],
			]
		);
		return $definition;
	}

	/**
	 * Validate against this instance's saved configuration.
	 *
	 * @param string $value Normalized answer.
	 * @param array  $field Prepared field instance.
	 * @param array  $form  Form context.
	 *
	 * @return true|\WP_Error Value outcome.
	 */
	public function validate( $value, array $field, array $form ) {
		$result = parent::validate( $value, $field, $form );

		if ( is_wp_error( $result ) || '' === $value ) {
			return $result;
		}

		return 0 === strpos( $value, $field['settings']['prefix'] ) ? true : new \WP_Error( 'acme_reference_prefix', __( 'Enter a reference beginning with the configured prefix.', 'logical-forms' ) );
	}
}
