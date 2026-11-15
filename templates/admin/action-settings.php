<?php
/**
 * List and edit form actions using shared settings controls.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Actions\Action;
use LogicalForms\Actions\Events;
use LogicalForms\Admin\ConditionsEditor;
use LogicalForms\Admin\Forms\Settings\ActionList;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\MergeTags;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Admin\SettingEditor;
use LogicalForms\Admin\Settings\EmailTab;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form          = $data['form'];
$item          = $data['item'];
$notifications = 'notifications' === $data['area'];
$confirmations = 'confirmations' === $data['area'];
$built_in      = $notifications || $confirmations;
$default_id    = $data['default_id'];
$fields        = $data['fields'];
$pro_actions   = Action::conditional_actions_available();

if ( ! $item ) {
	if ( $confirmations ) {
		$intro = $pro_actions ? __( 'The first matching enabled alternative is used. The default confirmation is the fallback.', 'logical-forms' ) : __( 'The default confirmation is used for all submissions. Alternatives require Logical Forms Pro.', 'logical-forms' );
		echo '<p class="logical-forms-action-intro">' . esc_html( $intro ) . '</p>';
	}

	if ( ! $data['items'] && ! $data['error'] ) {
		$message = $notifications ? __( 'No notifications yet. Add one to email an administrator or send a receipt to the visitor.', 'logical-forms' ) : __( 'No actions are configured for this form.', 'logical-forms' );
		echo '<p>' . esc_html( $message ) . '</p>';
	}

	$action_ids = array_keys( $data['items'] );

	foreach ( $action_ids as $position => $action_id ) {
		$listed_action = $data['items'][ $action_id ];
		$default       = $action_id === $default_id;
		$editable      = $data['tab']['action_type'] === $listed_action['type'];
		$title_id      = $ui->id( 'action-' . $action_id );
		$conditions    = $listed_action['conditional_logic'] ?? Action::condition_defaults();
		$paused        = ! $pro_actions && ( ( $confirmations && ! $default ) || $conditions['enabled'] );
		$rule_count    = count( $conditions['rules'] );
		/* translators: %s: number of conditional rules. */
		$summary = $conditions['enabled'] ? sprintf( _n( 'Conditional · %s rule', 'Conditional · %s rules', $rule_count, 'logical-forms' ), number_format_i18n( $rule_count ) ) : __( 'Always', 'logical-forms' );

		if ( $paused ) {
			$summary = __( 'Paused · Requires Pro', 'logical-forms' );
		}

		if ( $notifications && Events::SUBMISSION !== $listed_action['event'] ) {
			$event_label = Events::choices()[ $listed_action['event'] ] ?? __( 'Event unavailable', 'logical-forms' );
			$summary     = $conditions['enabled'] ? $event_label . ' · ' . $summary : $event_label;
		}

		if ( $default ) {
			$summary = __( 'Default · Used when no alternative matches', 'logical-forms' );
		} elseif ( ! $listed_action['enabled'] && ! $paused ) {
			/* translators: %s: action conditions summary. */
			$summary = sprintf( __( 'Disabled · %s', 'logical-forms' ), $summary );
		}

		/* translators: %s: action name. */
		$toggle_label = sprintf( $listed_action['enabled'] ? __( 'Disable %s', 'logical-forms' ) : __( 'Enable %s', 'logical-forms' ), $listed_action['name'] );
		$edit_url     = ActionSettings::url( $form['id'], $data['section'], $action_id );
		?>
		<section class="logical-forms-action-row" aria-labelledby="<?php echo esc_attr( $title_id ); ?>" data-action-row="<?php echo esc_attr( $action_id ); ?>">
			<?php
			if ( $default ) {
				echo '<button type="button" class="logical-forms-action-toggle" role="switch" aria-checked="true" aria-label="' . esc_attr__( 'Default confirmation is always enabled', 'logical-forms' ) . '" disabled></button>';
			} elseif ( $paused ) {
				echo '<button type="button" class="logical-forms-action-toggle" role="switch" aria-checked="false" aria-label="' . esc_attr__( 'Paused · Requires Pro', 'logical-forms' ) . '" disabled></button>';
			} else {
				ActionList::command( $data, $listed_action, 'toggle', $toggle_label );
			}
			?>
			<div class="logical-forms-action-title">
				<h2 id="<?php echo esc_attr( $title_id ); ?>">
					<?php
					if ( $editable ) {
						echo '<a href="' . esc_url( $edit_url ) . '">' . esc_html( $listed_action['name'] ) . '</a>';
					} else {
						echo esc_html( $listed_action['name'] );
					}
					?>
				</h2>
				<span><?php echo esc_html( $summary ); ?></span>
			</div>
			<div class="logical-forms-action-buttons">
				<?php
				if ( $confirmations && ! $default ) {
					if ( $position > 0 ) {
						/* translators: %s: action name. */
						ActionList::command( $data, $listed_action, 'up', sprintf( __( 'Move up %s', 'logical-forms' ), $listed_action['name'] ), 'arrow-up' );
					}

					if ( $position < count( $action_ids ) - 2 ) {
						/* translators: %s: action name. */
						ActionList::command( $data, $listed_action, 'down', sprintf( __( 'Move down %s', 'logical-forms' ), $listed_action['name'] ), 'arrow-down' );
					}
				}

				/* translators: %s: action name. */
				$duplicate_label = sprintf( __( 'Duplicate %s', 'logical-forms' ), $listed_action['name'] );
				?>
				<?php if ( $editable && ( $pro_actions || ( ! $confirmations && ! $conditions['rules'] && ! $conditions['enabled'] ) ) ) : ?>
					<a class="logical-forms-action-icon" href="<?php echo esc_url( add_query_arg( 'duplicate', '1', $edit_url ) ); ?>" aria-label="<?php echo esc_attr( $duplicate_label ); ?>" title="<?php echo esc_attr( $duplicate_label ); ?>" data-action-duplicate <?php echo $built_in ? 'data-notification-duplicate' : ''; ?>>
						<?php echo Icons::render( 'logical-forms-icon-duplicate' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped icon markup. ?>
					</a>
				<?php endif; ?>
				<?php
				if ( $built_in && ! $default ) {
					/* translators: %s: action name. */
					ActionList::command( $data, $listed_action, 'delete', sprintf( __( 'Delete %s', 'logical-forms' ), $listed_action['name'] ), 'trash' );
				}
				?>
			</div>
		</section>
		<?php
	}

	if ( $notifications ) {
		echo '<p class="logical-forms-action-footer"><a href="' . esc_url( EmailTab::url() ) . '">' . esc_html__( 'Manage site-wide email sending settings', 'logical-forms' ) . '</a></p>';
	}

	return;
}

