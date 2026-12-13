<?php
/**
 * Confirmation presentation in the shared action settings editor.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\Admin\SettingControls;
use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply the built-in screen and mode-specific settings.
 */
final class Confirmations {

	/**
	 * Build a confirmation list or editor URL.
	 *
	 * @param int        $form_id Form identity.
	 * @param int|string $id Action ID, new, or zero for the list.
	 *
	 * @return string Admin URL.
	 */
	public static function url( int $form_id, $id = 0 ): string {
		return ActionSettings::url( $form_id, 'confirmations', $id );
	}

	/**
	 * Configure the built-in action screen.
	 *
	 * @return array Screen metadata.
	 */
	public static function screen(): array {
		return [
			'title'       => __( 'Confirmations', 'logical-forms' ),
			'description' => __( 'Choose what visitors see after a successful submission.', 'logical-forms' ),
			'help_links'  => [
				[
					'label' => __( 'Configure confirmations', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/form-confirmations/',
				],
			],
			'capability'  => 'manage_options',
			'action_type' => 'confirmation',
			'selects'     => [],
			'render'      => [ ActionSettings::class, 'render' ],
			'name_error'  => __( 'Enter a name for this confirmation.', 'logical-forms' ),
			'labels'      => [
				'add'     => __( 'Add confirmation', 'logical-forms' ),
				'edit'    => __( 'Edit confirmation', 'logical-forms' ),
				'back'    => __( 'Back to confirmations', 'logical-forms' ),
				'enabled' => __( 'Enable confirmation', 'logical-forms' ),
				'reload'  => __( 'Reload saved confirmations', 'logical-forms' ),
			],
		];
	}

	/**
	 * Keep only the selected response mode and any submitted add-on settings.
	 *
	 * @param array $settings Unslashed settings from the editor.
	 *
	 * @return array|\WP_Error Settings for the selected mode or a validation error.
	 */
	public static function submitted_settings( array $settings ) {
		$required = [
			'message'  => [ 'mode', 'format', 'message' ],
			'page'     => [ 'mode', 'page_id' ],
			'redirect' => [ 'mode', 'url' ],
		];
		$mode     = $settings['mode'] ?? '';
		$keys     = is_string( $mode ) ? ( $required[ $mode ] ?? [] ) : [];

		if ( ! $keys || array_diff( $keys, array_keys( $settings ) ) ) {
			return Schema::error( __( 'Check the confirmation settings.', 'logical-forms' ) );
		}

		if ( 'message' === $mode ) {
			$keys[] = 'appearance';
		} else {
			$keys[] = 'query_parameters';
		}

		$core_keys = [
			'mode',
			'format',
			'appearance',
			'message',
			'page_id',
			'url',
			'query_parameters',
		];

		foreach ( array_diff( $core_keys, $keys ) as $key ) {
			unset( $settings[ $key ] );
		}

		return $settings;
	}

	/**
	 * Load the response editor and confirmation lifecycle script.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		wp_enqueue_editor();
		wp_enqueue_media();
		SettingControls::enqueue();
		wp_enqueue_script(
			'logical-forms-confirmations',
			LFORMS_URL . 'build/js/confirmations.min.js',
			[
				'editor',
				'quicktags',
				'logical-forms-setting-controls',
			],
			(string) filemtime( LFORMS_PATH . 'build/js/confirmations.min.js' ),
			true
		);
	}
}
