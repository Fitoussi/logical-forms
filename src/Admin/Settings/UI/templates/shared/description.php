<?php
/**
 * Escaped description and explicitly supplied help links.
 *
 * @package LogicalForms\Admin\Settings\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '' === $control['description'] && ! $control['description_links'] ) {
	return;
}
?>
<p class="<?php echo esc_attr( $this->css_class( 'config-help' ) ); ?>" id="<?php echo esc_attr( $control['id'] . '-help' ); ?>">
	<?php
	echo esc_html( $control['description'] );

	foreach ( $control['description_links'] as $help_link ) {
		?>
		<a href="<?php echo esc_url( $help_link['url'] ); ?>"><?php echo esc_html( $help_link['label'] ); ?></a>
		<?php
	}
	?>
</p>
