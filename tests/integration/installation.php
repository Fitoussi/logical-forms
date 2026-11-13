<?php
/**
 * Current-schema installation, isolation and refusal checks on disposable tables.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Database\InstallationLock;
use LogicalForms\Entries\Activity;
use LogicalForms\Forms\Definition;
use LogicalForms\Forms\Settings;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Disposable CLI fixture SQL and local evidence files.

global $wpdb;
$prefix       = $wpdb->prefix;
$qa_prefix    = $prefix . 'lfinstall_' . bin2hex( random_bytes( 4 ) ) . '_';
$version_key  = $qa_prefix . 'version';
$version      = get_option( 'lforms_db_version' );
$user         = get_current_user_id();
$checks       = [];
$failure      = null;
$version_read = static fn() => get_option( $version_key, '0' );
$version_save = static function ( $value, $old ) use ( $version_key ) {
	update_option( $version_key, $value, false );
	return $old;
};
$assert       = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $label ) );
	}

	$checks[] = $label;
};
$ok           = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( esc_html( $value->get_error_message() ) );
	}

	return $value;
};
$exists       = static fn( $table ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
$wpdb->prefix = $qa_prefix;
add_filter( 'pre_option_lforms_db_version', $version_read );
add_filter( 'pre_update_option_lforms_db_version', $version_save, 10, 2 );
// This prefixed table fixture shares the site's options table.
add_filter( 'pre_option_' . Installer::WELCOME_PENDING, '__return_true' );
try {
	wp_set_current_user( 0 );
	$assert( is_wp_error( Installer::install() ) && 0 === array_sum( array_map( $exists, Installer::tables() ) ), 'Anonymous installation creates no tables' );
	wp_set_current_user( $user );
	$wpdb->query( 'START TRANSACTION' );
	$assert( is_wp_error( Installer::install() ), 'Ambient transactions are refused before DDL' );
	$wpdb->query( 'ROLLBACK' );
	$wpdb->query( 'SET autocommit=0' );
	$assert( is_wp_error( Installer::install() ), 'Disabled autocommit is refused' );
	$wpdb->query( 'SET autocommit=1' );

	$ok( InstallationLock::acquire() );
	$competitor = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$lock_name  = 'logical_forms_schema_' . substr( hash( 'sha256', $wpdb->dbname . '|' . $qa_prefix ), 0, 40 );
	$assert( '0' === (string) $competitor->get_var( $competitor->prepare( 'SELECT GET_LOCK(%s,0)', $lock_name ) ), 'Installation lock excludes another database connection' );
	InstallationLock::release();
	$assert( '1' === (string) $competitor->get_var( $competitor->prepare( 'SELECT GET_LOCK(%s,0)', $lock_name ) ), 'Released lock is available to another installer' );
	$assert( is_wp_error( Installer::install() ), 'Competing installation returns a safe failure' );
	$competitor->get_var( $competitor->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	$competitor->close();

	$ok( Installer::install() );
	$assert( 6 === array_sum( array_map( $exists, Installer::tables() ) ) && Installer::VERSION === get_option( $version_key ), 'Clean install creates exactly six current tables and records completion' );
	$activity_keys    = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', Activity::table() ), ARRAY_A );
	$activity_indexes = [];

	foreach ( $activity_keys as $key ) {
		$activity_indexes[ $key['Key_name'] ][ (int) $key['Seq_in_index'] ] = $key['Column_name'];
	}

	$event_identity = [
		1 => 'entry_id',
		2 => 'event_key',
	];
	$entry_timeline = [
		1 => 'entry_id',
		2 => 'form_id',
		3 => 'created_at',
		4 => 'id',
	];
	$assert( $event_identity === $activity_indexes['event_identity'], 'Activity deduplicates each event within its entry' );
	$assert( $entry_timeline === $activity_indexes['entry_timeline'], 'Activity has an index for per-entry chronological paging' );
	$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Installer::table() ), OBJECT_K );
	$assert( Definition::VERSION === (int) $columns['schema_version']->Default, 'Fresh form table defaults to the current document schema' );
	$number_column = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', Installer::index_table(), $wpdb->esc_like( 'value_number' ) ), ARRAY_A );
	$assert( 'decimal(65,30)' === $number_column['Type'] && 'YES' === $number_column['Null'], 'Fresh entry index has exact nullable numeric storage' );
	$form = $ok(
		API::create_form(
			[
				'title' => 'Disposable current-schema installation check',
			]
		)
	);
	$assert( Definition::VERSION === $form['schema_version'] && isset( $form['definition']['actions'] ) && $form['definition']['settings'] === $ok( Settings::prepare( [] ) ), 'New forms store complete current defaults and Actions' );
	$before = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Installer::table() ), ARRAY_A );
	$assert( true === Installer::install() && $before === $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Installer::table() ), ARRAY_A ), 'Repeated installation preserves all current form bytes' );

	$unsupporteds = [
		'1',
		'2',
		'3',
		'4',
		'6',
		'999',
		'invalid',
	];

	foreach ( $unsupporteds as $unsupported ) {
		update_option( $version_key, $unsupported, false );
		$assert( is_wp_error( Installer::install() ) && $before === $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Installer::table() ), ARRAY_A ), 'Unsupported storage marker is refused without conversion: ' . $unsupported );
	}

	update_option( $version_key, Installer::VERSION, false );
	$held = $qa_prefix . 'held_activity';
	$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', Activity::table(), $held ) );
	$assert( is_wp_error( Installer::install() ) && 0 === $exists( Activity::table() ), 'Missing installed Activity storage is not replaced by an empty table' );

	update_option( $version_key, '7', false );
	$result = Installer::maybe_install();
	$assert( is_wp_error( $result ) && 'logical_forms_storage_version' === $result->get_error_code(), 'The admin installation check refuses schema 7' );
	$assert( '7' === get_option( $version_key ) && 0 === $exists( Activity::table() ) && $before === $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Installer::table() ), ARRAY_A ), 'Schema 7 refusal preserves the version, tables and rows' );

	$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $held, Activity::table() ) );
	update_option( $version_key, Installer::VERSION, false );
	$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ENGINE=MyISAM', Installer::index_table() ) );
	$assert( is_wp_error( Installer::install() ), 'Nontransactional storage is refused without conversion' );
	$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ENGINE=InnoDB', Installer::index_table() ) );

	foreach ( Installer::tables() as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $table ) );
	}

	delete_option( $version_key );
	$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i (id bigint PRIMARY KEY, sentinel varchar(50)) ENGINE=InnoDB', Installer::table() ) );
	$wpdb->insert(
		Installer::table(),
		[
			'id'       => 1,
			'sentinel' => 'Retain unrelated table',
		]
	);
	$assert( is_wp_error( Installer::install() ) && 'Retain unrelated table' === $wpdb->get_var( $wpdb->prepare( 'SELECT sentinel FROM %i WHERE id=1', Installer::table() ) ), 'Unexpected existing tables are not adopted or rewritten' );
} catch ( Throwable $error ) {
	$failure = $error->getMessage();
} finally {
	$wpdb->query( 'ROLLBACK' );
	$wpdb->query( 'SET autocommit=1' );
	InstallationLock::release();

	foreach ( array_merge(
		Installer::tables(),
		[ $qa_prefix . 'held_activity' ]
	) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}

	remove_filter( 'pre_option_lforms_db_version', $version_read );
	remove_filter( 'pre_update_option_lforms_db_version', $version_save );
	remove_filter( 'pre_option_' . Installer::WELCOME_PENDING, '__return_true' );
	delete_option( $version_key );
	$wpdb->prefix = $prefix;
	wp_set_current_user( $user );
	$assert( get_option( 'lforms_db_version' ) === $version, 'Real site storage marker remains unchanged' );
	file_put_contents(
		LFORMS_PATH . 'artifacts/development-cleanup/installation.json',
		wp_json_encode(
			[
				'passed'  => count( $checks ),
				'checks'  => $checks,
				'failure' => $failure,
			],
			JSON_PRETTY_PRINT
		)
	);
}

if ( $failure ) {
	WP_CLI::error( $failure );
}

WP_CLI::success( count( $checks ) . ' current installation checks passed; disposable tables removed.' );
