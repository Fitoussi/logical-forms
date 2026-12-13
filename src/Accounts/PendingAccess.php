<?php
/**
 * Authentication and capability checks for pending accounts.
 *
 * @package LogicalForms\Accounts
 */

namespace LogicalForms\Accounts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Restrict pending accounts without changing global registration or login ownership.
 */
final class PendingAccess {

	/**
	 * Register native authentication and current-user checks.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( false !== has_filter( 'authenticate', [ self::class, 'authenticate' ] ) ) {
			return;
		}

		add_filter( 'authenticate', [ self::class, 'authenticate' ], 100 );
		add_filter( 'wp_authenticate_user', [ self::class, 'authenticate' ], 100 );
		add_filter( 'determine_current_user', [ self::class, 'current_user' ], 100 );
		add_filter( 'map_meta_cap', [ self::class, 'capabilities' ], 100, 4 );
		add_filter( 'wp_is_application_passwords_available_for_user', [ self::class, 'application_passwords' ], 100, 2 );
	}

	/**
	 * Read the durable pending marker or restrictive role.
	 *
	 * @param int $user_id Native user ID.
	 * @return bool Whether access is pending or canceled.
	 */
	public static function pending( int $user_id ): bool {
		$user = get_userdata( $user_id );
		return $user && ( get_user_meta( $user_id, '_lforms_registration_pending', true ) || in_array( 'lforms_registration_pending', $user->roles, true ) );
	}

	/**
	 * Reject native, email and application-password authentication while pending.
	 *
	 * @param mixed $user Native authentication result.
	 * @return mixed Original result or safe authentication error.
	 */
	public static function authenticate( $user ) {
		return $user instanceof \WP_User && self::pending( (int) $user->ID ) ? new \WP_Error( 'logical_forms_registration_pending', __( 'This account is awaiting activation. Check your email or contact the site administrator.', 'logical-forms' ) ) : $user;
	}

	/**
	 * Prevent a previously issued cookie or alternate authenticator granting access.
	 *
	 * @param mixed $user_id Native current-user result.
	 * @return mixed Zero while pending, otherwise the original result.
	 */
	public static function current_user( $user_id ) {
		return $user_id && self::pending( (int) $user_id ) ? 0 : $user_id;
	}

	/**
	 * Deny capabilities even when a plugin directly sets a pending current user.
	 *
	 * @param array  $caps Native primitive capabilities.
	 * @param string $cap Requested capability.
	 * @param int    $user_id Native account.
	 * @param array  $args Capability arguments.
	 * @return array Denied or original capability requirements.
	 */
	public static function capabilities( array $caps, string $cap, int $user_id, array $args ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- WordPress capability filter.
		return self::pending( $user_id ) ? [ 'do_not_allow' ] : $caps;
	}

	/**
	 * Do not issue application passwords before activation.
	 *
	 * @param bool     $available Native availability.
	 * @param \WP_User $user Native account.
	 * @return bool Whether application passwords are available.
	 */
	public static function application_passwords( bool $available, \WP_User $user ): bool {
		return $available && ! self::pending( (int) $user->ID );
	}
}
