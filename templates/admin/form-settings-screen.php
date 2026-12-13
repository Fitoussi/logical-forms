<?php
/**
 * Shared form header and sidebar for registered independent editors.
 *
 * Included by FormSettings::render() for registered independent editors.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared form, registered tab, action selection, notices and receipt.
 * @var object $ui Scoped Dashboard UI Controls instance.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Forms\Header as FormHeader;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\FormSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form                = $data['form'];
$screen              = $data['tab'];
$notifications       = 'notifications' === $data['section'];
$confirmations       = 'confirmations' === $data['section'];
$built_in            = $notifications || $confirmations;
$labels              = $screen['labels'] ?? [];
$item                = $data['item'] ?? null;
$saved               = ! empty( $data['receipt'] );
$header_save         = $item && [ ActionSettings::class, 'render' ] === $screen['render'];
$shared_integration  = $header_save && ! $built_in;
$data['header_save'] = $header_save;
$strings             = [
	'saved'   => __( 'Changes saved', 'logical-forms' ),
	'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
	'saving'  => __( 'Saving…', 'logical-forms' ),
];
?>
<div class="logical-forms-general<?php echo $built_in ? ' logical-forms-' . esc_attr( $data['section'] ) : ''; ?>"
	<?php if ( $built_in ) : ?>
		<?php echo $notifications ? 'data-notification-receipt' : 'data-action-receipt'; ?>="<?php echo esc_attr( wp_json_encode( $data['receipt'] ) ); ?>"
	<?php endif; ?>
>
	<?php if ( $built_in && $item ) : ?>
		<form method="post" action="<?php echo esc_url( ActionSettings::url( $form['id'], $data['section'], $data['selection'] ) ); ?>"
			<?php echo $notifications ? 'data-notification-settings' : 'data-confirmation-settings'; ?> data-form-id="<?php echo esc_attr( $form['id'] ); ?>" data-action-id="<?php echo esc_attr( $item['id'] ); ?>"
			data-saved="<?php echo $saved ? 'true' : 'false'; ?>" data-has-error="<?php echo $data['error'] ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
		<?php ActionSettings::command_fields( $data, $item['id'] ); ?>
		<input type="hidden" name="command" value="save">
	<?php endif; ?>
	<?php
	FormHeader::render(
		$form,
		'settings',
		static function () use ( $form, $screen, $data, $notifications, $built_in, $labels, $item, $saved, $header_save ): void {
			echo '<div class="logical-forms-general-actions">';

			if ( ( $built_in && $item ) || $header_save ) {
				FormHeader::save_status( $saved, (bool) $data['error'] );
			}

			FormHeader::publishing_actions( $form );

			if ( isset( $screen['header_actions'] ) ) {
				call_user_func( $screen['header_actions'], $form );
			}

			if ( $header_save ) {
				FormHeader::save_button( false, $built_in ? '' : ActionSettings::FORM_ID );
			} elseif ( isset( $screen['action_type'] ) && '' === $data['selection'] ) {
				$url = ActionSettings::url( $form['id'], $data['section'], 'new' );
				echo '<a class="logical-forms-general-save" href="' . esc_url( $url ) . '"' . ( $notifications ? ' data-notification-add' : '' ) . '><span aria-hidden="true">+</span> ' . esc_html( $labels['add'] ?? __( 'Add new', 'logical-forms' ) ) . '</a>';
			}

			echo '</div>';
		},
		$data['section']
	);
	?>
	<div class="logical-forms-general-layout">
		<?php FormSettings::sidebar( $form['id'], $data['section'] ); ?>
		<div class="logical-forms-general-main">
			<?php if ( $shared_integration ) : ?>
				<form id="<?php echo esc_attr( ActionSettings::FORM_ID ); ?>" method="post" action="<?php echo esc_url( ActionSettings::url( $form['id'], $data['section'], $data['selection'] ) ); ?>"
					data-action-settings data-saved="<?php echo $saved ? 'true' : 'false'; ?>" data-has-error="<?php echo $data['error'] ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
			<?php endif; ?>
			<?php
			$heading = [
				'title'       => $screen['title'],
				'description' => $screen['description'],
				'help_links'  => $screen['help_links'] ?? [],
			];

			if ( isset( $screen['action_type'] ) ) {
				if ( $item ) {
					$heading['title'] = $item['id'] ? ( $labels['edit'] ?? __( 'Edit action', 'logical-forms' ) ) : ( $labels['add'] ?? __( 'Add action', 'logical-forms' ) );
					/* translators: %s: form settings tab title. */
					$back_label      = sprintf( __( 'Back to %s', 'logical-forms' ), $screen['title'] );
					$heading['back'] = [
						'url'   => $data['list_url'],
						'label' => $labels['back'] ?? $back_label,
					];

					if ( $built_in || $shared_integration ) {
						$default   = $data['default_id'] && $item['id'] === $data['default_id'];
						$toggle_id = 'logical-forms-' . $item['type'] . '-enabled';

						if ( $built_in ) {
							$toggle_id = $notifications ? 'logical-forms-notification-enabled' : 'logical-forms-confirmation-enabled';
						}

						$heading['actions'] = static function () use ( $ui, $item, $default, $labels, $toggle_id ): void {
							$ui->toggle(
								[
									'name'            => $default ? 'default_enabled' : 'enabled',
									'id'              => $toggle_id,
									'unchecked_value' => null,
									'label'           => $labels['enabled'] ?? __( 'Enable action', 'logical-forms' ),
									'value'           => '1',
									'checked'         => $default || $item['enabled'],
									'attributes'      => [ 'disabled' => $default ],
								]
							);
						};
					}
				}

				require __DIR__ . '/form-settings-heading.php';

				if ( $data['error'] ) {
					$ui->notice( $data['error']->get_error_message(), 'error' );

					if ( $built_in ) {
						$reload = ActionSettings::url( $form['id'], $data['section'], $item['id'] ?? 0 );
						echo '<p><a href="' . esc_url( $reload ) . '">' . esc_html( $labels['reload'] ) . '</a></p>';
					}
				}

				if ( ! $built_in && ! $header_save && $saved ) {
					$ui->notice( __( 'Action saved.', 'logical-forms' ), 'success' );
				}

				foreach ( $data['notices'] as $notice_type => $messages ) {
					foreach ( array_unique( $messages ) as $message ) {
						$ui->notice( $message, $notice_type );
					}
				}

				if ( $notifications ) {
					do_action( 'logical_forms_action_page_before', 'notifications', $form, $ui );
				} elseif ( $confirmations && $item ) {
					do_action( 'logical_forms_action_page_before', 'confirmations', $form, [ 'action_id' => $item['id'] ] );
				}

				if ( isset( $screen['before_render'] ) ) {
					call_user_func( $screen['before_render'], $data, $ui );
				}

				call_user_func( $screen['render'], $data, $ui );

				if ( $notifications ) {
					do_action( 'logical_forms_action_page_after', 'notifications', $form, $ui );
				} elseif ( $confirmations && $item ) {
					do_action( 'logical_forms_action_page_after', 'confirmations', $form, [ 'action_id' => $item['id'] ] );
				}
			} else {
				require __DIR__ . '/form-settings-heading.php';
				call_user_func( $screen['render'], $form, $ui );
			}
			?>
			<?php if ( $shared_integration ) : ?>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<?php if ( $built_in && $item ) : ?>
		</form>
	<?php endif; ?>
</div>
