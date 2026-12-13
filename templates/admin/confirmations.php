<?php
/**
 * Response controls for the shared confirmation editor.
 *
 * Included by action-settings.php within ActionSettings::render().
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared confirmation defaults and error state.
 * @var array $item Current confirmation and its saved settings.
 * @var array $form Authorized saved form used by merge tags.
 * @var array $fields Filtered confirmation setting declarations.
 * @var object $ui Scoped Dashboard UI Controls instance.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Actions\Responses;
use LogicalForms\Admin\MergeTags;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Admin\SettingEditor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$values  = array_replace( $data['defaults'], $item['settings'] );
$message = 'text' === $values['format'] ? wpautop( esc_html( $values['message'] ) ) : $values['message'];
?>
<section class="logical-forms-general-section" aria-labelledby="logical-forms-confirmation-response">
	<h2 id="logical-forms-confirmation-response"><?php esc_html_e( 'Response', 'logical-forms' ); ?></h2>
	<div>
		<?php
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
				'attributes'  => SettingControls::attributes( $field['attributes'] ),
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
				SettingEditor::render(
					$message,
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

				foreach ( get_pages( [ 'post_status' => 'publish' ] ) as $choice ) {
					if ( Responses::page( $choice->ID ) ) {
						$choices[ $choice->ID ] = $choice->post_title;
					}
				}

				$selected = (string) ( $values['page_id'] ?? '' );

				if ( '' !== $selected && ! isset( $choices[ $selected ] ) ) {
					$choices[ $selected ] = sprintf( /* translators: %s: Page ID. */ __( 'Unavailable page (#%s)', 'logical-forms' ), $selected );
				}

				$args['options']    = $choices;
				$args['searchable'] = true;
				$ui->select( $args );
			} else {
				SettingControls::render( $ui, $args, $field, [ 'surface' => 'confirmations' ] );
			}
		}

		?>
	</div>
</section>
