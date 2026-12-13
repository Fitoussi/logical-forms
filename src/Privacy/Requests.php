<?php
/**
 * Native WordPress privacy request adapter and bounded progress.
 *
 * @package LogicalForms\Privacy
 */

namespace LogicalForms\Privacy;

use LogicalForms\Database\AdvisoryLock;
use LogicalForms\Http\RequestFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serialize each request without caching answers or assuming email is identity.
 */
final class Requests {

	/**
	 * Register native adapters once per initialized runtime.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', [ self::class, 'exporters' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ self::class, 'erasers' ] );
	}

	/**
	 * Add the native exporter.
	 *
	 * @param array $items Native declarations.
	 * @return array Exporters.
	 */
	public static function exporters( array $items ): array {
		$items['logical-forms'] = [
			'exporter_friendly_name' => __( 'Logical Forms', 'logical-forms' ),
			'callback'               => [ self::class, 'export_page' ],
		];
		return $items;
	}

	/**
	 * Add the native eraser.
	 *
	 * @param array $items Native declarations.
	 * @return array Erasers.
	 */
	public static function erasers( array $items ): array {
		$items['logical-forms'] = [
			'eraser_friendly_name' => __( 'Logical Forms', 'logical-forms' ),
			'callback'             => [ self::class, 'erase_page' ],
		];
		return $items;
	}

	/**
	 * Export through the already-authorized native request.
	 *
	 * @param string $email Native request email.
	 * @param int    $page One-based page.
	 * @return array|\WP_Error Export page.
	 */
	public static function export_page( string $email, int $page = 1 ) {
		return self::native_page( $email, $page, false );
	}

	/**
	 * Erase through the already-authorized native request.
	 *
	 * @param string $email Native request email.
	 * @param int    $page One-based page.
	 * @return array|\WP_Error Erasure page.
	 */
	public static function erase_page( string $email, int $page = 1 ) {
		return self::native_page( $email, $page, true );
	}

	/**
	 * Validate transport binding rather than trusting a posted request ID.
	 *
	 * @param string $email Callback email.
	 * @param int    $page One-based page.
	 * @param bool   $erase Erasure instead of export.
	 * @return array|\WP_Error Result.
	 */
	private static function native_page( string $email, int $page, bool $erase ) {
		$id        = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$nonce     = RequestFields::post_nonce( 'security' );
		$operation = $erase ? 'erase' : 'export';
		$request   = wp_get_user_request( $id );

		if ( ! wp_verify_nonce( $nonce, 'wp-privacy-' . $operation . '-personal-data-' . $id ) || ! $request || self::email( $request->email ) !== self::email( $email ) ) {
			return self::error();
		}

		return self::process( $id, $page, $erase );
	}

	/**
	 * Process an explicit native request for trusted administration/CLI callers.
	 *
	 * Native force requests are allowed by WordPress. This method still requires
	 * operation-specific privacy capabilities and Logical's management permission.
	 *
	 * @param int  $id WordPress privacy request identity.
	 * @param int  $page One-based sequential page.
	 * @param bool $erase Whether to erase.
	 * @return array|\WP_Error Native response.
	 */
	public static function process( int $id, int $page, bool $erase = false ) {
		$type    = $erase ? 'remove_personal_data' : 'export_personal_data';
		$request = wp_get_user_request( $id );

		if ( ! self::allowed( $erase ) || ! $request || $request->action_name !== $type || ! is_email( $request->email ) || $page < 1 || $page > 100000 ) {
			return self::error();
		}

		$name = 'lforms-privacy:' . get_current_blog_id() . ':' . $id;
		$lock = AdvisoryLock::acquire_independent( $name, 'lforms-privacy', 2, '.logical-forms-privacy.lock' );

		if ( '' === $lock ) {
			return self::error();
		}

		try {
			// Loading the native request can prime post meta before another worker finishes.
			wp_cache_delete( $id, 'post_meta' );
			return self::locked_page( $id, $page, $erase, self::email( $request->email ) );
		} catch ( \Throwable $failure ) {
			return self::error();
		} finally {
			AdvisoryLock::release( $lock );
		}
	}

