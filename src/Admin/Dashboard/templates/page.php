<?php
/**
 * Shared product shell, registered navigation and the optional settings form.
 *
 * Included by Framework::render() in its instance scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $config Validated dashboard configuration.
 * @var array $view Prepared route, presentation, version and error state.
 * @var object $ui Scoped Dashboard UI Controls instance.
 * @var object $this Framework instance providing private shell helpers.
 *
 * @package LogicalForms\Admin\Dashboard
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$prefix          = $config['ui_prefix'];
$saved_key       = $config['prefix'] . '_saved';
$page_definition = $view['route'] ? $config['pages'][ $view['route']['page'] ] : [];
$page_definition = array_replace_recursive( $page_definition, $view['presentation'] );
$header_style    = $page_definition['header_style'] ?? $config['header_style'];
$show_header     = 'none' !== $header_style;
$compact_header  = 'compact' === $header_style;
$show_heading    = $page_definition['show_heading'] ?? $config['show_heading'];
$show_footer     = $page_definition['show_footer'] ?? $config['show_footer'];
$footer          = $config['footer'];
$wide            = 'wide' === ( $page_definition['width'] ?? '' );
$render_heading  = $page_definition['render_heading'] ?? true;
$heading_actions = ! $compact_header && isset( $page_definition['header_actions'] );
$navigation      = array_replace( $config['navigation'], $page_definition['navigation'] ?? [] );
$sections        = $page_definition['tabs'] ?? [];
$header_tabs     = $sections && $show_header && 'header' === $navigation['sections'];
$sidebar_tabs    = $sections && 'sidebar' === $navigation['sections'];
$child_layout    = 'sidebar' === $navigation['children'];
$content_panel   = $sidebar_tabs && ! $child_layout;
$parent          = $page_definition['tabs'][ $view['route']['tabs'][0] ?? '' ] ?? [];
$has_children    = ! empty( $parent['children'] );
$ui->scope_start();
?>
<?php if ( $show_header ) : ?>
<header class="<?php echo esc_attr( $prefix . '-header' . ( $compact_header ? ' ' . $prefix . '-header--compact' : '' ) ); ?>">
	<div class="<?php echo esc_attr( $prefix . '-brand' ); ?>">
		<?php if ( $config['branding']['logo_url'] ) : ?>
			<img class="<?php echo esc_attr( $prefix . '-product-logo' ); ?>" src="<?php echo esc_url( $config['branding']['logo_url'] ); ?>" alt="">
		<?php endif; ?>
		<span><?php echo esc_html( $config['title'] ); ?></span>
		<?php if ( ! $compact_header ) : ?>
			<small><?php echo esc_html( $config['description'] ); ?></small>
		<?php endif; ?>
	</div>
	<?php if ( $config['header_navigation'] ) : ?>
		<nav class="<?php echo esc_attr( $prefix . '-general-navigation' ); ?>" aria-label="<?php echo esc_attr( $config['title'] ); ?>">
			<?php $this->links( array_intersect_key( $config['pages'], array_flip( $config['header_navigation'] ) ), [], true ); ?>
		</nav>
	<?php endif; ?>
	<?php if ( $header_tabs ) : ?>
		<nav class="<?php echo esc_attr( $prefix . '-tabs' ); ?>" aria-label="<?php echo esc_attr( $page_definition['title'] ); ?>">
			<?php $this->links( $sections ); ?>
		</nav>
	<?php endif; ?>
	<?php if ( $compact_header ) { ?>
		<div class="<?php echo esc_attr( $prefix . '-header-actions' ); ?>"><?php $this->page_actions( $page_definition, 'header_actions' ); ?></div>
	<?php } elseif ( $config['branding']['show_maker'] ) { ?>
		<div class="<?php echo esc_attr( $prefix . '-maker' ); ?>">
			<img src="<?php echo esc_url( trailingslashit( $config['assets']['url'] ) . 'images/settings-symbol.svg' ); ?>" width="34" height="34" alt="">
			<span><small><?php echo esc_html( $config['strings']['maker_label'] ); ?></small><strong>Oddly Logical</strong></span>
		</div>
	<?php } ?>
</header>
<?php endif; ?>
<?php if ( $page_definition['show_navigation'] ?? $config['show_navigation'] ) : ?>
<nav class="<?php echo esc_attr( $prefix . '-navigation' ); ?>" aria-label="<?php echo esc_attr( $config['title'] ); ?>">
	<?php $this->links( $config['pages'], [], true ); ?>
</nav>
<?php endif; ?>
<hr class="wp-header-end">
<?php if ( $sidebar_tabs ) : ?>
<div class="<?php echo esc_attr( $prefix . '-workspace ' . $prefix . '-workspace--sidebar' ); ?>">
	<nav class="<?php echo esc_attr( $prefix . '-sections' ); ?>" aria-label="<?php echo esc_attr( $page_definition['title'] ); ?>">
		<?php $this->links( $sections, [], false, true ); ?>
	</nav>
	<?php if ( $content_panel && $has_children ) : ?>
		<nav class="<?php echo esc_attr( $prefix . '-tabs ' . $prefix . '-tabs--children' ); ?>" aria-label="<?php echo esc_attr( $parent['title'] ); ?>">
			<?php $this->links( $parent['children'], [ $view['route']['tabs'][0] ] ); ?>
		</nav>
	<?php endif; ?>
<?php endif; ?>
<main class="<?php echo esc_attr( $prefix . '-content' . ( $wide ? ' ' . $prefix . '-content--wide' : '' ) ); ?>">
	<?php if ( ( $render_heading && $show_heading ) || $heading_actions ) { ?>
		<div class="<?php echo esc_attr( $prefix . '-page-heading' ); ?>">
			<?php if ( $render_heading ) : ?>
				<h1<?php echo $show_heading ? '' : ' class="screen-reader-text"'; ?>><?php echo esc_html( $page_definition['title'] ?? $config['title'] ); ?></h1>
			<?php endif; ?>
			<?php
			if ( $heading_actions ) {
				$this->page_actions( $page_definition, 'header_actions' );
			}
			?>
		</div>
	<?php } elseif ( $render_heading ) { ?>
		<h1 class="screen-reader-text"><?php echo esc_html( $page_definition['title'] ?? $config['title'] ); ?></h1>
	<?php } ?>
	<?php
	if ( ! empty( $page_definition['description'] ) ) {
		echo '<p class="' . esc_attr( $prefix . '-introduction' ) . '">' . esc_html( $page_definition['description'] ) . '</p>';
	}

	if ( $sections && ! $header_tabs && ! $sidebar_tabs ) {
		$section_actions = $view['ready'] && isset( $page_definition['section_actions'] );

		if ( $section_actions ) {
			echo '<div class="' . esc_attr( $prefix . '-section-bar' ) . '">';
		}
		?>
		<nav class="<?php echo esc_attr( $prefix . '-tabs' ); ?>" aria-label="<?php echo esc_attr( $page_definition['title'] ); ?>">
			<?php $this->links( $sections ); ?>
		</nav>
		<?php

		if ( $section_actions ) {
			$this->page_actions( $page_definition, 'section_actions' );
			echo '</div>';
		}
	}

	if ( $child_layout ) {
		echo '<div class="' . esc_attr( $prefix . '-settings-layout' . ( $has_children ? ' ' . $prefix . '-settings-layout--sidebar' : '' ) ) . '">';
	}

	if ( $has_children && ! $content_panel ) {
		?>
		<nav class="<?php echo esc_attr( $prefix . '-tabs ' . $prefix . '-tabs--children' . ( $child_layout ? ' ' . $prefix . '-settings-sidebar' : '' ) ); ?>" aria-label="<?php echo esc_attr( $parent['title'] ); ?>">
			<?php $this->links( $parent['children'], [ $view['route']['tabs'][0] ] ); ?>
		</nav>
		<?php
	}

	if ( $child_layout ) {
		echo '<div class="' . esc_attr( $prefix . '-settings-content' ) . '">';
	}

	if ( $content_panel ) {
		echo '<div class="' . esc_attr( $prefix . '-settings-content' ) . '">';
	}

	if ( $view['error'] ) {
		$ui->notice( $view['error']->get_error_message(), 'error' );
	} elseif ( isset( $_GET[ $saved_key ] ) && '1' === $_GET[ $saved_key ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Cosmetic read-only feedback; save commands use a route-bound nonce.
		$ui->notice( $config['strings']['saved'], 'success' );
	}

	if ( $view['ready'] ) {
		$automatic_form = isset( $view['node']['save'] );

		if ( $automatic_form ) {
			$form_url = $this->url( $view['route']['page'], $view['route']['tabs'] );
			?>
			<form method="post" action="<?php echo esc_url( $form_url ); ?>" id="<?php echo esc_attr( $ui->id( 'form' ) ); ?>" data-settings-form>
				<input type="hidden" name="<?php echo esc_attr( $this->field( 'action' ) ); ?>" value="save">
				<input type="hidden" name="<?php echo esc_attr( $this->field( 'version' ) ); ?>" value="<?php echo esc_attr( $view['version'] ); ?>">
				<?php wp_nonce_field( $this->nonce_action(), $this->field( 'nonce' ) ); ?>
			<?php
		}

		$this->content( 'render' );

		if ( $automatic_form ) {
			?>
				<div class="<?php echo esc_attr( $prefix . '-save' ); ?>">
					<span class="<?php echo esc_attr( $prefix . '-unsaved' ); ?>" data-settings-dirty role="status" hidden><?php echo esc_html( $config['strings']['unsaved'] ); ?></span>
					<button type="submit" class="<?php echo esc_attr( 'button button-primary ' . $prefix . '-button' ); ?>"><?php echo esc_html( $config['strings']['save'] ); ?></button>
				</div>
			</form>
			<?php
		}

		$this->content( 'after_render' );
	}

	if ( $content_panel ) {
		echo '</div>';
	}

	if ( $child_layout ) {
		echo '</div></div>';
	}
	?>
</main>
<?php if ( $sidebar_tabs ) : ?>
</div>
<?php endif; ?>
<?php
if ( $show_footer && ( ! empty( $footer['credit'] ) || ! empty( $footer['links'] ) ) ) {
	require __DIR__ . '/footer.php';
}
?>
<?php $ui->scope_end(); ?>
