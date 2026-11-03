<?php
/**
 * Entry navigation, filters and native list table.
 *
 * @package LogicalForms\Admin\Entries
 */

use LogicalForms\Admin\Entries\Screen;
use LogicalForms\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( 'form' !== $state['context'] ) : ?>
<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="lforms-entry-filters">
	<input type="hidden" name="page" value="logical-forms-entries">
	<label for="entry-form"><?php esc_html_e( 'Form', 'logical-forms' ); ?></label>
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
	</select><button class="button lforms-button" type="submit"><?php esc_html_e( 'Choose form', 'logical-forms' ); ?></button>
</form>
<?php endif; ?>
<nav class="lforms-entry-views" aria-label="<?php esc_attr_e( 'Entry views', 'logical-forms' ); ?>">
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
<section class="lforms-entry-list-panel">
<?php if ( $form ) : ?>
<p><a class="button lforms-button" href="<?php echo esc_url( \LogicalForms\Admin\Tools::entry_url( $state, $form ) ); ?>"><?php esc_html_e( 'Export entries', 'logical-forms' ); ?></a></p>
<?php endif; ?>
<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="lforms-entry-filters">
	<input type="hidden" name="page" value="logical-forms-entries"><input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $state['form_id'] ); ?>"><input type="hidden" name="view" value="<?php echo esc_attr( $state['view'] ); ?>">
	<?php if ( 'form' === $state['context'] ) : ?>
	<input type="hidden" name="context" value="form">
	<?php endif; ?>
	<?php if ( $form ) : ?>
	<label class="screen-reader-text" for="entry-search"><?php esc_html_e( 'Search field values', 'logical-forms' ); ?></label><input id="entry-search" name="search" type="search" value="<?php echo esc_attr( $state['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search field values…', 'logical-forms' ); ?>">
	<label class="screen-reader-text" for="entry-field"><?php esc_html_e( 'Search field', 'logical-forms' ); ?></label><select name="field" id="entry-field"><option value="0"><?php esc_html_e( 'Summary fields', 'logical-forms' ); ?></option>
		<?php
		foreach ( $form['definition']['fields'] as $field_id => $field ) {
			if ( \LogicalForms\Loader::fields()?->get( $field['type'] )?->is_display_only() ) {
				continue;
			}

			echo '<option value="' . esc_attr( (string) $field_id ) . '"' . selected( $state['field'], $field_id, false ) . '>' . esc_html( $field['settings']['label'] ?? '#' . $field_id ) . '</option>';
		}
		?>
	</select><label class="screen-reader-text" for="entry-compare"><?php esc_html_e( 'Match', 'logical-forms' ); ?></label><select id="entry-compare" name="compare">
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
	<?php endif; ?>
	<button class="button lforms-button" type="submit"><?php esc_html_e( 'Filter', 'logical-forms' ); ?></button><a class="lforms-entry-reset" href="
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
	<details class="lforms-entry-filter-more"
		<?php
		if ( $state['after'] || $state['before'] || 20 !== $state['per_page'] ) {
			echo ' open';
		}
		?>
	>
		<summary><?php esc_html_e( 'More filters', 'logical-forms' ); ?></summary>
		<div class="lforms-entry-filter-fields">
			<label for="entry-after"><?php esc_html_e( 'From', 'logical-forms' ); ?> <input id="entry-after" type="date" name="after" value="<?php echo esc_attr( $state['after'] ); ?>"></label>
			<label for="entry-before"><?php esc_html_e( 'Through', 'logical-forms' ); ?> <input id="entry-before" type="date" name="before" value="<?php echo esc_attr( $state['before'] ); ?>"></label>
			<label for="entry-size"><?php esc_html_e( 'Per page', 'logical-forms' ); ?> <input id="entry-size" name="per_page" type="number" min="1" max="100" value="<?php echo esc_attr( (string) $state['per_page'] ); ?>"></label>
		</div>
	</details>
</form>
<?php if ( $form ) : ?>
<details class="lforms-entry-columns"><summary><?php esc_html_e( 'Columns', 'logical-forms' ); ?></summary><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php
	Screen::hidden( $state );
	wp_nonce_field( 'lforms_entry_columns_' . $form['id'] );
	echo '<input type="hidden" name="command" value="columns">';
	?>
	<p><?php esc_html_e( 'Choose up to three summary fields. These preferences apply only to your account.', 'logical-forms' ); ?></p>
	<?php
	foreach ( $form['definition']['fields'] as $field_id => $field ) {
		if ( \LogicalForms\Loader::fields()?->get( $field['type'] )?->is_display_only() ) {
			continue;
		}

		echo '<label><input type="checkbox" name="columns[]" value="' . esc_attr( (string) $field_id ) . '"' . checked( in_array( $field_id, Screen::columns( $form ), true ), true, false ) . '> ' . esc_html( $field['settings']['label'] ?? '#' . $field_id ) . '</label> ';
	}
	?>
	<button class="button lforms-button" type="submit"><?php esc_html_e( 'Save columns', 'logical-forms' ); ?></button>
</form></details>
<?php endif; ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-entry-command>
	<?php
	Screen::hidden( $state );
	wp_nonce_field( 'lforms_entries_bulk' );
	?>
	<?php if ( 'trash' === $state['view'] ) : ?>
	<label class="lforms-entry-confirm"><input type="checkbox" name="confirm_delete" value="yes"> <?php esc_html_e( 'I confirm permanent deletion of selected entries. This cannot be undone.', 'logical-forms' ); ?></label>
	<?php endif; ?>
	<?php $this->display(); ?>
</form>
</section>