	/**
	 * Advance ID cursors and retain only numeric progress, never exported answers.
	 *
	 * @param int    $id Request identity.
	 * @param int    $page Sequential page.
	 * @param bool   $erase Operation.
	 * @param string $email Normalized requested address.
	 * @return array|\WP_Error Native response.
	 */
	private static function locked_page( int $id, int $page, bool $erase, string $email ) {
		global $wpdb;
		$key = '_lforms_privacy_progress';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read committed progress under the lock, independently of the object cache.
		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE post_id=%d AND meta_key=%s ORDER BY meta_id LIMIT 1', $wpdb->postmeta, $id, $key ) );

		if ( $wpdb->last_error ) {
			return self::error();
		}

		$state   = maybe_unserialize( $raw );
		$streams = [
			'entries' => [
				'scan'  => [ Entries::class, 'scan' ],
				'upper' => [ Entries::class, 'upper' ],
			],
			'files'   => [
				'scan'  => [ Files::class, 'scan' ],
				'upper' => [ Files::class, 'upper' ],
			],
		];

		foreach ( Contributors::all() as $owner => $callbacks ) {
			if ( isset( $callbacks['scan'], $callbacks['upper'] ) ) {
				$streams[ $owner ] = $callbacks;
			}
		}

		$binding = hash_hmac( 'sha256', get_current_blog_id() . ':' . $id . ':' . (int) $erase . ':' . $email, wp_salt( 'auth' ) );

		if ( ! is_array( $state ) || (int) ( $state['expires'] ?? 0 ) < time() ) {
			if ( 1 !== $page ) {
				return self::error();
			}

			$uppers = [];

			foreach ( $streams as $owner => $callbacks ) {
				$upper = call_user_func( $callbacks['upper'] );

				if ( is_wp_error( $upper ) ) {
					return $upper;
				}

				$uppers[ $owner ] = (int) $upper;
			}

			$state = [
				'binding' => $binding,
				'expires' => time() + DAY_IN_SECONDS,
				'sources' => array_keys( $streams ),
				'uppers'  => $uppers,
				'source'  => 0,
				'cursor'  => 0,
				'page'    => 0,
			];
		}

		$next_page = $state['page'] + 1;
		$sources   = array_keys( $streams );

		if ( ! hash_equals( $binding, $state['binding'] ) || $state['sources'] !== $sources || ( $page !== $next_page && $page !== $state['page'] ) ) {
			return self::error();
		}

		$repeat = $page === $state['page'];

		if ( $repeat && $erase ) {
			return $state['last_result'];
		}

		$input = $repeat ? $state['last_input'] : [ $state['source'], $state['cursor'] ];
		$owner = $state['sources'][ $input[0] ] ?? null;

		if ( null === $owner ) {
			return self::error();
		}

		$upper  = $repeat ? $state['last_upper'] : $state['uppers'][ $owner ];
		$result = call_user_func( $streams[ $owner ]['scan'], $email, (int) $input[1], (int) $upper, $erase );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$unavailable              = Contributors::unavailable();
		$result['messages']       = array_merge( $result['messages'], $unavailable );
		$result['items_retained'] = $result['items_retained'] || (bool) $unavailable;
		$next_source              = $input[0] + (int) $result['done'];
		$response                 = $erase
			? [
				'items_removed'  => $result['items_removed'],
				'items_retained' => $result['items_retained'],
				'messages'       => array_values( array_unique( $result['messages'] ) ),
				'done'           => $next_source >= count( $streams ),
			]
			: [
				'data' => $result['data'],
				'done' => $next_source >= count( $streams ),
			];

		if ( ! $erase && $unavailable ) {
			$response['data'][] = Projection::item(
				'coverage',
				'coverage',
				[
					[
						'name'  => __( 'Manual review required', 'logical-forms' ),
						'value' => implode( ' ', $unavailable ),
					],
				]
			);
		}

		if ( ! $repeat ) {
			$state['last_input'] = $input;
			$state['last_upper'] = $result['cursor'];
			$state['source']     = $next_source;
			$state['cursor']     = $result['done'] ? 0 : $result['cursor'];
			$state['page']       = $page;
			$state['last_done']  = $response['done'];

			if ( $erase ) {
				$state['last_result'] = $response;
			}

			if ( false === update_post_meta( $id, $key, $state ) && get_post_meta( $id, $key, true ) !== $state ) {
				return self::error();
			}
		}

		$response['done'] = $state['last_done'];
		return $response;
	}

	/**
	 * Start a stream result with native flags and internal numeric progress.
	 *
	 * @param int $cursor Existing cursor.
	 * @return array Empty result.
	 */
	public static function result( int $cursor ): array {
		return [
			'cursor'         => $cursor,
			'data'           => [],
			'done'           => true,
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => [],
		];
	}

	/**
	 * Preserve native permissions at every public privacy storage boundary.
	 *
	 * @param bool $erase Erasure instead of export.
	 * @return bool Whether this administrator can run the operation.
	 */
	public static function allowed( bool $erase ): bool {
		$cap = $erase ? 'erase_others_personal_data' : 'export_others_personal_data';
		return current_user_can( 'manage_options' ) && current_user_can( $cap ) && ( ! $erase || current_user_can( 'delete_users' ) );
	}

	/**
	 * Match complete ASCII-compatible email addresses without accent folding.
	 *
	 * @param string $email Address.
	 * @return string Trimmed case-normalized address.
	 */
	public static function email( string $email ): string {
		return strtolower( trim( $email ) );
	}

	/**
	 * Return a bounded request failure without personal data.
	 *
	 * @return \WP_Error Safe error.
	 */
	public static function error(): \WP_Error {
		return new \WP_Error( 'logical_forms_privacy_request', __( 'Logical Forms could not complete this privacy page. Check permissions and integration availability, then retry the current page or start a new request.', 'logical-forms' ) );
	}
}
