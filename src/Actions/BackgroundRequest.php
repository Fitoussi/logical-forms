<?php
/**
 * Immediate site-local worker requests with single-use server-owned tickets.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Storage;
use LogicalForms\Http\ActionWorkerController;
use LogicalForms\Http\Routes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Atomic single-use credentials in this site's non-autoloaded options.

/**
 * Authorize bounded worker work without browser sessions or caller-supplied payloads.
 *
 * @internal
 */
final class BackgroundRequest {

	/**
	 * Namespace only short-lived worker credentials owned by this site.
	 *
	 * @var string
	 */
	private const PREFIX = 'lforms_worker_ticket_';

	/**
	 * Coalesce newly committed work until the current response shuts down.
	 *
	 * @var array
	 */
	private array $pending = [];

	/**
	 * Current composed worker.
	 *
	 * @var Runner
	 */
	private Runner $runner;

	/**
	 * Receive the same runner and provider catalog as normal cron execution.
	 *
	 * @param Runner $runner Current composed worker.
	 */
	public function __construct( Runner $runner ) {
		$this->runner = $runner;
	}

	/**
	 * Queue at most one form's bounded run collection for immediate dispatch.
	 *
	 * @param array $ids Server-owned run identities, never prepared mail content.
	 *
	 * @return void
	 */
	public function queue( array $ids ): void {
		foreach ( $ids as $id ) {
			if ( is_int( $id ) && $id > 0 ) {
				$this->pending[ $id ] = $id;
			}
		}

		if ( $this->pending && ! has_action( 'shutdown', [ $this, 'flush' ] ) ) {
			add_action(
				'shutdown',
				[
					$this,
					'flush',
				],
				0
			);
		}
	}

	/**
	 * Send one small nonblocking loopback; cron remains independent recovery.
	 *
	 * @return void
	 */
	public function flush(): void {
		$ids           = array_slice( array_values( $this->pending ), 0, 100 );
		$this->pending = [];

		try {
			$this->send( $ids );
		} catch ( \Throwable $failure ) {
			self::failed( 'dispatch_exception' );
		}
	}

	/**
	 * Mint and dispatch a bounded request after observer/filter failures are contained.
	 *
	 * @param array $ids Server-selected run identities.
	 *
	 * @return void
	 */
	private function send( array $ids ): void {

		if ( ! $ids || true !== apply_filters( 'logical_forms_action_background_request', true, $ids ) ) {
			return;
		}

		self::cleanup();
		$ticket = bin2hex( random_bytes( 32 ) );
		$name   = self::PREFIX . hash( 'sha256', $ticket );
		$value  = wp_json_encode(
			[
				'expires' => time() + 5 * MINUTE_IN_SECONDS,
				'blog'    => get_current_blog_id(),
				'ids'     => $ids,
			]
		);

		if ( ! add_option( $name, $value, '', false ) ) {
			self::failed( 'credential_storage' );
			return;
		}

		$worker_url = Routes::url( ActionWorkerController::PATH );
		$response   = wp_remote_post(
			$worker_url,
			[
				'timeout'     => 1,
				'blocking'    => false,
				'redirection' => 0,
				// Match WordPress cron's local HTTPS verification policy; no external URL is accepted.
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- This is WordPress's existing local SSL policy filter, including its request URL argument.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false, $worker_url ),
				'cookies'     => [],
				'headers'     => [
					'Content-Type' => 'application/json',
				],
				'body'        => wp_json_encode(
					[
						'ticket' => $ticket,
					]
				),
			]
		);

		if ( is_wp_error( $response ) ) {
			delete_option( $name );
			self::failed( 'loopback_request' );
		}
	}

	/**
	 * Validate a ticket without consuming its server-owned authorization.
	 *
	 * @param array $input Decoded credential values.
	 *
	 * @return bool|\WP_Error Whether the ticket currently authorizes work.
	 */
	public function verify( array $input ) {
		$credential = self::credential( $input );
		return is_wp_error( $credential ) ? $credential : true;
	}

	/**
	 * Consume a valid credential exactly once before using its stored run IDs.
	 *
	 * @param array $input Decoded JSON body values.
	 *
	 * @return array|\WP_Error Safe processed count or bounded authorization error.
	 */
	public function process( array $input ) {
		$credential = self::credential( $input );

		if ( is_wp_error( $credential ) ) {
			return $credential;
		}

		global $wpdb;
		$consumed = 1 === $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name=%s AND BINARY option_value=%s', $wpdb->options, $credential['name'], $credential['value'] ) );
		wp_cache_delete( $credential['name'], 'options' );

		if ( ! $consumed ) {
			return self::forbidden();
		}

		delete_transient( 'lforms_worker_dispatch_error' );
		return $this->runner->batch( $credential['ids'] );
	}

	/**
	 * Read and validate the site's short-lived server-owned work authorization.
	 *
	 * @param array $input Decoded JSON body values.
	 *
	 * @return array|\WP_Error Stored proof or indistinguishable authorization error.
	 */
	private static function credential( array $input ) {
		$ticket = $input['ticket'] ?? null;

		if ( count( $input ) !== 1 || ! is_string( $ticket ) || ! preg_match( '/^[a-f0-9]{64}$/D', $ticket ) ) {
			return self::forbidden();
		}

		$name  = self::PREFIX . hash( 'sha256', $ticket );
		$value = get_option( $name, null );
		$data  = is_string( $value ) ? json_decode( $value, true ) : null;

		if (
			! is_array( $data )
			|| ( $data['blog'] ?? null ) !== get_current_blog_id()
			|| ! is_int( $data['expires'] ?? null )
			|| $data['expires'] < time()
			|| $data['expires'] > time() + 5 * MINUTE_IN_SECONDS
			|| ! is_array( $data['ids'] ?? null )
			|| ! array_is_list( $data['ids'] )
			|| ! $data['ids']
			|| count( $data['ids'] ) > 100
		) {
			return self::forbidden();
		}

		foreach ( $data['ids'] as $id ) {
			if ( ! is_int( $id ) || $id <= 0 ) {
				return self::forbidden();
			}
		}

		return [
			'name'  => $name,
			'value' => $value,
			'ids'   => $data['ids'],
		];
	}

	/**
	 * Reap bounded expired credentials on dispatch and recurring maintenance.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name,option_value FROM %i WHERE option_name LIKE %s ORDER BY option_id LIMIT 100', $wpdb->options, $wpdb->esc_like( self::PREFIX ) . '%' ), ARRAY_A );

		foreach ( $rows as $row ) {
			$data = json_decode( $row['option_value'], true );

			if ( ! is_array( $data ) || ( $data['expires'] ?? 0 ) < time() ) {
				delete_option( $row['option_name'] );
			}
		}
	}

	/**
	 * Record only a bounded dispatch failure; never log tickets or mail payloads.
	 *
	 * @param string $code Safe fixed diagnostic code.
	 *
	 * @return void
	 */
	private static function failed( string $code ): void {
		set_transient( 'lforms_worker_dispatch_error', $code, 10 * MINUTE_IN_SECONDS );
		try {
			do_action( 'logical_forms_action_background_failed', $code );
		} catch ( \Throwable $failure ) {
			// Delivery recovery is independent of diagnostic observers.
			return;
		}
	}

	/**
	 * Keep invalid/expired/replayed credentials indistinguishable.
	 *
	 * @return \WP_Error Authorization error.
	 */
	private static function forbidden(): \WP_Error {
		return Storage::error( 'logical_forms_worker_forbidden', __( 'This worker request could not be verified.', 'logical-forms' ), 403 );
	}
}
