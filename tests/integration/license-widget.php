<?php
/**
 * Exercise suite licensing with native SDK operations and controlled transport.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Settings\GeneralTab;
use LogicalForms\Admin\AddOnsPage;
use LogicalForms\Admin\Settings\Page;
use LogicalForms\Export\Settings;
use LogicalForms\Licensing\LicenseManager;
use LogicalForms\Licensing\LicenseUIHelper;
use LogicalForms\Loader;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Disposable loopback administrator only.' );
}

$checks = [];
$requests = [];
$feedback_calls = 0;
$stored = get_option( 'lforms_license', null );
$notice_option = ( new LicenseManager() )->get_license_messages_option();
$notices = get_option( $notice_option, null );
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$transport = static function ( $preempt, $args, $url ) use ( &$requests ) {
	$query = [];
	parse_str( wp_parse_url( $url, PHP_URL_QUERY ) ?: '', $query );

	if ( ! isset( $query['edd_action'] ) ) {
		return new WP_Error( 'qa_offline', 'No external requests in acceptance.' );
	}

	$requests[] = [
		'action' => $query['edd_action'],
		'item'   => (int) ( $query['item_id'] ?? 0 ),
		'host'   => wp_parse_url( $url, PHP_URL_HOST ),
	];
	$key = $query['license'] ?? '';

	if ( 'qa-offline' === $key ) {
		return new WP_Error( 'qa_offline', 'Synthetic connection failure.' );
	}

	$body = [
		'success'          => true,
		'license'          => 'deactivate_license' === $query['edd_action'] ? 'deactivated' : 'valid',
		'expires'          => '2027-11-23 23:59:59',
		'license_limit'    => 5,
		'site_count'       => 1,
		'activations_left' => 4,
	];
    $errors = [
		'qa-invalid'  => 'invalid',
		'qa-expired'  => 'expired',
		'qa-disabled' => 'disabled',
		'qa-limit'    => 'no_activations_left',
	];

	if ( isset( $errors[ $key ] ) ) {
		$body['success'] = false;
		$body['license'] = 'invalid';
		$body['error']   = $errors[ $key ];
	}

	return [
		'response' => [ 'code' => 200 ],
		'headers'  => [],
		'body'     => wp_json_encode( $body ),
	];
};
$connect = static function () {
	return '<p>QA CONNECT CONTENT MUST NOT APPEAR</p>';
};
$feedback = static function () use ( &$feedback_calls ) {
	++$feedback_calls;
	return '<p>QA CONNECT ACTION FEEDBACK MUST NOT APPEAR</p>';
};
$ajax_die = static function () {
	return static function () {
		throw new RuntimeException( 'logical_forms_license_ajax_complete' );
	};
};
add_filter( 'pre_http_request', $transport, PHP_INT_MAX, 3 );
add_filter( 'wpgeofw_license_account_prompt_html', $connect );
add_filter( 'wpgeofw_license_account_notice_html', $connect );
add_filter( 'wpgeofw_license_account_action_feedback', $feedback );
add_filter( 'wp_die_ajax_handler', $ajax_die );

try {
	delete_option( 'lforms_license' );
	delete_option( $notice_option );
	$manager = new LicenseManager();
	$ui = new LicenseUIHelper();
	$page = new Page();
	$definition = $page->definition();
	$assert( ! isset( $definition['default_tab'] ) && ! isset( $page->tabs()['general'] ) && 'captcha' === array_key_first( $page->tabs() ), 'Settings uses its first available tab without restoring the retired General destination' );
	$assert( ! isset( $page->tabs()['general']['save'] ), 'License widget has no competing settings Save form' );
	$collision = SiteTabs::register(
		'general',
		[
			'title'  => 'Synthetic collision',
			'fields' => [
				'example' => [
					'type'       => 'text',
					'value_type' => 'string',
					'default'    => '',
				],
			],
		]
	);
	$assert( is_wp_error( $collision ), 'Extensions cannot replace the Core General tab' );
	$assert( 'lforms_license' === $manager->get_license_meta() && false === $manager->get_config( 'enable_updater' ) && false === $manager->get_config( 'enable_action_links' ), 'Suite storage is isolated and Free has no paid updater or action links' );
	$html = $ui->get_license_block( [ 'collapsible' => false ] );
	$assert( false === strpos( $html, 'QA CONNECT CONTENT' ) && false === strpos( $html, 'required for the plugin to function' ), 'Connect and paid-plugin lock wording are absent' );
	$assert( false === strpos( $html, 'data-lock-selector-include="' . '#' ) && false !== strpos( $html, 'data-lock-selector-include=""' ), 'Widget does not lock any existing settings' );
	$tab = new GeneralTab();
	$tab->load();
	ob_start();
	$tab->render( [] );
	$general = ob_get_clean();
	$assert( false === strpos( $general, 'id="logical-forms-license"' ) && false !== strpos( $general, esc_url( AddOnsPage::url() ) ), 'General links to Add-ons without duplicating the license widget' );
	$addons = new AddOnsPage();
	$addons_view = $addons->load();
	ob_start();
	$addons->render( $addons_view );
	$addons_html = ob_get_clean();
	$assert( 1 === substr_count( $addons_html, 'id="logical-forms-license"' ) && false !== strpos( $addons_html, 'id="wpgeofw-license-block"' ), 'Add-ons owns the single native SDK widget at its stable license anchor' );
	$assert( wp_script_is( 'ollicense-admin-license', 'enqueued' ) && wp_style_is( 'ollicense-admin-license', 'enqueued' ), 'Add-ons explicitly loads the elected SDK widget assets' );
	$assert( [] === $requests && null === get_option( 'lforms_license', null ), 'An empty widget render sends no license request or save' );

	if ( ! $manager->configured() ) {
		$assert( false !== strpos( $html, 'disabled>' ) && false !== strpos( $html, 'License activation is not available yet' ), 'Missing store identity produces an explicitly disabled widget' );
		$result = ( new LicenseManager( 'qa-valid' ) )->activate();
		$assert( 'connection_failed' === $result[0]['error'] && [] === $requests && null === get_option( 'lforms_license', null ), 'A forged activation without store identity cannot send or store a key' );
	} else {
		$cases = [
			'qa-valid'   => '',
			'qa-invalid' => 'invalid',
			'qa-expired' => 'expired',
			'qa-limit'   => 'no_activations_left',
			'qa-offline' => 'connection_failed',
		];

		foreach ( $cases as $key => $error ) {
			$result = ( new LicenseManager( $key ) )->activate();
			$license = $manager->get_license_data();
			$assert( $error === $license['error'] && $key === $license['key'], 'SDK saves the expected suite result: ' . $key );
			$assert( ( '' === $error ? 'valid' : 'invalid' ) === $license['status'], 'SDK preserves native license state: ' . $key );
			$assert( null !== Loader::fields()->get( 'text' ) && null !== Loader::actions(), 'Forms remain ready for license state: ' . $key );
		}

		( new LicenseManager( 'qa-valid' ) )->activate();
		$html = $ui->get_license_block( [ 'collapsible' => false ] );
		$assert( false === strpos( $html, 'value="qa-valid"' ) && false !== strpos( $html, '****alid' ), 'An active saved key is masked' );
		$assert( false !== strpos( $html, 'data-action="refresh"' ) && false !== strpos( $html, 'data-action="remove"' ), 'Active widget retains SDK refresh and removal controls' );
		$result = $manager->refresh();
		$assert( 'valid' === $manager->get_license_status(), 'SDK refresh uses the saved suite key' );
		$export = ( new Settings() )->data();
		$assert( ! is_wp_error( $export ) && false === strpos( wp_json_encode( $export ), 'qa-valid' ), 'Site settings export excludes suite credentials' );
		$result = ( new LicenseManager( 'qa-valid' ) )->deactivate();
		$assert( true === $result['status'] && [] === $manager->get_license_data(), 'Successful native deactivation clears suite state' );

		if ( ! defined( 'DOING_AJAX' ) ) {
			define( 'DOING_AJAX', true );
		}

		$nonce_method = new ReflectionMethod( $ui, 'get_ajax_action_nonce' );
		$nonce_method->setAccessible( true );
		$original_post = $_POST;
		$original_request = $_REQUEST;
		$commands = [
			[ 'activate', 'qa-valid', 'valid', '' ],
			[ 'refresh', '', 'valid', '' ],
			[ 'remove', '', 'inactive', '' ],
			[ 'activate', 'qa-expired', 'invalid', 'expired' ],
			[ 'remove', '', 'inactive', '' ],
			[ 'activate', 'qa-disabled', 'invalid', 'disabled' ],
		];

		try {
			foreach ( $commands as $command ) {
				$_POST = [
					'license_action' => $command[0],
					'license_key'    => $command[1],
					'collapsible'    => '0',
					'security'       => wp_create_nonce( $nonce_method->invoke( $ui ) ),
				];
				$_REQUEST = $_POST;
				ob_start();

				try {
					$ui->ajax_update_license();
				} catch ( RuntimeException $exception ) {
					if ( 'logical_forms_license_ajax_complete' !== $exception->getMessage() ) {
						throw $exception;
					}
				} finally {
					$output = ob_get_clean();
				}

				$response = json_decode( $output, true );
				$html = $response['data']['html'] ?? '';
				$license = $manager->get_license_data();
				$assert( true === ( $response['success'] ?? false ) && '' !== $html, 'Protected native AJAX rerenders: ' . $command[0] . '/' . $command[1] );
				$assert( $command[2] === ( $license['status'] ?? 'inactive' ) && $command[3] === ( $license['error'] ?? '' ), 'AJAX retains native EDD state: ' . $command[0] . '/' . $command[1] );
				$assert( 0 === $feedback_calls && false === strpos( $html, 'QA CONNECT' ), 'Manual-only AJAX never calls optional account reconciliation or renders account content' );

				if ( 'valid' === $command[2] ) {
					$assert( false !== strpos( $html, 'wpgeofw-license-status-compact' ) && false !== strpos( $html, '<dl class="wpgeofw-license-details wpgeofw-license-summary' ), 'Active AJAX uses compact status and the current semantic summary' );
					$assert( 3 === substr_count( $html, '<dt>' ) && false === strpos( $html, '<table' ) && false === strpos( $html, '<form' ), 'Summary has exactly three details and no duplicate table or settings form' );
				} elseif ( '' !== $command[3] ) {
					$assert( false === strpos( $html, 'wpgeofw-license-status-compact' ) && false !== strpos( $html, 'data-error="' . $command[3] . '"' ), 'Expired or disabled guidance remains persistent after AJAX' );
				}
			}
		} finally {
			$_POST = $original_post;
			$_REQUEST = $original_request;
		}

		foreach ( $requests as $request ) {
			$assert( (int) $manager->get_config( 'item_id' ) === $request['item'] && 'geomywp.com' === $request['host'], 'SDK requests use the exact configured suite identity and guarded store origin' );
		}
	}

	echo wp_json_encode( [
		'configured' => $manager->configured(),
		'php'        => PHP_VERSION,
		'wordpress'  => get_bloginfo( 'version' ),
		'checks'     => $checks,
		'requests'   => $requests,
	], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
} finally {
	remove_filter( 'pre_http_request', $transport, PHP_INT_MAX );
	remove_filter( 'wpgeofw_license_account_prompt_html', $connect );
	remove_filter( 'wpgeofw_license_account_notice_html', $connect );
	remove_filter( 'wpgeofw_license_account_action_feedback', $feedback );
	remove_filter( 'wp_die_ajax_handler', $ajax_die );

	$restore = [
		'lforms_license' => $stored,
		$notice_option   => $notices,
	];

	foreach ( $restore as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
}
