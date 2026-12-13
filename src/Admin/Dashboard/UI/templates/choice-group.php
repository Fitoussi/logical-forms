<?php
/**
 * A labelled radio or checkbox group with native submission.
 *
 * Included by Controls::render() in its instance scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $control Normalized radio/checkbox-group metadata.
 * @var string $shared_templates Fixed shared-partial directory.
 * @var object $this Controls instance providing private presentation helpers.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$radio                         = 'radio' === $control['type'];
$input_type                    = $radio ? 'radio' : 'checkbox';
$selected_values               = array_map( 'strval', (array) $control['value'] );
$attributes                    = $control['attributes'];
$required                      = $radio && true === ( $attributes['required'] ?? false );
$attributes['tabindex']        = $attributes['tabindex'] ?? -1;
$attributes['aria-labelledby'] = $control['id'] . '-label';
unset( $attributes['required'], $attributes['name'] );
$index = 0;
?>
<div class="<?php echo esc_attr( $this->field_classes( $control, $control['type'] ) ); ?>"<?php $this->visibility_attributes( $control['visible_when'] ); ?>>
	<?php require $shared_templates . '/label.php'; ?>
	<fieldset<?php $this->attributes( $attributes ); ?>>
		<?php if ( ! $radio && is_string( $control['empty_name'] ) && '' !== $control['empty_name'] ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $control['empty_name'] ); ?>" value="">
		<?php endif; ?>
		<?php foreach ( $control['options'] as $value => $label ) : ?>
			<?php
			++$index;
			$choice_id = $control['id'] . '-choice-' . $index;
			?>
			<label class="<?php echo esc_attr( $this->css_class( 'config-check' ) ); ?>" for="<?php echo esc_attr( $choice_id ); ?>">
				<input type="<?php echo esc_attr( $input_type ); ?>" id="<?php echo esc_attr( $choice_id ); ?>" name="<?php echo esc_attr( $control['name'] ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" <?php checked( in_array( (string) $value, $selected_values, true ) ); ?><?php echo $required ? ' required' : ''; ?>>
				<span><?php echo esc_html( $label ); ?></span>
			</label>
		<?php endforeach; ?>
	</fieldset>
	<?php
	require $shared_templates . '/description.php';
	require $shared_templates . '/error.php';
	?>
</div>
