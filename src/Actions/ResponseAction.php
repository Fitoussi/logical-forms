<?php
/**
 * Synchronous visitor response contract, separate from future task execution.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return data; the frontend adapter alone owns output and navigation.
 */
abstract class ResponseAction extends Action {

	/**
	 * Visitor response policy; the dispatcher validates the prepared descriptor.
	 *
	 * @var string
	 */
	protected string $execution = 'response';
}
