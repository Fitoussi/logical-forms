<?php
/**
 * Disposable providers for settings extensibility acceptance.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

final class LogicalFormsExtensionQaField extends \LogicalForms\Fields\Text {

	/**
	 * Exercise the definition extension contract in the disposable fixture.
	 */
	public function definition(): array {
		$field = parent::definition();
		$field['type'] = 'qa_extension';
		$field['label'] = 'Settings extension QA';
		$field['settings']['location'] = \LogicalForms\Tests\SettingDeclarations::make( 'text', [
			[
				'type'       => 'qa_settings',
				'value_type' => 'object',
				'label'      => 'Location settings',
				'default'    => [
					'country' => 'US',
					'limit'   => 3
				],
				'provider'   => [
					'name'    => 'qa extension',
					'options' => [ 'native' => true ]
				],
				'rules'      => [ 'qa_country' => 'US' ],
			],
		] );
		return $field;
	}

	/**
	 * Exercise the normalize settings extension contract in the disposable fixture.
	 */
	public function normalize_settings( array $settings ): array {
		if ( is_string( $settings['location']['country'] ?? null ) ) {
			$settings['location']['country'] = strtoupper( trim( $settings['location']['country'] ) );
		}

		return $settings;
	}

	/**
	 * Exercise the validate settings extension contract in the disposable fixture.
	 */
	public function validate_settings( array $settings ) {
		if ( ! is_int( $settings['location']['limit'] ?? null ) || $settings['location']['limit'] < 1 || $settings['location']['limit'] > 8 ) {
			return new WP_Error( 'qa_limit', 'Choose a limit from 1 to 8.', [ 'fields' => [ 'location' => 'Choose a limit from 1 to 8.' ] ] );
		}

		return true;
	}
}

final class LogicalFormsExtensionQaAction extends \LogicalForms\Actions\TaskAction {

	/**
	 * Registered type identity.
	 *
	 * @var string
	 */
	protected string $type = 'qa_settings_task';

	/**
	 * Type title independent of configured names.
	 *
	 * @var string
	 */
	protected string $title = 'Settings test task';

	/**
	 * Dedicated settings area.
	 *
	 * @var string
	 */
	protected string $area = 'integrations';

	/**
	 * Exercise the settings fields extension contract in the disposable fixture.
	 */
	public function settings_fields( array $form ): array {
		return [ 'location' => ( new LogicalFormsExtensionQaField() )->definition()['settings']['location'] ];
	}

	/**
	 * Exercise the defaults extension contract in the disposable fixture.
	 */
	public function defaults(): array {
		return [
			'location' => [
				'country' => 'US',
				'limit'   => 3
			]
		];
	}

	/**
	 * Exercise the normalize settings extension contract in the disposable fixture.
	 */
	public function normalize_settings( array $settings, array $form ): array {
		return ( new LogicalFormsExtensionQaField() )->normalize_settings( $settings );
	}

	/**
	 * Exercise the validate settings extension contract in the disposable fixture.
	 */
	public function validate_settings( array $settings, array $form ) {
		return ( new LogicalFormsExtensionQaField() )->validate_settings( $settings );
	}

	/**
	 * Exercise the prepare extension contract in the disposable fixture.
	 */
	public function prepare( array $entry, array $form ) {
		return $this->get_settings();
	}

	/**
	 * Exercise the validate payload extension contract in the disposable fixture.
	 */
	public function validate_payload( array $payload ) {
		return true;
	}

	/**
	 * Exercise the execute extension contract in the disposable fixture.
	 */
	public function execute( array $payload, array $context ) {
		throw new RuntimeException( 'Settings-only fixture must never execute.' );
	}
}
