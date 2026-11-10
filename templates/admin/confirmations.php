<?php
/**
 * Dedicated, flat default-confirmation editor with native no-JavaScript saving.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Header as FormHeader;
use LogicalForms\Admin\MergeTags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form      = $data['form'];
$item      = $data['action'];
$values    = $data['values'];
$action_id = $item['id'];
$default   = $action_id === $form['definition']['actions']['default_confirmation_id'];
$strings   = [
	'saved'   => __( 'Changes saved', 'logical-forms' ),
	'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
	'saving'  => __( 'Saving…', 'logical-forms' ),
];
$available = 'confirmation' === $item['type'];
$fields    = $available ? ( $action_id ? \LogicalForms\Loader::actions()->fields( $form['id'], $action_id ) : \LogicalForms\Loader::actions()->type_fields( $form['id'], 'confirmation' ) ) : [];
$available = $available && ! is_wp_error( $fields );
?>
<div class="logical-forms-general logical-forms-confirmations" data-action-receipt="<?php echo esc_attr( wp_json_encode( $data['receipt'] ?? [] ) ); ?>">
<?php if ( $data['editing'] ) { ?>
<form class="logical-forms-general logical-forms-confirmations" method="post" action="<?php echo esc_url( Confirmations::url( $form['id'], $action_id ? $action_id : 'new' ) ); ?>" data-confirmation-settings data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-action-id="<?php echo esc_attr( (string) $action_id ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $data['error'] ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
	<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>"><input type="hidden" name="action_id" value="<?php echo esc_attr( (string) $action_id ); ?>"><input type="hidden" name="version" value="<?php echo esc_attr( (string) $data['held_version'] ); ?>">
	<?php wp_nonce_field( 'lforms_confirmation:' . $form['id'] . ':' . $action_id, 'nonce', false ); ?>
	<input type="hidden" name="command" value="<?php echo $action_id ? 'update' : 'add'; ?>">
	<?php } ?>
	<?php
	FormHeader::render(
		$form,
		'settings',
		static function () use ( $form, $data, $available ): void {
			?>
		<div class="logical-forms-general-actions">
			<?php if ( $data['editing'] ) { ?>
				<?php
				FormHeader::save_status( $data['saved'], (bool) $data['error'] );
				FormHeader::publishing_actions( $form );
				FormHeader::save_button( ! $available );
				?>
		<?php } else { ?>
				<?php FormHeader::publishing_actions( $form ); ?>
		<a class="logical-forms-general-save" href="<?php echo esc_url( Confirmations::url( $form['id'], 'new' ) ); ?>"><span aria-hidden="true">+</span> <?php esc_html_e( 'Add confirmation', 'logical-forms' ); ?></a>
		<?php } ?>
		</div>
			<?php
		},
		'confirmations'
	);
	?>
	<div class="logical-forms-general-layout">
		<?php FormSettings::sidebar( $form['id'], 'confirmations' ); ?>
		<div class="logical-forms-general-main">
			<?php
			$heading = [
				'title'       => $data['editing'] ? ( $action_id ? __( 'Edit confirmation', 'logical-forms' ) : __( 'Add confirmation', 'logical-forms' ) ) : __( 'Confirmations', 'logical-forms' ),
				'description' => __( 'Choose what visitors see after a successful submission.', 'logical-forms' ),
			];

			if ( $data['editing'] ) {
				$heading['actions'] = static function () use ( $ui, $default, $item ): void {
					$ui->toggle(
						[
							'name'            => $default ? 'default_enabled' : 'enabled',
							'id'              => 'logical-forms-confirmation-enabled',
							'label'           => __( 'Enable confirmation', 'logical-forms' ),
							'value'           => '1',
							'checked'         => $item['enabled'],
							'unchecked_value' => null,
							'attributes'      => [ 'disabled' => $default ],
						]
					);
				};
			}

			require __DIR__ . '/form-settings-heading.php';

			if ( $data['error'] ) {
				$ui->notice( $data['error']->get_error_message(), 'error' );
				echo '<p><a href="' . esc_url( Confirmations::url( $form['id'] ) ) . '">' . esc_html__( 'Reload saved confirmation', 'logical-forms' ) . '</a></p>';
			}

			if ( ! $data['editing'] ) {
				echo '<p class="logical-forms-action-intro">' . esc_html__( 'The first matching enabled alternative is used. The default confirmation is the fallback.', 'logical-forms' ) . '</p>';
				\LogicalForms\Admin\Forms\Settings\ActionList::render( $form, 'confirmations' );
			} elseif ( ! $available || is_wp_error( $fields ) ) {
				$ui->notice( __( 'This confirmation uses a custom or unavailable provider. Its settings are retained; manage it through its provider or the Actions API.', 'logical-forms' ), 'warning' );
			} else {
				do_action(
					'logical_forms_action_page_before',
					'confirmations',
					$form,
					[
						'action_id' => $action_id,
					]
				);
				echo '<div class="logical-forms-general-sections logical-forms-action-settings"><section class="logical-forms-general-section" aria-labelledby="logical-forms-confirmation-details"><h2 id="logical-forms-confirmation-details">' . esc_html__( 'Details', 'logical-forms' ) . '</h2><div>';
				$ui->input(
					[
						'name'  => 'name',
						'id'    => 'logical-forms-confirmation-name',
						'label' => __( 'Name', 'logical-forms' ),
						'value' => $item['name'],
					]
				);

				if ( $default ) {
					echo '<input type="hidden" name="enabled" value="1"><p class="logical-forms-action-help">' . esc_html__( 'The default confirmation is always enabled and has no conditions.', 'logical-forms' ) . '</p>';
				}

				echo '</div></section><section class="logical-forms-general-section" aria-labelledby="logical-forms-confirmation-response"><h2 id="logical-forms-confirmation-response">' . esc_html__( 'Response', 'logical-forms' ) . '</h2><div>';
				$query_attributes = [
					'autocomplete' => 'off',
					'spellcheck'   => 'false',
				];

				foreach ( $fields as $key => $field ) {
					if ( 'format' === $key ) {
						continue;
					}

					$args = [
						'id'          => 'logical-forms-confirmation-' . $key,
						'name'        => 'settings[' . $key . ']',
						'label'       => $field['label'],
						'value'       => $values[ $key ] ?? $field['default'] ?? '',
						'description' => $field['description'],
						'attributes'  => \LogicalForms\Admin\SettingControls::attributes( $field['attributes'] ),
					];

					if ( 'message' === $key ) {
						$editor_id = 'logical-forms-confirmation-message';
						echo '<div class="logical-forms-settings-field logical-forms-confirmation-editor" data-confirmation-message><div class="logical-forms-editor-heading">';
						$editor_label            = $args;
						$editor_label['id']      = $editor_id;
						$editor_label['tooltip'] = $field['tooltip'] ?? '';
						$ui->label( $editor_label );
						MergeTags::render( $form, $editor_id, 'confirmation' );
						echo '</div><input type="hidden" name="settings[format]" value="html">';
						\LogicalForms\Admin\SettingEditor::render(
							$data['editor_message'],
							$editor_id,
							[
								'textarea_name'  => 'settings[message]',
								'textarea_rows'  => 12,
								'editor_height'  => 280,
								'default_editor' => $data['error'] ? 'html' : 'tinymce',
								'wpautop'        => true,
								'media_buttons'  => true,
								'tinymce'        => [
									'content_style' => 'body { font-family: -apple-system, BlinkMacSystemFont, sans-serif; font-size: 15px; line-height: 1.6; }',
								],
								'quicktags'      => true,
							],
							$field
						);
						echo '<noscript><p>' . esc_html__( 'Edit the HTML below. Copy merge tags from the available-tags list.', 'logical-forms' ) . '</p></noscript></div>';
					} elseif ( 'query_parameters' === $key ) {
						echo '<div class="logical-forms-confirmation-query logical-forms-action-merge-field" data-confirmation-query>';
						$args['attributes'] = array_replace( $query_attributes, $args['attributes'] );
						$ui->input( $args );
						MergeTags::render( $form, $args['id'], 'query_parameters' );
						echo '</div>';
					} elseif ( 'page_id' === $key ) {
						$choices = [
							'' => __( 'Choose a page', 'logical-forms' ),
						];

						foreach ( get_pages(
							[ 'post_status' => 'publish' ]
						) as $choice ) {
							if ( \LogicalForms\Actions\Responses::page( $choice->ID ) ) {
								$choices[ $choice->ID ] = $choice->post_title;
							}
						}

						$selected = (string) ( $values['page_id'] ?? '' );

						if ( '' !== $selected && ! isset( $choices[ $selected ] ) ) {
							$choices[ $selected ] = sprintf( /* translators: %s: Page ID. */ __( 'Unavailable page (#%s)', 'logical-forms' ), $selected );
						}

						$args['options'] = $choices;
						$ui->select( $args );
					} else {
						\LogicalForms\Admin\SettingControls::render( $ui, $args, $field, [ 'surface' => 'confirmations' ] );
					}
				}

				echo '</div></section></div>';

				if ( ! $default ) {
					\LogicalForms\Admin\ConditionsEditor::render_action( $form, $item );
				}

				echo '<p class="logical-forms-action-footer"><a href="' . esc_url( Confirmations::url( $form['id'] ) ) . '">' . esc_html__( 'Back to confirmations', 'logical-forms' ) . '</a></p>';
				do_action(
					'logical_forms_action_page_after',
					'confirmations',
					$form,
					[
						'action_id' => $action_id,
					]
				);
			}
			?>
		</div>
	</div>
<?php if ( $data['editing'] ) { ?>
	<input type="hidden" name="complete" value="1">
</form>
<?php } ?>
</div>
