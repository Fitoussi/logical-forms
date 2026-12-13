<?php
/**
 * Contract for a display-only field that starts a review step.
 *
 * @package LogicalForms
 */

namespace LogicalForms\Fields;

use LogicalForms\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Let the field provider render a summary from the current request's values.
 */
// phpcs:disable PSR2.Classes.ClassDeclaration.CloseBraceAfterBody -- Workspace interfaces use a blank line before the closing brace.
interface ReviewStep {

	/**
	 * Render escaped HTML for the current review.
	 *
	 * @param Form   $model Current form.
	 * @param array  $resolved Normalized candidates and conditional visibility.
	 * @param string $upload_owner Verified browser upload owner.
	 *
	 * @return string Escaped review markup.
	 */
	public function render_review( Form $model, array $resolved, string $upload_owner ): string;

}
// phpcs:enable PSR2.Classes.ClassDeclaration.CloseBraceAfterBody
