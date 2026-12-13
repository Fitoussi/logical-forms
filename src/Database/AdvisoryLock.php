<?php
/**
 * Manage advisory locks on MySQL and WordPress SQLite databases.
 *
 * @package LogicalForms\Database
 */

namespace LogicalForms\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- MySQL advisory locks are owned by the current connection.

/**
 * Serialize competing workers within the scope and timeout of each operation.
 */
final class AdvisoryLock {

	/**
	 * SQLite file handles and outstanding acquisitions in this request, keyed by file key.
	 *
	 * @var array
	 */
	private static array $file_locks = [];

	/**
	 * Acquire the connection lock or share the SQLite handle for nested claims.
	 *
	 * @param string $name Site- or operation-scoped MySQL lock name (up to 64 bytes).
	 * @param string $file_key Stable namespaced SQLite file key containing lowercase letters, digits, underscores or hyphens.
	 * @param int    $wait Maximum wait in seconds.
	 * @return string Acquisition to release, or an empty string on failure.
	 */
	public static function acquire( string $name, string $file_key, int $wait ): string {
		return self::claim( $name, $file_key, $wait, true );
	}

	/**
	 * Acquire the connection lock or open a separate SQLite handle on every attempt.
	 *
	 * @param string $name Scoped MySQL lock name.
	 * @param string $file_key Namespaced SQLite file key.
	 * @param int    $wait Maximum wait in seconds.
	 * @param string $file_basename Optional existing SQLite lock basename beside the database; empty retains the file-key path.
	 * @return resource|string SQLite handle, MySQL name or an empty string on failure.
	 */
	public static function acquire_independent( string $name, string $file_key, int $wait, string $file_basename = '' ) {
		return self::claim( $name, $file_key, $wait, false, $file_basename );
	}

	/**
	 * Claim the named lock with the caller's SQLite nesting policy.
	 *
	 * @param string $name Scoped MySQL lock name.
	 * @param string $file_key Namespaced SQLite file key.
	 * @param int    $wait Maximum wait in seconds.
	 * @param bool   $share_handle Whether nested claims may reuse the current SQLite handle.
	 * @param string $file_basename Optional existing SQLite lock basename beside the database.
	 * @return resource|string Acquired handle or token, or an empty string on failure.
	 */
	private static function claim( string $name, string $file_key, int $wait, bool $share_handle, string $file_basename = '' ) {
		global $wpdb;

		if ( '' === $name || strlen( $name ) > 64 || $wait < 0 || ! preg_match( '/^[a-z0-9_-]+$/D', $file_key ) ) {
			return '';
		}

		if ( '' !== $file_basename && ! preg_match( '/^\.?[a-z0-9][a-z0-9._-]*\.lock$/D', $file_basename ) ) {
			return '';
		}

		if ( ! ( $wpdb instanceof \WP_SQLite_DB ) ) {
			return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', $name, $wait ) ) ? $name : '';
		}

		if ( ! $share_handle || ! isset( self::$file_locks[ $file_key ] ) ) {
			$handle = self::open_file_lock( $file_key, $wait, $file_basename );

			if ( false === $handle ) {
				return '';
			}

			if ( ! $share_handle ) {
				return $handle;
			}

			self::$file_locks[ $file_key ] = [
				'handle' => $handle,
				'owners' => [],
			];
		}

		// Each nested acquisition keeps the handle open until its own token is released.
		$token = $file_key . ':' . wp_generate_uuid4();
		self::$file_locks[ $file_key ]['owners'][ $token ] = true;
		return $token;
	}

	/**
	 * Acquire a persistent, empty lock file beside the SQLite database.
	 *
	 * @param string $file_key Validated SQLite file key.
	 * @param int    $wait Maximum wait in seconds.
	 * @param string $file_basename Validated lock basename, or empty for the file-key path.
	 * @return resource|false Owned file handle or failure.
	 */
	private static function open_file_lock( string $file_key, int $wait, string $file_basename ) {
		if ( ! defined( 'FQDB' ) || ! is_file( FQDB ) ) {
			return false;
		}

		$path = '' === $file_basename ? FQDB . '.' . $file_key . '.lock' : dirname( FQDB ) . '/' . $file_basename;
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- flock needs a local handle. Fail closed if the database directory is unavailable.
		$handle = @fopen( $path, 'c' );

		if ( false === $handle ) {
			return false;
		}

		$deadline = microtime( true ) + $wait;
		do {
			if ( flock( $handle, LOCK_EX | LOCK_NB, $busy ) ) {
				return $handle;
			}

			if ( ! $busy || 0 === $wait ) {
				break;
			}

			usleep( 20000 );
		} while ( microtime( true ) < $deadline );

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the unused file handle.
		return false;
	}

	/**
	 * Release one acquisition, leaving other nested acquisitions in place.
	 *
	 * @param resource|string $name Acquisition returned by this class.
	 * @return void
	 */
	public static function release( $name ): void {
		global $wpdb;

		if ( is_resource( $name ) ) {
			fclose( $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the independently owned handle.
			return;
		}

		if ( $wpdb instanceof \WP_SQLite_DB ) {
			$file_key = explode( ':', $name, 2 )[0];

			if ( isset( self::$file_locks[ $file_key ]['owners'][ $name ] ) ) {
				unset( self::$file_locks[ $file_key ]['owners'][ $name ] );

				if ( empty( self::$file_locks[ $file_key ]['owners'] ) ) {
					fclose( self::$file_locks[ $file_key ]['handle'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Final acquisition releases the OS lock.
					unset( self::$file_locks[ $file_key ] );
				}
			}

			return;
		}

		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}
