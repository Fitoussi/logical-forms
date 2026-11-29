<?php
/**
 * Actual WordPress client, transactional store protocol and native ZIP installs.
 *
 * Only the owned disposable fixture may run this harness. HTTP/mail stay blocked.
 * Store licensing is synthetic here; Account Service separately tests native EDD.
 *
 * @package LogicalForms\Tests
 */

$fixtures = [
	'/private/tmp/lf-hosted-client-20261125'      => 'lf_hosted_client_20261125',
	'/private/tmp/lf-hosted-packages-20261125'    => 'lf_hosted_packages_20261125',
	'/private/tmp/lf-local-http-install-20261128' => 'lf_local_http_install_20261128',
];

if ( 'cli' !== PHP_SAPI || ! isset( $fixtures[ $argv[1] ?? '' ] ) ) {
	exit( 1 );
}

require $argv[1] . '/wp-load.php';

if ( $fixtures[ $argv[1] ] !== DB_NAME ) {
	throw new RuntimeException( 'Owned fixture required.' );
}

$source = dirname( __DIR__, 3 );
$service = '/Users/Fitoussi/Documents/ChatGPT/WPGEO Development/wpgeo-account-service';
$package_root = getenv( 'LFORMS_HOSTED_PACKAGE_ROOT' );

if ( false !== $package_root && '' !== $package_root ) {
	$expected = '/Users/Fitoussi/Documents/ChatGPT/WPGEO Development/logical-forms-planning/hosted-packages-20261125/extracted';

	if ( $expected !== $package_root || '/private/tmp/lf-hosted-packages-20261125' !== $argv[1] ) {
		throw new RuntimeException( 'Unexpected package fixture root.' );
	}

	$source = $package_root;
	$service = $package_root . '/wpgeo-account-service';
}

require_once $service . '/src/Autoloader.php';
\WPGeoAccountService\Autoloader::register( $service . '/src' );
require_once ABSPATH . 'wp-admin/includes/plugin.php';

/**
 * Synthetic eligibility with real current-source packages and bounded tickets.
 */
final class HostedClientPackages implements \WPGeoAccountService\Installations\PackageAccessInterface {

	/**
	 * Current synthetic entitlement state.
	 *
	 * @var bool
	 */
	public $allowed = true;

	/**
	 * Current-source archive identities.
	 *
	 * @var array
	 */
	public $files = [];

	/**
	 * Single-use delivery tickets in this fixture.
	 *
	 * @var array
	 */
	public $tickets = [];

	/**
	 * Prepare an exact synthetic product snapshot.
	 *
	 * @param string $key Synthetic key.
	 * @param string $product Catalog product.
	 * @param string $package Package identity.
	 * @return array|WP_Error
	 */
	public function prepare( string $key, string $product, string $package ) {
		if ( ! $this->allowed || 'synthetic-license' !== $key || 'standard' !== $package || ! isset( $this->files[ $product ] ) ) {
			return new WP_Error( 'not_entitled' );
		}

		$file = $this->files[ $product ];
		return [
			'authorization'   => [
				'product_id' => $product,
				'package_id' => $package,
				'version'    => $file['version']
			],
			'plugin_basename' => $product . '/' . $product . '.php',
			'product_name'    => $product,
		];
	}

	/**
	 * Recheck the synthetic authority.
	 *
	 * @param array $access Original snapshot.
	 * @return bool
	 */
	public function valid( array $access ): bool {
		return $this->allowed;
	}

	/**
	 * Issue a bounded test ticket for the requested archive.
	 *
	 * @param array $access Verified synthetic snapshot.
	 * @return array
	 */
	public function ticket( array $access ): array {
		$token = 'dlt_' . str_repeat( 'a', 43 );
		$body = [
			'schema_version' => 1,
			'ticket_type'    => 'urn:wpgeo:package-download',
			'product_id'     => $access['authorization']['product_id'],
			'package_id'     => 'standard',
			'version'        => $access['authorization']['version'],
			'entitlement_id' => 'ent_' . str_repeat( 'b', 24 ),
			'ticket'         => $token,
			'expires_in'     => 300,
			'expires_at'     => gmdate( 'Y-m-d\TH:i:s\Z', time() + 300 ),
		];
		$this->tickets[ $token ] = $body;
		return [
			'status' => 200,
			'body'   => $body
		];
	}

}

