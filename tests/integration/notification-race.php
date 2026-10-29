<?php
/**
 * Independent-process claim race and real cron registration, on recorded fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Runner;
use LogicalForms\Actions\RunStorage;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Private local CLI fixture ledger and evidence files.

$qa_path = LFORMS_PATH . '.cache/notification-race.json';
$qa_mode = getenv( 'LFORMS_NOTIFICATION_RACE' );

if ( 'prepare' === $qa_mode ) {
	$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/notification-fixtures.json' ), true );
	$form    = API::get_form( $fixture['forms'][0] );
	$entry   = API::get_entry( $fixture['entry_id'] );
	$run     = API::resend_entry_action(
		$entry['id'],
		2,
		$entry['version'],
		$form['version'],
		wp_generate_uuid4(),
		[
			'acknowledge_possible_duplicate' => true,
		]
	);

	if ( is_wp_error( $run ) ) {
		WP_CLI::error( $run->get_error_message() );
	}

	file_put_contents(
		$qa_path,
		wp_json_encode(
			[
				'run' => $run['id'],
			]
		)
	);
	echo "Race fixture ready.\n";
} elseif ( 'worker' === $qa_mode ) {
	$fixture = json_decode( file_get_contents( $qa_path ), true );
	add_filter(
		'pre_wp_mail',
		static function ( $result ) {
			usleep( 1000000 );
			return $result;
		},
		-9999
	);
	echo wp_json_encode(
		[
			'claimed' => ( new Runner( Registry::core() ) )->run( $fixture['run'] ),
		]
	) . PHP_EOL;
} elseif ( 'check' === $qa_mode ) {
	$fixture = json_decode( file_get_contents( $qa_path ), true );
	$run     = RunStorage::get( $fixture['run'] );
	$lines   = file( LFORMS_PATH . '.cache/notification-mail-capture.log', FILE_IGNORE_NEW_LINES );
	$count   = count( array_filter( $lines, static fn( $qa_id ) => (int) $qa_id === $fixture['run'] ) );

	if ( is_wp_error( $run ) || 'sent' !== $run['status'] || 1 !== $run['attempt_count'] || 1 !== $count ) {
		WP_CLI::error( 'Claim race did not produce exactly one captured handoff.' );
	}

	$owner = API::get_entry( $run['entry_id'] );
	$form  = API::get_form( $run['form_id'] );
	$next  = API::resend_entry_action(
		$owner['id'],
		$run['action_id'],
		$owner['version'],
		$form['version'],
		wp_generate_uuid4(),
		[
			'acknowledge_possible_duplicate' => true,
		]
	);

	if ( is_wp_error( $next ) ) {
		WP_CLI::error( $next->get_error_message() );
	}

	$actor = get_current_user_id();
	wp_set_current_user( 0 );
	do_action( 'logical_forms_action_tick' );
	wp_set_current_user( $actor );
	$callback_processed = 'sent' === API::get_action_run( $next['id'] )['status'];

	if ( ! $callback_processed ) {
		WP_CLI::error( 'Registered cron callback did not process its durable intent.' );
	}

	// Permit only this test's scheduling while the transport remains stubbed.
	$permit = static fn() => null;
	add_filter( 'pre_schedule_event', $permit, PHP_INT_MAX );
	Runner::unschedule();
	Runner::schedule();
	Runner::schedule();
	Runner::wake();
	Runner::wake();
	$events = [];

	foreach ( _get_cron_array() as $timestamp => $hooks ) {
		$hooks_2 = [
			'logical_forms_action_tick',
			'logical_forms_action_wake',
		];

		foreach ( $hooks_2 as $hook ) {
			if ( isset( $hooks[ $hook ] ) ) {
				$events[ $hook ] = ( $events[ $hook ] ?? 0 ) + count( $hooks[ $hook ] ); }
		}
	}

	$scheduled = 1 === ( $events['logical_forms_action_tick'] ?? 0 ) && 1 === ( $events['logical_forms_action_wake'] ?? 0 ) && 60 === wp_get_schedules()['logical_forms_minute']['interval'];
	Runner::unschedule();
	$removed = ! wp_next_scheduled( 'logical_forms_action_tick' ) && ! wp_next_scheduled( 'logical_forms_action_wake' );
	remove_filter( 'pre_schedule_event', $permit, PHP_INT_MAX );

	if ( ! $scheduled || ! $removed ) {
		WP_CLI::error( 'Owned cron registration/cleanup failed.' ); }

	file_put_contents(
		LFORMS_PATH . 'artifacts/notifications/concurrency.json',
		wp_json_encode(
			[
				'captured_handoffs'          => $count,
				'attempt_count'              => $run['attempt_count'],
				'status'                     => $run['status'],
				'unique_cron_hooks'          => $scheduled,
				'deactivation_hooks_removed' => $removed,
				'cron_callback_without_user' => $callback_processed,
			]
		)
	);
	unlink( $qa_path );
	echo "Independent workers handed off once; cron scheduling/deduplication/cleanup passed.\n";
}
