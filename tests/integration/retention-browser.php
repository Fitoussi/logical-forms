<?php
/**
 * Reuse owned privacy fixtures for native retention UI and physical-file tests.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Privacy\Files;
use LogicalForms\Privacy\Settings;
use LogicalForms\Retention\Entries;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Disposable loopback administrator only.' );
}

$directory = getenv( 'LFORMS_PRIVACY_QA' );

if ( ! is_string( $directory ) || ! is_dir( $directory ) || 0 !== strpos( realpath( $directory ), '/private/tmp/' ) ) {
	exit( 'Private fixture directory required.' );
}

$mode = $args[0] ?? 'setup';
$path = $directory . '/browser-private.json';
$options = [ 'lforms_retention_progress', 'lforms_retention_files', 'lforms_retention_error', 'logical_forms_site_settings_user_registration' ];

if ( 'setup' === $mode ) {
	$previous = [];

	foreach ( $options as $name ) {
		$previous[ $name ] = get_option( $name, null );
	}

	require __DIR__ . '/privacy-browser.php';
	$fixture = json_decode( file_get_contents( $path ), true );
	$fixture['retention_options'] = $previous;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	return;
}

if ( 'cleanup' === $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );

	foreach ( $fixture['retention_options'] ?? [] as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value, false );
		}
	}

	wp_clear_scheduled_hook( 'logical_forms_retention_wake' );
	require __DIR__ . '/privacy-browser.php';
	return;
}

if ( 'state' === $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	$form = API::get_form( $fixture['form'] );
	$remaining = 0;

	foreach ( $fixture['uploads'] ?? [] as $file ) {
		$remaining += (int) ( get_post( $file['id'] ) || is_file( $file['path'] ) );
	}

	WP_CLI::line( wp_json_encode( [
		'version'             => $form['version'],
		'policy'              => Settings::values( $form ),
		'files'               => get_option( 'lforms_retention_files', [] ),
		'originals_remaining' => $remaining,
		'cron_complete'       => ! empty( get_option( 'lforms_retention_progress', [] )['done'] ),
	] ) );
	return;
}

if ( 'retention-fail' === $mode ) {
	global $wpdb;
	$fixture = json_decode( file_get_contents( $path ), true );
	$form = API::get_form( $fixture['form'] );
	$policy = Settings::values( $form );

	if ( 'delete' !== $policy['retention'] || 90 !== $policy['retention_days'] || empty( $fixture['uploads'] ) ) {
		throw new RuntimeException( 'Expected saved opt-in retention and owned physical fixture.' );
	}

	$entries = API::query_entries( [
		'form_id'  => $fixture['form'],
		'include'  => 'full',
		'per_page' => 100
	] );
	$owned = array_column( $fixture['uploads'], 'path' );
	$block = static function ( string $file ) use ( $owned ): string {
		return in_array( $file, $owned, true ) ? '' : $file;
	};
	add_filter( 'wp_delete_file', $block );

	try {
		$removed = 0;

		foreach ( $entries['items'] as $entry ) {
			if ( empty( $entry['field_values'][3] ) ) {
				continue;
			}

			$wpdb->update( Installer::entries_table(), [ 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 100 * DAY_IN_SECONDS ) ], [ 'id' => $entry['id'] ] );
			$entry = API::get_entry( $entry['id'] );
			$outcome = Entries::apply( $entry, $form, $policy, time() );
			$removed += $outcome['removed'];
		}

		$pending = Files::retain_cleanup( 0 );

		if ( ! $removed || empty( $pending['files_pending'] ) ) {
			throw new RuntimeException( 'Retention did not report checked physical failure.' );
		}
	} finally {
		remove_filter( 'wp_delete_file', $block );
	}

	update_option( 'lforms_retention_progress', [
		'now'         => time(),
		'next'        => time() + DAY_IN_SECONDS,
		'form'        => $fixture['form'],
		'upper'       => $fixture['form'],
		'active'      => 0,
		'cursor'      => 0,
		'file_cursor' => 0,
		'done'        => false
	], false );
	wp_clear_scheduled_hook( 'logical_forms_retention_wake' );
	wp_schedule_single_event( time() - 1, 'logical_forms_retention_wake' );
	WP_CLI::line( 'Retention reported failed original-file deletion; native cron retry is due.' );
	return;
}

require __DIR__ . '/privacy-browser.php';
