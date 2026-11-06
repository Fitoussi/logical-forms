<?php
/**
 * Fixed pagination controls for the form builder.
 *
 * @package LogicalForms\Admin\Forms\Builder
 */

namespace LogicalForms\Admin\Forms\Builder;

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Forms\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Present form-owned pagination without allocating another saved field.
 */
final class Pagination {

	/**
	 * Render form-owned pagination controls in the builder options panel.
	 *
	 * @param Controls $ui Existing isolated control scope.
	 * @param array    $values Current pagination values.
	 * @param array    $errors Keyed validation feedback.
	 *
	 * @return void
	 */
	public static function render( Controls $ui, array $values = [], array $errors = [] ): void {
		foreach ( Pages::controls() as $key => $control ) {
			$args = [
				'id'         => $ui->id( 'pagination-' . $key ),
				'name'       => 'settings[pagination][' . $key . ']',
				'label'      => $control['label'],
				'value'      => $values[ $key ] ?? $control['default'],
				'error'      => $errors[ 'pagination.' . $key ] ?? '',
				'attributes' => [ 'data-pagination-setting' => $key ],
			];

			if ( isset( $control['options'] ) ) {
				$args['options'] = $control['options'];
				$ui->select( $args );
			} elseif ( is_bool( $control['default'] ) ) {
				$args['checked']         = (bool) $args['value'];
				$args['value']           = '1';
				$args['unchecked_value'] = '0';
				$ui->checkbox( $args );
			} else {
				$args['attributes']['maxlength'] = 1024;
				$ui->input( $args );
			}
		}
	}
}
