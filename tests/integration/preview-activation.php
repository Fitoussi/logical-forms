<?php
/**
 * Verify the contextual command delegates to native activation safely.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\PreviewActivation;
use LogicalForms\API;

if ( ! defined( 'WP_CLI' ) || '/private/tmp/lforms-pro-upsells-20261124/' !== ABSPATH || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$directory = getenv( 'LFORMS_MODAL_QA' );
$checks = [];
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$request = static function ( string $slug, string $operation = 'activate' ): array {
	return [
		'lforms_addon'        => $slug,
		'lforms_addon_action' => $operation,
		'lforms_addon_nonce'  => wp_create_nonce( 'lforms_addon:' . $operation . ':' . $slug ),
	];
};
$pro = 'logical-forms-pro/logical-forms-pro.php';
$help = 'logical-forms-help-scout/logical-forms-help-scout.php';
$original_license = get_option( 'lforms_license', false );
$form = API::get_form( 1 );
$before = wp_json_encode( $form );
$user = get_current_user_id();

try {
	$assert( 10 === has_action( 'wp_ajax_lforms_activate_preview', [ PreviewActivation::class, 'handle' ] ), 'Authenticated AJAX command is registered through the native admin composition' );
	$assert( false === has_action( 'wp_ajax_nopriv_lforms_activate_preview' ), 'Anonymous activation endpoint is not registered' );
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$assert( is_wp_error( PreviewActivation::activate( $request( 'logical-forms-pro' ) ) ), 'GET cannot activate a plugin' );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$bad = $request( 'logical-forms-pro' );
	$bad['lforms_addon_nonce'] = 'forged';
	$assert( is_wp_error( PreviewActivation::activate( $bad ) ) && ! is_plugin_active( $pro ), 'Forged nonce does not activate installed Pro' );
	$bad['lforms_addon_nonce'] = [];
	$assert( is_wp_error( PreviewActivation::activate( $bad ) ), 'Malformed nonce is rejected without a type error' );
	$assert( is_wp_error( PreviewActivation::activate( $request( 'logical-forms-pro', 'install' ) ) ), 'The shortcut cannot install, even with a matching operation nonce' );
	$assert( is_wp_error( PreviewActivation::activate( $request( 'logical-forms-pro', 'deactivate' ) ) ), 'The shortcut cannot deactivate' );
	$assert( is_wp_error( PreviewActivation::activate( $request( '../arbitrary-plugin' ) ) ), 'Only official catalog identities can be activated' );
	$assert( is_wp_error( PreviewActivation::activate( $request( 'logical-forms-geo-my-wp' ) ) ), 'Missing packages are not installed or activated' );
	wp_set_current_user( 0 );
	$assert( is_wp_error( PreviewActivation::activate( $request( 'logical-forms-pro' ) ) ) && ! is_plugin_active( $pro ), 'An unauthorized actor cannot activate Pro' );
	wp_set_current_user( $user );
	$statuses = [ 'missing', 'expired', 'invalid' ];

	foreach ( $statuses as $status ) {
		if ( 'missing' === $status ) {
			delete_option( 'lforms_license' );
		} else {
			update_option( 'lforms_license', [
				'key'    => 'qa-key-for-activation-only',
				'status' => $status,
			], false );
		}

		$assert( true === PreviewActivation::activate( $request( 'logical-forms-pro' ) ) && is_plugin_active( $pro ), $status . ': installed Pro activates through native lifecycle independently of license status' );
		$assert( true === PreviewActivation::activate( $request( 'logical-forms-pro' ) ), $status . ': an already-completed activation is idempotent' );
		deactivate_plugins( $pro );
		$assert( true === PreviewActivation::activate( $request( 'logical-forms-help-scout' ) ) && is_plugin_active( $help ), $status . ': standalone Help Scout activates with Core and without Pro' );
		deactivate_plugins( $help );
	}

	$assert( $before === wp_json_encode( API::get_form( 1 ) ), 'Activation changes no saved form configuration' );
} finally {
	wp_set_current_user( $user );
	deactivate_plugins( [ $pro, $help ] );

	if ( false === $original_license ) {
		delete_option( 'lforms_license' );
	} else {
		update_option( 'lforms_license', $original_license, false );
	}
}

file_put_contents( $directory . '/activation-' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
WP_CLI::success( count( $checks ) . ' native activation assertions passed.' );
