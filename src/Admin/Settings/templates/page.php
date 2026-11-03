<?php
/**
 * Shared product shell, registered navigation and the optional settings form.
 *
 * @package LogicalForms\Admin\Settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$prefix          = $config['prefix'];
$page_definition = $view['route'] ? $config['pages'][ $view['route']['page'] ] : [];
$compact_header  = $page_definition['compact_header'] ?? false;
$parent          = $page_definition['tabs'][ $view['route']['tabs'][0] ?? '' ] ?? [];
$has_children    = ! empty( $parent['children'] );
$ui->scope_start();
?>
<header class="<?php echo esc_attr( $prefix . '-header' . ( $compact_header ? ' ' . $prefix . '-header--compact' : '' ) ); ?>">
	<div class="<?php echo esc_attr( $prefix . '-brand' ); ?>">
		<?php if ( $compact_header ) : ?>
			<img src="<?php echo esc_url( trailingslashit( $config['assets']['url'] ) . 'images/settings-symbol.svg' ); ?>" width="25" height="25" alt="">
		<?php endif; ?>
		<span><?php echo esc_html( $config['title'] ); ?></span>
		<?php if ( ! $compact_header ) : ?>
			<small><?php echo esc_html( $config['description'] ); ?></small>
		<?php endif; ?>
	</div>
	<?php if ( $compact_header ) { ?>
		<?php if ( ! empty( $page_definition['tabs'] ) ) { ?>
			<nav class="<?php echo esc_attr( $prefix . '-tabs' ); ?>" aria-label="<?php echo esc_attr( $page_definition['title'] ); ?>">
				<?php $this->links( $page_definition['tabs'] ); ?>
			</nav>
		<?php } ?>
		<div class="<?php echo esc_attr( $prefix . '-header-actions' ); ?>"><?php $this->header_actions( $page_definition ); ?></div>
	<?php } else { ?>
		<div class="<?php echo esc_attr( $prefix . '-maker' ); ?>">
			<img src="<?php echo esc_url( trailingslashit( $config['assets']['url'] ) . 'images/settings-symbol.svg' ); ?>" width="34" height="34" alt="">
			<span><small><?php echo esc_html( $config['strings']['maker_label'] ); ?></small><strong>Oddly Logical</strong></span>
		</div>
	<?php } ?>
</header>
<?php if ( $page_definition['show_navigation'] ?? $config['show_navigation'] ) : ?>
<nav class="<?php echo esc_attr( $prefix . '-navigation' ); ?>" aria-label="<?php echo esc_attr( $config['title'] ); ?>">
	<?php $this->links( $config['pages'], [], true ); ?>
</nav>
<?php endif; ?>
<hr class="wp-header-end">
<main class="<?php echo esc_attr( $prefix . '-content' . ( 'wide' === ( $page_definition['width'] ?? '' ) ? ' ' . $prefix . '-content--wide' : '' ) ); ?>">
	<div class="<?php echo esc_attr( $compact_header ? 'screen-reader-text' : $prefix . '-page-heading' ); ?>">
		<h1><?php echo esc_html( $page_definition['title'] ?? $config['title'] ); ?></h1>
		<?php
		if ( ! $compact_header ) {
			$this->header_actions( $page_definition );
		}
		?>
	</div>
	<?php
	if ( ! empty( $page_definition['description'] ) ) {
		echo '<p class="' . esc_attr( $prefix . '-introduction' ) . '">' . esc_html( $page_definition['description'] ) . '</p>';
	}

	if ( $compact_header ) {
		echo '<div class="' . esc_attr( $prefix . '-settings-layout' . ( $has_children ? ' ' . $prefix . '-settings-layout--sidebar' : '' ) ) . '">';
	}

	if ( ! empty( $page_definition['tabs'] ) ) {
		if ( ! $compact_header ) {
			?>
			<nav class="<?php echo esc_attr( $prefix . '-tabs' ); ?>" aria-label="<?php echo esc_attr( $page_definition['title'] ); ?>">
				<?php $this->links( $page_definition['tabs'] ); ?>
			</nav>
			<?php
		}

		if ( $has_children ) {
			?>
			<nav class="<?php echo esc_attr( $prefix . '-tabs ' . $prefix . '-tabs--children' . ( $compact_header ? ' ' . $prefix . '-settings-sidebar' : '' ) ); ?>" aria-label="<?php echo esc_attr( $parent['title'] ); ?>">
				<?php
				$this->links(
					$parent['children'],
					[
						$view['route']['tabs'][0],
					]
				);
				?>
			</nav>
			<?php
		}
	}

	if ( $compact_header ) {
		echo '<div class="' . esc_attr( $prefix . '-settings-content' ) . '">';
	}

	if ( $view['error'] ) {
		$ui->notice( $view['error']->get_error_message(), 'error' );
	} elseif ( isset( $_GET[ $prefix . '_saved' ] ) && '1' === $_GET[ $prefix . '_saved' ] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Cosmetic read-only feedback; save commands use a route-bound nonce.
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

	if ( $compact_header ) {
		echo '</div></div>';
	}
	?>
</main>
<?php $ui->scope_end(); ?>
