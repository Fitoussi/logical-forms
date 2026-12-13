<?php
/**
 * Site-wide validation messages tab.
 *
 * @package LogicalForms\Admin\Settings
 */

namespace LogicalForms\Admin\Settings;

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load, save and render the selected Messages category.
 */
final class MessagesTab {

	/**
	 * Load global message preferences through the existing native Settings flow.
	 *
	 * @param array $route Trusted registered sidebar route.
	 *
	 * @return array|\WP_Error Section messages and held version.
	 */
	public static function load( array $route ) {
		Page::enqueue();
		$settings = Messages::settings();

		if ( ! is_wp_error( $settings ) ) {
			$settings['values'] = array_intersect_key( $settings['values'], Messages::group_fields( $route['tabs'][1] ) );
		}

		return $settings;
	}

	/**
	 * Save authorized message edits after the dashboard verifies the route nonce.
	 *
	 * @param array $input   Unslashed message settings.
	 * @param array $context Trusted route and held version.
	 *
	 * @return true|\WP_Error Save outcome.
	 */
	public static function save( array $input, array $context ) {
		$fields = Messages::group_fields( $context['tabs'][1] );

		if ( ! $fields || array_diff_key( $input, $fields ) || array_diff_key( $fields, $input ) ) {
			return new \WP_Error( 'logical_forms_messages_settings', __( 'The message settings request was incomplete or contained another section. Nothing was saved.', 'logical-forms' ) );
		}

		$current = Messages::settings();

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		return Messages::save( array_replace( $current['values'], $input ), $context['version'] );
	}

	/**
	 * Render grouped plain-text messages without a new editor or nested form.
	 *
	 * @param array    $view Shared Settings state.
	 * @param Controls $ui Shared native controls.
	 *
	 * @return void
	 */
	public static function render( array $view, Controls $ui ): void {
		$group = '';
		$title = Messages::groups()[ $view['route']['tabs'][1] ];
		echo '<section class="logical-forms-plugin-settings logical-forms-messages-settings" aria-label="' . esc_attr__( 'Messages', 'logical-forms' ) . '">';
		echo '<h2 class="logical-forms-plugin-title">' . esc_html( $title ) . '</h2>';
		echo '<p>' . esc_html__( 'Set validation messages for every form on this site. Leave blank to use the translated default. A field’s custom message takes priority.', 'logical-forms' ) . '</p>';
		echo '<div class="logical-forms-plugin-sections">';

		foreach ( Messages::group_fields( $view['route']['tabs'][1] ) as $key => $field ) {
			if ( $group !== $field['group'] ) {
				if ( '' !== $group ) {
					echo '</div></section>';
				}

				$group         = $field['group'];
				$group_id      = $ui->id( 'message-group-' . $key );
				$heading_class = 'file-upload' === $field['section'] ? 'screen-reader-text' : '';
				echo '<section class="logical-forms-plugin-section" aria-labelledby="' . esc_attr( $group_id ) . '"><h3 class="' . esc_attr( $heading_class ) . '" id="' . esc_attr( $group_id ) . '">' . esc_html( $group ) . '</h3><div>';
			}

			$ui->input(
				[
					'id'          => $ui->id( 'message-' . $key ),
					'name'        => 'settings[' . $key . ']',
					'label'       => $field['label'],
					'value'       => $view['values'][ $key ] ?? '',
					'error'       => $view['errors'][ $key ] ?? '',
					'attributes'  => [ 'placeholder' => $field['example'] ],
					/* translators: %s: Supported literal placeholders, for example {min}. */
					'description' => $field['tokens'] ? sprintf( __( 'Available placeholders: %s', 'logical-forms' ), $field['tokens'] ) : '',
				]
			);
		}

		if ( '' !== $group ) {
			echo '</div></section>';
		}

		echo '</div></section>';
	}
}
