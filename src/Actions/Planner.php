<?php
/**
 * Pure task preparation followed by durable intents inside an owned transaction.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Notifications\RecipientThrottle;
use LogicalForms\Conditions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plan tasks for accepted submissions, confirmed events or explicit resends.
 */
final class Planner {

	/**
	 * Registered providers.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Receive the shared catalog.
	 *
	 * @param Registry $registry Registered providers.
	 */
	public function __construct( Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Persist eligible task intents without external work.
	 *
	 * @param array    $entry Accepted entry.
	 * @param array    $form Private accepted configuration.
	 * @param array    $trigger Reason/key/optional parent.
	 * @param array    $context Verified origin metadata.
	 * @param int|null $only Optional explicit action identity.
	 *
	 * @return array|\WP_Error Persisted runs or storage error.
	 */
	public function save( array $entry, array $form, array $trigger, array $context, ?int $only = null ) {
		$runs          = [];
		$fields        = null;
		$values        = [];
		$event         = $trigger['event'] ?? Events::SUBMISSION;
		$event_context = 'event' === $trigger['reason'] ? $context : [];

		foreach ( $form['definition']['actions']['items'] as $action ) {
			if ( 'confirmations' === $action['area'] || ! $action['enabled'] || $event !== $action['event'] || ( null !== $only && $only !== $action['id'] ) ) {
				continue;
			}

			$provider = $this->registry->create( $action );
			$metadata = $this->registry->all()[ $action['type'] ] ?? [];
			$payload  = null;
			$status   = 'queued';
			$code     = '';
			try {
				if ( ! $provider instanceof TaskAction ) {
					$status = 'blocked';
					$code   = 'provider_unavailable';
				} elseif ( $provider->get_conditional_logic()['enabled'] && ! Action::conditional_actions_available() ) {
					$status = 'skipped';
					$code   = 'action_conditions_unavailable';
				} else {
					$matches = true;

					if ( $provider->get_conditional_logic()['enabled'] ) {
						if ( null === $fields ) {
							$fields   = Action::condition_fields( $form );
							$resolved = Conditions::resolve( $fields, $entry['field_values'], $form, false );
							$values   = is_wp_error( $resolved ) ? [] : $resolved['field_values'];
						}

						$matches = $provider->matches_conditions( $values, $fields, $form );
					}

					$eligible = Hooks::filter( 'logical_forms_action_should_run', $matches, $form['id'], $action, $entry, $form, $context );

					if ( false === $eligible ) {
						$status = 'skipped';
						$code   = $matches ? 'execution_veto' : 'conditions_not_met';
					} elseif ( true !== $eligible || true !== $provider->validate( $form ) ) {
						$status = 'failed';
						$code   = 'preparation_failed';
					} else {
						$prepared = $provider instanceof Providers\Email ? $provider->prepare( $entry, $form, $event_context ) : $provider->prepare( $entry, $form );

						if ( $provider instanceof Providers\Email && is_array( $prepared ) ) {
							$prepared = Hooks::filter( 'logical_forms_email_message', $prepared, $form['id'], $action, $entry, $form, $context );
						}

						$prepared = is_array( $prepared ) ? Hooks::filter( 'logical_forms_action_payload', $prepared, $form['id'], $action, $entry, $form, $context ) : $prepared;

						if (
							! is_array( $prepared )
							|| true !== $provider->validate_payload( $prepared )
							|| false === wp_json_encode( $prepared )
							|| strlen( wp_json_encode( $prepared ) ) > RunStorage::MAX_PAYLOAD_BYTES
						) {
							$status = 'failed';
							$code   = 'preparation_failed';
						} else {
							if ( 'resend' !== $trigger['reason'] && $provider instanceof Providers\Email ) {
								$recipients = $provider->submission_recipients( $prepared );

								if ( $recipients ) {
									$code = RecipientThrottle::reserve( $form['id'], $recipients );
								}
							}

							if ( '' === $code ) {
								$payload = $prepared;
							} else {
								$status = 'skipped';
							}
						}
					}
				}
			} catch ( \Throwable $failure ) {
				$status = 'failed';
				$code   = 'preparation_failed';
			}
			$run = RunStorage::insert( $action, $entry, $form, $payload, $status, $code, $trigger, $metadata['payload_version'] ?? 1 );

			if ( is_wp_error( $run ) ) {
				return $run;
			}

			$runs[] = $run;
		}

		return $runs;
	}

	/**
	 * Notify only after the entry and all its intents committed.
	 *
	 * @param array $runs Created runs.
	 *
	 * @return void
	 */
	public static function committed( array $runs ): void {
		foreach ( $runs as $run ) {
			Hooks::notify( 'created', $run );

			if ( 'queued' !== $run['status'] ) {
				Hooks::notify( 'finished', $run );
			}
		}

		if ( $runs ) {
			Runner::wake( $runs );
		}
	}
}
