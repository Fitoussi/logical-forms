<?php
/**
 * Flat form-owned Notifications list and native editor.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Forms\Settings\Notifications;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Admin\Forms\Header as FormHeader;
use LogicalForms\Admin\MergeTags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form    = $data['form'];
$item    = $data['item'];
$command = $item['id'] ? 'update' : 'add';
?>
<div class="logical-forms-general logical-forms-notifications" data-notification-receipt="<?php echo esc_attr( wp_json_encode( $data['receipt'] ?? [] ) ); ?>">
<?php if ( $data['editing'] ) : ?>
<form method="post" action="<?php echo esc_url( Notifications::url( $form['id'], $item['id'] ? $item['id'] : 'new' ) ); ?>" data-notification-settings data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-action-id="<?php echo esc_attr( (string) $item['id'] ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $data['error'] ? 'true' : 'false'; ?>" data-strings="
	<?php
	echo esc_attr(
		wp_json_encode(
			[
				'saved'   => __( 'Changes saved', 'logical-forms' ),
				'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
				'saving'  => __( 'Saving…', 'logical-forms' ),
			]
		)
	);
	?>
">
<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>"><input type="hidden" name="action_id" value="<?php echo esc_attr( (string) $item['id'] ); ?>"><input type="hidden" name="version" value="<?php echo esc_attr( (string) $data['held_version'] ); ?>"><input type="hidden" name="command" value="<?php echo esc_attr( $command ); ?>">
	<?php wp_nonce_field( 'lforms_notification:' . $form['id'] . ':' . $item['id'] . ':' . $command, 'nonce', false ); ?>
<?php endif; ?>
<?php
FormHeader::render(
	$form,
	'settings',
	static function () use ( $data, $form ): void {
		echo '<div class="logical-forms-general-actions">';

		if ( $data['editing'] ) {
			FormHeader::save_status( $data['saved'], (bool) $data['error'] );
		}

		FormHeader::publishing_actions( $form );

		if ( $data['editing'] ) {
			FormHeader::save_button();
		} else {
			echo '<a class="logical-forms-general-save" href="' . esc_url( Notifications::url( $form['id'], 'new' ) ) . '" data-notification-add><span aria-hidden="true">+</span> ' . esc_html__( 'Add notification', 'logical-forms' ) . '</a>';
		}

		echo '</div>';
	},
	'notifications'
);
?>
<div class="logical-forms-general-layout">
		<?php FormSettings::sidebar( $form['id'], 'notifications' ); ?>
<div class="logical-forms-general-main">
<?php
$heading = [
	'title'       => $data['editing'] ? ( $item['id'] ? __( 'Edit notification', 'logical-forms' ) : __( 'Add notification', 'logical-forms' ) ) : __( 'Notifications', 'logical-forms' ),
	'description' => __( 'Send emails after a valid submission. Entry details show their sending status.', 'logical-forms' ),
];

if ( $data['editing'] ) {
	$heading['actions'] = static function () use ( $ui, $item ): void {
		$ui->toggle(
			[
				'name'            => 'enabled',
				'id'              => 'logical-forms-notification-enabled',
				'unchecked_value' => null,
				'label'           => __( 'Enable notification', 'logical-forms' ),
				'value'           => '1',
				'checked'         => $item['enabled'],
			]
		);
	};
}

require __DIR__ . '/form-settings-heading.php';

if ( $data['error'] ) {
	$ui->notice( $data['error']->get_error_message(), 'error' );
	echo '<p><a href="' . esc_url( Notifications::url( $form['id'], $item['id'] ? $item['id'] : null ) ) . '">' . esc_html__( 'Reload saved notifications', 'logical-forms' ) . '</a></p>';
}

do_action( 'logical_forms_action_page_before', 'notifications', $form, $ui );

if ( $data['editing'] ) {
	echo '<div class="logical-forms-general-sections logical-forms-action-settings"><section class="logical-forms-general-section" aria-labelledby="logical-forms-notification-details"><h2 id="logical-forms-notification-details">' . esc_html__( 'Details', 'logical-forms' ) . '</h2><div>';
	$ui->input(
		[
			'name'  => 'name',
			'id'    => 'logical-forms-notification-name',
			'label' => __( 'Name', 'logical-forms' ),
			'value' => $item['name'],
		]
	);
	echo '</div></section>';

	$fields = \LogicalForms\Loader::actions()->type_fields( $form['id'], 'email' );

	if ( is_wp_error( $fields ) ) {
		$ui->notice( $fields->get_error_message(), 'error' );
		$fields = [];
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
		'to_source'      => 'recipients',
		'to_emails'      => 'recipients',
		'to_field_id'    => 'recipients',
		'cc'             => 'recipients',
		'bcc'            => 'recipients',
		'from_name'      => 'sender',
		'from_email'     => 'sender',
		'reply_source'   => 'sender',
		'reply_email'    => 'sender',
		'reply_field_id' => 'sender',
		'subject'        => 'content',
		'message'        => 'content',
	];

	// Group presentation only; retain every filtered provider control exactly once.
	foreach ( $fields as $key => $field ) {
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
				'attributes'  => \LogicalForms\Admin\SettingControls::attributes( $field['attributes'] ),
			];

			if ( 'message' === $key ) {
				echo '<div class="logical-forms-settings-field logical-forms-confirmation-editor"><div class="logical-forms-editor-heading">';
				$editor_label            = $args;
				$editor_label['id']      = 'logical-forms-notification-message';
				$editor_label['tooltip'] = $field['tooltip'] ?? '';
				$ui->label( $editor_label );
				MergeTags::render( $form, 'logical-forms-notification-message', 'email_body' );
				echo '</div>';
				\LogicalForms\Admin\SettingEditor::render(
					$item['settings'][ $key ],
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
			} elseif ( 'subject' === $key ) {
				echo '<div class="logical-forms-action-merge-field">';
				\LogicalForms\Admin\SettingControls::render( $ui, $args, $field, [ 'surface' => 'notifications' ] );
				MergeTags::render( $form, 'logical-forms-notification-subject', 'email_subject' );
				echo '</div>';
			} else {
				\LogicalForms\Admin\SettingControls::render( $ui, $args, $field, [ 'surface' => 'notifications' ] );
			}
		}

		echo '</div></section>';
	}

	echo '</div>';
	\LogicalForms\Admin\ConditionsEditor::render_action( $form, $item );
	echo '<input type="hidden" name="complete" value="1"><p class="logical-forms-action-footer"><a href="' . esc_url( Notifications::url( $form['id'] ) ) . '">' . esc_html__( 'Back to notifications', 'logical-forms' ) . '</a></p>';
} else {
	if ( ! $form['definition']['actions']['order']['notifications'] ) {
		echo '<p>' . esc_html__( 'No notifications yet. Add one to email an administrator or send a receipt to the visitor.', 'logical-forms' ) . '</p>';
	}

	\LogicalForms\Admin\Forms\Settings\ActionList::render( $form, 'notifications' );
}

if ( ! $data['editing'] ) {
	echo '<p class="logical-forms-action-footer"><a href="' . esc_url( \LogicalForms\Admin\Settings\EmailTab::url() ) . '">' . esc_html__( 'Manage site-wide email sending settings', 'logical-forms' ) . '</a></p>';
}

do_action( 'logical_forms_action_page_after', 'notifications', $form, $ui );
?>
</div></div>
<?php
if ( $data['editing'] ) :
	?>
	</form><?php endif; ?>
</div>
