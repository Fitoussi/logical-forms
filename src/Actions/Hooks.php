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
	 * Apply a WordPress filter and its form-scoped variant in that order.
	 *
	 * The scoped tag is {$name}_{$form_id}, including a zero form ID. The global
	 * result feeds the scoped filter; a global WP_Error stops that second call.
	 * Context arguments retain their positional order. Exceptions propagate to
	 * the operation's existing boundary. Call sites document each public hook.
	 *
	 * @param string $name Reviewed logical_forms_* base hook name.
	 * @param mixed  $value Initial result.
	 * @param int    $form_id Owning form.
	 * @param mixed  ...$args Hook context.
	 *
	 * @return mixed Filter result.
	 */
	public static function apply_filters( string $name, $value, int $form_id, ...$args ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Reviewed logical_forms_* base names are documented at their callers.
		$value = apply_filters( $name, $value, ...$args );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The scoped tag adds only the typed form ID to the reviewed base.
		return is_wp_error( $value ) ? $value : apply_filters( $name . '_' . $form_id, $value, ...$args );
	}

	/**
	 * Publish a committed action intent before execution begins.
	 *
	 * Hooks: logical_forms_action_run_created and its _{$form_id} variant.
	 * Both receive the same safe run metadata and context, global first, including
	 * form ID zero. A failed observer cannot prevent the scoped dispatch.
	 *
	 * @param array $run Full internal or projected run.
	 * @param array $context Additional safe context.
	 *
	 * @return void
	 */
	public static function run_created( array $run, array $context = [] ): void {
		$record = RunStorage::public_record( $run );
		self::do_action( 'logical_forms_action_run_created', $record, $context );
		self::do_action( 'logical_forms_action_run_created_' . $run['form_id'], $record, $context );
	}

	/**
	 * Publish a claimed action run before its external execution.
	 *
	 * Hooks: logical_forms_action_run_started and its _{$form_id} variant.
	 * Both receive the same safe run metadata and context, global first, including
	 * form ID zero. Neither observer can replay or interrupt the committed claim.
	 *
	 * @param array $run Full internal or projected run.
	 * @param array $context Additional safe context.
	 *
	 * @return void
	 */
	public static function run_started( array $run, array $context = [] ): void {
		$record = RunStorage::public_record( $run );
		self::do_action( 'logical_forms_action_run_started', $record, $context );
		self::do_action( 'logical_forms_action_run_started_' . $run['form_id'], $record, $context );
	}

	/**
	 * Record finished activity, then publish the committed outcome to observers.
	 *
	 * Hooks: logical_forms_action_run_finished and its _{$form_id} variant.
	 * Activity receives the same safe projection first; failure there still allows
	 * global and scoped observers to run independently, including form ID zero.
	 * Payloads, claim credentials and transport errors never enter the projection.
	 *
	 * @param array $run Full internal or projected run.
	 * @param array $context Additional safe context.
	 *
	 * @return void
	 */
	public static function run_finished( array $run, array $context = [] ): void {
		$record = RunStorage::public_record( $run );

		try {
			Activity::finished( $record );
		// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Preserve the outcome and continue notifying observers.
		} catch ( \Throwable $failure ) {
			// A history write cannot replay an already committed outcome.
		}

		self::do_action( 'logical_forms_action_run_finished', $record, $context );
		self::do_action( 'logical_forms_action_run_finished_' . $run['form_id'], $record, $context );
	}

	/**
	 * Dispatch one documented lifecycle hook without undoing committed work.
	 *
	 * Each caller supplies its complete literal base or form-scoped hook name.
	 * This private helper contains each observer sequence separately; it performs
	 * no projection, activity writes, logging or replay itself.
	 *
	 * @param string $hook Complete hook name documented by its lifecycle caller.
	 * @param array  $record Safe public action-run metadata.
	 * @param array  $context Additional safe context.
	 *
	 * @return void
	 */
	private static function do_action( string $hook, array $record, array $context ): void {
		try {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The three lifecycle methods supply literal logical_forms_action_run_* tags and their form-scoped variants.
			do_action( $hook, $record, $context );
		} catch ( \Throwable $failure ) {
			// Persisted state is authoritative; continue with the next observer.
			return;
		}
	}
}
