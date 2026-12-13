<?php
/**
 * Fixed conditional settings interface; JavaScript owns repeatable rule rows.
 *
 * Included by ConditionsEditor::render() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var int $field_id Configured field or action identity.
 * @var array $group Prepared conditional settings.
 * @var string $target Field, button or action presentation target.
 * @var bool $predicate Whether the target uses predicate-only conditions.
 * @var array $strings Target-specific interface translations.
 * @var string $summary Prepared condition summary.
 *
 * @package LogicalForms
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="logical-forms-conditions-editor" data-conditions-editor data-condition-target="<?php echo esc_attr( $target ); ?>">
	<button type="button" class="logical-forms-condition-trigger" data-condition-manage aria-haspopup="dialog">
		<?php echo Icons::render( 'logical-forms-icon-settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped shared icon markup. ?>
		<span><?php echo esc_html( $strings['title'] ); ?></span>
		<span class="logical-forms-condition-status" data-condition-status data-enabled="<?php echo $group['enabled'] ? 'true' : 'false'; ?>"><?php echo esc_html( $summary ); ?></span>
	</button>
	<dialog class="logical-forms-condition-dialog" data-condition-dialog aria-label="<?php echo esc_attr( $strings['title'] ); ?>">
		<header class="logical-forms-condition-dialog-header">
			<h2 data-condition-title><?php echo esc_html( $strings['title'] ); ?></h2>
			<button type="button" class="logical-forms-condition-dialog-button" data-condition-close><?php echo esc_html( $strings['close'] ); ?></button>
		</header>
		<div class="logical-forms-condition-dialog-body">
			<p class="logical-forms-condition-intro"><?php echo esc_html( $strings['intro'] ); ?></p>
			<?php
			$ui   = new Controls(
				[
					'prefix'   => LFORMS_SLUG,
					'instance' => 'conditions-editor',
				]
			);
			$key  = $predicate ? $target . '-' . $field_id : 'field-' . $field_id . ( 'next' === $target ? '-next' : '' );
			$args = [
				'id'              => $ui->id( $key . '-enabled' ),
				'name'            => $predicate || 'submit' === $target ? null : 'conditions[' . $field_id . '][enabled]',
				'label'           => $strings['enable'],
				'checked'         => $group['enabled'],
				'unchecked_value' => null,
				'attributes'      => [ 'data-condition-key' => 'enabled' ],
			];

			if ( $predicate ) {
				$ui->checkbox( $args );
			} else {
				$ui->toggle( $args );
			}
			?>
			<div data-condition-error role="alert"></div>
			<div data-condition-settings<?php echo $group['enabled'] ? '' : ' hidden'; ?>>
				<div class="logical-forms-condition-sentence">
					<?php if ( ! $predicate ) { ?>
					<select data-condition-key="action" aria-label="<?php echo esc_attr( $strings['show'] ); ?>">
						<option value="show" <?php selected( $group['action'], 'show' ); ?>><?php echo esc_html( $strings['show'] ); ?></option>
						<option value="hide" <?php selected( $group['action'], 'hide' ); ?>><?php echo esc_html( $strings['hide'] ); ?></option>
					</select>
					<?php } ?>
					<span><?php echo esc_html( $strings['when'] ); ?></span>
					<select data-condition-key="relation" aria-label="<?php echo esc_attr( $strings['match'] ); ?>">
						<option value="all" <?php selected( $group['relation'], 'all' ); ?>><?php echo esc_html( $strings['all'] ); ?></option>
						<option value="any" <?php selected( $group['relation'], 'any' ); ?>><?php echo esc_html( $strings['any'] ); ?></option>
					</select>
					<span><?php echo esc_html( $strings['match'] ); ?></span>
				</div>
				<div class="logical-forms-condition-columns" aria-hidden="true"><span><?php echo esc_html( $strings['source'] ); ?></span><span><?php echo esc_html( $strings['comparison'] ); ?></span><span><?php echo esc_html( $strings['value'] ); ?></span></div>
				<div data-condition-rows></div>
				<p class="logical-forms-condition-help"><?php echo esc_html( $strings['help'] ); ?></p>
			</div>
		</div>
		<footer class="logical-forms-condition-dialog-footer"><button type="button" class="logical-forms-condition-dialog-button" data-condition-done><?php echo esc_html( $strings['done'] ); ?></button></footer>
	</dialog>
</div>
