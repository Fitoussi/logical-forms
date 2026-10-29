<?php
/**
 * Dedicated, flat default-confirmation editor with native no-JavaScript saving.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Confirmations;
use LogicalForms\Admin\FormSettings;
use LogicalForms\Admin\FormHeader;
use LogicalForms\Admin\MergeTags;
use LogicalForms\Frontend\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form      = $data['form'];
$item      = $data['action'];
$values    = $data['values'];
$action_id = $item['id'];
$strings   = [
	'saved'   => __( 'All changes saved', 'logical-forms' ),
	'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
	'saving'  => __( 'Saving…', 'logical-forms' ),
];
$available = 'confirmation' === $item['type'];
$fields    = $available ? \LogicalForms\Loader::actions()->fields( $form['id'], $action_id ) : [];
$available = $available && ! is_wp_error( $fields );
?>
<form class="lforms-general lforms-confirmations" method="post" action="<?php echo esc_url( Confirmations::url( $form['id'] ) ); ?>" data-confirmation-settings data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-action-id="<?php echo esc_attr( (string) $action_id ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $data['error'] ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
	<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>"><input type="hidden" name="action_id" value="<?php echo esc_attr( (string) $action_id ); ?>"><input type="hidden" name="version" value="<?php echo esc_attr( (string) $data['held_version'] ); ?>">
	<?php wp_nonce_field( 'lforms_confirmation:' . $form['id'] . ':' . $action_id, 'nonce', false ); ?>
	<?php
	FormHeader::render(
		$form,
		'settings',
		static function () use ( $form, $data, $available ): void {
			?>
		<div class="lforms-general-actions"><span data-general-save-state role="status" aria-live="polite"><?php echo $data['error'] ? esc_html__( 'Unsaved changes', 'logical-forms' ) : esc_html__( 'All changes saved', 'logical-forms' ); ?></span><a class="lforms-general-preview" href="<?php echo esc_url( Controller::preview_url( $form['id'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview form', 'logical-forms' ); ?><span class="screen-reader-text"> (<?php esc_html_e( 'last saved version, opens in a new tab', 'logical-forms' ); ?>)</span></a><button type="submit" class="lforms-general-save"<?php disabled( ! $available ); ?>><?php esc_html_e( 'Save changes', 'logical-forms' ); ?></button></div>
			<?php
		}
	);
	?>
	<div class="lforms-general-layout">
		<nav class="lforms-general-sidebar" aria-label="<?php esc_attr_e( 'Form settings sections', 'logical-forms' ); ?>"><a href="<?php echo esc_url( FormSettings::url( $form['id'] ) ); ?>"><?php esc_html_e( 'General', 'logical-forms' ); ?></a><a href="<?php echo esc_url( Confirmations::url( $form['id'] ) ); ?>" aria-current="page"><?php esc_html_e( 'Confirmations', 'logical-forms' ); ?></a><a href="<?php echo esc_url( \LogicalForms\Admin\Notifications::url( $form['id'] ) ); ?>"><?php esc_html_e( 'Notifications', 'logical-forms' ); ?></a></nav>
		<div class="lforms-general-main">
			<h1><?php esc_html_e( 'Confirmations', 'logical-forms' ); ?></h1><p class="lforms-general-description"><?php esc_html_e( 'Choose what visitors see after a successful submission.', 'logical-forms' ); ?></p>
			<?php
			if ( $data['error'] ) {
				$ui->notice( $data['error']->get_error_message(), 'error' );
				echo '<p><a href="' . esc_url( Confirmations::url( $form['id'] ) ) . '">' . esc_html__( 'Reload saved confirmation', 'logical-forms' ) . '</a></p>';
			}

			if ( ! $available || is_wp_error( $fields ) ) {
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
				echo '<h2>' . esc_html( $item['name'] ) . '</h2>';

				foreach ( $fields as $key => $field ) {
					if ( 'format' === $key ) {
						continue;
					}

					$args = [
						'id'    => 'lforms-confirmation-' . $key,
						'name'  => 'settings[' . $key . ']',
						'label' => $field['label'],
						'value' => (string) ( $values[ $key ] ?? '' ),
					];

					if ( 'message' === $key ) {
						$editor_id = 'lforms_confirmation_message';
						echo '<div class="lforms-settings-field lforms-confirmation-editor" data-confirmation-message><div class="lforms-editor-heading"><label for="' . esc_attr( $editor_id ) . '">' . esc_html( $field['label'] ) . '</label>';
						MergeTags::render( $form, $editor_id );
						echo '</div><input type="hidden" name="settings[format]" value="html">';
						wp_editor(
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
							]
						);
						echo '<noscript><p>' . esc_html__( 'Edit the HTML below. Copy merge tags from the available-tags list.', 'logical-forms' ) . '</p></noscript></div>';
					} elseif ( 'query_parameters' === $key ) {
						echo '<div class="lforms-confirmation-query" data-confirmation-query>';
						$args['description'] = __( 'Example: source=contact&reference={entry_id}. Merge tags are supported in values. A matching key replaces its existing URL values.', 'logical-forms' );
						$args['attributes']  = [
							'autocomplete' => 'off',
							'spellcheck'   => 'false',
						];
						$ui->input( $args );
						MergeTags::render( $form, $args['id'] );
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
					} elseif ( isset( $field['options'] ) ) {
						$args['options'] = $field['options'];
						$ui->select( $args );
					} elseif ( 'textarea' === $field['control'] ) {
						$args['description'] = __( 'Up to 4,000 bytes. Basic HTML supports paragraphs, emphasis, lists and safe links.', 'logical-forms' );
						$ui->textarea( $args );
					} else {
						$ui->input( $args );
					}
				}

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
	<input type="hidden" name="complete" value="1">
</form>
