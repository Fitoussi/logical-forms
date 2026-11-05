<?php
/**
 * Summary column disclosure associated with its separate protected POST form.
 *
 * @package LogicalForms\Admin\Entries
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<details class="lforms-entry-tool lforms-entry-columns" name="lforms-entry-tools">
	<summary><?php esc_html_e( 'Columns', 'logical-forms' ); ?></summary>
	<div class="lforms-entry-tool-panel">
		<p><?php esc_html_e( 'Choose up to three summary fields. These preferences apply only to your account.', 'logical-forms' ); ?></p>
		<div class="lforms-entry-column-options">
		<?php
		foreach ( $form['definition']['fields'] as $field_id => $field ) {
			if ( \LogicalForms\Loader::fields()?->get( $field['type'] )?->is_display_only() ) {
				continue;
			}

			echo '<label><input type="checkbox" form="lforms-entry-columns-form" name="columns[]" value="' . esc_attr( (string) $field_id ) . '"' . checked( in_array( $field_id, $selected_columns, true ), true, false ) . '> ' . esc_html( $this->formatter->label( $field, '#' . $field_id ) ) . ' <span class="lforms-entry-column-id">#' . esc_html( (string) $field_id ) . '</span></label>';
		}
		?>
		</div>
		<div class="lforms-entry-tool-footer"><button class="button lforms-button" type="submit" form="lforms-entry-columns-form"><?php esc_html_e( 'Save columns', 'logical-forms' ); ?></button></div>
	</div>
</details>
