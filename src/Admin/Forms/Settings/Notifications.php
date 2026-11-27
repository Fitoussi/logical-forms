<?php
/**
 * Email notification presentation in the shared action settings editor.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\Admin\SettingControls;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply the built-in screen and notification-specific editor enhancements.
 */
final class Notifications {

	/**
	 * Build a notification list or editor URL.
	 *
	 * @param int        $form_id Form identity.
	 * @param int|string $id Action ID, new, or zero for the list.
	 *
	 * @return string Admin URL.
	 */
	public static function url( int $form_id, $id = 0 ): string {
		return ActionSettings::url( $form_id, 'notifications', $id );
	}

	/**
	 * Configure the built-in action screen.
	 *
	 * @return array Screen metadata.
	 */
	public static function screen(): array {
		return [
			'title'       => __( 'Notifications', 'logical-forms' ),
			'description' => __( 'Send emails after a valid submission. Entry details show their sending status.', 'logical-forms' ),
			'help_links'  => [
				[
					'label' => __( 'Configure notifications', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/form-notifications/',
				],
			],
			'capability'  => 'manage_options',
			'action_type' => 'email',
			'selects'     => [],
			'render'      => [ ActionSettings::class, 'render' ],
			'name_error'  => __( 'Enter a name for this notification.', 'logical-forms' ),
			'labels'      => [
				'add'     => __( 'Add notification', 'logical-forms' ),
				'edit'    => __( 'Edit notification', 'logical-forms' ),
				'back'    => __( 'Back to notifications', 'logical-forms' ),
				'enabled' => __( 'Enable notification', 'logical-forms' ),
				'reload'  => __( 'Reload saved notifications', 'logical-forms' ),
			],
		];
	}

	/**
	 * Load the email editor and existing notification lifecycle script.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		wp_enqueue_editor();
		wp_enqueue_media();
		SettingControls::enqueue();
		Icons::enqueue();
		wp_enqueue_script(
			'logical-forms-notifications',
			LFORMS_URL . 'build/js/notifications.min.js',
			[
				'editor',
				'quicktags',
				'logical-forms-setting-controls',
			],
			(string) filemtime( LFORMS_PATH . 'build/js/notifications.min.js' ),
			true
		);
	}
}
