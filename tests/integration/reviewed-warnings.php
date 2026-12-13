<?php
/**
 * Verify worker SSL filter compatibility and unchanged authorization boundaries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Actions\BackgroundRequest;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Runner;
use LogicalForms\Http\ActionWorkerController;
use LogicalForms\Http\Routes;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf_reviewed_warnings_20261201' !== DB_NAME || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Owned disposable reviewed-warning fixture only.' );
}

/**
 * Observe native filter and HTTP calls without making a real worker request.
 */
final class LogicalFormsReviewedWarningsFixture {

	/**
	 * Successful assertions.
	 *
	 * @var array
	 */
	private static array $checks = [];

	/**
	 * Request captured by native pre_http_request short-circuiting.
	 *
	 * @var array
	 */
	private static array $requests = [];

	/**
	 * Arguments received by the SSL policy callback.
	 *
	 * @var array
	 */
	private static array $policies = [];

	/**
	 * Current synthetic policy result.
	 *
	 * @var bool
	 */
	private static bool $policy = false;

	/**
	 * Whether the mocked HTTP transport should fail.
	 *
	 * @var bool
	 */
	private static bool $transport_failure = false;

	/**
	 * Whether the SSL policy callback should throw.
	 *
	 * @var bool
	 */
	private static bool $policy_failure = false;

	/**
	 * Number of worker URL resolutions in this dispatch.
	 *
	 * @var int
	 */
	private static int $url_calls = 0;

	/**
	 * Enforce the documented two-argument WordPress SSL callback signature.
	 *
	 * @param bool   $verify Incoming local verification policy.
	 * @param string $url Exact request URL; intentionally required.
	 *
	 * @return bool Synthetic policy decision.
	 */
	public static function ssl_policy( bool $verify, string $url ): bool {
		self::$policies[] = [ $verify, $url ];

		if ( self::$policy_failure ) {
			throw new RuntimeException( 'fixture-policy-failure' );
		}

		return self::$policy;
	}

	/**
	 * Verify existing one-argument callbacks remain supported.
	 *
	 * @param bool $verify Incoming local verification policy.
	 *
	 * @return bool Unchanged policy.
	 */
	public static function legacy_ssl_policy( bool $verify ): bool {
		self::$policies[] = [ $verify ];
		return $verify;
	}

	/**
	 * Count resolution of this worker's URL, without modifying native routing.
	 *
	 * @param string $url Native REST URL.
	 * @param string $path REST path.
	 *
	 * @return string Original URL.
	 */
	public static function rest_url( string $url, string $path ): string {
		if ( Routes::API_NAMESPACE . ActionWorkerController::PATH === ltrim( $path, '/' ) ) {
			++self::$url_calls;
		}

		return $url;
	}

	/**
	 * Capture transport options and refuse all actual outbound HTTP.
	 *
	 * @param mixed  $response Prior short-circuit result.
	 * @param array  $args Native HTTP request arguments.
	 * @param string $url Request URL.
	 *
	 * @return array|\WP_Error Synthetic response.
	 */
	public static function http( $response, array $args, string $url ) {
		self::$requests[] = [ $url, $args ];

		if ( self::$transport_failure ) {
			return new WP_Error( 'fixture_transport_blocked', 'Synthetic offline transport.' );
		}

		return [
			'response' => [ 'code' => 200 ],
			'headers'  => [],
			'body'     => '{}',
		];
	}

	/**
	 * Record a safe assertion label without exposing ticket values.
	 *
	 * @param bool   $passed Expected outcome.
	 * @param string $label Nonsecret case description.
	 *
	 * @return void
	 */
	private static function check( bool $passed, string $label ): void {
		if ( ! $passed ) {
			throw new RuntimeException( $label );
		}

		self::$checks[] = $label;
	}

