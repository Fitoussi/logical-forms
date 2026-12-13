<?php
/**
 * Escaped description and explicitly supplied help links.
 *
 * Included by Controls type templates within Controls::render().
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $control Normalized description, sanitized rich HTML and validated help links.
 * @var object $this Controls instance providing scoped CSS classes.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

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
