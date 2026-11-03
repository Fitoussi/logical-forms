<?php
/**
 * External-style field using only the public field extension contract.
 *
 * @package Acme\Reference
 */

namespace Acme\Reference;

use LogicalForms\Fields\Text;
use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Accept case-sensitive references with an instance-specific prefix.
 */
class Reference extends Text {

	/**
	 * Stable external field type.
	 *
	 * @var string
	 */
	protected string $type = 'acme_reference';

	/**
	 * Shared reference icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-reference';

	/**
	 * Return the translated palette title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Reference', 'logical-forms' );
	}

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
	public function get_settings_fields(): array {
		$settings           = parent::get_settings_fields();
		$settings['prefix'] = $this->text_setting(
			[
				'label'   => __( 'Prefix', 'logical-forms' ),
				'tooltip' => __( 'References must begin with this text. Save options before testing a value.', 'logical-forms' ),
				'default' => 'CASE-',
				'rules'   => [
					'required'   => true,
					'max_length' => 32,
				],
			]
		);
		return $settings;
	}

	/**
	 * Validate against this instance's saved configuration.
	 *
	 * @param string $value Normalized value.
	 * @param array  $form  Form context.
	 *
	 * @return true|\WP_Error Value outcome.
	 */
	public function validate( $value, array $form ) {
		$result = parent::validate( $value, $form );

		if ( is_wp_error( $result ) || '' === $value ) {
			return $result;
		}

		return 0 === strpos( $value, $this->get_setting( 'prefix' ) ) ? true : new \WP_Error( 'acme_reference_prefix', __( 'Enter a reference beginning with the configured prefix.', 'logical-forms' ) );
	}
}