	/**
	 * Remove only owned synthetic worker tickets in the guarded disposable DB.
	 *
	 * @return void
	 */
	private static function clear_tickets(): void {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'lforms_worker_ticket_' ) . '%' ) );

		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * Run native dispatch cases, keeping policy, route and authorization intact.
	 *
	 * @return void
	 */
	public static function execute(): void {
		$expected_url = Routes::url( ActionWorkerController::PATH );
		$background = ( new Runner( Registry::core() ) )->background();
		$modes = [ 'default', 'verify_false', 'verify_true', 'legacy', 'transport_failure', 'policy_failure' ];
		$prior_error = get_transient( 'lforms_worker_dispatch_error' );
		add_filter( 'rest_url', [ self::class, 'rest_url' ], 10, 2 );
		add_filter( 'pre_http_request', [ self::class, 'http' ], 10, 3 );

		try {
			foreach ( $modes as $mode ) {
				self::$requests = [];
				self::$policies = [];
				self::$url_calls = 0;
				self::$policy = 'verify_true' === $mode;
				self::$transport_failure = 'transport_failure' === $mode;
				self::$policy_failure = 'policy_failure' === $mode;
				delete_transient( 'lforms_worker_dispatch_error' );
				$callback = 'legacy' === $mode ? 'legacy_ssl_policy' : 'ssl_policy';

				if ( 'default' !== $mode ) {
					add_filter( 'https_local_ssl_verify', [ self::class, $callback ], 10, 'legacy' === $mode ? 1 : 2 );
				}

				try {
					$background->queue( [ 900001 ] );
					$background->flush();
				} finally {
					remove_filter( 'https_local_ssl_verify', [ self::class, $callback ], 10 );
				}

				self::check( 1 === self::$url_calls, $mode . ': worker URL is resolved once' );
				self::check( 'default' === $mode ? [] === self::$policies : ( 'legacy' === $mode ? [ [ false ] ] === self::$policies : [ [ false, $expected_url ] ] === self::$policies ), $mode . ': callback signature and URL match native policy' );

				if ( 'policy_failure' === $mode ) {
					self::check( [] === self::$requests, 'Policy exception prevents HTTP dispatch' );
					self::check( 'dispatch_exception' === get_transient( 'lforms_worker_dispatch_error' ), 'Policy exception retains the bounded existing failure code' );
					self::clear_tickets();
					continue;
				}

				self::check( 1 === count( self::$requests ), $mode . ': exactly one simulated request' );
				list( $url, $args ) = self::$requests[0];
				self::check( $expected_url === $url, $mode . ': policy and HTTP request use the same URL' );
				self::check( self::$policy === $args['sslverify'], $mode . ': returned SSL policy is preserved' );
				self::check( 'POST' === $args['method'] && false === $args['blocking'] && 1 === $args['timeout'] && 0 === $args['redirection'], $mode . ': original bounded transport options' );
				self::check( [] === $args['cookies'], $mode . ': request carries no browser cookies' );
				$input = json_decode( $args['body'], true );
				self::check( [ 'ticket' ] === array_keys( $input ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $input['ticket'] ), $mode . ': only the server-issued ticket is transmitted' );

				if ( 'transport_failure' === $mode ) {
					self::check( is_wp_error( $background->verify( $input ) ), 'HTTP failure removes its authorization ticket' );
					self::check( 'loopback_request' === get_transient( 'lforms_worker_dispatch_error' ), 'HTTP failure retains its bounded diagnostic' );
				} else {
					self::check( true === $background->verify( $input ) && true === $background->verify( $input ), $mode . ': permission checks do not consume the ticket' );
					$result = $background->process( $input );
					self::check( is_array( $result ) && 0 === $result['processed'], $mode . ': authorized request consumes a valid ticket without inventing a run' );
					self::check( is_wp_error( $background->verify( $input ) ) && is_wp_error( $background->process( $input ) ), $mode . ': consumed tickets cannot authorize replay' );
					self::check( false === get_transient( 'lforms_worker_dispatch_error' ), $mode . ': no dispatch failure' );
				}
			}

			Browser::no_cache();
			Browser::no_cache();
			self::check( defined( 'DONOTCACHEPAGE' ) && true === DONOTCACHEPAGE, 'Shared cache opt-out remains true and idempotent' );
			self::$requests = [];
			self::$policies = [];
			self::$url_calls = 0;
			$background->flush();
			self::check( [] === self::$requests && [] === self::$policies && 0 === self::$url_calls, 'Empty queue creates no request or SSL policy call' );
		} finally {
			remove_filter( 'rest_url', [ self::class, 'rest_url' ], 10 );
			remove_filter( 'pre_http_request', [ self::class, 'http' ], 10 );
			remove_action( 'shutdown', [ $background, 'flush' ], 0 );
			self::clear_tickets();
			delete_transient( 'lforms_worker_dispatch_error' );

			if ( false !== $prior_error ) {
				set_transient( 'lforms_worker_dispatch_error', $prior_error, 10 * MINUTE_IN_SECONDS );
			}
		}

		echo wp_json_encode( [
			'passed'                      => count( self::$checks ),
			'checks'                      => self::$checks,
			'native_wordpress_hooks'      => true,
			'outbound_requests_simulated' => true
		] );
	}
}

LogicalFormsReviewedWarningsFixture::execute();
