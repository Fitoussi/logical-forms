<?php
/**
 * Disposable local-mail interceptor; copied only during conditional-action QA.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stop only uniquely named QA messages, including a separate recovery request.
 *
 * @param mixed $result Earlier transport result.
 * @param array $mail Prepared WordPress mail.
 *
 * @return mixed Success for QA; unrelated site mail remains untouched.
 */
function logical_forms_conditional_qa_mail( $result, $mail ) {
	return str_starts_with( $mail['subject'], 'LF Conditional QA ' ) ? true : $result;
}

add_filter( 'pre_wp_mail', 'logical_forms_conditional_qa_mail', 10, 2 );
