<?php
/**
 * Pure task preparation followed by durable intents inside an owned transaction.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Notifications\RecipientThrottle;
use LogicalForms\Conditions;
use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Entries\Storage;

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
	 * @param bool     $hold Hold intents until request-only work completes.
	 * @param array    $held Internal existing intents to resolve under owner locks.
	 *
	 * @return array|\WP_Error Persisted runs or storage error.
	 */
	public function save( array $entry, array $form, array $trigger, array $context, ?int $only = null, bool $hold = false, array $held = [] ) {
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
				if ( $hold ) {
					$status = 'blocked';
					$code   = 'request_pending';
				} elseif ( $provider instanceof RequestAction ) {
					$result = $provider->prepare( $entry, $form );
					$status = is_array( $result ) && 'sent' === ( $result['status'] ?? '' ) ? 'sent' : 'skipped';

					if ( is_wp_error( $result ) || ( is_array( $result ) && 'failed' === ( $result['status'] ?? '' ) ) ) {
						$status = 'failed';
						$code   = 'request_failed';
					}
				} elseif ( ! $provider instanceof TaskAction ) {
					$status = 'blocked';
					$code   = 'provider_unavailable';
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

					/**
					 * Filter action eligibility after its conditions; false skips and invalid results fail.
					 *
					 * Hooks: logical_forms_action_should_run and
					 * logical_forms_action_should_run_{$form_id}; global first.
					 * A global WP_Error skips the scoped filter, including for form ID zero.
					 *
					 * @param bool|\WP_Error $eligible Eligibility decision.
					 * @param array $action Action configuration.
					 * @param array $entry Entry, or field_values-only projection for request actions.
					 * @param array $form Form projection.
					 * @param array $context Action context.
					 */
					$eligible = Hooks::apply_filters( 'logical_forms_action_should_run', $matches, $form['id'], $action, $entry, $form, $context );

					if ( false === $eligible ) {
						$status = 'skipped';
						$code   = $matches ? 'execution_veto' : 'conditions_not_met';
					} elseif ( true !== $eligible || true !== $provider->validate_task( $form ) ) {
						$status = 'failed';
						$code   = 'preparation_failed';
					} else {
						$prepared = $provider instanceof Providers\Email ? $provider->prepare( $entry, $form, $event_context ) : $provider->prepare_task( $entry, $form, $trigger, $context );

						if ( $provider instanceof Providers\Email && is_array( $prepared ) ) {
							/**
							 * Filter a prepared Email-provider message before payload validation.
							 *
							 * Hooks: logical_forms_email_message and
							 * logical_forms_email_message_{$form_id}; global first.
							 * A global WP_Error skips the scoped filter, including for form ID zero.
							 *
							 * @param array|\WP_Error $prepared Prepared message.
							 * @param array $action Action configuration.
							 * @param array $entry Entry projection.
							 * @param array $form Form projection.
							 * @param array $context Action context.
							 */
							$prepared = Hooks::apply_filters( 'logical_forms_email_message', $prepared, $form['id'], $action, $entry, $form, $context );
						}

						/**
						 * Filter an array payload before its JSON, size and provider validation.
						 *
						 * Hooks: logical_forms_action_payload and
						 * logical_forms_action_payload_{$form_id}; global first.
						 * A global WP_Error skips the scoped filter, including for form ID zero.
						 *
						 * @param array|\WP_Error $prepared Prepared payload.
						 * @param array $action Action configuration.
						 * @param array $entry Entry projection.
						 * @param array $form Form projection.
						 * @param array $context Action context.
						 */
						$prepared = is_array( $prepared ) ? Hooks::apply_filters( 'logical_forms_action_payload', $prepared, $form['id'], $action, $entry, $form, $context ) : $prepared;

						if (
							! is_array( $prepared )
							|| true !== $provider->validate_prepared_payload( $prepared, $entry, $form )
							|| false === wp_json_encode( $prepared )
							|| strlen( wp_json_encode( $prepared ) ) > RunStorage::MAX_PAYLOAD_BYTES
						) {
							$dependency = is_wp_error( $prepared ) && 'logical_forms_action_dependency' === $prepared->get_error_code();
							$status     = $dependency ? 'blocked' : 'failed';
							$code       = $dependency ? 'dependency_failed' : 'preparation_failed';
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
			$run = isset( $held[ $action['id'] ] )
				? RunStorage::release_submission( $held[ $action['id'] ], $entry, $payload, $status, $code )
				: RunStorage::insert( $action, $entry, $form, $payload, $status, $code, $trigger, $metadata['payload_version'] ?? 1 );

			if ( is_wp_error( $run ) ) {
				return $run;
			}

			$runs[] = $run;
		}

		return $runs;
	}

	/**
	 * Select at most one matching request action before accepting a submission.
	 *
	 * @param array $form Private accepted configuration candidate.
	 * @param array $values Prepared ordinary answers.
	 * @param array $context Verified submitter context.
	 * @return RequestAction|null|\WP_Error Selected action, no action or validation error.
	 */
	public function request_action( array $form, array $values, array $context ) {
		$selected  = null;
		$available = false;

		foreach ( $form['definition']['actions']['items'] as $item ) {
			if ( $item['enabled'] && $this->registry->get( $item['type'] ) instanceof RequestAction ) {
				$available = true;
				break;
			}
		}

		if ( ! $available ) {
			return null;
		}

		$fields   = Action::condition_fields( $form );
		$resolved = Conditions::resolve( $fields, $values, $form, false );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		foreach ( $form['definition']['actions']['items'] as $item ) {
			$provider = $this->registry->create( $item );

			if ( ! $item['enabled'] || ! $provider instanceof RequestAction || ! $provider->applies( $context ) ) {
				continue;
			}

			if ( ! $provider->matches_conditions( $resolved['field_values'], $fields, $form ) ) {
				continue;
			}

			/**
			 * Filter action eligibility after its conditions; false skips and invalid results fail.
			 *
			 * Hooks: logical_forms_action_should_run and
			 * logical_forms_action_should_run_{$form_id}; global first.
			 * A global WP_Error skips the scoped filter, including for form ID zero.
			 *
			 * @param bool|\WP_Error $eligible Eligibility decision.
			 * @param array $action Action configuration.
			 * @param array $entry Entry, or field_values-only projection for request actions.
			 * @param array $form Form projection.
			 * @param array $context Action context.
			 */
			$eligible = Hooks::apply_filters( 'logical_forms_action_should_run', true, $form['id'], $item, [ 'field_values' => $values ], $form, $context );

			if ( false === $eligible ) {
				continue;
			}

			if ( true !== $eligible || $selected ) {
				return new \WP_Error( 'logical_forms_request_actions', __( 'The form has conflicting submission actions. Contact the site administrator.', 'logical-forms' ) );
			}

			$valid = $provider->validate( $form );
			$valid = true === $valid ? $provider->validate_request( $values, $form, $context ) : $valid;

			if ( true !== $valid ) {
				return is_wp_error( $valid ) ? $valid : Storage::error();
			}

			$selected = $provider;
		}

		return $selected;
	}

	/**
	 * Attribute a proven account and resolve held tasks before any worker wakeup.
	 *
	 * @param array $entry Newly accepted guest entry.
	 * @param array $form Frozen private form configuration.
	 * @param array $trigger Original submission occurrence.
	 * @param array $context Verified submission context.
	 * @param array $runs Held task records.
	 * @param int   $user_id New owner proven by the request action, or zero on failure.
	 * @return array|\WP_Error Current entry and resolved tasks.
	 */
	public function complete_request( array $entry, array $form, array $trigger, array $context, array $runs, int $user_id ) {
		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;
		try {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Lock the accepted snapshot before resolving held intents.
			$version = $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM %i WHERE id=%d AND status=%s FOR UPDATE', Installer::table(), $form['id'], 'active' ) );
			$row     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', Installer::entries_table(), $entry['id'] ), ARRAY_A );

			if ( (int) $version !== $form['version'] || ! $row || (int) $row['version'] !== $entry['version'] || 'accepted' !== $row['status'] ) {
				return Storage::error();
			}

			if ( $user_id > 0 && 0 === (int) $row['user_id'] ) {
				if ( ! get_userdata( $user_id ) || 'submission' !== $row['origin'] ) {
					return Storage::error();
				}

				$row['user_id'] = $user_id;
				$row['version'] = (int) $row['version'] + 1;
				$changed        = $wpdb->update(
					Installer::entries_table(),
					[
						'user_id' => $user_id,
						'version' => $row['version'],
					],
					[ 'id' => $entry['id'] ]
				);

				if ( 1 !== $changed ) {
					return Storage::error();
				}
			}
			// phpcs:enable WordPress.DB.DirectDatabaseQuery
			$entry    = Storage::decode( $row );
			$held     = array_column( $runs, null, 'action_id' );
			$resolved = $this->save( $entry, $form, $trigger, $context, null, false, $held );

			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}

			$committed = Transaction::commit();
			return $committed ? [
				'entry' => $entry,
				'runs'  => $resolved,
			] : Storage::error();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}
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
			Hooks::run_created( $run );

			if ( 'queued' !== $run['status'] ) {
				Hooks::run_finished( $run );
			}
		}

		if ( $runs ) {
			Runner::wake( $runs );
		}
	}
}
