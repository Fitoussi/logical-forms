<?php
/**
 * Local-only extension acceptance; copy this file to mu-plugins temporarily.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply named control and rule callbacks without embedding code in declarations.
 */
final class LogicalFormsExtensionQa {

	/**
	 * Exercise the ready extension contract in the disposable fixture.
	 */
	public static function ready(): bool {
		return defined( 'LFORMS_PATH' ) && is_readable( LFORMS_PATH . '.cache/choices/fixtures.json' );
	}

	/**
	 * Exercise the controls extension contract in the disposable fixture.
	 */
	public static function controls(): void {
		if ( ! self::ready() ) {
			return;
		}

		\LogicalForms\Admin\SettingControls::register( 'qa_settings', [ self::class, 'render' ], [ self::class, 'submitted' ] );
		\LogicalForms\Settings\Schema::register_rule( 'qa_country', [ self::class, 'rule_declaration' ], [ self::class, 'rule_value' ] );
	}

	/**
	 * Exercise the render extension contract in the disposable fixture.
	 */
	public static function render( array $args, array $option, array $context ): string {
		$args['value'] = is_array( $args['value'] ) ? wp_json_encode( $args['value'] ) : $args['value'];
		$args['attributes']['data-qa-provider'] = $option['provider']['name'];
		ob_start();
		$context['ui']->textarea( $args );
		return ob_get_clean();
	}

	/**
	 * Exercise the submitted extension contract in the disposable fixture.
	 */
	public static function submitted( $raw, array $option ) {
		if ( ! is_string( $raw ) ) {
			return new WP_Error( 'qa_input', 'Expected a string transport value.' );
		}

		if ( 'object' === $option['value_type'] ) {
			return json_decode( $raw, true, 16, JSON_THROW_ON_ERROR );
		}

		return trim( $raw );
	}

	/**
	 * Exercise the rule declaration extension contract in the disposable fixture.
	 */
	public static function rule_declaration( $arguments, array $option ) {
		return is_string( $arguments ) && 'object' === $option['value_type'] ? true : new WP_Error( 'qa_rule', 'Invalid country rule declaration.' );
	}

	/**
	 * Exercise the rule value extension contract in the disposable fixture.
	 */
	public static function rule_value( $value, $arguments, array $option ) {
		return ( $value['country'] ?? null ) === $arguments ? true : new WP_Error( 'qa_country', 'Choose the configured country.' );
	}

	/**
	 * Exercise the fields extension contract in the disposable fixture.
	 */
	public static function fields( $registry ): void {
		if ( self::ready() ) {
			require_once LFORMS_PATH . 'tests/fixtures/settings-extension-providers.php';
			$registry->register( new LogicalFormsExtensionQaField() );
		}
	}

	/**
	 * Exercise the actions extension contract in the disposable fixture.
	 */
	public static function actions( $registry ): void {
		if ( self::ready() ) {
			$registry->register( new LogicalFormsExtensionQaAction() );
		}
	}

	/**
	 * Exercise the declarations extension contract in the disposable fixture.
	 */
	public static function declarations( array $fields, string $type, array $form ): array {
		if ( ! self::ready() ) {
			return $fields;
		}

		$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );

		if ( 'email' === $type && ( $form['id'] ?? 0 ) === $fixture['form_id'] ) {
			$fields['subject']['type'] = 'qa_settings';
			$fields['subject']['provider'] = [ 'name' => 'qa extension' ];
			$fields['subject']['description'] = 'Custom control in the real Email editor.';
		}

		return $fields;
	}

	/**
	 * Exercise the assets extension contract in the disposable fixture.
	 */
	public static function assets(): void {
		if ( self::ready() ) {
			\LogicalForms\Admin\SettingControls::enqueue();
			wp_enqueue_script( 'logical-forms-qa-settings', LFORMS_URL . 'tests/fixtures/settings-extension.js', [ 'logical-forms-setting-controls' ], '1', true );
		}
	}
}

add_action( 'logical_forms_register_setting_controls', [ LogicalFormsExtensionQa::class, 'controls' ] );
add_action( 'logical_forms_register_fields', [ LogicalFormsExtensionQa::class, 'fields' ] );
add_action( 'logical_forms_register_actions', [ LogicalFormsExtensionQa::class, 'actions' ] );
add_filter( 'logical_forms_action_settings_fields', [ LogicalFormsExtensionQa::class, 'declarations' ], 10, 3 );
add_action( 'admin_enqueue_scripts', [ LogicalFormsExtensionQa::class, 'assets' ] );