$checks = [];
$assert = static function ( bool $pass, string $label ) use ( &$checks ): void {
	if ( ! $pass ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};

if ( '/private/tmp/lf-local-http-install-20261128' === $argv[1] ) {
	$assert( ! is_ssl() && 'http://gmwdevmu.local/site-2' === site_url(), 'Local HTTP client runs without SSL or a site URL rewrite' );
}

if ( false !== $package_root && '' !== $package_root ) {
	$assert( '0.1.5' === OLLICENSE_VERSION && 0 === strpos( OLLICENSE_PATH, WP_PLUGIN_DIR . '/logical-forms/vendor/' ), 'Packaged Core elects its own embedded SDK 0.1.5 without a source override' );
}

$user = get_user_by( 'login', 'qa-admin' );
wp_set_current_user( $user->ID );
$token = WP_Session_Tokens::get_instance( $user->ID )->create( time() + 3600 );
$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user->ID, time() + 3600, 'logged_in', $token );
$_SERVER['REQUEST_METHOD'] = 'POST';
update_option( 'lforms_license', [
	'key'     => 'synthetic-license',
	'item_id' => 372558,
	'status'  => 'valid',
	'expires' => '2099-01-01'
], false );
$access = new HostedClientPackages();
$prefix = 'lfhc_' . bin2hex( random_bytes( 5 ) ) . '_';
$db = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
$db->set_prefix( $prefix );
$store = new \WPGeoAccountService\Installations\ApprovalStore( $db );
$assert( $store->install(), 'Native approval storage ready' );
$protocol = new \WPGeoAccountService\Installations\Approvals( $store, $access, new \WPGeoAccountService\Auth\TokenFactory(), 'https://geomywp.com/?wpgeo_install_approval=1' );
$calls = [];
$last = null;
$mode = 'valid';
$page = new \LogicalForms\Admin\AddOnsPage();
$sdk = new \OddlyLogical\Licensing\Compatibility\WPGeo\HostedInstallation();
$target = 'logical-forms-create-posts';
$paths = [];

/**
 * Stop the synthetic AJAX response after its real JSON has been emitted.
 */
final class HostedClientAjaxExit extends RuntimeException {

}