$default       = $item['id'] === $default_id && $confirmations;
$editor_prefix = $notifications ? 'logical-forms-notification' : 'logical-forms-' . $item['type'];
$details_id    = $built_in ? $editor_prefix . '-details' : 'logical-forms-integration-details';
$groups        = [ 'details' => __( 'Details', 'logical-forms' ) ] + ( $data['tab']['groups'] ?? [] );
$group_fields  = [];
$context       = [
	'surface'     => 'form-settings',
	'form'        => $form,
	'action'      => $item,
	'action_type' => $data['tab']['action_type'],
];

if ( ! $built_in ) {
	foreach ( $fields as $key => $field ) {
		$group                          = isset( $groups[ $field['group'] ] ) ? $field['group'] : 'general';
		$group_fields[ $group ][ $key ] = $field;
	}
}

$groups += [ 'general' => __( 'Settings', 'logical-forms' ) ];
?>
<?php if ( ! $built_in && ! $data['header_save'] ) : ?>
	<form id="<?php echo esc_attr( ActionSettings::FORM_ID ); ?>" method="post" action="<?php echo esc_url( ActionSettings::url( $form['id'], $data['section'], $data['selection'] ) ); ?>">
<?php endif; ?>
<?php if ( ! $built_in ) : ?>
	<?php ActionSettings::command_fields( $data, $item['id'] ); ?>
