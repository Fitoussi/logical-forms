<?php
/**
 * Review a form and its owned records before permanent deletion.
 *
 * Included by Forms Screen::render() or ::redirect_result(), each in method scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $deletion User-bound reviewed deletion targets, token and return state.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Forms\Screen as FormsScreen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$target_count = count( $deletion['targets'] );
$entry_total  = array_sum( array_column( $deletion['targets'], 'entries' ) );
?>
<dialog id="logical-forms-forms-delete" class="logical-forms-forms logical-forms-forms-delete" aria-labelledby="logical-forms-delete-title" aria-describedby="logical-forms-delete-warning" open>
	<div class="logical-forms-forms-heading">
		<h1 id="logical-forms-delete-title"><?php echo esc_html( _n( 'Delete form permanently', 'Delete forms permanently', $target_count, 'logical-forms' ) ); ?></h1>
	</div>
	<p id="logical-forms-delete-warning"><?php esc_html_e( 'This permanently deletes the forms, their entries, uploaded files, and action history.', 'logical-forms' ); ?></p>
	<ul class="ul-disc">
		<?php foreach ( $deletion['targets'] as $target ) : ?>
			<li>
				<strong><?php echo esc_html( $target['title'] ); ?></strong>
				<?php
				/* translators: %s: Number of entries the form owns. */
				echo esc_html( sprintf( _n( '(%s entry)', '(%s entries)', $target['entries'], 'logical-forms' ), number_format_i18n( $target['entries'] ) ) );
				?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( $target_count > 1 ) : ?>
		<p>
			<?php
			/* translators: %s: Total number of entries across selected forms. */
			echo esc_html( sprintf( _n( '%s entry in total.', '%s entries in total.', $entry_total, 'logical-forms' ), number_format_i18n( $entry_total ) ) );
			?>
		</p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lforms_delete_forms">
		<input type="hidden" name="token" value="<?php echo esc_attr( $deletion['token'] ); ?>">
		<?php wp_nonce_field( 'lforms_forms_delete_' . $deletion['token'], '_wpnonce', false ); ?>
		<div class="logical-forms-delete-actions">
			<a id="logical-forms-delete-cancel" class="button logical-forms-button" href="<?php echo esc_url( FormsScreen::list_url( $deletion['state'] ) ); ?>" autofocus><?php esc_html_e( 'Cancel', 'logical-forms' ); ?></a>
			<button type="submit" class="button logical-forms-button logical-forms-delete-button"><?php esc_html_e( 'Delete permanently', 'logical-forms' ); ?></button>
		</div>
	</form>
</dialog>
