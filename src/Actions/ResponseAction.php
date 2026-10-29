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
	 * Resolve a prepared response without network, writes, output or headers.
	 *
	 * @param array $payload Pure prepared values.
	 * @param array $context Verified submission context.
	 *
	 * @return array|\WP_Error Message or redirect descriptor.
	 */
	abstract public function respond( array $payload, array $context );
}
