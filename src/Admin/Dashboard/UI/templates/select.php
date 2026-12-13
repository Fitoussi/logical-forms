<?php
/**
 * Complete select field with optional shared label, help and error partials.
 *
 * Included by Controls::render() in its instance scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $control Normalized select metadata and choices.
 * @var string $shared_templates Fixed shared-partial directory.
 * @var object $this Controls instance providing private presentation helpers.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$selected_values = array_map(
	'strval',
	is_array( $control['value'] ) ? $control['value'] : [ $control['value'] ]
);
$disabled_values = array_map( 'strval', $control['disabled_options'] );
$multiple        = ! empty( $control['attributes']['multiple'] );
?>
<div class="<?php echo esc_attr( $this->field_classes( $control, 'select' ) ); ?>"<?php $this->visibility_attributes( $control['visible_when'] ); ?>>
	<?php require $shared_templates . '/label.php'; ?>
	<?php if ( is_string( $control['empty_name'] ) && '' !== $control['empty_name'] ) : ?>
		<input type="hidden" name="<?php echo esc_attr( $control['empty_name'] ); ?>" value="" <?php disabled( true === ( $control['attributes']['disabled'] ?? false ) ); ?>>
	<?php endif; ?>
	<select<?php $this->attributes( $control['attributes'] ); ?>>
		<?php
		foreach ( $control['options'] as $value => $label ) {
			$grouped = is_array( $label );
			$options = $grouped ? $label : [
				$value => $label,
			];

			if ( $grouped ) {
				?>
				<optgroup label="<?php echo esc_attr( (string) $value ); ?>">
				<?php
			}

			foreach ( $options as $option_value => $option_label ) {
				$selected = in_array( (string) $option_value, $selected_values, true );

				if ( $selected && ! $multiple ) {
					$selected_values = [];
				}

				?>
				<option value="<?php echo esc_attr( (string) $option_value ); ?>" <?php selected( $selected ); ?> <?php disabled( in_array( (string) $option_value, $disabled_values, true ) ); ?>><?php echo esc_html( $option_label ); ?></option>
				<?php
			}

			if ( $grouped ) {
				?>
				</optgroup>
				<?php
			}
		}
		?>
	</select>
	<?php
	require $shared_templates . '/description.php';
	require $shared_templates . '/error.php';
	?>
</div>
