<?php
/**
 * Escaped description and explicitly supplied help links.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$description_html = $control['description_html'] ?? '';

if ( '' === $control['description'] && '' === $description_html && ! $control['description_links'] ) {
	return;
}

$description_tag = '' === $description_html ? 'p' : 'div';
?>
<<?php echo esc_attr( $description_tag ); ?> class="<?php echo esc_attr( $this->css_class( 'config-help' ) ); ?>" id="<?php echo esc_attr( $control['id'] . '-help' ); ?>">
	<?php
	if ( '' !== $description_html ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized with the caller's explicit allowed-HTML policy in Controls::render().
		echo $control['description_html'];
	} else {
		echo esc_html( $control['description'] );
	}

	foreach ( $control['description_links'] as $help_link ) {
		?>
		<a href="<?php echo esc_url( $help_link['url'] ); ?>"><?php echo esc_html( $help_link['label'] ); ?></a>
		<?php
	}
	?>
</<?php echo esc_attr( $description_tag ); ?>>
