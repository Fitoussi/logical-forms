<?php
/**
 * Optional credit and links below dashboard content.
 *
 * Included by page.php within Framework::render().
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $footer Normalized credit, version and link configuration.
 * @var string $prefix Validated UI class prefix.
 * @var bool $wide Whether the parent page uses the wide layout.
 *
 * @package LogicalForms\Admin\Dashboard
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$credit  = $footer['credit'] ?? [];
$links   = $footer['links'] ?? [];
$new_tab = $footer['new_tab'] ?? false;
?>
<footer class="<?php echo esc_attr( $prefix . '-dashboard-footer' . ( $wide ? ' ' . $prefix . '-dashboard-footer--wide' : '' ) ); ?>">
	<div class="<?php echo esc_attr( $prefix . '-dashboard-footer-inner' ); ?>">
		<?php if ( $credit ) : ?>
			<a class="<?php echo esc_attr( $prefix . '-dashboard-footer-credit' ); ?>" href="<?php echo esc_url( $credit['url'] ); ?>"
			<?php if ( $new_tab ) : ?>
				target="_blank" rel="noopener"
			<?php endif; ?>>
				<?php if ( isset( $credit['logo_url'] ) ) : ?>
					<img src="<?php echo esc_url( $credit['logo_url'] ); ?>" width="22" height="22" alt="">
				<?php endif; ?>
				<span><?php echo esc_html( $credit['label'] ); ?></span>
			</a>
		<?php endif; ?>
		<?php if ( ! empty( $footer['version'] ) ) : ?>
			<span class="<?php echo esc_attr( $prefix . '-dashboard-footer-version' ); ?>">
				<?php
				/* translators: %s: Installed plugin version. */
				echo esc_html( sprintf( __( 'Version %s', 'logical-forms' ), $footer['version'] ) );
				?>
			</span>
		<?php endif; ?>
		<?php if ( $links ) : ?>
			<ul class="<?php echo esc_attr( $prefix . '-dashboard-footer-links' ); ?>">
				<?php foreach ( $links as $footer_link ) : ?>
					<li>
						<a href="<?php echo esc_url( $footer_link['url'] ); ?>"
							<?php if ( isset( $footer_link['aria_label'] ) ) : ?>
								aria-label="<?php echo esc_attr( $footer_link['aria_label'] ); ?>"
							<?php endif; ?>
						<?php if ( $new_tab ) : ?>
							target="_blank" rel="noopener"
							<?php endif; ?>>
							<?php echo esc_html( $footer_link['label'] ); ?>
							<?php if ( isset( $footer_link['icon_class'] ) ) : ?>
								<span class="<?php echo esc_attr( $footer_link['icon_class'] ); ?>" aria-hidden="true"></span>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</footer>
