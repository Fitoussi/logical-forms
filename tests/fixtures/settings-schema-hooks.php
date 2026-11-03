<?php
/**
 * Temporary local-only schema hooks; copy to mu-plugins for browser acceptance.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Limit action metadata changes to the ledgered disposable form.
 */
final class LogicalFormsSchemaQaHooks {

	/**
	 * Register the isolated field after the plugin autoloader is available.
	 *
	 * @param object $registry Current field registry.
	 *
	 * @return void
	 */
	public static function register( $registry ): void {
		if ( ! is_readable( LFORMS_PATH . '.cache/choices/fixtures.json' ) ) {
			return;
		}

		require_once LFORMS_PATH . 'tests/fixtures/settings-schema-field.php';
		$registry->register( new LogicalFormsSchemaQaField() );
	}

	/**
	 * Exercise text/select/editor metadata through actual registry filters.
	 *
	 * @param array $fields Current provider declarations.
	 * @param string $type Provider type.
	 * @param array $form Current form.
	 *
	 * @return array Fixture-only declarations.
	 */
	public static function fields( array $fields, string $type, array $form ): array {
		$path = LFORMS_PATH . '.cache/choices/fixtures.json';
		$fixture = is_readable( $path ) ? json_decode( file_get_contents( $path ), true ) : [];

		if ( ( $fixture['form_id'] ?? 0 ) !== ( $form['id'] ?? 0 ) || ! $form['id'] ) {
			return $fields;
		}

		$key = 'email' === $type ? 'subject' : 'url';
		$fields[ $key ]['description'] = 'Action explanation <literal>';
		$fields[ $key ]['attributes'] = [
			'class'          => 'qa-action-setting',
			'placeholder'    => 'QA action placeholder',
			'maxlength'      => 160,
			'data-schema-qa' => $type,
			'id'             => 'forged-action',
			'name'           => 'forged-action-name',
			'onclick'        => 'alert(1)',
		];
		$fields['message']['description'] = 'Editor explanation <literal>';
		$fields['message']['attributes'] = [
			'rows'               => 7,
			'class'              => 'qa-action-editor',
			'data-schema-editor' => $type,
			'name'               => 'forged-message',
			'id'                 => 'forged-editor',
			'style'              => 'display:none',
		];
		return $fields;
	}

}

add_action( 'logical_forms_register_fields', [ 'LogicalFormsSchemaQaHooks', 'register' ] );
add_filter( 'logical_forms_action_settings_fields', [ 'LogicalFormsSchemaQaHooks', 'fields' ], 10, 3 );
