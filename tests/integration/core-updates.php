<?php
/**
 * Native Core updater acceptance on one owned disposable installation only.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) || '/private/tmp/lforms-core-updates-20261125/' !== ABSPATH || ! defined( 'WP_CLI' ) || ! WP_CLI || 'lforms_core_updates_20261125' !== DB_NAME ) {
	exit;
}

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
wp_set_current_user( get_user_by( 'login', 'core-qa' )->ID );
$operation = $args[0] ?? 'seed';
$basename = 'logical-forms/logical-forms.php';

/**
 * Assert without relying on PHP assertion settings.
 *
 * @param bool   $passed Expected result.
 * @param string $message Failure context.
 * @return void
 */
function lforms_core_update_check( bool $passed, string $message ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}
}

/**
 * Fingerprint actual Core form/entry/index/activity tables and retained options.
 *
 * @return array Hashes only, no credential values in receipts.
 */
function lforms_core_update_state(): array {
	global $wpdb;
	$state = [];

	foreach ( Installer::tables() as $table ) {
		$state[ $table ] = hash( 'sha256', wp_json_encode( $wpdb->get_results( 'SELECT * FROM ' . $table . ' ORDER BY id', ARRAY_A ) ) );
	}

	$options = [
		'lforms_license',
		'lforms_core_updater_qa_setting',
		'lforms_db_version',
	];

	foreach ( $options as $option ) {
		$state[ $option ] = hash( 'sha256', serialize( get_option( $option ) ) );
	}

	return $state;
}

if ( 'seed' === $operation ) {
	$form = API::create_form(
		[
			'title'      => 'Owned Core update retained form',
			'definition' => [
				'fields' => [
					1 => [
						'type'     => 'text',
						'settings' => [ 'label' => 'Retained answer' ],
					],
				],
				'layout' => [
					'rows' => [
						[
							'id'     => 'r_core_update',
							'fields' => [ 1 ],
						],
					],
				],
			],
		]
	);
	lforms_core_update_check( ! is_wp_error( $form ), 'Native form fixture failed: ' . wp_json_encode( $form ) );
	$entry = API::create_entry( $form['id'], [ 1 => 'Preserve this answer across native updates.' ], $form['version'] );
	lforms_core_update_check( ! is_wp_error( $entry ), 'Native entry fixture failed.' );
	update_option( 'lforms_core_updater_qa_setting', [ 'preserve' => 'settings are independent of updates' ] );
	delete_option( 'lforms_license' );
	update_option( 'lforms_core_updater_qa_ids', [
		'form'  => $form['id'],
		'entry' => $entry['id']
	] );
	echo "Seeded real Core form, entry and retained settings without a license.\n";
	return;
}

$before = lforms_core_update_state();
$file_before = hash_file( 'sha256', LFORMS_PLUGIN_FILE );
$GLOBALS['olpublic_trace'] = [];

if ( 'anonymous-offer' === $operation ) {
	wp_set_current_user( 0 );
}

if ( 'revoked' !== $operation ) {
	$client = new OddlyLogical\Licensing\PublicUpdates\Client(
		LFORMS_BETA_UPDATE_STORE_URL,
		[
			'file'     => LFORMS_PLUGIN_FILE,
			'basename' => $basename,
			'item_id'  => 372559,
			'version'  => LFORMS_VERSION,
			'beta'     => false,
		]
	);
	delete_site_transient( $client->cache_key() );
}

delete_site_transient( 'update_plugins' );
wp_update_plugins();
$updates = get_site_transient( 'update_plugins' );
$success = true;