<?php endif; ?>
	<div class="logical-forms-general-sections logical-forms-action-settings">
		<?php
		foreach ( $groups as $group => $label ) :
			if ( 'details' !== $group && empty( $group_fields[ $group ] ) ) {
				continue;
			}

			$group_id = 'details' === $group ? $details_id : $ui->id( 'action-group-' . $group );
			?>
			<section class="logical-forms-general-section" aria-labelledby="<?php echo esc_attr( $group_id ); ?>">
				<h2 id="<?php echo esc_attr( $group_id ); ?>"><?php echo esc_html( $label ); ?></h2>
				<div>
					<?php
					if ( 'details' === $group ) {
						$ui->input(
							[
								'id'         => $built_in ? $editor_prefix . '-name' : $ui->id( 'action-name' ),
								'name'       => 'name',
								'label'      => __( 'Name', 'logical-forms' ),
								'value'      => $item['name'],
								'attributes' => $built_in ? [ 'aria-required' => 'true' ] : [ 'required' => true ],
							]
						);

						if ( $notifications ) {
							$event_choices = Events::choices();

							if ( ! isset( $event_choices[ $item['event'] ] ) ) {
								/* translators: %s: Saved event key. */
								$event_choices[ $item['event'] ] = sprintf( __( '%s (unavailable)', 'logical-forms' ), $item['event'] );
							}

							$ui->select(
								[
									'id'      => $ui->id( 'notification-event' ),
									'name'    => 'event',
									'label'   => __( 'Event', 'logical-forms' ),
									'value'   => $item['event'],
									'options' => $event_choices,
								]
							);
						}

						if ( $default ) {
							echo '<input type="hidden" name="enabled" value="1"><p class="logical-forms-action-help">' . esc_html__( 'The default confirmation is always enabled and has no conditions.', 'logical-forms' ) . '</p>';
						} elseif ( ! $built_in && ! $data['header_save'] ) {
							$ui->toggle(
								[
									'id'      => $ui->id( 'action-enabled' ),
									'name'    => 'enabled',
									'label'   => __( 'Enable action', 'logical-forms' ),
									'value'   => '1',
									'checked' => $item['enabled'],
								]
							);
						}
					}

					foreach ( $group_fields[ $group ] ?? [] as $key => $field ) {
						$value  = $item['settings'][ $key ] ?? $field['default'] ?? '';
						$select = $data['tab']['selects'][ $key ] ?? null;

						if ( $select && ( $value === $field['default'] || ( ! is_int( $value ) && ! is_string( $value ) ) ) ) {
							$value = '';
						}

						$required      = $select ? ! empty( $select['required'] ) : ! empty( $field['rules']['required'] );
						$merge_surface = $data['tab']['merge_tags'][ $key ] ?? '';
						$args          = [
							'id'          => $ui->id( 'action-setting-' . $key ),
							'name'        => 'settings[' . $key . ']',
							'label'       => $field['label'],
							'value'       => $value,
							'description' => $field['description'],
							'attributes'  => $required ? [ 'aria-required' => 'true' ] : [],
						];

						if ( '' !== $merge_surface && 'editor' === $field['type'] ) {
							echo '<div class="logical-forms-settings-field logical-forms-confirmation-editor" data-action-merge-field><div class="logical-forms-editor-heading">';
							$ui->label( $args + [ 'tooltip' => $field['tooltip'] ] );
							MergeTags::render( $form, $args['id'], $merge_surface );
							echo '</div>';
							SettingEditor::render(
								$value,
								$args['id'],
								[
									'textarea_name'  => $args['name'],
									'editor_height'  => 240,
									'default_editor' => $data['error'] ? 'html' : 'tinymce',
									'media_buttons'  => false,
								],
								array_replace( $field, [ 'owned_attributes' => $args['attributes'] ] )
							);
							echo '</div>';
						} elseif ( '' !== $merge_surface && 'text' === $field['type'] ) {
							echo '<div class="logical-forms-action-merge-field" data-action-merge-field>';
							SettingControls::render( $ui, $args, $field, $context );
							MergeTags::render( $form, $args['id'], $merge_surface );
							echo '</div>';
						} else {
							SettingControls::render( $ui, $args, $field, $context );
						}
					}
					?>
				</div>
			</section>
		<?php endforeach; ?>
		<?php
		if ( $notifications ) {
			require __DIR__ . '/notifications.php';
		} elseif ( $confirmations ) {
			require __DIR__ . '/confirmations.php';
		}
		?>
	</div>
	<?php
	if ( ! $default && $pro_actions ) {
		ConditionsEditor::render_action( $form, $item );
	} elseif ( ! $default ) {
		$conditions    = $item['conditional_logic'] ?? Action::condition_defaults();
		$editor_class  = 'logical-forms-conditions-editor';
		$trigger_class = 'logical-forms-condition-trigger';
		$icon          = 'logical-forms-icon-settings';
		$label         = __( 'Conditional logic', 'logical-forms' );
		$notice        = __( 'Conditional logic for actions is available in Logical Forms Pro. Activate Pro to use it.', 'logical-forms' );
		$option_saved  = $conditions['enabled'] || ! empty( $conditions['rules'] );
		require __DIR__ . '/locked-option-row.php';
	}
	?>
	<input type="hidden" name="complete" value="1">
<?php if ( ! $built_in ) : ?>
	<?php if ( ! $data['header_save'] || $item['id'] ) : ?>
		<p>
			<?php if ( ! $data['header_save'] ) : ?>
				<button class="logical-forms-general-save" type="submit" name="command" value="save"><?php esc_html_e( 'Save changes', 'logical-forms' ); ?></button>
			<?php endif; ?>
			<?php if ( $item['id'] ) : ?>
				<button class="button" type="submit" name="command" value="delete" formnovalidate><?php esc_html_e( 'Delete action', 'logical-forms' ); ?></button>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<?php if ( ! $data['header_save'] ) : ?>
		</form>
	<?php endif; ?>
<?php endif; ?>
