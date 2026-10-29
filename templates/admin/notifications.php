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
use LogicalForms\Actions\Providers\Email;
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
			echo '<span data-general-save-state role="status" aria-live="polite">' . esc_html( $data['error'] ? __( 'Unsaved changes', 'logical-forms' ) : __( 'All changes saved', 'logical-forms' ) ) . '</span><button class="lforms-general-save" type="submit">' . esc_html__( 'Save changes', 'logical-forms' ) . '</button>';
		} else {
			echo '<a class="lforms-general-save" href="' . esc_url( Notifications::url( $form['id'], 'new' ) ) . '" data-notification-add>' . esc_html__( 'Add notification', 'logical-forms' ) . '</a>';
		}

		echo '<a href="' . esc_url( Controller::preview_url( $form['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview form', 'logical-forms' ) . '</a></div>';
	}
);
?>
<div class="lforms-general-layout">
<nav class="lforms-general-sidebar" aria-label="<?php esc_attr_e( 'Form settings sections', 'logical-forms' ); ?>"><a href="<?php echo esc_url( FormSettings::url( $form['id'] ) ); ?>"><?php esc_html_e( 'General', 'logical-forms' ); ?></a><a href="<?php echo esc_url( Confirmations::url( $form['id'] ) ); ?>"><?php esc_html_e( 'Confirmations', 'logical-forms' ); ?></a><a href="<?php echo esc_url( Notifications::url( $form['id'] ) ); ?>" aria-current="page"><?php esc_html_e( 'Notifications', 'logical-forms' ); ?></a></nav>
<div class="lforms-general-main">
<h1><?php echo esc_html( $data['editing'] ? ( $item['id'] ? __( 'Edit notification', 'logical-forms' ) : __( 'Add notification', 'logical-forms' ) ) : __( 'Notifications', 'logical-forms' ) ); ?></h1>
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
	$ui->checkbox(
		[
			'name'            => 'enabled',
			'id'              => 'lforms-notification-enabled',
			'unchecked_value' => null,
			'label'           => __( 'Enable notification', 'logical-forms' ),
			'value'           => '1',
			'checked'         => $item['enabled'],
		]
	);
	$fields = ( new Email() )->settings_fields( $form );

	foreach ( $fields as $key => $field ) {
		if ( 'cc' === $key ) {
			echo '<details class="lforms-general-advanced"><summary>' . esc_html__( 'Advanced', 'logical-forms' ) . '<span aria-hidden="true">›</span></summary>';
		}

		$args = [
			'id'    => 'lforms-notification-' . $key,
			'name'  => 'settings[' . $key . ']',
			'label' => $field['label'],
			'value' => (string) $item['settings'][ $key ],
		];

		if ( 'message' === $key ) {
			echo '<div class="lforms-settings-field lforms-confirmation-editor"><div class="lforms-editor-heading"><label for="lforms_notification_message">' . esc_html( $field['label'] ) . '</label>';
			MergeTags::render( $form, 'lforms_notification_message', true );
			echo '</div>';
			wp_editor(
				$item['settings'][ $key ],
				'lforms_notification_message',
				[
					'textarea_name'  => 'settings[message]',
					'textarea_rows'  => 12,
					'editor_height'  => 280,
					'default_editor' => $data['error'] ? 'html' : 'tinymce',
					'media_buttons'  => true,
					'quicktags'      => true,
				]
			);
			echo '</div>';
		} elseif ( isset( $field['options'] ) ) {
			$ui->select(
				$args + [
					'options' => $field['options'],
				]
			);
		} else {
			if ( 'from_email' === $key ) {
				$args['description'] = __( 'Leave blank to use WordPress/SMTP defaults. Use a sender allowed by your mail service; use the visitor’s Email field in Reply-To.', 'logical-forms' );
			}

			$ui->input( $args );
		}

		if ( 'subject' === $key ) {
			MergeTags::render( $form, 'lforms-notification-subject' );
		}
	}

	echo '</details>';
	echo '<input type="hidden" name="complete" value="1"><p><a href="' . esc_url( Notifications::url( $form['id'] ) ) . '">' . esc_html__( 'Back to notifications', 'logical-forms' ) . '</a></p>';
} else {
	$items = [];

	foreach ( $form['definition']['actions']['items'] as $notification_id => $candidate ) {
		if ( 'notifications' === $candidate['area'] ) {
			$items[ $notification_id ] = $candidate;
		}
	}

	if ( ! $items ) {
		echo '<p>' . esc_html__( 'No notifications yet. Add one to email an administrator or send a receipt to the visitor.', 'logical-forms' ) . '</p>';
	}

	foreach ( $items as $notification ) {
		$row_header       = '<section class="lforms-notification-row"><h2><a href="' . esc_url( Notifications::url( $form['id'], $notification['id'] ) ) . '">' . esc_html( $notification['name'] ) . '</a></h2><p>' . esc_html( $notification['enabled'] ? __( 'Active', 'logical-forms' ) : __( 'Inactive', 'logical-forms' ) ) . ' · ';
		$recipient_source = $notification['settings']['to_source'] ?? '';

		if ( 'admin' === $recipient_source ) {
			$recipient_label = __( 'Site administrator', 'logical-forms' );
		} elseif ( 'field' === $recipient_source ) {
			$recipient_label = __( 'Email field', 'logical-forms' ) . ' #' . $notification['settings']['to_field_id'];
		} else {
			$recipient_label = __( 'Configured recipients', 'logical-forms' );
		}

		echo $row_header . esc_html( $recipient_label ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Header components are escaped when composed above.
		echo '<a href="' . esc_url( add_query_arg( 'duplicate', '1', Notifications::url( $form['id'], $notification['id'] ) ) ) . '" data-notification-duplicate>' . esc_html__( 'Duplicate', 'logical-forms' ) . '</a>';

		$operation_labels = [
			'toggle' => $notification['enabled'] ? __( 'Disable', 'logical-forms' ) : __( 'Enable', 'logical-forms' ),
			'delete' => __( 'Delete', 'logical-forms' ),
		];

		foreach ( $operation_labels as $operation => $label ) {
			echo '<form method="post" action="' . esc_url( Notifications::url( $form['id'] ) ) . '" class="lforms-notification-command" data-notification-operation="' . esc_attr( $operation ) . '" data-form-id="' . esc_attr( (string) $form['id'] ) . '" data-action-id="' . esc_attr( (string) $notification['id'] ) . '">';

			$key_values = [
				'form_id'   => $form['id'],
				'action_id' => $notification['id'],
				'version'   => $form['version'],
				'command'   => $operation,
				'complete'  => 1,
			];

			foreach ( $key_values as $key => $value ) {
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
			}

			wp_nonce_field( 'lforms_notification:' . $form['id'] . ':' . $notification['id'] . ':' . $operation, 'nonce', false );
			echo '<button type="submit" class="button-link">' . esc_html( $label ) . '</button></form>';
		}

		echo '</section>';
	}
}

if ( ! $data['editing'] ) {
	\LogicalForms\Admin\EmailDelivery::render( $data['delivery'], $form['id'], $ui );
}

do_action( 'logical_forms_action_page_after', 'notifications', $form, $ui );
?>
</div></div>
<?php
if ( $data['editing'] ) :
	?>
	</form><?php endif; ?>
</div>