if ( 'handoff' === $operation || 'disabled' === $operation ) {
	$public_calls = 0;

	foreach ( $GLOBALS['olpublic_trace'] as $call ) {
		if ( false !== strpos( $call['url'], 'public-store.example.test' ) ) {
			++$public_calls;
		}
	}

	lforms_core_update_check( 0 === $public_calls, 'Disabled external registration contacted the store.' );

	if ( 'handoff' === $operation ) {
		lforms_core_update_check( '0.2.0' === ( $updates->response[ $basename ]->new_version ?? '' ), 'Directory updater did not take ownership after header removal.' );
	} else {
		lforms_core_update_check( ! isset( $updates->response[ $basename ] ), 'Disabled beta updates still offered a Core update.' );
	}
} elseif ( 'after' === $operation ) {
	lforms_core_update_check( '0.1.0-beta.35' === LFORMS_VERSION, 'Installed runtime version is wrong.' );
	lforms_core_update_check( '0.1.5' === OLLICENSE_VERSION, 'Core did not select SDK 0.1.5.' );
	lforms_core_update_check( ! isset( $updates->response[ $basename ] ) && isset( $updates->no_update[ $basename ] ), 'Current build did not retain its native public updater.' );
	$ids = get_option( 'lforms_core_updater_qa_ids' );
	lforms_core_update_check( ! is_wp_error( API::get_form( $ids['form'] ) ) && ! is_wp_error( API::get_entry( $ids['entry'] ) ), 'Retained records are no longer accessible.' );
} else {
	lforms_core_update_check( '0.1.0-beta.35' === ( $updates->response[ $basename ]->new_version ?? '' ), 'Real EDD store Core offer was not accepted.' );

	if ( 'automatic' === $operation ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
		wp_set_current_user( 0 );
		add_filter( 'wp_doing_cron', '__return_true' );
		$automatic = new WP_Automatic_Updater();
		$item = (object) ( get_plugins()[ $basename ] + (array) $updates->response[ $basename ] );
		$prior_auto = get_site_option( 'auto_update_plugins', [] );
		update_site_option( 'auto_update_plugins', [] );
		lforms_core_update_check( ! $automatic->should_update( 'plugin', $item, WP_PLUGIN_DIR ), 'Disabled automatic updates were overridden.' );
		update_site_option( 'auto_update_plugins', [ $basename ] );
		lforms_core_update_check( $automatic->should_update( 'plugin', $item, WP_PLUGIN_DIR ), 'Native opt-in was ignored.' );

		try {
			$automatic->update( 'plugin', $item );
		} finally {
			update_site_option( 'auto_update_plugins', $prior_auto );
			remove_filter( 'wp_doing_cron', '__return_true' );
		}

		lforms_core_update_check( '0.1.0-beta.35' === get_plugin_data( LFORMS_PLUGIN_FILE )['Version'] && is_plugin_active( $basename ), 'Native automatic Core update did not retain activation.' );
	} elseif ( 'upgrade' === $operation || 'corrupt' === $operation || 'revoked' === $operation ) {
		$GLOBALS['olpublic_corrupt_download'] = 'corrupt' === $operation;
		$skin = new Automatic_Upgrader_Skin();
		$upgrader = new Plugin_Upgrader( $skin );
		$result = $upgrader->upgrade( $basename );
		$success = true === $result;

		if ( 'upgrade' === $operation ) {
			lforms_core_update_check( $success, 'Native Core upgrade failed: ' . wp_json_encode( $skin->get_upgrade_messages() ) );
			lforms_core_update_check( '0.1.0-beta.35' === get_plugin_data( LFORMS_PLUGIN_FILE )['Version'], 'Exact Core artifact was not installed.' );
		} else {
			lforms_core_update_check( ! $success && $file_before === hash_file( 'sha256', LFORMS_PLUGIN_FILE ), 'Rejected download replaced Core.' );
			lforms_core_update_check( false !== strpos( implode( ' ', $skin->get_upgrade_messages() ), 'public plugin update could not be verified' ), 'Expected the scoped verification failure.' );
		}
	}
}

$private_fields = [ 'license', 'url', 'site_url', 'token' ];
$public_requests = 0;

foreach ( $GLOBALS['olpublic_trace'] as $call ) {
	if ( false === strpos( $call['url'], 'public-store.example.test' ) ) {
		continue;
	}

	++$public_requests;

	foreach ( $private_fields as $field ) {
		lforms_core_update_check( ! isset( $call['args']['body'][ $field ] ), 'Public Core request exposed private context.' );
	}

	lforms_core_update_check( 'OddlyLogical-PublicUpdates/1' === $call['args']['user-agent'], 'Core request leaked the site User-Agent.' );

	if ( ! empty( $call['args']['filename'] ) && ! $success ) {
		lforms_core_update_check( ! is_file( $call['args']['filename'] ), 'Rejected download leaked its temporary ZIP.' );
	}
}

lforms_core_update_check( $before === lforms_core_update_state(), 'Core tables or retained options changed.' );
echo wp_json_encode(
	[
		'passed'                    => true,
		'operation'                 => $operation,
		'wordpress'                 => get_bloginfo( 'version' ),
		'php'                       => PHP_VERSION,
		'sdk'                       => OLLICENSE_VERSION,
		'current_user'              => get_current_user_id(),
		'public_requests'           => $public_requests,
		'forms_entries_settings'    => 'preserved',
		'license_storage'           => 'preserved',
		'credential_free_transport' => true,
		'upgrade_succeeded'         => $success,
	]
) . "\n";
