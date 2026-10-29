<?php
/**
 * Pure task preparation followed by durable intents inside an owned transaction.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plan only newly accepted submissions or explicit protected resend commands.
 */
final class Planner {

	/**
	 * Receive the shared catalog.
	 *
	 * @param Registry $registry Registered providers.
	 */
	public function __construct( private Registry $registry ) {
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
		$runs = [];

		foreach ( $form['definition']['actions']['items'] as $action ) {
			if ( 'confirmations' === $action['area'] || ! $action['enabled'] || ( null !== $only && $only !== $action['id'] ) ) {
				continue;
			}

			$provider = $this->registry->get( $action['type'] );
			$metadata = $this->registry->all()[ $action['type'] ] ?? [];
			$payload  = null;
			$status   = 'queued';
			$code     = '';
			try {
				if ( ! $provider instanceof TaskAction ) {
					$status = 'blocked';
					$code   = 'provider_unavailable';
				} else {
					$eligible = Hooks::filter( 'logical_forms_action_should_run', true, $form['id'], $action, $entry, $form, $context );

					if ( false === $eligible ) {
						$status = 'skipped';
					} elseif ( true !== $eligible || true !== $this->registry->validate( $action['type'], $action['settings'], $form ) ) {
						$status = 'failed';
						$code   = 'preparation_failed';
					} else {
						$prepared = $provider->prepare( $action['settings'], $entry, $form );

						if ( $provider instanceof Providers\Email && is_array( $prepared ) ) {
							$prepared = Hooks::filter( 'logical_forms_email_message', $prepared, $form['id'], $action, $entry, $form, $context );
						}

						$prepared = is_array( $prepared ) ? Hooks::filter( 'logical_forms_action_payload', $prepared, $form['id'], $action, $entry, $form, $context ) : $prepared;

						if ( ! is_array( $prepared ) || true !== $provider->validate_payload( $prepared ) || false === wp_json_encode( $prepared ) || strlen( wp_json_encode( $prepared ) ) > 262144 ) {
							$status = 'failed';
							$code   = 'preparation_failed';
						} else {
							$payload = $prepared;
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
