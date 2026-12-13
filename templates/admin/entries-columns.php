<?php
/**
 * Summary column disclosure associated with its separate protected POST form.
 *
 * Included by ListTable::display_tablenav() in its instance scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $form Authorized form and field definitions.
 * @var array $selected_columns Current user's selected summary field IDs.
 * @var object $this Entries ListTable instance with its protected formatter.
 *
 * @package LogicalForms\Admin\Entries
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<details class="logical-forms-entry-tool logical-forms-entry-columns" name="logical-forms-entry-tools">
	<summary><?php esc_html_e( 'Columns', 'logical-forms' ); ?></summary>
	<div class="logical-forms-entry-tool-panel">
		<p><?php esc_html_e( 'Choose up to three summary fields. These preferences apply only to your account.', 'logical-forms' ); ?></p>
		<div class="logical-forms-entry-column-options">
		<?php
		$registry = Loader::fields();

		foreach ( $form['definition']['fields'] as $field_id => $field ) {
			$provider = null !== $registry ? $registry->get( $field['type'] ) : null;

			if ( null !== $provider && $provider->is_display_only() ) {
				continue;
			}

			echo '<label><input type="checkbox" form="logical-forms-entry-columns-form" name="columns[]" value="' . esc_attr( (string) $field_id ) . '"' . checked( in_array( $field_id, $selected_columns, true ), true, false ) . '> ' . esc_html( $this->formatter->label( $field, '#' . $field_id ) ) . ' <span class="logical-forms-entry-column-id">#' . esc_html( (string) $field_id ) . '</span></label>';
		}
		?>
		</div>
		<div class="logical-forms-entry-tool-footer"><button class="button logical-forms-button" type="submit" form="logical-forms-entry-columns-form"><?php esc_html_e( 'Save columns', 'logical-forms' ); ?></button></div>
	</div>
</details>
