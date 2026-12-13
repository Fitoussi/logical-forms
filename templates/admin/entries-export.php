<?php
/**
 * Native entry CSV selection, column and filter controls.
 *
 * Included by Tools::entry_controls() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $input Unslashed read-only filter and column selections.
 * @var array|\WP_Error|null $request Validated export context, a validation error, or no selected form.
 * @var array|\WP_Error $columns Available export columns or a validation error.
 * @var array|\WP_Error|null $matches Matching-entry summary, a query error, or no selected form.
 * @var object $ui Scoped Dashboard UI Controls instance.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\API;
use LogicalForms\Admin\Tools;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section id="logical-forms-export-entries">
	<h2 class="logical-forms-plugin-title"><?php esc_html_e( 'Export entries', 'logical-forms' ); ?></h2>
	<p><?php esc_html_e( 'Download one CSV row per entry. Repeater rows stay together in one cell. All matching entries are included, regardless of table pagination.', 'logical-forms' ); ?></p>
	<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-csv-form-title">
		<h3 id="logical-forms-csv-form-title"><?php esc_html_e( 'Form', 'logical-forms' ); ?></h3>
		<div>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="logical-forms-tools"><input type="hidden" name="lforms_tab" value="export"><input type="hidden" name="lforms_subtab" value="entries">
		<?php
		$options   = [ '0' => __( 'Choose a form', 'logical-forms' ) ];
		$form_page = 1;

		do {
			$forms = API::query_forms(
				[
					'page'     => $form_page,
					'per_page' => 100,
				]
			);

			if ( is_wp_error( $forms ) ) {
				$ui->notice( $forms->get_error_message(), 'error' );
				break;
			}

			foreach ( $forms['items'] as $item ) {
				$options[ $item['id'] ] = $item['title'] . ' (#' . $item['id'] . ')';
			}

			++$form_page;
		} while ( ( $form_page - 1 ) * 100 < $forms['total'] );

		$ui->select(
			[
				'id'      => 'logical-forms-export-form',
				'name'    => 'form_id',
				'label'   => __( 'Form', 'logical-forms' ),
				'value'   => is_array( $request ) ? $request['state']['form_id'] : '0',
				'options' => $options,
			]
		);
		?>
		<div class="logical-forms-save"><button type="submit" class="button logical-forms-button"><?php esc_html_e( 'Choose form', 'logical-forms' ); ?></button></div>
	</form>
		</div>
	</section>
	<?php
	if ( is_wp_error( $request ) || is_wp_error( $columns ) || is_wp_error( $matches ) ) {
		$export_error = is_wp_error( $request ) ? $request : ( is_wp_error( $columns ) ? $columns : $matches );
		$ui->notice( $export_error->get_error_message(), 'error' );
	} elseif ( is_array( $request ) ) {
		$state = $request['state'];
		?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" id="logical-forms-csv-options">
		<input type="hidden" name="page" value="logical-forms-tools"><input type="hidden" name="lforms_tab" value="export"><input type="hidden" name="lforms_subtab" value="entries"><input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $state['form_id'] ); ?>">
		<?php
		foreach ( $request['search_fields'] as $search_id ) {
			echo '<input type="hidden" name="search_fields[]" value="' . esc_attr( (string) $search_id ) . '">';
		}

		echo '<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-csv-filters-title"><h3 id="logical-forms-csv-filters-title">' . esc_html__( 'Filters', 'logical-forms' ) . '</h3><div>';
		/* translators: %d: matching entry count. */
		echo '<p>' . esc_html( sprintf( _n( '%d matching entry', '%d matching entries', $matches['total'], 'logical-forms' ), $matches['total'] ) ) . '</p>';
		echo '<div class="logical-forms-csv-filters">';
		$ui->select(
			[
				'id'      => 'logical-forms-csv-view',
				'name'    => 'view',
				'label'   => __( 'Status', 'logical-forms' ),
				'value'   => $state['view'],
				'options' => [
					'inbox'  => __( 'Inbox', 'logical-forms' ),
					'unread' => __( 'Unread', 'logical-forms' ),
					'spam'   => __( 'Spam', 'logical-forms' ),
					'trash'  => __( 'Trash', 'logical-forms' ),
				],
			]
		);
		$ui->input(
			[
				'id'    => 'logical-forms-csv-after',
				'name'  => 'after',
				'type'  => 'date',
				'label' => __( 'From', 'logical-forms' ),
				'value' => $state['after'],
			]
		);
		$ui->input(
			[
				'id'    => 'logical-forms-csv-before',
				'name'  => 'before',
				'type'  => 'date',
				'label' => __( 'Through', 'logical-forms' ),
				'value' => $state['before'],
			]
		);
		$ui->input(
			[
				'id'    => 'logical-forms-csv-search',
				'name'  => 'search',
				'type'  => 'search',
				'label' => __( 'Search field values', 'logical-forms' ),
				'value' => $state['search'],
			]
		);
		$search_options = [ 0 => __( 'Search fields carried into this export', 'logical-forms' ) ];

		foreach ( $request['form']['definition']['fields'] as $search_id => $field ) {
			$provider = Loader::fields()->get( $field['type'] );

			if ( null === $provider || ! $provider->is_display_only() ) {
				$search_options[ $search_id ] = $field['settings']['label'] . ' (#' . $search_id . ')';
			}
		}

		$ui->select(
			[
				'id'      => 'logical-forms-csv-field',
				'name'    => 'field',
				'label'   => __( 'Search field', 'logical-forms' ),
				'value'   => $state['field'],
				'options' => $search_options,
			]
		);
		$ui->select(
			[
				'id'      => 'logical-forms-csv-compare',
				'name'    => 'compare',
				'label'   => __( 'Match', 'logical-forms' ),
				'value'   => $state['compare'],
				'options' => [
					'contains'    => __( 'Contains', 'logical-forms' ),
					'starts_with' => __( 'Starts with', 'logical-forms' ),
					'='           => __( 'Equals', 'logical-forms' ),
				],
			]
		);
		echo '</div>';
		$ui->checkbox(
			[
				'id'              => 'logical-forms-csv-test',
				'name'            => 'is_test',
				'label'           => __( 'Export only API-created test entries', 'logical-forms' ),
				'description'     => __( 'Preview submissions count as regular entries.', 'logical-forms' ),
				'value'           => '1',
				'checked'         => $request['query']['is_test'],
				'unchecked_value' => null,
			]
		);
		?>
		<div class="logical-forms-save"><button class="button logical-forms-button" type="submit"><?php esc_html_e( 'Update filters', 'logical-forms' ); ?></button></div>
		</div></section>
		<section class="logical-forms-plugin-section" aria-labelledby="logical-forms-csv-columns-title"><h3 id="logical-forms-csv-columns-title"><?php esc_html_e( 'Columns', 'logical-forms' ); ?></h3><div>
		<fieldset class="logical-forms-csv-column-selection" data-export-columns><legend class="screen-reader-text"><?php esc_html_e( 'Columns', 'logical-forms' ); ?></legend>
			<button class="button-link" name="selection" value="all" type="submit"><?php esc_html_e( 'Select all', 'logical-forms' ); ?></button> · <button class="button-link" name="selection" value="none" type="submit"><?php esc_html_e( 'Deselect all', 'logical-forms' ); ?></button>
			<div class="logical-forms-csv-columns">
			<?php
			foreach ( $columns as $key => $column ) {
				$checked = isset( $input['columns_loaded'] ) ? in_array( $key, is_array( $input['columns'] ?? null ) ? $input['columns'] : [], true ) : ! empty( $column['default'] );

				if ( 'all' === ( $input['selection'] ?? '' ) || 'none' === ( $input['selection'] ?? '' ) ) {
					$checked = 'all' === $input['selection'];
				}

				$ui->checkbox(
					[
						'id'              => 'logical-forms-column-' . sanitize_html_class( $key ),
						'name'            => 'columns[]',
						'label'           => $column['label'],
						'value'           => $key,
						'checked'         => $checked,
						'unchecked_value' => null,
					]
				);
			}
			?>
			</div>
		</fieldset><input type="hidden" name="columns_loaded" value="1">
		<?php Tools::hidden( 'export_entries' ); ?>
		<div class="logical-forms-save"><button type="submit" formmethod="post" formaction="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="button button-primary logical-forms-button"><?php esc_html_e( 'Download CSV', 'logical-forms' ); ?></button></div>
		</div></section>
	</form>
	<?php } ?>
</section>
