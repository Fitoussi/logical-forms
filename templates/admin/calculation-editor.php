<?php
/**
 * Number field Calculation settings in the builder.
 *
 * Included by Number::render_builder_settings() in its instance scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $schema Available calculation setting declarations.
 * @var array $errors Prepared builder validation messages.
 * @var object $ui Scoped Dashboard UI Controls instance.
 * @var object $this Number field instance providing its ID and setting renderer.
 *
 * @package LogicalForms
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\UI\Icons;
use LogicalForms\Admin\HelpLinks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dialog_title = __( 'Calculation', 'logical-forms' );
$picker_id    = $ui->id( 'field-' . $this->get_id() . '-formula-picker' );
$operators    = [
	'+' => [ '+', __( 'Add', 'logical-forms' ) ],
	'-' => [ '−', __( 'Subtract', 'logical-forms' ) ],
	'*' => [ '×', __( 'Multiply', 'logical-forms' ) ],
	'/' => [ '÷', __( 'Divide', 'logical-forms' ) ],
	'%' => [ '%', __( 'Percentage (divide by 100)', 'logical-forms' ) ],
	'(' => [ '(', __( 'Open parenthesis', 'logical-forms' ) ],
	')' => [ ')', __( 'Close parenthesis', 'logical-forms' ) ],
	'.' => [ '.', __( 'Decimal point', 'logical-forms' ) ],
];
?>
<div class="logical-forms-calculation-editor" data-calculation-editor>
	<button type="button" class="logical-forms-calculation-trigger" data-calculation-open aria-haspopup="dialog">
		<?php echo Icons::render( 'logical-forms-icon-number' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped shared icon markup. ?>
		<span><?php echo esc_html( $dialog_title ); ?></span>
		<span class="logical-forms-calculation-status" data-calculation-status></span>
	</button>
	<dialog class="logical-forms-calculation-dialog" data-calculation-dialog aria-label="<?php echo esc_attr( $dialog_title ); ?>">
		<header class="logical-forms-calculation-dialog-header">
			<h2><?php echo esc_html( $dialog_title ); ?></h2>
			<button type="button" class="logical-forms-calculation-button" data-calculation-close><?php esc_html_e( 'Close', 'logical-forms' ); ?></button>
		</header>
		<div class="logical-forms-calculation-dialog-body">
			<?php
			HelpLinks::render(
				[
					[
						'label' => __( 'Calculation syntax and examples', 'logical-forms' ),
						'url'   => 'https://logicalforms.io/docs/number-calculations/',
					],
				]
			);
			?>
			<?php $this->render_builder_setting( $ui, 'calculation_enabled', $schema['calculation_enabled'], $schema, $errors ); ?>
			<div data-calculation-settings hidden>
				<div class="logical-forms-calculation-formula">
					<div class="logical-forms-calculation-toolbar">
						<div class="logical-forms-calculation-operators" role="group" aria-label="<?php esc_attr_e( 'Formula operators', 'logical-forms' ); ?>">
							<?php foreach ( $operators as $operator => $details ) { ?>
								<button type="button" class="logical-forms-calculation-button" data-calculation-operator="<?php echo esc_attr( $operator ); ?>" aria-label="<?php echo esc_attr( $details[1] ); ?>" title="<?php echo esc_attr( $details[1] ); ?>"><?php echo esc_html( $details[0] ); ?></button>
							<?php } ?>
						</div>
						<div class="logical-forms-merge-tags logical-forms-calculation-picker" data-calculation-picker>
							<button type="button" class="logical-forms-calculation-button" data-merge-open aria-haspopup="dialog" aria-expanded="false" aria-controls="<?php echo esc_attr( $picker_id ); ?>"><?php esc_html_e( 'Insert field', 'logical-forms' ); ?></button>
							<div class="logical-forms-merge-panel" id="<?php echo esc_attr( $picker_id ); ?>" data-merge-panel hidden role="dialog" aria-label="<?php esc_attr_e( 'Insert a field', 'logical-forms' ); ?>">
								<div class="logical-forms-merge-heading"><strong><?php esc_html_e( 'Insert a field', 'logical-forms' ); ?></strong><button type="button" data-merge-close aria-label="<?php esc_attr_e( 'Close field picker', 'logical-forms' ); ?>">×</button></div>
								<input type="search" data-merge-search placeholder="<?php esc_attr_e( 'Search by name or field ID…', 'logical-forms' ); ?>" aria-label="<?php esc_attr_e( 'Search fields by name or ID', 'logical-forms' ); ?>" autocomplete="off">
								<div class="logical-forms-merge-results">
									<div data-calculation-fields></div>
									<p data-merge-empty hidden role="status"><?php esc_html_e( 'No matching Number fields.', 'logical-forms' ); ?></p>
								</div>
							</div>
						</div>
					</div>
					<?php $this->render_builder_setting( $ui, 'formula', $schema['formula'], $schema, $errors ); ?>
					<button type="button" class="logical-forms-calculation-button" data-calculation-validate><?php esc_html_e( 'Validate formula', 'logical-forms' ); ?></button>
					<div data-calculation-feedback role="status"><p></p></div>
				</div>
				<div class="logical-forms-calculation-rounding">
					<?php $this->render_builder_setting( $ui, 'calculation_places', $schema['calculation_places'], $schema, $errors ); ?>
				</div>
			</div>
		</div>
		<footer class="logical-forms-calculation-dialog-footer">
			<button type="button" class="logical-forms-calculation-button" data-calculation-done><?php esc_html_e( 'Done', 'logical-forms' ); ?></button>
		</footer>
	</dialog>
</div>
