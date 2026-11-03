<?php
/**
 * Shared icon metadata and rendering acceptance without persistent writes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Fields\Text;
use LogicalForms\Fields\Email;
use LogicalForms\Fields\Registry;
use LogicalForms\UI\Icons;

/**
 * Exercise extension-owned classes without registering a runtime fixture hook.
 */
class LogicalFormsIconQaField extends Text {

	/**
	 * Extension palette classes.
	 *
	 * @var string
	 */
	protected string $icon = 'my-plugin-icon my-plugin-location';
}

$icon_registry = new Registry();
$icon_field = new LogicalFormsIconQaField();
$icon_checks = [
	'Custom classes register'           => true === $icon_registry->register( $icon_field ),
	'Definitions expose custom classes' => 'my-plugin-icon my-plugin-location' === $icon_field->definition()['icon'],
	'Email chooses shared mail'         => 'logical-forms-icon-mail' === ( new Email() )->get_icon(),
	'Icon stays outside saved data'     => ! array_key_exists( 'icon', $icon_field->to_array() ),
	'Custom classes render'             => str_contains( Icons::render( $icon_field->get_icon() ), 'logical-forms-icon my-plugin-icon my-plugin-location' ),
	'Dashicons classes render'          => str_contains( Icons::render( 'dashicons dashicons-email' ), 'logical-forms-icon dashicons dashicons-email' ),
	'Attributes cannot inject markup'   => ! str_contains( Icons::render( '"><script>alert(1)</script>' ), '<script>' ),
	'Decorative markup is hidden'       => str_contains( Icons::render( 'logical-forms-icon-mail' ), 'aria-hidden="true"' ),
];
Icons::enqueue();
Icons::enqueue();
$icon_checks['One stylesheet handle'] = 1 === count( array_keys( wp_styles()->queue, 'logical-forms-icons', true ) );
$icon_checks['Dashicons dependency'] = in_array( 'dashicons', wp_styles()->registered['logical-forms-icons']->deps, true );

foreach ( $icon_checks as $icon_label => $icon_passed ) {
	if ( ! $icon_passed ) {
		throw new RuntimeException( $icon_label );
	}

	echo 'PASS ' . esc_html( $icon_label ) . "\n";
}
