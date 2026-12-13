<?php
/**
 * Searchable, keyboard-accessible nonmodal merge-tag picker.
 *
 * Included by MergeTags::render() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var string $editor_id Target editor or textarea ID.
 * @var array $groups Prepared/filtered merge-tag metadata grouped by heading.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\HelpLinks;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$picker_id = $editor_id . '_merge_tags';
?>
<div class="logical-forms-merge-tags" data-merge-tags data-editor-id="<?php echo esc_attr( $editor_id ); ?>">
	<button type="button" class="logical-forms-merge-toggle" data-merge-open hidden aria-label="<?php esc_attr_e( 'Insert a merge tag', 'logical-forms' ); ?>" aria-haspopup="dialog" aria-expanded="false" aria-controls="<?php echo esc_attr( $picker_id ); ?>">
		<?php echo Icons::render( 'logical-forms-icon-merge-tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped shared icon markup. ?>
	</button>
	<div class="logical-forms-merge-panel" id="<?php echo esc_attr( $picker_id ); ?>" data-merge-panel hidden role="dialog" aria-label="<?php esc_attr_e( 'Insert a merge tag', 'logical-forms' ); ?>">
		<div class="logical-forms-merge-heading"><strong><?php esc_html_e( 'Insert a merge tag', 'logical-forms' ); ?></strong><button type="button" data-merge-close aria-label="<?php esc_attr_e( 'Close merge tags', 'logical-forms' ); ?>">×</button></div>
		<label class="screen-reader-text" for="<?php echo esc_attr( $picker_id . '_search' ); ?>"><?php esc_html_e( 'Search merge tags', 'logical-forms' ); ?></label>
		<input id="<?php echo esc_attr( $picker_id . '_search' ); ?>" type="search" data-merge-search placeholder="<?php esc_attr_e( 'Search by name or field ID…', 'logical-forms' ); ?>" autocomplete="off">
		<div class="logical-forms-merge-results" data-merge-results>
			<?php foreach ( $groups as $heading => $tags ) : ?>
			<section data-merge-group><h3><?php echo esc_html( $heading ); ?></h3>
				<?php foreach ( $tags as $merge_tag ) : ?>
				<button type="button" data-merge-value="<?php echo esc_attr( $merge_tag['value'] ); ?>"><span><?php echo esc_html( $merge_tag['label'] ); ?></span><code><?php echo esc_html( $merge_tag['value'] ); ?></code></button>
				<?php endforeach; ?>
			</section>
			<?php endforeach; ?>
			<p data-merge-empty hidden role="status"><?php esc_html_e( 'No matching tags.', 'logical-forms' ); ?></p>
		</div>
		<?php
		HelpLinks::render(
			[
				[
					'label' => __( 'About merge tags', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/merge-tags/',
				],
			]
		);
		?>
	</div>
	<noscript><details><summary><?php esc_html_e( 'Available merge tags', 'logical-forms' ); ?></summary><ul>
		<?php foreach ( $groups as $tags ) : ?>
			<?php foreach ( $tags as $merge_tag ) : ?>
			<li><?php echo esc_html( $merge_tag['label'] ); ?>: <code><?php echo esc_html( $merge_tag['value'] ); ?></code></li>
			<?php endforeach; ?>
		<?php endforeach; ?>
	</ul></details></noscript>
</div>
