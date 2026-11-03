<?php
/**
 * Disposable settings metadata provider; loaded only by the QA hook fixture.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

/**
 * Expose presentation metadata without changing core field registrations.
 */
final class LogicalFormsSchemaQaField extends \LogicalForms\Fields\Text {

	/**
	 * Declare one text provider with native and compound settings metadata.
	 *
	 * @return array Test-owned provider declaration.
	 */
	public function definition(): array {
		$field = parent::definition();
		$field['type'] = 'qa_schema';
		$field['label'] = 'Schema QA';
		$field['settings']['label']['description'] = 'Setting explanation <literal>';
		$field['settings']['label']['attributes'] = [
			'placeholder'      => 'QA label placeholder',
			'maxlength'        => 80,
			'class'            => 'qa-setting-label',
			'data-schema-qa'   => 'field "quoted"',
			'aria-description' => 'QA description',
			'id'               => 'forged-id',
			'name'             => 'forged-name',
			'value'            => 'forged-value',
			'data-setting-key' => 'forged-key',
			'onclick'          => 'alert(1)',
			'style'            => 'display:none',
		];
		$field['settings']['choices'] = \LogicalForms\Tests\SettingDeclarations::make( 'choices', [  ] );
		$field['settings']['choices']['description'] = 'Choices explanation';
		$field['settings']['choices']['attributes'] = [
			'class'               => 'qa-choices-mount',
			'data-schema-choices' => 'mount',
			'data-choice-field'   => 'forged',
		];
		$field['settings']['defaults'] = \LogicalForms\Tests\SettingDeclarations::make( 'choice_defaults', [  ] );
		$field['settings']['defaults']['attributes'] = [
			'data-schema-default' => 'selector',
			'title'               => 'QA default',
			'type'                => 'text',
			'name'                => 'forged-default',
		];
		return $field;
	}

}
