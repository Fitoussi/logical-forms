<?php
/**
 * Entry navigation, filters and native list table.
 *
 * Included by ListTable::render() in its instance scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $state Validated filter and navigation state.
 * @var array|null $form Authorized selected form, or null for the all-forms view.
 * @var array $filter_choices Whole-field choice lists keyed by field ID.
 * @var array $value_choices Choices for the current Equals filter.
 * @var string $choice_value Current selected choice token or custom value mode.
 * @var bool $filters_open Whether the filter disclosure starts open.
 * @var object $this Entries ListTable instance providing its formatter and native display.
 *
 * @package LogicalForms\Admin\Entries
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Entries\Screen;
use LogicalForms\API;
use LogicalForms\Admin\Tools;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$filter_count = (int) ( '' !== $state['after'] ) + (int) ( '' !== $state['before'] ) + (int) ( 20 !== $state['per_page'] ) + (int) ( 0 !== $state['field'] ) + (int) ( 'contains' !== $state['compare'] ) + (int) ( '' !== $state['search'] );
?>
<div class="logical-forms-entry-list-heading">
<h1 class="logical-forms-entry-list-title"><?php esc_html_e( 'Entries', 'logical-forms' ); ?></h1>
<?php if ( ! $form ) : ?>
<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="logical-forms-entry-form-picker">
	<input type="hidden" name="page" value="logical-forms-entries">
	<label class="screen-reader-text" for="entry-form"><?php esc_html_e( 'Form', 'logical-forms' ); ?></label>
	<select name="form_id" id="entry-form"><option value="0"><?php esc_html_e( 'All forms', 'logical-forms' ); ?></option>
	<?php
	// Page through forms so sites with more than 100 do not lose access to their picker.
	$form_page = 1;
	$found     = false;
	do {
		$forms = API::query_forms(
			[
				'page'     => $form_page,
				'per_page' => 100,
			]
		);

		if ( is_wp_error( $forms ) ) {
			break;
		}

		foreach ( $forms['items'] as $choice ) {
			$found = $found || $choice['id'] === $state['form_id'];
			echo '<option value="' . esc_attr( (string) $choice['id'] ) . '"' . selected( $state['form_id'], $choice['id'], false ) . '>' . esc_html( $choice['title'] ) . '</option>';
		}

		++$form_page;
	} while ( ( $form_page - 1 ) * 100 < $forms['total'] );

	if ( $form && ! $found ) {
		echo '<option value="' . esc_attr( (string) $form['id'] ) . '" selected>' . esc_html( $form['title'] ) . '</option>';
	}
	?>
	</select><noscript><button class="button logical-forms-button" type="submit"><?php esc_html_e( 'Choose form', 'logical-forms' ); ?></button></noscript>
</form>
<?php endif; ?>
</div>
<div class="logical-forms-entry-navigation">
<nav class="logical-forms-entry-views" aria-label="<?php esc_attr_e( 'Entry views', 'logical-forms' ); ?>">
	<?php
	$view_labels  = [
		'inbox'  => __( 'Inbox', 'logical-forms' ),
		'unread' => __( 'Unread', 'logical-forms' ),
		'spam'   => __( 'Spam', 'logical-forms' ),
		'trash'  => __( 'Trash', 'logical-forms' ),
	];
	$count_values = [
		'per_page' => 1,
		'include'  => 'summary',
	];

	foreach ( $view_labels as $view => $label ) {
		$next_values = [
			'view'  => $view,
			'paged' => 1,
		];
		$next        = array_replace( $state, $next_values );
		$args        = Screen::query_args( $next, $form );
		$count       = is_wp_error( $args ) ? $args : API::query_entries(
			array_replace( $args, $count_values )
		);
		echo '<a href="' . esc_url( Screen::url( $next ) ) . '"' . ( $view === $state['view'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . ( is_wp_error( $count ) ? '' : ' <span>' . esc_html( (string) $count['total'] ) . '</span>' ) . '</a>';
	}
	?>
</nav>
<div class="logical-forms-entry-navigation-tools">
<details class="logical-forms-entry-tool logical-forms-entry-filter-more" name="logical-forms-entry-tools"<?php echo $filters_open ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Filters', 'logical-forms' ); ?>
			<?php
			if ( $filter_count ) :
				?>
				<span class="logical-forms-entry-filter-count"><?php echo esc_html( (string) $filter_count ); ?></span><?php endif; ?></summary>
			<form id="logical-forms-entry-filter-form" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="logical-forms-entry-tool-panel">
				<input type="hidden" name="page" value="logical-forms-entries">
				<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $state['form_id'] ); ?>">
				<input type="hidden" name="view" value="<?php echo esc_attr( $state['view'] ); ?>">
				<?php if ( 'form' === $state['context'] ) : ?>
				<input type="hidden" name="context" value="form">
				<?php endif; ?>
				<div class="logical-forms-entry-filter-fields">
					<?php if ( $form ) : ?>
					<label for="entry-field"><?php esc_html_e( 'Search field', 'logical-forms' ); ?>
						<select name="field" id="entry-field"><option value="0"><?php esc_html_e( 'Summary fields', 'logical-forms' ); ?></option>
						<?php
						$registry = Loader::fields();

						foreach ( $form['definition']['fields'] as $field_id => $field ) {
							$provider = null !== $registry ? $registry->get( $field['type'] ) : null;

							if ( null !== $provider && $provider->is_display_only() ) {
								continue;
							}

							echo '<option value="' . esc_attr( (string) $field_id ) . '"' . selected( $state['field'], $field_id, false ) . '>' . esc_html( $this->formatter->label( $field, '#' . $field_id ) ) . '</option>';
						}
						?>
						</select>
					</label>
					<label for="entry-compare"><?php esc_html_e( 'Match', 'logical-forms' ); ?>
						<select id="entry-compare" name="compare">
						<?php
						$key_labels = [
							'contains'    => __( 'Contains', 'logical-forms' ),
							'starts_with' => __( 'Starts with', 'logical-forms' ),
							'='           => __( 'Equals', 'logical-forms' ),
						];

						foreach ( $key_labels as $key => $label ) {
							echo '<option value="' . esc_attr( $key ) . '"' . selected( $state['compare'], $key, false ) . '>' . esc_html( $label ) . '</option>';
						}
						?>
						</select>
					</label>
					<noscript class="logical-forms-entry-filter-value">
						<p><?php esc_html_e( 'After changing Search field or Match, update the controls to load available choices. Choose Custom value to search a saved value that is not listed.', 'logical-forms' ); ?></p>
						<button class="button logical-forms-button" type="submit" name="refresh_filters" value="1"><?php esc_html_e( 'Update controls', 'logical-forms' ); ?></button>
					</noscript>
					<div class="logical-forms-entry-filter-value" data-entry-filter-value>
						<label for="entry-choice" class="logical-forms-entry-value-control" data-entry-choice-control<?php echo $value_choices ? '' : ' hidden'; ?>><?php esc_html_e( 'Value', 'logical-forms' ); ?>
							<select name="search_choice" id="entry-choice"<?php disabled( ! $value_choices ); ?>>
								<option value=""><?php esc_html_e( 'Choose a value', 'logical-forms' ); ?></option>
								<?php foreach ( $value_choices as $choice ) : ?>
								<option value="<?php echo esc_attr( 'value:' . $choice['value'] ); ?>"<?php selected( $choice_value, 'value:' . $choice['value'] ); ?>><?php echo esc_html( $choice['label'] ); ?></option>
								<?php endforeach; ?>
								<option value="custom"<?php selected( $choice_value, 'custom' ); ?>><?php esc_html_e( 'Custom value…', 'logical-forms' ); ?></option>
							</select>
						</label>
						<input type="hidden" name="choice_field" value="<?php echo esc_attr( (string) $state['field'] ); ?>"<?php disabled( ! $value_choices ); ?>>
						<label for="entry-search" class="logical-forms-entry-value-control" data-entry-text-control>
							<span data-entry-value-label data-value-label="<?php esc_attr_e( 'Value', 'logical-forms' ); ?>" data-custom-label="<?php esc_attr_e( 'Custom value', 'logical-forms' ); ?>"><?php echo esc_html( $value_choices ? __( 'Custom value', 'logical-forms' ) : __( 'Value', 'logical-forms' ) ); ?></span>
							<input id="entry-search" name="search" type="search" value="<?php echo esc_attr( $state['search'] ); ?>" maxlength="500" placeholder="<?php esc_attr_e( 'Enter a saved value…', 'logical-forms' ); ?>">
						</label>
					</div>
						<?php foreach ( $filter_choices as $field_id => $choices ) : ?>
					<template data-entry-choice-field="<?php echo esc_attr( (string) $field_id ); ?>">
						<option value=""><?php esc_html_e( 'Choose a value', 'logical-forms' ); ?></option>
							<?php foreach ( $choices as $choice ) : ?>
						<option value="<?php echo esc_attr( 'value:' . $choice['value'] ); ?>"><?php echo esc_html( $choice['label'] ); ?></option>
						<?php endforeach; ?>
						<option value="custom"><?php esc_html_e( 'Custom value…', 'logical-forms' ); ?></option>
					</template>
					<?php endforeach; ?>
					<?php endif; ?>
					<label for="entry-after"><?php esc_html_e( 'From', 'logical-forms' ); ?><input id="entry-after" type="date" name="after" value="<?php echo esc_attr( $state['after'] ); ?>"></label>
					<label for="entry-before"><?php esc_html_e( 'Through', 'logical-forms' ); ?><input id="entry-before" type="date" name="before" value="<?php echo esc_attr( $state['before'] ); ?>"></label>
					<label for="entry-size"><?php esc_html_e( 'Per page', 'logical-forms' ); ?><input id="entry-size" name="per_page" type="number" min="1" max="100" value="<?php echo esc_attr( (string) $state['per_page'] ); ?>"></label>
				</div>
				<div class="logical-forms-entry-tool-footer">
					<button class="button logical-forms-button" type="submit"><?php esc_html_e( 'Apply filters', 'logical-forms' ); ?></button>
					<a class="logical-forms-entry-reset" href="
					<?php
					echo esc_url(
						Screen::url(
							[
								'form_id' => $state['form_id'],
								'context' => $state['context'],
							]
						)
					);
					?>
					"><?php esc_html_e( 'Reset', 'logical-forms' ); ?></a>
				</div>
			</form>
		</details>
<?php if ( $form ) : ?>
<a class="button logical-forms-button" href="<?php echo esc_url( Tools::entry_url( $state, $form ) ); ?>"><?php esc_html_e( 'Export entries', 'logical-forms' ); ?></a>
<?php endif; ?>
</div>
</div>
<section class="logical-forms-entry-list-panel">
<?php if ( $form ) : ?>
<form id="logical-forms-entry-columns-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php
	// Table toolbar controls target this separate form to avoid nesting bulk POSTs.
	Screen::hidden( $state );
	wp_nonce_field( 'lforms_entry_columns_' . $form['id'] );
	?>
	<input type="hidden" name="command" value="columns">
</form>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-entry-command>
	<?php
	Screen::hidden( $state );
	wp_nonce_field( 'lforms_entries_bulk' );
	?>
	<?php if ( 'trash' === $state['view'] ) : ?>
	<label class="logical-forms-entry-confirm"><input type="checkbox" name="confirm_delete" value="yes"> <?php esc_html_e( 'I confirm permanent deletion of selected entries. This cannot be undone.', 'logical-forms' ); ?></label>
	<?php endif; ?>
	<?php $this->display(); ?>
</form>
</section>
