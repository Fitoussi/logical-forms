<?php
/**
 * Disposable site-local hook fixture; copied to mu-plugins only during QA.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exercise PHP-only checks independently of local browser validation.
 */
final class LogicalFormsNavigationQA {

	/**
	 * Install scoped validation hooks for owned fixtures only.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'logical_forms_page_validation', [ self::class, 'page' ], 10, 4 );
		add_filter( 'logical_forms_submission_validation', [ self::class, 'final_check' ], 10, 4 );
	}

	/**
	 * Reject a syntactically valid email on the second page only in PHP.
	 *
	 * @param mixed $result Existing validation result.
	 * @param array $values Canonical page values.
	 * @param array $form Verified form.
	 * @param array $context Current browser operation.
	 *
	 * @return mixed Same result or test field error.
	 */
	public static function page( $result, $values, $form, $context ) {
		if ( str_starts_with( $form['title'], 'Navigation QA ' ) && 'blocked@example.com' === ( $values[2] ?? '' ) ) {
			return new WP_Error( 'qa_page', 'PHP page rejection', [ 'field_id' => 2 ] );
		}

		return $result;
	}

	/**
	 * Return two page-specific errors after final all-field validation.
	 *
	 * @param mixed $result Existing validation result.
	 * @param array $values Canonical whole-form values.
	 * @param array $form Verified form.
	 * @param array $context Current browser operation.
	 *
	 * @return mixed Existing result or final cross-page errors.
	 */
	public static function final_check( $result, $values, $form, $context ) {
		if ( str_starts_with( $form['title'], 'Navigation QA ' ) && 'cross' === ( $values[6] ?? '' ) ) {
			$error = new WP_Error( 'qa_email', 'Review email on Details', [ 'field_id' => 2 ] );
			$error->add( 'qa_text', 'Review text on Finish', [ 'field_id' => 6 ] );
			return $error;
		}

		return $result;
	}
}

LogicalFormsNavigationQA::register();
