<?php
/**
 * Explicit response dispatch for a newly committed frontend submission.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Conditions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Select one response without adding a background task or an import side effect.
 */
final class Dispatcher {

	/**
	 * Available providers.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Receive the same registry used by configuration validation.
	 *
	 * @param Registry $registry Available providers.
	 */
	public function __construct( Registry $registry ) {
		$this->registry = $registry;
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
		$default  = $actions['items'][ $actions['default_confirmation_id'] ];
		try {
			$eligible = [ $default['id'] => $default ];
			$fields   = null;
			$values   = [];

			foreach ( $actions['order']['confirmations'] as $id ) {
				$item = $actions['items'][ $id ];

				if ( ! $item['enabled'] || $id === $default['id'] || ! Action::conditional_actions_available() ) {
					continue;
				}

				try {
					$provider = $this->registry->create( $item );

					if ( ! $provider instanceof ResponseAction ) {
						continue;
					}

					if ( $provider->get_conditional_logic()['enabled'] && null === $fields ) {
						$fields   = Action::condition_fields( $form );
						$resolved = Conditions::resolve( $fields, $entry['field_values'], $form, false );
						$values   = is_wp_error( $resolved ) ? [] : $resolved['field_values'];
					}

					if ( $provider->matches_conditions( $values, $fields ?? [], $form ) ) {
						$eligible[ $id ] = $item;
					}
				} catch ( \Throwable $failure ) {
					// An unavailable alternative does not prevent the default response.
					continue;
				}
			}

			$item = $default;

			foreach ( $actions['order']['confirmations'] as $id ) {
				if ( isset( $eligible[ $id ] ) ) {
					$item = $eligible[ $id ];
					break;
				}
			}

			$selected = apply_filters( 'logical_forms_confirmation_selected', $item, $entry, $form, $context );
			$selected = is_wp_error( $selected ) ? $selected : apply_filters( 'logical_forms_confirmation_selected_' . $form['id'], $selected, $entry, $form, $context );

			if ( is_array( $selected ) && isset( $eligible[ $selected['id'] ?? 0 ] ) && $eligible[ $selected['id'] ] === $selected ) {
				$response = $this->prepare_response( $selected, $entry, $form );
			} else {
				$response = null;
			}
		} catch ( \Throwable $failure ) {
			// Already accepted; a provider must never turn a saved entry into failure.
			$response = null;
		}

		$response = $response ?? $this->prepare_response( $default, $entry, $form ) ?? Responses::fallback();

		try {
			$response = apply_filters( 'logical_forms_confirmation', $response, $entry, $form, $context );
			$response = is_wp_error( $response ) ? $response : apply_filters( 'logical_forms_confirmation_' . $form['id'], $response, $entry, $form, $context );
			$response = Responses::validate( $response );
			return is_wp_error( $response ) ? Responses::fallback() : $response;
		} catch ( \Throwable $failure ) {
			return Responses::fallback();
		}
	}

	/**
	 * Prepare one response without allowing its failure to escape acceptance.
	 *
	 * @param array $item Selected saved configuration.
	 * @param array $entry Accepted entry.
	 * @param array $form Accepted form snapshot.
	 *
	 * @return array|null Safe descriptor or provider failure.
	 */
	private function prepare_response( array $item, array $entry, array $form ): ?array {
		try {
			$provider = $this->registry->create( $item );
			$payload  = $provider instanceof ResponseAction ? $provider->prepare( $entry, $form ) : null;
			$result   = is_array( $payload ) ? Responses::validate( $payload ) : null;
			return is_array( $result ) ? $result : null;
		} catch ( \Throwable $failure ) {
			return null;
		}
	}
}
