<?php
/**
 * Shared dialog shell; registered presentations remain inert until opened.
 *
 * Included by Modal::render() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $items Registered modal presentations sanitized by Modal::register().
 *
 * @package LogicalForms
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<dialog id="logical-forms-modal" class="logical-forms-modal" aria-labelledby="logical-forms-modal-title">
	<button type="button" class="logical-forms-modal-close" data-logical-forms-modal-close aria-label="<?php esc_attr_e( 'Close dialog', 'logical-forms' ); ?>" autofocus><?php echo Icons::render( 'logical-forms-icon-close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped decorative icon. ?></button>
	<div data-logical-forms-modal-body></div>
</dialog>
<?php foreach ( $items as $key => $item ) : ?>
	<template data-logical-forms-modal-content="<?php echo esc_attr( $key ); ?>">
		<header class="logical-forms-modal-header"><?php echo esc_html( $item['header'] ); ?></header>
		<div class="logical-forms-modal-layout<?php echo '' === $item['visual'] ? ' logical-forms-modal-layout--text' : ''; ?>">
			<div>
				<?php if ( '' !== $item['label'] ) : ?>
					<p class="logical-forms-modal-label"><?php echo esc_html( $item['label'] ); ?>
					<?php
					if ( '' !== $item['badge'] ) :
						?>
						<span><?php echo esc_html( $item['badge'] ); ?></span><?php endif; ?></p>
				<?php endif; ?>
				<h2 id="logical-forms-modal-title"><?php echo esc_html( $item['title'] ); ?></h2>
				<?php if ( '' !== $item['intro'] ) : ?>
					<p id="logical-forms-modal-intro"><?php echo esc_html( $item['intro'] ); ?></p>
				<?php endif; ?>
				<?php echo $item['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Modal::register() applies wp_kses_post() to caller-owned HTML. ?>
			</div>
			<?php if ( '' !== $item['visual'] ) : ?>
				<div class="logical-forms-modal-visual"><?php echo $item['visual']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Modal::register() applies wp_kses_post() to caller-owned HTML. ?></div>
			<?php endif; ?>
		</div>
		<?php if ( '' !== $item['footer'] || $item['action'] ) : ?>
			<footer class="logical-forms-modal-footer">
				<p><?php echo esc_html( $item['footer'] ); ?></p>
				<?php if ( ! empty( $item['action']['post'] ) ) : ?>
					<form class="logical-forms-modal-post" method="post" action="<?php echo esc_url( $item['action']['post']['url'] ); ?>">
						<?php foreach ( $item['action']['post']['fields'] as $name => $value ) : ?>
							<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
						<?php endforeach; ?>
						<button type="submit" class="logical-forms-modal-action"><?php echo esc_html( $item['action']['label'] ); ?></button>
						<p data-logical-forms-modal-status role="status" aria-live="polite" tabindex="-1" hidden></p>
					</form>
				<?php endif; ?>
				<?php if ( $item['action'] && empty( $item['action']['post'] ) ) : ?>
					<a class="logical-forms-modal-action" href="<?php echo esc_url( $item['action']['url'] ); ?>"<?php echo $item['action']['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
						<?php echo esc_html( $item['action']['label'] ); ?>
						<?php if ( $item['action']['new_tab'] ) : ?>
							<?php echo Icons::render( 'logical-forms-icon-external-link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped decorative icon. ?><span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'logical-forms' ); ?></span>
						<?php endif; ?>
					</a>
				<?php endif; ?>
			</footer>
		<?php endif; ?>
	</template>
<?php endforeach; ?>
