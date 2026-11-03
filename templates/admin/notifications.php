<?php
/**
 * Flat form-owned Notifications list and native editor.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Notifications;
use LogicalForms\Admin\FormSettings;
use LogicalForms\Admin\Confirmations;
use LogicalForms\Admin\FormHeader;
use LogicalForms\Admin\MergeTags;
use LogicalForms\Frontend\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form    = $data['form'];
$item    = $data['item'];
$command = $item['id'] ? 'update' : 'add';
?>
<div class="lforms-general lforms-notifications" data-notification-receipt="<?php echo esc_attr( wp_json_encode( $data['receipt'] ?? [] ) ); ?>">
<?php if ( $data['editing'] ) : ?>
<form method="post" action="<?php echo esc_url( Notifications::url( $form['id'], $item['id'] ? $item['id'] : 'new' ) ); ?>" data-notification-settings data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-action-id="<?php echo esc_attr( (string) $item['id'] ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $data['error'] ? 'true' : 'false'; ?>" data-strings="
	<?php
	echo esc_attr(
		wp_json_encode(
			[
				'saved'   => __( 'All changes saved', 'logical-forms' ),
				'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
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
		echo '<div class="lforms-general-actions">';

		if ( $data['editing'] ) {
			echo '<span data-general-save-state role="status" aria-live="polite">' . esc_html( $data['error'] ? __( 'Unsaved changes', 'logical-forms' ) : __( 'All changes saved', 'logical-forms' ) ) . '</span>';
		}

		echo '<a href="' . esc_url( Controller::preview_url( $form['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview form', 'logical-forms' ) . '</a>';

		if ( $data['editing'] ) {
			echo '<button class="lforms-general-save" type="submit">' . esc_html__( 'Save changes', 'logical-forms' ) . '</button>';
		} else {
			echo '<a class="lforms-general-save" href="' . esc_url( Notifications::url( $form['id'], 'new' ) ) . '" data-notification-add><span aria-hidden="true">+</span> ' . esc_html__( 'Add notification', 'logical-forms' ) . '</a>';
		}

		echo '</div>';
	}
);
?>
<div class="lforms-general-layout">
		<?php FormSettings::sidebar( $form['id'], 'notifications' ); ?>
<div class="lforms-general-main">
<div class="lforms-action-heading<?php echo $data['editing'] ? ' is-editing' : ''; ?>"><h1><?php echo esc_html( $data['editing'] ? ( $item['id'] ? __( 'Edit notification', 'logical-forms' ) : __( 'Add notification', 'logical-forms' ) ) : __( 'Notifications', 'logical-forms' ) ); ?></h1>
<?php if ( $data['editing'] ) { ?>
<div class="lforms-action-heading-toggle">
	<?php
	$ui->toggle(
		[
			'name'            => 'enabled',
			'id'              => 'lforms-notification-enabled',
			'unchecked_value' => null,
			'label'           => __( 'Enable notification', 'logical-forms' ),
			'value'           => '1',
			'checked'         => $item['enabled'],
		]
	);
	?>
											</div>
<?php } ?></div>
<p class="lforms-general-description"><?php esc_html_e( 'Send emails after a valid submission. Entry details show their sending status.', 'logical-forms' ); ?></p>
<?php
if ( $data['error'] ) {
	$ui->notice( $data['error']->get_error_message(), 'error' );
	echo '<p><a href="' . esc_url( Notifications::url( $form['id'], $item['id'] ? $item['id'] : null ) ) . '">' . esc_html__( 'Reload saved notifications', 'logical-forms' ) . '</a></p>';
}

if ( $data['saved'] ) {
	$ui->notice( __( 'Notification saved.', 'logical-forms' ) );
}

do_action( 'logical_forms_action_page_before', 'notifications', $form, $ui );

if ( $data['editing'] ) {
	$ui->input(
		[
			'name'  => 'name',
			'id'    => 'lforms-notification-name',
			'label' => __( 'Name', 'logical-forms' ),
			'value' => $item['name'],
		]
	);

	$fields = \LogicalForms\Loader::actions()->type_fields( $form['id'], 'email' );

	if ( is_wp_error( $fields ) ) {
		$ui->notice( $fields->get_error_message(), 'error' );
		$fields = [];
	}

	foreach ( $fields as $key => $field ) {
		if ( 'cc' === $key ) {
			echo '<details class="lforms-general-advanced"><summary>' . esc_html__( 'Advanced', 'logical-forms' ) . '<span aria-hidden="true">›</span></summary>';
		}

		$args = [
			'id'          => 'lforms-notification-' . $key,
			'name'        => 'settings[' . $key . ']',
			'label'       => $field['label'],
			'value'       => $item['settings'][ $key ] ?? $field['default'] ?? '',
			'description' => $field['description'],
			'attributes'  => \LogicalForms\Admin\SettingControls::attributes( $field['attributes'] ),
		];

		if ( 'message' === $key ) {
			echo '<div class="lforms-settings-field lforms-confirmation-editor"><div class="lforms-editor-heading">';
			$editor_label            = $args;
			$editor_label['id']      = 'lforms_notification_message';
			$editor_label['tooltip'] = $field['tooltip'] ?? '';
			$ui->label( $editor_label );
			MergeTags::render( $form, 'lforms_notification_message', true );
			echo '</div>';
			\LogicalForms\Admin\SettingEditor::render(
				$item['settings'][ $key ],
				'lforms_notification_message',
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
		} else {
			\LogicalForms\Admin\SettingControls::render( $ui, $args, $field, [ 'surface' => 'notifications' ] );
		}

		if ( 'subject' === $key ) {
			MergeTags::render( $form, 'lforms-notification-subject' );
		}
	}

	echo '</details>';
	\LogicalForms\Admin\ConditionsEditor::render_action( $form, $item );
	echo '<input type="hidden" name="complete" value="1"><p><a href="' . esc_url( Notifications::url( $form['id'] ) ) . '">' . esc_html__( 'Back to notifications', 'logical-forms' ) . '</a></p>';
} else {
	if ( ! $form['definition']['actions']['order']['notifications'] ) {
		echo '<p>' . esc_html__( 'No notifications yet. Add one to email an administrator or send a receipt to the visitor.', 'logical-forms' ) . '</p>';
	}

	\LogicalForms\Admin\ActionList::render( $form, 'notifications' );
}

if ( ! $data['editing'] ) {
	echo '<p><a href="' . esc_url( \LogicalForms\Admin\EmailDelivery::url() ) . '">' . esc_html__( 'Manage site-wide email sending settings', 'logical-forms' ) . '</a></p>';
}

do_action( 'logical_forms_action_page_after', 'notifications', $form, $ui );
?>
</div></div>
<?php
if ( $data['editing'] ) :
	?>
	</form><?php endif; ?>
</div>
