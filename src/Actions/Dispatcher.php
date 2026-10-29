<?php
/**
 * Explicit response dispatch for a newly committed frontend submission.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Select one response without adding a background task or an import side effect.
 */
final class Dispatcher {

	/**
	 * Receive the same registry used by configuration validation.
	 *
	 * @param Registry $registry Available providers.
	 */
	public function __construct( private Registry $registry ) {
	}

	/**
	 * Resolve the accepted snapshot, then apply existing bounded response filters.
	 *
	 * @param array $entry Newly accepted entry.
	 * @param array $form Accepted public form context.
	 * @param array $context Verified submission context.
	 * @param array $actions Server-owned accepted configuration snapshot.
	 *
	 * @return array Safe confirmation or generic acceptance fallback.
	 */
	public function after_submission( array $entry, array $form, array $context, array $actions ): array {
		$response = Responses::fallback();
		try {
			$item     = $actions['items'][ $actions['default_confirmation_id'] ];
			$selected = apply_filters( 'logical_forms_confirmation_selected', $item, $entry, $form, $context );
			$selected = is_wp_error( $selected ) ? $selected : apply_filters( 'logical_forms_confirmation_selected_' . $form['id'], $selected, $entry, $form, $context );
			$provider = $this->registry->get( $item['type'] );

			if ( $selected === $item && $item['enabled'] && 'submission.accepted' === $item['event'] && $provider instanceof ResponseAction ) {
				$payload  = $provider->prepare( $item['settings'], $entry, $form );
				$resolved = is_array( $payload ) ? $provider->respond( $payload, $context ) : $payload;
				$resolved = Responses::validate( $resolved );
				$response = is_wp_error( $resolved ) ? $response : $resolved;
			}
		} catch ( \Throwable $failure ) {
			// Already accepted; a provider must never turn a saved entry into failure.
			$response = Responses::fallback();
		}

		try {
			$response = apply_filters( 'logical_forms_confirmation', $response, $entry, $form, $context );
			$response = is_wp_error( $response ) ? $response : apply_filters( 'logical_forms_confirmation_' . $form['id'], $response, $entry, $form, $context );
			$response = Responses::validate( $response );
			return is_wp_error( $response ) ? Responses::fallback() : $response;
		} catch ( \Throwable $failure ) {
			return Responses::fallback();
		}
	}
}
