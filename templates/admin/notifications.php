<?php
/**
 * Email fields in the shared action settings editor.
 *
 * Included by action-settings.php within ActionSettings::render().
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Filtered notification field declarations and error state.
 * @var array $item Current notification and its saved settings.
 * @var array $form Authorized saved form used by merge tags.
 * @var object $ui Scoped Dashboard UI Controls instance.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\MergeTags;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Admin\SettingEditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$groups       = [
	'recipients' => [
		'title'  => __( 'Recipients', 'logical-forms' ),
		'fields' => [],
	],
	'sender'     => [
		'title'  => __( 'Sender', 'logical-forms' ),
		'fields' => [],
	],
	'content'    => [
		'title'  => __( 'Content', 'logical-forms' ),
		'fields' => [],
	],
	'additional' => [
		'title'  => __( 'Additional settings', 'logical-forms' ),
		'fields' => [],
	],
];
$field_groups = [
	'to'                => 'recipients',
	'cc'                => 'recipients',
	'bcc'               => 'recipients',
	'reply_to'          => 'sender',
	'from_name'         => 'sender',
	'from_email'        => 'sender',
	'subject'           => 'content',
	'message'           => 'content',
	'attachment_fields' => 'content',
];

// Group presentation only; retain every filtered provider control exactly once.
foreach ( $data['fields'] as $key => $field ) {
	$group                              = $field_groups[ $key ] ?? 'additional';
	$groups[ $group ]['fields'][ $key ] = $field;
}

foreach ( $groups as $group => $section ) {
	if ( ! $section['fields'] ) {
		continue;
	}

	echo '<section class="logical-forms-general-section" aria-labelledby="logical-forms-notification-' . esc_attr( $group ) . '"><h2 id="logical-forms-notification-' . esc_attr( $group ) . '">' . esc_html( $section['title'] ) . '</h2><div>';

	foreach ( $section['fields'] as $key => $field ) {
		$args = [
			'id'          => 'logical-forms-notification-' . $key,
			'name'        => 'settings[' . $key . ']',
			'label'       => $field['label'],
			'value'       => $item['settings'][ $key ] ?? $field['default'] ?? '',
			'description' => $field['description'],
			'attributes'  => SettingControls::attributes( $field['attributes'] ),
		];

		if ( 'message' === $key ) {
			echo '<div class="logical-forms-settings-field logical-forms-confirmation-editor"><div class="logical-forms-editor-heading">';
			$editor_label            = $args;
			$editor_label['id']      = 'logical-forms-notification-message';
			$editor_label['tooltip'] = $field['tooltip'] ?? '';
			$ui->label( $editor_label );
			MergeTags::render( $form, 'logical-forms-notification-message', 'email_body' );
			echo '</div>';
			SettingEditor::render(
				$args['value'],
				'logical-forms-notification-message',
				[
					'textarea_name'  => 'settings[message]',
					'textarea_rows'  => 12,
					'editor_height'  => 280,
					'default_editor' => $data['error'] ? 'html' : 'tinymce',
					'media_buttons'  => true,
					'quicktags'      => true,
				],
				$field
			);
			echo '</div>';
		} elseif ( isset( $field_groups[ $key ] ) && 'text' === $field['type'] ) {
			echo '<div class="logical-forms-action-merge-field">';
			SettingControls::render( $ui, $args, $field, [ 'surface' => 'notifications' ] );
			MergeTags::render( $form, $args['id'], 'email_' . $key );
			echo '</div>';
		} else {
			SettingControls::render( $ui, $args, $field, [ 'surface' => 'notifications' ] );
		}
	}

	echo '</div></section>';
}
