<?php
/**
 * Shared global/scoped action hooks and contained postcommit observers.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Activity;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep observer failures from replaying persisted external work.
 */
final class Hooks {

	/**
	 * Apply global then form-scoped filters; preserve explicit errors.
	 *
	 * @param string $name Hook name.
	 * @param mixed  $value Initial result.
	 * @param int    $form_id Owning form.
	 * @param mixed  ...$args Hook context.
	 *
	 * @return mixed Filter result.
	 */
	public static function filter( string $name, $value, int $form_id, ...$args ) {
		$value = apply_filters( $name, $value, ...$args );
		return is_wp_error( $value ) ? $value : apply_filters( $name . '_' . $form_id, $value, ...$args );
	}

	/**
	 * Publish safe metadata after commit; never include payload or transport errors.
	 *
	 * @param string $event Lifecycle suffix.
	 * @param array  $run Full internal or projected run.
	 * @param array  $context Additional safe context.
	 *
	 * @return void
	 */
	public static function notify( string $event, array $run, array $context = [] ): void {
		$record = RunStorage::public_record( $run );

		if ( 'finished' === $event ) {
			try {
				Activity::finished( $record );
			// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Preserve the outcome and continue notifying observers.
			} catch ( \Throwable $failure ) {
				// A history write cannot replay an already committed outcome.
			}
		}

		$hooks = [
			'logical_forms_action_run_' . $event,
			'logical_forms_action_run_' . $event . '_' . $run['form_id'],
		];

		foreach ( $hooks as $hook ) {
			try {
				do_action( $hook, $record, $context );
			} catch ( \Throwable $failure ) {
				// Persisted state is authoritative; continue with the scoped observer.
				continue;
			}
		}
	}
}
