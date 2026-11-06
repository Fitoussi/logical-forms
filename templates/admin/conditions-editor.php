<?php
/**
 * Fixed conditional settings interface; JavaScript owns repeatable rule rows.
 *
 * @package LogicalForms
 */

use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="lforms-conditions-editor" data-conditions-editor data-condition-target="<?php echo esc_attr( $target ); ?>">
	<button type="button" class="lforms-condition-trigger" data-condition-manage aria-haspopup="dialog">
		<?php echo Icons::render( 'logical-forms-icon-settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped shared icon markup. ?>
		<span><?php echo esc_html( $strings['title'] ); ?></span>
		<span class="lforms-condition-status" data-condition-status><?php echo esc_html( $summary ); ?></span>
	</button>
	<dialog class="lforms-condition-dialog" data-condition-dialog aria-label="<?php echo esc_attr( $strings['title'] ); ?>">
		<header class="lforms-condition-dialog-header">
			<h2><?php echo esc_html( $strings['title'] ); ?></h2>
			<button type="button" class="lforms-condition-dialog-button" data-condition-close><?php echo esc_html( $strings['close'] ); ?></button>
		</header>
		<div class="lforms-condition-dialog-body">
			<p class="lforms-condition-intro"><?php echo esc_html( $strings['intro'] ); ?></p>
			<?php
			$ui = new \LogicalForms\Admin\Dashboard\UI\Controls(
				[
					'prefix'   => 'lforms',
					'instance' => 'conditions-editor',
				]
			);

			if ( $predicate ) {
				echo '<label class="lforms-config-check"><input type="checkbox" data-condition-key="enabled"' . checked( $group['enabled'], true, false ) . '><span>' . esc_html( $strings['enable'] ) . '</span></label>';
			} else {
				$ui->toggle(
					[
						'id'              => $ui->id( 'field-' . $field_id . ( 'next' === $target ? '-next' : '' ) . '-enabled' ),
						'name'            => $predicate ? '' : 'conditions[' . $field_id . '][enabled]',
						'label'           => $strings['enable'],
						'checked'         => $group['enabled'],
						'unchecked_value' => null,
						'attributes'      => [ 'data-condition-key' => 'enabled' ],
					]
				);
			}
			?>
			<div data-condition-settings<?php echo $group['enabled'] ? '' : ' hidden'; ?>>
				<div class="lforms-condition-sentence">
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
				<div class="lforms-condition-columns" aria-hidden="true"><span><?php echo esc_html( $strings['source'] ); ?></span><span><?php echo esc_html( $strings['comparison'] ); ?></span><span><?php echo esc_html( $strings['value'] ); ?></span></div>
				<div data-condition-rows></div>
				<p class="lforms-condition-help"><?php echo esc_html( $strings['help'] ); ?></p>
			</div>
		</div>
		<footer class="lforms-condition-dialog-footer"><button type="button" class="lforms-condition-dialog-button" data-condition-done><?php echo esc_html( $strings['done'] ); ?></button></footer>
	</dialog>
</div>
