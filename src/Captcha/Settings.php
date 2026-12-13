<?php
/**
 * Global CAPTCHA credentials, independent of saved form definitions.
 *
 * @package LogicalForms\Captcha
 */

namespace LogicalForms\Captcha;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own one lazy, non-autoloaded provider configuration.
 */
final class Settings {

	/**
	 * Read configuration only when CAPTCHA is actually used.
	 *
	 * @return array Provider configuration; secret is server-only.
	 */
	public static function get(): array {
		$defaults = [
			'provider'   => 'turnstile',
			'site_key'   => '',
			'secret_key' => '',
			'theme'      => 'auto',
		];
		$saved    = get_option( 'logical_forms_captcha', [] );
		return array_replace( $defaults, is_array( $saved ) ? array_intersect_key( $saved, $defaults ) : [] );
	}

	/**
	 * Resolve the configured service through a small extensible provider map.
	 *
	 * @return Provider|\WP_Error Configured service or safe configuration error.
	 */
	public static function provider() {
		$settings  = self::get();
		$providers = apply_filters( 'logical_forms_captcha_providers', [ 'turnstile' => new Turnstile() ] );
		$provider  = is_array( $providers ) ? ( $providers[ $settings['provider'] ] ?? null ) : null;

		if ( ! $provider instanceof Provider || '' === $settings['site_key'] || '' === $settings['secret_key'] || ( Turnstile::test_keys( $settings ) && ! Turnstile::development() ) ) {
			return new \WP_Error( 'logical_forms_captcha_configuration', __( 'Verification is unavailable. Please contact the site administrator.', 'logical-forms' ) );
		}

		return $provider;
	}

	/**
	 * Save CAPTCHA settings and retain unused option values.
	 *
	 * An empty password retains the saved secret unless removal is requested.
	 *
	 * @param array $input Unslashed settings command.
	 *
	 * @return true|\WP_Error Save outcome.
	 */
	public static function save( array $input ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_captcha_permission', __( 'You cannot manage CAPTCHA settings.', 'logical-forms' ), [ 'status' => 403 ] );
		}

		$settings = self::get();
		$keys     = [ 'site_key', 'secret_key' ];

		foreach ( $keys as $key ) {
			$value = $input[ $key ] ?? '';

			if ( ! is_string( $value ) || strlen( $value ) > 255 || ( '' !== $value && ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $value ) ) ) {
				return new \WP_Error( 'logical_forms_captcha_settings', __( 'Enter valid provider keys.', 'logical-forms' ) );
			}

			if ( 'secret_key' !== $key || '' !== $value ) {
				$settings[ $key ] = $value;
			}
		}

		$settings['theme']    = $input['theme'] ?? null;
		$settings['provider'] = $input['provider'] ?? null;

		if ( '1' === ( $input['clear_secret'] ?? '' ) ) {
			$settings['secret_key'] = '';
		}

		$settings = self::prepare( $settings );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$saved = get_option( 'logical_forms_captcha', [] );
		$next  = $settings + ( is_array( $saved ) ? $saved : [] );
		update_option( 'logical_forms_captcha', $next, false );
		return self::get() === $settings ? true : new \WP_Error( 'logical_forms_captcha_save', __( 'CAPTCHA settings could not be saved.', 'logical-forms' ) );
	}

	/**
	 * Validate a complete snapshot without saving it or verifying a remote token.
	 *
	 * @param array $settings Complete native provider settings.
	 *
	 * @return array|\WP_Error Validated values or failure.
	 */
	public static function prepare( array $settings ) {
		$themes = [ 'auto', 'light', 'dark' ];
		$keys   = [ 'site_key', 'secret_key' ];

		if ( count( $settings ) !== 4 || 'turnstile' !== ( $settings['provider'] ?? null ) || ! in_array( $settings['theme'] ?? null, $themes, true ) ) {
			return new \WP_Error( 'logical_forms_captcha_settings', __( 'Choose a supported provider and theme.', 'logical-forms' ) );
		}

		foreach ( $keys as $key ) {
			$value = $settings[ $key ] ?? null;

			if ( ! is_string( $value ) || strlen( $value ) > 255 || ( '' !== $value && ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $value ) ) ) {
				return new \WP_Error( 'logical_forms_captcha_settings', __( 'Enter valid provider keys.', 'logical-forms' ) );
			}
		}

		if ( Turnstile::test_keys( $settings ) && ! Turnstile::development() ) {
			return new \WP_Error( 'logical_forms_captcha_test_keys', __( 'Cloudflare test keys are only permitted in local or development environments.', 'logical-forms' ) );
		}

		return $settings;
	}
}