try {
	foreach ( \LogicalForms\AddOns\Catalog::all() as $slug => $definition ) {
		$directory = $source . '/' . $slug;
		$headers = get_plugin_data( $directory . '/' . $slug . '.php', false, false );
		$zip_path = wp_tempnam( 'hosted-client-package.zip' );
		$paths[] = $zip_path;
		$zip = new ZipArchive();
		$zip->open( $zip_path, ZipArchive::OVERWRITE );
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ) );

		foreach ( $iterator as $file ) {
			$relative = substr( $file->getPathname(), strlen( $directory ) + 1 );

			if ( $file->isFile() && ! preg_match( '#^(?:\.git|node_modules|tools|tests|docs|\.vscode)/#', $relative ) ) {
				$zip->addFile( $file->getPathname(), $slug . '/' . $relative );
			}
		}

		$zip->close();
		$access->files[ $slug ] = [
			'path'    => $zip_path,
			'version' => $headers['Version']
		];
	}

	$http = static function ( $preempt, array $args, string $url ) use ( &$calls, &$last, &$mode, $protocol, $access ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		$calls[] = $path;
		$body = is_string( $args['body'] ?? null ) ? json_decode( $args['body'], true ) : [];
		$result = null;

		if ( 'https://geomywp.com' !== substr( $url, 0, 19 ) ) {
			return new WP_Error( 'external_blocked' );
		}

		if ( '/wp-json/wpgeo-account/v1/installations/requests' === $path ) {
			$result = $protocol->start( $body );
			$last = $result['body'];
		} elseif ( '/wp-json/wpgeo-account/v1/installations/redeem' === $path ) {
			$result = $protocol->redeem( $body );

			if ( 'wrong_context' === $mode && 200 === $result['status'] ) {
				$result['body']['context']['plugin_basename'] = 'other/other.php';
			}

			if ( 'wrong_ticket' === $mode && 200 === $result['status'] ) {
				$result['body']['download']['product_id'] = 'other-addon';
			}
		} elseif ( '/wp-json/wpgeo-account/v1/downloads/license-tickets' === $path ) {
			$prepared = $access->prepare( $body['license_key'], $body['product_id'], $body['package_id'] );
			$result = is_wp_error( $prepared ) ? [
				'status' => 403,
				'body'   => []
			] : $access->ticket( $prepared );
		} elseif ( '/wp-json/wpgeo-account/v1/downloads/packages' === $path ) {
			$token = str_replace( 'WPGeo-Download ', '', $args['headers']['Authorization'] ?? '' );
			$ticket = $access->tickets[ $token ] ?? null;

			if ( null === $ticket ) {
				return new WP_Error( 'unknown_ticket' );
			}

			unset( $access->tickets[ $token ] );
			$file = $access->files[ $ticket['product_id'] ]['path'];
			copy( $file, $args['filename'] );

			if ( 'corrupt' === $mode ) {
				file_put_contents( $args['filename'], 'corrupt' );
			}

			return [
				'response' => [ 'code' => 200 ],
				'headers'  => [
					'content-type'        => 'application/zip',
					'content-length'      => (string) filesize( $file ),
					'content-digest'      => 'sha-256=:' . base64_encode( hash_file( 'sha256', $file, true ) ) . ':',
					'x-wpgeo-product-id'  => $ticket['product_id'],
					'x-wpgeo-package-id'  => 'standard',
					'x-wpgeo-version'     => $ticket['version'],
					'x-wpgeo-plugin-slug' => $ticket['product_id'],
					'x-wpgeo-main-file'   => $ticket['product_id'] . '.php',
				],
			];
		} else {
			return new WP_Error( 'external_blocked' );
		}

		return [
			'response' => [ 'code' => $result['status'] ],
			'headers'  => [ 'content-type' => 'application/json' ],
			'body'     => wp_json_encode( $result['body'] )
		];
	};
	add_filter( 'pre_http_request', $http, 10000, 3 );
	$command = static function ( string $slug, string $operation = 'install', string $intent = '' ): array {
		$action = 'lforms_addon:' . $operation . ':' . $slug . ( 'complete_install' === $operation ? ':' . $intent : '' );
		return [
			'lforms_addon'               => $slug,
			'lforms_addon_action'        => $operation,
			'lforms_addon_nonce'         => wp_create_nonce( $action ),
			'lforms_installation_intent' => $intent
		];
	};
	$ajax = static function ( array $input ) use ( $page ): array {
		$handler = static function () {
			return static function () { throw new HostedClientAjaxExit(); };
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $handler );
		$_POST = $input;
		ob_start();

		try {
			$page->ajax_change();
		} catch ( HostedClientAjaxExit $finished ) {
			// Inspect the real JSON response below.
		}

		$raw = ob_get_clean();
		remove_filter( 'wp_die_ajax_handler', $handler );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$_POST = [];
		$result = json_decode( $raw, true );

		if ( ! is_array( $result ) || true !== ( $result['success'] ?? null ) ) {
			throw new RuntimeException( 'Native AJAX failed: ' . ( $result['data']['message'] ?? 'invalid JSON' ) );
		}

		return $result['data'];
	};
	$begin = static function () use ( $ajax, $command, $target, $assert ): array {
		$result = $ajax( $command( $target ) );

		if ( is_wp_error( $result ) ) {
			throw new RuntimeException( 'Begin failed: ' . $result->get_error_code() . ': ' . $result->get_error_message() );
		}

		$assert( is_array( $result ) && isset( $result['handoff'] ), 'Free-only Install starts hosted approval' );
		return $result;
	};
	$decide = static function ( string $choice = 'approve' ) use ( $protocol, &$last, $assert ): void {
		$details = $protocol->details( $last['request_id'], $last['browser_token'] );
		$result = $protocol->decide( $last['request_id'], $last['browser_token'], $choice, $details['csrf'] );
		$assert( 200 === $result['status'], 'Hosted ' . $choice . ' decision accepted' );
	};
	$phase = $argv[2] ?? 'first';
	$assert( ! is_plugin_active( 'logical-forms-pro/logical-forms-pro.php' ), 'Pro remains inactive throughout' );
	$assert( is_plugin_active( 'logical-forms/logical-forms.php' ), 'Core stays active' );

	if ( 'first' === $phase ) {
		$bad = $command( $target );
		$bad['lforms_addon_nonce'] = 'forged';
		$assert( is_wp_error( $page->change_state( $bad ) ) && [] === $calls, 'Bad nonce cannot start remote work' );
		$start = $begin();
		$assert( ! is_dir( WP_PLUGIN_DIR . '/' . $target ), 'Starting approval creates no plugin files' );
		$pending = $sdk->pending( $start['intent_id'] );
		$assert( null !== $pending && ! isset( $pending['verifier'] ), 'Browser projection excludes private verifier' );
		$assert( false !== wp_next_scheduled( 'ollicense_expire_installation', [ $user->ID, $start['intent_id'] ] ), 'Short-lived verifier receives cron cleanup' );
		$record = get_option( 'ollicense_installation_' . $user->ID );
		$assert( false === strpos( wp_json_encode( $record ), 'synthetic-license' ), 'Local intent does not store the license key' );
		$_GET['ollicense_installation'] = $start['intent_id'];
		$data = $page->data();
		$assert( null !== $data['pending'], 'Return GET offers a completion form without installing' );
		$data['handoff'] = $start['handoff'];
		ob_start();
		$page->render( [ 'data' => $data ] );
		$html = ob_get_clean();
		$assert( false !== strpos( $html, 'data-logical-forms-installation-handoff' ) && false !== strpos( $html, 'data-logical-forms-installation-resume' ), 'Native no-JS handoff and completion forms are rendered' );
		$dom = new DOMDocument();
		@$dom->loadHTML( $html );
		$xpath = new DOMXPath( $dom );
		$resume_nodes = $xpath->query( '//article[contains(@class,"logical-forms-addon-card")]//form[@data-logical-forms-installation-resume]' );
		$assert( 1 === $resume_nodes->length && $target === $xpath->query( './/input[@name="lforms_addon"]', $resume_nodes->item( 0 ) )->item( 0 )->getAttribute( 'value' ), 'Only the requested card owns the nonce-bound completion action' );
		$assert( 0 === $xpath->query( '//section[@data-logical-forms-addons]/form[@data-logical-forms-installation-resume]' )->length, 'No completion button appears above the license widget' );
		$assert( false === strpos( $html, 'synthetic-license' ) && false === strpos( $html, '<iframe' ) && false === strpos( $html, $record['verifier'] ), 'Handoff markup contains no license key, private verifier or iframe' );
		$_GET['ollicense_installation_result'] = 'cancelled';
		$before_cancel = $calls;
		$cancelled = $page->data();
		$assert( null === $cancelled['pending'] && null === $cancelled['error'] && 'Installation cancelled.' === $cancelled['notice'], 'Cancellation navigation never resumes an intent, even if a stale locator is present' );
		$assert( $before_cancel === $calls && $record === get_option( 'ollicense_installation_' . $user->ID ), 'Cancellation feedback performs no installation request or local intent write' );
		ob_start();
		$page->render( [ 'data' => $cancelled ] );
		$cancelled_html = ob_get_clean();
		$assert( false !== strpos( $cancelled_html, 'Installation cancelled.' ) && false === strpos( $cancelled_html, 'data-logical-forms-installation-resume' ), 'Cancellation renders a quiet notice with no completion form' );
		unset( $_GET['ollicense_installation_result'] );
		unset( $_GET['ollicense_installation'] );
		$cookie = $_COOKIE[ LOGGED_IN_COOKIE ];
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $user->ID, time() + 3600, 'logged_in', 'different-session' );
		$assert( null === $sdk->pending( $start['intent_id'] ), 'Different browser session cannot resume' );
		$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
		$deny = static function ( $allowed ) { return false; };
		add_filter( 'file_mod_allowed', $deny );
		$assert( null === $sdk->pending( $start['intent_id'] ), 'Changed filesystem policy blocks completion' );
		remove_filter( 'file_mod_allowed', $deny );
		$deny_cap = static function ( array $caps ): array { $caps['install_plugins'] = false; return $caps; };
		add_filter( 'user_has_cap', $deny_cap );
		$assert( null === $sdk->pending( $start['intent_id'] ), 'Revoked installation capability blocks completion' );
		remove_filter( 'user_has_cap', $deny_cap );
		$before = count( $calls );
		$assert( is_wp_error( $page->change_state( $command( 'logical-forms-user-registration', 'complete_install', $start['intent_id'] ) ) ) && $before === count( $calls ), 'Changing the requested add-on cannot redeem the intent' );
		$license = get_option( 'lforms_license' );
		update_option( 'lforms_license', array_merge( $license, [ 'key' => 'changed-license' ] ), false );
		$assert( is_wp_error( $page->change_state( $command( $target, 'complete_install', $start['intent_id'] ) ) ) && $before === count( $calls ), 'Changing the saved license cannot reuse approval' );
		update_option( 'lforms_license', $license, false );
		$record['expires_at'] = time() - 1;
		update_option( 'ollicense_installation_' . $user->ID, $record, false );
		wp_set_current_user( 0 );
		\OddlyLogical\Licensing\Compatibility\WPGeo\HostedInstallation::expire( $user->ID, $start['intent_id'] );
		wp_set_current_user( $user->ID );
		$assert( null === $sdk->pending( $start['intent_id'] ) && false === get_option( 'ollicense_installation_' . $user->ID ), 'Expired intent cannot resume and is removed' );

		$start = $begin();
		$first_intent = $start['intent_id'];
		$start = $begin();
		$assert( null === $sdk->pending( $first_intent ), 'A newer explicit request replaces the older local intent' );
		\OddlyLogical\Licensing\Compatibility\WPGeo\HostedInstallation::expire( $user->ID, $first_intent );
		$assert( null !== $sdk->pending( $start['intent_id'] ), 'Old cleanup cannot delete a newer local intent' );
		$held = get_option( 'ollicense_installation_' . $user->ID );
		$claim = new ReflectionMethod( $sdk, 'consume' );
		$claim->setAccessible( true );
		$assert( true === $claim->invoke( $sdk, $held ) && false === $claim->invoke( $sdk, $held ), 'Actual SQL claims the same held intent only once' );

		$cases = [ 'pending', 'cancel', 'wrong_context', 'wrong_ticket', 'corrupt', 'revoked', 'existing_folder', 'valid' ];

		foreach ( $cases as $case ) {
			$mode = $case;
			$start = $begin();

			if ( 'pending' !== $case ) {
				$decide( 'cancel' === $case ? 'cancel' : 'approve' );
			}

			$access->allowed = 'revoked' !== $case;

			if ( 'existing_folder' === $case ) {
				mkdir( WP_PLUGIN_DIR . '/' . $target );
				file_put_contents( WP_PLUGIN_DIR . '/' . $target . '/sentinel', 'preserve' );
			}

			$result = $page->change_state( $command( $target, 'complete_install', $start['intent_id'] ) );
			$access->allowed = true;

			if ( 'existing_folder' === $case ) {
				$assert( is_wp_error( $result ) && 'preserve' === file_get_contents( WP_PLUGIN_DIR . '/' . $target . '/sentinel' ), 'A destination appearing during approval is never overwritten' );
				unlink( WP_PLUGIN_DIR . '/' . $target . '/sentinel' );
				rmdir( WP_PLUGIN_DIR . '/' . $target );
			}

			if ( 'valid' === $case ) {
				if ( is_wp_error( $result ) ) {
					throw new RuntimeException( 'Approved execution failed: ' . $result->get_error_message() );
				}

				$assert( true === $result && is_file( WP_PLUGIN_DIR . '/' . $target . '/' . $target . '.php' ), 'Approved first add-on installs through native WordPress' );
				$assert( ! is_plugin_active( $target . '/' . $target . '.php' ), 'First installation remains inactive' );
			} else {
				$assert( is_wp_error( $result ) && ! is_dir( WP_PLUGIN_DIR . '/' . $target ), $case . ': no plugin is installed' );
			}

			$before = count( $calls );
			$assert( is_wp_error( $page->change_state( $command( $target, 'complete_install', $start['intent_id'] ) ) ) && $before === count( $calls ), $case . ': completion cannot be replayed or fall back to direct licensing' );
		}

		$assert( ! in_array( '/wp-json/wpgeo-account/v1/downloads/license-tickets', $calls, true ), 'First-install flow never requests a direct key ticket' );
		$assert( true === $page->change_state( $command( $target, 'activate' ), false ), 'First paid add-on can be activated independently of Pro' );
	} elseif ( 'direct' === $phase ) {
		$assert( is_plugin_active( $target . '/' . $target . '.php' ), 'Previous request activated the non-Pro provider' );
		$license = get_option( 'lforms_license' );
		update_option( 'lforms_license', array_merge( $license, [ 'status' => 'invalid' ] ), false );
		$assert( is_wp_error( $page->change_state( $command( 'logical-forms-geo-my-wp' ) ) ) && [] === $calls, 'Active provider with an invalid saved license sends no installation request' );
		update_option( 'lforms_license', $license, false );
		$access->allowed = false;
		$assert( is_wp_error( $page->change_state( $command( 'logical-forms-geo-my-wp' ) ) ), 'Fresh store denial rejects direct installation despite cached valid license' );
		$access->allowed = true;
		$result = $ajax( $command( 'logical-forms-geo-my-wp' ) );
		$assert( isset( $result['html'] ) && is_file( WP_PLUGIN_DIR . '/logical-forms-geo-my-wp/logical-forms-geo-my-wp.php' ), 'Active Create Posts enables a direct native AJAX installation' );
		$assert( ! in_array( '/wp-json/wpgeo-account/v1/installations/requests', $calls, true ), 'Subsequent installation requires no hosted handoff' );
		$assert( true === $page->change_state( $command( $target, 'deactivate' ) ), 'Last active paid provider can be deactivated' );
		$result = $page->change_state( $command( 'logical-forms-user-registration' ) );
		$assert( is_array( $result ) && isset( $result['handoff'] ), 'Deactivating the last paid provider restores hosted approval immediately' );
		$assert( true === $page->change_state( $command( 'logical-forms-help-scout', 'activate' ), false ), 'A different paid add-on can be activated without Pro' );
	} else {
		$assert( is_plugin_active( 'logical-forms-help-scout/logical-forms-help-scout.php' ), 'Help Scout provider loaded on a fresh request' );
		$assert( true === $page->change_state( $command( 'logical-forms-user-registration' ) ), 'Active Help Scout also enables subsequent direct installations' );
		$assert( ! in_array( '/wp-json/wpgeo-account/v1/installations/requests', $calls, true ), 'Second non-Pro provider needs no hosted approval' );
	}

	$assert( is_plugin_active( 'logical-forms/logical-forms.php' ) && ! is_plugin_active( 'logical-forms-pro/logical-forms-pro.php' ), 'Core stays active and Pro remains optional after installation' );
	$assert( [] === $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'wpgeofw_account_install_lock_%'" ), 'Destination leases are released' );
	echo wp_json_encode( [
		'phase'  => $phase,
		'checks' => $checks,
		'routes' => $calls
	], JSON_PRETTY_PRINT ) . "\n";
} finally {
	$db->query( "DROP TABLE IF EXISTS {$prefix}wpgeo_account_installation_approvals" );

	foreach ( $paths as $path ) {
		wp_delete_file( $path );
	}
}
