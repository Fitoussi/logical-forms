<?php
/**
 * Small synchronous challenge-provider boundary.
 *
 * @package LogicalForms\Captcha
 */

namespace LogicalForms\Captcha;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Provider {

	/**
	 * Prepare browser-safe widget configuration without private credentials.
	 *
	 * @param array $options Configured field presentation.
	 *
	 * @return array Public widget options.
	 */
	public function public_options( array $options ): array;

	/**
	 * Redeem a token before entry persistence, outside database locks.
	 *
	 * @param string $token Browser-only challenge token.
	 * @param array  $context Expected action and operation identity.
	 *
	 * @return true|\WP_Error Verification outcome.
	 */
	public function verify( string $token, array $context );
}
